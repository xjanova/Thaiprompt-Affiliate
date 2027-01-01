/**
 * คำสั่งจากปุ่มและช่องติ๊กบนหน้า Lazada (picker/picker.js)
 *
 * สคริปต์บนหน้าเว็บส่งมาได้แค่รหัสสินค้าและหมวด ตัวนี้เป็นคนอ่านราคาจากหน้าเองและถือโทเคนเอง
 * ราคาที่ใช้คือราคาที่ Lazada คิดตอนกดสั่งซื้อก่อนหักคูปอง ไม่ใช่ราคาที่โชว์ในหน้ารายการ
 */
import { callApi } from './api.js';
import { changePicked, getPicked, getPickerUi, getSettings, getToken, savePickerUi } from './store.js';
import { MAX_BODY_BYTES, byteLength, encodeBody } from './util.js';
import { readProduct, shrinkProduct, trimForQuote } from '../platforms/lazada.js';

export const MAX_PICKS = 50;
const READ_TIMEOUT_MS = 20_000;
const PLATFORM = 'lazada';

const productUrl = (id) => `https://www.lazada.co.th/products/pdp-i${id}.html`;

function cleanId(value) {
  const id = String(value ?? '');
  if (!/^\d{5,20}$/.test(id)) throw new Error('ไม่พบรหัสสินค้าในหน้านี้');
  return id;
}

const cleanIds = (values) => [...new Set((Array.isArray(values) ? values : []).map(cleanId))];
const cleanCategory = (value) => (Number.isInteger(value) && value > 0 ? value : null);

async function ask(path, body) {
  const [{ siteUrl }, token] = await Promise.all([getSettings(), getToken()]);
  if (!token) throw new Error('ยังไม่ได้เชื่อมต่อกับเว็บ');
  const answer = await callApi({ siteUrl, token }, `/picks/${path}`, body);
  if (answer.ok === false) throw new Error(String(answer.message || 'เว็บไม่รับสินค้านี้'));
  return { answer, siteUrl };
}

/** ลิงก์ที่จะวางบนหน้า Lazada ต้องพาไปเว็บของเราเท่านั้น */
function cleanItem(item, siteUrl) {
  let url = null;
  try {
    if (new URL(item.url).origin === siteUrl) url = item.url;
  } catch {
    // ไม่มีลิงก์
  }
  const price = Number(item.price) || null;
  return { state: String(item.state), price, priceMax: Number(item.price_max) || price, note: item.note ? String(item.note) : null, url };
}

/** อ่านหน้าสินค้าที่คนเปิดดูอยู่ รอจนราคาทุกตัวเลือกนิ่ง */
const readTab = (tab, id) => readProduct(tab.id, productUrl(id), id, READ_TIMEOUT_MS);

export const pickCommands = {
  /** เปิดหน้าใหม่: ควรแสดงปุ่มไหม และเคยติ๊กอะไรไว้ */
  async pickStart(_message, tab) {
    const { workerTabId } = await chrome.storage.session.get('workerTabId');
    const [{ hasToken }, picked, ui] = await Promise.all([getSettings(), getPicked(), getPickerUi()]);
    return { show: tab.id !== workerTabId, connected: hasToken, picked, small: Boolean(ui.small), max: MAX_PICKS };
  },

  async pickCheck({ ids }) {
    const { answer, siteUrl } = await ask('check', { platform: PLATFORM, item_ids: cleanIds(ids).slice(0, 100) });
    const items = Object.entries(answer.items ?? {}).map(([id, item]) => [id, cleanItem(item, siteUrl)]);
    const categories = (answer.categories ?? []).map(({ id, name }) => ({ id: Number(id), name: String(name) }));
    return { items: Object.fromEntries(items), categories };
  },

  /** ทุนจริง ราคาขาย และกำไร ก่อนกดเพิ่ม */
  async pickPreview({ id }, tab) {
    const data = await readTab(tab, cleanId(id));
    return (await ask('preview', { platform: PLATFORM, data: trimForQuote(data) })).answer.quote;
  },

  /** อ่านหน้าใหม่ตอนกด ราคาอาจขยับไปแล้วตั้งแต่ตอนเปิดหน้า */
  async pickAdd({ id, category }, tab) {
    let data = await readTab(tab, cleanId(id));
    const body = () => encodeBody({ platform: PLATFORM, data, category_id: cleanCategory(category) });
    for (let step = 0; byteLength(body()) > MAX_BODY_BYTES; step++) {
      data = shrinkProduct(data, step);
      if (!data) throw new Error('ข้อมูลที่อ่านได้ใหญ่เกินกว่าที่ส่งได้');
    }
    const { answer, siteUrl } = await ask('add', body());
    await changePicked({ remove: [cleanId(id)] });
    return answer.item ? cleanItem(answer.item, siteUrl) : null;
  },

  async pickQueue({ ids, category }) {
    const list = cleanIds(ids).slice(0, MAX_PICKS);
    if (!list.length) throw new Error('ยังไม่ได้ติ๊กสินค้า');
    const { answer } = await ask('queue', { urls: list.map(productUrl), category_id: cleanCategory(category) });
    const picked = await changePicked({ remove: list });
    return {
      picked,
      added: Number(answer.added) || 0,
      skipped: Number(answer.skipped) || 0,
      minutes: Number(answer.minutes) || 0,
      machine: Boolean(answer.machine),
    };
  },

  /** ที่ติ๊กไว้จำข้ามหน้าและข้ามแท็บ จนกว่าจะปิด Chrome */
  async pickChange({ add, remove, clear }) {
    return changePicked({ add: cleanIds(add), remove: cleanIds(remove), clear: Boolean(clear), max: MAX_PICKS });
  },

  async pickSmall({ small }) {
    await savePickerUi({ small: Boolean(small) });
  },

  async pickOptions() {
    await chrome.runtime.openOptionsPage();
  },
};
