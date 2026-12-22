/**
 * ใบสมัครไรเดอร์ที่ "รอตรวจ" — ผู้สมัครยังต้องทำอะไรเองไหม (ตรรกะล้วน ให้ jest ทดสอบได้)
 *
 * server ไม่ให้แอดมินอนุมัติจนกว่าผู้สมัครจะยืนยันตัวตน (eKYC) และยินยอม PDPA
 * คนที่สมัครบนเว็บยังไม่ผ่านด่าน eKYC ตอนสมัคร → หน้านี้ต้องบอก ไม่ใช่บอกแค่ "ทีมงานกำลังตรวจ"
 */

/** ข้อมูลไรเดอร์เท่าที่ใช้ตัดสิน (ช่องที่ server รุ่นเก่าไม่ส่ง = optional) */
export interface PendingRiderInput {
  status: string;
  approval_blockers?: string[];
  kyc?: { status: string | null; verified: boolean } | null;
}

export interface PendingRiderTodo {
  /** none = ไม่ต้องทำ · needed = ต้องยืนยันตัวตน · reviewing = ส่งแล้ว รอเจ้าหน้าที่ตรวจ */
  kyc: 'none' | 'needed' | 'reviewing';
  /** ใบสมัครเก่าที่ไม่มีความยินยอม PDPA → ต้องส่งใบสมัครอีกครั้ง */
  pdpa: boolean;
}

/**
 * @example pendingRiderTodo({ status: 'pending', approval_blockers: ['KYC_REQUIRED'], kyc: { status: null, verified: false } })
 * // { kyc: 'needed', pdpa: false }
 */
export const pendingRiderTodo = (rider: PendingRiderInput): PendingRiderTodo => {
  const blockers = rider.status === 'pending' && Array.isArray(rider.approval_blockers) ? rider.approval_blockers : [];
  const needsKyc = blockers.includes('KYC_REQUIRED');

  return {
    kyc: !needsKyc ? 'none' : rider.kyc?.status === 'pending' ? 'reviewing' : 'needed',
    pdpa: blockers.includes('PDPA_REQUIRED'),
  };
};

/** ข้อความบนการ์ดสถานะ "รอตรวจใบสมัคร" — บอกสิ่งที่ต้องทำก่อนเสมอ */
export const pendingRiderMessage = (docsMissing: number, todo: PendingRiderTodo): string => {
  if (docsMissing > 0) return `อัปโหลดเอกสารอีก ${docsMissing} รายการ แล้วทีมงานจะเริ่มตรวจใบสมัครให้`;
  if (todo.pdpa) return 'กดแก้ไขใบสมัคร ติ๊กยินยอม PDPA แล้วส่งอีกครั้ง ทีมงานจึงจะอนุมัติได้';
  if (todo.kyc === 'reviewing') return 'เจ้าหน้าที่กำลังตรวจการยืนยันตัวตนของคุณ ผ่านแล้วทีมงานจึงจะอนุมัติใบสมัครได้';
  if (todo.kyc === 'needed') return 'เอกสารครบแล้ว เหลือยืนยันตัวตน ทีมงานจึงจะอนุมัติได้';
  return 'เอกสารครบแล้ว ทีมงานกำลังตรวจ ปกติใช้เวลา 1-3 วันทำการ';
};
