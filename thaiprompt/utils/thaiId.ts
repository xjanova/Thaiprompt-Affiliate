/**
 * ตรวจเลขบัตรประชาชนไทย / เบอร์มือถือ / บัญชีธนาคาร (pure — ทดสอบใน utils/__tests__/thaiId.test.ts)
 */

/** ตัดทุกอย่างที่ไม่ใช่ตัวเลข */
export const onlyDigits = (value: string | null | undefined): string => String(value ?? '').replace(/\D/g, '');

/**
 * เลขบัตรประชาชน 13 หลัก + checksum
 * หลักที่ 13 = (11 - (ผลรวม หลักที่ i × (13 - i) สำหรับ i = 0..11) mod 11) mod 10
 */
export const isValidThaiIdCard = (value: string | null | undefined): boolean => {
  const id = onlyDigits(value);
  if (!/^\d{13}$/.test(id)) return false;
  // หลักแรกเป็น 0 ไม่มีในบัตรจริง
  if (id[0] === '0') return false;
  let sum = 0;
  for (let i = 0; i < 12; i += 1) sum += Number(id[i]) * (13 - i);
  return (11 - (sum % 11)) % 10 === Number(id[12]);
};

/** ข้อความผิดพลาดภาษาไทยของเลขบัตร (ถูกต้อง = null) */
export const thaiIdCardError = (value: string | null | undefined): string | null => {
  const id = onlyDigits(value);
  if (!id) return 'กรอกเลขบัตรประชาชน';
  if (id.length !== 13) return 'เลขบัตรประชาชนต้องมี 13 หลัก';
  return isValidThaiIdCard(id) ? null : 'เลขบัตรประชาชนไม่ถูกต้อง ตรวจอีกครั้งนะ';
};

/** จัดรูป 1-2345-67890-12-3 ระหว่างพิมพ์ */
export const formatThaiIdCard = (value: string): string => {
  const d = onlyDigits(value).slice(0, 13);
  const parts = [d.slice(0, 1), d.slice(1, 5), d.slice(5, 10), d.slice(10, 12), d.slice(12, 13)].filter(Boolean);
  return parts.join('-');
};

/** เบอร์มือถือไทย 0xxxxxxxxx (10 หลัก) */
export const isValidThaiMobile = (value: string | null | undefined): boolean => /^0\d{9}$/.test(onlyDigits(value));

/** เลขบัญชีธนาคาร 10-15 หลัก */
export const isValidBankAccount = (value: string | null | undefined): boolean => /^\d{10,15}$/.test(onlyDigits(value));
