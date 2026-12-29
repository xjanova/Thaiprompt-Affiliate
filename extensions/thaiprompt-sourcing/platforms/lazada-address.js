/**
 * สมุดที่อยู่ของ Lazada: เพิ่มที่อยู่ลูกค้าไว้ใช้ตอนสั่งซื้อ แล้วลบออกเมื่อใช้เสร็จ
 *
 * Lazada ส่งของได้เฉพาะที่อยู่ที่บันทึกไว้ในสมุด จึงต้องเพิ่มก่อนแล้วค่อยลบ
 *
 * หลักที่ห้ามแก้
 *   - ลบได้เฉพาะรายการที่ส่วนขยายเพิ่มเอง คือรหัสที่ไม่มีอยู่ก่อนเพิ่ม และเนื้อหายังเหมือนตอนเพิ่ม
 *   - มีอยู่แล้วก่อนหน้า ถูกคนแก้ หรือถูกตั้งเป็นที่อยู่หลัก = ของเจ้าของบัญชี ไม่แตะ
 *   - จดรายการที่ต้องลบไว้ก่อนกดบันทึก เครื่องดับกลางทางจึงกลับมาลบต่อได้
 *   - ที่จดไว้มีแค่รหัสกับค่าแฮช ไม่มีชื่อ เบอร์ หรือที่อยู่
 */
import { getAddedAddresses, saveAddedAddresses } from '../lib/store.js';
import { clearWorkerTab } from '../lib/tab.js';
import { JobError, sleep } from '../lib/util.js';

const BOOK_URL = 'https://member.lazada.co.th/address#/book';
const CREATE_URL = 'https://member.lazada.co.th/address#/create';
const UPDATE_URL = 'https://member.lazada.co.th/address#/update/';
/** เพิ่มแล้วเครื่องดับก่อนรู้รหัส: เกินเวลานี้แยกไม่ออกว่าใครเพิ่ม จึงไม่ลบ */
const UNKNOWN_ID_MS = 10 * 60_000;
const RETRY_MS = 5 * 60_000;
const MAX_RETRY_MS = 6 * 3_600_000;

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

export const squash = (text) => String(text ?? '').normalize('NFC').replace(/\s+/g, '').toLowerCase();
const plainPhone = (text) => String(text ?? '').replace(/\D/g, '').replace(/^66(?=\d{9}$)/, '0');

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
    เบอร์โทร: plainPhone(shown?.phone) === to.phone,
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

export const findAddress = (list, to) => list.findIndex((entry) => sameAddress(entry, to));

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

async function hash(...parts) {
  const bytes = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify(parts)));
  return [...new Uint8Array(bytes)].map((byte) => byte.toString(16).padStart(2, '0')).join('');
}

const contentMark = (entry) => hash(entry.name, entry.phone, entry.detail, entry.postCode);
const personMark = (entry) => hash(squash(entry.name), plainPhone(entry.phone));

/**
 * รายการในสมุดที่ส่วนขยายเพิ่มเองและลบได้
 * @param {Array<object>} book
 * @param {object} record {at, id, mark, first} เมื่อรู้รหัสแล้ว · {at, before, person} เมื่อเพิ่งกดบันทึกแล้วยังไม่รู้รหัส
 * @returns {Promise<{mine:Array<object>, keep:string|null}>} keep = เหตุที่ปล่อยไว้ไม่ลบ
 */
export async function findOwn(book, record, now = Date.now()) {
  if (record.id) {
    const entry = book.find(({ id }) => id === record.id);
    if (!entry) return { mine: [], keep: null };
    if (await contentMark(entry) !== record.mark) return { mine: [], keep: 'มีคนแก้ไขแล้ว' };
    // บัญชีที่ยังไม่มีที่อยู่เลย Lazada ตั้งรายการแรกเป็นที่อยู่หลักให้เอง
    if (entry.isDefault && !record.first) return { mine: [], keep: 'ถูกตั้งเป็นที่อยู่หลัก' };
    return { mine: [entry], keep: null };
  }
  const marks = await Promise.all(book.map(personMark));
  const mine = book.filter((entry, i) => !record.before.includes(entry.id) && marks[i] === record.person
    && (!entry.isDefault || record.before.length === 0));
  if (mine.length && now - record.at > UNKNOWN_ID_MS) return { mine: [], keep: 'ไม่แน่ใจว่าใครเพิ่ม' };
  return { mine, keep: null };
}

// ---------------------------------------------------------------- ฟังก์ชันที่ฉีดเข้าหน้าเว็บ (ห้ามอ้างตัวแปรข้างนอก)

