/**
 * ตัวส่งปุ่มที่ค้าง — ส่งไปถูก API · เน็ตกลับมาส่งเอง · ออกจากระบบทิ้ง · เรื่องไหนต้องบอกผู้ใช้
 *
 * รัน: npx jest components/queue
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import { Alert } from 'react-native';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
const mockNet = new Set<(s: { isConnected: boolean }) => void>();
jest.mock('@react-native-community/netinfo', () => ({
  __esModule: true,
  default: {
    addEventListener: (cb: (s: { isConnected: boolean }) => void) => {
      mockNet.add(cb);
      return () => mockNet.delete(cb);
    },
  },
}));
jest.mock('@/stores/authStore', () => {
  const { create } = jest.requireActual('zustand') as any;
  return { useAuthStore: create(() => ({ isAuthenticated: true, user: { id: 1 } })) };
});
const mockStop = jest.fn();
jest.mock('@/components/alerts/orderAlarmService', () => ({ stopOrderAlarm: (...a: unknown[]) => mockStop(...a) }));
const mockFm = jest.fn<(...a: unknown[]) => Promise<unknown>>();
const mockShop = jest.fn<(...a: unknown[]) => Promise<unknown>>();
const mockRider = jest.fn<(...a: unknown[]) => Promise<unknown>>();
jest.mock('@/services/api/taladsodSellerApi', () => ({ fmSellerOrderAction: (...a: unknown[]) => mockFm(...a) }));
jest.mock('@/services/api/merchantApi', () => ({ sellerOrderAction: (...a: unknown[]) => mockShop(...a) }));
jest.mock('@/services/api/riderApi', () => ({ updateRiderJobStatus: (...a: unknown[]) => mockRider(...a) }));

import { useAuthStore } from '@/stores/authStore';
import { enqueueAction, getQueuedActions, resetActionQueueForTest } from '@/services/actionQueue';
import { ActionQueueHost } from '../ActionQueueHost';

const offline = { success: false, status: 0, code: 'NETWORK_ERROR', message: 'ไม่มีเน็ต' };
const ok = { success: true, status: 200, message: '', data: {} };
let tree: TestRenderer.ReactTestRenderer;
let alertSpy: any;
const tick = (ms = 0) => act(async () => void (await jest.advanceTimersByTimeAsync(ms)));

beforeEach(async () => {
  jest.useFakeTimers();
  [mockStop, mockFm, mockShop, mockRider].forEach((fn) => fn.mockReset());
  mockNet.clear();
  resetActionQueueForTest();
  (useAuthStore as any).setState({ isAuthenticated: true, user: { id: 1 } });
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
  await act(async () => {
    tree = TestRenderer.create(<ActionQueueHost />);
  });
});
afterEach(async () => {
  await act(async () => tree.unmount());
  jest.useRealTimers();
  alertSpy.mockRestore();
});

describe('ActionQueueHost', () => {
  it('เน็ตกลับมา → ส่งให้เอง พร้อมเวลาทำที่เหลือจริง และหยุดเสียงเตือน', async () => {
    mockFm.mockResolvedValue(offline);
    await act(async () => {
      await enqueueAction({ userId: 1, kind: 'fm_order', targetId: 5, action: 'accept', payload: { prep_minutes: 15 }, label: 'รับ' }, Date.now() - 3 * 60_000);
    });
    await tick();
    expect(getQueuedActions()).toHaveLength(1);

    mockFm.mockResolvedValue(ok);
    await act(async () => mockNet.forEach((cb) => cb({ isConnected: true })));
    await tick();
    expect(mockFm).toHaveBeenLastCalledWith(5, 'accept', undefined, undefined, undefined, 12);
    expect(mockStop).toHaveBeenCalledWith('fresh-market', 5);
    expect(getQueuedActions()).toHaveLength(0);
    // ไม่มีของค้าง = เลิกฟังเน็ต
    expect(mockNet.size).toBe(0);
  });

  it('ไม่มีสัญญาณบอกว่าเน็ตกลับ → ลองเองทุก 15 วินาที', async () => {
    mockRider.mockResolvedValue(offline);
    await act(async () => void (await enqueueAction({ userId: 1, kind: 'rider_status', targetId: 7, action: 'picking_up', label: 'ไปร้าน' })));
    const before = mockRider.mock.calls.length;
    mockRider.mockResolvedValue(ok);
    await tick(15_000);
    expect(mockRider.mock.calls.length).toBe(before + 1);
    expect(mockRider).toHaveBeenLastCalledWith(7, 'picking_up');
    expect(getQueuedActions()).toHaveLength(0);
  });

  it('ร้าน e-commerce: ส่งยืนยันรับ · ตอบว่าทำไปแล้ว = เงียบ · ปฏิเสธเรื่องอื่น = บอก', async () => {
    mockShop.mockResolvedValue({ success: false, status: 422, code: 'ACTION_NOT_ALLOWED', message: 'x' });
    await act(async () => void (await enqueueAction({ userId: 1, kind: 'shop_order', targetId: 9, action: 'confirm', label: 'รับ' })));
    await tick();
    expect(mockShop).toHaveBeenCalledWith(9, { action: 'confirm' });
    expect(alertSpy).not.toHaveBeenCalled();

    mockFm.mockResolvedValue({ success: false, status: 409, code: 'INVALID_TRANSITION', message: 'ออเดอร์ถูกยกเลิกแล้ว' });
    await act(async () => void (await enqueueAction({ userId: 1, kind: 'fm_order', targetId: 5, action: 'ready', label: '#5 · พร้อม' })));
    await tick();
    expect(alertSpy).toHaveBeenCalledWith('ส่งปุ่มที่กดไว้ไม่ได้', '#5 · พร้อม\nออเดอร์ถูกยกเลิกแล้ว');
  });

  it('ออกจากระบบ = ทิ้งของค้าง ไม่ส่งแทนบัญชีถัดไป', async () => {
    mockRider.mockResolvedValue(offline);
    await act(async () => void (await enqueueAction({ userId: 1, kind: 'rider_status', targetId: 7, action: 'picking_up', label: 'ไปร้าน' })));
    await act(async () => (useAuthStore as any).setState({ isAuthenticated: false, user: null }));
    await tick();
    expect(getQueuedActions()).toHaveLength(0);
  });
});
