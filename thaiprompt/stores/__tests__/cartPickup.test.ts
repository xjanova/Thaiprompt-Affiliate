/**
 * ตะกร้า + รับที่ร้าน — แอปรุ่นใหม่ต้องไม่พังกับ server รุ่นเก่าที่ยังไม่มีคีย์ pickup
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

const store = (extra: Record<string, unknown> = {}) => ({
  key: 's1',
  store_id: 1,
  store_name: 'ร้าน A',
  delivery_method: 'parcel',
  rider: { available: false },
  ...extra,
});

describe('normalizeCart — รับที่ร้าน', () => {
  it('server รุ่นเก่า (ไม่มีคีย์ pickup) → ใช้ไม่ได้ + ไม่รองรับ', () => {
    const cart = normalizeCart({ stores: [store()], summary: { rider_available: false } });
    expect(cart.summary.pickup_available).toBe(false);
    expect(cart.summary.pickup_supported).toBe(false);
    expect(cart.stores[0].pickup).toEqual({ available: false, reason: null, point: null });
  });

  it('server ใหม่ ร้านเปิดรับที่ร้าน → available + delivery_method pickup', () => {
    const cart = normalizeCart({
      delivery_method: 'pickup',
      stores: [
        store({
          delivery_method: 'pickup',
          shipping_fee: 0,
          pickup: { available: true, reason: null, point: { store_name: 'ร้าน A', address: 'ถนน 1', latitude: 13.7, longitude: 100.5, phone: null } },
        }),
      ],
      summary: { pickup_available: true, shipping_fee: 0 },
    });
    expect(cart.delivery_method).toBe('pickup');
    expect(cart.stores[0].delivery_method).toBe('pickup');
    expect(cart.summary.pickup_available).toBe(true);
    expect(cart.summary.pickup_supported).toBe(true);
    expect(cart.stores[0].pickup.point?.address).toBe('ถนน 1');
  });

  it('server ใหม่ แต่ร้านยังไม่เปิด → รองรับ แต่ใช้ไม่ได้ (แสดงตัวเลือกแบบปิดพร้อมเหตุผล)', () => {
    const cart = normalizeCart({
      stores: [store({ pickup: { available: false, reason: 'ร้านนี้ยังไม่เปิดให้มารับเอง', point: null } })],
      summary: { pickup_available: false },
    });
    expect(cart.summary.pickup_supported).toBe(true);
    expect(cart.summary.pickup_available).toBe(false);
    expect(cart.stores[0].pickup.reason).toBe('ร้านนี้ยังไม่เปิดให้มารับเอง');
  });

  it('วิธีส่งที่ไม่รู้จัก → ส่งพัสดุ', () => {
    expect(normalizeCart({ delivery_method: 'drone', stores: [], summary: {} }).delivery_method).toBe('parcel');
  });
});

describe('normalizeCart — ส่งของด่วน', () => {
  it('server รุ่นเก่า = ซ่อนตัวเลือก · server ใหม่ = ใช้ได้พร้อมค่าเรียก', () => {
    expect(normalizeCart({ stores: [store()], summary: {} }).summary.express_supported).toBe(false);
    const cart = normalizeCart({
      delivery_method: 'express',
      stores: [store({ delivery_method: 'express', express: { available: true, call_fee: 30 } })],
      summary: { express_available: true, express_call_fee: '30.00' },
    });
    expect(cart.delivery_method).toBe('express');
    expect(cart.stores[0].express.available).toBe(true);
    expect(cart.summary.express_call_fee).toBe(30);
  });
});
