/**
 * 📸 ถ่ายภาพหน้าจอจริงพร้อมเลขกำกับ สำหรับคู่มือแบบ "1 หน้าจอ = 1 บท" (resources/classroom-guides/{slug}.json ที่มี topics)
 *
 * ทำอะไร:
 *   - เปิดหน้าของแต่ละบทด้วยบัญชีตัวอย่าง (จอมือถือ 390×844)
 *   - หาจุด data-tour ตามบทสอนของน้อง Eve (resources/eve-tours) แล้วแบ่งเป็นหลายภาพให้เห็นครบทุกจุด
 *   - บันทึกตำแหน่งจุดเป็น % ของภาพ → หน้าเว็บและแอปวาดหมายเลขเอง หน้าจอเปลี่ยนก็ถ่ายใหม่แล้วเลขยังตรง
 *   - เขียน public/images/classroom/guides/{slug}/{topic}-{n}.webp + resources/classroom-guides/{slug}.shots.json
 *
 *   node scripts/classroom-guides/capture-topics.cjs <slug[,slug]|all> --base=http://127.0.0.1:8790[,http://127.0.0.1:8791] \
 *        --ids=/path/ids.json [--only=topic,topic]
 *
 * บทของแอปมือถือ (topics ที่มี `screen`): ใส่ --app=http://127.0.0.1:8099 --tokens=/path/tokens.json
 *   - 8099 = แอปที่ build ด้วย `npx expo export -p web` แล้วเสิร์ฟคู่กับ /api ของเว็บ local (จุดสอนของแอปออกเป็น data-tour เองบนเว็บ)
 *   - tokens.json = { อีเมลบัญชีตัวอย่าง: { token, user } } ใส่ลง localStorage แทนการล็อกอิน
 *   - `at` ในบท = จุดของบทสอนที่แอปยังไม่ได้ติดป้าย → ตัวเลือก (txt: tap: row: in: sec: css:) · shot.mode = โหมดการใช้งานที่เปิดแอปมาเจอ
 *
 * ต้องมีเว็บ local ที่ seed ข้อมูลสมมติแล้ว (seed-demo.php → seed-demo-lessons.php → seed-demo-guides.php) ห้ามถ่ายจาก prod
 */
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright-core');

