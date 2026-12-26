/**
 * สถานะค่า GP ของร้าน (ตลาดไทยพร้อม + ร้าน e-commerce) — server ส่งชุดคีย์เดียวกันทุก endpoint ที่พูดเรื่อง GP
 *   gp_rate · gp_free · gp_free_until · gp_free_reason · gp_free_days_left · gp_free_pending
 *   gp_rate_after · gp_rate_after_label · gp_note (ประโยคไทยพร้อมแสดง)
 *
 * กติกา (เจ้าของกำหนด): ร้านใหม่ฟรีค่า GP เดือนแรก · หลังจากนั้นร้าน e-commerce คิดตามแพ็กเกจ ตลาดไทยพร้อมอัตราเดียวทุกร้าน
 * GP คือส่วนที่ระบบบวกเพิ่มบนราคาร้าน ไม่ได้หักจากเงินร้าน
 *
 * - ห้ามเขียนอัตราหรือวันที่ตายตัวในแอป ทุกตัวเลขมาจาก server
 * - server รุ่นเก่าไม่ส่งบางคีย์ / ส่งตัวเลขเป็นข้อความ → อ่านไม่ได้ = null แล้วซ่อนบรรทัดนั้น
 * - ไฟล์นี้ไม่ import อะไรเลย ใช้ได้ทั้งในแอปและในเทสต์
 */

export interface GpState {
  /** อัตราที่ใช้ตอนนี้ (%) */
  rate: number | null;
  /** ตอนนี้ฟรีค่า GP */
  free: boolean;
  /** วันสิ้นสุดช่วงฟรี (ISO) */
  freeUntil: string | null;
  /** new_shop = เดือนแรกของร้าน · campaign = แคมเปญทั้งระบบ */
  freeReason: string | null;
  /** เหลืออีกกี่วัน (0 = วันสุดท้าย) */
  daysLeft: number | null;
  /** ยังไม่เริ่มนับเดือนฟรี (รอร้านพร้อมขาย) */
  pending: boolean;
  /** อัตราหลังหมดช่วงฟรี (%) */
  rateAfter: number | null;
  rateAfterLabel: string | null;
  /** ประโยคไทยจาก server */
  note: string | null;
}

/** ประโยคเดียวที่ใช้อธิบาย GP ทุกหน้าของคนขาย */
export const GP_MARKUP_TEXT = 'ค่า GP บวกเพิ่มบนราคาร้าน ไม่ได้หักจากเงินร้าน';

const numberOrNull = (value: unknown): number | null => {
  if (typeof value === 'number') return Number.isFinite(value) ? value : null;
  if (typeof value !== 'string' || value.trim() === '') return null;
  const n = Number(value);
  return Number.isFinite(n) ? n : null;
};

/** อัตรา % ที่เป็นไปได้จริง (0–100) — นอกช่วง = อ่านไม่ได้ */
const rateOrNull = (value: unknown): number | null => {
  const n = numberOrNull(value);
  return n !== null && n >= 0 && n <= 100 ? n : null;
};

const textOrNull = (value: unknown): string | null => {
  if (typeof value !== 'string') return null;
  const t = value.trim();
  return t !== '' ? t : null;
};

const flag = (value: unknown): boolean => value === true || value === 1 || value === '1' || value === 'true';

/** อ่านสถานะ GP จาก payload ใดก็ได้ — null = server ไม่ได้บอกเรื่อง GP เลย (ซ่อนทั้งส่วน) */
export const normalizeGpState = (raw: unknown): GpState | null => {
  if (!raw || typeof raw !== 'object') return null;
  const d = raw as Record<string, unknown>;
  const free = flag(d.gp_free);
  const days = numberOrNull(d.gp_free_days_left);
  const state: GpState = {
    rate: rateOrNull(d.gp_rate),
    free,
    freeUntil: free ? textOrNull(d.gp_free_until) : null,
    freeReason: free ? textOrNull(d.gp_free_reason) : null,
    daysLeft: free && days !== null && days >= 0 ? Math.floor(days) : null,
    pending: !free && flag(d.gp_free_pending),
    rateAfter: rateOrNull(d.gp_rate_after),
    rateAfterLabel: textOrNull(d.gp_rate_after_label),
    note: textOrNull(d.gp_note),
  };
  return state.note !== null || state.rate !== null || state.free || state.pending ? state : null;
};

