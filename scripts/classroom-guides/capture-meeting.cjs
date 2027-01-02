/**
 * 📸 ถ่ายภาพหน้าจอจริงของห้องประชุม สำหรับคู่มือ resources/classroom-guides/meeting-rooms.json
 *
 * ของจริง: หน้าเว็บ ปุ่ม ข้อความ และเซิร์ฟเวอร์ทั้งหมด (สร้างห้อง ขอเข้า ยกมือ ส่งสไลด์ เปลี่ยนกติกา)
 * ของแทน: ตัวรับส่งภาพเสียง (meeting/stage.js) และรีเลย์ที่ตอบรับเฉยๆ ในไฟล์นี้ จึงไม่ต้องมีรีเลย์จริงหรือรหัสลับ
 *
 *   1) เว็บ local ต่อฐานข้อมูลชื่อที่มีคำว่า demo · .env: LIVEKIT_URL=ws://127.0.0.1:8791 ส่วน LIVEKIT_API_KEY/SECRET ใส่ค่าสมมติ (SECRET ยาว 32 ตัวขึ้นไป)
 *   2) php scripts/classroom-guides/seed-demo-meeting.php --ids=/path/meeting.json
 *   3) node scripts/classroom-guides/capture-meeting.cjs --ids=/path/meeting.json [--base=http://127.0.0.1:8790[,http://127.0.0.1:8792]] [--only=ขั้น,ขั้น]
 *      (ใส่ --base หลายตัว = ถ่ายพร้อมกันตามจำนวนเว็บที่เปิดไว้)
 *
 * ผล: public/images/classroom/guides/meeting-rooms/{ขั้น}.webp + resources/classroom-guides/meeting-rooms.shots.json (ตำแหน่งจุดเป็น % ของภาพ)
 *
 * shot ในไฟล์คู่มือ: account · room (ห้องตัวอย่าง) หรือ url · view (phone|desktop) · enter (เข้าไปในห้องแล้ว)
 *   people = คนในห้อง เช่น "mali+mic" "host+mic+speaking" "thana+hand" "host+screen+sound" "host+rec" (กำลังบันทึก) "somchai@pc+mic" (อีกเครื่องของไอดีเดียวกัน)
 *   do = สิ่งที่ทำก่อนถ่าย: { click } { fill: [ช่อง, ค่า] } { select: [ช่อง, ชื่อตัวเลือก] } { pdf: ช่องไฟล์ } { hand: true } { rec: "on" | "off" } { wait: มิลลิวินาที } { top: ตัวเลือก, px }
 */
const fs = require('fs');
const http = require('http');
const os = require('os');
const path = require('path');
const { pathToFileURL } = require('url');
const { chromium } = require('playwright-core');

