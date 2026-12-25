/**
 * แผ่นเลือกเหตุผล + หน้าเรื่องที่แอดมินตรวจ + ทางเข้าในหน้าร้าน
 *
 * รัน: npx jest components/merchant/__tests__/orderCases.test.tsx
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
    usePathname: () => '/merchant/order-cases',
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
  // cartStore ติดตามการเปลี่ยนบัญชีตอน import
  useAuthStore: Object.assign((sel?: (s: typeof mockAuth) => unknown) => (sel ? sel(mockAuth) : mockAuth), {
    subscribe: () => () => undefined,
    getState: () => mockAuth,
  }),
}));
jest.mock('@/services/notifications', () => ({ addNotificationReceivedListener: () => ({ remove: () => undefined }) }));
jest.mock('@/services/api', () => {
  const api = { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } };
  return { __esModule: true, default: api, apiClient: api };
});

const mockApi = {
  getOrderCases: jest.fn<(q?: unknown) => Promise<unknown>>(),
  giveOrderCaseReason: jest.fn<(id: number, p: unknown) => Promise<unknown>>(),
  getDeclineCatalogue: jest.fn<() => Promise<unknown>>(),
};
jest.mock('@/services/api/orderCasesApi', () => ({
  ...(jest.requireActual('@/services/api/orderCasesApi') as object),
  getOrderCases: (q?: unknown) => mockApi.getOrderCases(q),
  giveOrderCaseReason: (id: number, p: unknown) => mockApi.giveOrderCaseReason(id, p),
  getDeclineCatalogue: () => mockApi.getDeclineCatalogue(),
}));

import MerchantOrderCasesScreen from '@/app/merchant/order-cases';
import { DeclineReasonSheet, type DeclineReasonSheetProps } from '../DeclineReasonSheet';
import { OrderCaseLink, OrderCasesEntry } from '../OrderCaseKit';
import { FALLBACK_DECLINE_CATALOGUE, normalizeOrderCases, type OrderCase } from '@/services/api/orderCasesApi';

const RAW = {
  id: 12,
  source: 'shop',
  order_id: 88,
  order_number: 'ORD-88',
  shop_name: 'ร้านป้าแดง',
  kind: 'not_accepted',
  kind_label: 'ไม่กดรับออเดอร์',
  status: 'waiting_reason',
  status_label: 'รอร้านชี้แจง',
  message: 'กรุณาเขียนเหตุผลภายใน 24/12/2026 20:19 น. แล้วแอดมินจะพิจารณา',
  amount: 250,
  waited_minutes: 65,
  can_give_reason: true,
  reason_deadline_at: '2026-12-24T20:19:13+07:00',
  created_at: '2026-12-23T20:19:13+07:00',
};
const listOf = (rows: object[], count: number, last = 1, current = 1) => ({
  success: true,
  status: 200,
  message: '',
  data: normalizeOrderCases({ cases: rows, needs_reason_count: count }, { current_page: current, last_page: last, per_page: 20, total: rows.length }),
});
const failure = (status: number, code: string, message: string) => ({ success: false, status, code, message });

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
/** ปุ่มจากป้ายที่อ่านด้วยเสียง (host element เท่านั้น) */
const byLabel = (r: TestRenderer.ReactTestRenderer, label: string) =>
  r.root.findAll((n) => n.props.accessibilityLabel === label && typeof n.props.onPress === 'function')[0];
const press = async (r: TestRenderer.ReactTestRenderer, label: string) => {
  const node = byLabel(r, label);
  if (!node) throw new Error(`ไม่พบปุ่ม ${label}`);
  await act(async () => {
    await node.props.onPress({ stopPropagation: () => undefined });
  });
};
const input = (r: TestRenderer.ReactTestRenderer) => r.root.findAll((n) => typeof n.props.onChangeText === 'function')[0];
const type = async (r: TestRenderer.ReactTestRenderer, value: string) => {
  await act(async () => {
    input(r).props.onChangeText(value);
  });
};