/** 10 → "10%" · 7.5 → "7.5%" · 12.345 → "12.35%" */
export const gpRateText = (rate: number): string => `${Math.round(rate * 100) / 100}%`;

/** วันที่แบบเดียวกับ gp_note (วว/ดด/ปปปป เวลาไทย) — อ่านไม่ได้ = null */
export const gpDateText = (iso: string | null): string | null => {
  if (!iso) return null;
  const time = Date.parse(iso);
  if (!Number.isFinite(time)) return null;
  // เลื่อนเป็นเวลาไทยเอง ไม่ขึ้นกับเขตเวลาของเครื่อง
  const d = new Date(time + 7 * 60 * 60 * 1000);
  const two = (n: number) => String(n).padStart(2, '0');
  return `${two(d.getUTCDate())}/${two(d.getUTCMonth() + 1)}/${d.getUTCFullYear()}`;
};

/** ป้ายสั้นบนการ์ด/แถว — null = ไม่รู้อัตรา ไม่ต้องแสดงป้าย */
export const gpBadgeText = (state: GpState | null): string | null => {
  if (!state) return null;
  if (state.free) return 'ฟรีค่า GP';
  if (state.pending) return 'รอเริ่มเดือนฟรี';
  return state.rate !== null ? `GP ${gpRateText(state.rate)}` : null;
};

/** บรรทัดหลัก: ใช้ gp_note ตามที่ server ส่ง · server รุ่นเก่าไม่มี → ประโยคสั้นจากช่องที่มี */
export const gpHeadline = (state: GpState): string => {
  if (state.note) return state.note;
  if (state.free) return 'ตอนนี้ฟรีค่า GP';
  if (state.pending) return 'ฟรีค่า GP เดือนแรก';
  return state.rate !== null && state.rate > 0 ? `ค่า GP ตอนนี้ ${gpRateText(state.rate)}` : 'ตอนนี้ไม่มีค่า GP';
};

/** เหลือเวลาฟรีอีกกี่วัน */
export const gpDaysLeftText = (state: GpState): string | null => {
  if (!state.free || state.daysLeft === null) return null;
  return state.daysLeft === 0 ? 'วันนี้เป็นวันสุดท้ายที่ฟรี' : `ฟรีอีก ${state.daysLeft} วัน`;
};

/**
 * บรรทัดเสริมใต้บรรทัดหลัก — บอกเฉพาะสิ่งที่ gp_note ยังไม่ได้บอก (ไม่พูดซ้ำ)
 * วันสิ้นสุด · วันที่เหลือ · เริ่มนับเมื่อไร · อัตราหลังหมดช่วงฟรี
 */
export const gpDetailLines = (state: GpState): string[] => {
  const headline = gpHeadline(state);
  const lines: string[] = [];

  if (state.free) {
    const until = gpDateText(state.freeUntil);
    const days = gpDaysLeftText(state);
    const parts = [until && !headline.includes(until) ? `ถึงวันที่ ${until}` : null, days].filter(Boolean);
    if (parts.length > 0) lines.push(parts.join(' · '));
  }

  if (state.pending && !headline.includes('เริ่มนับ')) lines.push('เริ่มนับเมื่อร้านพร้อมขาย');

  // แคมเปญที่ไม่กำหนดวันสิ้นสุดก็ต้องบอกอัตราหลังจากนั้นด้วย
  if ((state.free || state.pending) && state.rateAfter !== null) {
    const after = gpRateText(state.rateAfter);
    if (!headline.includes(after)) {
      lines.push(`หลังจากนั้น ${after}${state.rateAfterLabel ? ` (${state.rateAfterLabel})` : ''}`);
    }
  }

  return lines;
};

/** ใกล้หมดช่วงฟรี (7 วันสุดท้าย) — ใช้เน้นสีเตือน */
export const gpEndingSoon = (state: GpState): boolean => state.free && state.daysLeft !== null && state.daysLeft <= 7;
