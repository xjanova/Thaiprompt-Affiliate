/**
 * งานของ Lazada ประเทศไทย: ค้นหาสินค้า (search) อ่านหน้าสินค้า (product) และสั่งซื้อ (order อยู่ใน lazada-order.js)
 * เจอหน้ายืนยันตัวตนเมื่อไรจะหยุดพัก ไม่พยายามแก้หรือหลบเอง
 */
import { JobError, pick, sleep } from '../lib/util.js';
import { clearWorkerTab, openInWorkerTab, replaceWorkerTab } from '../lib/tab.js';
import { removeAdded } from './lazada-address.js';
import { createOrderJob } from './lazada-order.js';
import { createTrackJob } from './lazada-track.js';
import { createWalker } from './lazada-walker.js';

const ORIGIN = 'https://www.lazada.co.th';
const SEARCH_TIMEOUT_MS = 24_000;
const POLL_MS = 500;
const DESC_LIMIT = 60_000;

const LISTING_KEYS = [
  'itemId', 'skuId', 'name', 'price', 'originalPrice', 'inStock', 'image', 'itemSoldCntShow',
  'ratingScore', 'review', 'sellerName', 'sellerId', 'brandName', 'categories', 'itemUrl',
];

// ---------------------------------------------------------------- ฟังก์ชันล้วน

/** URL อยู่บนโดเมน lazada.co.th ผ่าน https หรือไม่ */
export function isLazadaUrl(value) {
  try {
    const url = new URL(value);
    return url.protocol === 'https:'
      && (url.hostname === 'lazada.co.th' || url.hostname.endsWith('.lazada.co.th'));
  } catch {
    return false;
  }
}

/** ตรวจ URL สินค้าก่อนเปิด รับเฉพาะ https://www.lazada.co.th/... */
export function checkProductUrl(value) {
  let url = null;
  try {
    url = new URL(value);
  } catch {
    // ตกไปที่การตรวจด้านล่าง
  }
  if (!url || url.origin !== ORIGIN || url.username || url.password) {
    throw new JobError('parse', 'ลิงก์สินค้าต้องเป็น https://www.lazada.co.th/ เท่านั้น');
  }
  return url.href;
}

/** ดูจาก URL ปลายทางว่าเป็นหน้าพิเศษหรือไม่ คืน error_code หรือ null */
export function classifyUrl(value) {
  let url;
  try {
    url = new URL(value);
  } catch {
    return null;
  }
  if (url.hostname === 'pages.lazada.co.th' && url.href.includes('pdp-web-redirect-app')) {
    return 'app_only';
  }
  if (!isLazadaUrl(url.href)) return null;
  if (/_____tmd_____|\/punish(\/|$)/i.test(url.pathname) || url.searchParams.has('x5secdata')) {
    return 'captcha';
  }
  if (/\/(404|not-?found)(\.html?)?\/?$/i.test(url.pathname)) return 'not_found';
  return null;
}

/** คำตอบมีร่องรอยของหน้ายืนยันตัวตนหรือไม่ */
export function hasBlockMarker(text) {
  return /punish|captcha|x5secdata|_____tmd_____|FAIL_SYS_USER_VALIDATE/i.test(text);
}

/**
 * แปลคำตอบของการค้นหา
 * @returns {{kind:'ok', mods:object}|{kind:'captcha', url:string|null}|{kind:'network'}}
 */
export function readSearchAnswer(text, status) {
  let json = null;
  try {
    json = JSON.parse(text);
  } catch {
    // ไม่ใช่ JSON
  }
  // ดู mods ก่อน เพราะชื่อสินค้าอาจมีคำว่า captcha อยู่จริง
  if (json?.mods && typeof json.mods === 'object') return { kind: 'ok', mods: json.mods };
  // เซิร์ฟเวอร์ Lazada ล่มเอง ไม่ใช่การขอยืนยันตัวตน
  if (status >= 500 && !hasBlockMarker(text)) return { kind: 'network' };
  const url = json?.data?.url ?? json?.url;
  return { kind: 'captcha', url: typeof url === 'string' && isLazadaUrl(url) ? url : null };
}

/** เก็บเฉพาะข้อมูลที่เซิร์ฟเวอร์ต้องใช้จากสินค้าหนึ่งรายการ */
export function trimListing(item) {
  const icons = Array.isArray(item?.icons) ? item.icons : [];
  return {
    ...pick(item, LISTING_KEYS),
    icons: icons.filter(Boolean).map((icon) => pick(icon, ['text', 'bizType'])),
  };
}

