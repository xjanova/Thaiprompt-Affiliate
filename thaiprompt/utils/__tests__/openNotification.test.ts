/**
 * ทดสอบการเปิดปลายทางของแจ้งเตือน (หน้าในแอป / เว็บไซต์ / รอตรวจ token ตอนเปิดแอปจากแจ้งเตือน)
 *
 * รัน: npx jest utils/__tests__/openNotification.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { Alert } from 'react-native';

const mockPush = jest.fn();
const mockOpenWebsite = jest.fn<(path: string) => Promise<'session' | 'fallback' | 'failed'>>();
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
    mockOpenWebsite.mockReset().mockResolvedValue('session');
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

  describe('ตั๋วช่วยเหลือ', () => {
    const webTicket = { type: 'ticket', url: 'https://main.thaiprompt.online/user/tickets/42' };

    it('ตั๋วบนเว็บ → เปิดเว็บที่ตั๋วใบนั้น ไม่เปลี่ยนหน้าในแอป', async () => {
      await openNotificationTarget(webTicket);
      expect(mockOpenWebsite).toHaveBeenCalledTimes(1);
      expect(mockOpenWebsite).toHaveBeenCalledWith('/user/tickets/42');
      expect(mockPush).not.toHaveBeenCalled();
    });

    it('ตั๋วบนเว็บตอนตรวจ token ยังไม่เสร็จ → รอก่อน ไม่งั้นเว็บเปิดแบบไม่ล็อกอิน', async () => {
      mockAuth.isInitialized = false;
      const opening = openNotificationTarget(webTicket);
      await Promise.resolve();
      expect(mockOpenWebsite).not.toHaveBeenCalled();
      mockListeners.forEach((fn) => fn({ isInitialized: true }));
      await opening;
      expect(mockOpenWebsite).toHaveBeenCalledWith('/user/tickets/42');
    });

    it('เปิดเว็บไม่ได้ → บอกผู้ใช้ แล้วไปกล่องแจ้งเตือน (อยู่ในกล่องแล้วก็อยู่ที่เดิม)', async () => {
      const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
      mockOpenWebsite.mockResolvedValue('failed');

      await openNotificationTarget(webTicket, { fallbackToInbox: false });
      expect(alert).toHaveBeenCalledWith('เปิดเว็บไซต์ไม่สำเร็จ', expect.any(String));
      expect(mockPush).not.toHaveBeenCalled();

      await openNotificationTarget(webTicket);
      expect(mockPush).toHaveBeenCalledWith('/notifications');
      alert.mockRestore();
    });

    it('ตั๋วของแอป (SupportTicket) → /support ไม่เปิดเว็บ', async () => {
      await openNotificationTarget({ type: 'ticket' });
      expect(mockPush).toHaveBeenCalledWith('/support');
      expect(mockOpenWebsite).not.toHaveBeenCalled();
    });
  });
});
