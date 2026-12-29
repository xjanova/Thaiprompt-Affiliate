/**
 * หน้า popup: อ่านสถานะจาก chrome.storage มาแสดง และส่งคำสั่งให้ service worker
 * ข้อมูลทุกอย่างใส่ด้วย textContent เท่านั้น
 */
import { getSettings, getState } from '../lib/store.js';
import { captchaRetryAt, dayKey } from '../lib/util.js';

const STALE_MS = 5 * 60_000;
const $ = (id) => document.getElementById(id);

function send(command, values = {}) {
  return chrome.runtime.sendMessage({ command, ...values });
}

/** เวลาที่ผ่านมาแบบอ่านง่าย */
function ago(time) {
  if (!time) return 'ยังไม่เคย';
  const seconds = Math.max(0, Math.round((Date.now() - time) / 1000));
  if (seconds < 10) return 'เมื่อสักครู่';
  if (seconds < 60) return `${seconds} วินาทีที่แล้ว`;
  if (seconds < 3600) return `${Math.floor(seconds / 60)} นาทีที่แล้ว`;
  if (seconds < 86400) return `${Math.floor(seconds / 3600)} ชั่วโมงที่แล้ว`;
  return new Date(time).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' });
}

/** สรุปสถานะเป็น [โทนสี, หัวข้อ, คำอธิบายเมื่อไม่มีงาน] */
function describeStatus(settings, state, job) {
  if (!settings.hasToken) return ['idle', 'ยังไม่ได้เชื่อมต่อ', 'เปิดหน้าตั้งค่าเพื่อใส่โทเคนจากเว็บ'];
  if (!settings.enabled) {
    return ['idle', job ? 'จะหยุดรับงานเมื่องานนี้เสร็จ' : 'ใช้เลือกสินค้าอย่างเดียว',
      'เปิดหน้า Lazada แล้วกดเพิ่มสินค้าได้เลย เปิดสวิตช์ด้านบนเฉพาะเครื่องที่ให้รับงานและสั่งซื้อแทนคน'];
  }
  if (state.conn === 'unauthorized') return ['bad', 'โทเคนใช้ไม่ได้', 'ออกโทเคนใหม่ในเว็บ แล้วนำมาใส่ในหน้าตั้งค่า'];
  if (state.conn === 'retrying') return ['wait', 'ติดต่อเว็บไม่ได้ กำลังลองใหม่', 'ระบบจะเชื่อมต่อให้เองเมื่อเว็บกลับมา'];
  if (state.conn !== 'online') return ['wait', 'กำลังเชื่อมต่อ', ''];
  if (Date.now() - state.lastContactAt > STALE_MS) return ['wait', 'ขาดการติดต่อไปนาน', 'กำลังเริ่มทำงานใหม่'];
  if (state.captcha) return ['wait', 'พักงาน Lazada ขอยืนยันตัวตน', 'ยังไม่รับงานใหม่'];
  if (state.config.paused) return ['wait', 'เชื่อมต่อแล้ว เว็บสั่งพักงาน', 'จะเริ่มเองเมื่อเปิดรับงานในเว็บ'];
  return ['good', 'เชื่อมต่อแล้ว', 'ว่าง รองานใหม่จากเว็บ'];
}

/** เปลี่ยนข้อความเฉพาะเมื่อต่างจากเดิม โปรแกรมอ่านหน้าจอจะได้ไม่อ่านซ้ำทุกวินาที */
function setText(id, text) {
  if ($(id).textContent !== text) $(id).textContent = text;
}

async function render() {
  const [settings, state, { currentJob }] = await Promise.all([
    getSettings(), getState(), chrome.storage.session.get('currentJob'),
  ]);
  const [tone, title, note] = describeStatus(settings, state, currentJob);
  const stats = state.stats.date === dayKey() ? state.stats : { done: 0, failed: 0 };

  setText('worker', state.workerName ?? new URL(settings.siteUrl).host);
  $('power').setAttribute('aria-checked', String(settings.enabled));
  $('captcha').hidden = !state.captcha;
  if (state.captcha) {
    const at = captchaRetryAt(state.captcha);
    setText('captcha-retry', at > Date.now()
      ? new Date(at).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' }) : 'เมื่อมีงานในคิว');
  }
  $('status').dataset.tone = tone;
  setText('status', title);
  setText('job', currentJob?.text ?? note);
  setText('done', stats.done.toLocaleString('th-TH'));
  setText('failed', stats.failed.toLocaleString('th-TH'));
  setText('contact', ago(state.lastContactAt));
  $('error-row').hidden = !state.lastError;
  if (state.lastError) setText('error', `${state.lastError.text} (${ago(state.lastError.at)})`);
  $('admin').href = `${settings.siteUrl}/admin/lazada-hub/sourcing`;
}

$('power').addEventListener('click', async () => {
  const { enabled } = await getSettings();
  await send('setEnabled', { enabled: !enabled });
  await render();
});
$('captcha-open').addEventListener('click', () => send('openCaptchaPage'));
$('captcha-solved').addEventListener('click', async () => {
  await send('captchaSolved');
  await render();
  $('power').focus();
});

chrome.storage.onChanged.addListener(render);
setInterval(render, 1000);
render();
send('wake');
