/**
 * ตัวช่วยแบบ pure ของระบบ "เรียกช่าง/บริการ" (ลูกค้า + ช่าง)
 *
 * ไม่ import react-native — ทดสอบด้วย jest ได้ตรงๆ (utils/__tests__/serviceBooking.test.ts)
 */

export type Tone = 'neutral' | 'gold' | 'success' | 'danger' | 'info' | 'warning';

// =====================================================
// สถานะการจอง (ฝั่งลูกค้า)
// =====================================================

export type ServiceBookingStatus =
  | 'pending'
  | 'paid'
  | 'notifying_provider'
  | 'waiting_provider'
  | 'provider_rejected'
  | 'provider_accepted'
  | 'provider_on_way'
  | 'in_progress'
  | 'completed'
  | 'cancelled';

export interface BookingStatusInfo {
  label: string;
  tone: Tone;
  /** ไอคอนเส้น (ชื่อใน components/ui/iconPaths.ts) */
  icon: string;
  /** คำอธิบายสั้นสำหรับลูกค้า */
  hint: string;
}

export const BOOKING_STATUS: Record<ServiceBookingStatus, BookingStatusInfo> = {
  pending: { label: 'รอชำระเงิน', tone: 'warning', icon: 'hourglass', hint: 'ยังไม่ได้ชำระเงิน ระบบจึงยังไม่หาช่าง ยกเลิกแล้วจองใหม่ได้' },
  paid: { label: 'กำลังหาผู้ให้บริการ', tone: 'info', icon: 'magnifying-glass', hint: 'ระบบกำลังหาช่างใกล้คุณ ถ้าไม่มีผู้รับงาน ระบบคืนเงินให้อัตโนมัติ' },
  notifying_provider: { label: 'รอช่างยืนยัน', tone: 'info', icon: 'bell-ringing', hint: 'ส่งงานให้ช่างแล้ว รอช่างกดรับงาน' },
  waiting_provider: { label: 'รอช่างยืนยัน', tone: 'info', icon: 'bell-ringing', hint: 'ส่งงานให้ช่างแล้ว รอช่างกดรับงาน' },
  provider_rejected: { label: 'กำลังหาช่างคนใหม่', tone: 'warning', icon: 'arrows-clockwise', hint: 'ช่างคนก่อนไม่สะดวก ระบบกำลังหาช่างคนใหม่ให้' },
  provider_accepted: { label: 'ช่างรับงานแล้ว', tone: 'success', icon: 'handshake', hint: 'ช่างจะเดินทางไปตามเวลานัด' },
  provider_on_way: { label: 'ช่างกำลังเดินทาง', tone: 'gold', icon: 'navigation-arrow', hint: 'ช่างกำลังไปหาคุณ ติดตามตำแหน่งได้ด้านล่าง' },
  in_progress: { label: 'กำลังให้บริการ', tone: 'gold', icon: 'gear-six', hint: 'ช่างกำลังทำงานให้คุณ' },
  completed: { label: 'เสร็จสิ้น', tone: 'success', icon: 'check-circle', hint: 'ขอบคุณที่ใช้บริการ ให้คะแนนช่างได้เลย' },
  cancelled: { label: 'ยกเลิกแล้ว', tone: 'danger', icon: 'x-circle', hint: '' },
};

const UNKNOWN_STATUS: BookingStatusInfo = { label: 'กำลังดำเนินการ', tone: 'neutral', icon: 'clock', hint: '' };

/** ข้อมูลแสดงผลของสถานะ (สถานะที่ไม่รู้จัก = กลางๆ) */
export const bookingStatusInfo = (status: string | null | undefined): BookingStatusInfo =>
  (status && (BOOKING_STATUS as Record<string, BookingStatusInfo>)[status]) || UNKNOWN_STATUS;

