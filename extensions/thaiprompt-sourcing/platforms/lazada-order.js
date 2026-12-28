/**
 * สั่งซื้อที่ Lazada แทนคน: ที่อยู่ลูกค้า → สินค้าตรงตัวเลือก → ตรวจหน้าสรุปยอด → (ถ้าได้รับอนุญาต) กดสั่ง
 *
 * หลักที่ห้ามแก้
 *   - อ่านค่ากลับจากหน้าจริงแล้วเทียบทุกขั้น ไม่ตรงหรืออ่านไม่ได้ = หยุด ไม่เดา
 *   - จ่ายด้วยวอลเลตเท่านั้น Lazada เลือกเก็บเงินปลายทางไว้ให้ก่อนเสมอ ถ้าเผลอใช้ลูกค้าจะถูกเก็บเงินซ้ำ
 *   - กดปุ่มสั่งซื้อครั้งเดียว และหลังเว็บอนุญาตแล้วเท่านั้น
 *   - ไม่กรอกรหัสผ่าน PIN หรือ OTP เจอเมื่อไรให้คนทำต่อ
 */
import { JobError, sleep } from '../lib/util.js';
import { clearWorkerTab, openInWorkerTab } from '../lib/tab.js';

const BOOK_URL = 'https://member.lazada.co.th/address#/book';
const CREATE_URL = 'https://member.lazada.co.th/address#/create';
const POLL_MS = 500;

// ---------------------------------------------------------------- ฟังก์ชันล้วน

/** ตัดคำนำหน้าและช่องว่างของชื่อจังหวัด อำเภอ ตำบล เพื่อใช้เทียบ */
export function plainRegion(value) {
  return String(value ?? '').normalize('NFC').replace(/\s+/g, '').toLowerCase()
    .replace(/^(จังหวัด|อำเภอ|เขต|ตำบล|แขวง|จ\.|อ\.|ต\.|ข\.)/, '')
    .replace(/^กรุงเทพ(ฯ|มหานคร|มหานครฯ)?$/, 'กรุงเทพมหานคร');
}

/**
 * หาตัวเลือกที่ตรงกับชื่อที่ลูกค้ากรอก ตัวเลือกของ Lazada เป็น "ไทย/ English"
 * @returns {number} ลำดับ หรือ -1 เมื่อไม่พบหรือกำกวม
 */
export function matchRegion(options, wanted) {
  const name = plainRegion(wanted);
  if (!name) return -1;
  const sides = options.map((option) => String(option).split('/').map(plainRegion));
  const exact = sides.flatMap((side, i) => (side.includes(name) ? [i] : []));
  if (exact.length) return exact.length === 1 ? exact[0] : -1;
  // ลูกค้ากรอก "เมือง" แต่ Lazada ใช้ "เมืองเชียงใหม่"
  const loose = name === 'เมือง' ? sides.flatMap((side, i) => (side[0].startsWith('เมือง') ? [i] : [])) : [];
  return loose.length === 1 ? loose[0] : -1;
}

/** "฿1,234.50" → 1234.5 · อ่านไม่ออก = null */
export function readBaht(text) {
  const found = String(text ?? '').match(/^\s*฿\s*([\d,]+(?:\.\d+)?)\s*$/);
  return found ? Number(found[1].replace(/,/g, '')) : null;
}

const squash = (text) => String(text ?? '').normalize('NFC').replace(/\s+/g, '').toLowerCase();

/** มีข้อความนี้อยู่จริงโดยไม่ใช่ส่วนหนึ่งของ เลขอื่น ("9/1" ต้องไม่ตรงกับ "99/1") */
function hasWhole(text, part) {
  for (let at = text.indexOf(part); part && at >= 0; at = text.indexOf(part, at + 1)) {
    if (!/[\d/]/.test(text[at - 1] ?? '') && !/[\d/]/.test(text[at + part.length] ?? '')) return true;
  }
  return false;
}

/** ส่วนของที่อยู่บนหน้าที่ไม่ตรงกับผู้รับ (ชื่อส่วนเท่านั้น ไม่มีข้อมูลลูกค้า) */
export function addressDiff(shown, to) {
  const text = squash(shown?.text);
  const checks = {
    ชื่อ: squash(shown?.name) === squash(to.name),
    เบอร์โทร: String(shown?.phone ?? '').replace(/\D/g, '').replace(/^66(?=\d{9}$)/, '0') === to.phone,
    บ้านเลขที่: hasWhole(text, squash(to.line)),
    รหัสไปรษณีย์: hasWhole(text, to.postal_code),
    ตำบล: text.includes(plainRegion(to.sub_district)),
    อำเภอ: text.includes(plainRegion(to.district)),
    จังหวัด: text.includes(plainRegion(to.province)),
  };
  return Object.keys(checks).filter((name) => !checks[name]);
}