let alertSpy: ReturnType<typeof jest.spyOn>;
beforeEach(() => {
  mockParams.value = {};
  mockPush.mockReset();
  mockApi.getOrderCases.mockReset();
  mockApi.giveOrderCaseReason.mockReset();
  mockApi.getDeclineCatalogue.mockReset();
  mockApi.getDeclineCatalogue.mockResolvedValue(FALLBACK_DECLINE_CATALOGUE);
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
});
afterEach(async () => {
  await act(async () => {
    tree?.unmount();
  });
  tree = null;
  alertSpy.mockRestore();
});

describe('DeclineReasonSheet', () => {
  const sheet = (over: Partial<DeclineReasonSheetProps> = {}) => (
    <DeclineReasonSheet
      visible
      targetKey={1}
      title="ยกเลิกออเดอร์"
      submitLabel="ยืนยันยกเลิก"
      onSubmit={async () => null}
      onClose={() => undefined}
      {...over}
    />
  );

  it('แสดงคำเตือนเฉพาะออเดอร์ที่จ่ายแล้ว', async () => {
    const r = await render(sheet({ isPaid: true }));
    expect(texts(r)).toContain(FALLBACK_DECLINE_CATALOGUE.paid_warning);
    await act(async () => r.update(sheet({ isPaid: false })));
    expect(texts(r)).not.toContain(FALLBACK_DECLINE_CATALOGUE.paid_warning);
  });

  it('เลือกข้อเดียวแล้วส่งรหัสกับข้อความ', async () => {
    const onSubmit = jest.fn<DeclineReasonSheetProps['onSubmit']>().mockResolvedValue(null);
    const r = await render(sheet({ onSubmit }));
    await press(r, 'สินค้าหมด');
    await press(r, 'ลูกค้าขอยกเลิก');
    expect(r.root.findAll((n) => n.props.accessibilityState?.checked === true && typeof n.props.onPress === 'function').length).toBeGreaterThan(0);
    await press(r, 'ยืนยันยกเลิก');
    expect(onSubmit).toHaveBeenCalledTimes(1);
    expect(onSubmit).toHaveBeenCalledWith({ reason_code: 'customer_asked', reason: 'ลูกค้าขอยกเลิก' });
  });

  it('เหตุผลอื่นที่สั้นเกินไปส่งไม่ได้', async () => {
    const onSubmit = jest.fn<DeclineReasonSheetProps['onSubmit']>().mockResolvedValue(null);
    const r = await render(sheet({ onSubmit }));
    await press(r, 'เหตุผลอื่น');
    await type(r, 'ปวด');
    expect(texts(r)).toContain('กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร');
    await press(r, 'ยืนยันยกเลิก');
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it('ส่งไม่สำเร็จ: ข้อความของ server ขึ้น ของที่พิมพ์ไม่หาย และส่งใหม่ได้', async () => {
    const onSubmit = jest
      .fn<DeclineReasonSheetProps['onSubmit']>()
      .mockResolvedValueOnce('ไม่มีอินเทอร์เน็ต')
      .mockRejectedValueOnce(new Error('boom'))
      .mockResolvedValueOnce(null);
    const r = await render(sheet({ onSubmit }));
    await press(r, 'เหตุผลอื่น');
    await type(r, 'ไฟฟ้าดับทั้งซอย');
    await press(r, 'ยืนยันยกเลิก');
    expect(texts(r)).toContain('ไม่มีอินเทอร์เน็ต');
    expect(input(r).props.value).toBe('ไฟฟ้าดับทั้งซอย');
    await press(r, 'ยืนยันยกเลิก');
    expect(texts(r)).toContain('ส่งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
    expect(texts(r)).not.toContain('boom');
    await press(r, 'ยืนยันยกเลิก');
    expect(onSubmit).toHaveBeenCalledTimes(3);
    // สำเร็จแล้วล้างของที่กรอก
    expect(input(r)).toBeUndefined();
  });

  it('แตะส่งซ้ำระหว่างรอ = ส่งครั้งเดียว และเปลี่ยนตัวเลือกไม่ได้', async () => {
    let finish: (v: string | null) => void = () => undefined;
    const onSubmit = jest.fn<DeclineReasonSheetProps['onSubmit']>().mockImplementation(
      () =>
        new Promise((resolve) => {
          finish = resolve;
        })
    );
    const r = await render(sheet({ onSubmit }));
    await press(r, 'สินค้าหมด');
    const submit = byLabel(r, 'ยืนยันยกเลิก');
    await act(async () => {
      submit.props.onPress();
      submit.props.onPress();
    });
    expect(onSubmit).toHaveBeenCalledTimes(1);
    await act(async () => byLabel(r, 'ลูกค้าขอยกเลิก').props.onPress());
    await act(async () => finish('ล้มเหลว'));
    await press(r, 'ยืนยันยกเลิก');
    expect(onSubmit.mock.calls[1][0].reason_code).toBe('out_of_stock');
    await act(async () => finish(null));
  });

  it('เปิดให้ออเดอร์อื่น = เริ่มใหม่ · เปิดใบเดิมซ้ำ = ของเดิมยังอยู่', async () => {
    const r = await render(sheet());
    await press(r, 'เหตุผลอื่น');
    await type(r, 'ไฟฟ้าดับทั้งซอย');
    await act(async () => r.update(sheet({ visible: false, targetKey: null })));
    await act(async () => r.update(sheet({ visible: true, targetKey: 1 })));
    expect(input(r).props.value).toBe('ไฟฟ้าดับทั้งซอย');
    await act(async () => r.update(sheet({ visible: true, targetKey: 2 })));
    expect(input(r)).toBeUndefined();
  });

  it('ออกจากหน้าก่อนโหลดหรือส่งเสร็จ ไม่ล้ม', async () => {
    let finish: (v: string | null) => void = () => undefined;
    const errorSpy = jest.spyOn(console, 'error').mockImplementation(() => undefined);
    const r = await render(
      sheet({
        onSubmit: () =>
          new Promise((resolve) => {
            finish = resolve;
          }),
      })
    );
    await press(r, 'สินค้าหมด');
    await act(async () => {
      byLabel(r, 'ยืนยันยกเลิก').props.onPress();
    });
    await act(async () => r.unmount());
    tree = null;
    errorSpy.mockClear();
    await act(async () => finish('ล้มเหลว'));
    expect(errorSpy).not.toHaveBeenCalled();
    errorSpy.mockRestore();
  });
});

describe('หน้าเรื่องที่แอดมินตรวจ', () => {
  it('แสดงเรื่อง สถานะ ข้อความ และปุ่มแจ้งเหตุผล', async () => {
    mockApi.getOrderCases.mockResolvedValue(listOf([RAW], 1));
    const r = await render(<MerchantOrderCasesScreen />);
    const t = texts(r);
    for (const s of ['ไม่กดรับออเดอร์', 'รอร้านชี้แจง', 'ORD-88', 'ร้านป้าแดง · ร้าน e-commerce', 'ลูกค้ารอ 1 ชม. 5 นาที', RAW.message]) {
      expect(t).toContain(s);
    }
    expect(t).not.toMatch(/undefined|NaN|null/);
    expect(mockApi.getOrderCases).toHaveBeenCalledTimes(1);
    await press(r, 'ดูออเดอร์');
    await press(r, 'ดูออเดอร์');
    expect(mockPush.mock.calls).toEqual([['/merchant/order/88']]);
  });

  it('เรื่องที่ตัดสินแล้ว: ผล ข้อความจากแอดมิน และไม่มีปุ่มแจ้งเหตุผล', async () => {
    mockApi.getOrderCases.mockResolvedValue(
      listOf(
        [
          {
            ...RAW,
            status: 'penalized',
            status_label: 'ลดดาวแล้ว',
            message: 'เหตุผลไม่สมควร นับเป็นรีวิว 2 ดาว 1 รายการ คะแนนเฉลี่ยและอันดับร้านในรายการร้านลดลง',
            can_give_reason: false,
            reason: 'สินค้าหมด',
            penalty_stars: 2,
            admin_note: 'ควรปิดสินค้าที่หมดก่อน',
            resolved_at: '2026-12-24T10:00:00+07:00',
          },
        ],
        0
      )
    );
    const r = await render(<MerchantOrderCasesScreen />);
    expect(texts(r)).toContain('นับเป็นรีวิว 2 ดาว 1 รายการ');
    expect(texts(r)).toContain('ควรปิดสินค้าที่หมดก่อน');
    expect(byLabel(r, 'แจ้งเหตุผล')).toBeUndefined();
  });

  it('เปลี่ยนตัวกรอง → ขอรายการใหม่', async () => {
    mockApi.getOrderCases.mockResolvedValue(listOf([RAW], 1));
    const r = await render(<MerchantOrderCasesScreen />);
    await press(r, 'มีผลแล้ว');
    expect(mockApi.getOrderCases).toHaveBeenLastCalledWith({ filter: 'decided', page: 1, per_page: 20 });
  });

  it('เปิดจากแจ้งเตือน = เฉพาะเรื่องของออเดอร์นั้น แล้วกดดูทั้งหมดได้', async () => {
    mockParams.value = { source: 'fresh-market', order_id: '5', case: '12' };
    mockApi.getOrderCases.mockResolvedValue(listOf([{ ...RAW, source: 'fresh-market', order_id: 5 }], 1));
    const r = await render(<MerchantOrderCasesScreen />);
    expect(mockApi.getOrderCases).toHaveBeenLastCalledWith({ source: 'fresh-market', order_id: 5, page: 1, per_page: 20 });
    await press(r, 'ดูทุกเรื่องของร้าน');
    expect(mockApi.getOrderCases).toHaveBeenLastCalledWith({ filter: 'all', page: 1, per_page: 20 });
  });

  it('แจ้งเตือนเดียวรวมหลายออเดอร์ → บอกว่ายังมีเรื่องอื่นรอเหตุผล และพาไปดูได้', async () => {
    mockParams.value = { source: 'shop', order_id: '88', case: '12' };
    mockApi.getOrderCases.mockResolvedValue(listOf([RAW], 3));
    const r = await render(<MerchantOrderCasesScreen />);
    expect(texts(r)).toContain('ยังมีอีก 2 เรื่องที่รอเหตุผลจากร้าน');

    // ส่งเหตุผลของใบนี้แล้วโหลดใหม่ไม่ได้ → จำนวนเรื่องอื่นยังถูก
    await press(r, 'แจ้งเหตุผล');
    await press(r, 'สินค้าหมด');
    const done = normalizeOrderCases({ cases: [{ ...RAW, status: 'open', status_label: 'รอแอดมินพิจารณา', can_give_reason: false }] }).cases[0];
    mockApi.giveOrderCaseReason.mockResolvedValue({ success: true, status: 200, message: '', data: done });
    mockApi.getOrderCases.mockResolvedValue(failure(0, 'NETWORK_ERROR', 'ไม่มีอินเทอร์เน็ต'));
    await press(r, 'ส่งเหตุผล');
    expect(texts(r)).toContain('ยังมีอีก 2 เรื่องที่รอเหตุผลจากร้าน');

    await press(r, 'ดูเรื่องที่รอเหตุผลทั้งหมด');
    expect(mockApi.getOrderCases).toHaveBeenLastCalledWith({ filter: 'needs_reason', page: 1, per_page: 20 });
  });

  it('โหลดเรื่องของออเดอร์ที่เลือกไม่ได้ → ไม่เดาจำนวนเรื่องอื่น', async () => {
    mockParams.value = { source: 'shop', order_id: '88', case: '12' };
    mockApi.getOrderCases.mockResolvedValue(failure(0, 'NETWORK_ERROR', 'ไม่มีอินเทอร์เน็ต'));
    const r = await render(<MerchantOrderCasesScreen />);
    expect(texts(r)).toContain('กำลังดูเฉพาะเรื่องของออเดอร์ที่เลือก');
    expect(texts(r)).not.toContain('ยังมีอีก');
  });

  it('โหลดไม่สำเร็จ → ลองใหม่ได้ · server เก่า → ไม่ใช่ข้อผิดพลาด', async () => {
    mockApi.getOrderCases.mockResolvedValueOnce(failure(0, 'NETWORK_ERROR', 'ไม่มีอินเทอร์เน็ต'));
    const r = await render(<MerchantOrderCasesScreen />);
    expect(texts(r)).toContain('ไม่มีอินเทอร์เน็ต');
    mockApi.getOrderCases.mockResolvedValueOnce(failure(404, 'NOT_FOUND', 'ไม่พบข้อมูล'));
    await press(r, 'ลองใหม่');
    expect(texts(r)).toContain('ยังไม่เปิดใช้งาน');
    expect(texts(r)).not.toContain('ไม่พบข้อมูล');
  });

  it('เลื่อนโหลดเพิ่ม: ล้มเหลวแล้วลองใหม่ได้ และไม่ซ้ำรายการเดิม', async () => {
    mockApi.getOrderCases.mockResolvedValueOnce(listOf([RAW], 1, 2, 1));
    const r = await render(<MerchantOrderCasesScreen />);
    const list = () => r.root.findAll((n) => typeof n.props.onEndReached === 'function')[0];
    mockApi.getOrderCases.mockResolvedValueOnce(failure(0, 'NETWORK_ERROR', 'ไม่มีอินเทอร์เน็ต'));
    await act(async () => list().props.onEndReached());
    expect(texts(r)).toContain('ORD-88');
    mockApi.getOrderCases.mockResolvedValueOnce(listOf([RAW, { ...RAW, id: 11, order_id: 77, order_number: 'ORD-77' }], 1, 2, 2));
    await press(r, 'โหลดเพิ่มไม่สำเร็จ ลองใหม่');
    expect(mockApi.getOrderCases).toHaveBeenLastCalledWith({ filter: 'all', page: 2, per_page: 20 });
    expect(list().props.data.map((c: OrderCase) => c.id)).toEqual([12, 11]);
    const calls = mockApi.getOrderCases.mock.calls.length;
    await act(async () => list().props.onEndReached());
    expect(mockApi.getOrderCases.mock.calls.length).toBe(calls);
  });

  it('รายการว่างของแต่ละตัวกรอง', async () => {
    mockApi.getOrderCases.mockResolvedValue(listOf([], 0));
    const r = await render(<MerchantOrderCasesScreen />);
    expect(texts(r)).toContain('ยังไม่มีเรื่องที่แอดมินตรวจ');
    await press(r, 'รอเหตุผล');
    expect(texts(r)).toContain('ไม่มีเรื่องที่รอเหตุผล');
  });

  it('แจ้งเหตุผลสำเร็จ: ปิดฟอร์ม อัปเดตเรื่อง และโหลดใหม่', async () => {
    mockApi.getOrderCases.mockResolvedValue(listOf([RAW], 1));
    const r = await render(<MerchantOrderCasesScreen />);
    await press(r, 'แจ้งเหตุผล');
    expect(texts(r)).toContain('ส่งได้ครั้งเดียว');
    await press(r, 'ออเดอร์เยอะ ทำไม่ทัน');
    const done = { ...RAW, status: 'open', status_label: 'รอแอดมินพิจารณา', can_give_reason: false, reason: 'ออเดอร์เยอะ ทำไม่ทัน' };
    mockApi.getOrderCases.mockResolvedValue(listOf([done], 0));
    mockApi.giveOrderCaseReason.mockResolvedValue({ success: true, status: 200, message: 'ส่งเหตุผลแล้ว แอดมินจะพิจารณา', data: null });
    await press(r, 'ส่งเหตุผล');
    expect(mockApi.giveOrderCaseReason).toHaveBeenCalledWith(12, { reason_code: 'too_busy', reason: 'ออเดอร์เยอะ ทำไม่ทัน' });
    expect(alertSpy).toHaveBeenCalledWith('ส่งเหตุผลแล้ว', 'ส่งเหตุผลแล้ว แอดมินจะพิจารณา');
    expect(byLabel(r, 'แจ้งเหตุผล')).toBeUndefined();
    expect(texts(r)).toContain('รอแอดมินพิจารณา');
  });

  it('422 = ข้อความขึ้นในฟอร์ม · ส่งไปแล้ว (409) = ปิดฟอร์มแล้วโหลดใหม่', async () => {
    mockApi.getOrderCases.mockResolvedValue(listOf([RAW], 1));
    const r = await render(<MerchantOrderCasesScreen />);
    await press(r, 'แจ้งเหตุผล');
    await press(r, 'สินค้าหมด');
    mockApi.giveOrderCaseReason.mockResolvedValueOnce(failure(422, 'VALIDATION_ERROR', 'เหตุผลที่เลือกไม่ถูกต้อง กรุณาเลือกใหม่'));
    await press(r, 'ส่งเหตุผล');
    expect(texts(r)).toContain('เหตุผลที่เลือกไม่ถูกต้อง กรุณาเลือกใหม่');
    expect(alertSpy).not.toHaveBeenCalled();

    mockApi.giveOrderCaseReason.mockResolvedValueOnce(failure(409, 'REASON_ALREADY_GIVEN', 'ร้านส่งเหตุผลไปแล้ว'));
    const before = mockApi.getOrderCases.mock.calls.length;
    await press(r, 'ส่งเหตุผล');
    expect(alertSpy).toHaveBeenCalledTimes(1);
    expect(mockApi.getOrderCases.mock.calls.length).toBe(before + 1);
    expect(byLabel(r, 'ส่งเหตุผล')).toBeUndefined();
  });
});

describe('ทางเข้าในหน้าร้านและในออเดอร์', () => {
  it('มีเรื่องรอเหตุผล → แสดงจำนวน · ไม่มี → ยังเข้าได้ · server เก่าหรือเน็ตหลุด → ซ่อน', async () => {
    mockApi.getOrderCases.mockResolvedValueOnce(listOf([RAW], 120));
    let r = await render(<OrderCasesEntry />);
    expect(texts(r)).toContain('รอเหตุผลจากร้าน 120 เรื่อง');
    expect(texts(r)).toContain('99+');
    await press(r, 'เรื่องที่แอดมินตรวจ รอเหตุผลจากร้าน 120 เรื่อง');
    expect(mockPush).toHaveBeenCalledWith('/merchant/order-cases');

    mockApi.getOrderCases.mockResolvedValueOnce(listOf([], 0));
    r = await render(<OrderCasesEntry />);
    expect(texts(r)).toContain('ผลพิจารณา');

    for (const f of [failure(404, 'NOT_FOUND', 'x'), failure(0, 'NETWORK_ERROR', 'x')]) {
      mockApi.getOrderCases.mockResolvedValueOnce(f);
      r = await render(<OrderCasesEntry />);
      expect(r.toJSON()).toBeNull();
    }
  });

  it('ลิงก์ในออเดอร์', async () => {
    const item = normalizeOrderCases({ cases: [RAW] }).cases[0] as OrderCase;
    let r = await render(<OrderCaseLink item={item} />);
    await press(r, 'แอดมินรอเหตุผลจากร้าน แตะเพื่อชี้แจง');
    expect(mockPush).toHaveBeenCalledWith('/merchant/order-cases?source=shop&order_id=88&case=12');
    r = await render(<OrderCaseLink item={{ ...item, can_give_reason: false, status_label: 'เหตุผลสมควร' }} />);
    expect(texts(r)).toContain('เรื่องที่แอดมินตรวจ: เหตุผลสมควร');
    r = await render(<OrderCaseLink item={null} />);
    expect(r.toJSON()).toBeNull();
  });
});
