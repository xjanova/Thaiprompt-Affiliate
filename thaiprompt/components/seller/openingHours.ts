/**
 * เวลาเปิด-ปิดร้านรายวัน — ส่วนคำนวณล้วนๆ ของฟอร์ม (ร้าน e-commerce + ร้านอาหาร ใช้ชุดเดียวกัน)
 *
 * - enabled = false → ไม่จำกัดเวลา (ส่ง null)
 * - วันที่ปิด: เวลาในช่องไม่มีผล จึงไม่นับเป็นการแก้ไข และไม่ส่งเวลาที่พิมพ์ค้างไว้ให้ server ปฏิเสธทั้งฟอร์ม
 */

import type { StoreDayKey, StoreWeekHours } from '@/services/api/sellerStoreApi';
import { isValidHHmm } from '@/utils/serviceBooking';

const DAYS: StoreDayKey[] = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
const CLOSED_DAY_FROM = '09:00';
const CLOSED_DAY_TO = '18:00';

/** ค่าที่ส่งขึ้น server (null = ไม่จำกัดเวลา) */
export const hoursForSave = (enabled: boolean, hours: StoreWeekHours): StoreWeekHours | null => {
  if (!enabled) return null;
  const out = {} as StoreWeekHours;
  for (const key of DAYS) {
    const day = hours[key];
    out[key] = day.open
      ? { open: true, from: day.from, to: day.to }
      : {
          open: false,
          from: isValidHHmm(day.from) ? day.from : CLOSED_DAY_FROM,
          to: isValidHHmm(day.to) ? day.to : CLOSED_DAY_TO,
        };
  }
  return out;
};

/** ข้อความแทนตารางเวลา ใช้เทียบว่าแก้ไขหรือยัง (วันที่ปิดไม่สนใจเวลา) */
export const serializeHours = (enabled: boolean, hours: StoreWeekHours): string =>
  enabled ? DAYS.map((key) => (hours[key].open ? `${key} ${hours[key].from}-${hours[key].to}` : `${key} x`)).join('|') : 'none';
