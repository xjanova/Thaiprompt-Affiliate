/**
 * งานไรเดอร์ตอนมีปุ่มค้างรอเน็ต + ข้อความเวลาทำของร้าน (ไรเดอร์ / ผู้ซื้อ)
 *
 * รัน: npx jest components/rider/__tests__/queuedStatus.test.ts
 */

import { describe, expect, it, jest } from '@jest/globals';

jest.mock('@react-native-async-storage/async-storage', () => ({ __esModule: true, default: {} }));
jest.mock('@/services/api', () => {
  const api = { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } };
  return { __esModule: true, default: api, apiClient: api };
});

import { prepCountdown } from '@/components/merchant/fmHelpers';
import { prepExpectText } from '@/components/taladsod/prepExpect';
import { applyQueuedStatus, isQueuedStatusStale } from '../queuedStatus';
import { shopPrepText } from '../shopPrepText';

const job = (status: string, over: object = {}) =>
  ({ id: 7, status, status_text: status, is_mine: true, allowed_actions: ['picking_up', 'pickup_scan', 'release'], handover: { required: true }, ...over }) as any;
const step = (action: string, targetId = 7) => ({ id: action, userId: 1, kind: 'rider_status', targetId, action, label: action, createdAt: 0 }) as any;

describe('applyQueuedStatus', () => {
  it('เดินขั้นต่อให้บนจอตามลำดับที่กด', () => {
    const view = applyQueuedStatus(job('accepted'), [step('picking_up'), step('picked_up')]);
    expect(view.status).toBe('picked_up');
    expect(view.allowed_actions).toEqual(['delivering', 'handover_scan', 'fail']);
    expect(applyQueuedStatus(job('picked_up', { handover: null }), [step('delivering')]).allowed_actions).toEqual(['deliver', 'fail']);
  });

  it('ของงานอื่น / server ไปไกลกว่าแล้ว / งานหลุดมือ = ไม่เปลี่ยน', () => {
    const now = job('delivering');
    expect(applyQueuedStatus(now, [step('picking_up'), step('delivering', 8)])).toBe(now);
    expect(isQueuedStatusStale(job('delivered'), 'delivering')).toBe(true);
    expect(isQueuedStatusStale(job('accepted', { is_mine: false }), 'picking_up')).toBe(true);
    expect(isQueuedStatusStale(job('accepted'), 'picking_up')).toBe(false);
  });
});

describe('เวลาทำของร้าน', () => {
  const now = new Date(2026, 11, 25, 12, 0).getTime();
  const due = (minutes: number) => new Date(now + minutes * 60_000).toISOString();

  it('ไรเดอร์เห็นว่าของเสร็จหรือยัง', () => {
    expect(shopPrepText({ ready: false, ready_at: null, due_at: due(7) }, now)).toMatchObject({ title: 'ของเสร็จ 12:07 น.', ready: false });
    expect(shopPrepText({ ready: false, ready_at: null, due_at: due(-3) }, now)?.title).toBe('ของใกล้เสร็จแล้ว');
    expect(shopPrepText({ ready: true, ready_at: due(-1), due_at: due(5) }, now)?.ready).toBe(true);
    expect(shopPrepText({ ready: false, ready_at: null, due_at: null }, now)).toBeNull();
    expect(shopPrepText(null, now)).toBeNull();
  });

  it('ผู้ซื้อเห็นเวลาโดยประมาณเฉพาะตอนร้านกำลังทำ', () => {
    expect(prepExpectText({ order_status: 'preparing', prep_due_at: due(10) } as any, now, 0)).toBe('ร้านบอกว่าน่าจะเสร็จประมาณ 12:10 น.');
    expect(prepExpectText({ order_status: 'accepted', prep_due_at: due(-1) } as any, now, 0)).toContain('ใกล้เสร็จแล้ว');
    for (const o of [{ order_status: 'ready', prep_due_at: due(10) }, { order_status: 'preparing', prep_due_at: null }, { order_status: 'preparing', prep_due_at: 'x' }]) {
      expect(prepExpectText(o as any, now, 0)).toBeNull();
    }
  });

  it('ร้านเห็นเวลาถอยหลังตามนาฬิกา server', () => {
    expect(prepCountdown(due(4), now)).toMatchObject({ text: 'เหลือ 4 นาที', tone: 'gold' });
    // เครื่องช้ากว่า server ไม่กี่วินาที ต้องไม่ขึ้น 16 ตอนเพิ่งกด 15
    expect(prepCountdown(due(15), now - 5_000)?.text).toBe('เหลือ 15 นาที');
    expect(prepCountdown(due(2), now)?.tone).toBe('warning');
    expect(prepCountdown(due(-3), now)).toMatchObject({ text: 'เลยเวลามา 3 นาที', tone: 'danger' });
    expect(prepCountdown(null, now)).toBeNull();
  });
});
