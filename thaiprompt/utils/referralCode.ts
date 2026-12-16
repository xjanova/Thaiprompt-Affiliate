/**
 * รหัสชวนเพื่อนตอนสมัครผ่านปุ่ม LINE / Facebook / Google ในหน้าเข้าสู่ระบบ
 *
 * - normalizeReferralCode: ตัดช่องว่าง เหลือเฉพาะรูปแบบที่เซิร์ฟเวอร์รับ (ตัวอักษร ตัวเลข - _ ไม่เกิน 30 ตัว)
 *   รูปแบบผิด = ไม่ส่ง (เซิร์ฟเวอร์ก็ตัดทิ้งเหมือนกัน การเข้าสู่ระบบไม่ล้มเพราะรหัส)
 * - pending: จำรหัสระหว่างผู้ใช้ไปกดอนุญาตที่ LINE — deep link อาจเปิดหน้า login ใบใหม่ (state ของหน้าเดิมหาย)
 *   จึงเก็บระดับโมดูลแบบเดียวกับ claimLineCode · ใช้ได้ครั้งเดียว
 * - รหัสมีผลเฉพาะตอนสร้างบัญชีใหม่ บัญชีเดิมไม่ย้ายผู้แนะนำ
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
