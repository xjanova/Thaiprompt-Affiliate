/**
 * ทดสอบตัวตรวจเลขบัตรประชาชน / เบอร์มือถือ / เลขบัญชี (ใช้ในสมัครช่าง)
 *
 * รัน: npx jest utils/__tests__/thaiId.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  formatThaiIdCard,
  isValidBankAccount,
  isValidThaiIdCard,
  isValidThaiMobile,
  onlyDigits,
  thaiIdCardError,
} from '../thaiId';

describe('isValidThaiIdCard', () => {
  it('checksum ถูก = ผ่าน (มีขีดได้)', () => {
    expect(isValidThaiIdCard('1234567890121')).toBe(true);
    expect(isValidThaiIdCard('1-2345-67890-12-1')).toBe(true);
  });

  it('checksum ผิด / ความยาวผิด / ขึ้นต้น 0 = ไม่ผ่าน', () => {
    expect(isValidThaiIdCard('1234567890122')).toBe(false);
    expect(isValidThaiIdCard('123456789012')).toBe(false);
    expect(isValidThaiIdCard('12345678901211')).toBe(false);
    expect(isValidThaiIdCard('0234567890121')).toBe(false);
    expect(isValidThaiIdCard('')).toBe(false);
    expect(isValidThaiIdCard(null)).toBe(false);
  });

  it('ข้อความผิดพลาดภาษาไทย', () => {
    expect(thaiIdCardError('')).toBe('กรอกเลขบัตรประชาชน');
    expect(thaiIdCardError('12345')).toBe('เลขบัตรประชาชนต้องมี 13 หลัก');
    expect(thaiIdCardError('1234567890122')).toBe('เลขบัตรประชาชนไม่ถูกต้อง ตรวจอีกครั้งนะ');
    expect(thaiIdCardError('1234567890121')).toBeNull();
  });

  it('จัดรูประหว่างพิมพ์', () => {
    expect(formatThaiIdCard('1234567890121')).toBe('1-2345-67890-12-1');
    expect(formatThaiIdCard('12345')).toBe('1-2345');
    expect(formatThaiIdCard('1-23a')).toBe('1-23');
  });
});

describe('เบอร์มือถือ / บัญชี', () => {
  it('เบอร์ 0 + 9 หลัก', () => {
    expect(isValidThaiMobile('081-234-5678')).toBe(true);
    expect(isValidThaiMobile('81234567')).toBe(false);
    expect(isValidThaiMobile('02123456')).toBe(false);
  });

  it('เลขบัญชี 10-15 หลัก', () => {
    expect(isValidBankAccount('123-4-56789-0')).toBe(true);
    expect(isValidBankAccount('123456789')).toBe(false);
    expect(onlyDigits('a1-2 3')).toBe('123');
  });
});
