/**
 * ถอนเงิน: ภาษีแยกตามที่มาของเงิน — ตัวแปลงข้อมูลจาก server (ใหม่/เก่า/ตัวเลขเป็นข้อความ) + สิ่งที่ส่งไปตอนยืนยัน
 *
 * รัน: npx jest services/api/__tests__/withdrawTax.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockGet = jest.fn(async (..._a: unknown[]) => ({ success: true, data: {} as any, message: 'ok', status: 200 }));
const mockPost = jest.fn(async (..._a: unknown[]) => ({ success: true, data: {} as any, message: 'ok', status: 200 }));

jest.mock('../client', () => {
  const actual = jest.requireActual('../client') as object;
  return { ...actual, apiGet: (...a: unknown[]) => mockGet(...a), apiPost: (...a: unknown[]) => mockPost(...a) };
});

import {
  getWithdrawInfo,
  getWithdrawals,
  normalizeTaxBreakdown,
  normalizeTaxPolicy,
  normalizeWithdrawPreview,
  previewWithdraw,
  withdraw,
} from '../accountApi';

const ok = (data: unknown) => ({ success: true, data: data as any, message: 'ok', status: 200 });

beforeEach(() => {
  mockGet.mockReset();
  mockPost.mockReset();
});

describe('ภาษีแยกตามที่มาของเงิน', () => {
  it('ตัวเลขเป็นข้อความ / รายการเป็น object / แถวยอดศูนย์ถูกตัด', () => {
    const lines = normalizeTaxBreakdown({
      0: { source: 'rider', label: 'รายได้ไรเดอร์', amount: '400.00', rate: '1.50', tax: '6.00', platform_share: '6.00', reason: 'เหตุผล' },
      2: { source: 'general', label: 'อื่น', amount: 0, rate: 3, tax: 0, platform_share: 0 },
    });
    expect(lines).toEqual([
      { source: 'rider', label: 'รายได้ไรเดอร์', amount: 400, rate: 1.5, tax: 6, platform_share: 6, reason: 'เหตุผล' },
    ]);
  });

  it('ไม่มีชื่อ/เหตุผล/อัตรา → มีชื่อไทยเสมอ ไม่มี undefined', () => {
    const [shop, unknown] = normalizeTaxBreakdown([
      { source: 'shop', label: '  ', amount: 100 },
      { source: 'new_source', amount: 50, rate: 'x', reason: null },
      null,
      'พัง',
    ]);
    expect(shop).toMatchObject({ label: 'ยอดขายร้าน e-commerce', rate: null, tax: 0, reason: '' });
    expect(unknown).toMatchObject({ label: 'รายได้อื่น', rate: null, platform_share: 0, reason: '' });
  });

  it.each([[undefined], [null], ['x'], [5], [[]]])('server รุ่นเก่า (%p) → รายการว่าง', (raw) => {
    expect(normalizeTaxBreakdown(raw)).toEqual([]);
    expect(normalizeTaxPolicy(raw)).toEqual([]);
  });

  it('กติกา: ของฉันขึ้นก่อน · แถวที่ไม่มีอัตราไม่แสดง', () => {
    const policy = normalizeTaxPolicy([
      { source: 'general', label: 'รายได้อื่น', rate: 3, platform_rate: 0, reason: 'ก', is_yours: false },
      { source: 'shop', label: 'ร้าน', rate: 0, platform_rate: 0, reason: 'ข', is_yours: 1 },
      { source: 'rider', label: 'ไรเดอร์' },
    ]);
    expect(policy.map((p) => [p.source, p.rate, p.is_yours])).toEqual([
      ['shop', 0, true],
      ['general', 3, false],
    ]);
  });
});

describe('ยอดที่ server คิดให้', () => {
  it('ไม่มียอดสุทธิ → null (ห้ามคิดเอง) · มีเหตุผลที่ถอนไม่ได้ → แสดงเหตุผลได้', () => {
    expect(normalizeWithdrawPreview({ amount: 500, fee: 10, tax: 15 }, 500)).toBeNull();
    expect(normalizeWithdrawPreview(null, 500)).toBeNull();
    expect(normalizeWithdrawPreview({ errors: ['ยอดเงินไม่พอ', null, ''] }, 500)).toMatchObject({ net_amount: 0, errors: ['ยอดเงินไม่พอ'] });
  });

  it('previewWithdraw: server รุ่นเก่าใช้ได้เหมือนเดิม · ไม่มียอดสุทธิ = แจ้งให้ลองใหม่', async () => {
    mockGet.mockResolvedValueOnce(ok({ amount: '500', fee: '12.50', tax: 0, net_amount: '487.50' }));
    expect(await previewWithdraw(500)).toMatchObject({
      success: true,
      data: { amount: 500, fee: 12.5, tax: 0, net_amount: 487.5, tax_platform_share: 0, tax_breakdown: [], tax_note: '', errors: [] },
    });
    mockGet.mockResolvedValueOnce(ok(null));
    const broken = await previewWithdraw(500);
    expect(broken.success).toBe(false);
    if (!broken.success) expect(broken.message).toContain('ลองใหม่');
  });
});

describe('ข้อมูลหน้าถอน / ประวัติ / ส่งคำขอ', () => {
  it('getWithdrawInfo: คีย์ใหม่หายไป → ว่าง ไม่พัง', async () => {
    mockGet.mockResolvedValueOnce(ok({ balance: '800.00', has_pin: true }));
    const res = await getWithdrawInfo();
    expect(res).toMatchObject({
      success: true,
      data: { balance: 800, has_pin: true, limits: { min_amount: 0, max_amount: 0 }, payment_methods: [], tax_policy: [], tax_mixed_note: '' },
    });
  });

  it('getWithdrawals: คำขอเก่าไม่มีรายละเอียดภาษี · ไม่มีป้ายสถานะ → ใช้ป้ายไทยในแอป', async () => {
    mockGet.mockResolvedValueOnce(ok({ items: [{ id: '9', amount: '1000', net_amount: 945, status: 'pending' }, null, { amount: 5 }] }));
    const res = await getWithdrawals();
    expect(res.success && res.data.items).toEqual([
      expect.objectContaining({ id: 9, amount: 1000, tax_breakdown: [], tax_platform_share: 0, status_label: 'รอตรวจสอบ', can_cancel: false }),
    ]);
  });

  it('withdraw: ส่ง expected_net_amount และ Idempotency-Key · ผลล้มเหลวส่งต่อพร้อม data เดิม', async () => {
    const changed = { success: false, code: 'AMOUNTS_CHANGED', status: 409, message: 'ยอดเปลี่ยน', data: { net_amount: 480 } };
    mockPost.mockResolvedValueOnce(changed as never);
    const res = await withdraw({ amount: 500, pin: '123456', expected_net_amount: 485 }, 'key-1');
    expect(mockPost.mock.calls[0]).toEqual([
      '/wallet/withdraw',
      { amount: 500, pin: '123456', expected_net_amount: 485 },
      { headers: { 'Idempotency-Key': 'key-1' } },
    ]);
    expect(res).toEqual(changed);
  });
});
