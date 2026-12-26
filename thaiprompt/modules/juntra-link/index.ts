/**
 * โมดูลเนทีฟ JuntraLink (Android) — ตั๋วขอเข้าสู่ระบบจากแอพจันทราที่ผ่านการตรวจผู้เรียกแล้ว
 *
 * iOS / Expo Go / build ที่ยังไม่มีโมดูลนี้ = ไม่มีคำขอเสมอ (หน้า juntra-link บอกว่าไม่พบคำขอ)
 */
import { Platform } from 'react-native';
import { requireOptionalNativeModule } from 'expo';

interface JuntraLinkNative {
  pendingTicket(): string | null;
  clear(): void;
  returnToJuntra(): boolean;
}

const native =
  Platform.OS === 'android' ? requireOptionalNativeModule<JuntraLinkNative>('JuntraLink') : null;

/** ตั๋วที่รอให้ลูกค้ากดอนุญาต — null = ไม่มีคำขอจากแอพจันทราตัวจริง */
export function pendingJuntraTicket(): string | null {
  const ticket = native?.pendingTicket() ?? null;
  return typeof ticket === 'string' && /^[a-f0-9]{64}$/.test(ticket) ? ticket : null;
}

/** ทิ้งตั๋ว (ส่งแล้ว / ไม่อนุญาต) */
export function clearJuntraTicket(): void {
  native?.clear();
}

/** เปิดแอพจันทรากลับขึ้นมา — false = เปิดไม่ได้ (ไม่มีแอพ / ไม่มีโมดูล) */
export function returnToJuntra(): boolean {
  return native?.returnToJuntra() ?? false;
}
