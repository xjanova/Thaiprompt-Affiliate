/**
 * สั่งซื้อที่ Lazada แทนคน: ที่อยู่ลูกค้า → สินค้าตรงตัวเลือก → ตรวจหน้าสรุปยอด → (ถ้าได้รับอนุญาต) กดสั่ง
 *
 * หลักที่ห้ามแก้
 *   - อ่านค่ากลับจากหน้าจริงแล้วเทียบทุกขั้น ไม่ตรงหรืออ่านไม่ได้ = หยุด ไม่เดา
 *   - จ่ายด้วยวิธีที่ตั้งไว้ในหน้าตั้งค่าเท่านั้น Lazada เลือกเก็บเงินปลายทางไว้ให้ก่อนเสมอ ถ้าเผลอใช้ลูกค้าจะถูกเก็บเงินซ้ำ
 *   - กดปุ่มสั่งซื้อครั้งเดียว และหลังเว็บอนุญาตแล้วเท่านั้น
 *   - ปุ่มไหน Lazada รับเฉพาะคลิกจากคน ห้ามหาทางหลบ ให้คนทำต่อ
 *   - ไม่กรอกรหัสผ่าน PIN หรือ OTP เจอเมื่อไรให้คนทำต่อ
 */
import { JobError, sleep } from '../lib/util.js';
import { clearWorkerTab, releaseWorkerTab } from '../lib/tab.js';
import { addressDiff, ensureAddress, findAddress, missingFields, sameAddress, squash } from './lazada-address.js';
import { PAYMENTS, paymentKind } from './lazada-payment.js';

/** "฿1,234.50" → 1234.5 · อ่านไม่ออก = null */
export function readBaht(text) {
  const found = String(text ?? '').match(/^\s*฿\s*([\d,]+(?:\.\d+)?)\s*$/);
  return found ? Number(found[1].replace(/,/g, '')) : null;
}

// ---------------------------------------------------------------- ฟังก์ชันที่ฉีดเข้าหน้าเว็บ (ห้ามอ้างตัวแปรข้างนอก)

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
      note: text('.card-complex-description-head-text', card),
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

function pagePickPayment(title, note) {
  const text = (card, selector) => card.querySelector(selector)?.innerText.trim() ?? '';
  const cards = [...document.querySelectorAll('.payment-card-container .card-container')]
    .filter((card) => text(card, '.card-title') === title && text(card, '.card-complex-description-head-text') === note);
  if (cards.length !== 1) return false;
  cards[0].click();
  return true;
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
    needsPerson: Boolean(document.querySelector('input[type=password]')) || /\b(OTP|CVV)\b|รหัส PIN|รหัสยืนยัน/i.test(text),
  };
}

// ---------------------------------------------------------------- ขั้นตอน

