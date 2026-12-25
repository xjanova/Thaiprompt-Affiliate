/**
 * เหตุผลที่ร้านปฏิเสธออเดอร์ + เรื่องที่แอดมินตรวจ — แปลงข้อมูลและสิ่งที่ส่งให้ server
 *
 * รัน: npx jest services/api/__tests__/orderCasesApi.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async () => null),
  setItemAsync: jest.fn(async () => undefined),
  deleteItemAsync: jest.fn(async () => undefined),
}));

import { apiClient } from '../client';
import {
  FALLBACK_DECLINE_CATALOGUE,
  buildDeclinePayload,
  declineSelectionError,
  formatWaited,
  getDeclineCatalogue,
  getOrderCases,
  giveOrderCaseReason,
  indexCasesByOrder,
  isOrderCasesUnsupported,
  isStaleOrderCase,
  normalizeDeclineCatalogue,
  normalizeOrderCase,
  normalizeOrderCases,
  orderCaseMessage,
  orderCaseTone,
  orderCasesPath,
  orderPathOfCase,
  peekDeclineCatalogue,
  reasonLength,
  resetDeclineCatalogue,
  type OrderCase,
} from '../orderCasesApi';
import { sellerOrderAction } from '../merchantApi';
import { fmSellerOrderAction } from '../taladsodSellerApi';
import { routeForNotification } from '@/utils/notificationRouting';

const request = jest.spyOn(apiClient, 'request') as unknown as jest.Mock<(config: any) => Promise<any>>;
const ok = (body: unknown) => Promise.resolve({ status: 200, data: body });
const fail = (status: number, body: unknown) =>
  Promise.reject({ isAxiosError: true, message: 'x', config: {}, response: { status, data: body, headers: {} } });

const CASE = {
  id: 12,
  source: 'shop',
  order_id: 88,
  order_number: 'ORD-1',
  shop_name: 'ร้านป้าแดง',
  kind: 'declined',
  kind_label: 'ปฏิเสธออเดอร์',
  status: 'open',
  status_label: 'รอแอดมินพิจารณา',
  message: 'แอดมินกำลังพิจารณาเหตุผลของร้าน',
  amount: 250,
  waited_minutes: 65,
  reason_code: 'out_of_stock',
  reason: 'สินค้าหมด',
  can_give_reason: false,
  reason_deadline_at: null,
  penalty_stars: null,
  admin_note: null,
  resolved_at: null,
  created_at: '2026-12-23T20:19:13+07:00',
};
const makeCase = (over: Record<string, unknown> = {}): OrderCase => normalizeOrderCase({ ...CASE, ...over }) as OrderCase;

beforeEach(() => {
  request.mockReset();
  resetDeclineCatalogue();
});

describe('ตัวเลือกเหตุผล', () => {
  it('รับรายการจาก server และทนค่าที่ผิดรูป', () => {
    const c = normalizeDeclineCatalogue({
      reasons: [
        { code: 'out_of_stock', label: 'สินค้าหมดแล้ว', needs_text: false },
        { code: 'out_of_stock', label: 'ซ้ำ', needs_text: false },
        { code: 'technical' },
        { code: 'brand_new' },
        { label: 'ไม่มีรหัส' },
        null,
        { code: 'other', label: 'เหตุผลอื่น', needs_text: '1' },
      ],
      min_text: '7',
      max_text: 300.0,
      paid_warning: 'คำเตือนใหม่',
    });
    expect(c.reasons).toEqual([
      { code: 'out_of_stock', label: 'สินค้าหมดแล้ว', needs_text: false },
      { code: 'technical', label: 'ระบบหรืออุปกรณ์ขัดข้อง', needs_text: false },
      { code: 'other', label: 'เหตุผลอื่น', needs_text: true },
    ]);
    expect([c.min_text, c.max_text, c.paid_warning, c.legacy]).toEqual([7, 300, 'คำเตือนใหม่', false]);
  });

  it('ข้อมูลว่างหรือเสีย → ตัวเลือกสำรองครบ 9 ข้อ', () => {
    for (const raw of [null, undefined, 'x', [], {}, { reasons: 'x', min_text: 'abc', max_text: -1 }]) {
      const c = normalizeDeclineCatalogue(raw);
      expect(c.reasons).toHaveLength(9);
      expect([c.min_text, c.max_text]).toEqual([5, 500]);
      expect(c.paid_warning).toBe(FALLBACK_DECLINE_CATALOGUE.paid_warning);
    }
  });

  it('จำเฉพาะตอนสำเร็จ · เรียกพร้อมกันยิงครั้งเดียว · ล้มเหลวแล้วลองใหม่ได้', async () => {
    request.mockImplementationOnce(() => fail(500, {}));
    expect((await getDeclineCatalogue()).legacy).toBe(false);
    expect(peekDeclineCatalogue()).toBe(FALLBACK_DECLINE_CATALOGUE);

    request.mockImplementation(() =>
      ok({ success: true, data: { reasons: [{ code: 'other', label: 'เหตุผลอื่น', needs_text: true }], min_text: 5, max_text: 500 } })
    );
    const [a, b] = await Promise.all([getDeclineCatalogue(), getDeclineCatalogue()]);
    expect(a).toBe(b);
    await getDeclineCatalogue();
    expect(request).toHaveBeenCalledTimes(2);
    expect(peekDeclineCatalogue().reasons).toHaveLength(1);
  });

  it('server เก่า (404) → ตัวเลือกสำรองแบบ legacy', async () => {
    request.mockImplementation(() => fail(404, { message: 'Not Found' }));
    const c = await getDeclineCatalogue();
    expect(c.legacy).toBe(true);
    expect(c.reasons).toHaveLength(9);
  });
});

describe('ประกอบเหตุผลก่อนส่ง', () => {
  const c = FALLBACK_DECLINE_CATALOGUE;

  it('ไม่พิมพ์เพิ่ม → ส่งชื่อเหตุผล (ยาวพอสำหรับ server ทั้งสองรุ่น)', () => {
    expect(buildDeclinePayload({ code: 'out_of_stock', text: '  ' }, c)).toEqual({ reason_code: 'out_of_stock', reason: 'สินค้าหมด' });
    for (const r of c.reasons) expect(reasonLength(r.label)).toBeGreaterThanOrEqual(c.min_text);
  });

  it('พิมพ์เพิ่ม → server ใหม่ได้ข้อความล้วน · server เก่าได้ชื่อเหตุผลนำหน้า', () => {
    const selection = { code: 'out_of_stock', text: ' ของเข้า\u200B  พรุ่งนี้ ' };
    expect(buildDeclinePayload(selection, c)?.reason).toBe('ของเข้า พรุ่งนี้');
    expect(buildDeclinePayload(selection, { ...c, legacy: true })?.reason).toBe('สินค้าหมด - ของเข้า พรุ่งนี้');
  });

  it('เหตุผลอื่นต้องพิมพ์ ตามความยาวที่ server กำหนด', () => {
    const err = (text: string) => declineSelectionError({ code: 'other', text }, c);
    expect(err('')).toBe('กรุณาพิมพ์เหตุผล');
    expect(err('ปวด')).toBe('กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร');
    expect(err('อื่น ๆ')).toMatch(/กรุณาพิมพ์เหตุผล/);
    expect(err('ไฟฟ้าดับทั้งซอย')).toBeNull();
    expect(err('ก'.repeat(501))).toBe('พิมพ์ได้ไม่เกิน 500 ตัวอักษร');
    expect(buildDeclinePayload({ code: 'other', text: 'ปวด' }, c)).toBeNull();
    expect(buildDeclinePayload({ code: 'other', text: 'ไฟฟ้าดับทั้งซอย' }, { ...c, legacy: true })).toEqual({
      reason_code: 'other',
      reason: 'ไฟฟ้าดับทั้งซอย',
    });
  });

  it('ยังไม่เลือก หรือรหัสไม่มีในรายการ', () => {
    expect(declineSelectionError({ code: null, text: '' }, c)).toBe('กรุณาเลือกเหตุผล');
    expect(buildDeclinePayload({ code: 'gone', text: 'ข้อความ' }, c)).toBeNull();
  });

  it('server เก่า: ชื่อเหตุผลรวมข้อความยาวต้องไม่เกินเพดาน', () => {
    const reason = buildDeclinePayload({ code: 'out_of_stock', text: 'ก'.repeat(500) }, { ...c, legacy: true })?.reason ?? '';
    expect(Array.from(reason)).toHaveLength(500);
  });
});

describe('ยกเลิกออเดอร์ส่งทั้งรหัสและข้อความ', () => {
  it('ร้าน e-commerce และตลาดไทยพร้อม', async () => {
    request.mockImplementation(() => ok({ success: true, data: { id: 5 } }));
    await sellerOrderAction(5, { action: 'cancel', reason_code: 'too_busy', reason: 'ออเดอร์เยอะ ทำไม่ทัน' });
    await fmSellerOrderAction(6, 'cancel', 'สินค้าหมด', undefined, 'out_of_stock');
    await fmSellerOrderAction(6, 'accept');
    expect(request.mock.calls.map(([r]) => [r.url, r.data])).toEqual([
      ['/seller/orders/5/action', { action: 'cancel', reason_code: 'too_busy', reason: 'ออเดอร์เยอะ ทำไม่ทัน' }],
      ['/fresh-market/seller/orders/6/action', { action: 'cancel', reason: 'สินค้าหมด', reason_code: 'out_of_stock' }],
      ['/fresh-market/seller/orders/6/action', { action: 'accept' }],
    ]);
  });
});

describe('เรื่องที่แอดมินตรวจ', () => {
  it('แปลงตัวเลขที่มาเป็นข้อความ และช่องที่หายไป', () => {
    const c = makeCase({ id: '12', order_id: '88', amount: '250.50', waited_minutes: '65', can_give_reason: 1, penalty_stars: '2' });
    expect([c.id, c.order_id, c.amount, c.waited_minutes, c.can_give_reason, c.penalty_stars]).toEqual([12, 88, 250.5, 65, true, 2]);

    const bare = normalizeOrderCase({ id: 3 }) as OrderCase;
    expect(bare).toMatchObject({
      source: null,
      order_id: 0,
      order_number: '',
      kind_label: 'เรื่องของออเดอร์',
      status_label: 'กำลังดำเนินการ',
      amount: null,
      waited_minutes: null,
      reason: '',
      can_give_reason: false,
      penalty_stars: null,
    });
    expect(JSON.stringify(bare)).not.toMatch(/undefined|NaN/);
    expect(orderPathOfCase(bare)).toBeNull();
    expect(orderCasesPath(bare)).toBe('/merchant/order-cases');
    expect(normalizeOrderCase({ order_id: 5 })).toBeNull();
    expect(normalizeOrderCase('x')).toBeNull();
  });

  it('ป้ายสำรองเมื่อ server ไม่ส่งป้ายภาษาไทย', () => {
    const c = makeCase({ kind: 'not_accepted', kind_label: null, status: 'waiting_reason', status_label: undefined, message: undefined });
    expect([c.kind_label, c.status_label]).toEqual(['ไม่กดรับออเดอร์', 'รอร้านชี้แจง']);
    expect(orderCaseMessage(c)).toBe('กรุณาแจ้งเหตุผล แล้วแอดมินจะพิจารณา');
    expect(orderCaseTone('penalized')).toBe('danger');
    expect(orderCaseTone('unknown_status')).toBe('neutral');
  });

  it('ผลลดดาว = นับเป็นรีวิวเพิ่ม 1 รายการ ไม่ใช่จำนวนดาวที่หัก', () => {
    expect(orderCaseMessage(makeCase({ status: 'penalized', penalty_stars: 1, message: null }))).toBe(
      'เหตุผลไม่สมควร นับเป็นรีวิว 1 ดาว 1 รายการ คะแนนเฉลี่ยของร้านลดลง'
    );
    expect(orderCaseMessage(makeCase({ status: 'penalized', message: null }))).not.toMatch(/null/);
  });

  it('รายการว่างหรือเสีย ไม่ล้ม', () => {
    expect(normalizeOrderCases(null)).toEqual({
      cases: [],
      needs_reason_count: 0,
      pagination: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    });
    expect(normalizeOrderCases({ cases: [CASE, { id: 0 }, null], needs_reason_count: '3' }).cases).toHaveLength(1);
  });

  it('อ่าน pagination ที่อยู่นอก data และส่ง order_id คู่กับ source เท่านั้น', async () => {
    request.mockImplementation(() =>
      ok({ success: true, data: { cases: [CASE], needs_reason_count: 1 }, pagination: { current_page: 2, last_page: 4, per_page: 20, total: 70 } })
    );
    const res = await getOrderCases({ filter: 'needs_reason', page: 2, per_page: 20 });
    expect(res.success && res.data.pagination).toEqual({ current_page: 2, last_page: 4, per_page: 20, total: 70 });
    await getOrderCases({ filter: 'all', source: 'shop', order_id: 88 });
    await getOrderCases({ order_id: 88 });
    expect(request.mock.calls.map(([r]) => r.params)).toEqual([
      { filter: 'needs_reason', page: 2, per_page: 20 },
      { source: 'shop', order_id: 88 },
      {},
    ]);
  });

  it('server เก่า (404) ต่างจากไม่พบเรื่อง', async () => {
    request.mockImplementationOnce(() => fail(404, { message: 'The route could not be found.' }));
    const old = await getOrderCases();
    expect(!old.success && isOrderCasesUnsupported(old)).toBe(true);

    request.mockImplementationOnce(() => fail(404, { success: false, code: 'CASE_NOT_FOUND', message: 'ไม่พบเรื่องนี้' }));
    const gone = await giveOrderCaseReason(9, { reason_code: 'other', reason: 'ไฟฟ้าดับ' });
    expect(!gone.success && [isOrderCasesUnsupported(gone), isStaleOrderCase(gone), gone.message]).toEqual([false, true, 'ไม่พบเรื่องนี้']);
  });

  it('ส่งเหตุผล: ข้อความ 422 จาก server ถึงหน้าจอ · ส่งซ้ำ = เรื่องเปลี่ยนแล้ว', async () => {
    const payload = { reason_code: 'other', reason: 'ไฟฟ้าดับ' };
    request.mockImplementationOnce(() =>
      fail(422, { success: false, code: 'VALIDATION_ERROR', message: 'กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร' })
    );
    const invalid = await giveOrderCaseReason(12, payload);
    expect(!invalid.success && [invalid.message, isStaleOrderCase(invalid)]).toEqual(['กรุณาพิมพ์เหตุผลอย่างน้อย 5 ตัวอักษร', false]);

    request.mockImplementationOnce(() => fail(409, { success: false, code: 'REASON_ALREADY_GIVEN', message: 'ส่งเหตุผลไปแล้ว' }));
    const again = await giveOrderCaseReason(12, payload);
    expect(!again.success && isStaleOrderCase(again)).toBe(true);

    request.mockImplementationOnce(() => ok({ success: true, message: 'ส่งเหตุผลแล้ว', data: CASE }));
    const sent = await giveOrderCaseReason(12, payload);
    expect(sent.success && sent.data?.id).toBe(12);
    expect(request.mock.calls[2][0]).toMatchObject({ method: 'POST', url: '/seller/order-cases/12/reason', data: payload });
  });

  it('ออเดอร์เดียวหลายเรื่อง → เรื่องที่รอเหตุผลก่อน แล้วค่อยเรื่องล่าสุด', () => {
    const list = [
      makeCase({ id: 1, can_give_reason: true }),
      makeCase({ id: 2 }),
      makeCase({ id: 3, order_id: 90 }),
      makeCase({ id: 4, order_id: 90 }),
      makeCase({ id: 5, order_id: 91, source: 'fresh-market' }),
    ];
    const map = indexCasesByOrder(list, 'shop');
    expect([map[88].id, map[90].id, map[91]]).toEqual([1, 4, undefined]);
  });

  it('ลิงก์จากออเดอร์กับลิงก์จากแจ้งเตือนต้องเป็นหน้าเดียวกัน', () => {
    expect(orderCasesPath(makeCase())).toBe('/merchant/order-cases?source=shop&order_id=88&case=12');
    expect(routeForNotification({ type: 'shop_order_case', role: 'seller', source: 'shop', order_id: 88, case_id: 12 })).toBe(
      orderCasesPath(makeCase())
    );
    expect(orderPathOfCase(makeCase())).toBe('/merchant/order/88');
    expect(orderPathOfCase(makeCase({ source: 'fresh-market', order_id: 5 }))).toBe('/merchant/taladsod/orders?focus=5');
  });

  it('เวลาที่ลูกค้ารอ', () => {
    expect([formatWaited(5), formatWaited(60), formatWaited(65)]).toEqual(['5 นาที', '1 ชม.', '1 ชม. 5 นาที']);
  });
});
