/**
 * ทดสอบการเปิดปลายทางของแจ้งเตือน (หน้าในแอป / หน้าเว็บ / รอตรวจ token ตอนเปิดแอปจากแจ้งเตือน)
 *
 * รัน: npx jest utils/__tests__/openNotification.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockPush = jest.fn();
const mockOpenWebsite = jest.fn<(path: string) => Promise<string>>();
const mockAuth = { isInitialized: true };
const mockListeners = new Set<(state: { isInitialized: boolean }) => void>();

jest.mock('expo-router', () => ({ router: { push: (path: string) => mockPush(path) } }));
jest.mock('@/components/ui/WebsiteButton', () => ({ openWebsite: (path: string) => mockOpenWebsite(path) }));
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
    mockOpenWebsite.mockReset();
    mockOpenWebsite.mockResolvedValue('session');
    mockAuth.isInitialized = true;
    mockListeners.clear();
  });

  it('มีหน้าในแอป → ไปหน้านั้น ไม่เปิดเว็บ', async () => {
    await openNotificationTarget({ type: 'deposit' });
    expect(mockPush).toHaveBeenCalledWith('/wallet-history');
    expect(mockOpenWebsite).not.toHaveBeenCalled();
  });

  it('งานฝากซื้อ → เปิดเว็บ · เปิดไม่ได้ → กล่องแจ้งเตือน', async () => {
    await openNotificationTarget({ type: 'brand_errand', errand_id: 9 });
    expect(mockOpenWebsite).toHaveBeenCalledWith('/taladsod/errands/9');
    expect(mockPush).not.toHaveBeenCalled();

    mockOpenWebsite.mockResolvedValue('failed');
    await openNotificationTarget({ type: 'brand_errand', errand_id: 9 });
    expect(mockPush).toHaveBeenCalledWith('/notifications');
  });

  it('ตรวจ token ยังไม่เสร็จ → รอก่อน ทั้งหน้าเว็บและหน้าในแอป', async () => {
    mockAuth.isInitialized = false;
    const pending = openNotificationTarget({ type: 'brand_errand', errand_id: 9 });
    await Promise.resolve();
    expect(mockOpenWebsite).not.toHaveBeenCalled();

    mockListeners.forEach((fn) => fn({ isInitialized: true }));
    await pending;
    expect(mockOpenWebsite).toHaveBeenCalledTimes(1);
    expect(mockListeners.size).toBe(0);

    const order = openNotificationTarget({ type: 'order', order_id: 5 });
    await Promise.resolve();
    expect(mockPush).not.toHaveBeenCalled();
    mockListeners.forEach((fn) => fn({ isInitialized: true }));
    await order;
    expect(mockPush).toHaveBeenCalledWith('/order/5');
  });

  it('ไม่มีหน้าเฉพาะ → อยู่ที่เดิมเมื่อแตะจากกล่องแจ้งเตือน', async () => {
    await openNotificationTarget({ type: 'general' }, { fallbackToInbox: false });
    expect(mockPush).not.toHaveBeenCalled();
    await openNotificationTarget({ type: 'general' });
    expect(mockPush).toHaveBeenCalledWith('/notifications');
  });
});