export function sameAddress(shown, to) {
  return addressDiff(shown, to).length === 0;
}

/** ข้อมูลที่ขาดของผู้รับ */
export function missingFields(to) {
  const names = {
    name: 'ชื่อผู้รับ', phone: 'เบอร์โทร', line: 'บ้านเลขที่', sub_district: 'ตำบล', district: 'อำเภอ', province: 'จังหวัด', postal_code: 'รหัสไปรษณีย์',
  };
  return Object.keys(names)
    .filter((key) => !String(to?.[key] ?? '').trim()
      || (key === 'phone' && !/^0\d{8,9}$/.test(to.phone)) || (key === 'postal_code' && !/^\d{5}$/.test(to.postal_code)))
    .map((key) => names[key]);
}

// ---------------------------------------------------------------- ฟังก์ชันที่ฉีดเข้าหน้าเว็บ (ห้ามอ้างตัวแปรข้างนอก)

function pageBook() {
  const rows = document.querySelectorAll('.next-table-body tr');
  if (!rows.length && !document.querySelector('.mod-address-book, .next-table')) return null;
  return [...rows].map((row) => {
    const cells = [...row.querySelectorAll('td')].map((cell) => cell.innerText.trim());
    return { name: cells[0], text: `${cells[1]} ${cells[2]}`, phone: cells[3] };
  });
}

function pageFormReady() {
  return Boolean(document.querySelector('.mod-address-form .mod-select-location-tree-1 .next-select'));
}

function pageFillText(values) {
  const set = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
  for (const [field, value] of Object.entries(values)) {
    const input = document.querySelector(`.mod-address-form .mod-input-${field} input`);
    if (!input) return `ไม่พบช่อง ${field}`;
    input.focus();
    set.call(input, value);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    input.blur();
    if (input.value !== value) return `กรอกช่อง ${field} ไม่ได้`;
  }
  return null;
}

function pageOpenSelect(level) {
  const box = document.querySelector(`.mod-address-form .mod-select-location-tree-${level} .next-select`);
  if (!box) return false;
  if (!box.classList.contains('opened')) box.click();
  return true;
}

function pageOptions() {
  return [...document.querySelectorAll('.next-overlay-wrapper .next-menu-item, .next-select-menu .next-menu-item')].map((item) => item.innerText.trim());
}

function pageChoose(text) {
  const item = [...document.querySelectorAll('.next-overlay-wrapper .next-menu-item, .next-select-menu .next-menu-item')]
    .find((entry) => entry.innerText.trim() === text);
  item?.click();
  return Boolean(item);
}

function pageSelected(level) {
  return document.querySelector(`.mod-address-form .mod-select-location-tree-${level} .next-select-inner`)?.innerText.trim() ?? '';
}

function pageSaveAddress() {
  document.querySelector('.mod-address-form .mod-address-tag-home')?.click();
  const button = document.querySelector('.mod-address-form .mod-address-form-btn');
  if (!button || button.disabled) return false;
  button.click();
  return true;
}

function pageFormErrors() {
  return [...document.querySelectorAll('.mod-address-form .mod-input span, .mod-address-form .mod-select > span:not(.next-select), .next-feedback-content')]
    .map((entry) => entry.innerText.trim()).filter(Boolean).join(' ').slice(0, 200);
}

function pageProduct() {
  let fields = null;
  try {
    fields = window.__moduleData__.data.root.fields;
  } catch {
    return null;
  }
  const input = document.querySelector('.next-number-picker-input input');
  const buy = [...document.querySelectorAll('button')].find((b) => /^(ซื้อสินค้า|ซื้อเลย|ซื้อทันที|ซื้อตอนนี้|buy now)$/i.test(b.innerText.trim()));
  const sku = String(fields?.primaryKey?.skuId ?? '');
  if (!fields?.skuInfos?.[sku]?.price?.salePrice?.value || !input) return null;
  return {
    itemId: String(fields.primaryKey?.itemId ?? ''),
    skuId: sku,
    skuCount: Object.keys(fields.skuInfos).filter((id) => id !== '0').length,
    title: String(fields.product?.title ?? ''),
    quantity: Number(input.value),
    max: Number(input.max) || null,
    canBuy: Boolean(buy) && !buy.disabled,
  };
}

