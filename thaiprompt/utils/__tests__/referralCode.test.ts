/**
 * รหัสชวนเพื่อนจากปุ่ม LINE / Facebook / Google — ทำความสะอาด + จำไว้ข้ามการไปกดอนุญาต
 */

import { describe, expect, it } from '@jest/globals';
import {
  normalizeReferralCode,
  referralBlockMessage,
  referralFormatError,
  setPendingReferral,
  takePendingReferral,
} from '../referralCode';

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

describe('referralFormatError', () => {
  it('ไม่ได้ใส่รหัส / รูปแบบถูก = ไม่มีข้อความ', () => {
    expect(referralFormatError('')).toBeNull();
    expect(referralFormatError('   ')).toBeNull();
    expect(referralFormatError(undefined)).toBeNull();
    expect(referralFormatError('MLM-0001')).toBeNull();
  });

  it('อักขระที่ใช้ไม่ได้ = บอกให้แก้ (เดิมถูกตัดทิ้งเงียบๆ)', () => {
    expect(referralFormatError('รหัสไทย')).toContain('ตัวอักษรอังกฤษ');
    expect(referralFormatError('A'.repeat(31))).not.toBeNull();
  });
});

describe('referralBlockMessage', () => {
  it('รหัสใช้ได้ / ตรวจไม่ได้ (เน็ตหลุด, เซิร์ฟเวอร์รุ่นเก่า) = ไปต่อ', () => {
    expect(referralBlockMessage({ success: true, data: { valid: true } })).toBeNull();
    expect(referralBlockMessage({ success: false })).toBeNull();
    expect(referralBlockMessage(null)).toBeNull();
  });

  it('สมาชิกถูกระงับ / ไม่พบรหัส = ข้อความจากเซิร์ฟเวอร์', () => {
    expect(
      referralBlockMessage({
        success: true,
        data: { valid: false, reason: 'blocked', message: 'รหัสแนะนำนี้ใช้สมัครไม่ได้แล้ว ใช้รหัสอื่นหรือเว้นว่างไว้นะ' },
      })
    ).toBe('รหัสแนะนำนี้ใช้สมัครไม่ได้แล้ว ใช้รหัสอื่นหรือเว้นว่างไว้นะ');
  });

  it('ข้อความไม่ใช่ภาษาไทย = ใช้ข้อความในแอปตามเหตุผล', () => {
    expect(referralBlockMessage({ success: true, data: { valid: false, reason: 'blocked', message: 'blocked' } })).toContain('ใช้สมัครไม่ได้แล้ว');
    expect(referralBlockMessage({ success: true, data: { valid: false, reason: 'not_found' } })).toContain('ไม่พบรหัส');
  });
});
