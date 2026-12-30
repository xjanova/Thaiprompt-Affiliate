/**
 * 📸 ถ่ายภาพหน้าจอจริงสำหรับคู่มือในห้องเรียน (resources/classroom-guides/{slug}.json)
 *
 * ทำอะไร:
 *   - ล็อกอินเว็บ local ด้วยบัญชีตัวอย่าง เปิดแต่ละหน้าในขนาดจอมือถือ (390×844)
 *   - เลื่อนให้ส่วนที่สอนอยู่กลางจอ ซ่อนปุ่มลอย "น้อง Eve" (บังปุ่ม) แล้วถ่ายภาพเท่าจอจริง
 *   - หาตำแหน่งปุ่ม/ช่องที่ชี้ (marks[].sel) แล้วบันทึกเป็น % ของภาพ → หน้าเว็บวาดหมายเลขทับภาพ
 *   - เขียน public/images/classroom/guides/{slug}/{step}.webp + resources/classroom-guides/{slug}.shots.json
 *
 * ใช้เมื่อหน้าจอร้านค้าเปลี่ยน (ปุ่มย้าย/เปลี่ยนชื่อ) → ถ่ายใหม่ทั้งชุดด้วยคำสั่งเดียว
 *
 *   npm i --no-save playwright-core        (ใช้ Chrome ที่ติดตั้งในเครื่อง ไม่ต้องโหลดเบราว์เซอร์)
 *   node scripts/classroom-guides/capture.cjs seller-shop --base=http://127.0.0.1:8790 \
 *        --ids=/path/ids.json [--only=step-id,step-id] [--chrome="C:/Program Files/Google/Chrome/Application/chrome.exe"]
 *
 * ต้องมี: เว็บ local ที่ seed ร้านตัวอย่างแล้ว — ห้ามรันบน prod (สคริปต์ยอมเฉพาะ APP_ENV=local + ฐานชื่อมี demo)
 *   php scripts/classroom-guides/seed-demo.php --base=http://127.0.0.1:8790 --ids=/path/ids.json
 *   ids.json = {"new":1,"ready":2,...} เลขออเดอร์ตัวอย่างที่ seed สร้าง (แทน {order.new} ใน url)
 *   บัญชี: seller = ร้านตัวอย่าง · newshop = ผู้ใช้ที่ยังไม่มีร้าน (รหัสผ่านตัวอย่างเดียวกัน)
 */
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright-core');