function pageMoreQuantity() {
  const up = document.querySelector('.next-number-picker-handler-up');
  if (!up || /disabled/.test(up.className)) return false;
  up.click();
  return true;
}

function pageBuyNow() {
  const buy = [...document.querySelectorAll('button')].find((b) => /^(ซื้อสินค้า|ซื้อเลย|ซื้อทันที|ซื้อตอนนี้|buy now)$/i.test(b.innerText.trim()));
  buy?.click();
  return Boolean(buy);
}

function pageCheckout() {
  const text = (selector, root = document) => root.querySelector(selector)?.innerText.trim() ?? '';
  const total = text('.checkout-order-total-fee');
  if (!total || !document.querySelector('.payment-card-container .card-container')) return null;
  return {
    total,
    address: { name: text('.v2-address-title'), phone: text('.v2-mobile'), text: text('.v2-checkout-address-inner') },
    items: [...document.querySelectorAll('[id^="automation-link-from-title-to-prod-item"]')].map((entry) => entry.innerText.trim()),
    quantities: [...document.querySelectorAll('.item-quantity-value')].map((entry) => entry.innerText.trim()),
    cards: [...document.querySelectorAll('.payment-card-container .card-container')].map((card) => ({
      title: text('.card-title', card),
      selected: card.classList.contains('selected'),
      money: [...card.querySelectorAll('.card-complex-description-tail-text')].map((entry) => entry.innerText.trim()),
    })),
    buttons: [...document.querySelectorAll('.checkout-order-total div')].filter((d) => !d.childElementCount && /^(สั่งซื้อ|สั่งซื้อสินค้า|place order( now)?)$/i.test(d.innerText.trim())).length,
  };
}

function pageOpenAddresses() {
  const link = document.querySelector('.v2-title-wrapper-edit');
  link?.click();
  return Boolean(link);
}

function pageAddressList() {
  const items = document.querySelectorAll('.choose-address-wrapper .address-info-content');
  if (!items.length) return null;
  return [...items].map((item) => ({
    name: item.querySelector('.title')?.innerText.trim(),
    phone: item.querySelector('.mobile')?.innerText.trim(),
    text: `${item.querySelector('.addressInfo')?.innerText} ${item.querySelector('.postcode')?.innerText}`,
    checked: Boolean(item.querySelector('.next-checkbox.checked')),
  }));
}

function pagePickAddress(index) {
  const input = document.querySelectorAll('.choose-address-wrapper .address-info-content')[index]?.querySelector('input[type=checkbox]');
  input?.click();
  return Boolean(input);
}

function pageSavePickedAddress() {
  const button = document.querySelector('.choose-address-wrapper .mod-address-book-ft .next-btn-primary');
  button?.click();
  return Boolean(button);
}

function pageShowAllPayments() {
  const link = document.querySelector('.payment-card-header-action');
  link?.click();
  return Boolean(link);
}

function pagePickWallet() {
  const card = [...document.querySelectorAll('.payment-card-container .card-container')]
    .find((entry) => /^(วอลเล็ต|วอลเลต)\s*lazada$|^lazada wallet$/i.test(entry.querySelector('.card-title')?.innerText.trim() ?? ''));
  card?.click();
  return Boolean(card);
}

/** ปุ่มจ่ายเงินจริง เรียกจากที่เดียวคือหลังเว็บอนุญาต */
function pagePlaceOrder() {
  const buttons = [...document.querySelectorAll('.checkout-order-total div')]
    .filter((d) => !d.childElementCount && /^(สั่งซื้อ|สั่งซื้อสินค้า|place order( now)?)$/i.test(d.innerText.trim()));
  if (buttons.length !== 1) return false;
  buttons[0].click();
  return true;
}

function pageAfterOrder() {
  const text = document.body?.innerText ?? '';
  const paid = /ชำระเงินสำเร็จ|การชำระเงินเสร็จสมบูรณ์|ขอบคุณสำหรับ(การสั่งซื้อ|คำสั่งซื้อ)|payment successful|thank you for your (order|purchase)/i.test(text);
  const number = text.match(/(?:หมายเลข(?:คำ|รายการ)?สั่งซื้อ|เลขที่คำสั่งซื้อ|order (?:number|no\.?|id))[^\d]{0,15}(\d{10,20})/i);
  return {
    paid,
    orderNo: number?.[1] ?? null,
    needsPerson: Boolean(document.querySelector('input[type=password]')) || /\bOTP\b|รหัส PIN|รหัสยืนยัน/i.test(text),
  };
}

