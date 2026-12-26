/**
 * ร้านตลาดไทยพร้อมที่ลูกค้ายังมองไม่เห็น — เหตุผลและปุ่มขั้นต่อไปต้องตรงกับสถานะจริง
 */
import { SHOP_KYC_PATH, shopStatusInfo } from '../shopStatus';

describe('shopStatusInfo', () => {
  it('ลูกค้าเห็นร้านแล้ว = ไม่มีอะไรต้องเตือน', () => {
    expect(shopStatusInfo({ is_visible_to_buyers: true, is_verified: true, status_message: null })).toBeNull();
    expect(shopStatusInfo({})).toBeNull();
  });

  it('server รุ่นเก่าที่ยังขอยืนยันตัวตน → ข้อความจาก server + ปุ่มยืนยันตัวตน (ไม่บอกว่าต้องทำก่อนขาย)', () => {
    const info = shopStatusInfo({ is_visible_to_buyers: false, is_verified: false, kyc_required: true, can_operate: true, status_message: 'ร้านรอยืนยันตัวตน' });
    expect(info).toMatchObject({ action: 'kyc', message: 'ร้านรอยืนยันตัวตน' });
    expect(info?.title).not.toContain('ยืนยันตัวตน');
    expect(SHOP_KYC_PATH).toBe('/ekyc?from=profile');
  });

  it('รอทีมงานยืนยัน → ไม่มีปุ่ม และไม่ชวนยืนยันตัวตนซ้ำ', () => {
    const info = shopStatusInfo({ is_visible_to_buyers: false, is_verified: false, kyc_required: false, can_operate: true, status_message: 'ร้านรอแอดมินยืนยัน' });
    expect(info).toMatchObject({ action: 'none', message: 'ร้านรอแอดมินยืนยัน' });
  });

  it('ร้านถูกระงับ → ติดต่อทีมงาน แม้ยังไม่เคยผ่านการยืนยัน', () => {
    expect(shopStatusInfo({ is_visible_to_buyers: false, is_verified: true, can_operate: false, status_message: 'ร้านถูกระงับชั่วคราว' })?.action).toBe('support');
    expect(shopStatusInfo({ is_visible_to_buyers: false, is_verified: false, can_operate: false, kyc_required: true })?.action).toBe('support');
  });

  it('server รุ่นเก่าไม่ส่งช่องใหม่ → ยังมีข้อความให้อ่าน', () => {
    expect(shopStatusInfo({ is_visible_to_buyers: false, is_verified: false })?.message).toContain('ทีมงาน');
  });
});
