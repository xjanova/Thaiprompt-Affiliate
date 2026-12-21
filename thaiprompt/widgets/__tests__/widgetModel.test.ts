/**
 * ทดสอบโมเดลวิดเจ็ตหน้าจอหลัก — ร้านค้า · ผู้ซื้อ · ไรเดอร์ · ซ่อนยอดเงิน · ข้อมูลเก่า
 *
 * รัน: npx jest widgets/__tests__/widgetModel.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  STALE_AFTER_MINUTES,
  buildBuyerModel,
  buildRiderModel,
  buildSellerModel,
  formatClock,
  formatMoney,
  isStale,
  unwrap,
} from '../widgetModel';

describe('unwrap', () => {
  it('คืน data เมื่อสำเร็จ · success=false / ชนิดแปลก = null', () => {
    expect(unwrap({ success: true, data: { a: 1 } })).toEqual({ a: 1 });
    expect(unwrap({ success: false, data: { a: 1 } })).toBeNull();
    expect(unwrap({ success: true, data: [1, 2] })).toBeNull();
    expect(unwrap('x')).toBeNull();
    expect(unwrap(null)).toBeNull();
  });
});

describe('buildSellerModel', () => {
  it('อ่านจำนวนออเดอร์และยอดขายวันนี้ตามที่ server ส่ง', () => {
    const m = buildSellerModel({
      store: { name: 'ร้านป้าแดง' },
      counts: { to_confirm: 3, to_ship: '2', shipping: 1, rider_active: 1, awaiting_payment: 4 },
      sales: { today: 1250.5 },
    });
    expect(m).toEqual({
      kind: 'seller',
      storeName: 'ร้านป้าแดง',
      toConfirm: 3,
      toShip: 2,
      shipping: 1,
      riderActive: 1,
      awaitingPayment: 4,
      todaySales: 1250.5,
    });
  });

  it('ไม่มีร้าน (store null) = null เพื่อสลับไปโหมดผู้ซื้อ', () => {
    expect(buildSellerModel({ store: null, counts: {}, sales: {} })).toBeNull();
    expect(buildSellerModel(null)).toBeNull();
  });

  it('ตัวเลขติดลบ/แปลก = 0 · ชื่อร้านยาวถูกตัด', () => {
    const m = buildSellerModel({ store: { name: 'ก'.repeat(80) }, counts: { to_confirm: -5, to_ship: 'abc' }, sales: { today: -10 } });
    expect(m && m.kind === 'seller' && m.toConfirm).toBe(0);
    expect(m && m.kind === 'seller' && m.toShip).toBe(0);
    expect(m && m.kind === 'seller' && m.todaySales).toBe(0);
    expect(m && m.kind === 'seller' && m.storeName.length).toBeLessThanOrEqual(28);
  });
});

describe('buildBuyerModel', () => {
  it('ไม่เคยสั่ง = latest null', () => {
    expect(buildBuyerModel({ orders: [] })).toEqual({ kind: 'buyer', activeCount: 0, latest: null });
    expect(buildBuyerModel(null)).toEqual({ kind: 'buyer', activeCount: 0, latest: null });
  });

  it('นับออเดอร์ที่ยังไม่จบ และใช้ออเดอร์แรกเป็นล่าสุด', () => {
    const m = buildBuyerModel({
      orders: [
        { order_number: 'A1', status: 'shipped', status_label: 'กำลังจัดส่ง', total_amount: 320, items_count: 2, first_item: { product_name: 'ข้าวมันไก่' } },
        { order_number: 'A0', status: 'completed', status_label: 'สำเร็จ', total_amount: 90, items_count: 1 },
        { order_number: 'Z9', status: 'pending', status_label: 'รอชำระ', total_amount: 10, items_count: 1 },
      ],
    });
    expect(m.kind).toBe('buyer');
    if (m.kind !== 'buyer') return;
    expect(m.activeCount).toBe(2);
    expect(m.latest).toEqual({ orderNumber: 'A1', statusLabel: 'กำลังจัดส่ง', itemName: 'ข้าวมันไก่', itemsCount: 2, total: 320, active: true });
  });

  it('ออเดอร์ล่าสุดที่จบแล้ว = active false', () => {
    const m = buildBuyerModel({ orders: [{ order_number: 'A', status: 'completed', status_label: 'สำเร็จ', total_amount: 5, items_count: 0 }] });
    expect(m.kind === 'buyer' && m.latest?.active).toBe(false);
    // items_count 0 → อย่างน้อย 1
    expect(m.kind === 'buyer' && m.latest?.itemsCount).toBe(1);
  });
});

describe('buildRiderModel', () => {
  const approved = { is_rider: true, rider: { status: 'approved', status_text: 'อนุมัติแล้ว', availability: 'online', availability_text: 'ออนไลน์' } };

  it('ไม่มี status (เส้นล้มเหลว) = null', () => {
    expect(buildRiderModel(null, null, null, null)).toBeNull();
  });

  it('ไม่ใช่ไรเดอร์ = not_rider', () => {
    expect(buildRiderModel({ is_rider: false, rider: null }, null, null, null)).toEqual({ kind: 'not_rider' });
  });

  it('ออนไลน์ มีงานว่าง ไม่มีงานปัจจุบัน', () => {
    const m = buildRiderModel(approved, { gross_earnings: 480, completed_jobs: 6 }, { has_job: false, job: null }, { reason: null, jobs: [{}, {}, {}] });
    expect(m).toMatchObject({ kind: 'rider', accountStatus: 'approved', availability: 'online', current: null, availableJobs: 3, todayEarnings: 480, todayJobs: 6 });
  });

  it('มีงานปัจจุบัน → current มีข้อมูล (ไม่มีชื่อ/เบอร์ลูกค้า)', () => {
    const m = buildRiderModel(
      approved,
      { gross_earnings: 0, completed_jobs: 0 },
      { has_job: true, job: { title: 'ส่งข้าวกล่อง', status_text: 'กำลังไปรับของ', rider_earnings: 35, buyer: { name: 'ลูกค้า', phone: '0812345678' } } },
      null
    );
    expect(m && m.kind === 'rider' && m.current).toEqual({ title: 'ส่งข้าวกล่อง', statusText: 'กำลังไปรับของ', fee: 35 });
    expect(JSON.stringify(m)).not.toContain('0812345678');
  });

  it('งานที่มีโบนัสร้าน → ค่าส่งที่แสดง = rider_total (ยอดที่เข้ากระเป๋าจริง)', () => {
    const m = buildRiderModel(
      approved,
      null,
      { has_job: true, job: { title: 'งาน', rider_earnings: 40, earnings_breakdown: { rider_earnings: 40, shop_bonus: 20, rider_total: 60 } } },
      null
    );
    expect(m && m.kind === 'rider' && m.current && m.current.fee).toBe(60);
  });

  it('available reason (offline/no_location) = ไม่ทราบจำนวน (null)', () => {
    const m = buildRiderModel(approved, null, null, { reason: 'no_location', jobs: [] });
    expect(m && m.kind === 'rider' && m.availableJobs).toBeNull();
  });

  it('บัญชียังไม่อนุมัติ = accountStatus other', () => {
    const m = buildRiderModel({ is_rider: true, rider: { status: 'pending', status_text: 'รอตรวจสอบ', availability: 'offline' } }, null, null, null);
    expect(m && m.kind === 'rider' && m.accountStatus).toBe('other');
    expect(m && m.kind === 'rider' && m.availability).toBe('offline');
  });

  it('availability แปลก = offline', () => {
    const m = buildRiderModel({ is_rider: true, rider: { status: 'approved', availability: 'whatever' } }, null, null, null);
    expect(m && m.kind === 'rider' && m.availability).toBe('offline');
  });
});

describe('formatMoney / formatClock / isStale', () => {
  it('ใส่คอมมา ปัดบาทเต็ม', () => {
    expect(formatMoney(1234567.4, false)).toBe('฿1,234,567');
    expect(formatMoney(0, false)).toBe('฿0');
    expect(formatMoney(999.5, false)).toBe('฿1,000');
  });

  it('ซ่อนยอด = ฿ ••• (ไม่รั่วตัวเลข)', () => {
    expect(formatMoney(98765, true)).toBe('฿ •••');
    expect(formatMoney(98765, true)).not.toMatch(/\d/);
  });

  it('formatClock เป็น HH:MM สองหลัก', () => {
    const d = new Date(2026, 11, 21, 7, 5).getTime();
    expect(formatClock(d)).toBe('07:05');
  });

  it('ข้อมูลเก่าเกินเกณฑ์ = stale', () => {
    const now = 1_000_000_000_000;
    expect(isStale(now - (STALE_AFTER_MINUTES - 1) * 60_000, now)).toBe(false);
    expect(isStale(now - (STALE_AFTER_MINUTES + 1) * 60_000, now)).toBe(true);
  });
});
