/**
 * ทดสอบตัวช่วยของระบบเรียกช่าง/บริการ
 *
 * รัน: npx jest utils/__tests__/serviceBooking.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  BOOKING_STATUS,
  bookingStatusInfo,
  bookingStepIndex,
  buildDayOptions,
  buildTimeSlots,
  canReviewBooking,
  combineDayTime,
  formatCountdown,
  formatDurationMinutes,
  groupAreasByProvince,
  isActiveBooking,
  isCancellableBooking,
  isTrackableBooking,
  isValidHHmm,
  providerJobTone,
  resolveImageList,
  safeHexColor,
} from '../serviceBooking';

const THAI = /[฀-๿]/;

describe('สถานะการจอง → ป้ายไทย', () => {
  it('ทุกสถานะมีป้ายภาษาไทย', () => {
    for (const info of Object.values(BOOKING_STATUS)) {
      expect(THAI.test(info.label)).toBe(true);
    }
  });

  it('ตามสเปก', () => {
    expect(bookingStatusInfo('paid').label).toBe('กำลังหาผู้ให้บริการ');
    expect(bookingStatusInfo('waiting_provider').label).toBe('รอช่างยืนยัน');
    expect(bookingStatusInfo('notifying_provider').label).toBe('รอช่างยืนยัน');
    expect(bookingStatusInfo('provider_rejected').label).toBe('กำลังหาช่างคนใหม่');
    expect(bookingStatusInfo('completed').tone).toBe('success');
    expect(bookingStatusInfo('cancelled').tone).toBe('danger');
  });

  it('สถานะที่ไม่รู้จัก = กลางๆ ไม่ล้ม', () => {
    expect(bookingStatusInfo('weird').label).toBe('กำลังดำเนินการ');
    expect(bookingStatusInfo(null).tone).toBe('neutral');
  });

  it('ขั้น timeline', () => {
    expect(bookingStepIndex('pending')).toBe(0);
    expect(bookingStepIndex('provider_rejected')).toBe(1);
    expect(bookingStepIndex('provider_on_way')).toBe(3);
    expect(bookingStepIndex('completed')).toBe(5);
    expect(bookingStepIndex('cancelled')).toBe(-1);
  });

  it('แท็บ / ยกเลิก / ติดตาม / รีวิว', () => {
    expect(isActiveBooking('in_progress')).toBe(true);
    expect(isActiveBooking('completed')).toBe(false);
    expect(isCancellableBooking('paid')).toBe(true);
    expect(isCancellableBooking('in_progress')).toBe(false);
    expect(isTrackableBooking('provider_on_way')).toBe(true);
    expect(isTrackableBooking('provider_accepted')).toBe(false);
    expect(canReviewBooking({ status: 'completed', rating: null })).toBe(true);
    expect(canReviewBooking({ status: 'completed', rating: '5' })).toBe(false);
    expect(canReviewBooking({ status: 'completed', rated_at: '2026-01-01' })).toBe(false);
    expect(canReviewBooking({ status: 'in_progress' })).toBe(false);
  });

  it('สีงานของช่าง', () => {
    expect(providerJobTone('waiting_provider')).toBe('warning');
    expect(providerJobTone('in_progress')).toBe('gold');
    expect(providerJobTone('x')).toBe('neutral');
  });
});

describe('เวลา', () => {
  it('นับถอยหลัง', () => {
    const now = Date.parse('2026-11-19T10:00:00Z');
    expect(formatCountdown('2026-11-19T10:05:07Z', now)).toBe('05:07');
    expect(formatCountdown('2026-11-19T12:30:00Z', now)).toBe('2 ชม. 30 นาที');
    expect(formatCountdown('2026-11-19T09:00:00Z', now)).toBeNull();
    expect(formatCountdown('bad', now)).toBeNull();
    expect(formatCountdown(null, now)).toBeNull();
  });

  it('ระยะเวลา', () => {
    expect(formatDurationMinutes(45)).toBe('45 นาที');
    expect(formatDurationMinutes('90')).toBe('1 ชม. 30 นาที');
    expect(formatDurationMinutes(120)).toBe('2 ชม.');
    expect(formatDurationMinutes(0)).toBeNull();
  });

  it('วันให้เลือก + ช่วงเวลา ตัดเวลาที่ผ่านไปแล้ว', () => {
    const now = new Date(2026, 10, 19, 15, 10);
    const days = buildDayOptions(3, now);
    expect(days.map((d) => d.label)).toEqual(['วันนี้', 'พรุ่งนี้', 'ส. 21']);
    const today = buildTimeSlots(days[0].date, { now });
    expect(today[0]).toBe('16:30');
    expect(today[today.length - 1]).toBe('20:00');
    const tomorrow = buildTimeSlots(days[1].date, { now });
    expect(tomorrow[0]).toBe('08:00');
    expect(buildTimeSlots(days[0].date, { now: new Date(2026, 10, 19, 21, 0) })).toEqual([]);
  });

  it('รวมวันเวลาเป็น ISO', () => {
    const iso = combineDayTime(new Date(2026, 10, 20), '09:30');
    expect(iso).not.toBeNull();
    const d = new Date(iso as string);
    expect(d.getHours()).toBe(9);
    expect(d.getMinutes()).toBe(30);
    expect(combineDayTime(new Date(), 'x')).toBeNull();
  });

  it('HH:mm', () => {
    expect(isValidHHmm('08:00')).toBe(true);
    expect(isValidHHmm('23:59')).toBe(true);
    expect(isValidHHmm('24:00')).toBe(false);
    expect(isValidHHmm('8:00')).toBe(false);
  });
});

describe('รูป / พื้นที่ / สี', () => {
  const base = 'https://main.thaiprompt.online';
  it('แปลงรูปเป็น https เท่านั้น', () => {
    expect(resolveImageList(['https://cdn.x/a.jpg', '/storage/b.jpg', 'services/c.jpg', 'http://evil/d.jpg', 'javascript:alert(1)'], base)).toEqual([
      'https://cdn.x/a.jpg',
      `${base}/storage/b.jpg`,
      `${base}/storage/services/c.jpg`,
    ]);
    expect(resolveImageList('["services/a.jpg"]', base)).toEqual([`${base}/storage/services/a.jpg`]);
    expect(resolveImageList(null, base)).toEqual([]);
    expect(resolveImageList('not json [', base)).toEqual([`${base}/storage/not json [`]);
  });

  it('จัดกลุ่มพื้นที่ตามจังหวัด', () => {
    const groups = groupAreasByProvince([
      { id: 1, name: 'บางรัก', province: 'กรุงเทพมหานคร' },
      { id: 2, name: 'เมือง', province: 'เชียงใหม่' },
      { id: 3, name: 'สาทร', province: 'กรุงเทพมหานคร' },
      { id: 4, name: 'ไม่มีจังหวัด', province: null },
    ]);
    expect(groups.find((g) => g.province === 'กรุงเทพมหานคร')?.areas.map((a) => a.id)).toEqual([1, 3]);
    expect(groups.some((g) => g.province === 'อื่นๆ')).toBe(true);
  });

  it('สีจาก server รับเฉพาะ hex', () => {
    expect(safeHexColor('#ff8800')).toBe('#ff8800');
    expect(safeHexColor('red')).toBeNull();
    expect(safeHexColor('url(x)')).toBeNull();
  });
});
