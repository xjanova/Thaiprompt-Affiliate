/**
 * อีเมลบัญชีส่งถึงคนจริงได้ไหม (2026-12-19) — กติกาเดียวกับ server: App\Support\AccountEmail::isDeliverable
 *
 * บัญชีที่สมัครด้วย LINE / Facebook / Google แบบกดครั้งเดียวได้อีเมลแทนชั่วคราว เช่น
 *   lineoauth_…@thaiprompt.local · line_…@line.local · {LINE userId}@line.user · deleted+…@invalid
 * ถอนเงินต้องมีอีเมลจริงก่อน (server ตอบ EMAIL_REQUIRED / email_ready = false)
 *
 * ใช้แค่ตัดสินว่าจะแสดงอะไรในแอป — server เป็นคนตัดสินจริงเสมอ
 */

/** โดเมนสงวนของระบบ (App\Rules\NotReservedEmailDomain::RESERVED_DOMAINS) */
const RESERVED_DOMAINS = ['thaiprompt.local'];
/** โดเมนสังเคราะห์ที่ TLD ไม่ได้อยู่ในรายการด้านล่าง */
const SYNTHETIC_DOMAINS = ['line.user'];
/** TLD ใช้งานพิเศษ — ไม่มีกล่องจดหมายจริงบนอินเทอร์เน็ต */
const NON_DELIVERABLE_TLDS = ['local', 'invalid', 'test', 'localhost', 'example'];

const SIMPLE_EMAIL = /^[^\s@]+@[^\s@]+$/;

const matchesDomain = (domain: string, list: string[]): boolean =>
  list.some((d) => domain === d || domain.endsWith(`.${d}`));

/** อีเมลนี้เป็นอีเมลจริงที่ส่งถึงเจ้าของได้ (ไม่ใช่อีเมลแทนของระบบ) */
export const isDeliverableEmail = (email: unknown): boolean => {
  if (typeof email !== 'string') return false;
  const value = email.trim();
  if (value === '' || !SIMPLE_EMAIL.test(value)) return false;

  const domain = value.slice(value.lastIndexOf('@') + 1).toLowerCase().replace(/\.+$/, '');
  if (domain === '' || matchesDomain(domain, RESERVED_DOMAINS) || matchesDomain(domain, SYNTHETIC_DOMAINS)) return false;

  const tld = domain.includes('.') ? domain.slice(domain.lastIndexOf('.') + 1) : domain;
  return !NON_DELIVERABLE_TLDS.includes(tld);
};

/** path หน้าโปรไฟล์บนเว็บ (เปลี่ยนอีเมล = ส่งรหัสยืนยัน 6 หลัก) — เปิดผ่าน openWebsite (ล็อกอินให้) */
export const WEB_PROFILE_PATH = '/user/profile';
