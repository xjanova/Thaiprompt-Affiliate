/**
 * riderPickText — ข้อความในรายชื่อไรเดอร์ที่ร้านเลือก (logic ล้วน)
 *
 * ตัวเลขทั้งหมดมาจาก server (StoreRiderPickerService): เวลาถึงร้าน · ระยะเส้นตรง · อายุของตำแหน่ง · เวลาที่น่าจะว่าง
 * server รุ่นเก่าไม่ส่ง = ไม่แสดงบรรทัดนั้น (ห้ามเดาเอง)
 */

import type { StoreRiderCandidate } from '@/services/api/merchantApi';

/** ตำแหน่งเก่าตั้งแต่กี่นาทีขึ้นไปต้องเตือนร้าน (ตรงกับ App\Support\RiderEta::STALE_MINUTES) */
export const PICK_STALE_MINUTES = 5;
/** โหลดรายชื่อใหม่ทุกกี่มิลลิวินาทีระหว่างเปิดรายชื่อค้างไว้ */
export const PICK_REFRESH_MS = 30_000;

type PickRow = Pick<
  StoreRiderCandidate,
  'distance_km' | 'eta_to_pickup_minutes' | 'location_age_minutes' | 'free_in_minutes' | 'status' | 'status_label'
>;

const whole = (value: unknown): number | null => {
  if (value === null || value === undefined || value === '') return null;
  const n = Number(value);
  return Number.isFinite(n) && n >= 0 ? Math.round(n) : null;
};

/** "ถึงร้านประมาณ 6 นาที · ห่าง 1.2 กม." — ไม่รู้ทั้งคู่ = null */
export const pickArrivalText = (r: PickRow): string | null => {
  const eta = whole(r.eta_to_pickup_minutes);
  const km = r.distance_km === null || r.distance_km === undefined ? null : Number(r.distance_km);
  const parts = [
    eta !== null ? `ถึงร้านประมาณ ${Math.max(1, eta)} นาที` : null,
    km !== null && Number.isFinite(km) ? `ห่าง ${km} กม.` : null,
  ].filter(Boolean);
  return parts.length > 0 ? parts.join(' · ') : null;
};

/** ตำแหน่งเก่าเกินไป → เตือนว่าอาจไม่ได้อยู่ตรงนี้แล้ว · ยังใหม่/ไม่รู้ = null */
export const pickStaleText = (r: PickRow): string | null => {
  const age = whole(r.location_age_minutes);
  return age !== null && age >= PICK_STALE_MINUTES ? `ตำแหน่งเมื่อ ${age} นาทีก่อน อาจไม่ได้อยู่ตรงนี้แล้ว` : null;
};

/** สถานะ + เวลาที่น่าจะว่างของคนที่กำลังส่งงานอื่น */
export const pickStatusText = (r: PickRow): string => {
  const free = r.status === 'busy' ? whole(r.free_in_minutes) : null;
  const label = r.status_label ?? '';
  return free !== null ? [label, `ว่างในประมาณ ${Math.max(1, free)} นาที`].filter(Boolean).join(' · ') : label;
};

export type PickOutcomeStatus = 'sent' | 'unavailable_opened_to_all' | 'buyer_locked_rider';

export interface PickOutcome {
  status: PickOutcomeStatus;
  message: string;
}

const OUTCOME_TITLE: Record<PickOutcomeStatus, string> = {
  sent: 'ส่งงานให้ไรเดอร์แล้ว',
  unavailable_opened_to_all: 'ไรเดอร์ที่เลือกไม่ว่างแล้ว',
  buyer_locked_rider: 'ลูกค้าเลือกไรเดอร์ไว้แล้ว',
};

/** ผลการเลือกไรเดอร์จากคำตอบ server (pick_outcome) — server รุ่นเก่า/ไม่ได้เลือกไรเดอร์ = null */
export const parsePickOutcome = (raw: unknown): PickOutcome | null => {
  const value = raw && typeof raw === 'object' ? (raw as { status?: unknown; message?: unknown }) : null;
  const status = value?.status;
  if (status !== 'sent' && status !== 'unavailable_opened_to_all' && status !== 'buyer_locked_rider') return null;
  const message = typeof value?.message === 'string' ? value.message.trim() : '';
  return message ? { status, message } : null;
};

export const pickOutcomeTitle = (outcome: PickOutcome): string => OUTCOME_TITLE[outcome.status];
