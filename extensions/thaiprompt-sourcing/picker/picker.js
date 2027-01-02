/**
 * ปุ่มและช่องติ๊กบนหน้า Lazada: คนเปิดดูสินค้าอยู่แล้วเลือกเข้าร้านได้เลย
 *
 * - หน้าสินค้า: แผงบอกทุนจริง ราคาขาย กำไร และปุ่ม "เพิ่มสินค้าชนิดนี้"
 * - หน้าค้นหา หมวด ร้านค้า หน้าแรก: ช่องติ๊กบนสินค้าทุกชิ้น เลือกได้หลายชิ้นแล้วกดเพิ่มครั้งเดียว
 *
 * ทุกอย่างอยู่ใน closed shadow DOM และรับเฉพาะการกดของคนจริง หน้าเว็บจึงกดแทนหรืออ่านทุนกับกำไรไม่ได้
 * โทเคนไม่เคยเข้ามาที่นี่ ส่งแค่รหัสสินค้าให้ background.js ทำต่อ
 */
(() => {
  const PRODUCT_PATH = /-i(\d{5,20})(?:-s\d+)?\.html$/;
  const CARD = '[data-qa-locator="product-item"][data-item-id]';
  // ป้าย LazSelects: ซื้อได้เฉพาะในแอป Lazada หน้าเว็บสั่งไม่ได้
  const APP_ONLY = /คัดสรรด้วยใจ Lazada|Selected by Lazada/i;
  const POLL_MS = 12_000;
  // เว็บเราจำกัดจำนวนคำขอรวมกับเครื่องที่รับงานอยู่ หน้า Lazada ขยับตลอดจึงต้องเว้นจังหวะเอง
  const CHECK_GAP_MS = 3_000;
  const CHECK_RETRY_MS = 30_000;

  const CSS = `
    :host { all: initial; }
    * { box-sizing: border-box; margin: 0; }
    [hidden] { display: none !important; }
    .dock, .tick, .tag, button, select {
      font: 14px/1.5 "Leelawadee UI", "Noto Sans Thai", "Segoe UI", system-ui, sans-serif;
    }
    .dock {
      position: fixed; left: 16px; bottom: 16px; z-index: 2147483000;
      width: 340px; max-width: calc(100vw - 32px); max-height: calc(100vh - 32px); overflow: auto;
      background: #fff; color: #16302f; border: 1px solid #c3d3d1; border-radius: 14px;
      box-shadow: 0 10px 32px rgba(10, 40, 38, 0.24);
    }
    .dock.small { width: auto; border-radius: 22px; }
    .head { display: flex; align-items: center; gap: 8px; padding: 8px 8px 8px 14px; }
    .head strong { flex: 1; font-size: 15px; }
    .part { padding: 12px 14px 14px; border-top: 1px solid #d8e2e1; display: grid; gap: 10px; }
    .rows { display: grid; grid-template-columns: 1fr auto; gap: 3px 12px; }
    .rows dd { text-align: right; font-variant-numeric: tabular-nums; }
    .rows .key { font-weight: 700; }
    .note { font-size: 13px; color: #566b6a; }
    .say { font-weight: 600; overflow-wrap: anywhere; }
    .say[data-tone="good"] { color: #15803d; }
    .say[data-tone="bad"] { color: #b42318; }
    .say[data-tone="wait"] { color: #a15c07; }
    .line { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    button {
      min-height: 40px; padding: 7px 14px; border: 1px solid #0f766e; border-radius: 9px;
      background: #fff; color: #0f766e; font-weight: 600; cursor: pointer;
    }
    button:hover { background: #ecf6f5; }
    button.main { width: 100%; min-height: 46px; background: #0f766e; color: #fff; font-size: 16px; }
    button.main:hover { background: #0b5f59; }
    button:disabled { opacity: 0.55; cursor: default; }
    button.plain { border-color: transparent; min-width: 40px; }
    select {
      width: 100%; min-height: 40px; padding: 6px 10px; border: 1px solid #7d9290; border-radius: 9px;
      background: #fff; color: #16302f;
    }
    a { color: #0f766e; font-weight: 600; }
    :focus-visible { outline: 3px solid #0f766e; outline-offset: 2px; }

    .tick {
      position: absolute; top: 6px; left: 6px; z-index: 5; min-height: 0; width: 40px; height: 40px; padding: 0;
      display: grid; place-items: center; border: 2px solid #0f766e; border-radius: 10px;
      background: rgba(255, 255, 255, 0.95); box-shadow: 0 2px 8px rgba(0, 0, 0, 0.24);
    }
    .tick::after { content: ""; width: 9px; height: 17px; margin-top: -4px; border: solid #0f766e; border-width: 0 3px 3px 0; transform: rotate(45deg); opacity: 0; }
    .tick:hover::after { opacity: 0.35; }
    .tick[aria-checked="true"], .tick[aria-checked="true"]:hover { background: #0f766e; }
    .tick[aria-checked="true"]::after { border-color: #fff; opacity: 1; }
    .tag {
      position: absolute; top: 6px; left: 6px; z-index: 5; max-width: calc(100% - 12px); padding: 2px 9px; border-radius: 8px;
      font-size: 13px; font-weight: 600; color: #fff; background: #0f766e; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.24);
    }
    .tick:not([hidden]) + .tag { left: 52px; max-width: calc(100% - 58px); }
    .tag[data-state="queued"] { background: #a15c07; }
    .tag[data-state="failed"] { background: #b42318; }
    .tag[data-state="stopped"], .tag[data-state="app"] { background: #566b6a; }
  `;
  const sheet = new CSSStyleSheet();
  sheet.replaceSync(CSS);

  let connected = false;
  let max = 50;
  let picked = new Set();
  let small = false;
  let categories = [];
  let productId = null; // สินค้าของหน้านี้ (หน้าสินค้าเท่านั้น)
  const known = new Map(); // id → {state, price, note, url} จากเว็บเรา ไม่มีข้อมูล = null
  const cards = new Map(); // กรอบสินค้าบนหน้า → {id, appOnly, place, host, tick, tag}

  // ---------------------------------------------------------------- เครื่องมือ

  async function send(command, values = {}) {
    let answer;
    try {
      answer = await chrome.runtime.sendMessage({ command, ...values });
    } catch {
      throw new Error('ส่วนขยายเพิ่งอัปเดตหรือปิดไป กรุณาโหลดหน้านี้ใหม่');
    }
    if (!answer?.ok) throw new Error(answer?.error || 'ส่วนขยายไม่ตอบสนอง กรุณาโหลดหน้านี้ใหม่');
    return answer.value;
  }

  function make(tag, className = '', text = '') {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;
    if (tag === 'button') node.type = 'button';
    return node;
  }

  /** รับเฉพาะการกดของคน และไม่ให้การกดทะลุไปเปิดลิงก์สินค้าที่อยู่ข้างใต้ */
  function onPress(node, action) {
    node.addEventListener('click', (event) => {
      event.preventDefault();
      event.stopPropagation();
      if (event.isTrusted) action();
    });
  }

  function shadowHost() {
    const host = document.createElement('div');
    const root = host.attachShadow({ mode: 'closed' });
    root.adoptedStyleSheets = [sheet];
    return { host, root };
  }

  function say(node, text, tone = '') {
    node.textContent = text;
    node.dataset.tone = tone;
    node.hidden = !text;
  }

  const baht = (value) => `฿${Number(value).toLocaleString('th-TH', { maximumFractionDigits: 2 })}`;
  const range = ([low, high]) => (low === high ? baht(low) : `${baht(low)} ถึง ${baht(high)}`);

  /** ราคาขายในร้านของสินค้าที่มีอยู่แล้ว (หลายตัวเลือกราคาไม่เท่ากัน = บอกเป็นช่วง) */
  const shopPrice = (item) => (item?.price ? range([item.price, item.priceMax ?? item.price]) : '');

  function idFromUrl(value) {
    try {
      const url = new URL(value, location.href);
      return /(^|\.)lazada\.co\.th$/.test(url.hostname) ? url.pathname.match(PRODUCT_PATH)?.[1] ?? null : null;
    } catch {
      return null;
    }
  }

  // ---------------------------------------------------------------- แผงมุมซ้ายล่าง

  const dock = shadowHost();
  const ui = {
    box: make('section', 'dock'),
    title: make('strong', '', 'เลือกสินค้าเข้าร้าน'),
    toggle: make('button', 'plain'),
    setup: make('div', 'part'),
    product: make('div', 'part'),
    rows: make('dl', 'rows'),
    basis: make('p', 'note'),
    productCategory: make('select'),
    productSay: make('p', 'say'),
    productLink: make('a', '', 'เปิดในหลังบ้าน'),
    add: make('button', 'main', 'เพิ่มสินค้าชนิดนี้'),
    list: make('div', 'part'),
    count: make('p', 'say'),
    all: make('button', '', 'เลือกทั้งหน้า'),
    clear: make('button', '', 'ล้างที่เลือก'),
    listCategory: make('select'),
    listSay: make('p', 'say'),
    addAll: make('button', 'main'),
  };

  function buildDock() {
    ui.box.setAttribute('aria-label', 'เลือกสินค้าเข้าร้าน Thaiprompt');
    ui.productCategory.setAttribute('aria-label', 'หมวดในร้าน');
    ui.listCategory.setAttribute('aria-label', 'หมวดในร้านของสินค้าที่เลือก');
    for (const node of [ui.productSay, ui.listSay, ui.count]) node.setAttribute('role', 'status');
    ui.productLink.target = '_blank';
    ui.productLink.rel = 'noopener noreferrer';

    const head = make('div', 'head');
    head.append(ui.title, ui.toggle);
    const setup = make('button', 'main', 'เปิดหน้าตั้งค่า');
    ui.setup.append(make('p', '', 'ยังไม่ได้เชื่อมต่อกับเว็บ ใส่โทเคนในหน้าตั้งค่าก่อน แล้วโหลดหน้านี้ใหม่'), setup);
    ui.product.append(ui.rows, ui.basis, ui.productCategory, ui.productSay, ui.productLink, ui.add);
    const tools = make('div', 'line');
    tools.append(ui.all, ui.clear);
    ui.list.append(ui.count, tools, ui.listCategory, ui.listSay, ui.addAll);
    ui.box.append(head, ui.setup, ui.product, ui.list);
    dock.root.append(ui.box);
    say(ui.productSay, '');
    say(ui.listSay, '');

    onPress(ui.toggle, () => {
      small = !small;
      drawDock();
      send('pickSmall', { small }).catch(() => {});
    });
    onPress(setup, () => send('pickOptions').catch((error) => { ui.setup.firstChild.textContent = error.message; }));
    onPress(ui.add, () => (preview.quote ? addProduct() : loadPreview()));
    onPress(ui.all, () => change({ add: tickable().filter((id) => !picked.has(id)) }));
    onPress(ui.clear, () => change({ clear: true }));
    onPress(ui.addAll, addPicked);
    document.documentElement.append(dock.host);
  }

  function drawDock() {
    const free = tickable();
    ui.box.hidden = connected && !productId && !cards.size && !picked.size;
    ui.box.classList.toggle('small', small);
    ui.title.textContent = small && picked.size ? `เลือกแล้ว ${picked.size} ชิ้น` : 'เลือกสินค้าเข้าร้าน';
    ui.toggle.textContent = small ? 'เปิด' : 'ย่อ';
    ui.toggle.setAttribute('aria-expanded', String(!small));
    ui.setup.hidden = small || connected;
    ui.product.hidden = small || !connected || !productId;
    // หน้าสินค้ามีสินค้าแนะนำให้ติ๊กด้วย แต่ยังไม่ติ๊กก็ไม่ต้องกินที่
    ui.list.hidden = small || !connected || (productId ? !picked.size && !ui.listSay.textContent : false);
    say(ui.count, picked.size ? `เลือกแล้ว ${picked.size} ชิ้น` : 'ติ๊กที่มุมรูปสินค้าที่ต้องการ', '');
    ui.all.hidden = !free.some((id) => !picked.has(id));
    ui.clear.hidden = ui.addAll.hidden = !picked.size;
    ui.listCategory.hidden = !picked.size || Boolean(productId);
    ui.addAll.disabled = adding;
    ui.addAll.textContent = adding ? 'กำลังเพิ่ม' : `เพิ่มสินค้าที่เลือก ${picked.size} ชิ้น`;
  }

  function drawCategories() {
    const guess = categories.find(({ id }) => id === preview.quote?.category_id)?.name;
    const labels = [[ui.productCategory, guess ? `หมวด: ${guess} (ระบบเลือกให้)` : 'หมวด: ให้ระบบเลือก'], [ui.listCategory, 'หมวด: ให้ระบบเลือกทีละชิ้น']];
    for (const [select, automatic] of labels) {
      const chosen = select.value;
      select.replaceChildren(new Option(automatic, ''), ...categories.map(({ id, name }) => new Option(name, id)));
      select.value = categories.some(({ id }) => String(id) === chosen) ? chosen : '';
    }
  }

  const categoryOf = (select) => (select.value ? Number(select.value) : null);

  // ---------------------------------------------------------------- หน้าสินค้า

  let preview = { id: null, quote: null, busy: false, error: null, done: null };

  async function loadPreview() {
    const id = productId;
    preview = { id, quote: null, busy: true, error: null, done: null };
    drawProduct();
    let next;
    try {
      next = { quote: await send('pickPreview', { id }), error: null };
    } catch (error) {
      next = { quote: null, error: error.message };
    }
    // เปลี่ยนไปหน้าสินค้าอื่นระหว่างรอ ผลเก่าไม่ใช่ของหน้านี้แล้ว
    if (preview.id !== id || productId !== id) return;
    preview = { ...preview, ...next, busy: false };
    drawCategories();
    drawProduct();
  }

  async function addProduct() {
    const id = productId;
    if (preview.busy) return;
    preview = { ...preview, busy: true, error: null, done: null };
    drawProduct();
    try {
      const item = await send('pickAdd', { id, category: categoryOf(ui.productCategory) });
      if (item) known.set(id, item);
      picked.delete(id);
      if (productId !== id) return;
      preview = { ...preview, busy: false, done: item?.state === 'stopped' ? null : `ลงขายแล้ว ${shopPrice(item)}`.trim() };
    } catch (error) {
      if (productId !== id) return;
      preview = { ...preview, busy: false, error: error.message };
    }
    drawProduct();
    drawCards();
  }

  function drawProduct() {
    const { quote, busy, error, done } = preview;
    const item = known.get(productId);
    const inShop = item && ['selling', 'stopped'].includes(item.state);
    ui.rows.hidden = ui.basis.hidden = !quote;
    if (quote) {
      const rows = [
        ['ราคาตอนกดสั่งซื้อ', range(quote.cost)],
        ['ค่าส่งเต็ม', range(quote.shipping)],
        [quote.shipping_included ? 'ขายในร้าน รวมค่าส่ง' : 'ขายในร้าน ไม่รวมค่าส่ง', range(quote.price), 'key'],
        ['กำไรต่อชิ้น', range(quote.profit)],
      ];
      ui.rows.replaceChildren(...rows.flatMap(([name, value, className]) => [make('dt', className, name), make('dd', className, value)]));
      const options = quote.options > 1 ? ` จาก ${quote.options} ตัวเลือก` : '';
      const one = quote.selected;
      const opened = one ? ` แบบ ${one.name} ซื้อ ${baht(one.cost)} ค่าส่ง ${baht(one.shipping)} ขาย ${baht(one.price)} กำไร ${baht(one.profit)}` : '';
      const flash = quote.price_seconds ? ' ตอนนี้เป็นราคา Flash Sale หมดเวลาแล้วระบบจะตรวจราคาใหม่ให้เอง' : '';
      ui.basis.textContent = `ราคาจริงก่อนหักคูปองและส่วนลดค่าส่ง${options}${opened}${flash}`;
    }

    const failed = error || (quote?.problem ? `ลงขายไม่ได้: ${quote.problem}` : null);
    if (failed) say(ui.productSay, failed, 'bad');
    else if (busy) say(ui.productSay, quote ? 'กำลังเพิ่มเข้าร้าน' : 'กำลังอ่านราคาจริงจากหน้านี้', 'wait');
    else if (done) say(ui.productSay, done, 'good');
    else if (item?.state === 'selling') say(ui.productSay, `มีในร้านแล้ว ขาย ${shopPrice(item)}`, 'good');
    else if (item?.state === 'stopped') say(ui.productSay, `มีในร้านแล้วแต่หยุดขายอยู่${item.note ? `: ${item.note}` : ''}`, 'wait');
    else if (item?.state === 'queued') say(ui.productSay, 'อยู่ในคิวแล้ว กดเพิ่มเพื่อลงขายทันที', 'wait');
    else say(ui.productSay, '');

    ui.productLink.hidden = !item?.url;
    if (item?.url) ui.productLink.href = item.url;
    ui.productCategory.hidden = !quote || Boolean(quote.problem) || Boolean(inShop);
    ui.add.disabled = busy || Boolean(quote?.problem);
    ui.add.textContent = !quote && !busy ? 'อ่านราคาใหม่' : inShop ? 'อัปเดตราคาและสต็อก' : 'เพิ่มสินค้าชนิดนี้';
    drawDock();
  }

  // ---------------------------------------------------------------- ช่องติ๊กบนสินค้าแต่ละชิ้น

  const canTick = ({ id, appOnly }) => !appOnly && !['selling', 'stopped', 'queued'].includes(known.get(id)?.state);
  /** ใช้กับปุ่มเลือกทั้งหน้า ชิ้นที่เคยเพิ่มไม่ได้ต้องติ๊กเอง */
  const tickable = () => [...new Set([...cards.values()].filter((card) => canTick(card) && known.get(card.id)?.state !== 'failed').map(({ id }) => id))];

  /** กรอบสินค้าหนึ่งชิ้นบนหน้า: [ที่วางช่องติ๊ก, รหัสสินค้า] */
  function findCards() {
    const found = new Map();
    for (const card of document.querySelectorAll(CARD)) {
      if (/^\d{5,20}$/.test(card.dataset.itemId)) found.set(card, card.dataset.itemId);
    }
    for (const link of document.querySelectorAll('a[href*="-i"][href*=".html"]')) {
      if (link.closest(CARD)) continue;
      const id = idFromUrl(link.href);
      if (!id || id === productId) continue;
      // เอาเฉพาะลิงก์ที่เป็นการ์ดทั้งใบ ไม่ใช่รูปเล็กหรือข้อความ
      const { width, height } = link.getBoundingClientRect();
      if (width >= 120 && width <= 420 && height >= 170 && height <= 700) found.set(link, id);
    }
    return found;
  }

  function addCard(place, id) {
    const { host, root } = shadowHost();
    const card = { id, appOnly: false, place, host, tick: make('button', 'tick'), tag: make('span', 'tag') };
    card.tick.setAttribute('role', 'checkbox');
    root.append(card.tick, card.tag);
    onPress(card.tick, () => change(picked.has(card.id) ? { remove: [card.id] } : { add: [card.id] }));
    place.append(host);
    cards.set(place, card);
    return card;
  }

  function drawCard(card) {
    const item = known.get(card.id) ?? (card.appOnly ? { state: 'app', note: 'หน้าเว็บสั่งซื้อไม่ได้ จึงเพิ่มเข้าร้านไม่ได้' } : null);
    const labels = { selling: `ในร้าน ${shopPrice(item)}`, stopped: 'ในร้าน หยุดขาย', queued: 'รอคิว', failed: 'เพิ่มไม่ได้', app: 'ซื้อได้เฉพาะในแอป' };
    const name = card.place.querySelector('img[alt]')?.alt || `สินค้า ${card.id}`;
    card.tick.hidden = !canTick(card);
    card.tick.setAttribute('aria-checked', String(picked.has(card.id)));
    card.tick.setAttribute('aria-label', `เลือก ${name}`);
    card.tick.title = 'เลือกสินค้านี้เข้าร้าน';
    card.tag.hidden = !item;
    card.tag.dataset.state = item?.state ?? '';
    card.tag.textContent = item ? labels[item.state] ?? '' : '';
    card.tag.title = item?.note ?? '';
  }

  function drawCards() {
    for (const card of cards.values()) drawCard(card);
    drawDock();
  }

  let changes = 0;

  /** เปลี่ยนบนหน้าจอทันทีแล้วค่อยบันทึก คนติ๊กรัว ๆ จะได้ไม่ต้องรอ */
  async function change({ add = [], remove = [], clear = false }) {
    const turn = ++changes;
    if (clear) picked.clear();
    remove.forEach((id) => picked.delete(id));
    const fits = add.slice(0, Math.max(0, max - picked.size));
    fits.forEach((id) => picked.add(id));
    say(ui.listSay, fits.length < add.length ? `เลือกได้ครั้งละไม่เกิน ${max} ชิ้น` : '', 'wait');
    drawCards();
    try {
      const saved = await send('pickChange', { add: fits, remove, clear });
      if (turn === changes) picked = new Set(saved); // มีการติ๊กใหม่ระหว่างรอ ให้คำตอบของครั้งนั้นเป็นตัวจริง
    } catch (error) {
      say(ui.listSay, error.message, 'bad');
    }
    drawCards();
  }

  let adding = false;
  let sent = []; // ชิ้นที่เพิ่งส่งเข้าคิวจากหน้านี้ รอบอกผลเมื่อครบ

  async function addPicked() {
    if (adding || !picked.size) return;
    adding = true;
    say(ui.listSay, '');
    drawDock();
    const ids = [...picked];
    try {
      const result = await send('pickQueue', { ids, category: categoryOf(ui.listCategory) });
      picked = new Set(result.picked);
      sent = result.added ? ids : [];
      const skipped = result.skipped ? ` ข้าม ${result.skipped} ชิ้นที่มีอยู่แล้ว` : '';
      if (!result.added) say(ui.listSay, 'สินค้าที่เลือกอยู่ในร้านหรือในคิวแล้วทั้งหมด', 'wait');
      else if (result.machine) say(ui.listSay, `เข้าคิวแล้ว ${result.added} ชิ้น เสร็จในราว ${Math.max(1, result.minutes)} นาที${skipped} ใช้ราคาจริงจากหน้าสินค้า ไม่หักคูปอง`, 'good');
      else say(ui.listSay, `เข้าคิวแล้ว ${result.added} ชิ้น${skipped} แต่ตอนนี้ไม่มีเครื่องที่รับงานออนไลน์ จะเริ่มเมื่อเครื่องกลับมา`, 'wait');
      await check(ids);
    } catch (error) {
      say(ui.listSay, error.message, 'bad');
    } finally {
      adding = false;
      drawCards();
    }
  }

  // ---------------------------------------------------------------- สถานะจากเว็บเรา

  const asked = new Set();
  let checkTimer = 0;

  async function check(ids) {
    for (let i = 0; i < ids.length; i += 100) {
      const part = ids.slice(i, i + 100);
      const answer = await send('pickCheck', { ids: part });
      for (const id of part) {
        if (answer.items[id]) known.set(id, answer.items[id]);
        else known.delete(id);
      }
      if (JSON.stringify(answer.categories) !== JSON.stringify(categories)) {
        categories = answer.categories;
        drawCategories();
      }
    }
    drawCards();
    if (productId) drawProduct();
  }

  const onPage = () => [...new Set([...cards.values()].map(({ id }) => id).concat(productId ?? []))];

  /** ถามสถานะของชิ้นที่เพิ่งโผล่มาในหน้า */
  function checkNew(wait = 0) {
    if (checkTimer) return;
    checkTimer = setTimeout(async () => {
      const ids = onPage().filter((id) => !asked.has(id));
      let failed = null;
      if (ids.length) failed = await check(ids).then(() => null, (error) => error);
      if (failed) {
        // เพิ่มได้อยู่ แค่ยังบอกไม่ได้ว่าชิ้นไหนมีในร้านแล้ว
        if (!ui.listSay.textContent) say(ui.listSay, failed.message, 'bad');
        drawDock();
      } else {
        ids.forEach((id) => asked.add(id));
      }
      checkTimer = 0;
      if (ids.length) checkNew(failed ? CHECK_RETRY_MS : CHECK_GAP_MS);
    }, wait);
  }

  // ---------------------------------------------------------------- ตามหน้าเว็บที่เปลี่ยนไปเรื่อย ๆ

  function scan() {
    const id = /^\/products\//.test(location.pathname) ? idFromUrl(location.href) : null;
    if (id !== productId) {
      productId = id;
      ui.productCategory.value = '';
      if (id) loadPreview();
    }

    const found = findCards();
    for (const [place, card] of cards) {
      if (found.has(place) && card.host.isConnected) continue;
      card.host.remove();
      cards.delete(place);
    }
    for (const [place, cardId] of found) {
      const card = cards.get(place) ?? addCard(place, cardId);
      // Lazada ใช้กรอบเดิมกับสินค้าอื่นเมื่อเปลี่ยนหน้า
      card.id = cardId;
      card.appOnly = APP_ONLY.test(place.textContent);
      if (getComputedStyle(place).position === 'static') place.style.position = 'relative';
      drawCard(card);
    }
    drawDock();
    checkNew();
  }

  let waiting = 0;
  function scanSoon() {
    if (waiting) return;
    waiting = setTimeout(() => {
      waiting = 0;
      scan();
    }, 400);
  }

  /** ถามผลของชิ้นที่รอคิวอยู่ในหน้านี้ เฉพาะตอนที่คนดูอยู่ */
  async function checkQueued() {
    const isQueued = (id) => known.get(id)?.state === 'queued';
    const queued = [...new Set([...onPage(), ...sent])].filter(isQueued);
    if (!queued.length || document.visibilityState !== 'visible') return;
    try {
      await check(queued);
    } catch {
      return; // รอบหน้าค่อยถามใหม่
    }
    if (!sent.length || sent.some(isQueued)) return;
    const good = sent.filter((id) => known.get(id)?.state === 'selling').length;
    const bad = sent.length - good;
    say(ui.listSay, `เสร็จแล้ว อยู่ในร้าน ${good} ชิ้น${bad ? ` เพิ่มไม่ได้หรือหยุดขาย ${bad} ชิ้น ชี้ที่ป้ายบนรูปเพื่อดูเหตุผล` : ''}`, bad ? 'wait' : 'good');
    sent = [];
    drawDock();
  }

  /** กลับมาดูแท็บนี้: แท็บอื่นอาจติ๊กเพิ่มหรือเพิ่มเข้าร้านไปแล้ว */
  async function comeBack() {
    if (document.visibilityState !== 'visible') return;
    try {
      picked = new Set((await send('pickStart')).picked);
      drawCards();
    } catch {
      return; // ส่วนขยายถูกปิดหรืออัปเดต จะบอกตอนกดปุ่ม
    }
    await checkQueued();
  }

  async function poll() {
    await checkQueued();
    setTimeout(poll, POLL_MS);
  }

  async function start() {
    const context = await send('pickStart');
    if (!context.show) return; // แท็บที่ส่วนขยายใช้ทำงานเอง
    ({ connected, small, max } = context);
    picked = new Set(context.picked);
    buildDock();
    drawDock();
    if (!connected) return; // มีแค่แผงบอกวิธีเชื่อมต่อ
    drawCategories();
    scan();
    new MutationObserver(scanSoon).observe(document.documentElement, {
      childList: true, subtree: true, attributes: true, attributeFilter: ['data-item-id', 'href'],
    });
    globalThis.navigation?.addEventListener('currententrychange', scanSoon);
    document.addEventListener('visibilitychange', comeBack);
    setTimeout(poll, POLL_MS);
  }

  start().catch(() => {});
})();
