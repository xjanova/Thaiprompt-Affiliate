/**
 * ตัวทำงานเบื้องหลัง: ขอรับงานจากเว็บ ทำงาน ส่งผล แล้ววนใหม่ตลอด 24 ชั่วโมง
 *
 * Chrome ปิด service worker เมื่อว่างเกิน 30 วินาที จึงมีสองชั้น
 *   1. ระหว่างวนงาน เรียก API ของ Chrome ทุก 20 วินาที และทุกคำขอจบใน 24 วินาที
 *   2. ถ้ายังถูกปิด alarm ทุก 30 วินาทีจะปลุกให้เริ่มวนใหม่
 * งานที่ค้างตอนถูกปิดจะหมดอายุเองที่เซิร์ฟเวอร์ (lease)
 */
import { ApiError, callApi } from './lib/api.js';
import { pickCommands } from './lib/picks.js';
import {
  addToStats, getAddedAddresses, getSettings, getState, getToken, setCurrentJob, updateSettings, updateState,
} from './lib/store.js';
import {
  JobError, MAX_BODY_BYTES, backoffMs, byteLength, captchaRetryAt, captchaWaitMs, cleanConfig, encodeBody,
  gapWithJitter, nextCaptchaTries, normalizeSite, pick, remainingWait, sleep,
} from './lib/util.js';
import { isLazadaUrl } from './platforms/lazada.js';
import { PAYMENTS } from './platforms/lazada-payment.js';
import { allPlatforms, findHandler, findPlatform } from './platforms/registry.js';

const VERSION = chrome.runtime.getManifest().version;
const ALARM = 'revive';
const NOTIFICATION = 'captcha';
const NOTIFY_EVERY_MS = 30 * 60_000;
const SLOW_RETRY_MS = 60_000; // โทเคนผิด และสัญญาณชีพระหว่างพักเพราะถูกขอยืนยันตัวตน
const TRIAL_RETRY_MS = 10 * 60_000; // ลองแล้วเน็ตหรือเว็บมีปัญหา ยังไม่รู้ผล
const PAUSED_POLL_MS = 30_000;
const MIN_POLL_MS = 3_000; // กันวนถี่เมื่อเซิร์ฟเวอร์ตอบทันทีโดยไม่รอ
const UPLOAD_WAITS_MS = [5_000, 10_000, 20_000]; // ส่งซ้ำได้อีก 3 ครั้ง

let loopRunning = false;
let greetedSite = null; // เว็บที่ทักทาย /hello แล้วในรอบชีวิตนี้
let interrupter = new AbortController();

/** ขัดจังหวะการรอหรือ long-poll ปัจจุบัน งานที่กำลังทำอยู่ไม่ถูกขัด */
function interrupt() {
  interrupter.abort();
  interrupter = new AbortController();
}

// ---------------------------------------------------------------- วงจรการทำงาน

async function startLoop() {
  if (loopRunning) return;
  loopRunning = true;
  const keepAlive = setInterval(() => chrome.runtime.getPlatformInfo(), 20_000);
  try {
    // ถ้ามีงานค้างอยู่แปลว่า worker ตัวก่อนถูกปิดกลางงาน
    await setCurrentJob(null);
    await refreshBadge();
    while (await safeTurn());
  } finally {
    clearInterval(keepAlive);
    loopRunning = false;
  }
}

async function safeTurn() {
  try {
    return await turn();
  } catch (error) {
    // ความผิดพลาดที่ไม่คาดคิดต้องไม่ทำให้วงจรหยุดถาวร
    console.error('รอบทำงานผิดพลาด', error);
    await sleep(5_000);
    return true;
  }
}