const ROOT = path.resolve(__dirname, '..', '..');
const args = Object.fromEntries(process.argv.slice(3).map((a) => a.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const slug = process.argv[2];
if (!slug) {
  console.error('usage: node capture.cjs <guide-slug> --base=... --ids=...');
  process.exit(1);
}

const BASE = (args.base || 'http://127.0.0.1:8790').replace(/\/$/, '');
const CHROME = args.chrome || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const ACCOUNTS = {
  seller: 'seller-demo@example.test',
  newshop: 'newshop-demo@example.test',
};
const PASSWORD = 'demo-pass-1234';
const VIEW = { width: 390, height: 844 };
const SCALE = 1.5;

const guideFile = path.join(ROOT, 'resources', 'classroom-guides', `${slug}.json`);
const shotsFile = path.join(ROOT, 'resources', 'classroom-guides', `${slug}.shots.json`);
const imageDir = path.join(ROOT, 'public', 'images', 'classroom', 'guides', slug);
const guide = JSON.parse(fs.readFileSync(guideFile, 'utf8'));
const ids = args.ids ? JSON.parse(fs.readFileSync(args.ids, 'utf8')) : {};
const only = args.only ? new Set(args.only.split(',')) : null;
const shots = fs.existsSync(shotsFile) ? JSON.parse(fs.readFileSync(shotsFile, 'utf8')) : {};

fs.mkdirSync(imageDir, { recursive: true });

function resolveUrl(url) {
  return url.replace(/\{order\.([a-z_]+)\}/g, (_, k) => {
    if (!(k in ids)) throw new Error(`ids.json ไม่มี ${k}`);
    return String(ids[k]);
  });
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME, headless: true });
  const contexts = {};
  const failures = [];

  async function contextFor(account) {
    if (contexts[account]) return contexts[account];
    const ctx = await browser.newContext({ viewport: VIEW, deviceScaleFactor: SCALE, locale: 'th-TH', colorScheme: 'light' });
    const p = await ctx.newPage();
    await p.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded', timeout: 120000 });
    await p.fill('input[name=email], input[type=email]', ACCOUNTS[account]);
    await p.fill('input[name=password]', PASSWORD);
    await Promise.all([p.waitForNavigation({ timeout: 120000 }).catch(() => {}), p.press('input[name=password]', 'Enter')]);
    if (p.url().includes('/login')) throw new Error(`ล็อกอิน ${account} ไม่สำเร็จ`);
    await p.close();
    contexts[account] = ctx;
    return ctx;
  }

  // แปลง PNG → WebP ด้วย canvas ของ Chrome (ไม่ต้องลงไลบรารีรูปภาพเพิ่ม)
  async function toWebp(page, png) {
    const dataUrl = await page.evaluate(async (b64) => {
      const img = new Image();
      img.src = `data:image/png;base64,${b64}`;
      await img.decode();
      const c = document.createElement('canvas');
      c.width = img.naturalWidth;
      c.height = img.naturalHeight;
      c.getContext('2d').drawImage(img, 0, 0);
      return c.toDataURL('image/webp', 0.78);
    }, png.toString('base64'));
    return Buffer.from(dataUrl.split(',')[1], 'base64');
  }

  for (const chapter of guide.chapters) {
    for (const step of chapter.steps) {
      if (only && !only.has(step.id)) continue;
      const shot = step.shot;
      const ctx = await contextFor(shot.account || 'seller');
      const page = await ctx.newPage();
      try {
        await page.goto(BASE + resolveUrl(shot.url), { waitUntil: 'networkidle', timeout: 120000 });
        await page.evaluate(() => document.fonts && document.fonts.ready);
        await page.waitForTimeout(1200); // ป้ายลอยและการคำนวณบางหน้าขึ้นช้ากว่าหน้าเว็บ

        for (const [sel, value] of shot.fill || []) {
          await page.locator(sel).first().fill(value);
        }

        // ซ่อนปุ่มลอยผู้ช่วย (บังปุ่มของหน้า) — หาโหนด fixed ที่ครอบข้อความ "น้อง Eve"
        await page.evaluate(() => {
          document.querySelectorAll('button, a, div').forEach((el) => {
            if (!/^\s*(🔔\s*)?(น้อง Eve|เปิดเสียงแจ้งเตือน|มีออเดอร์ใหม่)/.test(el.innerText || '')) return;
            let n = el;
            while (n && n !== document.body) {
              if (getComputedStyle(n).position === 'fixed') {
                n.style.display = 'none';
                return;
              }
              n = n.parentElement;
            }
          });
          document.activeElement && document.activeElement.blur && document.activeElement.blur();
        });

        if (shot.scrollX) {
          const [sel, px] = shot.scrollX;
          await page.locator(sel).first().evaluate((el, x) => {
            let n = el.parentElement;
            while (n && n !== document.body) {
              const s = getComputedStyle(n);
              if (/(auto|scroll)/.test(s.overflowX) && n.scrollWidth > n.clientWidth) {
                n.scrollLeft = x;
                return;
              }
              n = n.parentElement;
            }
          }, px);
        }

        const focus = page.locator(shot.focus).first();
        await focus.evaluate((el, top) => {
          const r = el.getBoundingClientRect();
          window.scrollTo(0, Math.max(0, window.scrollY + r.top - top));
        }, shot.top ?? 120);
        await page.waitForTimeout(500);

        const marks = [];
        for (const m of step.marks || []) {
          const loc = page.locator(m.sel).first();
          if ((await loc.count()) === 0) {
            failures.push(`${step.id}: ไม่พบ ${m.sel}`);
            marks.push(null);
            continue;
          }
          let box = await loc.boundingBox();
          // checkbox/สวิตช์ (input จริงเล็กหรือซ่อนอยู่ใต้ตัวสวิตช์) → ใช้กรอบของ label ที่ครอบแทน
          const isToggle = await loc.evaluate((el) => el.tagName === 'INPUT' && ['checkbox', 'radio'].includes(el.type));
          if (!box || box.width < 2 || box.height < 2 || isToggle) {
            box = await loc.evaluate((el) => {
              const host = el.closest('label') || el.parentElement;
              const r = host.getBoundingClientRect();
              return { x: r.left, y: r.top, width: r.width, height: r.height };
            });
          }
          const x1 = Math.max(0, box.x);
          const y1 = Math.max(0, box.y);
          const x2 = Math.min(VIEW.width, box.x + box.width);
          const y2 = Math.min(VIEW.height, box.y + box.height);
          if (x2 <= x1 || y2 <= y1) {
            failures.push(`${step.id}: ${m.sel} อยู่นอกจอ`);
            marks.push(null);
            continue;
          }
          const pct = (v, total) => Math.round((v / total) * 10000) / 100;
          marks.push({ x: pct(x1, VIEW.width), y: pct(y1, VIEW.height), w: pct(x2 - x1, VIEW.width), h: pct(y2 - y1, VIEW.height) });
        }

        const png = await page.screenshot({ type: 'png' });
        const webp = await toWebp(page, png);
        fs.writeFileSync(path.join(imageDir, `${step.id}.webp`), webp);
        shots[step.id] = {
          image: `images/classroom/guides/${slug}/${step.id}.webp`,
          width: Math.round(VIEW.width * SCALE),
          height: Math.round(VIEW.height * SCALE),
          marks,
        };
        console.log(`✓ ${step.id} (${Math.round(webp.length / 1024)}KB, ${marks.filter(Boolean).length}/${marks.length} จุด)`);
      } catch (e) {
        failures.push(`${step.id}: ${e.message.split('\n')[0]}`);
        console.log(`✗ ${step.id}: ${e.message.split('\n')[0]}`);
      }
      await page.close();
    }
  }

  await browser.close();

  const ordered = {};
  for (const k of Object.keys(shots).sort()) ordered[k] = shots[k];
  fs.writeFileSync(shotsFile, `${JSON.stringify(ordered, null, 2)}\n`);

  if (failures.length) {
    console.error(`\nมีจุดที่ต้องแก้ ${failures.length} รายการ:\n- ${failures.join('\n- ')}`);
    process.exit(2);
  }
  console.log('\nเสร็จ — ตรวจภาพใน public/images/classroom/guides/' + slug);
})();
