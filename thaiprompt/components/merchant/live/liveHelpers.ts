/**
 * ตัวช่วยของหน้าไลฟ์สดฝั่งผู้ขาย — ป้ายสถานะ/ข้อความไทย/วันเวลา (ไม่มี UI)
 *
 * วันเวลา: ผู้ขายเลือกตามนาฬิกาเครื่อง แต่ส่งให้ server เป็นเวลาไทย (+07:00) เสมอ
 * (server เก็บเวลาแบบไม่มีโซน และ app.timezone = Asia/Bangkok — ส่ง UTC ไปจะเพี้ยน 7 ชั่วโมง)
 */

import type { IconName } from '@/components/ui';
import type { Tone } from '@/theme';
import type { LiveComment } from '@/services/api/liveApi';
import type { LiveOutput, RestreamBilling, RestreamPlatform } from '@/services/api/sellerLiveApi';
import { isThaiText } from '@/services/api/client';

// =====================================================
// สถานะไลฟ์
// =====================================================

export const isLiveFinished = (status: string): boolean => status === 'ended' || status === 'cancelled';

export const LIVE_STATUS_LABEL: Record<string, string> = {
  live: 'กำลังไลฟ์',
  scheduled: 'ยังไม่เริ่ม',
  ended: 'จบแล้ว',
  cancelled: 'ยกเลิกแล้ว',
};

export const LIVE_STATUS_TONE: Record<string, Tone> = {
  live: 'danger',
  scheduled: 'info',
  ended: 'neutral',
  cancelled: 'neutral',
};

export const liveStatusLabel = (status: string): string => LIVE_STATUS_LABEL[status] ?? 'ไม่ทราบสถานะ';
export const liveStatusTone = (status: string): Tone => LIVE_STATUS_TONE[status] ?? 'neutral';

/** เหตุที่ไลฟ์จบ (LiveSessionService::end · LiveTickCommand · แอดมิน) */
export const endedReasonLabel = (reason: string | null): string | null => {
  switch (reason) {
    case 'host':
      return 'ร้านกดจบไลฟ์เอง';
    case 'host_timeout':
      return 'สัญญาณภาพหายเกิน 10 นาที ระบบจบไลฟ์ให้อัตโนมัติ';
    case 'max_duration':
      return 'ไลฟ์ครบเวลาสูงสุดที่ระบบกำหนด';
    case 'disabled':
      return 'ระบบไลฟ์ถูกปิดชั่วคราว';
    case 'admin':
      return 'ทีมงานปิดไลฟ์นี้';
    default:
      return null;
  }
};

// =====================================================
// วิธีส่งภาพ
// =====================================================

export const INGEST_MODE_OPTIONS: {
  key: 'whip' | 'rtmps';
  title: string;
  hint: string;
  icon: IconName;
}[] = [
  {
    key: 'whip',
    title: 'ไลฟ์จากกล้องมือถือ (WebRTC)',
    hint: 'เปิดกล้องในแอปแล้วไลฟ์ได้เลย ภาพถึงคนดูเร็ว แต่ไม่มีย้อนหลัง และส่งต่อ Facebook/YouTube ไม่ได้',
    icon: 'device-mobile',
  },
  {
    key: 'rtmps',
    title: 'ไลฟ์ผ่านโปรแกรม OBS/Larix (RTMPS) — ส่งต่อ Facebook/YouTube ได้ และมีย้อนหลัง',
    hint: 'ใช้โปรแกรมไลฟ์บนคอมหรือแอป Larix Broadcaster วางที่อยู่เซิร์ฟเวอร์และคีย์ที่แอปให้',
    icon: 'broadcast',
  },
];

export const ingestModeShortLabel = (mode: string): string =>
  mode === 'whip' ? 'กล้องมือถือ (WebRTC)' : 'OBS/Larix (RTMPS)';

// =====================================================
// ส่งต่อไปแพลตฟอร์มอื่น
// =====================================================