/**
 * ฟังก์ชันนี้ถูกฉีดเข้าไปทำงานในหน้าสินค้า (world MAIN)
 * จึงห้ามอ้างถึงตัวแปรหรือ import ใด ๆ นอกตัวฟังก์ชัน และต้องคืนค่าที่แปลงเป็น JSON ได้
 *
 * @returns {{status:'ready'|'wait'|'captcha'|'not_found', reason?:string, prices?:string, data?:object}}
 */
export function probeProductPage(itemId, descLimit) {
  const take = (source, keys) => {
    if (!source || typeof source !== 'object') return undefined;
    const out = {};
    for (const key of keys) if (source[key] !== undefined) out[key] = source[key];
    return out;
  };
  const mapValues = (source, change) => {
    const out = {};
    for (const [key, value] of Object.entries(source || {})) out[key] = change(value);
    return out;
  };
  const list = (value, keys) => (Array.isArray(value) ? value.map((entry) => take(entry, keys)) : []);
  const isNumber = (value) =>
    typeof value === 'number' ? Number.isFinite(value) : typeof value === 'string' && /^\d+(\.\d+)?$/.test(value);

  let fields = null;
  try {
    fields = window.__moduleData__.data.root.fields;
  } catch {
    // หน้ายังไม่มีข้อมูลสินค้า
  }

  if (fields && String(fields.primaryKey?.itemId ?? '') === String(itemId)) {
    const infos = fields.skuInfos || {};
    const ids = Object.keys(infos);
    const real = ids.filter((id) => id !== '0');
    const usable = real.length ? real : ids;
    // ราคาจริงหน้าเว็บเติมให้หลังเรียก API ของตัวเอง ราคาใน HTML ตั้งต้นใช้ไม่ได้
    if (usable.some((id) => isNumber(infos[id]?.price?.salePrice?.value))) {
      const { product, productOption, seller, tracking, review } = fields;
      const data = {
        url: location.href,
        fields: {
          product: {
            ...take(product, ['title', 'desc', 'link']),
            brand: take(product?.brand, ['name']),
            rating: take(product?.rating, ['score', 'total']),
          },
          skuInfos: mapValues(infos, (sku) => ({
            ...take(sku, ['skuId', 'itemId', 'image', 'categoryId']),
            price: {
              salePrice: take(sku?.price?.salePrice, ['value']),
              originalPrice: take(sku?.price?.originalPrice, ['value']),
            },
            operation: take(sku?.operation, ['type', 'disable', 'text']),
            quantity: sku?.quantity && {
              ...take(sku.quantity, ['text', 'type']),
              limit: take(sku.quantity.limit, ['max', 'min']),
            },
          })),
          productOption: {
            skuBase: {
              properties: (productOption?.skuBase?.properties || []).map((property) => ({
                ...take(property, ['pid', 'name']),
                values: list(property?.values, ['vid', 'name', 'image']),
              })),
              skus: list(productOption?.skuBase?.skus, ['skuId', 'propPath']),
            },
          },
          skuGalleries: mapValues(fields.skuGalleries, (v) => list(v, ['type', 'src', 'poster'])),
          // ห้าช่องนี้เท่านั้น ข้อมูลที่อยู่ของผู้ใช้ต้องไม่ติดไปด้วย
          deliveryOptions: mapValues(fields.deliveryOptions, (v) =>
            list(v, ['dataType', 'type', 'title', 'feeValue', 'duringTime'])),
          // เวลาที่เหลือของราคา Flash Sale (มิลลิวินาที) หมดแล้วราคาจะขึ้น
          flashSale: mapValues(fields.flashSale, (v) => take(v, ['start', 'end'])),
          specifications: mapValues(fields.specifications, (v) => take(v, ['features'])),
          seller: take(seller, ['name', 'sellerId']),
          tracking: take(tracking, ['pdt_category']),
          primaryKey: take(fields.primaryKey, ['itemId', 'skuId', 'sellerId']),
          review: take(review, ['averageRating', 'reviews']),
        },
      };
      if (typeof data.fields.product.desc === 'string') {
        data.fields.product.desc = data.fields.product.desc.slice(0, descLimit);
      }
      return {
        status: 'ready',
        prices: JSON.stringify(ids.map((id) => [id, infos[id]?.price?.salePrice?.value ?? null])),
        data: JSON.parse(JSON.stringify(data)),
      };
    }
  }

  // กรอบยืนยันตัวตนที่มองเห็นได้จริงบนหน้า
  const frames = document.querySelectorAll(
    'iframe[src*="punish"], iframe[src*="_____tmd_____"], iframe[src*="captcha"], #baxia-punish, #nocaptcha, .nc-container',
  );
  for (const frame of frames) {
    const box = frame.getBoundingClientRect();
    if (box.width > 0 && box.height > 0) return { status: 'captcha' };
  }

  if (!fields) {
    const title = document.title || '';
    if (/captcha|punish|security verification/i.test(title)) return { status: 'captcha' };
    const code = performance.getEntriesByType('navigation')[0]?.responseStatus;
    if (code === 404 || code === 410) return { status: 'not_found' };
    const text = `${title}\n${(document.body?.innerText || '').slice(0, 3000)}`;
    if (/page not found|not be found|no longer available|ไม่พบหน้า|ไม่พบสินค้า|ไม่มีสินค้านี้/i.test(text)) {
      return { status: 'not_found' };
    }
    return { status: 'wait', reason: 'หน้าเว็บยังไม่มีข้อมูลสินค้า' };
  }
  return {
    status: 'wait',
    reason: String(fields.primaryKey?.itemId ?? '') === String(itemId)
      ? 'หน้าเว็บยังไม่แสดงราคาจริง'
      : 'หน้าที่เปิดได้เป็นสินค้ารหัสอื่น',
  };
}