/** ขั้นตอนใน timeline ของลูกค้า */
export const BOOKING_STEPS: Array<{ key: string; label: string; icon: string }> = [
  { key: 'booked', label: 'จองแล้ว', icon: 'receipt' },
  { key: 'searching', label: 'หาช่าง', icon: 'magnifying-glass' },
  { key: 'accepted', label: 'ช่างรับงาน', icon: 'handshake' },
  { key: 'on_way', label: 'เดินทาง', icon: 'navigation-arrow' },
  { key: 'in_progress', label: 'ให้บริการ', icon: 'gear-six' },
  { key: 'completed', label: 'เสร็จสิ้น', icon: 'check-circle' },
];

/** index ขั้นปัจจุบันใน BOOKING_STEPS (-1 = ยกเลิก) */
export const bookingStepIndex = (status: string | null | undefined): number => {
  switch (status) {
    case 'pending':
      return 0;
    case 'paid':
    case 'notifying_provider':
    case 'waiting_provider':
    case 'provider_rejected':
      return 1;
    case 'provider_accepted':
      return 2;
    case 'provider_on_way':
      return 3;
    case 'in_progress':
      return 4;
    case 'completed':
      return 5;
    case 'cancelled':
      return -1;
    default:
      return 0;
  }
};

const ACTIVE = new Set<string>([
  'pending',
  'paid',
  'notifying_provider',
  'waiting_provider',
  'provider_rejected',
  'provider_accepted',
  'provider_on_way',
  'in_progress',
]);

/** ยังไม่จบ (อยู่แท็บ "กำลังดำเนินการ") */
export const isActiveBooking = (status: string | null | undefined): boolean => !!status && ACTIVE.has(status);

/** ลูกค้ายกเลิกได้ (ก่อนเริ่มให้บริการ) */
export const isCancellableBooking = (status: string | null | undefined): boolean =>
  !!status && ACTIVE.has(status) && status !== 'in_progress';

/** ลูกค้ารีวิวได้ */
export const canReviewBooking = (booking: { status?: string | null; rating?: unknown; rated_at?: unknown } | null | undefined): boolean =>
  !!booking && booking.status === 'completed' && !booking.rated_at && !(Number(booking.rating) > 0);

/** แสดงแผนที่ติดตามช่าง */
export const isTrackableBooking = (status: string | null | undefined): boolean =>
  status === 'provider_on_way' || status === 'in_progress';

// =====================================================
// งานของช่าง
// =====================================================

export type ProviderJobTab = 'new' | 'active' | 'history';

export const PROVIDER_TABS: Array<{ key: ProviderJobTab; label: string }> = [
  { key: 'new', label: 'งานใหม่' },
  { key: 'active', label: 'กำลังทำ' },
  { key: 'history', label: 'ประวัติ' },
];

/**
 * ข้อความป้ายสถานะฝั่งช่าง — server ส่ง status_text ในมุมลูกค้า ("รอช่างยืนยัน")
 * สองสถานะนี้ช่างเป็นคนกดเอง จึงต้องพูดกับช่าง · สถานะอื่นใช้ข้อความจาก server
 */
export const providerJobLabel = (status: string | null | undefined, statusText?: string | null): string => {
  if (status === 'waiting_provider' || status === 'notifying_provider') return 'รอคุณตอบรับ';
  if (status === 'provider_accepted') return 'คุณรับงานแล้ว';
  return statusText || status || '';
};

/** สีป้ายสถานะงานของช่าง */
export const providerJobTone = (status: string | null | undefined): Tone => {
  switch (status) {
    case 'notifying_provider':
    case 'waiting_provider':
    case 'paid':
      return 'warning';
    case 'provider_accepted':
      return 'info';
    case 'provider_on_way':
    case 'in_progress':
      return 'gold';
    case 'completed':
      return 'success';
    case 'cancelled':
    case 'provider_rejected':
      return 'danger';
    default:
      return 'neutral';
  }
};

// =====================================================
// เวลา / เงิน / รูป
// =====================================================

/** แปลงค่าตัวเลขจาก API (decimal มาเป็น string) */
export const toNum = (value: unknown, fallback: number = 0): number => {
  const n = typeof value === 'number' ? value : Number(value);
  return Number.isFinite(n) ? n : fallback;
};