/** ทำงานหนึ่งรอบ คืน false เมื่อควรหยุดวน */
async function turn() {
  await tidyUp();
  const { signal } = interrupter;
  const settings = await getSettings();
  const token = await getToken();
  if (!token || !settings.enabled) {
    await updateState({ conn: token ? 'stopped' : 'setup' });
    // มีการกดเปลี่ยนค่าพอดีระหว่างนี้ ให้อ่านใหม่อีกรอบ
    return signal.aborted;
  }

  const state = await getState();
  const wait = Math.max(
    remainingWait(state.nextAttemptAt, Date.now(), SLOW_RETRY_MS),
    remainingWait(state.nextJobAt, Date.now(), 800_000),
  );
  if (wait > 0) {
    await sleep(wait, signal);
    return true;
  }

  const auth = { siteUrl: settings.siteUrl, token };
  const startedAt = Date.now();
  // พักครบเวลาแล้ว ขอรับงานเดียวไปลองเปิดหน้าตามปกติ ถ้ายังถูกถามก็พักต่อให้นานขึ้น
  const trial = Boolean(state.captcha) && startedAt >= captchaRetryAt(state.captcha);
  let answer;
  try {
    if (greetedSite !== auth.siteUrl) await hello(auth, signal);
    answer = await callApi(auth, '/claim', {
      wait: 15,
      version: VERSION,
      state: {
        captcha: Boolean(state.captcha),
        captcha_url: state.captcha?.url ?? null,
        captcha_trial: trial,
        captcha_tries: state.captcha ? state.captcha.tries ?? 1 : 0,
        captcha_retry_in: state.captcha
          ? Math.max(0, Math.round((captchaRetryAt(state.captcha) - startedAt) / 1000)) : null,
        payment: settings.payment,
        addresses: Math.min(255, (await getAddedAddresses()).length),
        // ยังไม่มีคุกกี้ที่ยืนยันได้ว่าหมายถึงล็อกอินแล้ว จึงไม่เดา
        logged_in: null,
      },
    }, signal);
  } catch (error) {
    if (!signal.aborted) await noteApiFailure(error);
    return true;
  }

  const next = await updateState((current) => {
    const config = cleanConfig(answer.config, current.config);
    let nextAttemptAt = 0;
    if (!answer.job && !signal.aborted) {
      if (current.captcha) nextAttemptAt = startedAt + SLOW_RETRY_MS;
      else if (config.paused) nextAttemptAt = Date.now() + PAUSED_POLL_MS;
      else nextAttemptAt = startedAt + MIN_POLL_MS;
    }
    return { conn: 'online', failures: 0, lastContactAt: Date.now(), config, nextAttemptAt };
  });
  await refreshBadge();

  if (answer.job) await runJob(auth, answer.job, next, startedAt, trial, settings.payment);
  return true;
}

/** ลบที่อยู่ลูกค้าที่งานสั่งซื้อเพิ่มไว้ ทำแม้ปิดรับงานแล้ว และทำต่อได้หลังเครื่องดับ */
async function tidyUp() {
  if ((await getState()).captcha) return;
  for (const platform of allPlatforms()) {
    try {
      const kept = await platform.tidy();
      if (kept.length) {
        await updateState({ lastError: { text: `ไม่ได้ลบที่อยู่ลูกค้าใน Lazada ${kept.length} รายการ (${kept[0]}) กรุณาดูในสมุดที่อยู่`, at: Date.now() } });
      }
    } catch (error) {
      if (error.code === 'captcha') await enterCaptcha(error.captchaUrl);
      await updateState({ lastError: { text: `${error.message || 'ลบที่อยู่ลูกค้าใน Lazada ไม่สำเร็จ'} จะลองลบที่อยู่ลูกค้าใหม่เอง`, at: Date.now() } });
    }
  }
}

async function hello(auth, signal) {
  const { enabled, payment } = await getSettings();
  // works = false: ใช้เลือกสินค้าอย่างเดียว เว็บจะไม่นับว่าเป็นเครื่องที่พร้อมรับงาน
  const answer = await callApi(auth, '/hello', { version: VERSION, browser: browserName(), works: enabled, payment }, signal);
  greetedSite = auth.siteUrl;
  await updateState((state) => ({
    conn: 'online',
    failures: 0,
    nextAttemptAt: 0,
    lastContactAt: Date.now(),
    workerName: typeof answer.worker?.name === 'string' ? answer.worker.name : null,
    config: cleanConfig(answer.config, state.config),
  }));
  await refreshBadge();
}

function browserName() {
  const brand = navigator.userAgentData?.brands?.find(({ brand: name }) => /Chrom/.test(name));
  return brand ? `${brand.brand} ${brand.version}` : 'Chrome';
}

