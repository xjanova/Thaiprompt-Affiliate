/**
 * กระดานออเดอร์รวม + รับออเดอร์จากปุ่มบนแจ้งเตือน — ตั้งแต่คำตอบของ server จนถึงคำขอที่ส่งกลับ
 *
 * รัน: npx jest components/merchant/__tests__/boardScreen.test.tsx
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import { Alert, AppState } from 'react-native';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('react-native-worklets', () => jest.requireActual('react-native-worklets/src/mock'));
jest.mock('react-native-reanimated', () => ({ ...(jest.requireActual('react-native-reanimated/mock') as object), useReducedMotion: () => true }));
const mockRouter = { push: jest.fn(), back: jest.fn(), replace: jest.fn(), navigate: jest.fn() };
const mockParams: { value: Record<string, string> } = { value: {} };
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  return {
    get router() {
      return mockRouter;
    },
    useRouter: () => mockRouter,
    useIsFocused: () => true,
    useSegments: () => [],
    usePathname: () => '/merchant/board',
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
const mockAuth = { isAuthenticated: true, user: { id: 1, name: 'ทดสอบ' } };
jest.mock('@/stores/authStore', () => ({
  useAuthStore: Object.assign((sel?: (s: typeof mockAuth) => unknown) => (sel ? sel(mockAuth) : mockAuth), {
    subscribe: () => () => undefined,
    getState: () => mockAuth,
  }),
}));
const mockListeners = new Set<(n: unknown) => void>();
jest.mock('@/services/notifications', () => ({
  addNotificationReceivedListener: (cb: (n: unknown) => void) => {
    mockListeners.add(cb);
    return { remove: () => mockListeners.delete(cb) };
  },
}));
jest.mock('@/hooks/useSensitiveScreen', () => ({ useSensitiveScreen: () => undefined }));
jest.mock('@/hooks/useKeepScreenOn', () => ({ useKeepScreenOn: () => undefined }));
const mockStopAlarm = jest.fn();
jest.mock('@/components/alerts/orderAlarmService', () => ({ stopOrderAlarm: (...a: unknown[]) => mockStopAlarm(...a) }));
jest.mock('@/services/api', () => {
  const api = { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } };
  return { __esModule: true, default: api, apiClient: api };
});
const mockGet = jest.fn<(path: string) => Promise<any>>();
const mockPost = jest.fn<(path: string, body: any) => Promise<any>>();
jest.mock('@/services/api/client', () => ({
  ...(jest.requireActual('@/services/api/client') as object),
  apiGet: (path: string) => mockGet(path),
  apiPost: (path: string, body: unknown) => mockPost(path, body),
}));
jest.mock('@/components/merchant', () => ({
  ...(jest.requireActual('../fmHelpers') as object),
  ...(jest.requireActual('../MerchantUi') as object),
  FmOrderCard: (jest.requireActual('../FmOrderCard') as { FmOrderCard: unknown }).FmOrderCard,
  MerchantModeSwitch: () => null,
  RiderBoostSheet: () => null,
}));
jest.mock('@/components/merchant/RiderBoostSheet', () => ({ RiderBoostSheet: () => null }));
jest.mock('@/components/merchant/RiderPickupQrCard', () => ({ PICKUP_QR_JOB_STATUSES: ['accepted'], RiderPickupQrCard: () => null }));
jest.mock('@/components/handover/QrScannerSheet', () => ({ QrScannerSheet: () => null }));
jest.mock('@/components/moderation/PartyModerationPanel', () => ({ PartyModerationPanel: () => null }));
jest.mock('@/components/order-chat/OrderChatButton', () => ({ OrderChatButton: () => null }));
jest.mock('@/components/shop/OrderChatPanel', () => ({ OrderChatPanel: () => null }));

import MerchantBoardScreen, { firstColumnWithWork } from '@/app/merchant/board';
import MerchantOrderScreen from '@/app/merchant/order/[id]';
import TaladsodSellerOrdersScreen from '@/app/merchant/taladsod/orders';
import { clearNotificationAction, rememberNotificationAction } from '@/components/alerts/notificationActions';
import { getQueuedActions, resetActionQueueForTest } from '@/services/actionQueue';
import { shortOrderNo } from '../BoardOrderCard';
import { nextShopAction } from '../useShopOrderActions';

const ok = (data: unknown) => ({ success: true, status: 200, message: '', data });
const fail = (status: number, code: string, message = 'ไม่สำเร็จ') => ({ success: false, status, code, message });
const iso = (minutes: number) => new Date(Date.now() + minutes * 60_000).toISOString();

const fresh = (over: object = {}) => ({
  id: 12,
  order_number: 'FM-20261225-4821',
  order_status: 'pending',
  payment_method: 'wallet',
  payment_status: 'paid',
  delivery_type: 'rider',
  total_amount: 185,
  grand_total: 185,
  created_at: iso(-2),
  prep_due_at: null,
  allowed_actions: ['accept', 'cancel'],
  items: [{ id: 1, title: 'กะเพราไก่', quantity: 2, note: 'ไม่ใส่ถั่ว' }],
  column: 'new',
  ...over,
});
const online = (over: object = {}) => ({
  id: 34,
  order_number: 'ORD-0034',
  status: 'paid',
  delivery_method: 'rider',
  payment_method: 'wallet',
  seller_total: 300,
  created_at: iso(-5),
  allowed_actions: ['confirm', 'cancel'],
  items: [{ name: 'เสื้อยืด', quantity: 1 }],
  column: 'new',
  ...over,
});
const board = (fm: object[] | null, shop: object[] | null = null, open: boolean | null = true) =>
  ok({ online: shop, fresh_market: fm, fresh_market_open: open, server_time: new Date().toISOString() });

let boardReply: any;
let orderReply: any;
let tree: TestRenderer.ReactTestRenderer | null = null;
let alertSpy: any;

const flush = (ms = 0) => act(async () => void (await jest.advanceTimersByTimeAsync(ms)));
const show = async (node: React.ReactElement) => {
  await act(async () => {
    tree = TestRenderer.create(node);
  });
  await flush();
};
const find = (label: string) =>
  tree!.root.findAll((n) => n.props.accessibilityLabel === label && typeof n.props.onPress === 'function' && !n.props.disabled)[0];
const press = async (label: string) => {
  const node = find(label);
  if (!node) throw new Error(`ไม่พบปุ่ม ${label}`);
  await act(async () => void node.props.onPress({ stopPropagation: () => undefined }));
  await flush();
};
const text = (): string => {
  const walk = (n: any): string =>
    typeof n === 'string' ? n : Array.isArray(n) ? n.map(walk).join('') : n && typeof n === 'object' ? `${walk(n.children)}\n` : '';
  return walk(tree!.toJSON());
};
const selectedTab = (): string =>
  tree!.root.findAll((n) => n.props.accessibilityRole === 'tab' && n.props.accessibilityState?.selected && typeof n.props.onPress === 'function')[0].props
    .accessibilityLabel;

beforeEach(() => {
  jest.useFakeTimers();
  jest.setSystemTime(new Date(2026, 11, 25, 12, 0));
  // ตัวจำลองของ react-native ไม่บอกว่าแอปอยู่หน้าจอ → หน้านี้จะไม่โหลดซ้ำ
  (AppState as any).currentState = 'active';
  mockParams.value = {};
  Object.values(mockRouter).forEach((fn) => fn.mockReset());
  mockStopAlarm.mockReset();
  mockPost.mockReset();
  resetActionQueueForTest();
  clearNotificationAction();
  boardReply = board([fresh()], [online()]);
  orderReply = ok(fresh());
  mockGet.mockReset().mockImplementation((path) => {
    if (path === '/seller/board') return Promise.resolve(boardReply);
    if (/^\/fresh-market\/seller\/orders\/\d+$/.test(path)) return Promise.resolve(orderReply);
    if (path === '/fresh-market/seller/orders') return Promise.resolve({ ...ok([]), meta: {} });
    if (/^\/seller\/orders\/\d+$/.test(path)) return Promise.resolve(orderReply);
    return Promise.resolve(fail(404, 'NOT_FOUND'));
  });
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
});
afterEach(async () => {
  await act(async () => tree?.unmount());
  tree = null;
  alertSpy.mockRestore();
  jest.useRealTimers();
});

describe('กระดานออเดอร์รวม', () => {
  it('รวมสองร้านไว้จอเดียว สั่งก่อนขึ้นก่อน เห็นรายการกับหมายเหตุ', async () => {
    await show(<MerchantBoardScreen />);
    expect(selectedTab()).toBe('ใหม่ 2 ออเดอร์');
    const shown = text();
    expect(shown.indexOf('#0034')).toBeLessThan(shown.indexOf('#4821'));
    ['กะเพราไก่', 'ไม่ใส่ถั่ว', 'เสื้อยืด', 'ร้าน e-commerce', 'ตลาดไทยพร้อม'].forEach((word) => expect(shown).toContain(word));
  });

  it('กด 15 ครั้งเดียว = รับพร้อมบอกเวลา แล้วพาไปช่อง "ทำอยู่" เมื่อช่องใหม่ว่าง', async () => {
    boardReply = board([fresh()]);
    await show(<MerchantBoardScreen />);
    const cooking = fresh({ order_status: 'preparing', column: 'doing', prep_due_at: iso(15), rider_call_at: iso(8), allowed_actions: ['ready', 'cancel'], can_extend_prep: true });
    mockPost.mockImplementation(() => {
      boardReply = board([cooking]);
      return Promise.resolve(ok(cooking));
    });
    await press('ใช้เวลาทำ 15 นาที');
    expect(mockPost).toHaveBeenCalledTimes(1);
    expect(mockPost.mock.calls[0][0]).toBe('/fresh-market/seller/orders/12/action');
    expect(mockPost.mock.calls[0][1]).toMatchObject({ action: 'accept', prep_minutes: 15 });
    expect(mockStopAlarm).toHaveBeenCalledWith('fresh-market', 12);
    expect(selectedTab()).toBe('ทำอยู่ 1 ออเดอร์');
    expect(text()).toContain('เหลือ 15 นาที');
    expect(text()).toContain('ระบบจะเรียกไรเดอร์ให้ตอน 12:08 น.');
  });

  it('เน็ตหลุดตอนกดรับ → การ์ดบอกว่ารอส่ง เสียงเตือนเงียบ ยกเลิกก่อนส่งได้', async () => {
    boardReply = board([fresh()]);
    await show(<MerchantBoardScreen />);
    mockPost.mockResolvedValue(fail(0, 'NETWORK_ERROR'));
    await press('ใช้เวลาทำ 20 นาที');
    expect(getQueuedActions()).toMatchObject([{ kind: 'fm_order', targetId: 12, action: 'accept', payload: { prep_minutes: 20 }, userId: 1 }]);
    expect(mockStopAlarm).toHaveBeenCalledWith('fresh-market', 12);
    expect(text()).toContain('รอเน็ตกลับมา แล้วแอปส่งให้เอง');
    expect(find('ใช้เวลาทำ 15 นาที')).toBeUndefined();
    expect(alertSpy).not.toHaveBeenCalled();
    await press('ไม่ส่งแล้ว');
    expect(getQueuedActions()).toHaveLength(0);
    expect(find('ใช้เวลาทำ 15 นาที')).toBeTruthy();
  });

  it('server ปฏิเสธ = บอกทันที ไม่เข้าคิว', async () => {
    boardReply = board([fresh()]);
    await show(<MerchantBoardScreen />);
    mockPost.mockResolvedValue(fail(409, 'INVALID_TRANSITION', 'ลูกค้ายกเลิกแล้ว'));
    await press('ใช้เวลาทำ 10 นาที');
    expect(alertSpy.mock.calls[0]).toEqual(['ทำรายการไม่สำเร็จ', 'ลูกค้ายกเลิกแล้ว']);
    expect(getQueuedActions()).toHaveLength(0);
  });

  it('ร้าน e-commerce: ยืนยันรับในกระดาน · เรียกไรเดอร์เปิดหน้าออเดอร์ที่ขั้นนั้น', async () => {
    boardReply = board(null, [online()]);
    await show(<MerchantBoardScreen />);
    mockPost.mockImplementation(() => {
      boardReply = board(null, [online({ column: 'doing', allowed_actions: ['request_rider', 'cancel'] })]);
      return Promise.resolve(ok({}));
    });
    await press('ยืนยันรับออเดอร์');
    expect(mockPost.mock.calls[0]).toEqual([expect.stringContaining('/34'), expect.objectContaining({ action: 'confirm' })]);
    expect(selectedTab()).toBe('ทำอยู่ 1 ออเดอร์');
    await press('ของพร้อม เรียกไรเดอร์');
    expect(mockRouter.push).toHaveBeenCalledWith('/merchant/order/34?open=rider');
    expect(mockPost).toHaveBeenCalledTimes(1);
  });

  it('เปิดจากลิงก์ = ไปช่องของออเดอร์นั้น · ออเดอร์ใหม่เข้า = โหลดทันที', async () => {
    boardReply = board([fresh(), fresh({ id: 13, column: 'ready', order_status: 'ready', allowed_actions: [] })]);
    mockParams.value = { focus: 'fresh-market-13' };
    await show(<MerchantBoardScreen />);
    expect(selectedTab()).toBe('พร้อม 1 ออเดอร์');
    const before = mockGet.mock.calls.length;
    await act(async () => mockListeners.forEach((cb) => cb({ request: { content: { data: { type: 'fresh_market_order' } } } })));
    await flush();
    expect(mockGet.mock.calls.length).toBe(before + 1);
  });

  it('โหลดรอบหลังไม่ผ่าน = คงออเดอร์ไว้และบอกเวลาของข้อมูล', async () => {
    await show(<MerchantBoardScreen />);
    boardReply = fail(0, 'NETWORK_ERROR');
    await flush(15_000);
    expect(text()).toContain('กำลังแสดงข้อมูลเมื่อ 12:00 น.');
    expect(text()).toContain('กะเพราไก่');
  });

  it('ร้านตลาดไทยพร้อมปิดอยู่ = บอก · ไม่มีร้าน / server รุ่นเก่า = มีทางไปต่อ', async () => {
    boardReply = board([], null, false);
    await show(<MerchantBoardScreen />);
    expect(text()).toContain('ร้านตลาดไทยพร้อมปิดอยู่');
    await act(async () => tree?.unmount());

    boardReply = fail(403, 'NOT_A_SELLER');
    await show(<MerchantBoardScreen />);
    expect(text()).toContain('ยังไม่มีร้าน');
    await act(async () => tree?.unmount());

    boardReply = fail(404, 'NOT_FOUND');
    await show(<MerchantBoardScreen />);
    await press('ออเดอร์ร้าน e-commerce');
    expect(mockRouter.replace).toHaveBeenCalledWith('/merchant/orders');
  });

  it('ตัวช่วยย่อย', () => {
    expect(shortOrderNo('FM-20261225-4821')).toBe('#4821');
    expect(shortOrderNo('#7')).toBe('#7');
    expect(nextShopAction(['cancel', 'ship', 'request_rider'] as any)).toBe('request_rider');
    expect(nextShopAction(['cancel'] as any)).toBeNull();
    expect(firstColumnWithWork([])).toBe('new');
  });
});

describe('ปุ่มรับบนแจ้งเตือนของร้าน', () => {
  const freshData = { type: 'fresh_market_order', role: 'seller', order_id: 12, voice: 'seller_new_order' };

  it('ตลาดไทยพร้อม: เปิดหน้าออเดอร์แล้วรับ 15 นาทีให้ครั้งเดียว', async () => {
    mockParams.value = { focus: '12' };
    rememberNotificationAction('accept', freshData);
    mockPost.mockResolvedValue(ok(fresh({ order_status: 'preparing', allowed_actions: ['ready'], prep_due_at: iso(15) })));
    await show(<TaladsodSellerOrdersScreen />);
    await flush(30_000);
    expect(mockPost).toHaveBeenCalledTimes(1);
    expect(mockPost.mock.calls[0][1]).toMatchObject({ action: 'accept', prep_minutes: 15 });
  });

  it('แตะตัวแจ้งเตือนเฉยๆ / เปิดจากลิงก์ = ไม่รับให้', async () => {
    mockParams.value = { focus: '12' };
    rememberNotificationAction('expo.modules.notifications.actions.DEFAULT', freshData);
    await show(<TaladsodSellerOrdersScreen />);
    expect(mockPost).not.toHaveBeenCalled();
  });

  it('เครื่องอื่นรับไปแล้ว = ไม่ส่งซ้ำ บอกให้รู้', async () => {
    mockParams.value = { focus: '12' };
    orderReply = ok(fresh({ order_status: 'preparing', allowed_actions: ['ready'] }));
    rememberNotificationAction('accept', freshData);
    await show(<TaladsodSellerOrdersScreen />);
    expect(mockPost).not.toHaveBeenCalled();
    expect(text()).toContain('ออเดอร์นี้ถูกจัดการไปแล้ว');
  });

  it('เน็ตหลุด โหลดออเดอร์ไม่ได้ = เข้าคิวส่งเอง', async () => {
    mockParams.value = { focus: '12' };
    orderReply = fail(0, 'NETWORK_ERROR');
    rememberNotificationAction('accept', freshData);
    await show(<TaladsodSellerOrdersScreen />);
    expect(getQueuedActions()).toMatchObject([{ kind: 'fm_order', targetId: 12, action: 'accept', payload: { prep_minutes: 15 } }]);
    expect(mockStopAlarm).toHaveBeenCalledWith('fresh-market', 12);
  });

  it('ร้าน e-commerce: ยืนยันรับให้ครั้งเดียว', async () => {
    mockParams.value = { id: '34' };
    const detail = (allowed: string[]) =>
      ok({ order: { ...online(), status_label: 'รอยืนยัน', note: null }, customer: { name: 'ก' }, shipping: null, items: [], totals: {}, rider: null, tracking: {}, tracking_history: [], allowed_actions: allowed });
    orderReply = detail(['confirm', 'cancel']);
    mockPost.mockResolvedValue(detail(['ship']));
    rememberNotificationAction('accept', { type: 'shop_order', role: 'seller', order_id: 34, voice: 'seller_new_order' });
    await show(<MerchantOrderScreen />);
    await flush(1000);
    expect(mockPost.mock.calls.map((c) => c[1].action)).toEqual(['confirm']);
  });
});
