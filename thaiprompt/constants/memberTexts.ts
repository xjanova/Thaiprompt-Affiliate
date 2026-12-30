/**
 * ข้อความเรื่องประเภทสมาชิกและการชวนเพื่อนที่แสดงในแอป
 *
 * กติกา (เจ้าของสั่ง 2026-12-18 + นโยบาย Google Play): ไม่มีคำเรื่องรายได้ ค่าตอบแทน คะแนน PV ส่วนแบ่ง GP หรือเปอร์เซ็นต์
 * และไม่สัญญารางวัลที่ปิดอยู่ — รายละเอียดอยู่บนเว็บไซต์เท่านั้น · มีเทสต์คุมคำต้องห้ามที่ constants/__tests__/memberTexts.test.ts
 */

/** ประเภทสมาชิก — server รับ member_type: consumer | business (ไม่ส่ง = ผู้บริโภค) */
export type MemberType = 'consumer' | 'business';

export const MEMBER_TYPE_TEXTS: Record<MemberType, { title: string; desc: string }> = {
  consumer: { title: 'ผู้บริโภค', desc: 'ช้อปสินค้า สั่งอาหาร และเรียกไรเดอร์' },
  business: { title: 'นักธุรกิจ', desc: 'ใช้งานได้เหมือนผู้บริโภค และดูแลทีมของตัวเอง ดูรายละเอียดบนเว็บไซต์' },
};

/** การ์ดท้ายหน้าชวนเพื่อน */
export const INVITE_NOTE = 'ชวนเพื่อนมาใช้งานด้วยกัน ดูรายละเอียดบนเว็บไซต์';

/** การ์ดท้ายหน้าชวนเพื่อนของ build Play (ไม่มีปุ่มไปเว็บ จึงไม่ชี้ไปเว็บ) */
export const INVITE_NOTE_PLAIN = 'ชวนเพื่อนมาใช้งานด้วยกัน';
