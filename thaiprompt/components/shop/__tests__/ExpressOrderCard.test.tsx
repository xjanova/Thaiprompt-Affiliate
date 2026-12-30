/**
 * 📦 ปุ่มเรียกคนส่งของ — ต้องถามก่อนล็อกเงิน กดรัวต้องยิงครั้งเดียว เงินไม่พอต้องพาไปเติม
 */
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import { Alert } from 'react-native';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('react-native-worklets', () => jest.requireActual('react-native-worklets/src/mock'));
jest.mock('react-native-reanimated', () => ({
  ...(jest.requireActual('react-native-reanimated/mock') as object),
  useReducedMotion: () => true,
}));
const mockPush = jest.fn();
jest.mock('expo-router', () => ({
  router: { push: (...a: unknown[]) => mockPush(...a) },
  useIsFocused: () => true,
  useFocusEffect: () => undefined,
}));
jest.mock('react-native-safe-area-context', () => ({
  useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }),
  SafeAreaView: ({ children }: { children: unknown }) => children,
}));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
jest.mock('@/stores/authStore', () => ({ useAuthStore: () => null }));
const mockCall = jest.fn<(id: number, body: unknown) => Promise<unknown>>();
jest.mock('@/services/api/shopApi', () => ({ callOrderCourier: (id: number, body: unknown) => mockCall(id, body) }));

import { ExpressOrderCard } from '../ExpressOrderCard';
import { normalizeOrderExpress, type OrderExpress } from '@/utils/expressDelivery';

const express = (extra: Record<string, unknown> = {}): OrderExpress =>
  normalizeOrderExpress({
    stage: 'ready_to_call',
    stage_text: 'ของพร้อมแล้ว เรียกคนส่งของได้เลย',
    call_fee: 30,
    pickup: { store_name: 'ร้าน A', address: 'ถนน 1' },
    destination: { name: 'ผู้ซื้อ', address: 'บ้านเลขที่ 9' },
    can_call: true,
    form: {
      weight: null,
      vehicle: 'motorcycle',
      weights: [{ key: 'k5', label: '1 ถึง 5 กก.' }],
      vehicles: [{ key: 'motorcycle', label: 'มอเตอร์ไซค์' }],
    },
    ...extra,
  })!;

let tree: TestRenderer.ReactTestRenderer | null = null;
const onCalled = jest.fn();
const onStale = jest.fn();
const render = async (value: OrderExpress) => {
  await act(async () => {
    tree = TestRenderer.create(<ExpressOrderCard orderId={7} express={value} onCalled={onCalled} onStale={onStale} />);
  });
  return tree as TestRenderer.ReactTestRenderer;
};
const byLabel = (r: TestRenderer.ReactTestRenderer, label: string) =>
  r.root.findAll((n) => n.props.accessibilityLabel === label && typeof n.props.onPress === 'function')[0];
const press = async (r: TestRenderer.ReactTestRenderer, label: string) => {
  const node = byLabel(r, label);
  if (!node) throw new Error(`ไม่พบปุ่ม ${label}`);
  await act(async () => {
    await node.props.onPress({ stopPropagation: () => undefined });
  });
};

let alertSpy: ReturnType<typeof jest.spyOn>;
const alerts = () => alertSpy.mock.calls as Array<[string, string, Array<{ text: string; onPress?: () => Promise<void> | void }>?]>;
const choose = (text: string) => alerts().at(-1)?.[2]?.find((b) => b.text === text)?.onPress?.();

beforeEach(() => {
  jest.useFakeTimers();
  [mockPush, mockCall, onCalled, onStale].forEach((fn) => (fn as jest.Mock).mockReset());
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
});
afterEach(async () => {
  await act(async () => tree?.unmount());
  tree = null;
  alertSpy.mockRestore();
  jest.useRealTimers();
});

describe('เรียกคนส่งของ', () => {
  it('ต้องเลือกน้ำหนักและยืนยันก่อน · ยืนยันซ้ำ = ยิงครั้งเดียว', async () => {
    const r = await render(express());
    expect(byLabel(r, 'เรียกคนส่งของ 30 บาท')).toBeUndefined();
    await press(r, '1 ถึง 5 กก.');
    await press(r, 'เรียกคนส่งของ 30 บาท');
    expect(mockCall).not.toHaveBeenCalled();
    expect(alerts().at(-1)?.[1]).toContain('ล็อกค่าเรียก 30 บาท');

    const order = { id: 7 };
    mockCall.mockResolvedValue({ success: true, data: order, message: 'ล็อกค่าเรียก 30 บาทแล้ว' });
    await act(async () => {
      const again = alerts().at(-1)?.[2]?.[1].onPress;
      await Promise.all([again?.(), again?.()]);
    });
    expect(mockCall).toHaveBeenCalledTimes(1);
    expect(mockCall).toHaveBeenCalledWith(7, { weight: 'k5', vehicle: 'motorcycle' });
    expect(onCalled).toHaveBeenCalledWith(order);
  });

  it('เงินไม่พอ → พาไปเติมเงิน · ผิดพลาดอื่น → โหลดสถานะจริงใหม่', async () => {
    const r = await render(express());
    await press(r, '1 ถึง 5 กก.');
    mockCall.mockResolvedValueOnce({ success: false, code: 'INSUFFICIENT_BALANCE', message: 'เงินไม่พอ' });
    await press(r, 'เรียกคนส่งของ 30 บาท');
    await act(async () => void (await choose('เรียก 30 บาท')));
    choose('เติมเงิน');
    expect(mockPush).toHaveBeenCalledWith('/wallet-topup');
    expect(onStale).not.toHaveBeenCalled();

    // ปุ่มกันกดรัว — รอพ้นช่วงกันก่อน
    await act(async () => void jest.advanceTimersByTime(2000));
    mockCall.mockResolvedValueOnce({ success: false, code: 'NETWORK_ERROR', message: 'เชื่อมต่อไม่ได้' });
    await press(r, 'เรียกคนส่งของ 30 บาท');
    await act(async () => void (await choose('เรียก 30 บาท')));
    expect(onStale).toHaveBeenCalledTimes(1);
    expect(onCalled).not.toHaveBeenCalled();
  });

  it('มีงานอยู่แล้ว = ไม่มีฟอร์ม มีปุ่มเปิดหน้างาน · รหัสซ่อนจนกดดู', async () => {
    const r = await render(express({ stage: 'courier_accepted', can_call: false, code: '123456', booking: { id: 5, courier: { name: 'สมปอง' } } }));
    expect(byLabel(r, '1 ถึง 5 กก.')).toBeUndefined();
    await press(r, 'คุยและตกลงค่าวิ่งกับคนส่ง');
    expect(mockPush).toHaveBeenCalledWith('/services/bookings/5');
    expect(JSON.stringify(r.toJSON())).not.toContain('123');
    await press(r, 'จะไปรับที่ร้านเอง');
    expect(JSON.stringify(r.toJSON())).toContain('123');
  });
});
