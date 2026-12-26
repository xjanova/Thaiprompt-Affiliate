/**
 * เวลาเปิด-ปิดร้านรายวัน (ใช้ร่วมกันของร้าน e-commerce และร้านอาหาร) + ป้ายวิธีส่งของออเดอร์
 */
import type { StoreWeekHours } from '@/services/api/sellerStoreApi';
import { hoursForSave, serializeHours } from '../openingHours';
import { deliveryMethodInfo } from '../deliveryMethod';

const week = (over: Partial<StoreWeekHours> = {}): StoreWeekHours => {
  const day = { open: true, from: '08:00', to: '20:00' };
  return { mon: { ...day }, tue: { ...day }, wed: { ...day }, thu: { ...day }, fri: { ...day }, sat: { ...day }, sun: { ...day }, ...over };
};

describe('เวลาเปิด-ปิดร้าน', () => {
  it('ปิดการกำหนดเวลา = ส่ง null (ไม่จำกัดเวลา)', () => {
    expect(hoursForSave(false, week())).toBeNull();
  });

  it('ส่งเวลาของวันที่เปิดตามที่กรอก รวมร้านที่ปิดหลังเที่ยงคืน', () => {
    const out = hoursForSave(true, week({ fri: { open: true, from: '18:00', to: '02:00' } }));
    expect(out?.fri).toEqual({ open: true, from: '18:00', to: '02:00' });
    expect(out?.mon).toEqual({ open: true, from: '08:00', to: '20:00' });
  });

  it('วันหยุดที่พิมพ์เวลาค้างไว้ไม่ครบ ไม่ทำให้ server ปฏิเสธทั้งฟอร์ม', () => {
    const out = hoursForSave(true, week({ sun: { open: false, from: '09:', to: '' } }));
    expect(out?.sun).toEqual({ open: false, from: '09:00', to: '18:00' });
  });

  it('แก้เวลาในวันที่ปิด ไม่นับว่ามีการแก้ไข แต่เปิด/ปิดวันหรือสวิตช์หลักนับ', () => {
    const base = serializeHours(true, week({ sun: { open: false, from: '09:00', to: '18:00' } }));
    expect(serializeHours(true, week({ sun: { open: false, from: '10:00', to: '12:00' } }))).toBe(base);
    expect(serializeHours(true, week())).not.toBe(base);
    expect(serializeHours(true, week({ sun: { open: false, from: '', to: '' }, mon: { open: true, from: '08:30', to: '20:00' } }))).not.toBe(base);
    expect(serializeHours(false, week())).toBe('none');
  });
});

describe('ป้ายวิธีส่งของออเดอร์', () => {
  it('รับเองที่ร้านไม่ถูกแสดงเป็นพัสดุ', () => {
    expect(deliveryMethodInfo('pickup')).toEqual({ label: 'รับที่ร้าน', icon: 'storefront' });
    expect(deliveryMethodInfo('rider').label).toBe('ไรเดอร์');
    expect(deliveryMethodInfo('parcel').label).toBe('พัสดุ');
    expect(deliveryMethodInfo(null).label).toBe('พัสดุ');
  });
});