async function noteApiFailure(error) {
  const known = error instanceof ApiError;
  const text = known ? error.message : 'เกิดข้อผิดพลาดระหว่างติดต่อเว็บ';
  if (error.kind === 'auth') greetedSite = null;
  await updateState((state) => {
    const failures = state.failures + 1;
    const delay = error.kind === 'auth'
      ? SLOW_RETRY_MS
      : Math.max(backoffMs(failures), Math.min(error.retryAfterMs || 0, SLOW_RETRY_MS));
    return {
      conn: error.kind === 'auth' ? 'unauthorized' : 'retrying',
      failures,
      nextAttemptAt: Date.now() + delay,
      lastError: { text, at: Date.now() },
    };
  });
  await refreshBadge();
}

// ---------------------------------------------------------------- ทำงานหนึ่งชิ้น

async function runJob(auth, job, state, claimedAt, trial, payment) {
  const platform = findPlatform(job.platform);
  const leaseMs = (Number(job.lease_seconds) || 120) * 1000;
  const leaseEndsAt = claimedAt + leaseMs;
  await setCurrentJob({
    id: job.id,
    text: platform?.describe(job.type, job.payload) ?? 'ได้รับงานจากแพลตฟอร์มที่ยังไม่รองรับ',
    startedAt: Date.now(),
  });

  let result;
  try {
    if (state.captcha && !trial) throw new JobError('captcha', 'กำลังพักเพราะ Lazada ขอยืนยันตัวตน', state.captcha.url);
    const handler = findHandler(platform, job.type);
    if (!handler) throw new JobError('unsupported', `ส่วนขยายรุ่น ${VERSION} ยังไม่รองรับงานชนิดนี้`);
    // เผื่อเวลา 15 วินาทีไว้ส่งผลก่อนงานหมดอายุ
    const timeoutMs = Math.max(5_000, Math.min(state.config.page_timeout_ms, leaseMs - 15_000));
    result = { ok: true, data: await handler(job.payload, {
      timeoutMs,
      leaseMs,
      payment,
      // ขออนุญาตเว็บก่อนกดจ่ายเงิน ถามไม่สำเร็จ = ไม่กด
      allow: (seen) => callApi(auth, `/jobs/${encodeURIComponent(job.id)}/confirm`, { lease: job.lease, ...pick(seen, ['total', 'balance', 'payment', 'quantity']) }),
    }) };
  } catch (error) {
    const known = error instanceof JobError;
    if (!known) console.error('งานผิดพลาดโดยไม่คาดคิด', error);
    result = {
      ok: false,
      error_code: known ? error.code : 'parse',
      error_message: String(error?.message ?? 'ไม่ทราบสาเหตุ').slice(0, 500),
    };
    if (result.error_code === 'captcha' && (trial || !state.captcha)) await enterCaptcha(error.captchaUrl);
  }
  if (trial && result.error_code !== 'captcha') {
    // เปิดหน้าของ Lazada ได้จริงเท่านั้นจึงถือว่าผ่าน เน็ตล่มหรืออ่านไม่ทันยังไม่ใช่คำตอบ
    if (result.ok || ['not_found', 'app_only'].includes(result.error_code)) await leaveCaptcha();
    else await postponeTrial();
  }

  const body = buildResultBody(platform, job, result);
  const uploadError = await uploadResult(auth, job.id, body.text, leaseEndsAt);
  const ok = body.ok && !uploadError;
  const errorText = uploadError ? `ส่งผลงานไม่สำเร็จ: ${uploadError.message}` : body.errorText;

  await updateState((current) => ({
    stats: addToStats(current.stats, ok),
    nextJobAt: Date.now() + gapWithJitter(current.config.min_gap_ms),
    ...(errorText ? { lastError: { text: errorText, at: Date.now() } } : {}),
    ...(uploadError ? {} : { lastContactAt: Date.now() }),
  }));
  await setCurrentJob(null);
  if (uploadError?.kind === 'auth') await noteApiFailure(uploadError);
}

