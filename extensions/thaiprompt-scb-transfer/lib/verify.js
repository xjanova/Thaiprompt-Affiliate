/**
 * ตรวจไฟล์ .txt จากเทมเพลต SCB กับรอบโอนใน Thaiprompt
 *
 * SCB ไม่ได้เผยแพร่โครงสร้างไฟล์ จึงตรวจได้แค่ว่ามีข้อมูลของรอบนี้ครบหรือไม่
 * ตรวจไม่ได้ว่ามีแถวเกินมา — คนต้องเทียบจำนวนและยอดรวมในหน้า SCB ก่อนอนุมัติทุกครั้ง
 */
(() => {
  const MAX_BYTES = 2 * 1024 * 1024;

  /** ไฟล์อาจเป็น UTF-8 หรือ TIS-620 แต่ข้อมูลที่ตรวจเป็น ASCII ล้วน อ่านทีละไบต์จึงใช้ได้ทั้งสองแบบ */
  const toText = (bytes) => {
    let text = '';
    for (let i = 0; i < bytes.length; i += 8192) text += String.fromCharCode(...bytes.subarray(i, i + 8192));
    return text;
  };

  const countOf = (text, needle) => text.split(needle).length - 1;

  /** ยอดอาจเขียนเป็น 1234.50, 1,234.50, 1234.5 หรือหน่วยสตางค์ 123450 */
  const amountForms = (amount) => {
    const fixed = Number(amount).toFixed(2);
    const [baht, satang] = fixed.split('.');
    return [fixed, `${baht.replace(/\B(?=(\d{3})+$)/g, ',')}.${satang}`, String(Number(fixed)), baht + satang];
  };

  /** @returns {{errors: string[], warnings: string[]}} errors = ห้ามส่ง · warnings = ให้คนตรวจเอง */
  function verify(bytes, batch) {
    const errors = [];
    const warnings = [];
    if (!bytes.length) return { errors: ['ไฟล์ว่างเปล่า'], warnings };
    if (bytes.length > MAX_BYTES) return { errors: ['ไฟล์ใหญ่ผิดปกติ'], warnings };

    const text = toText(bytes);
    if (text.startsWith('PK')) return { errors: ['นี่คือไฟล์ Excel ต้องใช้ไฟล์ .txt ที่ได้จากปุ่ม Generate Text File'], warnings };
    if (!text.includes(batch.payer)) errors.push('ไม่พบเลขบัญชีบริษัทที่ตัดเงิน');

    const wanted = new Map();
    for (const item of batch.items) wanted.set(item.account, (wanted.get(item.account) || 0) + 1);
    const missing = [...wanted].filter(([account, times]) => countOf(text, account) < times).map(([account]) => account);
    if (missing.length) errors.push(`ไม่พบบัญชีผู้รับ ${missing.length} บัญชี: ${missing.slice(0, 5).join(', ')}`);

    // คนรับชุดเดิมอาจอยู่หลายรอบ — ต้องมีเลขอ้างอิงของรอบนี้ ไม่งั้นอาจเป็นไฟล์เก่า
    const missingRefs = batch.items.filter((item) => !text.includes(item.ref));
    if (!text.includes(batch.ref) && missingRefs.length) {
      errors.push('ไม่พบเลขอ้างอิงของรอบนี้ อาจเป็นไฟล์ของรอบอื่น');
    }

    const oddAmounts = batch.items.filter((item) => !amountForms(item.amount).some((form) => text.includes(form)));
    if (oddAmounts.length) warnings.push(`หายอดโอนในไฟล์ไม่เจอ ${oddAmounts.length} รายการ: ${oddAmounts.slice(0, 5).map((i) => i.ref).join(', ')}`);

    return { errors, warnings };
  }

  const baht = (n) => '฿' + Number(n).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  /** กล่องลอยใน shadow DOM — ไม่ปนกับสไตล์ของหน้าเว็บ และใส่ข้อความด้วย textContent เท่านั้น */
  function panel(title) {
    const host = document.createElement('div');
    const root = host.attachShadow({ mode: 'closed' });
    const style = document.createElement('style');
    style.textContent = `
      .box{position:fixed;right:16px;bottom:16px;z-index:2147483647;width:min(340px,calc(100vw - 32px));max-height:80vh;overflow:auto;box-sizing:border-box;
        padding:16px;border-radius:14px;background:#0f1b33;color:#f5f1e6;border:1px solid #c9a24b;font:15px/1.5 system-ui,sans-serif;box-shadow:0 10px 30px rgba(0,0,0,.35)}
      h2{margin:0 0 8px;font-size:16px;color:#e8c877} p{margin:6px 0} .bad{color:#ffb4a8} .warn{color:#ffd98a} .good{color:#a8e6b8}
      button,label.pick{display:block;width:100%;box-sizing:border-box;min-height:44px;margin-top:8px;padding:10px;border-radius:10px;border:1px solid #c9a24b;
        background:transparent;color:inherit;font:inherit;text-align:center;cursor:pointer}
      button.main{background:#c9a24b;color:#0f1b33;font-weight:700} button:disabled{opacity:.45;cursor:default}
      button:focus-visible,label.pick:focus-within{outline:2px solid #fff;outline-offset:2px}
      input[type=file]{position:absolute;opacity:0;width:1px;height:1px} label.ack{display:flex;gap:8px;margin-top:8px}`;
    const box = document.createElement('div');
    box.className = 'box';
    box.setAttribute('role', 'region');
    box.setAttribute('aria-label', title);
    const body = document.createElement('div');
    body.setAttribute('aria-live', 'polite');
    const h = document.createElement('h2');
    h.textContent = title;
    box.append(h, body);
    root.append(style, box);
    document.documentElement.append(host);

    const add = (tag, text, cls) => {
      const el = document.createElement(tag);
      if (cls) el.className = cls;
      el.textContent = text;
      body.append(el);
      return el;
    };
    return {
      clear: () => body.replaceChildren(),
      line: (text, cls) => add('p', text, cls),
      button: (text, onClick, main) => {
        const b = add('button', text, main ? 'main' : '');
        b.type = 'button';
        b.addEventListener('click', onClick);
        return b;
      },
      body,
      remove: () => host.remove(),
    };
  }

  globalThis.TpScb = { verify, panel, baht };
})();