export const PLATFORM_LABEL: Record<RestreamPlatform, string> = {
  facebook: 'Facebook Live',
  youtube: 'YouTube Live',
  tiktok: 'TikTok Live',
  custom: 'ปลายทางอื่น (RTMP)',
};

export const platformLabel = (platform: string): string =>
  PLATFORM_LABEL[platform as RestreamPlatform] ?? 'ปลายทางอื่น (RTMP)';

/** วิธีหาคีย์สตรีมของแต่ละแพลตฟอร์ม (ตรงกับหน้าเว็บ /seller/live/restream) */
export const PLATFORM_HELP: Record<RestreamPlatform, string> = {
  facebook: 'Facebook: เปิด Live Producer › เลือก "ซอฟต์แวร์สตรีมมิง" › คัดลอก "คีย์สตรีม" (ติ๊ก "ใช้คีย์สตรีมถาวร" จะไม่ต้องวางใหม่ทุกครั้ง)',
  youtube: 'YouTube: เปิด YouTube Studio › ถ่ายทอดสด › แท็บ "สตรีม" › คัดลอก "คีย์สตรีม" (บัญชีต้องเปิดใช้การถ่ายทอดสดแล้ว)',
  tiktok: 'TikTok: ต้องเป็นบัญชีที่ TikTok เปิดสิทธิ์ไลฟ์ผ่านคีย์สตรีม — คัดลอกทั้ง Server URL และ Stream key มาวาง คีย์ของ TikTok เปลี่ยนทุกครั้งที่ไลฟ์',
  custom: 'ปลายทางอื่น: ใส่ที่อยู่ขึ้นต้นด้วย rtmp:// หรือ rtmps:// และคีย์สตรีมจากผู้ให้บริการ',
};

export const OUTPUT_STATUS_LABEL: Record<string, string> = {
  pending: 'กำลังเริ่ม',
  active: 'กำลังส่งต่อ',
  stopped: 'หยุดแล้ว',
  failed: 'ไม่สำเร็จ',
};

export const OUTPUT_STATUS_TONE: Record<string, Tone> = {
  pending: 'info',
  active: 'success',
  stopped: 'neutral',
  failed: 'danger',
};

export const isOutputRunning = (o: LiveOutput): boolean => o.status === 'pending' || o.status === 'active';

/** เหตุที่หยุดส่งต่อ / ข้อผิดพลาด (ข้อความดิบที่ไม่ใช่ภาษาไทยไม่แสดง) */
export const outputNote = (o: LiveOutput): string | null => {
  if (o.status === 'failed') return o.error && isThaiText(o.error) ? o.error : 'เริ่มส่งต่อไม่สำเร็จ ตรวจสอบ URL และคีย์ของปลายทาง';
  switch (o.stop_reason) {
    case 'insufficient_balance':
      return 'หยุดเพราะเงินในกระเป๋าไม่พอ';
    case 'session_ended':
      return 'หยุดพร้อมจบไลฟ์';
    case 'host_timeout':
      return 'หยุดเพราะสัญญาณภาพหาย';
    case 'manual':
      return 'หยุดเอง';
    default:
      return null;
  }
};

/** คำอธิบายค่าบริการส่งต่อ (ตรงกับหน้าเว็บ) */
export const billingDescription = (b: RestreamBilling): string => {
  if (b.mode === 'per_minute') {
    return `คิดตามเวลาที่ส่งต่อจริง ${formatMoney(b.rate_per_minute)} ต่อนาที ต่อ 1 ปลายทาง — หักจากกระเป๋าเงินทุก ${b.block_minutes} นาที ยอดไม่พอระบบจะหยุดส่งต่อเอง (ไลฟ์ในแอปยังอยู่)`;
  }
  if (b.mode === 'pass') {
    return `ใช้แพ็กส่งต่อ ${formatMoney(b.pass_price)} ต่อ ${b.pass_days} วัน ส่งต่อได้ไม่จำกัดเวลา`;
  }
  return 'ช่วงนี้ส่งต่อได้ฟรี';
};

// =====================================================
// ตัวเลข / เงิน
// =====================================================

