/**
 * รหัสชวนเพื่อนต้องรอดเมื่อ Android ปิดแอประหว่างอยู่หน้า LINE — ผูกกับ state และหมดอายุเอง
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockStore = new Map<string, string>();

jest.mock('expo-secure-store', () => ({
  setItemAsync: async (key: string, value: string) => {
    mockStore.set(key, value);
  },
  getItemAsync: async (key: string) => mockStore.get(key) ?? null,
  deleteItemAsync: async (key: string) => {
    mockStore.delete(key);
  },
}));

// eslint-disable-next-line import/first
import {
  clearPendingReferral,
  loadPendingReferral,
  PENDING_REFERRAL_MAX_AGE_MS,
  savePendingReferral,
} from '../pendingReferralStorage';

describe('pendingReferralStorage', () => {
  beforeEach(() => mockStore.clear());
  afterEach(() => jest.restoreAllMocks());

  it('อ่านรหัสคืนได้เมื่อ state ตรง (แอปเปิดใหม่หลังถูกปิด)', async () => {
    await savePendingReferral(' TP-FRIEND1 ', 'state-1');
    expect(await loadPendingReferral('state-1')).toBe('TP-FRIEND1');
  });

  it('state ของรอบอื่น = ไม่ใช้รหัส', async () => {
    await savePendingReferral('TP-FRIEND1', 'state-1');
    expect(await loadPendingReferral('state-2')).toBeUndefined();
  });

  it('รอบใหม่ที่ไม่ได้ใส่รหัส = ล้างรหัสรอบก่อน', async () => {
    await savePendingReferral('TP-FRIEND1', 'state-1');
    await savePendingReferral('', 'state-2');
    expect(mockStore.size).toBe(0);
  });

  it('เก่ากว่า 15 นาที = ไม่ใช้', async () => {
    const now = Date.now();
    jest.spyOn(Date, 'now').mockReturnValue(now);
    await savePendingReferral('TP-FRIEND1', 'state-1');
    jest.spyOn(Date, 'now').mockReturnValue(now + PENDING_REFERRAL_MAX_AGE_MS + 1);
    expect(await loadPendingReferral('state-1')).toBeUndefined();
  });

  it('ลบแล้ว / ข้อมูลเสีย = ไม่มีรหัส', async () => {
    await savePendingReferral('TP-FRIEND1', 'state-1');
    await clearPendingReferral();
    expect(await loadPendingReferral('state-1')).toBeUndefined();
    mockStore.set('line_pending_referral', '{oops');
    expect(await loadPendingReferral('state-1')).toBeUndefined();
  });
});
