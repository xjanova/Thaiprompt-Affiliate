/**
 * ปุ่มบนแจ้งเตือน — ลงทะเบียนกับระบบ และแจ้งเตือนที่แอปแสดงเองก็ต้องมีปุ่มเดียวกัน
 *
 * รัน: npx jest services/__tests__/notificationCategories.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockCategory = jest.fn<(...a: any[]) => Promise<unknown>>();
const mockSchedule = jest.fn<(...a: any[]) => Promise<unknown>>();
jest.mock('expo-notifications', () => ({
  getPermissionsAsync: () => Promise.resolve({ status: 'granted' }),
  getNotificationChannelAsync: () => Promise.resolve({ importance: 5 }),
  setNotificationCategoryAsync: (...a: unknown[]) => mockCategory(...a),
  scheduleNotificationAsync: (...a: unknown[]) => mockSchedule(...a),
  AndroidImportance: { NONE: 2 },
  AndroidNotificationPriority: { MAX: 'max' },
  AndroidNotificationVisibility: {},
  AndroidAudioUsage: {},
  AndroidAudioContentType: {},
}));

import { ensureNotificationCategories, presentLocalAlert } from '../notifications';

const alert = (data: Record<string, unknown>) => ({ identifier: 'a', title: 't', body: 'b', data, channelId: 'orders', sound: 'default' });

beforeEach(() => {
  mockCategory.mockReset();
  mockSchedule.mockReset().mockResolvedValue('a');
});

describe('ปุ่มบนแจ้งเตือน', () => {
  it('ลงทะเบียนครบทุกชุด ทุกปุ่มเปิดแอป · ชุดหนึ่งพลาดไม่ทำให้ชุดอื่นหาย', async () => {
    const warn = jest.spyOn(console, 'warn').mockImplementation(() => undefined);
    mockCategory.mockRejectedValueOnce(new Error('boom')).mockResolvedValue(null);
    await ensureNotificationCategories();
    expect(mockCategory.mock.calls.map((c) => [c[0], c[1].map((a: any) => a.buttonTitle)])).toEqual([
      ['rider_job_offer', ['รับงาน', 'ดูก่อน']],
      ['fm_new_order', ['รับ 15 นาที', 'ดูก่อน']],
      ['shop_new_order', ['รับออเดอร์', 'ดูก่อน']],
    ]);
    mockCategory.mock.calls.forEach((c) => c[1].forEach((a: any) => expect(a.options.opensAppToForeground).toBe(true)));
    warn.mockRestore();
  });

  it('แอปเปิดอยู่: แจ้งเตือนที่แอปแสดงเองมีปุ่มด้วย · เรื่องอื่นไม่มีปุ่ม', async () => {
    await presentLocalAlert(alert({ type: 'rider_job_offer', job_id: 7 }));
    expect(mockSchedule.mock.calls[0][0].content.categoryIdentifier).toBe('rider_job_offer');
    await presentLocalAlert(alert({ type: 'shop_order', role: 'buyer', order_id: 1 }));
    expect(mockSchedule.mock.calls[1][0].content).not.toHaveProperty('categoryIdentifier');
  });
});
