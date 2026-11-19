/**
 * ทดสอบตัวช่วยเวลาเปิด-ปิดร้าน
 *
 * รัน: npx jest utils/__tests__/storeHours.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  applySameHoursToAll,
  crossesMidnight,
  firstOpenDay,
  formatTimeInput,
  openingHoursError,
  todayHoursLabel,
  type DayKey,
  type WeekHours,
} from '../storeHours';

const LABELS: Record<DayKey, string> = {
  mon: 'จันทร์',
  tue: 'อังคาร',
  wed: 'พุธ',
  thu: 'พฤหัสบดี',
  fri: 'ศุกร์',
  sat: 'เสาร์',
  sun: 'อาทิตย์',
};

const week = (open = true, from = '09:00', to = '18:00'): WeekHours => ({
  mon: { open, from, to },
  tue: { open, from, to },
  wed: { open, from, to },
  thu: { open, from, to },
  fri: { open, from, to },
  sat: { open, from, to },
  sun: { open, from, to },
});

describe('formatTimeInput', () => {
  it('เติม : และตัดตัวอักษร', () => {
    expect(formatTimeInput('0930')).toBe('09:30');
    expect(formatTimeInput('09')).toBe('09');
    expect(formatTimeInput('9a3')).toBe('93');
    expect(formatTimeInput('09:305')).toBe('09:30');
    expect(formatTimeInput('')).toBe('');
  });
});

describe('openingHoursError', () => {
  it('ผ่านเมื่อเวลาถูก (รวมข้ามเที่ยงคืน)', () => {
    expect(openingHoursError(week(), LABELS)).toBeNull();
    expect(openingHoursError(week(true, '18:00', '02:00'), LABELS)).toBeNull();
  });

  it('ไม่มีวันเปิดเลย', () => {
    expect(openingHoursError(week(false), LABELS)).toContain('อย่างน้อย 1 วัน');
  });

  it('เวลาผิดรูป / เท่ากัน บอกชื่อวัน', () => {
    const bad = { ...week(), wed: { open: true, from: '9:00', to: '18:00' } };
    expect(openingHoursError(bad, LABELS)).toBe('วันพุธ: กรอกเวลาเป็นรูปแบบ 00:00 – 23:59');
    const same = { ...week(), fri: { open: true, from: '10:00', to: '10:00' } };
    expect(openingHoursError(same, LABELS)).toBe('วันศุกร์: เวลาเปิดและปิดต้องไม่เท่ากัน');
  });

  it('วันที่ปิดไม่ต้องตรวจเวลา', () => {
    const h = { ...week(), sun: { open: false, from: '', to: '' } };
    expect(openingHoursError(h, LABELS)).toBeNull();
  });
});

describe('ใช้เวลาเดียวกันทุกวัน', () => {
  it('คัดลอกเวลาของวันต้นแบบ วันที่ปิดยังปิด', () => {
    const h: WeekHours = { ...week(), mon: { open: false, from: '09:00', to: '18:00' }, tue: { open: true, from: '07:30', to: '21:00' } };
    expect(firstOpenDay(h)).toBe('tue');
    const out = applySameHoursToAll(h, 'tue');
    expect(out.sat).toEqual({ open: true, from: '07:30', to: '21:00' });
    expect(out.mon).toEqual({ open: false, from: '07:30', to: '21:00' });
    expect(h.sat.from).toBe('09:00');
    expect(firstOpenDay(week(false))).toBeNull();
  });

  it('ข้ามเที่ยงคืน', () => {
    expect(crossesMidnight({ open: true, from: '18:00', to: '02:00' })).toBe(true);
    expect(crossesMidnight({ open: true, from: '09:00', to: '18:00' })).toBe(false);
    expect(crossesMidnight({ open: true, from: '18:0', to: '02:00' })).toBe(false);
  });
});

describe('todayHoursLabel', () => {
  const thursday = new Date(2026, 10, 19, 12, 0);
  it('ป้ายเวลาวันนี้', () => {
    expect(todayHoursLabel(week(), thursday)).toBe('วันนี้เปิด 09:00 – 18:00 น.');
    expect(todayHoursLabel(week(true, '18:00', '02:00'), thursday)).toBe('วันนี้เปิด 18:00 – 02:00 น. (ปิดหลังเที่ยงคืน)');
    expect(todayHoursLabel({ thu: { open: false } }, thursday)).toBe('วันนี้ร้านหยุด');
  });

  it('ไม่มีตาราง / ข้อมูลไม่ครบ = null', () => {
    expect(todayHoursLabel(null, thursday)).toBeNull();
    expect(todayHoursLabel({ mon: { open: true, from: '09:00', to: '18:00' } }, thursday)).toBeNull();
    expect(todayHoursLabel({ thu: { open: true } }, thursday)).toBeNull();
  });
});