/** นับถอยหลังเป็นข้อความ mm:ss หรือ h ชม. m นาที (หมดเวลา = null) */
export const formatCountdown = (deadlineIso: string | null | undefined, nowMs: number = Date.now()): string | null => {
  if (!deadlineIso) return null;
  const t = Date.parse(deadlineIso);
  if (!Number.isFinite(t)) return null;
  const left = Math.floor((t - nowMs) / 1000);
  if (left <= 0) return null;
  const h = Math.floor(left / 3600);
  const m = Math.floor((left % 3600) / 60);
  const s = left % 60;
  if (h > 0) return `${h} ชม. ${m} นาที`;
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
};

/** ระยะเวลาบริการเป็นข้อความ */
export const formatDurationMinutes = (minutes: unknown): string | null => {
  const m = Math.round(toNum(minutes, 0));
  if (m <= 0) return null;
  if (m < 60) return `${m} นาที`;
  const h = Math.floor(m / 60);
  const r = m % 60;
  return r ? `${h} ชม. ${r} นาที` : `${h} ชม.`;
};

const TH_MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const TH_DAYS = ['อา.', 'จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.'];

/** วันที่+เวลาแบบไทยสั้น เช่น "พ. 19 พ.ย. 14:30" */
export const formatThaiDateTimeShort = (iso: string | null | undefined): string => {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '-';
  const hh = String(d.getHours()).padStart(2, '0');
  const mm = String(d.getMinutes()).padStart(2, '0');
  return `${TH_DAYS[d.getDay()]} ${d.getDate()} ${TH_MONTHS[d.getMonth()]} ${hh}:${mm}`;
};

export interface DayOption {
  /** YYYY-MM-DD ตามเวลาเครื่อง */
  key: string;
  /** "วันนี้" / "พรุ่งนี้" / "ศ. 21" */
  label: string;
  sub: string;
  date: Date;
}

