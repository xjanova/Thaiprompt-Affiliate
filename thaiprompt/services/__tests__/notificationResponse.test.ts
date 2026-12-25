/**
 * ทดสอบการแตะแจ้งเตือนตอนแอปปิดอยู่ — event มาก่อนที่แอปจะลงทะเบียนตัวฟัง ต้องหยิบของค้างมาทำต่อครั้งเดียว
 *
 * รัน: npx jest services/__tests__/notificationResponse.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

let mockLast: unknown = null;
let mockLive: ((response: unknown) => void) | null = null;
const mockClear = jest.fn(() => {
  mockLast = null;
});

jest.mock('expo-notifications', () => ({
  addNotificationResponseReceivedListener: (fn: (response: unknown) => void) => {
    mockLive = fn;
    return { remove: () => {} };
  },
  getLastNotificationResponse: () => mockLast,
  clearLastNotificationResponse: () => mockClear(),
  AndroidImportance: {},
  AndroidNotificationVisibility: {},
  AndroidAudioUsage: {},
  AndroidAudioContentType: {},
}));

import { addNotificationResponseListener, hasPendingNotificationTap } from '../notifications';

const tap = (id: string) => ({ notification: { request: { identifier: id, content: { data: { type: 'shop_order' } } } } });

describe('addNotificationResponseListener', () => {
  beforeEach(() => {
    mockLast = null;
    mockLive = null;
    mockClear.mockClear();
  });

  it('แตะตอนแอปปิดอยู่ → ได้การแตะที่ค้างทันที และไม่ซ้ำเมื่อลงทะเบียนใหม่', () => {
    mockLast = tap('a');
    const callback = jest.fn();
    addNotificationResponseListener(callback as never);
    expect(callback).toHaveBeenCalledTimes(1);

    addNotificationResponseListener(callback as never);
    expect(callback).toHaveBeenCalledTimes(1);
  });

  it('ไม่มีของค้าง → รอแตะสด แล้วล้างทิ้งหลังจัดการ', () => {
    const callback = jest.fn();
    addNotificationResponseListener(callback as never);
    expect(callback).not.toHaveBeenCalled();

    mockLast = tap('b');
    mockLive?.(tap('b'));
    expect(callback).toHaveBeenCalledTimes(1);
    expect(mockLast).toBeNull();
  });

  it('เช็กของค้างตอนเปิดแอป: อ่านอย่างเดียว ไม่ล้าง · จัดการแล้ว = ไม่มีของค้าง', () => {
    expect(hasPendingNotificationTap()).toBe(false);
    mockLast = tap('c');
    expect(hasPendingNotificationTap()).toBe(true);
    expect(mockClear).not.toHaveBeenCalled();
    addNotificationResponseListener(jest.fn() as never);
    expect(hasPendingNotificationTap()).toBe(false);
  });
});
