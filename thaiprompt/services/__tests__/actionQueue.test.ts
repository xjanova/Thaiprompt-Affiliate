/**
 * คิวปุ่มสถานะตอนเน็ตหลุด — ส่งเรียงลำดับ ไม่ซ้ำ ไม่ข้ามบัญชี ปิดแอปแล้วไม่หาย
 *
 * รัน: npx jest services/__tests__/actionQueue.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockDisk = new Map<string, string>();
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: {
    getItem: (k: string) => Promise.resolve(mockDisk.get(k) ?? null),
    setItem: (k: string, v: string) => Promise.resolve(void mockDisk.set(k, v)),
    removeItem: (k: string) => Promise.resolve(void mockDisk.delete(k)),
  },
}));

import {
  ACCEPT_EXPIRE_MS,
  STATUS_EXPIRE_MS,
  clearActionQueue,
  dropQueued,
  enqueueAction,
  flushActionQueue,
  getQueuedActions,
  hydrateActionQueue,
  remainingPrepMinutes,
  resetActionQueueForTest,
  type QueuedAction,
  type SendResult,
} from '../actionQueue';

const T0 = 1_800_000_000_000;
const rider = (action: string, targetId = 7, userId = 1) => ({ userId, kind: 'rider_status' as const, targetId, action, label: action });
const ok: SendResult = { success: true };
const no = (status: number, code = 'X'): SendResult => ({ success: false, status, code, message: 'ไม่ได้' });

const flush = async (reply: (item: QueuedAction) => SendResult | Promise<SendResult>, now = T0, userId: number | null = 1) => {
  const sent: string[] = [];
  const dropped: Array<[string, string]> = [];
  await flushActionQueue({
    userId,
    now: () => now,
    send: async (item) => {
      sent.push(`${item.targetId}:${item.action}`);
      return reply(item);
    },
    onDropped: (item, reason) => dropped.push([item.action, reason.kind === 'rejected' ? reason.code : 'expired']),
  });
  return { sent, dropped, left: getQueuedActions().map((i) => `${i.targetId}:${i.action}`) };
};

beforeEach(() => {
  mockDisk.clear();
  resetActionQueueForTest();
});

describe('คิวปุ่มสถานะ', () => {
  it('ส่งเรียงตามที่กด แล้วลบออกจากเครื่อง', async () => {
    await enqueueAction(rider('picking_up'), T0);
    await enqueueAction(rider('picked_up'), T0 + 1);
    expect(mockDisk.size).toBe(1);
    expect(await flush(() => ok)).toEqual({ sent: ['7:picking_up', '7:picked_up'], dropped: [], left: [] });
    await Promise.resolve();
    expect(mockDisk.size).toBe(0);
  });

  it('กดปุ่มเดิมซ้ำ = รายการเดียว · ปิดแล้วเปิดแอปใหม่ ของยังอยู่', async () => {
    await enqueueAction(rider('picking_up'), T0);
    await enqueueAction(rider('picking_up'), T0 + 5);
    resetActionQueueForTest();
    expect(getQueuedActions()).toHaveLength(0);
    await hydrateActionQueue();
    expect(getQueuedActions()).toHaveLength(1);
  });

  it('ข้อมูลในเครื่องเสีย = เริ่มใหม่ ไม่ล้ม', async () => {
    mockDisk.set('@thaiprompt:action_queue_v1', '{"nope"');
    await hydrateActionQueue();
    expect(getQueuedActions()).toHaveLength(0);
    resetActionQueueForTest();
    mockDisk.set('@thaiprompt:action_queue_v1', JSON.stringify([{ id: 'x' }, null, 5]));
    await hydrateActionQueue();
    expect(getQueuedActions()).toHaveLength(0);
  });

  it('ยังไม่มีเน็ต = หยุดทั้งรอบ เก็บไว้ครบ', async () => {
    await enqueueAction(rider('picking_up'), T0);
    await enqueueAction(rider('picked_up', 8), T0);
    expect(await flush(() => no(0))).toEqual({ sent: ['7:picking_up'], dropped: [], left: ['7:picking_up', '8:picked_up'] });
  });

  it('server ขัดข้อง = ไม่ส่งขั้นถัดไปของงานเดียวกันแซง แต่งานอื่นไปต่อได้', async () => {
    await enqueueAction(rider('picking_up'), T0);
    await enqueueAction(rider('picked_up'), T0);
    await enqueueAction(rider('delivering', 8), T0);
    const result = await flush((i) => (i.targetId === 7 ? no(503) : ok));
    expect(result).toEqual({ sent: ['7:picking_up', '8:delivering'], dropped: [], left: ['7:picking_up', '7:picked_up'] });
  });

  it('server ปฏิเสธ = ทิ้งทั้งชุดของงานนั้นแล้วบอกผู้ใช้ครั้งเดียว', async () => {
    await enqueueAction(rider('picking_up'), T0);
    await enqueueAction(rider('picked_up'), T0);
    expect(await flush(() => no(409, 'JOB_CANCELLED'))).toEqual({ sent: ['7:picking_up'], dropped: [['picking_up', 'JOB_CANCELLED']], left: [] });
  });

  it('รับออเดอร์เก่าเกิน 15 นาที = ไม่ส่ง · ปุ่มสถานะเก็บได้ 2 ชั่วโมง', async () => {
    await enqueueAction({ userId: 1, kind: 'fm_order', targetId: 5, action: 'accept', label: 'รับ' }, T0);
    await enqueueAction({ userId: 1, kind: 'shop_order', targetId: 6, action: 'confirm', label: 'รับ' }, T0);
    await enqueueAction(rider('picking_up'), T0);
    const late = await flush(() => ok, T0 + ACCEPT_EXPIRE_MS + 1);
    expect(late).toEqual({ sent: ['7:picking_up'], dropped: [['accept', 'expired'], ['confirm', 'expired']], left: [] });
    await enqueueAction(rider('picking_up'), T0);
    expect((await flush(() => ok, T0 + STATUS_EXPIRE_MS + 1)).dropped).toEqual([['picking_up', 'expired']]);
  });

  it('สลับบัญชี = ไม่ส่งแทนกัน · ยังไม่ล็อกอิน = รอ', async () => {
    await enqueueAction(rider('picking_up', 7, 1), T0);
    expect((await flush(() => ok, T0, null)).left).toEqual(['7:picking_up']);
    expect(await flush(() => ok, T0, 2)).toEqual({ sent: [], dropped: [], left: [] });
  });

  it('กดปุ่มเพิ่มระหว่างกำลังส่ง → ส่งต่อให้ในรอบเดียวกัน · เรียกซ้อนไม่ส่งซ้ำ', async () => {
    await enqueueAction(rider('picking_up'), T0);
    let added = false;
    const first = flush(async () => {
      if (!added) {
        added = true;
        await enqueueAction(rider('picked_up'), T0 + 1);
        expect((await flush(() => ok)).sent).toEqual([]);
      }
      return ok;
    });
    expect(await first).toEqual({ sent: ['7:picking_up', '7:picked_up'], dropped: [], left: [] });
  });

  it('ยกเลิกปุ่มที่รอส่ง / ออกจากระบบ', async () => {
    await enqueueAction(rider('picking_up'), T0);
    await enqueueAction(rider('picking_up', 8), T0);
    await dropQueued('rider_status', 7);
    expect(getQueuedActions().map((i) => i.targetId)).toEqual([8]);
    await clearActionQueue();
    expect(getQueuedActions()).toHaveLength(0);
  });

  it('เวลาทำที่ส่ง = เวลาที่เหลือจริง ไม่ใช่เลื่อนไปตามเน็ต', () => {
    const item = { payload: { prep_minutes: 15 }, createdAt: T0 };
    expect(remainingPrepMinutes(item, T0 + 30_000)).toBe(15);
    expect(remainingPrepMinutes(item, T0 + 4 * 60_000)).toBe(11);
    expect(remainingPrepMinutes(item, T0 + 60 * 60_000)).toBe(1);
    expect(remainingPrepMinutes({ createdAt: T0 }, T0)).toBeUndefined();
  });
});
