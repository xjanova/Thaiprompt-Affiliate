/**
 * เสียงเตือนวนของออเดอร์ที่ยังรอรับ — ต้องดังซ้ำจริง และต้องหยุดแน่นอนทุกทาง
 *
 * รัน: npx jest components/alerts/__tests__/orderAlarm.test.ts
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import {
  MAX_ALARM_MS,
  MAX_CHECKS_PER_TICK,
  OrderAlarm,
  REPEAT_MS,
  RESUME_MS,
  openedOrderFrom,
  orderAlarmRefFrom,
  type OrderAlarmEntry,
  type OrderAlarmRef,
  type OrderWaitState,
} from '../orderAlarm';

const SHOP: OrderAlarmRef = { source: 'shop', orderId: 1 };

let states: Record<string, OrderWaitState | 'hang' | 'throw'>;
let rings: Array<[number, number]>;
let dismissed: string[];
let alarm: OrderAlarm;
let checks = 0;

const entry = (orderId: number, patch: Partial<OrderAlarmEntry> = {}): OrderAlarmEntry => ({
  source: 'shop',
  orderId,
  title: 'มีออเดอร์ใหม่',
  body: 'x',
  data: {},
  channelId: 'al_seller_new_order',
  sound: 'default',
  trayIds: [`fcm-${orderId}`],
  startedAt: Date.now(),
  ...patch,
});

beforeEach(() => {
  jest.useFakeTimers();
  states = {};
  rings = [];
  dismissed = [];
  checks = 0;
  alarm = new OrderAlarm({
    now: () => Date.now(),
    setTimer: (fn, ms) => setTimeout(fn, ms),
    clearTimer: (timer) => clearTimeout(timer as ReturnType<typeof setTimeout>),
    check: (ref) => {
      checks += 1;
      const state = states[`${ref.source}:${ref.orderId}`] ?? 'waiting';
      if (state === 'hang') return new Promise(() => {});
      if (state === 'throw') return Promise.reject(new Error('x'));
      return Promise.resolve(state);
    },
    ring: async (e, others) => {
      rings.push([e.orderId, others]);
    },
    dismiss: (ids) => {
      dismissed.push(...ids);
    },
  });
});

afterEach(() => {
  alarm.stopAll();
  jest.useRealTimers();
});

describe('OrderAlarm', () => {
  it('ดังซ้ำทุก 20 วินาทีจนครบ 10 นาที แล้วเงียบเอง แต่ยังทิ้งรายการไว้ในถาด', async () => {
    alarm.add(entry(1));
    await jest.advanceTimersByTimeAsync(REPEAT_MS - 1);
    expect(rings).toEqual([]);
    await jest.advanceTimersByTimeAsync(1);
    expect(rings).toEqual([[1, 0]]);
    await jest.advanceTimersByTimeAsync(MAX_ALARM_MS);
    const total = rings.length;
    expect(total).toBe(MAX_ALARM_MS / REPEAT_MS - 1);
    await jest.advanceTimersByTimeAsync(MAX_ALARM_MS);
    expect(rings.length).toBe(total);
    expect(alarm.size).toBe(0);
    expect(dismissed).toEqual([]);
  });

  it('ครบเวลาแล้ว ข้อความเตือนรอบถัดไปของออเดอร์เดิมไม่เริ่มวนใหม่', async () => {
    alarm.add(entry(1));
    await jest.advanceTimersByTimeAsync(MAX_ALARM_MS + REPEAT_MS);
    rings = [];
    alarm.add(entry(1));
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(rings).toEqual([]);
  });

  it('เตือนซ้ำระหว่างวนอยู่ไม่ต่อเวลาสูงสุดออกไป', async () => {
    alarm.add(entry(1));
    await jest.advanceTimersByTimeAsync(MAX_ALARM_MS - REPEAT_MS);
    alarm.add(entry(1));
    rings = [];
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(rings).toEqual([]);
  });

  it('รับ/ปฏิเสธไปแล้วจากเครื่องอื่น → ไม่ดังอีก และเก็บออกจากถาด', async () => {
    alarm.add(entry(1));
    states['shop:1'] = 'done';
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(rings).toEqual([]);
    expect(dismissed).toEqual(expect.arrayContaining(['fcm-1', 'np-order-shop-1']));
  });

  it('ปิดร้านแล้ว → หยุด แต่ออเดอร์ยังค้าง จึงไม่ลบออกจากถาด', async () => {
    alarm.add(entry(1));
    states['shop:1'] = 'closed';
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(rings).toEqual([]);
    expect(dismissed).toEqual([]);
  });

  it('เน็ตหลุด / server ค้าง / พัง → ยังดังต่อ', async () => {
    for (const state of ['unknown', 'hang', 'throw'] as const) {
      alarm.stopAll();
      rings = [];
      states['shop:1'] = state;
      alarm.add(entry(1));
      await jest.advanceTimersByTimeAsync(REPEAT_MS + 6_000);
      expect(rings.length).toBe(1);
    }
  });

  it('แตะแจ้งเตือน / เปิดหน้าออเดอร์ → หยุดทันที และไม่วนอีกแม้ถูกเตือนซ้ำ', async () => {
    alarm.add(entry(1));
    alarm.stop(SHOP);
    alarm.add(entry(1));
    alarm.add(entry(2));
    alarm.setOpened({ source: 'shop', orderId: 2 });
    alarm.setOpened(null);
    alarm.add(entry(2));
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(rings).toEqual([]);
  });

  it('ออกจากระบบระหว่างรอคำตอบ server → ผลที่มาช้าไม่ทำให้ดัง', async () => {
    states['shop:1'] = 'hang';
    alarm.add(entry(1));
    await jest.advanceTimersByTimeAsync(REPEAT_MS + 1_000);
    alarm.stopAll();
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 3);
    expect(rings).toEqual([]);
  });

  it('เปิดออเดอร์ระหว่างรอคำตอบ server → ไม่ดังทับหน้าที่เปิดอยู่', async () => {
    states['shop:1'] = 'hang';
    alarm.add(entry(1));
    await jest.advanceTimersByTimeAsync(REPEAT_MS + 1_000);
    alarm.setOpened(SHOP);
    await jest.advanceTimersByTimeAsync(REPEAT_MS);
    expect(rings).toEqual([]);
  });

  it('พับแอป = พัก · กลับเข้าแอป = ดังต่อถ้ายังรออยู่', async () => {
    alarm.add(entry(1));
    alarm.setActive(false);
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 5);
    expect(rings).toEqual([]);
    alarm.setActive(true);
    await jest.advanceTimersByTimeAsync(RESUME_MS);
    expect(rings).toEqual([[1, 0]]);
  });

  it('หลายออเดอร์ = ดังครั้งเดียวต่อรอบ บอกจำนวนที่เหลือ', async () => {
    alarm.add(entry(1));
    await jest.advanceTimersByTimeAsync(1_000);
    alarm.add(entry(2));
    await jest.advanceTimersByTimeAsync(REPEAT_MS);
    expect(rings).toEqual([[2, 1]]);
    states['shop:2'] = 'done';
    await jest.advanceTimersByTimeAsync(REPEAT_MS);
    expect(rings).toEqual([[2, 1], [1, 0]]);
  });

  it('ออเดอร์ค้าง 30 ใบ → ถาม server รอบละไม่เกินเพดาน แต่ยังดัง', async () => {
    for (let i = 1; i <= 30; i += 1) alarm.add(entry(i));
    await jest.advanceTimersByTimeAsync(REPEAT_MS);
    expect(checks).toBe(MAX_CHECKS_PER_TICK);
    expect(rings).toHaveLength(1);
    expect(rings[0][1]).toBe(29);
  });

  it('รายการเก่าเกิน 10 นาทีที่ค้างในถาด ไม่เริ่มวน', async () => {
    alarm.add(entry(1, { startedAt: Date.now() - MAX_ALARM_MS }), RESUME_MS);
    await jest.advanceTimersByTimeAsync(REPEAT_MS * 2);
    expect(rings).toEqual([]);
  });
});

describe('orderAlarmRefFrom', () => {
  it('เฉพาะออเดอร์ที่รอร้านกดรับ', () => {
    const base = { role: 'seller', type: 'shop_order', order_id: '7', voice: 'seller_new_order' };
    expect(orderAlarmRefFrom(base)).toEqual({ source: 'shop', orderId: 7 });
    expect(orderAlarmRefFrom({ ...base, type: 'fresh_market_order', voice: 'seller_order_urgent' })).toEqual({ source: 'fresh-market', orderId: 7 });
    expect(orderAlarmRefFrom({ ...base, role: 'buyer' })).toBeNull();
    expect(orderAlarmRefFrom({ ...base, voice: 'seller_rider_near' })).toBeNull();
    expect(orderAlarmRefFrom({ ...base, order_id: 0 })).toBeNull();
    expect(orderAlarmRefFrom({ ...base, order_id: null })).toBeNull();
    expect(orderAlarmRefFrom(undefined)).toBeNull();
  });
});

describe('openedOrderFrom', () => {
  it('หน้าออเดอร์ร้าน / ตลาดไทยพร้อมที่ระบุออเดอร์', () => {
    expect(openedOrderFrom('/merchant/order/12')).toEqual({ source: 'shop', orderId: 12 });
    expect(openedOrderFrom('/taladsod/order/5')).toEqual({ source: 'fresh-market', orderId: 5 });
    expect(openedOrderFrom('/merchant/taladsod/orders', '8')).toEqual({ source: 'fresh-market', orderId: 8 });
  });
  it('เปิดหน้ารายการค้างไว้เฉยๆ ยังต้องดัง', () => {
    expect(openedOrderFrom('/merchant/taladsod/orders')).toBeNull();
    expect(openedOrderFrom('/merchant/orders')).toBeNull();
    expect(openedOrderFrom('/order/12')).toBeNull();
  });
});
