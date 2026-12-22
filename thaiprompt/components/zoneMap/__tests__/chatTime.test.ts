/**
 * เวลาข้อความแชทผู้จัดการเขต — คิดตามเวลาไทยเสมอ ไม่ขึ้นกับโซนเวลาของเครื่อง
 *
 * รัน: npx jest components/zoneMap/__tests__/chatTime.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { formatChatTime } from '../chatTime';

// 22 ธ.ค. 2026 10:00 เวลาไทย = 03:00Z
const NOW = Date.parse('2026-12-22T03:00:00Z');

describe('formatChatTime', () => {
  it('วันนี้ → ชั่วโมง:นาที (เวลาไทย)', () => {
    expect(formatChatTime('2026-12-22T01:05:00Z', NOW)).toBe('08:05');
    // 23:30Z ของวันที่ 21 = 06:30 ของวันที่ 22 ตามเวลาไทย → ยังเป็น "วันนี้"
    expect(formatChatTime('2026-12-21T23:30:00Z', NOW)).toBe('06:30');
  });

  it('เมื่อวาน / ปีนี้ / ปีอื่น (ปี พ.ศ. 2 หลัก)', () => {
    expect(formatChatTime('2026-12-21T10:00:00Z', NOW)).toBe('เมื่อวาน');
    expect(formatChatTime('2026-03-05T10:00:00Z', NOW)).toBe('5 มี.ค.');
    expect(formatChatTime('2025-12-31T10:00:00Z', NOW)).toBe('31 ธ.ค. 68');
  });

  it('ค่าว่าง/ผิดรูป → ข้อความว่าง', () => {
    expect(formatChatTime(null, NOW)).toBe('');
    expect(formatChatTime('ไม่ใช่วันที่', NOW)).toBe('');
  });
});
