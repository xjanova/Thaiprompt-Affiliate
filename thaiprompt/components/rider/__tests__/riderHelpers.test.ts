/**
 * ทดสอบตัวช่วยหน้าไรเดอร์: โหมดนำทางตามพาหนะ (eta-7) · ค่าวิ่งครึ่งหนึ่งของงานที่ส่งไม่สำเร็จ (reports-3)
 *
 * รัน: npx jest components/rider/__tests__/riderHelpers.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { failedHalfFeeOf, mapsTravelMode, navigationUrl } from '../riderHelpers';

const point = { latitude: 13.7563, longitude: 100.5018 };

describe('navigationUrl', () => {
  it('มอเตอร์ไซค์ = เส้นทางสองล้อ (ไม่พาขึ้นทางด่วน)', () => {
    expect(navigationUrl(point, 'motorcycle')).toBe(
      'https://www.google.com/maps/dir/?api=1&destination=13.7563%2C100.5018&travelmode=two-wheeler'
    );
  });

  it('รถยนต์/กระบะ/ไม่รู้พาหนะ = โหมดรถยนต์แบบเดิม', () => {
    expect(mapsTravelMode('car')).toBe('driving');
    expect(mapsTravelMode('pickup')).toBe('driving');
    expect(navigationUrl(point)).toContain('travelmode=driving');
    expect(navigationUrl(point, null)).toContain('travelmode=driving');
  });

  it('ไม่มีพิกัด → ค้นหาด้วยที่อยู่ · ไม่มีอะไรเลย = null', () => {
    const none = { latitude: null as never, longitude: null as never };
    expect(navigationUrl({ ...none, name: 'บ้านสวน', address: 'บางกะปิ' }, 'motorcycle')).toBe(
      `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent('บ้านสวน บางกะปิ')}`
    );
    expect(navigationUrl({ latitude: 0, longitude: 0 }, 'motorcycle')).toBeNull();
  });
});

describe('failedHalfFeeOf', () => {
  it('ส่งไม่สำเร็จและได้ครึ่งหนึ่ง → ยอดจาก server', () => {
    expect(failedHalfFeeOf({ status: 'failed', failed_half_fee: 20 })).toBe(20);
    expect(failedHalfFeeOf({ status: 'failed', failed_half_fee: '20.50' })).toBe(20.5);
  });

  it('server รุ่นเก่า / งานสถานะอื่น / ค่าผิด = 0', () => {
    expect(failedHalfFeeOf({ status: 'failed' })).toBe(0);
    expect(failedHalfFeeOf({ status: 'completed', failed_half_fee: 20 })).toBe(0);
    expect(failedHalfFeeOf({ status: 'failed', failed_half_fee: -5 })).toBe(0);
  });
});