// ---------------------------------------------------------------- ตัวช่วยเดินหน้า

export function createOrderJob({ classifyUrl, isLazadaUrl, checkProductUrl }) {
  /** @param {number} deadline เวลาที่ต้องจบก่อนกดสั่ง */
  function walker(deadline) {
    let tabId = null;

    async function guard() {
      let tab;
      try {
        tab = await chrome.tabs.get(tabId);
      } catch {
        throw new JobError('network', 'แท็บทำงานถูกปิดระหว่างสั่งซื้อ');
      }
      if (classifyUrl(tab.url) === 'captcha') {
        throw new JobError('captcha', 'Lazada ขอให้ยืนยันตัวตนตอนสั่งซื้อ', 'https://www.lazada.co.th/');
      }
      if (/\/user\/login|\/login/.test(new URL(tab.url || 'about:blank').pathname)) {
        throw new JobError('login', 'Lazada บนเครื่องนี้หลุดออกจากระบบ กรุณาล็อกอินใหม่');
      }
      return tab;
    }

    async function run(func, ...args) {
      const job = chrome.scripting.executeScript({ target: { tabId }, world: 'MAIN', func, args }).catch(() => null);
      return (await Promise.race([job, sleep(8_000)]))?.[0]?.result ?? null;
    }

    return {
      async open(url) {
        tabId = await openInWorkerTab(url, isLazadaUrl);
        // หน้าที่ซ่อนอยู่ถูก Chrome หน่วงจนเมนูเลือกไม่เปิด
        await chrome.tabs.update(tabId, { active: true });
      },
      guard,
      run,
      /** รอจนฟังก์ชันคืนค่าที่ผ่านเงื่อนไข */
      async until(func, args, accept, failure, timeoutMs = 20_000) {
        const end = Math.min(deadline, Date.now() + timeoutMs);
        while (Date.now() < end) {
          await guard();
          const value = await run(func, ...args);
          if (value !== null && accept(value)) return value;
          await sleep(POLL_MS);
        }
        throw failure;
      },
    };
  }

  const inBook = (list, to) => list.findIndex((entry) => sameAddress(entry, to));

  /** ให้ที่อยู่ลูกค้ามีในสมุดที่อยู่ ไม่แก้หรือลบของเดิม และไม่ตั้งเป็นค่าเริ่มต้น */
  async function ensureAddress(web, to) {
    await web.open(BOOK_URL);
    const book = await web.until(pageBook, [], () => true, new JobError('timeout', 'เปิดสมุดที่อยู่ของ Lazada ไม่ทันเวลา'));
    if (inBook(book, to) >= 0) return;
    await sleep(1_500); // ตารางอาจขึ้นก่อนข้อมูล
    if (inBook((await web.run(pageBook)) ?? [], to) >= 0) return;

    await web.open(CREATE_URL);
    await web.until(pageFormReady, [], Boolean, new JobError('timeout', 'เปิดฟอร์มที่อยู่ของ Lazada ไม่ทันเวลา'));
    const levels = [['จังหวัด', to.province], ['อำเภอ', to.district], ['รหัสไปรษณีย์', to.postal_code], ['ตำบล', to.sub_district]];
    for (const [i, [label, wanted]] of levels.entries()) {
      const level = i + 1;
      const missing = new JobError('address', `ที่ Lazada ไม่มี${label} "${wanted}" ตามที่ลูกค้ากรอก กรุณาสั่งเอง`);
      await web.until(pageOpenSelect, [level], Boolean, missing, 8_000);
      const options = await web.until(pageOptions, [], (list) => matchRegion(list, wanted) >= 0, missing, 10_000);
      const text = options[matchRegion(options, wanted)];
      await web.run(pageChoose, text);
      await web.until(pageSelected, [level], (shown) => shown === text, new JobError('address', `เลือก${label}ที่ Lazada ไม่ได้`), 6_000);
      await sleep(800); // รอช่องถัดไปโหลดรายการของตัวเอง
    }
    // กรอกข้อความหลังสุด เพราะการเลือกจังหวัดวาดฟอร์มใหม่
    const failed = await web.run(pageFillText, { name: to.name, phone: to.phone, detailAddress: to.line });
    if (failed) throw new JobError('address', `กรอกที่อยู่ที่ Lazada ไม่ได้: ${failed}`);
    await sleep(500);
    if (!(await web.run(pageSaveAddress))) throw new JobError('address', 'กดบันทึกที่อยู่ที่ Lazada ไม่ได้');
    await sleep(3_000);
    const errors = await web.run(pageFormErrors);
    if (errors) throw new JobError('address', `Lazada ไม่รับที่อยู่นี้: ${errors}`);
    await web.open(BOOK_URL);
    await web.until(pageBook, [], (list) => inBook(list, to) >= 0,
      new JobError('address', 'บันทึกที่อยู่แล้วแต่ไม่พบในสมุดที่อยู่ของ Lazada'));
  }

  async function openCheckout(web, job) {
    await web.open(checkProductUrl(job.url));
    const wrong = new JobError('mismatch', 'หน้าสินค้าที่เปิดได้ไม่ใช่ตัวเลือกที่ลูกค้าซื้อ');
    const slow = new JobError('timeout', 'เปิดหน้าสินค้าไม่ทันเวลา');
    let page = await web.until(pageProduct, [], () => true, slow, 25_000);
    await sleep(2_500); // ราคาและตัวเลือกอาจเปลี่ยนอีกครั้งหลังหน้าขึ้น
    page = await web.until(pageProduct, [], () => true, slow);
    if (page.itemId !== String(job.item_id)) throw wrong;
    if (job.sku_id ? page.skuId !== String(job.sku_id) : page.skuCount > 1) throw wrong;
    if (!page.canBuy) throw new JobError('stock', 'สินค้านี้กดซื้อไม่ได้แล้ว ของอาจหมด');
    if (page.max && job.quantity > page.max) throw new JobError('stock', `ซื้อได้ไม่เกิน ${page.max} ชิ้นต่อครั้ง`);

    for (let count = page.quantity; count < job.quantity; count++) {
      if (!(await web.run(pageMoreQuantity))) throw new JobError('stock', 'เพิ่มจำนวนสินค้าไม่ได้');
      await sleep(400);
    }
    await web.until(pageProduct, [], (now) => now.quantity === job.quantity, new JobError('mismatch', 'ตั้งจำนวนสินค้าไม่ตรง'), 5_000);
    if (!(await web.run(pageBuyNow))) throw new JobError('stock', 'ไม่พบปุ่มซื้อ');
    const checkout = await web.until(pageCheckout, [], () => true, new JobError('timeout', 'หน้าสรุปยอดไม่ขึ้น'), 40_000);
    if (checkout.items.length !== 1 || squash(checkout.items[0]) !== squash(page.title)) {
      throw new JobError('mismatch', 'หน้าสรุปยอดมีสินค้าไม่ตรงกับที่จะซื้อ');
    }
  }

  async function chooseAddress(web, to) {
    const shown = await web.run(pageCheckout);
    if (shown && sameAddress(shown.address, to)) return;
    if (!(await web.run(pageOpenAddresses))) throw new JobError('address', 'เปลี่ยนที่อยู่ในหน้าสรุปยอดไม่ได้');
    const failure = new JobError('address', 'ไม่พบที่อยู่ลูกค้าในหน้าสรุปยอด');
    const list = await web.until(pageAddressList, [], (items) => inBook(items, to) >= 0, failure, 12_000);
    const index = inBook(list, to);
    if (!list[index].checked) await web.run(pagePickAddress, index);
    await web.until(pageAddressList, [], (items) => items[index]?.checked && items.filter((item) => item.checked).length === 1, failure, 6_000);
    if (!(await web.run(pageSavePickedAddress))) throw failure;
    const wrong = new JobError('address', 'หน้าสรุปยอดยังไม่ใช่ที่อยู่ของลูกค้า');
    await web.until(pageCheckout, [], (now) => {
      const diff = addressDiff(now.address, to);
      wrong.message = `ที่อยู่ในหน้าสรุปยอดไม่ตรงกับลูกค้า (${diff.join(' ')})`;
      return diff.length === 0;
    }, wrong, 15_000);
  }

  const isWallet = (card) => /^(วอลเล็ต|วอลเลต)\s*lazada$|^lazada wallet$/i.test(card.title);

  async function chooseWallet(web) {
    const failure = new JobError('payment', 'ไม่พบวอลเลต Lazada ในวิธีจ่ายเงิน');
    const paidByWallet = (now) => {
      const selected = now.cards.filter((card) => card.selected);
      return selected.length === 1 && isWallet(selected[0]);
    };
    if (!(await web.run(pageCheckout))?.cards.some(isWallet)) {
      await web.run(pageShowAllPayments);
      await web.until(pageCheckout, [], (now) => now.cards.some(isWallet), failure, 10_000);
    }
    if (!paidByWallet(await web.run(pageCheckout) ?? { cards: [] })) await web.run(pagePickWallet);
    await web.until(pageCheckout, [], paidByWallet, new JobError('payment', 'เลือกจ่ายด้วยวอลเลต Lazada ไม่ได้'), 10_000);
  }

  /** อ่านหน้าสรุปยอดรอบสุดท้าย ทุกค่าต้องตรงและนิ่งสองรอบติดกัน */
  async function review(web, job, to) {
    let previous = '';
    const now = await web.until(pageCheckout, [], (value) => {
      const text = JSON.stringify(value);
      const same = text === previous;
      previous = text;
      return same;
    }, new JobError('timeout', 'ยอดในหน้าสรุปยังเปลี่ยนไม่หยุด'), 15_000);

    const wallet = now.cards.find((card) => card.selected);
    const total = readBaht(now.total);
    const balance = readBaht(wallet?.money.find((text) => readBaht(text) !== null));
    if (!wallet || !isWallet(wallet) || now.cards.filter((card) => card.selected).length !== 1) {
      throw new JobError('payment', 'วิธีจ่ายที่เลือกอยู่ไม่ใช่วอลเลต Lazada');
    }
    if (!sameAddress(now.address, to)) throw new JobError('address', 'ที่อยู่ในหน้าสรุปยอดไม่ใช่ของลูกค้า');
    if (now.quantities.length !== 1 || Number(now.quantities[0]) !== job.quantity) throw new JobError('mismatch', 'จำนวนในหน้าสรุปยอดไม่ตรง');
    if (total === null || total <= 0) throw new JobError('parse', 'อ่านยอดรวมในหน้าสรุปไม่ได้');
    if (balance === null) throw new JobError('parse', 'อ่านยอดเงินในวอลเลตไม่ได้');
    if (now.buttons !== 1) throw new JobError('parse', 'ไม่พบปุ่มสั่งซื้อในหน้าสรุปยอด');
    return { total, balance, quantity: job.quantity, payment: 'wallet' };
  }

  /** รอผลหลังกดสั่ง ไม่โยนข้อผิดพลาด เพราะเงินอาจออกไปแล้ว */
  async function afterOrder(web) {
    let last = { paid: false, orderNo: null, needsPerson: false };
    for (const end = Date.now() + 60_000; Date.now() < end;) {
      await sleep(1_500);
      try {
        const tab = await web.guard();
        if (new URL(tab.url).pathname.includes('/shipping')) continue;
        last = (await web.run(pageAfterOrder)) ?? last;
        if ((last.paid && last.orderNo) || last.needsPerson) break;
      } catch {
        break;
      }
    }
    return { placed: true, paid: last.paid, order_no: last.orderNo };
  }

  /**
   * @param {object} job payload จากเว็บ
   * @param {{leaseMs:number, allow:(seen:object)=>Promise<{go:boolean, reason:string|null}>}} context
   */
  return async function order(job, { leaseMs, allow }) {
    const to = job?.recipient;
    const missing = missingFields(to);
    if (missing.length) throw new JobError('address', `ที่อยู่ลูกค้าขาด${missing.join(' ')} กรุณาถามลูกค้าหรือสั่งเอง`);
    if (!Number.isInteger(job.quantity) || job.quantity < 1) throw new JobError('parse', 'งานสั่งซื้อไม่มีจำนวนที่ถูกต้อง');

    // เหลือ 90 วินาทีไว้รอผลหลังกดสั่งและส่งกลับเว็บ
    const web = walker(Date.now() + leaseMs - 90_000);
    try {
      await ensureAddress(web, to);
      await openCheckout(web, job);
      await chooseAddress(web, to);
      await chooseWallet(web);
      const seen = await review(web, job, to);
      if (!job.place) return { ...seen, placed: false };
      if (seen.total > job.max_total) throw new JobError('price', `ยอด ${seen.total} บาท เกินที่อนุมัติไว้ ${job.max_total} บาท`);

      const answer = await allow(seen);
      if (answer?.go !== true) throw new JobError('refused', answer?.reason || 'เว็บไม่อนุญาตให้สั่งซื้อ');
      // ตั้งแต่บรรทัดนี้ห้ามลองซ้ำ
      if (!(await web.run(pagePlaceOrder))) return { ...seen, placed: true, paid: false, order_no: null };
      return { ...seen, ...(await afterOrder(web)) };
    } finally {
      await clearWorkerTab();
    }
  };
}
