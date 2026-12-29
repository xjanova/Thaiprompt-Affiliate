/**
 * ที่เก็บข้อมูลของส่วนขยาย
 *
 * chrome.storage.local
 *   settings  {siteUrl, enabled, payment, hasToken}  หน้า popup อ่านได้ ไม่มีโทเคนอยู่ในนี้
 *   token     ข้อความโทเคน แยกไว้ต่างหาก อ่านเฉพาะตอนเรียกเซิร์ฟเวอร์
 *   state     สถานะการทำงาน (ดู EMPTY_STATE)
 *   pickerUi  {small} ย่อแผงบนหน้า Lazada ไว้หรือไม่
 *   addedAddresses  ที่อยู่ลูกค้าที่เพิ่มไว้ใน Lazada และรอลบ มีแค่รหัสกับค่าแฮช
 * chrome.storage.session (หายเมื่อปิดเบราว์เซอร์)
 *   currentJob    งานที่กำลังทำ
 *   workerTabId   แท็บทำงานของส่วนขยาย
 *   picked        รหัสสินค้าที่ติ๊กไว้บนหน้า Lazada
 *
 * การเขียนทั้งหมดทำใน service worker ที่เดียว และเข้าคิวกันเพื่อไม่ให้เขียนทับกัน
 */
import { DEFAULT_PAYMENT } from '../platforms/lazada-payment.js';
import { DEFAULT_SITE, cleanConfig, dayKey } from './util.js';

const EMPTY_STATE = {
  conn: 'setup', // setup | stopped | connecting | online | unauthorized | retrying
  workerName: null,
  config: cleanConfig(null),
  captcha: null, // {url, at, tries, retryAt}
  lastCaptcha: null, // {tries, clearedAt} ใช้พักนานขึ้นเมื่อถูกถามซ้ำในวันเดียวกัน
  lastNotifyAt: 0,
  lastContactAt: 0,
  lastError: null, // {text, at}
  failures: 0,
  nextAttemptAt: 0, // ห้ามติดต่อเซิร์ฟเวอร์ก่อนเวลานี้
  nextJobAt: 0, // ห้ามรับงานใหม่ก่อนเวลานี้
  stats: { date: '', done: 0, failed: 0 },
};

export async function getSettings() {
  const { settings } = await chrome.storage.local.get('settings');
  // ติดตั้งใหม่ = เลือกสินค้าอย่างเดียว ต้องเลือกเองว่าให้เครื่องนี้รับงานและสั่งซื้อแทนคน
  return { siteUrl: DEFAULT_SITE, enabled: false, payment: DEFAULT_PAYMENT, hasToken: false, ...settings };
}

export async function getToken() {
  const { token } = await chrome.storage.local.get('token');
  return token || '';
}

export async function getState() {
  const { state } = await chrome.storage.local.get('state');
  return { ...EMPTY_STATE, ...state };
}

let queue = Promise.resolve();

function enqueue(task) {
  const result = queue.then(task);
  queue = result.catch(() => {});
  return result;
}

/** แก้สถานะ รับเป็น object หรือฟังก์ชันที่คืน object ส่วนที่เปลี่ยน */
export function updateState(change) {
  return enqueue(async () => {
    const state = await getState();
    const patch = typeof change === 'function' ? change(state) : change;
    const next = { ...state, ...patch };
    await chrome.storage.local.set({ state: next });
    return next;
  });
}

export function updateSettings(patch, token) {
  return enqueue(async () => {
    const settings = { ...(await getSettings()), ...patch };
    const values = { settings };
    if (token) {
      settings.hasToken = true;
      values.token = token;
    }
    await chrome.storage.local.set(values);
    return settings;
  });
}

/** นับงานของวันนี้ ข้ามวันแล้วเริ่มนับใหม่ */
export function addToStats(stats, ok) {
  const date = dayKey();
  const base = stats?.date === date ? stats : { date, done: 0, failed: 0 };
  return { ...base, done: base.done + (ok ? 1 : 0), failed: base.failed + (ok ? 0 : 1) };
}

export async function setCurrentJob(job) {
  if (job) await chrome.storage.session.set({ currentJob: job });
  else await chrome.storage.session.remove('currentJob');
}

export async function getPicked() {
  const { picked } = await chrome.storage.session.get('picked');
  return Array.isArray(picked) ? picked : [];
}

/** แก้รายการที่ติ๊กไว้ คืนรายการล่าสุด (หลายแท็บติ๊กพร้อมกันได้ ไม่ทับกัน) */
export function changePicked({ add = [], remove = [], clear = false, max = Infinity }) {
  return enqueue(async () => {
    const picked = new Set(clear ? [] : await getPicked());
    for (const id of remove) picked.delete(id);
    for (const id of add) if (picked.size < max) picked.add(id);
    await chrome.storage.session.set({ picked: [...picked] });
    return [...picked];
  });
}

export async function getPickerUi() {
  const { pickerUi } = await chrome.storage.local.get('pickerUi');
  return pickerUi ?? {};
}

export function savePickerUi(pickerUi) {
  return enqueue(() => chrome.storage.local.set({ pickerUi }));
}

export async function getAddedAddresses() {
  const { addedAddresses } = await chrome.storage.local.get('addedAddresses');
  return Array.isArray(addedAddresses) ? addedAddresses : [];
}

/** @param {(list:Array<object>)=>Array<object>} change */
export function saveAddedAddresses(change) {
  return enqueue(async () => chrome.storage.local.set({ addedAddresses: change(await getAddedAddresses()) }));
}
