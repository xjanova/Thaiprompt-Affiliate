/**
 * ตะกร้า + VAT (เจ้าของสั่ง 2026-12-25) — ร้านจด VAT ราคารวม VAT แล้ว แอปแสดงเป็นหมายเหตุ ไม่บวกเพิ่ม
 */
import { describe, expect, it, jest } from '@jest/globals';

jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: jest.fn(), setItem: jest.fn(), removeItem: jest.fn(() => Promise.resolve()) },
}));
jest.mock('@/stores/authStore', () => ({
  useAuthStore: { getState: () => ({ isAuthenticated: false, user: null }), subscribe: () => () => {} },
}));

// eslint-disable-next-line import/first
import { normalizeCart } from '../cartStore';

const store = (extra: Record<string, unknown> = {}) => ({ key: 's1', store_id: 1, store_name: 'ร้าน A', delivery_method: 'parcel', ...extra });

describe('normalizeCart — VAT', () => {
  it('ร้านจด VAT → เก็บ VAT ที่อยู่ในราคาแยกจาก VAT ที่บวกเพิ่ม', () => {
    const cart = normalizeCart({
      stores: [store({ vat: 0, vat_included: 10.89 })],
      summary: { vat: 0, vat_included: 10.89, vat_rate: 7, grand_total: 166.39 },
    });
    expect(cart.summary.vat).toBe(0);
    expect(cart.summary.vat_included).toBe(10.89);
    expect(cart.stores[0].vat_included).toBe(10.89);
    expect(cart.summary.grand_total).toBe(166.39);
  });

  it('ร้านไม่จด VAT หรือ server รุ่นเก่าที่ไม่ส่งคีย์ใหม่ → 0 (ไม่แสดงหมายเหตุ)', () => {
    const cart = normalizeCart({ stores: [store({ vat: 8.09 })], summary: { vat: 8.09, vat_rate: 7, grand_total: 123.59 } });
    expect(cart.summary.vat_included).toBe(0);
    expect(cart.stores[0].vat_included).toBe(0);
    expect(cart.summary.vat).toBe(8.09);
  });
});