/** แปลงผลเป็น JSON และย่อให้ไม่เกินขนาดที่เซิร์ฟเวอร์รับ */
function buildResultBody(platform, job, result) {
  let text = encodeBody({ lease: job.lease, ...result });
  let { data } = result;
  for (let step = 0; byteLength(text) > MAX_BODY_BYTES; step++) {
    data = platform?.shrink(job.type, data, step);
    if (!data) {
      const message = 'ข้อมูลที่อ่านได้ใหญ่เกินกว่าที่ส่งได้';
      return {
        ok: false,
        errorText: message,
        text: encodeBody({ lease: job.lease, ok: false, error_code: 'parse', error_message: message }),
      };
    }
    text = encodeBody({ lease: job.lease, ok: true, data });
  }
  return { ok: result.ok, errorText: result.error_message ?? null, text };
}

/** ส่งผลงาน คืน null เมื่อสำเร็จ หรือ ApiError เมื่อส่งไม่ได้ */
async function uploadResult(auth, jobId, text, leaseEndsAt) {
  for (let attempt = 0; ; attempt++) {
    try {
      await callApi(auth, `/jobs/${encodeURIComponent(jobId)}/result`, text);
      return null;
    } catch (error) {
      const temporary = error.kind === 'network' || error.status === 429 || error.status >= 500;
      const wait = UPLOAD_WAITS_MS[attempt];
      if (!temporary || !wait || Date.now() + wait > leaseEndsAt) return error;
      await sleep(wait);
    }
  }
}

// ---------------------------------------------------------------- ยืนยันตัวตน (captcha)

async function enterCaptcha(url) {
  let notify = false;
  await updateState((state) => {
    const now = Date.now();
    const tries = nextCaptchaTries(state.captcha, state.lastCaptcha, now);
    notify = remainingWait(state.lastNotifyAt + NOTIFY_EVERY_MS, now, NOTIFY_EVERY_MS) === 0;
    return {
      captcha: { url, at: now, tries, retryAt: now + captchaWaitMs(tries) },
      ...(notify ? { lastNotifyAt: Date.now() } : {}),
    };
  });
  await refreshBadge();
  if (!notify) return;
  await chrome.notifications.create(NOTIFICATION, {
    type: 'basic',
    iconUrl: chrome.runtime.getURL('icons/icon128.png'),
    title: 'พักงานเพราะ Lazada ขอยืนยันตัวตน',
    message: 'ระบบจะพักแล้วลองใหม่เอง ถ้าอยากให้ทำต่อทันที กดที่นี่เพื่อเปิดหน้ายืนยัน',
    requireInteraction: true,
  }).catch(() => {});
}

/** @param {boolean} byPerson คนยืนยันให้แล้ว เริ่มนับจำนวนครั้งใหม่ */
async function leaveCaptcha(byPerson = false) {
  await updateState((state) => ({
    captcha: null,
    lastCaptcha: byPerson ? null : { tries: state.captcha?.tries ?? 1, clearedAt: Date.now() },
  }));
  await refreshBadge();
  await chrome.notifications.clear(NOTIFICATION);
}

async function postponeTrial() {
  await updateState((state) => (state.captcha
    ? { captcha: { ...state.captcha, retryAt: Date.now() + TRIAL_RETRY_MS } } : {}));
}

async function openCaptchaPage() {
  const { captcha } = await getState();
  if (!captcha?.url) return;
  try {
    const tab = await chrome.tabs.create({ url: captcha.url, active: true });
    await chrome.windows.update(tab.windowId, { focused: true });
  } catch {
    await chrome.windows.create({ url: captcha.url, focused: true });
  }
}

async function refreshBadge() {
  const { captcha, conn } = await getState();
  const text = captcha ? '!' : conn === 'unauthorized' ? '×' : '';
  await chrome.action.setBadgeText({ text });
  if (text) {
    await chrome.action.setBadgeBackgroundColor({ color: '#c2410c' });
    await chrome.action.setBadgeTextColor({ color: '#ffffff' });
  }
}

// ---------------------------------------------------------------- คำสั่งจากหน้า popup และหน้าตั้งค่า