export function createOrderJob({ walker, isLazadaUrl, checkProductUrl }) {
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
    const list = await web.until(pageAddressList, [], (items) => findAddress(items, to) >= 0, failure, 12_000);
    const index = findAddress(list, to);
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

  /** เลือกวิธีจ่ายที่ตั้งไว้ ไม่มีให้เลือกหรือกำกวม = หยุด ไม่เปลี่ยนไปใช้วิธีอื่นเอง */
  async function choosePayment(web, payment) {
    const label = PAYMENTS[payment];
    const fits = (card) => paymentKind(card) === payment;
    const chosen = ({ cards }) => {
      const selected = cards.filter((card) => card.selected);
      return selected.length === 1 && fits(selected[0]);
    };
    // หน้านี้โชว์วิธีจ่ายแค่บางแบบ ปุ่ม "ดูทั้งหมด" Lazada ตั้งใจรับเฉพาะคลิกจากคน เราไม่หลบ ให้คนเลือกเอง
    const now = await web.until(pageCheckout, [], ({ cards }) => cards.some(fits),
      new JobError('payment', `Lazada ไม่แสดง${label}ให้เลือกในรายการนี้ กรุณาสั่งเอง`), 6_000);
    if (chosen(now)) return;
    const options = now.cards.filter(fits);
    if (options.length > 1) throw new JobError('payment', `มี${label}มากกว่าหนึ่งรายการ กรุณาสั่งเอง หรือเหลือไว้รายการเดียวใน Lazada`);
    await web.run(pagePickPayment, options[0].title, options[0].note);
    await web.until(pageCheckout, [], chosen, new JobError('payment', `เลือกจ่ายด้วย${label}ไม่ได้`), 10_000);
  }

  /** อ่านหน้าสรุปยอดรอบสุดท้าย ทุกค่าต้องตรงและนิ่งสองรอบติดกัน */
  async function review(web, job, to, payment) {
    let previous = '';
    const now = await web.until(pageCheckout, [], (value) => {
      const text = JSON.stringify(value);
      const same = text === previous;
      previous = text;
      return same;
    }, new JobError('timeout', 'ยอดในหน้าสรุปยังเปลี่ยนไม่หยุด'), 15_000);

    const selected = now.cards.filter((card) => card.selected);
    if (selected.length !== 1 || paymentKind(selected[0]) !== payment) {
      throw new JobError('payment', `วิธีจ่ายที่เลือกอยู่ไม่ใช่${PAYMENTS[payment]}`);
    }
    const total = readBaht(now.total);
    // บัตรและทรูมันนี่ไม่บอกยอดเงินคงเหลือในหน้านี้
    const balance = payment === 'wallet' ? readBaht(selected[0].money.find((text) => readBaht(text) !== null)) : null;
    if (!sameAddress(now.address, to)) throw new JobError('address', 'ที่อยู่ในหน้าสรุปยอดไม่ใช่ของลูกค้า');
    if (now.quantities.length !== 1 || Number(now.quantities[0]) !== job.quantity) throw new JobError('mismatch', 'จำนวนในหน้าสรุปยอดไม่ตรง');
    if (total === null || total <= 0) throw new JobError('parse', 'อ่านยอดรวมในหน้าสรุปไม่ได้');
    if (payment === 'wallet' && balance === null) throw new JobError('parse', 'อ่านยอดเงินในวอลเลตไม่ได้');
    if (now.buttons !== 1) throw new JobError('parse', 'ไม่พบปุ่มสั่งซื้อในหน้าสรุปยอด');
    return { total, balance, quantity: job.quantity, payment };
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
    if (!last.paid && !last.needsPerson) {
      // ค้างอยู่ที่หน้าธนาคารหรือผู้ให้บริการจ่ายเงิน
      last.needsPerson = await web.guard().then((tab) => !isLazadaUrl(tab.url), () => false);
    }
    return { placed: true, paid: last.paid, order_no: last.orderNo, needs_person: !last.paid && last.needsPerson };
  }

  /**
   * @param {object} job payload จากเว็บ
   * @param {{leaseMs:number, payment:string, allow:(seen:object)=>Promise<{go:boolean, reason:string|null}>}} context
   */
  return async function order(job, { leaseMs, payment, allow }) {
    const to = job?.recipient;
    const missing = missingFields(to);
    if (missing.length) throw new JobError('address', `ที่อยู่ลูกค้าขาด${missing.join(' ')} กรุณาถามลูกค้าหรือสั่งเอง`);
    if (!Number.isInteger(job.quantity) || job.quantity < 1) throw new JobError('parse', 'งานสั่งซื้อไม่มีจำนวนที่ถูกต้อง');
    if (!Object.hasOwn(PAYMENTS, payment)) throw new JobError('payment', 'ยังไม่ได้เลือกวิธีจ่ายเงินในหน้าตั้งค่าของส่วนขยาย');

    // เหลือ 90 วินาทีไว้รอผลหลังกดสั่งและส่งกลับเว็บ
    const web = walker(Date.now() + leaseMs - 90_000);
    try {
      await ensureAddress(web, to);
      await openCheckout(web, job);
      await chooseAddress(web, to);
      await choosePayment(web, payment);
      const seen = await review(web, job, to, payment);
      if (!job.place) return { ...seen, placed: false };
      if (seen.total > job.max_total) throw new JobError('price', `ยอด ${seen.total} บาท เกินที่อนุมัติไว้ ${job.max_total} บาท`);

      const answer = await allow(seen);
      if (answer?.go !== true) throw new JobError('refused', answer?.reason || 'เว็บไม่อนุญาตให้สั่งซื้อ');
      // ตั้งแต่บรรทัดนี้ห้ามลองซ้ำ
      if (!(await web.run(pagePlaceOrder))) return { ...seen, placed: true, paid: false, order_no: null };
      const placed = await afterOrder(web);
      // หน้ากรอกรหัสยืนยันต้องค้างไว้ให้คนทำต่อ
      if (placed.needs_person) await releaseWorkerTab();
      return { ...seen, ...placed };
    } finally {
      await clearWorkerTab();
    }
  };
}
