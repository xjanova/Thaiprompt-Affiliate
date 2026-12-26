/**
 * ทดสอบการแก้สต็อกแบบไม่เขียนทับยอดที่เพิ่งขายไป (seller-3)
 *
 * รัน: npx jest components/seller/__tests__/stockEdit.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { stockChangedText, stockChangedTo, withExpectedStock } from '../stockEdit';

describe('stockChangedTo', () => {
  it('อ่านจำนวนจริงจาก 409 STOCK_CHANGED (สินค้าร้านค้า/เมนูร้านอาหาร)', () => {
    expect(stockChangedTo({ code: 'STOCK_CHANGED', data: { stock_quantity: 7 } })).toBe(7);
    expect(stockChangedTo({ code: 'STOCK_CHANGED', data: { quantity_available: '0' } })).toBe(0);
    expect(stockChangedText(7)).toContain('7');
  });

  it('ปัญหาอื่น หรือ server ไม่บอกจำนวน = null (ไม่เดาเป็น 0)', () => {
    expect(stockChangedTo({ code: 'NETWORK_ERROR' })).toBeNull();
    expect(stockChangedTo({ code: 'STOCK_CHANGED' })).toBeNull();
    expect(stockChangedTo({ code: 'STOCK_CHANGED', data: { stock_quantity: null } })).toBeNull();
    expect(stockChangedTo({ code: 'STOCK_CHANGED', data: { stock_quantity: 'x' } })).toBeNull();
  });
});

describe('withExpectedStock', () => {
  it('แก้จำนวน = แนบจำนวนที่เห็นก่อนแก้', () => {
    expect(withExpectedStock({ quantity_available: 12 }, { trackStock: true, qtyText: '10' })).toEqual({
      quantity_available: 12,
      expected_stock_quantity: 10,
    });
  });

  it('ไม่ได้แก้จำนวน / เพิ่งเปิดนับสต็อก = ไม่แนบ', () => {
    const titleOnly: { title: string; quantity_available?: number } = { title: 'ข้าวผัด' };
    expect(withExpectedStock(titleOnly, { trackStock: true, qtyText: '10' })).toEqual({ title: 'ข้าวผัด' });
    expect(withExpectedStock({ quantity_available: 5 }, { trackStock: false, qtyText: '' })).toEqual({ quantity_available: 5 });
  });
});