const commands = {
  /** เปิด popup แล้วปลุกวงจรถ้าหลับอยู่ */
  async wake() {},

  async setEnabled({ enabled }) {
    await updateSettings({ enabled: Boolean(enabled) });
    await updateState({ conn: enabled ? 'connecting' : 'stopped', nextAttemptAt: 0 });
    interrupt();
  },

  async saveSettings({ siteUrl, token, enabled, payment }) {
    const site = normalizeSite(siteUrl);
    const newToken = String(token ?? '').trim();
    const old = await getSettings();
    if (/[^\x21-\x7e]/.test(newToken)) throw new Error('โทเคนมีช่องว่างหรืออักขระที่ใช้ไม่ได้');
    if (!newToken && !old.hasToken) throw new Error('กรุณาใส่โทเคน');
    // ไม่ส่งโทเคนของเว็บเดิมไปให้เว็บใหม่
    if (!newToken && site !== old.siteUrl) throw new Error('เปลี่ยนเว็บแล้ว กรุณาใส่โทเคนของเว็บใหม่');
    const works = Boolean(enabled ?? old.enabled);
    if (payment !== undefined && !Object.hasOwn(PAYMENTS, payment)) throw new Error('กรุณาเลือกวิธีจ่ายเงิน');
    await updateSettings({ siteUrl: site, enabled: works, payment: payment ?? old.payment }, newToken);
    greetedSite = null;
    await updateState({ conn: works ? 'connecting' : 'stopped', workerName: null, failures: 0, nextAttemptAt: 0 });
    interrupt();
  },

  async testConnection() {
    const { siteUrl } = await getSettings();
    const token = await getToken();
    if (!token) throw new Error('กรุณาใส่โทเคนแล้วบันทึกก่อน');
    try {
      await hello({ siteUrl, token });
    } catch (error) {
      if (error.kind === 'auth') await noteApiFailure(error);
      throw error;
    }
    return { workerName: (await getState()).workerName };
  },

  openCaptchaPage,

  async captchaSolved() {
    await leaveCaptcha(true);
    await updateState({ nextAttemptAt: 0 });
    interrupt();
  },
};

const OWN_PAGES = chrome.runtime.getURL('');

/** หน้าของส่วนขยายสั่งได้ทุกอย่างของมัน ส่วนหน้า Lazada สั่งได้แค่เรื่องเลือกสินค้า */
function allowedCommands(sender) {
  if (sender.id !== chrome.runtime.id) return {};
  if (sender.url?.startsWith(OWN_PAGES)) return commands;
  return sender.tab && sender.frameId === 0 && isLazadaUrl(sender.url) ? pickCommands : {};
}

chrome.runtime.onMessage.addListener((message, sender, reply) => {
  const allowed = allowedCommands(sender);
  if (!Object.hasOwn(allowed, message?.command)) return false;
  allowed[message.command](message, sender.tab).then(
    (value) => reply({ ok: true, value: value ?? null }),
    (error) => reply({ ok: false, error: error?.message || 'เกิดข้อผิดพลาด' }),
  ).finally(startLoop);
  return true;
});

// ---------------------------------------------------------------- จุดเริ่มต้น

chrome.runtime.onInstalled.addListener(({ reason }) => {
  if (reason === 'install') chrome.runtime.openOptionsPage();
  startLoop();
});
chrome.runtime.onStartup.addListener(startLoop);
chrome.alarms.onAlarm.addListener(({ name }) => {
  if (name === ALARM) startLoop();
});
chrome.notifications.onClicked.addListener((id) => {
  if (id !== NOTIFICATION) return;
  chrome.notifications.clear(id);
  openCaptchaPage();
});

// ตรวจทุกครั้งที่ worker ตื่น เพราะ alarm อาจหายไปหลังอัปเดตหรือเปิดเบราว์เซอร์ใหม่
chrome.alarms.get(ALARM).then((alarm) => {
  if (!alarm) return chrome.alarms.create(ALARM, { periodInMinutes: 0.5 });
});
// สคริปต์ที่ทำงานในหน้าเว็บต้องอ่านที่เก็บโทเคนไม่ได้
chrome.storage.local.setAccessLevel({ accessLevel: 'TRUSTED_CONTEXTS' });
