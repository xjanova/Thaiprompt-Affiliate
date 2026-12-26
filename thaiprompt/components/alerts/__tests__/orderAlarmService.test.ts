/**
 * ต่อเสียงเตือนวนเข้ากับ API จริงของร้าน (จำลอง API + แจ้งเตือน)
 *
 * รัน: npx jest components/alerts/__tests__/orderAlarmService.test.ts
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockApi = {
  order: { success: true, data: { allowed_actions: ['confirm', 'cancel'] } } as any,
  store: { success: true, data: { order_block_reason: null } } as any,
  fmOrder: { success: true, data: { order_status: 'pending' } } as any,
  presence: { success: true, data: { is_open: true } } as any,
};
const mockPresented: any[] = [];
const mockDismissed: string[] = [];
const mockTray: { items: any[]; canShow: boolean } = { items: [], canShow: true };

jest.mock('react-native', () => ({ Platform: { OS: 'android', Version: 34 } }));
jest.mock('@/services/api/merchantApi', () => ({ getSellerOrder: async () => mockApi.order }));
const mockCalls = { store: 0 };
jest.mock('@/services/api/sellerStoreApi', () => ({
  getSellerStore: async () => {
    mockCalls.store += 1;
    return mockApi.store;
  },
}));
jest.mock('@/services/api/taladsodSellerApi', () => ({
  getFmSellerOrder: async () => mockApi.fmOrder,
  getFmSellerPresence: async () => mockApi.presence,
}));
jest.mock('@/services/notifications', () => ({
  presentLocalAlert: async (alert: any) => {
    if (mockTray.canShow) mockPresented.push(alert);
    return mockTray.canShow;
  },
  dismissAlerts: async (ids: string[]) => {
    mockDismissed.push(...ids);
  },
  getPresentedAlerts: async () => mockTray.items,
}));

import { checkOrderWaiting, handleIncomingNotification, orderAlarm, resumeOrderAlarmsFromTray, stopOrderAlarmForData } from '../orderAlarmService';
import { REPEAT_MS, RESUME_MS } from '../orderAlarm';

const DATA = { type: 'shop_order', role: 'seller', order_id: 9, voice: 'seller_new_order' };
const push = (data: Record<string, unknown> = DATA, channelId = 'al_seller_new_order') => ({
  request: {
    identifier: 'fcm-1',
    content: { title: 'มีออเดอร์ใหม่', body: 'ยอด 120', data },
    trigger: { type: 'push', remoteMessage: { data: { channelId, sound: 'np_seller_new_order.wav' }, notification: null } },
  },
});

const original = JSON.stringify(mockApi);

beforeEach(() => {
  jest.useFakeTimers();
  Object.assign(mockApi, JSON.parse(original));
  mockPresented.length = 0;
  mockDismissed.length = 0;
  mockTray.items = [];
  mockTray.canShow = true;
});
afterEach(() => {
  orderAlarm.stopAll();
  jest.useRealTimers();
});

describe('checkOrderWaiting', () => {
  const shop = { source: 'shop', orderId: 9 } as const;
  const fresh = { source: 'fresh-market', orderId: 9 } as const;

  it('ร้านค้า: ยังกดยืนยันได้ + ร้านเปิด = รอ', async () => {
    expect(await checkOrderWaiting(shop)).toBe('waiting');
    mockApi.store = { success: true, data: { order_block_reason: 'ร้านปิดอยู่' } };
    expect(await checkOrderWaiting(shop)).toBe('closed');
    mockApi.order = { success: true, data: { allowed_actions: ['ship'] } };
    expect(await checkOrderWaiting(shop)).toBe('done');
  });

  it('ตลาดไทยพร้อม: pending + ร้านเปิด = รอ', async () => {
    expect(await checkOrderWaiting(fresh)).toBe('waiting');
    mockApi.presence = { success: true, data: { is_open: false } };
    expect(await checkOrderWaiting(fresh)).toBe('closed');
    mockApi.fmOrder = { success: true, data: { order_status: 'cancelled' } };
    expect(await checkOrderWaiting(fresh)).toBe('done');
  });

  it('หลายออเดอร์ในรอบเดียวถามสถานะร้านครั้งเดียว', async () => {
    mockCalls.store = 0;
    const states = await Promise.all([1, 2, 3].map((orderId) => checkOrderWaiting({ source: 'shop', orderId })));
    expect(states).toEqual(['waiting', 'waiting', 'waiting']);
    expect(mockCalls.store).toBe(1);
  });

  it('ไม่ใช่ออเดอร์ของบัญชีนี้ = เลิกเตือน · เน็ตหลุด/ถามถี่ไป = ยังไม่รู้', async () => {
    for (const [status, expected] of [[403, 'done'], [404, 'done'], [0, 'unknown'], [429, 'unknown'], [500, 'unknown']] as const) {
      mockApi.order = { success: false, status, code: 'X', message: '' };
      expect(await checkOrderWaiting(shop)).toBe(expected);
    }
    // ถามสถานะร้านไม่ได้ แต่ออเดอร์ยังรอ → ยังต้องดัง
    mockApi.order = { success: true, data: { allowed_actions: ['confirm'] } };
    mockApi.store = { success: false, status: 0, code: 'NETWORK_ERROR', message: '' };
    expect(await checkOrderWaiting(shop)).toBe('waiting');
  });
});

describe('handleIncomingNotification', () => {
  it('ออเดอร์ใหม่ตอนเปิดแอป: ดังทันที ไม่มีกล่อง แล้วดังซ้ำจนร้านรับ', async () => {
    expect(await handleIncomingNotification(push())).toBe('handled');
    expect(mockPresented).toHaveLength(1);
    expect(mockPresented[0]).toMatchObject({ identifier: 'np-order-shop-9', channelId: 'al_seller_new_order', data: DATA });

    await jest.advanceTimersByTimeAsync(REPEAT_MS);
    expect(mockPresented).toHaveLength(2);
    expect(mockPresented[1]).toMatchObject({ identifier: 'np-order-shop-9', channelId: 'al_seller_new_order' });

    mockApi.order = { success: true, data: { allowed_actions: ['ship'] } };
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 5);
    expect(mockPresented).toHaveLength(2);
    expect(mockDismissed).toContain('np-order-shop-9');
  });

  it('แตะแจ้งเตือน = หยุดวน', async () => {
    await handleIncomingNotification(push());
    stopOrderAlarmForData(DATA);
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(mockPresented).toHaveLength(1);
  });

  it('งานไรเดอร์: ดังครั้งเดียว ไม่วน', async () => {
    expect(await handleIncomingNotification(push({ type: 'rider_job_offer', job_id: 3, voice: 'rider_new_job' }, 'al_rider_new_job'))).toBe('handled');
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(mockPresented).toHaveLength(1);
  });

  it('แสดงแจ้งเตือนไม่ได้ → กลับไปใช้กล่องข้อความ และไม่วนเปล่าๆ', async () => {
    mockTray.canShow = false;
    expect(await handleIncomingNotification(push())).toBe('dialog');
    expect(orderAlarm.size).toBe(0);
  });
});

describe('resumeOrderAlarmsFromTray', () => {
  const trayItem = (patch: Record<string, unknown> = {}) => ({ ...push(), date: Date.now(), ...patch });

  it('เปิดแอปเองโดยไม่แตะแจ้งเตือน: ออเดอร์ที่ยังรออยู่ดังต่อ', async () => {
    mockTray.items = [trayItem()];
    await resumeOrderAlarmsFromTray(() => true);
    await jest.advanceTimersByTimeAsync(RESUME_MS);
    expect(mockPresented).toHaveLength(1);
    expect(mockPresented[0].channelId).toBe('al_seller_new_order');
  });

  it('รับไปแล้ว → ไม่ดัง แค่เก็บออกจากถาด', async () => {
    mockTray.items = [trayItem()];
    mockApi.order = { success: true, data: { allowed_actions: [] } };
    await resumeOrderAlarmsFromTray(() => true);
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 2);
    expect(mockPresented).toHaveLength(0);
    expect(mockDismissed).toContain('fcm-1');
  });

  it('แอปถูกปิดแล้วเปิดใหม่: นับเวลาต่อจากเดิม ข้อความไม่ต่อท้ายซ้ำ', async () => {
    const item = trayItem();
    item.request.content = {
      title: 'มีออเดอร์ใหม่',
      body: 'ยอด 120\nและยังมีอีก 2 ออเดอร์ที่รอรับ',
      data: { ...DATA, np_local: 1, np_started: Date.now() - 9 * 60_000 } as any,
    };
    mockTray.items = [item];
    await resumeOrderAlarmsFromTray(() => true);
    await jest.advanceTimersByTimeAsync(10 * 60_000);
    expect(mockPresented.length).toBeGreaterThan(0);
    expect(mockPresented.length).toBeLessThanOrEqual(3);
    expect(mockPresented[0].body).toBe('ยอด 120');
  });

  it('ออกจากระบบไประหว่างอ่านถาด → ไม่เริ่ม', async () => {
    mockTray.items = [trayItem()];
    await resumeOrderAlarmsFromTray(() => false);
    expect(orderAlarm.size).toBe(0);
  });
});
