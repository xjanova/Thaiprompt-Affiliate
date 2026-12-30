/**
 * 📦 ส่งของด่วน (2026-12-30) — ตัวช่วยล้วน ทดสอบด้วย jest ได้
 *
 * ผู้ซื้อเรียกคนส่งของเอง (งานช่าง) หลังร้านกด "ของพร้อมส่ง": ค่าเรียกจ่ายตอนเรียก ค่าวิ่งตกลงกับคนส่ง
 * server รุ่นเก่าไม่ส่งคีย์ express เลย → ถือว่าใช้ไม่ได้และซ่อนตัวเลือก (ไม่เดา)
 */

import type { StorePickupPoint } from '@/services/api/shopApi';
import { normalizePickupPoint } from '@/utils/storePickup';

type Raw = Record<string, unknown>;

const obj = (v: unknown): Raw | null => (v && typeof v === 'object' && !Array.isArray(v) ? (v as Raw) : null);
const str = (v: unknown): string | null => (typeof v === 'string' && v.trim() !== '' ? v.trim() : null);
const num = (v: unknown, fallback = 0): number => {
  const n = typeof v === 'number' ? v : Number(v);
  return v !== null && v !== undefined && v !== '' && Number.isFinite(n) ? n : fallback;
};
/** รหัสรับของต้องเป็นตัวเลข 6 หลักเท่านั้น */
const code6 = (v: unknown): string | null => {
  const s = typeof v === 'number' ? String(v) : str(v);
  return s && /^\d{6}$/.test(s) ? s : null;
};
const qr = (code: string | null, v: unknown): string | null => {
  const s = str(v);
  return code && s && s.startsWith('tp-pickup:') ? s : null;
};

/** ตัวเลือกส่งของด่วนของร้านในตะกร้า */
export interface CartExpressOption {
  available: boolean;
  reason: string | null;
  /** ค่าเรียกคนส่งของ (บาท) — จ่ายตอนเรียก ไม่รวมในยอดสั่งซื้อ */
  call_fee: number;
  note: string | null;
}

export const normalizeCartExpress = (raw: unknown): CartExpressOption => {
  const r = obj(raw);
  return {
    available: r?.available === true,
    reason: str(r?.reason),
    call_fee: num(r?.call_fee),
    note: str(r?.note),
  };
};

export type ExpressStage =
  | 'awaiting_payment'
  | 'preparing'
  | 'ready_to_call'
  | 'searching'
  | 'courier_accepted'
  | 'with_courier'
  | 'delivered'
  | 'completed'
  | 'cancelled';

export interface ExpressCourier {
  name: string;
  photo: string | null;
  rating: number;
}

export interface ExpressChoice {
  key: string;
  label: string;
}

/** งานเรียกคนส่งของที่ผูกกับออเดอร์ */
export interface ExpressBooking {
  id: number;
  booking_number: string | null;
  status_text: string | null;
  courier: ExpressCourier | null;
}

/** ส่งของด่วนของออเดอร์ฝั่งผู้ซื้อ */
export interface OrderExpress {
  name: string;
  stage: ExpressStage | string;
  stage_text: string;
  call_fee: number;
  price_note: string | null;
  pickup: StorePickupPoint | null;
  destination: { name: string; address: string };
  items_text: string;
  can_call: boolean;
  call_blocked_reason: string | null;
  form: { weight: string | null; vehicle: string | null; weights: ExpressChoice[]; vehicles: ExpressChoice[] };
  code: string | null;
  qr_payload: string | null;
  booking: ExpressBooking | null;
  /** รอบล่าสุดไม่มีคนส่งรับงาน (คืนค่าเรียกแล้ว) */
  nobody_found: boolean;
  /** ไม่กดยืนยันถึงเวลานี้ = เงินเข้าร้าน (ISO) */
  auto_confirm_at: string | null;
}

const courier = (raw: unknown): ExpressCourier | null => {
  const r = obj(raw);
  return r ? { name: str(r.name) ?? 'คนส่งของ', photo: str(r.photo), rating: num(r.rating) } : null;
};

