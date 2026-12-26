/**
 * รับที่ร้าน (store pickup) — แปลงข้อมูลจาก server + ทนกับ server รุ่นเก่า
 */
import { describe, expect, it } from '@jest/globals';
import {
  looksLikePickupQr,
  normalizeCartPickup,
  normalizeOrderPickup,
  normalizePickupPoint,
  normalizeSellerPickup,
  pickupLockMinutesLeft,
  pickupMapUrl,
} from '../storePickup';
import { routeForNotification } from '../notificationRouting';

describe('normalizeCartPickup', () => {
  it('server รุ่นเก่าไม่ส่งคีย์ pickup → ใช้ไม่ได้', () => {
    expect(normalizeCartPickup(undefined)).toEqual({ available: false, reason: null, point: null });
    expect(normalizeCartPickup(null)).toEqual({ available: false, reason: null, point: null });
  });

  it('ร้านเปิดรับที่ร้าน → available + จุดรับของ', () => {
    const p = normalizeCartPickup({
      available: true,
      reason: null,
      point: { store_name: 'ร้านป้าแดง', address: '12 ถ.สุขุมวิท', latitude: '13.7', longitude: 100.5, phone: '0812345678' },
    });
    expect(p.available).toBe(true);
    expect(p.point).toEqual({ store_name: 'ร้านป้าแดง', address: '12 ถ.สุขุมวิท', latitude: 13.7, longitude: 100.5, phone: '0812345678' });
  });

  it('ปิดใช้งาน → เก็บเหตุผลไว้แสดง', () => {
    const p = normalizeCartPickup({ available: false, reason: 'ร้านนี้ยังไม่เปิดให้มารับเอง', point: null });
    expect(p).toEqual({ available: false, reason: 'ร้านนี้ยังไม่เปิดให้มารับเอง', point: null });
  });
});

describe('normalizePickupPoint', () => {
  it('พิกัด 0,0 หรือเกินช่วง = ไม่มีพิกัด', () => {
    expect(normalizePickupPoint({ store_name: 'A', address: 'B', latitude: 0, longitude: 0 })?.latitude).toBeNull();
    expect(normalizePickupPoint({ store_name: 'A', address: 'B', latitude: 200, longitude: 10 })?.longitude).toBeNull();
  });
  it('ไม่มีทั้งชื่อและที่อยู่ = null', () => {
    expect(normalizePickupPoint({ latitude: 13, longitude: 100 })).toBeNull();
  });
});

describe('normalizeOrderPickup', () => {
  it('ไม่ใช่ออเดอร์รับที่ร้าน / server เก่า → null', () => {
    expect(normalizeOrderPickup(null)).toBeNull();
    expect(normalizeOrderPickup(undefined)).toBeNull();
  });

  it('พร้อมให้รับ → มีรหัส + QR', () => {
    const p = normalizeOrderPickup({
      point: { store_name: 'ร้าน', address: 'ที่อยู่' },
      status: 'ready',
      status_label: 'พร้อมให้รับแล้ว',
      ready_at: '2026-12-17T10:00:00+07:00',
      picked_up_at: null,
      code: '042517',
      qr_payload: 'tp-pickup:99:042517',
    });
    expect(p?.status).toBe('ready');
    expect(p?.code).toBe('042517');
    expect(p?.qr_payload).toBe('tp-pickup:99:042517');
  });

  it('ยังไม่จ่าย → ไม่มีรหัส ไม่มี QR · ป้ายสถานะไทยตามค่าเริ่มต้น', () => {
    const p = normalizeOrderPickup({ status: 'awaiting_payment', code: null, qr_payload: null });
    expect(p?.code).toBeNull();
    expect(p?.qr_payload).toBeNull();
    expect(p?.status_label).toBe('รอชำระเงิน');
  });

  it('รหัสรูปแบบแปลก/QR ไม่ใช่ของเรา → ไม่แสดง', () => {
    expect(normalizeOrderPickup({ status: 'ready', code: '12ab', qr_payload: 'tp-pickup:1:12ab' })?.code).toBeNull();
    expect(normalizeOrderPickup({ status: 'ready', code: '123456', qr_payload: 'https://evil.example' })?.qr_payload).toBeNull();
  });
});

describe('ฝั่งร้าน', () => {
  it('normalizeSellerPickup อ่านเวลาล็อก', () => {
    const p = normalizeSellerPickup({ status: 'ready', status_label: 'พร้อมให้รับ', code_locked_until: '2026-12-17T10:10:00Z' });
    expect(p?.code_locked_until).toBe('2026-12-17T10:10:00Z');
    expect(normalizeSellerPickup(null)).toBeNull();
  });

  it('pickupLockMinutesLeft ปัดขึ้น · หมดเวลาแล้ว = 0', () => {
    const now = Date.parse('2026-12-17T10:00:00Z');
    expect(pickupLockMinutesLeft('2026-12-17T10:09:30Z', now)).toBe(10);
    expect(pickupLockMinutesLeft('2026-12-17T09:59:00Z', now)).toBe(0);
    expect(pickupLockMinutesLeft(null, now)).toBe(0);
    expect(pickupLockMinutesLeft('not-a-date', now)).toBe(0);
  });

  it('QR รับของต้องเป็น tp-pickup:{id}:{6 หลัก}', () => {
    expect(looksLikePickupQr('tp-pickup:123:042517')).toBe(true);
    expect(looksLikePickupQr(' tp-pickup:123:042517 ')).toBe(true);
    expect(looksLikePickupQr('tp-handover:abc')).toBe(false);
    expect(looksLikePickupQr('tp-pickup:123:42')).toBe(false);
  });
});

describe('pickupMapUrl', () => {
  it('มีพิกัด → ค้นหาด้วยพิกัด · ไม่มี → ชื่อร้าน+ที่อยู่ · ไม่มีอะไร → null', () => {
    expect(pickupMapUrl({ store_name: 'A', address: 'B', latitude: 13.7, longitude: 100.5, phone: null })).toBe(
      'https://www.google.com/maps/search/?api=1&query=13.7%2C100.5'
    );
    expect(pickupMapUrl({ store_name: 'ร้าน', address: 'ถนน', latitude: null, longitude: null, phone: null })).toContain(
      encodeURIComponent('ร้าน ถนน')
    );
    expect(pickupMapUrl(null)).toBeNull();
  });
});

describe('แจ้งเตือนรับที่ร้าน', () => {
  it('ready_for_pickup / picked_up (shop_order) → หน้าคำสั่งซื้อของผู้ซื้อ', () => {
    expect(routeForNotification({ type: 'shop_order', event: 'ready_for_pickup', order_id: 77 })).toBe('/order/77');
    expect(routeForNotification({ type: 'shop_order', event: 'picked_up', order_id: '77', role: 'buyer' })).toBe('/order/77');
  });
});
