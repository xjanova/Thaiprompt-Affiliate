/**
 * รับที่ร้าน (store pickup) — ตัวช่วยล้วน ทดสอบด้วย jest ได้
 *
 * หลักการ
 *   - server รุ่นเก่าไม่ส่งคีย์ pickup เลย → ถือว่า "รับที่ร้านใช้ไม่ได้" (ไม่เดา ไม่โชว์ปุ่มที่กดแล้วพัง)
 *   - แอปไม่คำนวณ/ไม่ตรวจรหัสเอง — ส่งข้อความดิบจาก QR หรือรหัสที่พิมพ์ให้ server ตรวจ
 *   - ผู้ซื้อเห็นรหัส 6 หลัก + QR เฉพาะเมื่อ server ส่ง code มา (จ่ายแล้ว/พร้อมรับ)
 */

import type { CartPickupOption, OrderPickup, StorePickupPoint } from '@/services/api/shopApi';

const str = (v: unknown): string | null => (typeof v === 'string' && v.trim() !== '' ? v.trim() : null);

const coord = (v: unknown, limit: number): number | null => {
  if (v === null || v === undefined || v === '') return null;
  const n = typeof v === 'number' ? v : Number(v);
  return Number.isFinite(n) && Math.abs(n) <= limit ? n : null;
};

/** จุดรับของที่ร้าน — ไม่มีชื่อและไม่มีที่อยู่เลย = null */
export const normalizePickupPoint = (raw: unknown): StorePickupPoint | null => {
  if (!raw || typeof raw !== 'object') return null;
  const r = raw as Record<string, unknown>;
  const storeName = str(r.store_name);
  const address = str(r.address);
  if (!storeName && !address) return null;
  let latitude = coord(r.latitude, 90);
  let longitude = coord(r.longitude, 180);
  // 0,0 = ไม่มีพิกัดจริง
  if (latitude === null || longitude === null || (latitude === 0 && longitude === 0)) {
    latitude = null;
    longitude = null;
  }
  return {
    store_name: storeName ?? 'ร้านค้า',
    address: address ?? '',
    latitude,
    longitude,
    phone: str(r.phone),
  };
};

/** ตัวเลือกรับที่ร้านของร้านในตะกร้า — ไม่มีคีย์ (server เก่า) = ใช้ไม่ได้ */
export const normalizeCartPickup = (raw: unknown): CartPickupOption => {
  if (!raw || typeof raw !== 'object') return { available: false, reason: null, point: null };
  const r = raw as Record<string, unknown>;
  return {
    available: r.available === true || r.available === 1,
    reason: str(r.reason),
    point: normalizePickupPoint(r.point),
  };
};

const PICKUP_STATUS_LABELS: Record<string, string> = {
  awaiting_payment: 'รอชำระเงิน',
  preparing: 'ร้านกำลังเตรียมของ',
  ready: 'พร้อมให้รับแล้ว',
  picked_up: 'รับของแล้ว',
  cancelled: 'ยกเลิกแล้ว',
};

/** รหัสรับของต้องเป็นตัวเลข 6 หลักเท่านั้น (อย่างอื่นไม่แสดง กันโชว์ค่าแปลก) */
const pickupCode = (v: unknown): string | null => {
  const s = typeof v === 'number' ? String(v) : str(v);
  return s && /^\d{6}$/.test(s) ? s : null;
};

/**
 * ข้อมูลรับที่ร้านของออเดอร์ฝั่งผู้ซื้อ
 * @returns null เมื่อไม่ใช่ออเดอร์รับที่ร้าน หรือ server รุ่นเก่า
 */
export const normalizeOrderPickup = (raw: unknown): OrderPickup | null => {
  if (!raw || typeof raw !== 'object') return null;
  const r = raw as Record<string, unknown>;
  const status = str(r.status) ?? 'preparing';
  const code = pickupCode(r.code);
  const payload = str(r.qr_payload);
  return {
    point: normalizePickupPoint(r.point),
    status,
    status_label: str(r.status_label) ?? PICKUP_STATUS_LABELS[status] ?? status,
    ready_at: str(r.ready_at),
    picked_up_at: str(r.picked_up_at),
    code,
    // QR ใช้ได้เฉพาะรูปแบบ tp-pickup:... และมีรหัสอยู่ด้วย
    qr_payload: code && payload && payload.startsWith('tp-pickup:') ? payload : null,
  };
};

/** ข้อมูลรับที่ร้านของออเดอร์ฝั่งร้าน (ไม่มีรหัสลูกค้า) */
export interface SellerOrderPickup {
  status: string;
  status_label: string;
  ready_at: string | null;
  picked_up_at: string | null;
  /** ใส่รหัสผิดเกินกำหนด → ล็อกถึงเวลานี้ (ISO) */
  code_locked_until: string | null;
}

export const normalizeSellerPickup = (raw: unknown): SellerOrderPickup | null => {
  if (!raw || typeof raw !== 'object') return null;
  const r = raw as Record<string, unknown>;
  const status = str(r.status) ?? 'preparing';
  return {
    status,
    status_label: str(r.status_label) ?? PICKUP_STATUS_LABELS[status] ?? status,
    ready_at: str(r.ready_at),
    picked_up_at: str(r.picked_up_at),
    code_locked_until: str(r.code_locked_until),
  };
};

/**
 * ร้านยังถูกล็อกการใส่รหัสอยู่ไหม
 * @returns จำนวนนาทีที่เหลือ (ปัดขึ้น) · 0 = ไม่ล็อก
 */
export const pickupLockMinutesLeft = (lockedUntil: string | null, nowMs: number = Date.now()): number => {
  if (!lockedUntil) return 0;
  const until = Date.parse(lockedUntil);
  if (!Number.isFinite(until) || until <= nowMs) return 0;
  return Math.ceil((until - nowMs) / 60_000);
};

/** ข้อความจากกล้องดูเป็น QR รับของของเราไหม (กันสแกนโดน QR อื่นแล้วยิงไปเปล่าๆ) */
export const looksLikePickupQr = (scanned: string): boolean => /^tp-pickup:\d+:\d{6}$/.test(scanned.trim());

/**
 * ลิงก์ Google Maps ไปจุดรับของ — มีพิกัดใช้พิกัด ไม่มีใช้ชื่อร้าน+ที่อยู่
 * @returns null เมื่อไม่มีอะไรให้ค้นหา
 */
export const pickupMapUrl = (point: StorePickupPoint | null): string | null => {
  if (!point) return null;
  if (point.latitude !== null && point.longitude !== null) {
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${point.latitude},${point.longitude}`)}`;
  }
  const query = [point.store_name, point.address].filter(Boolean).join(' ').trim();
  return query ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}` : null;
};
