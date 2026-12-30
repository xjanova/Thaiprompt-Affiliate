/**
 * ยกเลิกออเดอร์จากหน้าออเดอร์ของร้าน (ร้าน e-commerce + ตลาดไทยพร้อม) — ต้องส่งรหัสกับข้อความ และไม่ทำของที่กรอกหาย
 *
 * รัน: npx jest components/merchant/__tests__/declineOrderScreens.test.tsx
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
const mockParams: { value: Record<string, string> } = { value: {} };
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  const router = { push: (...a: unknown[]) => mockPush(...a), back: jest.fn(), replace: jest.fn() };
  return {
    router,
    useRouter: () => router,
    useIsFocused: () => true,
    useSegments: () => [],
    usePathname: () => '/merchant',
    useLocalSearchParams: () => mockParams.value,
    useFocusEffect: (cb: () => void | (() => void)) => R.useEffect(cb, [cb]),
  };
});
jest.mock('react-native-safe-area-context', () => ({
  useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }),
  SafeAreaView: ({ children }: { children: unknown }) => children,
}));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
const mockAuth = { isAuthenticated: true, user: { name: 'ทดสอบ' } };
jest.mock('@/stores/authStore', () => ({
  useAuthStore: Object.assign((sel?: (s: typeof mockAuth) => unknown) => (sel ? sel(mockAuth) : mockAuth), {
    subscribe: () => () => undefined,
    getState: () => mockAuth,
  }),
}));
const mockPushListeners = new Set<(n: unknown) => void>();
jest.mock('@/services/notifications', () => ({
  addNotificationReceivedListener: (cb: (n: unknown) => void) => {
    mockPushListeners.add(cb);
    return { remove: () => mockPushListeners.delete(cb) };
  },
}));
jest.mock('@/hooks/useSensitiveScreen', () => ({ useSensitiveScreen: () => undefined }));
const mockStopAlarm = jest.fn();
jest.mock('@/components/alerts/orderAlarmService', () => ({ stopOrderAlarm: (...a: unknown[]) => mockStopAlarm(...a) }));
jest.mock('@/services/api', () => {
  const api = { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } };
  return { __esModule: true, default: api, apiClient: api };
});
// ชิ้นส่วนที่ไม่เกี่ยวกับการยกเลิก
jest.mock('@/components/merchant', () => ({
  ...(jest.requireActual('../fmHelpers') as object),
  ...(jest.requireActual('../MerchantUi') as object),
  FmOrderCard: (jest.requireActual('../FmOrderCard') as { FmOrderCard: unknown }).FmOrderCard,
  MerchantModeSwitch: () => null,
  RiderBoostSheet: () => null,
}));
jest.mock('@/components/merchant/RiderPickupQrCard', () => ({ PICKUP_QR_JOB_STATUSES: [], RiderPickupQrCard: () => null }));
jest.mock('@/components/handover/QrScannerSheet', () => ({ QrScannerSheet: () => null }));
jest.mock('@/components/moderation/PartyModerationPanel', () => ({ PartyModerationPanel: () => null }));
jest.mock('@/components/order-chat/OrderChatButton', () => ({ OrderChatButton: () => null }));
jest.mock('@/components/shop/OrderChatPanel', () => ({ OrderChatPanel: () => null }));

const mockApi = {
  sellerOrderAction: jest.fn<(id: number, body: unknown) => Promise<unknown>>(),
  getSellerOrder: jest.fn<() => Promise<unknown>>(),
  fmSellerOrderAction: jest.fn<(...a: unknown[]) => Promise<unknown>>(),
  getFmSellerOrders: jest.fn<() => Promise<unknown>>(),
  getOrderCases: jest.fn<(q: { source?: string; order_id?: number }) => Promise<unknown>>(),
};
jest.mock('@/services/api/merchantApi', () => ({
  getSellerOrder: () => mockApi.getSellerOrder(),
  getShippingProviders: () => Promise.resolve({ success: true, data: [] }),
  sellerOrderAction: (id: number, body: unknown) => mockApi.sellerOrderAction(id, body),
  getFmRiderCandidates: jest.fn(),
}));
jest.mock('@/services/api/taladsodSellerApi', () => ({
  fmImageUrl: () => null,
  fmSellerOrderAction: (...a: unknown[]) => mockApi.fmSellerOrderAction(...a),
  getFmSellerDashboard: () => Promise.resolve({ success: true, data: { stats: { orders_by_status: { pending: 1 } } } }),
  getFmSellerOrder: () => Promise.resolve({ success: false, status: 404, code: 'ORDER_NOT_FOUND', message: 'ไม่พบ' }),
  getFmSellerOrders: () => mockApi.getFmSellerOrders(),
}));
jest.mock('@/services/api/orderCasesApi', () => {
  const actual = jest.requireActual('@/services/api/orderCasesApi') as { FALLBACK_DECLINE_CATALOGUE: unknown };
  return {
    ...actual,
    getOrderCases: (q: { source?: string; order_id?: number }) => mockApi.getOrderCases(q),
    getDeclineCatalogue: () => Promise.resolve(actual.FALLBACK_DECLINE_CATALOGUE),
  };
});

import MerchantOrderScreen from '@/app/merchant/order/[id]';
import TaladsodSellerOrdersScreen from '@/app/merchant/taladsod/orders';
import { FALLBACK_DECLINE_CATALOGUE, normalizeOrderCases } from '@/services/api/orderCasesApi';

const failure = (status: number, code: string, message: string) => ({ success: false, status, code, message });
const casesOf = (rows: object[]) => ({ success: true, status: 200, message: '', data: normalizeOrderCases({ cases: rows, needs_reason_count: 0 }) });

let tree: TestRenderer.ReactTestRenderer | null = null;
const render = async (node: React.ReactElement) => {
  await act(async () => {
    tree = TestRenderer.create(node);
  });
  return tree as TestRenderer.ReactTestRenderer;
};
const texts = (r: TestRenderer.ReactTestRenderer): string => {
  const walk = (n: unknown): string =>
    typeof n === 'string' ? n : Array.isArray(n) ? n.map(walk).join('') : n && typeof n === 'object' ? `${walk((n as any).children)}\n` : '';
  return walk(r.toJSON());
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
beforeEach(() => {
  jest.useFakeTimers();
  mockParams.value = {};
  mockPush.mockReset();
  mockStopAlarm.mockReset();
  Object.values(mockApi).forEach((fn) => fn.mockReset());
  mockApi.getOrderCases.mockResolvedValue(casesOf([]));
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
});
afterEach(async () => {
  await act(async () => {
    tree?.unmount();
  });
  tree = null;
  alertSpy.mockRestore();
  jest.useRealTimers();
});

const detail = (over: Record<string, unknown> = {}, allowed = ['confirm', 'cancel']) => ({
  success: true,
  status: 200,
  message: '',
  data: {
    order: {
      id: 88,
      order_number: 'ORD-88',
      status: 'paid',
      status_label: 'รอยืนยัน',
      payment_status: 'paid',
      payment_method: 'wallet',
      delivery_method: 'parcel',
      note: null,
      created_at: '2026-12-23T20:00:00+07:00',
      ...over,
    },
    customer: { name: 'สมชาย' },
    shipping: null,
    items: [],
    totals: {},
    rider: null,
    tracking: {},
    tracking_history: [],
    allowed_actions: allowed,
  },
});

describe('ร้าน e-commerce', () => {
  beforeEach(() => {
    mockParams.value = { id: '88' };
    mockApi.getSellerOrder.mockResolvedValue(detail());
  });

  it('จ่ายแล้ว = มีคำเตือน · ส่งไม่ผ่าน = ข้อความในแผ่น · สำเร็จ = ปิดแผ่นและแสดงลิงก์เรื่อง', async () => {
    const r = await render(<MerchantOrderScreen />);
    expect(mockApi.getOrderCases).toHaveBeenCalledWith(expect.objectContaining({ source: 'shop', order_id: 88 }));
    await press(r, 'ยกเลิกออเดอร์');
    expect(texts(r)).toContain(FALLBACK_DECLINE_CATALOGUE.paid_warning);
    await press(r, 'สินค้าหมด');

    mockApi.sellerOrderAction.mockResolvedValueOnce(failure(422, 'VALIDATION_ERROR', 'กรุณาระบุเหตุผลที่ยกเลิก'));
    await press(r, 'ยืนยันยกเลิกออเดอร์');
    expect(texts(r)).toContain('กรุณาระบุเหตุผลที่ยกเลิก');
    expect(alertSpy).not.toHaveBeenCalled();
    expect(mockStopAlarm).not.toHaveBeenCalled();

    const done = detail({ status: 'refunded', status_label: 'คืนเงินแล้ว', cancellation_reason: 'ร้านยกเลิก: สินค้าหมด' }, []);
    mockApi.sellerOrderAction.mockResolvedValueOnce({ ...done, message: 'ยกเลิกและคืนเงินแล้ว' });
    mockApi.getOrderCases.mockResolvedValue(
      casesOf([{ id: 12, source: 'shop', order_id: 88, status: 'open', status_label: 'รอแอดมินพิจารณา' }])
    );
    await press(r, 'ยืนยันยกเลิกออเดอร์');
    expect(mockApi.sellerOrderAction).toHaveBeenLastCalledWith(88, {
      action: 'cancel',
      reason_code: 'out_of_stock',
      reason: 'สินค้าหมด',
    });
    expect(mockStopAlarm).toHaveBeenCalledWith('shop', 88);
    expect(byLabel(r, 'ยืนยันยกเลิกออเดอร์')).toBeUndefined();
    await press(r, 'เรื่องที่แอดมินตรวจ: รอแอดมินพิจารณา');
    expect(mockPush).toHaveBeenCalledWith('/merchant/order-cases?source=shop&order_id=88&case=12');
  });

  it('📦 ส่งของด่วน: ปุ่มเป็น "ของพร้อมส่ง" ถามก่อนแจ้งผู้ซื้อ ไม่มีปุ่มเรียกไรเดอร์', async () => {
    const express = detail({ status: 'processing', delivery_method: 'express' }, ['pickup_ready', 'cancel']);
    mockApi.getSellerOrder.mockResolvedValue({
      ...express,
      data: { ...express.data, express: { name: 'ส่งของด่วน', stage: 'preparing', stage_text: 'เตรียมของให้เสร็จ' } },
    });
    const r = await render(<MerchantOrderScreen />);
    expect(texts(r)).toContain('เตรียมของให้เสร็จ');
    expect(byLabel(r, 'เรียกไรเดอร์')).toBeUndefined();
    await press(r, 'ของพร้อมส่ง');
    expect((alertSpy.mock.calls as string[][])[0][1]).toContain('ให้เรียกคนส่ง');
    expect(mockApi.sellerOrderAction).not.toHaveBeenCalled();
  });

  it('มีเรื่องใหม่ระหว่างเปิดหน้าอยู่ (สถานะออเดอร์ไม่เปลี่ยน) → ลิงก์ขึ้นจากแจ้งเตือน หรือจากการดึงลงรีเฟรช', async () => {
    const link = 'แอดมินรอเหตุผลจากร้าน แตะเพื่อชี้แจง';
    const opened = casesOf([{ id: 12, source: 'shop', order_id: 88, status: 'waiting_reason', status_label: 'รอร้านชี้แจง', can_give_reason: true }]);
    const push = (type: string) =>
      act(async () => {
        [...mockPushListeners].forEach((cb) => cb({ request: { content: { data: { type } } } }));
      });
    const r = await render(<MerchantOrderScreen />);
    expect(byLabel(r, link)).toBeUndefined();
    mockApi.getOrderCases.mockResolvedValue(opened);
    await push('shop_order');
    expect(byLabel(r, link)).toBeUndefined();
    await push('shop_order_case');
    expect(byLabel(r, link)).toBeDefined();

    mockApi.getOrderCases.mockResolvedValue(casesOf([]));
    const refresh = () =>
      act(async () => {
        r.root.findAll((n) => typeof n.props.onRefresh === 'function')[0].props.onRefresh();
      });
    await refresh();
    expect(byLabel(r, link)).toBeUndefined();
    mockApi.getOrderCases.mockResolvedValue(opened);
    await refresh();
    expect(byLabel(r, link)).toBeDefined();

    await act(async () => r.unmount());
    expect(mockPushListeners.size).toBe(0);
    tree = null;
  });

  it('ยังไม่จ่าย = ไม่มีคำเตือน · สถานะเปลี่ยนไปแล้ว = ปิดแผ่นและโหลดใหม่', async () => {
    mockApi.getSellerOrder.mockResolvedValue(detail({ payment_status: 'pending', payment_method: 'cod' }));
    const r = await render(<MerchantOrderScreen />);
    await press(r, 'ยกเลิกออเดอร์');
    expect(texts(r)).not.toContain(FALLBACK_DECLINE_CATALOGUE.paid_warning);
    await press(r, 'ลูกค้าขอยกเลิก');
    mockApi.sellerOrderAction.mockResolvedValueOnce(failure(409, 'ACTION_NOT_ALLOWED', 'ออเดอร์นี้ยกเลิกไม่ได้แล้ว'));
    const before = mockApi.getSellerOrder.mock.calls.length;
    await press(r, 'ยืนยันยกเลิกออเดอร์');
    expect(alertSpy).toHaveBeenCalledTimes(1);
    expect(byLabel(r, 'ยืนยันยกเลิกออเดอร์')).toBeUndefined();
    expect(mockApi.getSellerOrder.mock.calls.length).toBe(before + 1);
  });
});

describe('ตลาดไทยพร้อม', () => {
  const order = (over: Record<string, unknown> = {}) => ({
    id: 5,
    order_number: 'FM-5',
    order_status: 'pending',
    status_label: 'รอรับออเดอร์',
    payment_status: 'paid',
    payment_status_label: 'จ่ายแล้ว',
    payment_method: 'wallet',
    delivery_type: 'pickup',
    delivery_fee: 0,
    items: [],
    allowed_actions: ['accept', 'cancel'],
    rider_job: null,
    created_at: '2026-12-23T20:00:00+07:00',
    grand_total: 120,
    total_amount: 120,
    ...over,
  });
  const listOf = (rows: object[]) => ({
    success: true,
    status: 200,
    message: '',
    data: { orders: rows, pagination: { current_page: 1, last_page: 1, per_page: 20, total: rows.length } },
  });

  it('ยกเลิกพร้อมรหัสเหตุผล แล้วแสดงลิงก์เรื่องบนการ์ด', async () => {
    mockApi.getFmSellerOrders.mockResolvedValue(listOf([order()]));
    const r = await render(<TaladsodSellerOrdersScreen />);
    const cancelButton = r.root.findAll(
      (n) => typeof n.props.accessibilityLabel === 'string' && /ยกเลิก|ปฏิเสธ|ไม่รับ/.test(n.props.accessibilityLabel) && typeof n.props.onPress === 'function' && n.props.accessibilityLabel !== 'ยกเลิก'
    );
    expect(cancelButton.length).toBeGreaterThan(0);
    await act(async () => {
      await cancelButton[cancelButton.length - 1].props.onPress();
    });
    expect(texts(r)).toContain(FALLBACK_DECLINE_CATALOGUE.paid_warning);
    await press(r, 'ออเดอร์เยอะ ทำไม่ทัน');

    mockApi.fmSellerOrderAction.mockResolvedValueOnce(failure(0, 'NETWORK_ERROR', 'ไม่มีอินเทอร์เน็ต'));
    await press(r, 'ยืนยันยกเลิก');
    expect(texts(r)).toContain('ไม่มีอินเทอร์เน็ต');
    expect(alertSpy).not.toHaveBeenCalled();

    const cancelled = order({
      order_status: 'cancelled',
      status_label: 'ยกเลิกแล้ว',
      cancel_reason: 'ออเดอร์เยอะ ทำไม่ทัน',
      cancelled_by: 'seller',
      allowed_actions: [],
    });
    mockApi.fmSellerOrderAction.mockResolvedValueOnce({ success: true, status: 200, message: 'ยกเลิกแล้ว', data: cancelled });
    mockApi.getOrderCases.mockResolvedValue(
      casesOf([{ id: 9, source: 'fresh-market', order_id: 5, status: 'open', status_label: 'รอแอดมินพิจารณา' }])
    );
    await press(r, 'ยืนยันยกเลิก');
    expect(mockApi.fmSellerOrderAction).toHaveBeenLastCalledWith(5, 'cancel', 'ออเดอร์เยอะ ทำไม่ทัน', undefined, 'too_busy');
    expect(mockStopAlarm).toHaveBeenCalledWith('fresh-market', 5);
    expect(byLabel(r, 'ยืนยันยกเลิก')).toBeUndefined();
    await press(r, 'เรื่องที่แอดมินตรวจ: รอแอดมินพิจารณา');
    expect(mockPush).toHaveBeenCalledWith('/merchant/order-cases?source=fresh-market&order_id=5&case=9');
  });
});