/** สมุดที่อยู่ทั้งหมด จากข้อมูลชุดเดียวกับที่หน้านี้โหลดมาแสดง */
async function pageBook() {
  if (location.hostname !== 'member.lazada.co.th' || document.readyState === 'loading') return null;
  const answer = await fetch('/address/api/listAddress', { credentials: 'include' }).then((r) => r.json()).catch(() => null);
  if (answer?.success !== true || !Array.isArray(answer.module)) return null;
  return answer.module.map((a) => ({
    id: String(a.id),
    name: String(a.name ?? ''),
    phone: String(a.phone ?? ''),
    detail: String(a.detailAddress ?? ''),
    postCode: String(a.postCode ?? ''),
    text: [a.detailAddress, a.fullAddress, a.postCode, ...(a.locationTreeAddressArray ?? []).map((part) => part?.name)].join(' '),
    isDefault: Boolean(a.isDefaultShipping || a.isDefaultBilling),
  }));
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

/** หน้าแก้ไขที่เปิดอยู่เป็นของรหัสไหน และแสดงชื่อกับเบอร์อะไร */
function pageEditing() {
  const value = (field) => document.querySelector(`.mod-address-update .mod-address-form .mod-input-${field} input`)?.value ?? null;
  return { id: location.hash.match(/^#\/update\/(\d+)$/)?.[1] ?? null, name: value('name'), phone: value('phone') };
}

function pageAskDelete() {
  const buttons = document.querySelectorAll('.mod-address-update .mod-address-update-hd button');
  if (buttons.length !== 1 || !/^(ลบ|delete)$/i.test(buttons[0].innerText.trim())) return false;
  buttons[0].click();
  return true;
}

/** กดยืนยันลบเมื่อกล่องยืนยันมีกล่องเดียว และเป็นชื่อเดียวกับที่ตั้งใจลบ */
function pageConfirmDelete(id, name) {
  const boxes = document.querySelectorAll('.address-list-dialog');
  if (boxes.length !== 1 || location.hash !== `#/update/${id}` || boxes[0].querySelector('b')?.innerText.trim() !== name.trim()) return false;
  const yes = [...(boxes[0].closest('.next-dialog')?.querySelectorAll('button') ?? [])].filter((button) => /^(ลบ|delete)$/i.test(button.innerText.trim()));
  if (yes.length !== 1) return false;
  yes[0].click();
  return true;
}

// ---------------------------------------------------------------- เพิ่มและลบ

const BOOK_SLOW = () => new JobError('timeout', 'เปิดสมุดที่อยู่ของ Lazada ไม่ทันเวลา');

/** ให้ที่อยู่ลูกค้ามีในสมุดที่อยู่ ไม่แก้ของเดิม และไม่ตั้งเป็นที่อยู่หลัก */
export async function ensureAddress(web, to) {
  await web.open(BOOK_URL);
  const book = await web.until(pageBook, [], () => true, BOOK_SLOW());
  if (findAddress(book, to) >= 0) return;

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

  const before = book.map(({ id }) => id);
  const pending = { at: Date.now(), before, person: await personMark(to) };
  await saveAddedAddresses((list) => [...list, pending]);
  if (!(await web.run(pageSaveAddress))) throw new JobError('address', 'กดบันทึกที่อยู่ที่ Lazada ไม่ได้');
  await sleep(3_000);
  const errors = await web.run(pageFormErrors);
  if (errors) throw new JobError('address', `Lazada ไม่รับที่อยู่นี้: ${errors}`);

  await web.open(BOOK_URL);
  const isNew = (entry) => !before.includes(entry.id) && sameAddress(entry, to);
  const after = await web.until(pageBook, [], (list) => list.some(isNew),
    new JobError('address', 'บันทึกที่อยู่แล้วแต่ไม่พบในสมุดที่อยู่ของ Lazada'));
  const added = await Promise.all(after.filter(isNew).map(async (entry) => (
    { at: pending.at, id: entry.id, mark: await contentMark(entry), first: before.length === 0 })));
  await saveAddedAddresses((list) => [...list.filter((record) => record.at !== pending.at), ...added]);
}

async function deleteEntry(web, entry) {
  const failure = new JobError('address', 'ลบที่อยู่ลูกค้าใน Lazada ไม่สำเร็จ');
  await web.open(UPDATE_URL + entry.id);
  await web.until(pageEditing, [], (form) => form.id === entry.id && form.name === entry.name && plainPhone(form.phone) === plainPhone(entry.phone), failure);
  if (!(await web.run(pageAskDelete))) throw failure;
  await web.until(pageConfirmDelete, [entry.id, entry.name], Boolean, failure, 6_000);
  await web.until(pageBook, [], (list) => list.every(({ id }) => id !== entry.id), failure);
}

/**
 * ลบที่อยู่ลูกค้าที่ส่วนขยายเพิ่มไว้และใช้เสร็จแล้ว
 * @returns {Promise<string[]>} เหตุผลของรายการที่ตัดสินใจไม่ลบ
 */
export async function removeAdded(walker) {
  const due = (await getAddedAddresses()).filter(({ nextAt = 0 }) => nextAt <= Date.now());
  if (!due.length) return [];
  const web = walker(Date.now() + 120_000);
  const kept = [];
  const same = (a, b) => a.at === b.at && a.id === b.id;
  try {
    for (const record of due) {
      try {
        await web.open(BOOK_URL);
        const { mine, keep } = await findOwn(await web.until(pageBook, [], () => true, BOOK_SLOW()), record);
        for (const entry of mine) await deleteEntry(web, entry);
        if (keep) kept.push(keep);
        await saveAddedAddresses((list) => list.filter((entry) => !same(entry, record)));
      } catch (error) {
        const tries = (record.tries ?? 0) + 1;
        const nextAt = Date.now() + Math.min(MAX_RETRY_MS, RETRY_MS * 2 ** (tries - 1));
        await saveAddedAddresses((list) => list.map((entry) => (same(entry, record) ? { ...entry, tries, nextAt } : entry)));
        throw error;
      }
    }
  } finally {
    await clearWorkerTab();
  }
  return kept;
}
