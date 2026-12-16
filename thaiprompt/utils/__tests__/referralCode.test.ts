/**
 * รหัสชวนเพื่อนจากปุ่ม LINE / Facebook / Google — ทำความสะอาด + จำไว้ข้ามการไปกดอนุญาต
 */

import { describe, expect, it } from '@jest/globals';
import { normalizeReferralCode, setPendingReferral, takePendingReferral } from '../referralCode';

describe('normalizeReferralCode', () => {
  it('รับรหัสปกติ และตัดช่องว่างที่ติดมาตอนวาง', () => {
    expect(normalizeReferralCode('TP-ABC_12')).toBe('TP-ABC_12');
    expect(normalizeReferralCode('  TP 0001 ')).toBe('TP0001');
  });

  it('ว่าง / ไม่ใช่ข้อความ / อักขระแปลก / ยาวเกิน = ไม่ส่งรหัส', () => {
    expect(normalizeReferralCode('')).toBeUndefined();
    expect(normalizeReferralCode('   ')).toBeUndefined();
    expect(normalizeReferralCode(undefined)).toBeUndefined();
    expect(normalizeReferralCode(['TP1'])).toBeUndefined();
    expect(normalizeReferralCode('<script>')).toBeUndefined();
    expect(normalizeReferralCode('A'.repeat(31))).toBeUndefined();
  });
});

describe('pending referral', () => {
  it('หยิบได้ครั้งเดียว', () => {
    setPendingReferral('TP-LINE1');
    expect(takePendingReferral()).toBe('TP-LINE1');
    expect(takePendingReferral()).toBeUndefined();
  });

  it('ตั้งค่าว่างทับ = ล้างรหัสรอบก่อน', () => {
    setPendingReferral('TP-OLD');
    setPendingReferral('');
    expect(takePendingReferral()).toBeUndefined();
  });
});
