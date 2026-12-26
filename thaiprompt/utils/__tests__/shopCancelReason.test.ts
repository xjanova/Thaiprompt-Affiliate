/**
 * เหตุผลที่ร้านยกเลิก ในหน้าออเดอร์ของผู้ซื้อ
 *
 * รัน: npx jest utils/__tests__/shopCancelReason.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { freshShopCancelReason, onlineShopCancelReason } from '../shopCancelReason';

describe('onlineShopCancelReason', () => {
  it('ร้านยกเลิก → ตัดคำนำออก', () => {
    expect(onlineShopCancelReason({ status: 'refunded', cancellation_reason: 'ร้านยกเลิก: สินค้าหมด' })).toBe('สินค้าหมด');
    expect(onlineShopCancelReason({ status: 'cancelled', cancellation_reason: 'ร้านยกเลิก: สินค้าหมด - ของเข้าพรุ่งนี้' })).toBe(
      'สินค้าหมด - ของเข้าพรุ่งนี้'
    );
  });

  it('คนอื่นยกเลิก / ยังไม่ยกเลิก / ไม่มีเหตุผล → null', () => {
    expect(onlineShopCancelReason({ status: 'cancelled', cancellation_reason: 'รอนานเกินไป' })).toBeNull();
    expect(onlineShopCancelReason({ status: 'processing', cancellation_reason: 'ร้านยกเลิก: สินค้าหมด' })).toBeNull();
    expect(onlineShopCancelReason({ status: 'cancelled', cancellation_reason: 'ร้านยกเลิก: ' })).toBeNull();
    expect(onlineShopCancelReason({ status: 'cancelled', cancellation_reason: null })).toBeNull();
    expect(onlineShopCancelReason(null)).toBeNull();
  });
});

describe('freshShopCancelReason', () => {
  it('ดูจาก cancelled_by', () => {
    const order = { order_status: 'cancelled', cancelled_by: 'seller', cancel_reason: 'ออเดอร์เยอะ ทำไม่ทัน' };
    expect(freshShopCancelReason(order)).toBe('ออเดอร์เยอะ ทำไม่ทัน');
    expect(freshShopCancelReason({ ...order, cancelled_by: 'system' })).toBeNull();
    expect(freshShopCancelReason({ ...order, cancelled_by: null })).toBeNull();
    expect(freshShopCancelReason({ ...order, order_status: 'accepted' })).toBeNull();
    expect(freshShopCancelReason({ ...order, cancel_reason: '  ' })).toBeNull();
    expect(freshShopCancelReason(undefined)).toBeNull();
  });
});