/** คิดราคาให้ดูก่อน ไม่ต้องส่งคำบรรยายและรูปทั้งหมด */
export function trimForQuote(data) {
  const { product, ...fields } = data.fields;
  return { url: data.url, fields: { ...fields, product: pick(product, ['title', 'brand']), skuGalleries: {}, specifications: {}, review: {} } };
}

/** ย่อข้อมูลสินค้าทีละขั้นเมื่อใหญ่เกินกว่าที่เซิร์ฟเวอร์รับ */
export function shrinkProduct(data, step) {
  const fields = { ...data.fields };
  if (step === 0) {
    fields.skuGalleries = Object.fromEntries(
      Object.entries(fields.skuGalleries).map(([id, images]) => [id, images.slice(0, 5)]),
    );
  } else if (step === 1) {
    fields.review = pick(fields.review, ['averageRating']);
  } else if (step === 2) {
    fields.product = { ...fields.product, desc: String(fields.product.desc ?? '').slice(0, 15_000) };
  } else {
    return null;
  }
  return { ...data, fields };
}

// ---------------------------------------------------------------- งาน

async function search(payload) {
  const keyword = String(payload?.keyword ?? '').trim();
  const page = Number(payload?.page ?? 1);
  if (!keyword || !Number.isInteger(page) || page < 1) {
    throw new JobError('parse', 'งานค้นหาไม่มีคำค้นหรือเลขหน้าไม่ถูกต้อง');
  }

  const query = encodeURIComponent(keyword);
  const timeout = AbortSignal.timeout(SEARCH_TIMEOUT_MS);
  let status;
  let text;
  try {
    const response = await fetch(`${ORIGIN}/catalog/?ajax=true&q=${query}&page=${page}`, {
      credentials: 'include',
      cache: 'no-store',
      headers: { Accept: 'application/json', 'Accept-Language': 'th-TH' },
      signal: timeout,
    });
    status = response.status;
    text = await response.text();
  } catch {
    if (timeout.aborted) throw new JobError('timeout', 'Lazada ตอบการค้นหาช้าเกินไป');
    throw new JobError('network', 'ติดต่อ Lazada ไม่ได้');
  }

  const answer = readSearchAnswer(text, status);
  if (answer.kind === 'network') {
    throw new JobError('network', `Lazada ตอบกลับด้วยรหัส ${status}`);
  }
  if (answer.kind === 'captcha') {
    throw new JobError(
      'captcha',
      'Lazada ขอให้ยืนยันตัวตนตอนค้นหา',
      answer.url ?? `${ORIGIN}/catalog/?q=${query}&page=${page}`,
    );
  }
  const items = answer.mods.listItems ?? [];
  if (!Array.isArray(items)) throw new JobError('parse', 'รูปแบบผลค้นหาของ Lazada เปลี่ยนไป');
  return { items: items.map(trimListing) };
}

/** เรียกสคริปต์ในหน้า โดยไม่รอเกินเวลาหากหน้าเว็บค้าง */
async function probe(tabId, itemId) {
  const run = chrome.scripting.executeScript({
    target: { tabId },
    world: 'MAIN',
    func: probeProductPage,
    args: [itemId, DESC_LIMIT],
  });
  run.catch(() => {});
  const results = await Promise.race([run, sleep(8_000)]);
  return results?.[0]?.result ?? { status: 'wait', reason: 'หน้าเว็บไม่ตอบสนอง' };
}

