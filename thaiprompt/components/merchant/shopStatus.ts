/**
 * ร้านตลาดสดที่ลูกค้ายังมองไม่เห็น — บอกเจ้าของร้านว่าต้องทำอะไรต่อ (ใช้ทั้ง 3 หน้า: สมัคร / หน้าร้าน / ตั้งค่าร้าน)
 *
 * - kyc_required = เจ้าของร้านยังไม่ยืนยันตัวตน → ปุ่มไปหน้ายืนยันตัวตน (ทำเสร็จแล้วร้านขึ้นเอง)
 * - ข้อความมาจาก server (status_message) · server รุ่นเก่าไม่ส่ง = ใช้ข้อความกลาง
 */

export interface ShopStatusSource {
  is_visible_to_buyers?: boolean;
  is_verified?: boolean;
  kyc_required?: boolean;
  status_message?: string | null;
  can_operate?: boolean;
}

export type ShopStatusAction = 'kyc' | 'support' | 'none';

export interface ShopStatusInfo {
  title: string;
  message: string;
  action: ShopStatusAction;
}

/** หน้ายืนยันตัวตนจากฝั่งร้าน */
export const SHOP_KYC_PATH = '/ekyc?from=seller';

/** null = ลูกค้าเห็นร้านตามปกติ */
export const shopStatusInfo = (shop: ShopStatusSource): ShopStatusInfo | null => {
  if (shop.is_visible_to_buyers !== false) return null;
  const message = typeof shop.status_message === 'string' ? shop.status_message.trim() : '';

  // ถูกระงับ/ปิดใช้งาน มาก่อนเสมอ: ยืนยันตัวตนแล้วก็ยังขายไม่ได้
  const blocked = shop.can_operate === false;

  if (shop.kyc_required === true && !blocked) {
    return {
      title: 'ยืนยันตัวตนเพื่อเริ่มขาย',
      message: message || 'ยืนยันตัวตนก่อน ลูกค้าจึงจะเห็นร้าน ระหว่างนี้ลงเมนูเตรียมไว้ได้เลย',
      action: 'kyc',
    };
  }
  // ยังไม่ผ่านการยืนยัน = รอทีมงานอย่างเดียว ไม่มีอะไรให้กด
  if (shop.is_verified === false && !blocked) {
    return {
      title: 'รอทีมงานยืนยันร้าน',
      message: message || 'ลูกค้าจะเห็นร้านเมื่อทีมงานยืนยันแล้ว ระหว่างนี้ลงเมนูเตรียมไว้ได้เลย',
      action: 'none',
    };
  }
  return {
    title: 'ลูกค้ายังมองไม่เห็นร้าน',
    message: message || 'ร้านยังขายไม่ได้ในตอนนี้ กรุณาติดต่อทีมงาน',
    action: 'support',
  };
};
