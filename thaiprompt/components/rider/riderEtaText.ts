/**
 * riderEtaText — ข้อความ "ไรเดอร์ถึงในกี่นาที" ใช้ร่วมกันทั้งผู้ซื้อและร้าน (logic ล้วน)
 *
 * ตัวเลขมาจาก server เท่านั้น (App\Support\RiderEta): ก่อนรับของ = ถึงร้าน (pickup) · หลังรับของ = ถึงจุดส่ง (dropoff)
 * ตำแหน่งเก่ากว่า 5 นาที / งานจบแล้ว / server รุ่นเก่า = null → ไม่แสดงอะไรเลย (ห้ามเดาเอง)
 */

export type RiderEtaTarget = 'pickup' | 'dropoff';

export interface RiderEtaInfo {
  eta_minutes: number | null;
  eta_target: RiderEtaTarget | null;
}

export const NO_ETA: RiderEtaInfo = { eta_minutes: null, eta_target: null };

/** อ่านค่าจากคำตอบ server — ขาดข้างใดข้างหนึ่ง/ค่าผิด = ไม่มีเวลาถึง */
export const parseRiderEta = (raw: unknown): RiderEtaInfo => {
  const value = (raw && typeof raw === 'object' ? raw : {}) as { eta_minutes?: unknown; eta_target?: unknown };
  if (value.eta_minutes === null || value.eta_minutes === undefined || value.eta_minutes === '') return NO_ETA;
  const minutes = Number(value.eta_minutes);
  const target = value.eta_target === 'pickup' || value.eta_target === 'dropoff' ? value.eta_target : null;
  if (!target || !Number.isFinite(minutes) || minutes < 0) return NO_ETA;
  return { eta_minutes: Math.max(1, Math.ceil(minutes)), eta_target: target };
};

/** "ไรเดอร์ถึงร้านในประมาณ 5 นาที" / "ถึงคุณในประมาณ 8 นาที" (ร้านเห็น "ถึงลูกค้า…") — ไม่มีเวลา = null */
export const riderEtaText = (raw: unknown, viewer: 'buyer' | 'shop'): string | null => {
  const { eta_minutes: minutes, eta_target: target } = parseRiderEta(raw);
  if (minutes === null || target === null) return null;
  if (target === 'pickup') return `ไรเดอร์ถึงร้านในประมาณ ${minutes} นาที`;
  return viewer === 'buyer' ? `ถึงคุณในประมาณ ${minutes} นาที` : `ถึงลูกค้าในประมาณ ${minutes} นาที`;
};

/** จุดที่ไรเดอร์กำลังมุ่งไปตามสถานะงาน (ใช้เลือกว่าจะวัดระยะถึงร้านหรือถึงจุดส่ง) */
export const riderTargetOf = (status: string | null | undefined): RiderEtaTarget | null => {
  if (status === 'accepted' || status === 'picking_up') return 'pickup';
  if (status === 'picked_up' || status === 'delivering') return 'dropoff';
  return null;
};