function productFailure(code, url) {
  const messages = {
    captcha: 'Lazada ขอให้ยืนยันตัวตนตอนเปิดหน้าสินค้า',
    app_only: 'สินค้านี้ดูได้เฉพาะในแอป Lazada',
    not_found: 'ไม่พบหน้าสินค้านี้แล้ว',
  };
  // ให้คนเปิดลิงก์สินค้าเดิม ซึ่งจะขึ้นหน้ายืนยันใหม่ ลิงก์หน้ายืนยันเก่ามักหมดอายุ
  return new JobError(code, messages[code], code === 'captcha' ? url : null);
}

/** อ่านหน้าสินค้าที่เปิดอยู่ในแท็บนั้น (แท็บทำงาน หรือแท็บที่คนกำลังดูอยู่) */
export async function readProduct(tabId, url, itemId, timeoutMs) {
  const startedAt = Date.now();
  let previous = null;
  let reason = 'หน้าเว็บโหลดไม่เสร็จ';

  while (Date.now() - startedAt < timeoutMs) {
    let tab;
    try {
      tab = await chrome.tabs.get(tabId);
    } catch {
      throw new JobError('network', 'แท็บถูกปิดระหว่างอ่านหน้าสินค้า');
    }

    const special = classifyUrl(tab.url);
    if (special) throw productFailure(special, url);

    // รอโหลดเสร็จก่อน แต่ถ้าหน้าโหลดไม่จบสักทีก็เริ่มอ่านเมื่อเลยครึ่งเวลา
    const settled = tab.status === 'complete' || Date.now() - startedAt > timeoutMs / 2;
    if (settled && isLazadaUrl(tab.url)) {
      let result = null;
      try {
        result = await probe(tabId, itemId);
      } catch (error) {
        if (/error page/i.test(error?.message)) throw new JobError('network', 'เปิดหน้าสินค้าไม่ได้');
        // หน้ากำลังเปลี่ยน ลองใหม่รอบหน้า
      }
      if (result?.status === 'captcha' || result?.status === 'not_found') {
        throw productFailure(result.status, url);
      }
      if (result?.status === 'ready') {
        // อ่านซ้ำจนราคาทุกตัวเลือกนิ่งสองรอบติดกัน กันการอ่านกลางคันตอนหน้ากำลังเติมราคา
        if (previous?.prices === result.prices) return result.data;
        previous = result;
      } else if (result) {
        previous = null;
        reason = result.reason;
      }
    }
    await sleep(POLL_MS);
  }

  if (previous) return previous.data;
  throw new JobError('timeout', `อ่านหน้าสินค้าไม่ทันเวลา: ${reason}`);
}

async function product(payload, { timeoutMs }) {
  const url = checkProductUrl(payload?.url);
  const itemId = String(payload?.item_id ?? '');
  if (!/^\d+$/.test(itemId)) throw new JobError('parse', 'งานอ่านสินค้าไม่มีรหัสสินค้าที่ถูกต้อง');

  const tabId = await openInWorkerTab(url, isLazadaUrl);
  try {
    const data = await readProduct(tabId, url, itemId, timeoutMs);
    await clearWorkerTab();
    return data;
  } catch (error) {
    if (error.code === 'timeout') await replaceWorkerTab();
    else await clearWorkerTab();
    throw error;
  }
}

const walker = createWalker({ classifyUrl, isLazadaUrl });

export const lazada = {
  id: 'lazada',
  jobs: {
    search,
    product,
    order: createOrderJob({ walker, isLazadaUrl, checkProductUrl }),
    track: createTrackJob({ walker }),
  },
  tidy: () => removeAdded(walker),
  describe(type, payload) {
    if (type === 'search') {
      return `กำลังค้นหา “${payload?.keyword ?? ''}” หน้า ${payload?.page ?? 1} ใน Lazada`;
    }
    if (type === 'product') return `กำลังอ่านหน้าสินค้ารหัส ${payload?.item_id ?? '-'} ใน Lazada`;
    if (type === 'order') return payload?.place ? 'กำลังสั่งซื้อสินค้าใน Lazada' : 'กำลังเตรียมคำสั่งซื้อใน Lazada (ยังไม่จ่าย)';
    if (type === 'track') return `กำลังเช็กพัสดุของคำสั่งซื้อ ${payload?.order_no ?? '-'} ใน Lazada`;
    return 'ได้รับงานชนิดที่ยังไม่รองรับ';
  },
  shrink(type, data, step) {
    return type === 'product' ? shrinkProduct(data, step) : null;
  },
};