const ymd = (d: Date): string =>
  `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

/** วันให้เลือกจอง (วันนี้ + n-1 วันถัดไป) */
export const buildDayOptions = (count: number = 7, now: Date = new Date()): DayOption[] => {
  const out: DayOption[] = [];
  for (let i = 0; i < count; i += 1) {
    const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() + i);
    out.push({
      key: ymd(d),
      label: i === 0 ? 'วันนี้' : i === 1 ? 'พรุ่งนี้' : `${TH_DAYS[d.getDay()]} ${d.getDate()}`,
      sub: `${d.getDate()} ${TH_MONTHS[d.getMonth()]}`,
      date: d,
    });
  }
  return out;
};

/**
 * ช่วงเวลาให้เลือก (HH:mm) ของวันนั้น — ตัดช่วงที่ผ่านไปแล้ว/ใกล้เกินไป (ต้องจองล่วงหน้าอย่างน้อย leadMinutes)
 */
export const buildTimeSlots = (
  day: Date,
  options: { startHour?: number; endHour?: number; stepMinutes?: number; leadMinutes?: number; now?: Date } = {}
): string[] => {
  const { startHour = 8, endHour = 20, stepMinutes = 30, leadMinutes = 60, now = new Date() } = options;
  const earliest = now.getTime() + leadMinutes * 60_000;
  const slots: string[] = [];
  for (let minutes = startHour * 60; minutes <= endHour * 60; minutes += stepMinutes) {
    const d = new Date(day.getFullYear(), day.getMonth(), day.getDate(), Math.floor(minutes / 60), minutes % 60);
    if (d.getTime() < earliest) continue;
    slots.push(`${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`);
  }
  return slots;
};

/** รวมวัน + เวลา (HH:mm) เป็น ISO 8601 (UTC) — ไม่ถูกต้อง = null */
export const combineDayTime = (day: Date, hhmm: string): string | null => {
  const m = /^(\d{1,2}):(\d{2})$/.exec(hhmm);
  if (!m) return null;
  const d = new Date(day.getFullYear(), day.getMonth(), day.getDate(), Number(m[1]), Number(m[2]));
  return Number.isNaN(d.getTime()) ? null : d.toISOString();
};

/** เวลา HH:mm ถูกต้อง */
export const isValidHHmm = (value: string): boolean => /^([01]\d|2[0-3]):[0-5]\d$/.test(value.trim());

/**
 * แปลงรูปจาก server เป็น https URL (path ภายใน → ต่อกับเว็บหลัก) — ไม่ใช่ https = ทิ้ง
 * images อาจมาเป็น array หรือ JSON string
 */
export const resolveImageList = (raw: unknown, base: string): string[] => {
  let list: unknown = raw;
  if (typeof raw === 'string') {
    const s = raw.trim();
    if (s.startsWith('[')) {
      try {
        list = JSON.parse(s);
      } catch {
        list = [];
      }
    } else {
      list = s ? [s] : [];
    }
  }
  if (!Array.isArray(list)) return [];
  const root = base.replace(/\/+$/, '');
  const out: string[] = [];
  for (const item of list) {
    const url = typeof item === 'string' ? item : item && typeof item === 'object' ? (item as any).url ?? (item as any).path : null;
    if (typeof url !== 'string' || !url.trim()) continue;
    const u = url.trim();
    if (/^https:\/\//i.test(u)) out.push(u);
    else if (/^[a-z]+:/i.test(u) || u.startsWith('//')) continue;
    else if (u.startsWith('/')) out.push(`${root}${u}`);
    else out.push(`${root}/storage/${u.replace(/^storage\//, '')}`);
  }
  return out;
};

/** จัดกลุ่มพื้นที่ตามจังหวัด (เรียงชื่อจังหวัด) */
export const groupAreasByProvince = <T extends { province?: string | null }>(areas: T[]): Array<{ province: string; areas: T[] }> => {
  const map = new Map<string, T[]>();
  for (const a of areas) {
    const key = (a.province || '').trim() || 'อื่นๆ';
    const list = map.get(key) || [];
    list.push(a);
    map.set(key, list);
  }
  return Array.from(map.entries())
    .sort((x, y) => x[0].localeCompare(y[0], 'th'))
    .map(([province, list]) => ({ province, areas: list }));
};

/** ไอคอนตามชื่อหมวดบริการ (server ส่ง icon เป็นอีโมจิ/ชื่อ FontAwesome — ไม่ใช้) */
export const serviceCategoryIcon = (name: string | null | undefined): string => {
  const n = String(name || '');
  // ชุดไอคอนเส้นไม่มีเกล็ดหิมะ — ใช้เฟือง (เดิม 'fire' = ไฟลุก สื่อผิดสำหรับแอร์)
  if (/แอร์|air/i.test(n)) return 'gear-six';
  if (/ไฟ|electric/i.test(n)) return 'lightning';
  if (/ประปา|น้ำ|plumb/i.test(n)) return 'arrows-clockwise';
  if (/นวด|สปา|massage|spa/i.test(n)) return 'hand-heart';
  if (/แม่บ้าน|ทำความสะอาด|clean|maid/i.test(n)) return 'house';
  if (/ซ่อม|ช่าง|repair/i.test(n)) return 'gear-six';
  if (/ขน|ย้าย|move/i.test(n)) return 'truck';
  if (/สวน|ต้นไม้|garden/i.test(n)) return 'plant';
  if (/สัตว์|pet/i.test(n)) return 'heart';
  if (/สอน|เรียน|tutor/i.test(n)) return 'graduation-cap';
  if (/ความงาม|ทำผม|เล็บ|beauty/i.test(n)) return 'sparkle';
  if (/รถ|car/i.test(n)) return 'truck';
  return 'squares-four';
};

/** สีจาก server ใช้ได้เฉพาะ hex (#RGB / #RRGGBB) */
export const safeHexColor = (value: unknown): string | null =>
  typeof value === 'string' && /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(value.trim()) ? value.trim() : null;
