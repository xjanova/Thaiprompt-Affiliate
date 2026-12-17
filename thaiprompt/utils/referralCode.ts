/**
 * รหัสชวนเพื่อนตอนสมัครผ่านปุ่ม LINE / Facebook / Google ในหน้าเข้าสู่ระบบ
 *
 * - normalizeReferralCode: ตัดช่องว่าง เหลือเฉพาะรูปแบบที่เซิร์ฟเวอร์รับ (ตัวอักษร ตัวเลข - _ ไม่เกิน 30 ตัว)
 *   รูปแบบผิด = ไม่ส่ง (เซิร์ฟเวอร์ก็ตัดทิ้งเหมือนกัน การเข้าสู่ระบบไม่ล้มเพราะรหัส)
 * - pending: จำรหัสระหว่างผู้ใช้ไปกดอนุญาตที่ LINE — deep link อาจเปิดหน้า login ใบใหม่ (state ของหน้าเดิมหาย)
 *   จึงเก็บระดับโมดูลแบบเดียวกับ claimLineCode · ใช้ได้ครั้งเดียว
 * - รหัสมีผลเฉพาะตอนสร้างบัญชีใหม่ บัญชีเดิมไม่ย้ายผู้แนะนำ
 * - referralFormatError / referralBlockMessage (2026-12-16): ตรวจรหัสก่อนพาไปหน้า LINE / Facebook / Google
 *   ทางปุ่มเหล่านี้เซิร์ฟเวอร์ข้ามรหัสที่ใช้ไม่ได้แบบเงียบๆ (ไปใต้ผู้แนะนำตั้งต้น) แอปจึงถามก่อน
 *   ให้ตรงกับฟอร์มสมัครด้วยอีเมล: ไม่พบรหัส / รหัสของสมาชิกที่ถูกระงับ = ให้แก้หรือลบรหัสก่อน
 */

export const REFERRAL_CODE_MAX = 30;

const VALID = /^[A-Za-z0-9_-]+$/;

/** ทำความสะอาดรหัสที่ผู้ใช้พิมพ์ / ได้จากลิงก์ → คืน undefined เมื่อว่างหรือรูปแบบผิด */
export const normalizeReferralCode = (raw: unknown): string | undefined => {
  if (typeof raw !== 'string') return undefined;
  const code = raw.replace(/\s/g, '');
  if (code === '' || code.length > REFERRAL_CODE_MAX || !VALID.test(code)) return undefined;
  return code;
};

let pendingReferral: string | undefined;

/** จำรหัสไว้ก่อนเปิดหน้าอนุญาตของ LINE */
export const setPendingReferral = (raw: unknown): void => {
  pendingReferral = normalizeReferralCode(raw);
};

/** หยิบรหัสที่จำไว้ (ใช้ครั้งเดียว — หยิบแล้วล้าง) */
export const takePendingReferral = (): string | undefined => {
  const code = pendingReferral;
  pendingReferral = undefined;
  return code;
};

/** ข้อความเมื่อรหัสที่พิมพ์มีอักขระที่ใช้ไม่ได้ (null = รูปแบบใช้ได้ หรือไม่ได้ใส่รหัส) */
export const referralFormatError = (raw: unknown): string | null => {
  if (typeof raw !== 'string' || raw.replace(/\s/g, '') === '') return null;
  return normalizeReferralCode(raw)
    ? null
    : 'รหัสชวนเพื่อนมีได้แค่ตัวอักษรอังกฤษ ตัวเลข - และ _ ตรวจอีกครั้ง หรือลบรหัสออกนะ';
};

/** คำตอบของ POST /referral-codes/check */
export interface ReferralCheck {
  valid: boolean;
  reason?: 'blocked' | 'not_found' | string | null;
  message?: string | null;
}

const REFERRAL_BLOCK_FALLBACK: Record<string, string> = {
  blocked: 'รหัสแนะนำนี้ใช้สมัครไม่ได้แล้ว ใช้รหัสอื่นหรือเว้นว่างไว้นะ',
  not_found: 'ไม่พบรหัสแนะนำนี้ ตรวจสอบอีกครั้งนะ',
};

const hasThai = (text: unknown): text is string => typeof text === 'string' && /[\u0E00-\u0E7F]/.test(text);

/**
 * ผลตรวจรหัส → ข้อความที่ต้องแสดง (null = ไปต่อได้)
 * เซิร์ฟเวอร์ตอบว่าใช้ไม่ได้เท่านั้นที่หยุด — เน็ตหลุด / เซิร์ฟเวอร์รุ่นเก่ายังไม่มีเส้นนี้ = ไปต่อ
 * (เซิร์ฟเวอร์ข้ามรหัสที่ใช้ไม่ได้ให้เองอยู่แล้ว การเข้าสู่ระบบไม่ควรล้มเพราะตรวจรหัสไม่ได้)
 */
export const referralBlockMessage = (
  result: { success: boolean; data?: ReferralCheck | null } | null | undefined
): string | null => {
  if (!result?.success || !result.data || result.data.valid !== false) return null;
  if (hasThai(result.data.message)) return result.data.message;
  return REFERRAL_BLOCK_FALLBACK[String(result.data.reason)] ?? REFERRAL_BLOCK_FALLBACK.not_found;
};
