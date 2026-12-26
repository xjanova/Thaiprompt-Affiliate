/**
 * ทดสอบข้อความเวลาถึงของไรเดอร์ (eta-5) — บอกถูกจุด และเงียบเมื่อไม่รู้
 *
 * รัน: npx jest components/rider/__tests__/riderEtaText.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { parseRiderEta, riderEtaText, riderTargetOf } from '../riderEtaText';

describe('riderEtaText', () => {
  it('ก่อนรับของ = ถึงร้าน (ทั้งผู้ซื้อและร้าน)', () => {
    const eta = { eta_minutes: 5, eta_target: 'pickup' };
    expect(riderEtaText(eta, 'buyer')).toBe('ไรเดอร์ถึงร้านในประมาณ 5 นาที');
    expect(riderEtaText(eta, 'shop')).toBe('ไรเดอร์ถึงร้านในประมาณ 5 นาที');
  });

  it('หลังรับของ = ถึงจุดส่ง', () => {
    const eta = { eta_minutes: '8', eta_target: 'dropoff' };
    expect(riderEtaText(eta, 'buyer')).toBe('ถึงคุณในประมาณ 8 นาที');
    expect(riderEtaText(eta, 'shop')).toBe('ถึงลูกค้าในประมาณ 8 นาที');
  });

  it('ตำแหน่งเก่า / งานจบ / server รุ่นเก่า = ไม่แสดง (ไม่ใช่ 0 นาที)', () => {
    expect(riderEtaText({ eta_minutes: null, eta_target: null }, 'buyer')).toBeNull();
    expect(riderEtaText({}, 'buyer')).toBeNull();
    expect(riderEtaText(null, 'shop')).toBeNull();
    expect(riderEtaText({ eta_minutes: 5 }, 'shop')).toBeNull();
    expect(riderEtaText({ eta_minutes: 'abc', eta_target: 'pickup' }, 'shop')).toBeNull();
    expect(parseRiderEta({ eta_minutes: -3, eta_target: 'pickup' })).toEqual({ eta_minutes: null, eta_target: null });
  });
});

describe('riderTargetOf', () => {
  it('วัดระยะถึงร้านก่อนรับของ และถึงจุดส่งหลังรับของ', () => {
    expect(riderTargetOf('accepted')).toBe('pickup');
    expect(riderTargetOf('picking_up')).toBe('pickup');
    expect(riderTargetOf('picked_up')).toBe('dropoff');
    expect(riderTargetOf('delivering')).toBe('dropoff');
    expect(riderTargetOf('completed')).toBeNull();
    expect(riderTargetOf(null)).toBeNull();
  });
});