const ROOT = path.resolve(__dirname, '..', '..');
const GUIDES = path.join(ROOT, 'resources', 'classroom-guides');
const args = Object.fromEntries(process.argv.slice(3).map((a) => a.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const BASES = (args.base || 'http://127.0.0.1:8790').split(',').map((b) => b.replace(/\/$/, ''));
const CHROME = args.chrome || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const PASSWORD = 'demo-pass-1234';
const ACCOUNTS = {
  seller: 'seller-demo@example.test', newshop: 'newshop-demo@example.test', buyer: 'buyer1-demo@example.test', buyer4: 'buyer4-demo@example.test',
  market: 'market-demo@example.test', rider: 'rider-demo@example.test', partner: 'partner-demo@example.com', newrider: 'newrider-demo@example.test',
  buyer2: 'buyer2-demo@example.test', team1: 'team1-demo@example.test', bigshop: 'bigshop-demo@example.test',
};
const VIEW = { width: 390, height: 844 };
const SCALE = 1.25;
const TOP = 74; // ใต้แถบหัวเว็บ
const BOTTOM = VIEW.height - 92; // เหนือแถบเมนูล่าง
const MAX_MARKS = 6;

const APP = (args.app || '').replace(/\/$/, '');
const TOKENS = args.tokens ? JSON.parse(fs.readFileSync(args.tokens, 'utf8')) : {};

const ids = args.ids ? JSON.parse(fs.readFileSync(args.ids, 'utf8')) : {};
const only = args.only ? new Set(args.only.split(',')) : null;

const tours = {};
for (const group of fs.readdirSync(path.join(ROOT, 'resources', 'eve-tours'))) {
  const dir = path.join(ROOT, 'resources', 'eve-tours', group);
  if (!fs.statSync(dir).isDirectory()) continue;
  for (const f of fs.readdirSync(dir)) {
    const t = JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8'));
    tours[t.id] = t;
  }
}

const slugs = process.argv[2] === 'all'
  ? fs.readdirSync(GUIDES).filter((f) => f.endsWith('.json') && !f.endsWith('.shots.json')).map((f) => f.slice(0, -5))
  : (process.argv[2] || '').split(',').filter(Boolean);
const guides = {};
const jobs = [];
for (const slug of slugs) {
  const guide = JSON.parse(fs.readFileSync(path.join(GUIDES, `${slug}.json`), 'utf8'));
  if (!guide.topics) continue;
  const file = path.join(GUIDES, `${slug}.shots.json`);
  guides[slug] = { file, shots: fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {} };
  fs.mkdirSync(path.join(ROOT, 'public', 'images', 'classroom', 'guides', slug), { recursive: true });
  for (const topic of guide.topics) if (topic.shot && topic.shot.url && (!topic.screen || APP) && (!only || only.has(topic.slug))) jobs.push({ slug, topic });
}

const resolveUrl = (url) => url.replace(/\{([a-z_]+)\}/g, (_, k) => {
  if (!(k in ids)) throw new Error(`ids.json ไม่มี ${k}`);
  return String(ids[k]);
});
// ตัวเลือกจุดแบบอ่านง่ายสำหรับหน้าที่ยังไม่มี data-tour: btn:ข้อความบนปุ่ม · card:ข้อความหัวการ์ด · field:ชื่อช่อง · css:ตัวเลือกปกติ
const pct = (v, total) => Math.round((v / total) * 10000) / 100;

/** ซ่อนของลอยที่บังเนื้อหา และเปลี่ยนที่อยู่เครื่องทดลองเป็นที่อยู่เว็บจริง */
const tidy = (page) => page.evaluate(() => {
  document.querySelectorAll('.tp-cookie').forEach((el) => el.remove());
  document.querySelectorAll('button, a, div').forEach((el) => {
    if (!/^\s*(🔔\s*)?(น้อง Eve|สอนการใช้งานหน้านี้|เปิดเสียงแจ้งเตือน|มีออเดอร์ใหม่)/.test(el.innerText || '')) return;
    for (let n = el; n && n !== document.body; n = n.parentElement) {
      if (getComputedStyle(n).position === 'fixed') { n.style.display = 'none'; return; }
    }
  });
  const site = (t) => t.split(location.origin).join('https://main.thaiprompt.online');
  const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (walk.nextNode()) if (walk.currentNode.nodeValue.includes(location.origin)) walk.currentNode.nodeValue = site(walk.currentNode.nodeValue);
  document.querySelectorAll('input').forEach((el) => { if ((el.value || '').includes(location.origin)) el.value = site(el.value); });
  if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
});

/** ตำแหน่งของทุกจุดในหน้า (null = ไม่เห็นบนจอนี้) */
const measure = (page, targets, isApp = false) => page.evaluate(([list, app]) => list.map(({ id, sel }) => {
  const [, kind, text] = /^(btn|card|field|txt|tap|sec|row|in|css):([\s\S]+)$/.exec(sel) || [];
  const says = (e) => (e.innerText || '').trim().replace(/\s+/g, ' ').startsWith(text);
  const scroller = document.querySelector('[data-cx-scroll]');
  // แอป: ตัวหนังสือที่เล็กที่สุดที่ขึ้นต้นด้วยข้อความนี้ แล้วไล่ขึ้นไปหากรอบที่ครอบอยู่
  const said = () => [...document.querySelectorAll('div[dir], span[dir], h1, h2, h3')].filter((e) => says(e) && e.innerText.length < text.length + 80 && e.getBoundingClientRect().width > 2).sort((a, b) => a.innerText.length - b.innerText.length);
  const up = (e, ok) => {
    for (let n = e; n && n !== document.body; n = n.parentElement) if (ok(n, getComputedStyle(n))) return n.offsetHeight < 620 ? n : e;
    return e;
  };
  const card = (e) => {
    for (let n = e; n && n.tagName !== 'MAIN' && n !== document.body; n = n.parentElement) {
      const c = getComputedStyle(n);
      if (n.offsetWidth > 120 && n.offsetHeight > 36 && parseFloat(c.borderRadius) >= 8 && (c.backgroundColor !== 'rgba(0, 0, 0, 0)' || c.backgroundImage !== 'none')) return n;
    }
    return e;
  };
  // หัวข้อที่เนื้อหาอยู่ในกล่องถัดไป: กรอบรวมหัวข้อกับกล่องถัดไป
  const section = (e) => {
    for (let n = e; n && n !== document.body; n = n.parentElement) {
      if (n.offsetHeight > 90) return n.offsetHeight < 620 ? n : e;
      if (n.nextElementSibling && n.nextElementSibling.offsetHeight > 40) { n.cxNext = n.nextElementSibling; return n; }
    }
    return e;
  };
  const list = {
    btn: () => [...document.querySelectorAll('main a, main button')].filter(says),
    card: () => [...document.querySelectorAll('main h1, main h2, main h3, main p, main span, main div')].filter((e) => says(e) && e.children.length < 3 && e.innerText.length < text.length + 60).map(card),
    field: () => [...document.querySelectorAll(`main [name="${text}"]`)].map((e) => (e.parentElement.querySelector('label') ? e.parentElement : e)),
    txt: () => said().map((e) => up(e, (n, c) => n.offsetWidth > 90 && n.offsetHeight > 40 && parseFloat(c.borderRadius) >= 8 && (c.backgroundColor !== 'rgba(0, 0, 0, 0)' || c.backgroundImage !== 'none' || parseFloat(c.borderWidth) > 0))),
    tap: () => { const all = said().map((e) => [e, e.closest('[role="button"], [role="link"], [tabindex="0"], a, button')]); return [...all.filter((x) => x[1]).map((x) => x[1]), ...all.filter((x) => !x[1]).map((x) => x[0])]; },
    sec: () => said().map(section),
    row: () => said().map((e) => up(e, (n) => n.offsetWidth > 300)),
    in: () => [...document.querySelectorAll('input, textarea')].filter((e) => (e.placeholder || '').startsWith(text)).map((e) => up(e, (n, c) => n !== e && parseFloat(c.borderRadius) >= 8)),
    css: () => [...document.querySelectorAll(text)],
  }[kind] || (() => [...document.querySelectorAll(sel)]);
  const el = list().find((e) => {
    const r = e.getBoundingClientRect();
    return r.width > 2 && r.height > 2 && getComputedStyle(e).visibility !== 'hidden' && r.right > 4 && r.left < innerWidth - 4;
  });
  if (!el) return null;
  let fixed = false;
  for (let n = el; n && n !== document.body; n = n.parentElement) if (getComputedStyle(n).position === 'fixed') fixed = true;
  if (scroller) fixed = !scroller.contains(el);
  else if (app) fixed = true;
  const a = el.getBoundingClientRect(), z = kind === 'sec' && el.cxNext ? el.cxNext.getBoundingClientRect() : a;
  const x = Math.min(a.left, z.left), w = Math.max(a.right, z.right) - x, h = Math.max(a.bottom, z.bottom) - a.top;
  return { id, fixed, x, y: a.top, w, h, docY: a.top + (scroller ? scroller.scrollTop : scrollY) };
}), [targets, isApp]);

/** แอปเลื่อนในกล่องของตัวเอง ไม่ใช่ทั้งหน้า — ทำเครื่องหมายกล่องที่ใหญ่ที่สุดไว้ */
const findScroller = (page) => page.evaluate(() => {
  document.querySelectorAll('[data-cx-scroll]').forEach((e) => e.removeAttribute('data-cx-scroll'));
  const size = (e) => { const r = e.getBoundingClientRect(); return r.width * r.height; };
  const best = [...document.querySelectorAll('div')].filter((e) => /auto|scroll/.test(getComputedStyle(e).overflowY) && e.offsetWidth > 300 && e.offsetHeight > 300 && e.scrollHeight > e.clientHeight + 12).sort((a, b) => size(b) - size(a))[0];
  if (!best) return null;
  best.setAttribute('data-cx-scroll', '1');
  // ช่วงที่มองเห็นจริงของกล่องเลื่อน (ไม่นับส่วนที่แถบหัวหรือแถบปุ่มล่างทับอยู่)
  const clear = (y) => [60, 330].every((x) => best.contains(document.elementFromPoint(x, y)));
  let from = 0, to = innerHeight - 1;
  while (from < innerHeight / 2 && !clear(from)) from += 2;
  while (to > innerHeight / 2 && !clear(to)) to -= 2;
  return { from, to, max: best.scrollHeight - best.clientHeight };
});

/** รอจนแอปโหลดข้อมูลครบ: ข้อความ/รูปบนจอไม่เปลี่ยน 2 วินาที และไม่มีคำว่ากำลังโหลด (นานสุด 25 วินาที) */
async function settled(page) {
  let last = '', same = 0;
  for (let i = 0; i < 50 && (same < 4 || i < 9); i++) {
    await page.waitForTimeout(500);
    const now = await page.evaluate(() => `${document.body.innerText.length}|${document.images.length}|${[...document.images].filter((x) => x.complete).length}|${/กำลังโหลด/.test(document.body.innerText)}|${document.querySelectorAll('[role="progressbar"]').length}`);
    same = now === last && now.includes('|false|0') ? same + 1 : 0;
    last = now;
  }
}

const scrollTo = (page, y) => page.evaluate((top) => {
  const box = document.querySelector('[data-cx-scroll]');
  if (box) box.scrollTop = Math.max(0, top); // แอปแทนที่ box.scrollTo ด้วยของตัวเอง จึงตั้งค่าตรงๆ
  else window.scrollTo({ top: Math.max(0, top), behavior: 'instant' });
}, y);

async function shoot(page) {
  const png = (await page.screenshot({ type: 'png' })).toString('base64');
  const data = await page.evaluate(async (b64) => {
    const img = new Image();
    img.src = `data:image/png;base64,${b64}`;
    await img.decode();
    const c = document.createElement('canvas');
    c.width = img.naturalWidth;
    c.height = img.naturalHeight;
    c.getContext('2d').drawImage(img, 0, 0);
    return c.toDataURL('image/webp', 0.7);
  }, png);
  return Buffer.from(data.split(',')[1], 'base64');
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME, headless: true });
  const failures = [];
  const notes = [];
  const warm = {};

  async function contextFor(base, account) {
    const key = `${base}|${account}`;
    if (warm[key]) return warm[key];
    if (base === APP) {
      const app = await browser.newContext({ viewport: VIEW, deviceScaleFactor: SCALE, locale: 'th-TH', timezoneId: 'Asia/Bangkok', colorScheme: 'light', geolocation: { latitude: 13.7391, longitude: 100.531 }, permissions: ['geolocation'] });
      const who = TOKENS[ACCOUNTS[account]];
      if (account !== 'guest' && !who) throw new Error(`tokens.json ไม่มี ${account}`);
      if (who) await app.addInitScript((x) => { localStorage.setItem('ss_auth_token', x.token); localStorage.setItem('ss_user_data', JSON.stringify(x.user)); }, who);
      // แอปรับเฉพาะรูปที่เป็น https — เซิร์ฟเวอร์ของแอปทดลองส่งรูปตัวอย่างเป็น https://demo.invalid/... แล้วแปลงกลับตรงนี้
      await app.route('https://demo.invalid/**', async (r) => r.fulfill({ response: await app.request.get(APP + new URL(r.request().url()).pathname) }));
      warm[key] = app;
      return app;
    }
    const ctx = await browser.newContext({ viewport: VIEW, deviceScaleFactor: SCALE, locale: 'th-TH', timezoneId: 'Asia/Bangkok', colorScheme: 'light', isMobile: true, hasTouch: true });
    await ctx.addInitScript(() => { try { localStorage.setItem('theme', 'light'); } catch (e) { /* ไม่มี storage */ } });
    if (account !== 'guest') {
      const p = await ctx.newPage();
      await p.goto(`${base}/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
      await p.fill('input[name=email], input[type=email]', ACCOUNTS[account]);
      await p.fill('input[name=password]', PASSWORD);
      await Promise.all([p.waitForNavigation({ timeout: 60000 }).catch(() => {}), p.press('input[name=password]', 'Enter')]);
      if (p.url().includes('/login')) throw new Error(`ล็อกอิน ${account} ไม่สำเร็จ`);
      await p.close();
    }
    warm[key] = ctx;
    return ctx;
  }

  async function run(site, { slug, topic }) {
    const shot = topic.shot;
    const base = topic.screen ? APP : site;
    let top = topic.screen ? 78 : TOP;
    let bottom = topic.screen ? VIEW.height - (shot.bar || 100) : BOTTOM;
    let max = Infinity;
    const ctx = await contextFor(base, shot.account || 'buyer');
    const page = await ctx.newPage();
    try {
      const url = resolveUrl(shot.url);
      if (topic.screen && shot.mode) await page.addInitScript(([id, mode]) => localStorage.setItem(`work_mode_${id}`, JSON.stringify({ mode, chosen: true, ready: [mode] })), [TOKENS[ACCOUNTS[shot.account]].user.id, shot.mode]);
      const res = await page.goto(base + url, { waitUntil: 'load', timeout: 60000 });
      if (!res || res.status() >= 400) throw new Error(`HTTP ${res && res.status()}`);
      const at = new URL(page.url());
      if (at.pathname !== url.split(/[?#]/)[0] && !shot.redirect) throw new Error(`ถูกพาไป ${at.pathname}`);
      await page.evaluate(() => document.fonts && document.fonts.ready);
      if (topic.screen) await settled(page); else await page.waitForTimeout(shot.wait || 900); // shot.wait = หน้าที่มีภาพเคลื่อนไหวตอนเปิด (เช่น ม่านโรงหนัง)
      for (const [sel, value] of shot.fill || []) await page.locator(sel).first().fill(value);
      for (const sel of shot.click || []) { await page.locator(sel).first().click({ timeout: 5000 }); await page.waitForTimeout(500); }
      await tidy(page);
      if (shot.hide) await page.addStyleTag({ content: `${shot.hide.join(',')} { display: none !important; }` });

      const kind = topic.screen ? 'app' : 'web';
      const steps = (topic.tours || []).flatMap((id) => (tours[id] ? tours[id].steps : []).filter((s) => !(topic.skip || []).includes(s.id)).map((s) => ({ id: `${id}#${s.id}`, sel: (topic.at || {})[s.id] ? topic.at[s.id] : s.target && s.target[kind] ? `[data-tour="${s.target[kind]}"]` : null, optional: s.optional })));
      const seen = new Set();
      const targets = [
        ...steps.filter((s) => s.sel && !seen.has(s.sel) && seen.add(s.sel)),
        ...(topic.marks || []).map((m, i) => ({ id: `mark#${i}`, sel: m.sel })),
      ];
      // แอปโชว์โครงหน้า (skeleton) ระหว่างรอข้อมูล ข้อความจึงนิ่งทั้งที่ยังโหลดไม่เสร็จ → รอจนเห็นจุดที่สอนอย่างน้อยหนึ่งจุด
      if (topic.screen && targets.length) {
        let late = false;
        for (let i = 0; i < 12 && !(await measure(page, targets, true)).some(Boolean); i++) { late = true; await page.waitForTimeout(1500); }
        if (late) { await settled(page); await tidy(page); }
      }
      const panels = [];
      const done = new Set();
      // shot.then = กดเปิดแท็บ/ฟอร์มทีละขั้น แล้วถ่ายเฉพาะจุดที่เพิ่งโผล่ (หน้าที่เนื้อหาซ่อนอยู่หลังปุ่ม)
      for (const press of [null, ...(shot.then || [])]) {
      if (press) {
        await scrollTo(page, 0);
        // ขั้นที่ต้องกรอกก่อนกด = { fill: [[ช่อง, ค่า]], click: ปุ่ม }
        for (const [sel, value] of press.fill || []) await page.locator(sel).first().fill(value);
        await page.locator(press.click || press).first().click({ timeout: 5000 });
        await page.waitForTimeout(700);
        await tidy(page);
      }
      if (topic.screen) {
        const box = await findScroller(page);
        if (box) { top = Math.max(box.from, 8); bottom = Math.min(box.to, VIEW.height - 4) - 14; max = box.max; }
      }
      const found = (await measure(page, targets, !!topic.screen)).filter((f) => f && !done.has(f.id));
      if (press && !found.length) continue;
      found.forEach((f) => done.add(f.id));

      const flow = found.filter((f) => !f.fixed).sort((a, b) => a.docY - b.docY || a.x - b.x);
      const fixed = found.filter((f) => f.fixed);
      const plan = [];
      while (flow.length) {
        const first = flow[0];
        const start = plan.length === 0 && first.docY + Math.min(first.h, 120) < bottom - 60 ? 0 : Math.min(max, first.docY - top - 14);
        const batch = [];
        while (flow.length && (batch.length < MAX_MARKS || start === max) && flow[0].docY + Math.min(flow[0].h, 110) <= start + bottom) batch.push(flow.shift());
        if (!batch.length) batch.push(flow.shift());
        const last = plan[plan.length - 1];
        if (last && Math.abs(last.start - start) < 40) { last.start = start; last.ids.push(...batch.map((b) => b.id)); } else plan.push({ start, ids: batch.map((b) => b.id) });
      }
      if (!plan.length) plan.push({ start: 0, ids: [] });
      plan[0].ids.push(...fixed.map((f) => f.id));

      for (const { start, ids: want } of plan) {
        await scrollTo(page, start);
        await page.waitForTimeout(350);
        const marks = (await measure(page, targets.filter((t) => want.includes(t.id)), !!topic.screen)).filter(Boolean).map((b) => {
          const x1 = Math.max(3, b.x - 5), y1 = Math.max(b.fixed ? 3 : top - 8, b.y - 5);
          const x2 = Math.min(VIEW.width - 3, b.x + b.w + 5), y2 = Math.min(b.fixed ? VIEW.height - 3 : bottom + 14, b.y + b.h + 5);
          return x2 - x1 < 6 || y2 - y1 < 8 ? null : { id: b.id, x: pct(x1, VIEW.width), y: pct(y1, VIEW.height), w: pct(x2 - x1, VIEW.width), h: pct(y2 - y1, VIEW.height) };
        }).filter(Boolean).sort((a, b) => a.y - b.y || a.x - b.x);
        if (marks.length < want.length) notes.push(`${slug}/${topic.slug}: กรอบหลุดจอ ${want.filter((w) => !marks.some((m) => m.id === w)).join(' ')}`);
        if (topic.screen && !marks.length) continue;
        const name = `${topic.slug}-${panels.length + 1}.webp`;
        fs.writeFileSync(path.join(ROOT, 'public', 'images', 'classroom', 'guides', slug, name), await shoot(page));
        panels.push({ image: `images/classroom/guides/${slug}/${name}`, width: Math.round(VIEW.width * SCALE), height: Math.round(VIEW.height * SCALE), marks });
      }
      }
      const missing = targets.filter((t) => !t.optional && !done.has(t.id)).map((t) => t.id.split('#').pop());
      if (missing.length) notes.push(`${slug}/${topic.slug}: ไม่เห็นบนจอ ${missing.join(' ')}`);
      for (let n = panels.length + 1; ; n++) {
        const old = path.join(ROOT, 'public', 'images', 'classroom', 'guides', slug, `${topic.slug}-${n}.webp`);
        if (!fs.existsSync(old)) break;
        fs.unlinkSync(old);
      }
      guides[slug].shots[topic.slug] = { panels };
      console.log(`✓ ${slug}/${topic.slug} ${panels.length} ภาพ ${panels.reduce((n, p) => n + p.marks.length, 0)} จุด`);
    } catch (e) {
      failures.push(`${slug}/${topic.slug}: ${e.message.split('\n')[0]}`);
    }
    await page.close();
  }

  // แบ่งงานตามบัญชี: บัญชีเดียวกันอยู่ต่อกันในเซิร์ฟเวอร์เดียว (ล็อกอินน้อยครั้ง)
  jobs.sort((a, b) => (a.topic.shot.account || '').localeCompare(b.topic.shot.account || ''));
  const size = Math.ceil(jobs.length / BASES.length) || 1;
  await Promise.all(BASES.map(async (base, i) => {
    for (const job of jobs.slice(i * size, (i + 1) * size)) await run(base, job);
  }));
  await browser.close();

  for (const { file, shots } of Object.values(guides)) {
    const sorted = {};
    for (const k of Object.keys(shots).sort()) sorted[k] = shots[k];
    fs.writeFileSync(file, `${JSON.stringify(sorted, null, 1)}\n`);
  }
  if (notes.length) console.log(`\nจุดที่ไม่เห็นบนจอ (อธิบายเป็นข้อความแทน):\n- ${notes.join('\n- ')}`);
  if (failures.length) {
    console.error(`\nมีจุดที่ต้องแก้ ${failures.length} รายการ:\n- ${failures.join('\n- ')}`);
    process.exit(2);
  }
})();
