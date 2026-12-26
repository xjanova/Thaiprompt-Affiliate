/**
 * สถานะค่า GP ของร้าน — ต้องอ่านได้ทั้ง server ใหม่/เก่า และไม่โชว์ undefined / NaN / ข้อความซ้ำ
 *
 * รัน: npx jest services/api/__tests__/gpState.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { gpBadgeText, gpDateText, gpDetailLines, gpEndingSoon, gpHeadline, gpRateText, normalizeGpState } from '../gpState';

const AFTER = { gp_rate_after: 10, gp_rate_after_label: 'ตลาดไทยพร้อมอัตราเดียวทุกร้าน' };

const allText = (raw: unknown): string => {
  const state = normalizeGpState(raw);
  if (!state) return '';
  return [gpHeadline(state), ...gpDetailLines(state), gpBadgeText(state) ?? ''].join('|');
};

describe('normalizeGpState', () => {
  it('เดือนฟรี: ใช้ gp_note ตามที่ส่งมา บอกวันที่เหลือ และไม่พูดวันที่/อัตราซ้ำ', () => {
    const note = 'ฟรีค่า GP ถึงวันที่ 22/01/2027 จากนั้น 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)';
    const state = normalizeGpState({
      gp_rate: 0,
      gp_free: true,
      gp_free_until: '2027-01-22T23:59:59+07:00',
      gp_free_reason: 'new_shop',
      gp_free_days_left: 30,
      gp_free_pending: false,
      ...AFTER,
      gp_note: note,
    })!;
    expect(gpHeadline(state)).toBe(note);
    expect(gpDetailLines(state)).toEqual(['ฟรีอีก 30 วัน']);
    expect(gpBadgeText(state)).toBe('ฟรีค่า GP');
    expect(gpEndingSoon(state)).toBe(false);
  });

  it('วันสุดท้าย (0 วัน) ไม่ขึ้นว่า "อีก 0 วัน"', () => {
    const state = normalizeGpState({ gp_free: true, gp_free_days_left: '0', gp_note: 'ฟรีค่า GP' })!;
    expect(gpDetailLines(state)).toEqual(['วันนี้เป็นวันสุดท้ายที่ฟรี']);
    expect(gpEndingSoon(state)).toBe(true);
  });

  it('แคมเปญไม่กำหนดวันสิ้นสุด: เติมอัตราหลังจากนั้นที่ประโยคหลักยังไม่ได้บอก', () => {
    const state = normalizeGpState({ gp_rate: 0, gp_free: true, gp_free_until: null, gp_free_days_left: null, ...AFTER, gp_note: 'ตอนนี้ฟรีค่า GP ทุกร้าน' })!;
    expect(gpDetailLines(state)).toEqual(['หลังจากนั้น 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)']);
  });

  it('ยังไม่เริ่มเดือนฟรี: ประโยคจาก server บอกครบแล้ว ไม่ต้องเติม · ไม่มีประโยค = เติมให้ครบ', () => {
    const withNote = normalizeGpState({
      gp_rate: 10,
      gp_free: false,
      gp_free_pending: true,
      ...AFTER,
      gp_note: 'ฟรีค่า GP เดือนแรก เริ่มนับเมื่อร้านผ่านการตรวจและพร้อมขาย จากนั้น 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)',
    })!;
    expect(gpDetailLines(withNote)).toEqual([]);
    expect(gpBadgeText(withNote)).toBe('รอเริ่มเดือนฟรี');

    const noNote = normalizeGpState({ gp_free_pending: 1, ...AFTER })!;
    expect(gpHeadline(noNote)).toBe('ฟรีค่า GP เดือนแรก');
    expect(gpDetailLines(noNote)).toEqual(['เริ่มนับเมื่อร้านพร้อมขาย', 'หลังจากนั้น 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)']);
  });

  it('หมดช่วงฟรีแล้ว: ประโยคเดียว ไม่มีบรรทัดเสริม', () => {
    const state = normalizeGpState({ gp_rate: '10.00', gp_free: false, gp_free_days_left: 3, ...AFTER, gp_note: 'ค่า GP 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)' })!;
    expect(state.daysLeft).toBeNull();
    expect(gpDetailLines(state)).toEqual([]);
    expect(gpBadgeText(state)).toBe('GP 10%');
  });

  it('server รุ่นเก่าส่งแค่ gp_rate / gp_free / gp_free_until', () => {
    expect(allText({ gp_rate: 7.5, gp_free: false })).toBe('ค่า GP ตอนนี้ 7.5%|GP 7.5%');
    expect(allText({ gp_rate: 0, gp_free: true, gp_free_until: '2026-12-31T23:59:59+07:00' })).toBe(
      'ตอนนี้ฟรีค่า GP|ถึงวันที่ 31/12/2026|ฟรีค่า GP'
    );
    expect(allText({ gp_rate: 0, gp_free: false })).toBe('ตอนนี้ไม่มีค่า GP|GP 0%');
  });

  it('ไม่มีข้อมูล GP เลย = null (ซ่อนทั้งส่วน)', () => {
    for (const raw of [null, undefined, 'x', [], {}, { gp_rate: null, gp_free: false, gp_note: '  ' }]) {
      expect(normalizeGpState(raw)).toBeNull();
    }
  });

  it('ค่าเพี้ยนไม่หลุดออกหน้าจอ', () => {
    for (const raw of [
      { gp_rate: 'abc', gp_free: true, gp_free_until: 'ไม่ใช่วันที่', gp_free_days_left: 'x', gp_rate_after: NaN, gp_rate_after_label: 5 },
      { gp_rate: {}, gp_free: '1', gp_free_days_left: -2, gp_rate_after: '999' },
      { gp_free_pending: 'true', gp_rate_after: [], gp_note: 12 },
    ]) {
      const text = allText(raw);
      expect(text).not.toBe('');
      expect(text).not.toMatch(/undefined|NaN|null|Invalid|object|999|-2/);
    }
  });
});

describe('รูปแบบตัวเลข/วันที่', () => {
  it('อัตราไม่มีทศนิยมเกินจำเป็น', () => {
    expect([10, 7.5, 12.345].map(gpRateText)).toEqual(['10%', '7.5%', '12.35%']);
  });

  it('วันที่เป็นเวลาไทยเสมอ แม้ server ส่งเป็น UTC', () => {
    expect(gpDateText('2027-01-22T16:59:59Z')).toBe('22/01/2027');
    expect(gpDateText('2027-01-22T17:00:00Z')).toBe('23/01/2027');
    expect(gpDateText(null)).toBeNull();
  });
});
