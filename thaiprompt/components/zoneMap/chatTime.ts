/**
 * เวลาข้อความแชทผู้จัดการเขตแบบสั้น (เวลาไทย)
 * - วันนี้ → "14:05" · เมื่อวาน → "เมื่อวาน" · ปีนี้ → "22 ธ.ค." · ปีอื่น → "22 ธ.ค. 68"
 * - ค่าว่าง/ผิดรูป → ""
 */

const MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const BKK_OFFSET_MS = 7 * 3600 * 1000;

/** วันที่ตามเวลาไทย (ไม่ขึ้นกับโซนเวลาของเครื่อง) */
const bkkParts = (ms: number) => {
  const d = new Date(ms + BKK_OFFSET_MS);
  return { y: d.getUTCFullYear(), m: d.getUTCMonth(), day: d.getUTCDate(), h: d.getUTCHours(), min: d.getUTCMinutes() };
};

const pad = (n: number) => (n < 10 ? '0' + n : String(n));

export const formatChatTime = (iso: string | null | undefined, now: number = Date.now()): string => {
  if (!iso) return '';
  const ms = Date.parse(iso);
  if (!Number.isFinite(ms)) return '';
  const t = bkkParts(ms);
  const n = bkkParts(now);
  const dayIndex = (p: { y: number; m: number; day: number }) => Date.UTC(p.y, p.m, p.day) / 86_400_000;
  const diffDays = dayIndex(n) - dayIndex(t);
  if (diffDays === 0) return `${pad(t.h)}:${pad(t.min)}`;
  if (diffDays === 1) return 'เมื่อวาน';
  const base = `${t.day} ${MONTHS[t.m]}`;
  return t.y === n.y ? base : `${base} ${String((t.y + 543) % 100).padStart(2, '0')}`;
};
