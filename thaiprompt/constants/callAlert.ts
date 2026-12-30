/**
 * 📞 แจ้งเตือนสายเข้าของร้าน (ลูกค้าโทรสอบถาม) — ช่องแจ้งเตือน Android + ไฟล์เสียงกริ่ง
 *
 * ต้องตรงกับ ShopCallReach::RINGTONE / SILENT ฝั่งเซิร์ฟเวอร์ (tests/Unit/OrderChat/CallAlertParityTest.php ตรวจ)
 * ⚠️ Android แก้เสียงของช่องที่สร้างไปแล้วไม่ได้ — เปลี่ยนไฟล์เสียง = ต้องเปลี่ยนชื่อช่อง/ไฟล์ใหม่
 */

/** สายกำลังเรียกเข้า (เสียงกริ่ง 24 วินาที) */
export const CALL_CHANNEL_ID = 'incoming_call';
export const CALL_SOUND = 'incoming_call.wav';

/** สายที่ไม่ต้องรับแล้ว (รับที่เครื่องอื่น/จบแล้ว) — เงียบ แทนที่รายการที่กำลังดัง */
export const CALL_DONE_CHANNEL_ID = 'call_done';

/** ป้ายแจ้งเตือนของสาย — ต้องตรงกับ ShopCallReach::pushTag() */
export const callPushTag = (callId: number): string => `shop-call-${callId}`;
