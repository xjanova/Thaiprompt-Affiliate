/**
 * ฟังก์ชันล้วน ๆ ที่ไม่แตะ chrome.* จึงทดสอบใน Node ได้ตรง ๆ
 */

export const DEFAULT_SITE = 'https://main.thaiprompt.online';

/** ขนาดเนื้อหาสูงสุดที่ส่งได้ต่อครั้ง (สัญญากับเซิร์ฟเวอร์คือต่ำกว่า 1.5 MB) */
export const MAX_BODY_BYTES = 1_450_000;

const DEFAULT_CONFIG = { paused: false, min_gap_ms: 8000, page_timeout_ms: 45000 };

/** ข้อผิดพลาดของงาน — code ต้องเป็นค่าที่เซิร์ฟเวอร์รู้จัก */
export class JobError extends Error {
  constructor(code, message, captchaUrl = null) {
    super(message);
    this.name = 'JobError';
    this.code = code;
    this.captchaUrl = captchaUrl;
  }
}

/** ช่วงรอก่อนลองใหม่: 5, 10, 20, 40, 60, 60... วินาที บวกสุ่มเล็กน้อยแต่ไม่เกิน 60 */
export function backoffMs(attempt, random = Math.random) {
  const step = Math.min(Math.max(1, attempt), 10) - 1;
  const base = Math.min(60_000, 5_000 * 2 ** step);
  return Math.min(60_000, Math.round(base * (1 + random() * 0.2)));
}

const HOUR_MS = 3_600_000;

/** พักกี่มิลลิวินาทีหลังถูกขอยืนยันตัวตนครั้งที่ tries: 2, 4, 8, 12, 12... ชั่วโมง บวกสุ่มไม่เกิน 20% */
export function captchaWaitMs(tries, random = Math.random) {
  const hours = Math.min(12, 2 * 2 ** (Math.min(Math.max(1, tries), 10) - 1));
  return Math.round(hours * HOUR_MS * (1 + random() * 0.2));
}

/** ถูกถามครั้งที่เท่าไร: นับต่อถ้ายังติดอยู่ หรือเพิ่งผ่านไปไม่ถึง 24 ชั่วโมง */
export function nextCaptchaTries(captcha, last, now) {
  const recent = last && now - last.clearedAt < 24 * HOUR_MS ? last.tries : 0;
  return Math.min(10, (captcha ? captcha.tries ?? 1 : recent) + 1);
}

/** เวลาที่จะลองเปิดหน้าใหม่เอง (สถานะจากรุ่น 1.0.0 ไม่มี retryAt) */
export function captchaRetryAt(captcha) {
  return captcha.retryAt ?? captcha.at + 2 * HOUR_MS;
}

/** ระยะพักระหว่างงาน: ไม่ต่ำกว่าค่าที่เซิร์ฟเวอร์กำหนด บวกสุ่มไม่เกิน 30% */
export function gapWithJitter(minGapMs, random = Math.random) {
  return Math.round(minGapMs * (1 + random() * 0.3));
}

/**
 * เหลือเวลารออีกกี่มิลลิวินาที
 * ถ้ามากเกิน cap แปลว่านาฬิกาเครื่องถูกปรับย้อนหลัง จึงไม่รอ
 */
export function remainingWait(until, now, cap) {
  const left = (Number(until) || 0) - now;
  return left > 0 && left <= cap ? left : 0;
}

/** ตรวจค่า config จากเซิร์ฟเวอร์ ค่าที่ใช้ไม่ได้จะใช้ค่าเดิมแทน */
export function cleanConfig(raw, previous) {
  const base = { ...DEFAULT_CONFIG, ...previous };
  const number = (value, fallback, min, max) =>
    Number.isFinite(value) ? Math.min(max, Math.max(min, value)) : fallback;
  return {
    paused: typeof raw?.paused === 'boolean' ? raw.paused : base.paused,
    min_gap_ms: number(raw?.min_gap_ms, base.min_gap_ms, 0, 600_000),
    page_timeout_ms: number(raw?.page_timeout_ms, base.page_timeout_ms, 5_000, 180_000),
  };
}

/** คืน origin ของเว็บที่ใช้ได้ หรือโยนข้อความภาษาไทยที่แสดงให้ผู้ใช้เห็นได้เลย */
export function normalizeSite(input) {
  let url;
  try {
    url = new URL(String(input).trim());
  } catch {
    throw new Error('ที่อยู่เว็บไม่ถูกต้อง ตัวอย่างที่ถูกคือ https://main.thaiprompt.online');
  }
  const local = url.hostname === 'localhost' || url.hostname === '127.0.0.1';
  if (url.protocol !== 'https:' && !(url.protocol === 'http:' && local)) {
    throw new Error('ที่อยู่เว็บต้องขึ้นต้นด้วย https:// (http ใช้ได้เฉพาะ localhost)');
  }
  if (url.username || url.password) {
    throw new Error('ห้ามใส่ชื่อผู้ใช้หรือรหัสผ่านในที่อยู่เว็บ');
  }
  return url.origin;
}

/** รูปแบบสิทธิ์ของ Chrome สำหรับเว็บนั้น (match pattern ไม่รวมพอร์ต) */
export function originPattern(site) {
  const url = new URL(site);
  return `${url.protocol}//${url.hostname}/*`;
}

/** วันที่ตามเวลาเครื่อง ใช้แยกยอดของแต่ละวัน */
export function dayKey(date = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** เลือกเฉพาะ key ที่ต้องการและมีค่าอยู่จริง */
export function pick(source, keys) {
  const out = {};
  for (const key of keys) {
    if (source?.[key] !== undefined) out[key] = source[key];
  }
  return out;
}

/**
 * แปลงเป็น JSON โดยซ่อมอักขระ surrogate ที่ขาดคู่
 * (อีโมจิที่ถูกตัดครึ่งทำให้ json_decode ของ PHP ปฏิเสธทั้งก้อน)
 */
export function encodeBody(body) {
  return JSON.stringify(body, (_key, value) =>
    typeof value === 'string' ? value.toWellFormed() : value);
}

export function byteLength(text) {
  return new TextEncoder().encode(text).length;
}

/** รอตามเวลา และเลิกรอทันทีเมื่อ signal ถูกยกเลิก */
export function sleep(ms, signal) {
  return new Promise((resolve) => {
    if (signal?.aborted) return resolve();
    const finish = () => {
      clearTimeout(timer);
      signal?.removeEventListener('abort', finish);
      resolve();
    };
    const timer = setTimeout(finish, ms);
    signal?.addEventListener('abort', finish);
  });
}
