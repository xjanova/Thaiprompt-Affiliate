/**
 * 📦 ส่งของด่วน — แปลงข้อมูลจาก server ให้ปลอดภัย
 * จุดเสี่ยง: server รุ่นเก่าไม่มีคีย์ · รหัสรับของผิดรูปแบบ · ปุ่มเรียกโผล่ทั้งที่กรอกไม่ได้
 */
import { describe, expect, it } from '@jest/globals';
import {
  feeText,
  normalizeCartExpress,
  normalizeCourierOrder,
  normalizeOrderExpress,
  normalizeSellerExpress,
} from '../expressDelivery';

const buyer = (extra: Record<string, unknown> = {}) => ({
  name: 'ส่งของด่วน',
  stage: 'ready_to_call',
  stage_text: 'ของพร้อมแล้ว เรียกคนส่งของได้เลย',
  call_fee: 30,
  price_note: 'ค่าวิ่งตกลงกับคนส่ง',
  pickup: { store_name: 'ร้าน A', address: 'ถนน 1', latitude: 13.7, longitude: 100.5 },
  destination: { name: 'ผู้ซื้อ', address: 'บ้านเลขที่ 9' },
  items_text: 'แก้ว x2',
  can_call: true,
  form: {
    weight: null,
    vehicle: 'motorcycle',
    weights: [{ key: 'k1', label: 'ไม่เกิน 1 กก.' }],
    vehicles: [{ key: 'motorcycle', label: 'มอเตอร์ไซค์' }],
  },
  code: '012345',
  qr_payload: 'tp-pickup:7:012345',
  booking: null,
  ...extra,
});

describe('ส่งของด่วน', () => {
  it('server รุ่นเก่าไม่มีคีย์ → ใช้ไม่ได้ ไม่พัง', () => {
    expect(normalizeCartExpress(undefined)).toEqual({ available: false, reason: null, call_fee: 0, note: null });
    expect(normalizeOrderExpress(null)).toBeNull();
    expect(normalizeSellerExpress(undefined)).toBeNull();
    expect(normalizeCourierOrder(null)).toBeNull();
  });

  it('ผู้ซื้อเห็นฟอร์มเรียก รหัส และ QR', () => {
    const x = normalizeOrderExpress(buyer());
    expect(x?.can_call).toBe(true);
    expect(x?.form.weight).toBeNull();
    expect(x?.form.vehicle).toBe('motorcycle');
    expect(x?.code).toBe('012345');
    expect(x?.qr_payload).toBe('tp-pickup:7:012345');
  });

  it('ไม่มีตัวเลือกน้ำหนัก = ไม่ให้กดเรียก · ค่าที่เดามาไม่อยู่ในตัวเลือก = ให้เลือกเอง', () => {
    expect(normalizeOrderExpress(buyer({ form: { weights: [], vehicles: [] } }))?.can_call).toBe(false);
    const form = { ...buyer().form, weight: 'ton' };
    expect(normalizeOrderExpress(buyer({ form }))?.form.weight).toBeNull();
  });

  it('รหัสไม่ใช่ตัวเลข 6 หลัก หรือ QR รูปแบบอื่น = ไม่แสดง', () => {
    expect(normalizeOrderExpress(buyer({ code: '12' }))?.code).toBeNull();
    expect(normalizeOrderExpress(buyer({ code: '12' }))?.qr_payload).toBeNull();
    expect(normalizeOrderExpress(buyer({ qr_payload: 'https://x.test' }))?.qr_payload).toBeNull();
  });

  it('งานที่เรียกไว้: มีคนส่งแล้วเห็นชื่อ · ไม่มีเลขงาน = ไม่มีลิงก์', () => {
    const booking = { id: 5, booking_number: 'SB5', courier: { name: 'สมปอง', photo: null, rating: '4.5' } };
    expect(normalizeOrderExpress(buyer({ booking }))?.booking?.courier?.rating).toBe(4.5);
    expect(normalizeOrderExpress(buyer({ booking: { id: 0 } }))?.booking).toBeNull();
  });

  it('คนส่งเห็นรหัสเฉพาะที่ server ส่งมา', () => {
    expect(normalizeCourierOrder({ order_number: 'TP1', store_name: 'ร้าน A', items_count: 2, code: null })?.code).toBeNull();
    expect(normalizeCourierOrder({ store_name: 'ร้าน A' })).toBeNull();
  });

  it('ค่าเรียกอ่านง่าย', () => {
    expect(feeText(30)).toBe('30');
    expect(feeText(29.5)).toBe('29.50');
  });
});
