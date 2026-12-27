/**
 * 📸 ถ่ายภาพหน้าจอจริงประกอบบทเรียน (รายการใน scripts/classroom-guides/lesson-screens.json)
 *
 * ใช้ข้อมูลสมมติจาก seed-demo.php + seed-demo-lessons.php บนเว็บ local เท่านั้น ห้ามถ่ายจาก prod (มีข้อมูลคนจริง)
 * ผลลัพธ์: public/images/classroom/screens/{id}.webp (จอมือถือ 390×720 ที่ 1.5 เท่า) — config/classroom_art.php จับคู่กับชื่อบท
 *
 *   npm i --no-save playwright-core
 *   node scripts/classroom-guides/lesson-shots.cjs --base=http://127.0.0.1:8790[,http://127.0.0.1:8791] --ids=/path/ids.json [--only=id,id]
 *   (ใส่หลาย base เพื่อถ่ายขนานกันได้ เพราะเซิร์ฟเวอร์ PHP ในเครื่องรับทีละคำขอ)
 */
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright-core');

const ROOT = path.resolve(__dirname, '..', '..');
const args = Object.fromEntries(process.argv.slice(2).map((a) => a.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const BASES = (args.base || 'http://127.0.0.1:8790').split(',').map((b) => b.replace(/\/$/, ''));
const CHROME = args.chrome || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PASSWORD = 'demo-pass-1234';
const ACCOUNTS = {
  seller: 'seller-demo@example.test', newshop: 'newshop-demo@example.test', buyer: 'buyer1-demo@example.test', buyer4: 'buyer4-demo@example.test',
  market: 'market-demo@example.test', rider: 'rider-demo@example.test', partner: 'partner-demo@example.com',
};
const VIEW = { width: 390, height: 720 };
const outDir = path.join(ROOT, 'public', 'images', 'classroom', 'screens');
const ids = args.ids ? JSON.parse(fs.readFileSync(args.ids, 'utf8')) : {};
const only = args.only ? new Set(args.only.split(',')) : null;
const shots = JSON.parse(fs.readFileSync(path.join(__dirname, 'lesson-screens.json'), 'utf8')).filter((s) => !only || only.has(s.id));
fs.mkdirSync(outDir, { recursive: true });

const resolveUrl = (url) => url.replace(/\{order\.([a-z_]+)\}/g, (_, k) => {
  if (!(k in ids)) throw new Error(`ids.json ไม่มี ${k}`);
  return String(ids[k]);
});

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME, headless: true });
  const failures = [];
  // บัญชีเดียวกันอยู่เซิร์ฟเวอร์เดียวกัน (ล็อกอินครั้งเดียว)
  const accounts = [...new Set(shots.map((s) => s.account))].sort((a, b) => shots.filter((s) => s.account === b).length - shots.filter((s) => s.account === a).length);
  const load = BASES.map(() => ({ n: 0, list: [] }));
  for (const a of accounts) {
    const slot = load.reduce((m, x) => (x.n < m.n ? x : m));
    slot.list.push(a);
    slot.n += shots.filter((s) => s.account === a).length + 2;
  }

  await Promise.all(load.map(async ({ list }, i) => {
    const base = BASES[i];
    for (const account of list) {
      const ctx = await browser.newContext({ viewport: VIEW, deviceScaleFactor: 1.5, locale: 'th-TH', colorScheme: 'light', isMobile: true, hasTouch: true });
      // ภาพนิ่งเสมอ และไม่เรียกเว็บภายนอกนอกจากฟอนต์
      await ctx.addInitScript(() => { try { localStorage.setItem('theme', 'light'); } catch (e) { /* ไม่มี storage */ } });
      const login = await ctx.newPage();
      await login.goto(`${base}/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
      await login.fill('input[name=email], input[type=email]', ACCOUNTS[account]);
      await login.fill('input[name=password]', PASSWORD);
      await Promise.all([login.waitForNavigation({ timeout: 60000 }).catch(() => {}), login.press('input[name=password]', 'Enter')]);
      if (login.url().includes('/login')) { failures.push(`ล็อกอิน ${account} ไม่สำเร็จ`); continue; }
      await login.close();

      for (const shot of shots.filter((s) => s.account === account)) {
        const page = await ctx.newPage();
        try {
          const res = await page.goto(base + resolveUrl(shot.url), { waitUntil: 'load', timeout: 60000 });
          if (!res || res.status() >= 400) throw new Error(`HTTP ${res && res.status()}`);
          await page.evaluate(() => document.fonts && document.fonts.ready);
          await page.waitForTimeout(1200);
          // ซ่อนปุ่มลอยผู้ช่วยและป้ายแจ้งเตือนออเดอร์ (บังเนื้อหา)
          await page.evaluate(() => {
            document.querySelectorAll('button, a, div').forEach((el) => {
              if (!/^\s*(🔔\s*)?(น้อง Eve|เปิดเสียงแจ้งเตือน|มีออเดอร์ใหม่)/.test(el.innerText || '')) return;
              for (let n = el; n && n !== document.body; n = n.parentElement) {
                if (getComputedStyle(n).position === 'fixed') { n.style.display = 'none'; return; }
              }
            });
            // ลิงก์ในหน้าแสดงเป็นที่อยู่เว็บจริง ไม่ใช่ที่อยู่เครื่องทดลอง
            const site = (t) => t.split(location.origin).join('https://main.thaiprompt.online');
            const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            while (walk.nextNode()) if (walk.currentNode.nodeValue.includes(location.origin)) walk.currentNode.nodeValue = site(walk.currentNode.nodeValue);
            document.querySelectorAll('input').forEach((el) => { if ((el.value || '').includes(location.origin)) el.value = site(el.value); });
            if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
          });
          const focus = page.locator(shot.focus).first();
          if ((await focus.count()) === 0) failures.push(`${shot.id}: ไม่พบ ${shot.focus}`);
          else await focus.evaluate((el, top) => window.scrollTo(0, Math.max(0, window.scrollY + el.getBoundingClientRect().top - top)), shot.top);
          await page.waitForTimeout(400);
          const png = (await page.screenshot({ type: 'png' })).toString('base64');
          const data = await page.evaluate(async (b64) => {
            const img = new Image();
            img.src = `data:image/png;base64,${b64}`;
            await img.decode();
            const c = document.createElement('canvas');
            c.width = img.naturalWidth;
            c.height = img.naturalHeight;
            c.getContext('2d').drawImage(img, 0, 0);
            return c.toDataURL('image/webp', 0.78);
          }, png);
          fs.writeFileSync(path.join(outDir, `${shot.id}.webp`), Buffer.from(data.split(',')[1], 'base64'));
          const at = new URL(page.url()).pathname;
          console.log(`✓ ${shot.id}${at === resolveUrl(shot.url) ? '' : ` (ไปที่ ${at})`}`);
        } catch (e) {
          failures.push(`${shot.id}: ${e.message.split('\n')[0]}`);
        }
        await page.close();
      }
      await ctx.close();
    }
  }));
  await browser.close();
  if (failures.length) {
    console.error(`\nมีจุดที่ต้องแก้ ${failures.length} รายการ:\n- ${failures.join('\n- ')}`);
    process.exit(2);
  }
})();
