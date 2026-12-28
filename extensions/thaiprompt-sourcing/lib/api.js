/**
 * ตัวเรียก API ของเว็บ Thaiprompt
 * โทเคนถูกส่งไปที่เว็บที่บันทึกไว้เท่านั้น ไม่ตาม redirect และไม่ถูกเขียนลง log หรือข้อความผิดพลาด
 */
import { encodeBody, originPattern } from './util.js';

/** kind: auth | http | network | permission */
export class ApiError extends Error {
  constructor(kind, message, { status = 0, retryAfterMs = 0 } = {}) {
    super(message);
    this.name = 'ApiError';
    this.kind = kind;
    this.status = status;
    this.retryAfterMs = retryAfterMs;
  }
}

/** ทุกคำขอต้องจบภายใน 24 วินาที ไม่อย่างนั้น service worker อาจถูกปิดกลางทาง */
const REQUEST_TIMEOUT_MS = 24_000;

/**
 * @param {{siteUrl:string, token:string}} auth
 * @param {string} path เช่น /claim
 * @param {object|string} body object หรือ JSON ที่แปลงไว้แล้ว
 * @param {AbortSignal} [signal] ใช้ยกเลิกการรอเมื่อผู้ใช้กดหยุดหรือเปลี่ยนการตั้งค่า
 */
export async function callApi(auth, path, body, signal) {
  const allowed = await chrome.permissions.contains({ origins: [originPattern(auth.siteUrl)] });
  if (!allowed) {
    throw new ApiError('permission', 'Chrome ยังไม่อนุญาตให้ติดต่อเว็บนี้ เปิดหน้าตั้งค่าแล้วกดบันทึกอีกครั้ง');
  }

  const timeout = AbortSignal.timeout(REQUEST_TIMEOUT_MS);
  let response;
  let text;
  try {
    response = await fetch(`${auth.siteUrl}/api/sourcing/v1${path}`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${auth.token}`,
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: typeof body === 'string' ? body : encodeBody(body),
      credentials: 'omit',
      cache: 'no-store',
      redirect: 'error',
      referrerPolicy: 'no-referrer',
      signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
    });
    text = await response.text();
  } catch {
    throw new ApiError('network', timeout.aborted ? 'เว็บตอบช้าเกินไป' : 'ติดต่อเว็บไม่ได้');
  }

  if (response.status === 401) {
    throw new ApiError('auth', 'โทเคนไม่ถูกต้องหรือถูกยกเลิกแล้ว', { status: 401 });
  }
  if (!response.ok) {
    const seconds = Number(response.headers.get('Retry-After'));
    throw new ApiError('http', `เว็บตอบกลับด้วยรหัส ${response.status}`, {
      status: response.status,
      retryAfterMs: Number.isFinite(seconds) ? Math.max(0, seconds * 1000) : 0,
    });
  }

  let data = null;
  try {
    data = JSON.parse(text);
  } catch {
    // ตกไปที่การตรวจด้านล่าง
  }
  if (!data || typeof data !== 'object') {
    throw new ApiError('http', 'เว็บตอบกลับมาในรูปแบบที่อ่านไม่ได้', { status: response.status });
  }
  return data;
}
