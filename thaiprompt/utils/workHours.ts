/**
 * เวลาทำงานของผู้รับงาน — ตัวช่วยแบบ pure (server: App\Services\ServiceTrades\WorkHours)
 *
 * mode any = รับทุกเวลา · set = เฉพาะวันและเวลาที่ตั้ง · เลิกน้อยกว่าเริ่ม = ข้ามคืน · เท่ากัน = ทั้งวัน
 */

export interface WorkDay {
  /** 1 = จันทร์ ... 7 = อาทิตย์ */
  day: number;
  on: boolean;
  start: string;
  end: string;
}

export interface WorkHours {
  mode: 'any' | 'set';
  days: WorkDay[];
  /** รับงานด่วนนอกเวลาด้วย (ต้องกดรับเอง) */
  urgent_anytime: boolean;
  /** false = มีแต่ค่าที่แอปรุ่นก่อนเติมให้ ยังไม่ได้ยืนยันเอง */
  confirmed: boolean;
  summary: string;
  on_shift: boolean;
  next_shift_text: string | null;
}

/** ข้อมูลที่ส่ง server */
export interface WorkHoursBody {
  mode: 'any' | 'set';
  days: WorkDay[];
  urgent_anytime: boolean;
}

export const DAY_NAMES: Record<number, string> = { 1: 'จันทร์', 2: 'อังคาร', 3: 'พุธ', 4: 'พฤหัสบดี', 5: 'ศุกร์', 6: 'เสาร์', 7: 'อาทิตย์' };
const DAY_NUMBERS = [1, 2, 3, 4, 5, 6, 7];
const START = '08:00';
const END = '18:00';

/** ชุดเวลาที่ใช้บ่อย แตะครั้งเดียวใส่ให้ทุกวันที่เปิดอยู่ */
export const QUICK_HOURS: ReadonlyArray<{ label: string; start: string; end: string }> = [
  { label: 'กลางวัน 08:00-18:00', start: '08:00', end: '18:00' },
  { label: 'เย็นถึงดึก 17:00-23:00', start: '17:00', end: '23:00' },
  { label: 'กลางคืน 20:00-06:00', start: '20:00', end: '06:00' },
  { label: 'ทั้งวัน', start: '00:00', end: '00:00' },
];

export const defaultWorkHours = (): WorkHours => ({
  mode: 'any',
  days: DAY_NUMBERS.map((day) => ({ day, on: day <= 6, start: START, end: END })),
  urgent_anytime: false,
  confirmed: true,
  summary: 'รับงานทุกเวลา',
  on_shift: true,
  next_shift_text: null,
});

const isTime = (v: unknown): v is string => typeof v === 'string' && /^([01]\d|2[0-3]):[0-5]\d$/.test(v);

/** null = server รุ่นเก่า (ยังไม่รู้จักเวลาทำงานแบบนี้) */
export const normalizeWorkHours = (raw: any): WorkHours | null => {
  if (!raw || (raw.mode !== 'any' && raw.mode !== 'set')) return null;
  const rows: any[] = Array.isArray(raw.days) ? raw.days : [];
  return {
    mode: raw.mode,
    days: DAY_NUMBERS.map((day) => {
      const row = rows.find((r) => Number(r?.day) === day);
      return { day, on: row?.on === true, start: isTime(row?.start) ? row.start : START, end: isTime(row?.end) ? row.end : END };
    }),
    urgent_anytime: raw.urgent_anytime === true,
    confirmed: raw.confirmed !== false,
    summary: typeof raw.summary === 'string' && raw.summary ? raw.summary : 'รับงานทุกเวลา',
    on_shift: raw.on_shift !== false,
    next_shift_text: typeof raw.next_shift_text === 'string' && raw.next_shift_text ? raw.next_shift_text : null,
  };
};

export const setDay = (hours: WorkHours, day: number, patch: Partial<WorkDay>): WorkHours => ({
  ...hours,
  days: hours.days.map((d) => (d.day === day ? { ...d, ...patch } : d)),
});

/** ใส่เวลาเดียวกันให้ทุกวันที่เปิดอยู่ */
export const applyToOpenDays = (hours: WorkHours, start: string, end: string): WorkHours => ({
  ...hours,
  days: hours.days.map((d) => (d.on ? { ...d, start, end } : d)),
});

/** พิมพ์ตัวเลขล้วน "0830" → "08:30" */
export const typeTime = (text: string): string => {
  const digits = text.replace(/\D/g, '').slice(0, 4);
  return digits.length > 2 ? `${digits.slice(0, 2)}:${digits.slice(2)}` : digits;
};

/** คำอธิบายท้ายวันที่ข้ามคืนหรือทั้งวัน */
export const dayNote = (d: WorkDay): string | null => {
  if (!d.on || !isTime(d.start) || !isTime(d.end)) return null;
  if (d.start === d.end) return 'ครบ 24 ชั่วโมง';
  return d.end < d.start ? 'เลิกวันถัดไป' : null;
};

export const workHoursError = (hours: WorkHours): string | null => {
  if (hours.mode === 'any') return null;
  const open = hours.days.filter((d) => d.on);
  if (open.length === 0) return 'เลือกวันทำงานอย่างน้อยหนึ่งวัน';
  const bad = open.find((d) => !isTime(d.start) || !isTime(d.end));
  return bad ? `ใส่เวลาของวัน${DAY_NAMES[bad.day]}ให้ครบ เช่น 08:00` : null;
};

export const workHoursBody = (hours: WorkHours): WorkHoursBody => ({ mode: hours.mode, days: hours.days, urgent_anytime: hours.urgent_anytime });
