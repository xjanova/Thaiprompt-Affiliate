/**
 * ตัวช่วยเวลาเปิด-ปิดร้าน (หน้าตั้งค่าร้านของผู้ขาย)
 *
 * - เวลาเป็นข้อความ "HH:mm" · to < from = ปิดหลังเที่ยงคืน (server รองรับ)
 * - ไม่มี date-picker ในแอป → ใช้ช่องพิมพ์ตัวเลขแล้วจัดรูปให้อัตโนมัติ
 */

import { isValidHHmm } from './serviceBooking';

export type DayKey = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun';
export interface DayHours {
  open: boolean;
  from: string;
  to: string;
}
export type WeekHours = Record<DayKey, DayHours>;

const DAY_ORDER: DayKey[] = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

/**
 * จัดรูปเวลาระหว่างพิมพ์ — รับเฉพาะตัวเลข เติม ":" หลัง 2 หลัก
 *
 * @example formatTimeInput('0930') // '09:30' · ตรวจความถูกต้องตอนบันทึกด้วย openingHoursError
 */
export const formatTimeInput = (raw: string): string => {
  const digits = raw.replace(/\D/g, '').slice(0, 4);
  if (digits.length <= 2) return digits;
  return `${digits.slice(0, 2)}:${digits.slice(2)}`;
};

/** ตรวจเวลาทุกวันที่เปิด — คืนข้อความไทย หรือ null ถ้าผ่าน */
export const openingHoursError = (hours: WeekHours, labels: Record<DayKey, string>): string | null => {
  const openDays = DAY_ORDER.filter((k) => hours[k]?.open);
  if (openDays.length === 0) return 'เลือกอย่างน้อย 1 วันที่ร้านเปิด หรือปิด "กำหนดเวลาเปิด-ปิด" เพื่อเปิด 24 ชม.';
  for (const key of openDays) {
    const d = hours[key];
    if (!isValidHHmm(d.from) || !isValidHHmm(d.to)) return `วัน${labels[key]}: กรอกเวลาเป็นรูปแบบ 00:00 – 23:59`;
    if (d.from === d.to) return `วัน${labels[key]}: เวลาเปิดและปิดต้องไม่เท่ากัน`;
  }
  return null;
};

/** ใช้เวลาของวันต้นแบบกับทุกวันที่เปิดอยู่ (วันที่ปิดยังปิดเหมือนเดิม) */
export const applySameHoursToAll = (hours: WeekHours, source: DayKey): WeekHours => {
  const { from, to } = hours[source];
  const out = { ...hours };
  for (const key of DAY_ORDER) out[key] = { ...hours[key], from, to };
  return out;
};

/** วันแรกที่เปิด (ใช้เป็นต้นแบบของปุ่ม "ใช้เวลาเดียวกันทุกวัน") */
export const firstOpenDay = (hours: WeekHours): DayKey | null => DAY_ORDER.find((k) => hours[k]?.open) ?? null;

/** getDay() (0 = อาทิตย์) → คีย์วัน */
const JS_DAY: DayKey[] = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

/**
 * ป้ายเวลาวันนี้สำหรับหน้าร้านฝั่งลูกค้า
 * null = ไม่มีตาราง (เปิด 24 ชม.) หรือข้อมูลวันนี้ไม่ครบ
 */
export const todayHoursLabel = (
  hours: Partial<Record<DayKey, Partial<DayHours> | null | undefined>> | null | undefined,
  now: Date = new Date()
): string | null => {
  if (!hours || typeof hours !== 'object') return null;
  const d = hours[JS_DAY[now.getDay()]];
  if (!d) return null;
  if (!d.open) return 'วันนี้ร้านหยุด';
  const { from, to } = d;
  if (typeof from !== 'string' || typeof to !== 'string' || !isValidHHmm(from) || !isValidHHmm(to)) return null;
  return `วันนี้เปิด ${from} – ${to} น.${to < from ? ' (ปิดหลังเที่ยงคืน)' : ''}`;
};

/** ปิดหลังเที่ยงคืนไหม (to < from) */
export const crossesMidnight = (d: DayHours): boolean => isValidHHmm(d.from) && isValidHHmm(d.to) && d.to < d.from;