const choices = (raw: unknown): ExpressChoice[] =>
  (Array.isArray(raw) ? raw : [])
    .map((o) => ({ key: str(obj(o)?.key) ?? '', label: str(obj(o)?.label) ?? '' }))
    .filter((o) => o.key !== '' && o.label !== '');

/** @returns null เมื่อออเดอร์ไม่ได้ส่งของด่วน หรือ server รุ่นเก่า */
export const normalizeOrderExpress = (raw: unknown): OrderExpress | null => {
  const r = obj(raw);
  if (!r) return null;
  const form = obj(r.form);
  const booking = obj(r.booking);
  const to = obj(r.destination);
  const code = code6(r.code);
  const weights = choices(form?.weights);
  const vehicles = choices(form?.vehicles);
  const known = (list: ExpressChoice[], v: unknown) => list.find((o) => o.key === v)?.key ?? null;
  return {
    name: str(r.name) ?? 'ส่งของด่วน',
    stage: str(r.stage) ?? 'preparing',
    stage_text: str(r.stage_text) ?? '',
    call_fee: num(r.call_fee),
    price_note: str(r.price_note),
    pickup: normalizePickupPoint(r.pickup),
    destination: { name: str(to?.name) ?? '', address: str(to?.address) ?? '' },
    items_text: str(r.items_text) ?? '',
    // ไม่มีตัวเลือกให้กรอก = ส่งคำขอไม่ผ่านแน่ ไม่โชว์ปุ่ม
    can_call: r.can_call === true && weights.length > 0 && vehicles.length > 0,
    call_blocked_reason: str(r.call_blocked_reason),
    form: { weight: known(weights, form?.weight), vehicle: known(vehicles, form?.vehicle), weights, vehicles },
    code,
    qr_payload: qr(code, r.qr_payload),
    booking:
      booking && num(booking.id) > 0
        ? {
            id: num(booking.id),
            booking_number: str(booking.booking_number),
            status_text: str(booking.status_text),
            courier: courier(booking.courier),
          }
        : null,
    nobody_found: r.nobody_found === true,
    auto_confirm_at: str(r.auto_confirm_at),
  };
};

/** ส่งของด่วนของออเดอร์ฝั่งร้าน (ไม่มีรหัสรับของ ร้านต้องได้จากคนที่มารับ) */
export interface SellerOrderExpress {
  name: string;
  stage: ExpressStage | string;
  stage_text: string;
  ready_at: string | null;
  picked_up_at: string | null;
  code_locked_until: string | null;
  courier: ExpressCourier | null;
}

export const normalizeSellerExpress = (raw: unknown): SellerOrderExpress | null => {
  const r = obj(raw);
  if (!r) return null;
  return {
    name: str(r.name) ?? 'ส่งของด่วน',
    stage: str(r.stage) ?? 'preparing',
    stage_text: str(r.stage_text) ?? '',
    ready_at: str(r.ready_at),
    picked_up_at: str(r.picked_up_at),
    code_locked_until: str(r.code_locked_until),
    courier: courier(r.courier),
  };
};

/** ออเดอร์ร้านที่คนส่งต้องไปรับ (หน้างานของคนส่ง) */
export interface CourierOrder {
  order_number: string;
  store_name: string;
  items_count: number;
  handed_over: boolean;
  code: string | null;
  qr_payload: string | null;
}

export const normalizeCourierOrder = (raw: unknown): CourierOrder | null => {
  const r = obj(raw);
  const number = str(r?.order_number);
  if (!r || !number) return null;
  const code = code6(r.code);
  return {
    order_number: number,
    store_name: str(r.store_name) ?? 'ร้านค้า',
    items_count: num(r.items_count),
    handed_over: r.handed_over === true,
    code,
    qr_payload: qr(code, r.qr_payload),
  };
};

/** ค่าเรียกแบบอ่านง่าย (30 ไม่ใช่ 30.00) */
export const feeText = (amount: number): string =>
  amount.toLocaleString('th-TH', { minimumFractionDigits: Number.isInteger(amount) ? 0 : 2, maximumFractionDigits: 2 });
