/**
 * ทดสอบการเปิดปลายทางของแจ้งเตือน (หน้าในแอป / รอตรวจ token ตอนเปิดแอปจากแจ้งเตือน)
 *
 * รัน: npx jest utils/__tests__/openNotification.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockPush = jest.fn();
const mockAuth = { isInitialized: true };
const mockListeners = new Set<(state: { isInitialized: boolean }) => void>();

jest.mock('expo-router', () => ({ router: { push: (path: string) => mockPush(path) } }));
jest.mock('@/stores/authStore', () => ({
  useAuthStore: {
    getState: () => mockAuth,
    subscribe: (fn: (state: { isInitialized: boolean }) => void) => {
      mockListeners.add(fn);
      return () => mockListeners.delete(fn);
    },
  },
}));

import { openNotificationTarget } from '../openNotification';

describe('openNotificationTarget', () => {
  beforeEach(() => {
    mockPush.mockClear();
    mockAuth.isInitialized = true;
    mockListeners.clear();
  });

  it('มีหน้าในแอป → ไปหน้านั้น', async () => {
    await openNotificationTarget({ type: 'deposit' });
    expect(mockPush).toHaveBeenCalledWith('/wallet-history');
    await openNotificationTarget({ type: 'brand_errand', errand_id: 9 });
    expect(mockPush).toHaveBeenLastCalledWith('/taladsod/errand/9');
  });

  it('ตรวจ token ยังไม่เสร็จ → รอก่อนแล้วค่อยเปิดหน้า', async () => {
    mockAuth.isInitialized = false;
    const order = openNotificationTarget({ type: 'order', order_id: 5 });
    await Promise.resolve();
    expect(mockPush).not.toHaveBeenCalled();
    mockListeners.forEach((fn) => fn({ isInitialized: true }));
    await order;
    expect(mockPush).toHaveBeenCalledWith('/order/5');
    expect(mockListeners.size).toBe(0);
  });

  it('ไม่มีหน้าเฉพาะ → อยู่ที่เดิมเมื่อแตะจากกล่องแจ้งเตือน', async () => {
    await openNotificationTarget({ type: 'general' }, { fallbackToInbox: false });
    expect(mockPush).not.toHaveBeenCalled();
    await openNotificationTarget({ type: 'general' });
    expect(mockPush).toHaveBeenCalledWith('/notifications');
  });
});
