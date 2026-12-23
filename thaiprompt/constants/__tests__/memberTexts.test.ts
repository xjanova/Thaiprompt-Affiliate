/**
 * ข้อความสมัครสมาชิก / ชวนเพื่อนในแอปต้องไม่มีคำเรื่องรายได้ PV GP หรือเปอร์เซ็นต์ (นโยบาย Google Play)
 */

import { describe, expect, it } from '@jest/globals';
import { readFileSync } from 'fs';
import { join } from 'path';
import { hasRestrictedText } from '@/utils/storePolicy';
import { INVITE_NOTE, MEMBER_TYPE_TEXTS } from '../memberTexts';

const INCOME_WORDS = /PV|GP|%|เปอร์เซ็นต์|คอม|รายได้|ค่าแนะนำ|ค่าบริหาร|ส่วนแบ่ง|ปันผล|โบนัส|รางวัล/i;

describe('memberTexts', () => {
  it('ไม่มีคำเรื่องรายได้ในข้อความประเภทสมาชิกและการชวนเพื่อน', () => {
    const texts = [INVITE_NOTE, ...Object.values(MEMBER_TYPE_TEXTS).flatMap((t) => [t.title, t.desc])];
    texts.forEach((text) => {
      expect(text).not.toMatch(INCOME_WORDS);
      expect(hasRestrictedText(text)).toBe(false);
    });
  });

  it('หน้าสมัครและหน้าชวนเพื่อนใช้ข้อความจากไฟล์นี้ ไม่ฝังคำสัญญารายได้ไว้เอง', () => {
    ['register.tsx', 'referral.tsx'].forEach((file) => {
      // ตัดคอมเมนต์ออกก่อน — เช็กเฉพาะข้อความที่ผู้ใช้เห็น
      const source = readFileSync(join(__dirname, '../../app', file), 'utf8')
        .replace(/\/\*[\s\S]*?\*\//g, '')
        .replace(/\/\/.*$/gm, '');
      expect(source).toContain("from '@/constants/memberTexts'");
      expect(source).not.toMatch(/สะสม PV|รับคอม|ค่าบริหารสายงาน|รับค่าแนะนำ|GP \d/);
    });
  });
});