const SLUG = 'meeting-rooms';
const ROOT = path.resolve(__dirname, '..', '..');
const GUIDE = path.join(ROOT, 'resources', 'classroom-guides', `${SLUG}.json`);
const SHOTS = path.join(ROOT, 'resources', 'classroom-guides', `${SLUG}.shots.json`);
const OUT = path.join(ROOT, 'public', 'images', 'classroom', 'guides', SLUG);
const args = Object.fromEntries(process.argv.slice(2).map((a) => a.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const BASES = (args.base || 'http://127.0.0.1:8790').split(',').map((b) => b.replace(/\/$/, ''));
const RELAY = Number(args.relay || 8791);
const CHROME = args.chrome || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PASSWORD = 'demo-pass-1234';
const VIEWS = {
  phone: { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1.5, isMobile: true, hasTouch: true },
  desktop: { viewport: { width: 1120, height: 700 }, deviceScaleFactor: 1.5 },
};
const ids = JSON.parse(fs.readFileSync(args.ids || path.join(os.tmpdir(), 'classroom-guide-meeting.json'), 'utf8'));
const guide = JSON.parse(fs.readFileSync(GUIDE, 'utf8'));
const shots = fs.existsSync(SHOTS) ? JSON.parse(fs.readFileSync(SHOTS, 'utf8')) : {};
const only = args.only ? new Set(args.only.split(',')) : null;
const pct = (n, of) => Math.round((n / of) * 10000) / 100;

/** รวมไฟล์หน้าห้องใหม่โดยใช้ stage.js แทนตัวรับส่งภาพเสียง (เก็บในหน่วยความจำ ไม่แตะ public/build) */
async function bundleRoom() {
  const { build } = await import(pathToFileURL(require.resolve('vite')).href.replace(/index\.cjs$/, 'dist/node/index.js'));
  const { output } = [].concat(await build({
    root: ROOT, configFile: false, logLevel: 'error', publicDir: false, base: '/build/',
    resolve: { alias: [
      { find: 'livekit-real', replacement: path.join(ROOT, 'node_modules', 'livekit-client') },
      { find: /^livekit-client$/, replacement: path.join(__dirname, 'meeting', 'stage.js') },
    ] },
    build: { write: false, rollupOptions: { input: path.join(ROOT, 'resources', 'js', 'meeting', 'room.js') } },
  }))[0];
  return output;
}

/** เตรียมเบราว์เซอร์: ไมค์และจอเป็นสัญญาณสมมติ (เสียงโทนคงที่ แถบเสียงจึงขยับจริง) */
function fakeDevices({ phone }) {
  const tone = () => {
    const ctx = new AudioContext();
    const osc = ctx.createOscillator(), gain = ctx.createGain(), out = ctx.createMediaStreamDestination();
    gain.gain.value = 0.22;
    osc.connect(gain).connect(out);
    osc.start();
    return out.stream.getAudioTracks()[0];
  };
  const md = navigator.mediaDevices;
  md.getUserMedia = async () => new MediaStream([tone()]);
  // มือถือจริงแชร์หน้าจอไม่ได้
  if (phone) Object.defineProperty(MediaDevices.prototype, 'getDisplayMedia', { value: undefined });
  else md.getDisplayMedia = async () => {
    const canvas = document.createElement('canvas');
    canvas.getContext('2d').fillRect(0, 0, 10, 10);
    return new MediaStream([...canvas.captureStream(5).getVideoTracks(), ...(window.__stage.shareSound ? [tone()] : [])]);
  };
  window.CaptureController = undefined;
  // หน้าต่างเลือกโฟลเดอร์ของ Windows สั่งจากสคริปต์ไม่ได้ → ใช้โฟลเดอร์ส่วนตัวของเบราว์เซอร์ชื่อเดียวกับที่คนจริงน่าจะตั้ง
  if (phone) delete window.showDirectoryPicker;
  else window.showDirectoryPicker = async () => (await navigator.storage.getDirectory()).getDirectoryHandle('ประชุมทีม', { create: true });
}

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  // เซิร์ฟเวอร์ถามรีเลย์ว่าใครอยู่ในห้องก่อนให้บันทึก → ตอบด้วยเครื่องที่เปิดหน้าห้องอยู่จริง
  const inRoom = new Set();
  const relay = http.createServer((req, res) => { req.resume(); res.setHeader('Content-Type', 'application/json'); res.end(JSON.stringify(req.url.endsWith('/ListParticipants') ? { participants: [...inRoom].map((identity) => ({ identity })) } : {})); });
  await new Promise((ok) => relay.listen(RELAY, '127.0.0.1', ok));
  const bundle = await bundleRoom();
  const entry = bundle.find((f) => f.isEntry);
  const browser = await chromium.launch({ executablePath: CHROME, headless: true, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] });
  const failures = [];
  const contexts = {};

  function contextFor(account, view) {
    const key = `${account}|${view}`;
    contexts[key] ??= (async () => {
      const ctx = await browser.newContext({ ...VIEWS[view], serviceWorkers: 'block', locale: 'th-TH', timezoneId: 'Asia/Bangkok', colorScheme: 'light', permissions: ['microphone', 'camera'] });
      await ctx.addInitScript(() => { try { localStorage.setItem('theme', 'light'); } catch { /* ไม่มี storage */ } });
      await ctx.addInitScript(fakeDevices, { phone: view === 'phone' });
      // รูปโปรไฟล์เริ่มต้นมาจากเว็บนอก → ไม่เรียกออกไป หน้าห้องจะใช้วงกลมตัวอักษรของตัวเอง
      await ctx.route(/ui-avatars\.com/, (r) => r.abort());
      await ctx.route('**/build/assets/*', (r) => {
        const name = new URL(r.request().url()).pathname.split('/').pop();
        const file = /^room-[\w-]+\.js$/.test(name) ? entry : bundle.find((f) => f.fileName.endsWith(`/${name}`));
        return file ? r.fulfill({ contentType: 'text/javascript', body: file.code ?? Buffer.from(file.source) }) : r.continue();
      });
      const p = await ctx.newPage();
      await p.goto(`${BASES[0]}/login`, { waitUntil: 'domcontentloaded', timeout: 120000 });
      await p.fill('input[name=email], input[type=email]', `${account}-demo@example.test`);
      await p.fill('input[name=password]', PASSWORD);
      await Promise.all([p.waitForNavigation({ timeout: 120000 }).catch(() => {}), p.press('input[name=password]', 'Enter')]);
      if (p.url().includes('/login')) throw new Error(`ล็อกอิน ${account} ไม่สำเร็จ`);
      await p.close();
      return ctx;
    })();
    return contexts[key];
  }

  /** "somchai@pc+mic" → ข้อมูลคนหนึ่งเครื่องบนเวที */
  function person(text, room) {
    const [who, ...flags] = text.split('+');
    const [key, device = 'aaaa1111'] = who.split('@');
    const has = (f) => flags.includes(f);
    return {
      identity: `p${ids.people[room][key]}-${device}`, name: ids.names[key], role: key === 'host' ? 'host' : 'member',
      mic: has('mic'), speaking: has('speaking'), hand: has('hand') ? 1 : 0, rec: has('rec'), screen: has('screen') ? '/__screen.webp' : null, screenSound: has('sound'),
    };
  }

  const tidy = (page) => page.evaluate(() => {
    document.querySelectorAll('.tp-cookie').forEach((el) => el.remove());
    document.querySelectorAll('button, a, div').forEach((el) => {
      if (!/^\s*(🔔\s*)?(น้อง Eve|สอนการใช้งานหน้านี้|เปิดเสียงแจ้งเตือน)/.test(el.innerText || '')) return;
      for (let n = el; n && n !== document.body; n = n.parentElement) if (getComputedStyle(n).position === 'fixed') { n.style.display = 'none'; return; }
    });
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) if (walk.currentNode.nodeValue.includes(location.origin)) walk.currentNode.nodeValue = walk.currentNode.nodeValue.split(location.origin).join('https://main.thaiprompt.online');
    document.activeElement?.blur?.();
  });

  async function toWebp(page, png) {
    const url = await page.evaluate(async (b64) => {
      const img = new Image();
      img.src = `data:image/png;base64,${b64}`;
      await img.decode();
      const c = document.createElement('canvas');
      c.width = img.naturalWidth;
      c.height = img.naturalHeight;
      c.getContext('2d').drawImage(img, 0, 0);
      return c.toDataURL('image/webp', 0.78);
    }, png.toString('base64'));
    return Buffer.from(url.split(',')[1], 'base64');
  }

  // จอที่ถูกแชร์ในภาพ และไฟล์สไลด์ = หน้าห้องเรียนจริงของเว็บนี้เอง
  const helper = await (await contextFor('meet-host', 'desktop')).newPage();
  await helper.goto(`${BASES[0]}/user/classroom`, { waitUntil: 'load', timeout: 120000 });
  await tidy(helper);
  await helper.waitForTimeout(800);
  const screen = await helper.screenshot({ type: 'png' });
  const slide = (title, lines) => `<section><h1>${title}</h1><ul>${lines.map((l) => `<li>${l}</li>`).join('')}</ul></section>`;
  await helper.setContent(`<style>@page{size:1280px 720px;margin:0}body{margin:0;font-family:Kanit,"Leelawadee UI",sans-serif}section{box-sizing:border-box;width:1280px;height:720px;padding:90px 110px;background:#fffaf0;border-left:28px solid #d9a441;page-break-after:always}h1{font-size:72px;margin:0 0 40px;color:#1d2a52}li{font-size:42px;line-height:1.9;color:#333}</style>
    ${slide('ประชุมทีมประจำสัปดาห์', ['สรุปงานสัปดาห์ที่ผ่านมา', 'แผนงานสัปดาห์นี้', 'ถามตอบ'])}${slide('แผนงานสัปดาห์นี้', ['ดูแลสมาชิกใหม่ในทีม', 'ทบทวนบทเรียนในห้องเรียนเศรษฐี', 'นัดประชุมครั้งต่อไป'])}${slide('ถามตอบ', ['ยกมือก่อนพูด', 'พิมพ์คำถามในแชทได้'])}`);
  const pdf = await helper.pdf({ preferCSSPageSize: true, printBackground: true });
  await helper.close();

  async function run(step, base) {
    const { account, room, url, view = 'phone', enter, people = [], shareSound = false } = step.shot;
    const page = await (await contextFor(account, view)).newPage();
    const size = VIEWS[view].viewport;
    try {
      await page.route('**/__screen.webp', (r) => r.fulfill({ contentType: 'image/png', body: screen }));
      await page.addInitScript((s) => { window.__stage = s; }, { shareSound, people: people.map((p) => person(p, room)) });
      if (enter) await page.addInitScript((k) => { try { sessionStorage.setItem(`mt-intro${k}`, '1'); } catch { /* ไม่มี storage */ } }, `/meeting/${ids.rooms[room]}`);
      const res = await page.goto(base + (url || `/meeting/${ids.rooms[room]}`), { waitUntil: 'load', timeout: 120000 });
      if (!res || res.status() >= 400) throw new Error(`HTTP ${res && res.status()}`);
      await page.evaluate(() => document.fonts.ready);
      if (enter) {
        await page.locator('button:has-text("เข้าห้อง").primary').first().click();
        await page.waitForSelector('.mt-dock', { timeout: 20000 });
        inRoom.add(await page.evaluate(() => window.__stageRoom.localParticipant.identity));
        // วงล้อสุ่มจากคนที่รีเลย์บอกว่าอยู่ในห้อง
        people.forEach((p) => inRoom.add(person(p, room).identity));
        await page.waitForTimeout(1500);
      }
      for (const op of step.shot.do || []) {
        if (op.click) await page.locator(op.click).filter({ visible: true }).first().click({ timeout: 25000 });
        if (op.fill) await page.locator(op.fill[0]).first().fill(op.fill[1]);
        if (op.select) await page.locator(op.select[0]).filter({ visible: true }).first().selectOption({ label: op.select[1] });
        if (op.pdf) await page.locator(op.pdf).setInputFiles({ name: 'ประชุมทีม.pdf', mimeType: 'application/pdf', buffer: pdf });
        // เซิร์ฟเวอร์บันทึกแล้ว รีเลย์จริงจะกระจายสถานะมือให้ทุกเครื่อง — ตรงนี้แจ้งแทน
        if (op.hand) await page.evaluate(() => { const r = window.__stageRoom; r.localParticipant.attributes = { hand: '1' }; r.emit('participantAttributesChanged'); });
        if (op.rec) await page.evaluate((rec) => { const r = window.__stageRoom; r.localParticipant.attributes = rec === 'on' ? { rec } : {}; r.emit('participantAttributesChanged'); }, op.rec);
        if (op.top) await page.locator(op.top).filter({ visible: true }).first().evaluate((el, px) => { const box = el.closest('.mt-modal, .mt-scroll'); (box || window).scrollBy({ top: el.getBoundingClientRect().top - px, behavior: 'instant' }); }, op.px || 80);
        await page.waitForTimeout(op.wait || 500);
      }
      await tidy(page);
      await page.waitForTimeout(900);
      const marks = [];
      for (const { sel } of step.marks || []) {
        const box = await page.locator(sel).filter({ visible: true }).first().boundingBox({ timeout: 4000 }).catch(() => null);
        if (!box) { failures.push(`${step.id}: ไม่เห็น ${sel}`); marks.push(null); continue; }
        const x1 = Math.max(3, box.x - 4), y1 = Math.max(3, box.y - 4), x2 = Math.min(size.width - 3, box.x + box.width + 4), y2 = Math.min(size.height - 3, box.y + box.height + 4);
        if (x2 - x1 < 8 || y2 - y1 < 8) { failures.push(`${step.id}: หลุดจอ ${sel}`); marks.push(null); continue; }
        marks.push({ x: pct(x1, size.width), y: pct(y1, size.height), w: pct(x2 - x1, size.width), h: pct(y2 - y1, size.height) });
      }
      fs.writeFileSync(path.join(OUT, `${step.id}.webp`), await toWebp(page, await page.screenshot({ type: 'png' })));
      const scale = VIEWS[view].deviceScaleFactor;
      shots[step.id] = { image: `images/classroom/guides/${SLUG}/${step.id}.webp`, width: size.width * scale, height: size.height * scale, marks };
      console.log(`✓ ${step.id}`);
    } catch (e) {
      failures.push(`${step.id}: ${e.message.split('\n')[0]}`);
      if (args.debug) await page.screenshot({ path: path.join(args.debug, `${step.id}.png`) }).catch(() => {});
    }
    await page.close();
  }

  // ขั้นที่เปลี่ยนสถานะห้องใช้ห้องตัวอย่างของตัวเอง ทุกขั้นจึงถ่ายพร้อมกันได้
  const steps = guide.chapters.flatMap((c) => c.steps);
  const queue = steps.filter((s) => !only || only.has(s.id));
  await Promise.all(BASES.map(async (base) => { while (queue.length) await run(queue.shift(), base); }));
  const known = new Set(steps.map((s) => s.id));
  for (const id of Object.keys(shots)) if (!known.has(id)) delete shots[id];
  fs.writeFileSync(SHOTS, `${JSON.stringify(Object.fromEntries(steps.filter((s) => shots[s.id]).map((s) => [s.id, shots[s.id]])), null, 1)}\n`);
  await browser.close();
  relay.close();
  if (failures.length) { console.error(`\n✗ ${failures.join('\n✗ ')}`); process.exit(1); }
})().catch((e) => { console.error(e); process.exit(1); });