export const formatMoney = (n: number): string =>
  `฿${(Number.isFinite(n) ? n : 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export const formatCount = (n: number): string => Math.max(0, Math.round(Number.isFinite(n) ? n : 0)).toLocaleString('th-TH');

/** นาที → "1 ชม. 5 นาที" */
export const formatMinutes = (minutes: number): string => {
  const m = Math.max(0, Math.floor(minutes));
  if (m < 60) return `${m} นาที`;
  const h = Math.floor(m / 60);
  const rest = m % 60;
  return rest > 0 ? `${h} ชม. ${rest} นาที` : `${h} ชม.`;
};

/** เวลาที่ผ่านไปตั้งแต่ iso (ใช้แสดง "ไลฟ์มาแล้ว 12 นาที") */
export const minutesSince = (iso: string | null, nowMs: number = Date.now()): number => {
  if (!iso) return 0;
  const t = new Date(iso).getTime();
  if (Number.isNaN(t)) return 0;
  return Math.max(0, Math.floor((nowMs - t) / 60000));
};

// =====================================================
// วันเวลา (ไม่พึ่ง Intl — ชื่อวัน/เดือนไทยคงที่)
// =====================================================

const THAI_WEEKDAYS_SHORT = ['อา.', 'จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.'];
const THAI_WEEKDAYS = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
const THAI_MONTHS_SHORT = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

const pad2 = (n: number): string => (n < 10 ? `0${n}` : String(n));

export const thaiWeekdayShort = (d: Date): string => THAI_WEEKDAYS_SHORT[d.getDay()];

/** "วันศุกร์ที่ 18 ธ.ค. เวลา 19:30 น." (ตามนาฬิกาเครื่อง) */
export const formatScheduleLong = (d: Date): string =>
  `วัน${THAI_WEEKDAYS[d.getDay()]}ที่ ${d.getDate()} ${THAI_MONTHS_SHORT[d.getMonth()]} เวลา ${pad2(d.getHours())}:${pad2(d.getMinutes())} น.`;

/** "18 ธ.ค." */
export const formatDayShort = (d: Date): string => `${d.getDate()} ${THAI_MONTHS_SHORT[d.getMonth()]}`;

export const formatClock = (iso: string | null): string => {
  if (!iso) return '';
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '' : `${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
};

/** วันเดียวกันตามนาฬิกาเครื่อง */
export const isSameDay = (a: Date, b: Date): boolean =>
  a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();

/** เวลา → สตริงเวลาไทย "YYYY-MM-DDTHH:mm:00+07:00" (ไม่ขึ้นกับโซนเวลาของเครื่อง) */
export const toBangkokIso = (d: Date): string => {
  const shifted = new Date(d.getTime() + 7 * 60 * 60 * 1000);
  return (
    `${shifted.getUTCFullYear()}-${pad2(shifted.getUTCMonth() + 1)}-${pad2(shifted.getUTCDate())}` +
    `T${pad2(shifted.getUTCHours())}:${pad2(shifted.getUTCMinutes())}:00+07:00`
  );
};

/** ISO จาก server → Date (ไม่ถูกต้อง = null) */
export const parseIso = (iso: string | null): Date | null => {
  if (!iso) return null;
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? null : d;
};

// =====================================================
// คอมเมนต์
// =====================================================

/** เก็บคอมเมนต์ไว้แสดงไม่เกินนี้ (ไลฟ์ยาวๆ ไม่ให้หน่วยความจำบวม) */
export const MAX_SELLER_COMMENTS = 200;

export const mergeComments = (prev: LiveComment[], incoming: LiveComment[]): LiveComment[] => {
  if (incoming.length === 0) return prev;
  const seen = new Set(prev.map((c) => c.id));
  const merged = [...prev, ...incoming.filter((c) => c.id > 0 && !seen.has(c.id))];
  merged.sort((a, b) => a.id - b.id);
  return merged.length > MAX_SELLER_COMMENTS ? merged.slice(merged.length - MAX_SELLER_COMMENTS) : merged;
};
