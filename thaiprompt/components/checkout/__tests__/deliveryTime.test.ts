/**
 * ทดสอบข้อความเวลาส่งหน้าชำระเงิน — ไม่รับปากเวลาถึงจากเวลาวิ่งส่งอย่างเดียว (eta-3)
 *
 * รัน: npx jest components/checkout/__tests__/deliveryTime.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { etaExplainText, etaRangeText, quoteTimeText, slowestQuote } from '../deliveryTime';

const full = { estimated_minutes: 15, eta_min_minutes: 25, eta_max_minutes: 40, prep_minutes: 15, rider_to_shop_minutes: 10 };

describe('เวลาส่งในหน้าชำระเงิน', () => {
  it('server ส่งช่วงเวลา → บอกเป็นช่วงที่รวมเตรียมของและไรเดอร์ไปร้าน', () => {
    expect(etaRangeText(full)).toBe('25–40 นาที');
    expect(quoteTimeText(full)).toBe('ได้ของใน 25–40 นาที');
    expect(etaExplainText(full)).toBe('นับจากกดสั่ง เผื่อร้านเตรียมของ ~15 นาที และไรเดอร์ไปร้าน ~10 นาทีแล้ว เป็นเวลาโดยประมาณ');
  });

  it('server รุ่นเก่ามีแค่เวลาวิ่ง → "ช่วงส่ง" เท่านั้น ไม่บอกเวลาถึง ไม่มีเวลานาฬิกา', () => {
    const text = quoteTimeText({ estimated_minutes: 10 });
    expect(text).toBe('ช่วงส่ง ~10 นาที');
    expect(text).not.toMatch(/\d{1,2}:\d{2}|ถึงราว/);
    expect(etaRangeText({ estimated_minutes: 10 })).toBeNull();
    expect(etaExplainText({ estimated_minutes: 10 })).toBeNull();
  });

  it('ไม่มีข้อมูล / ค่าผิด = ไม่แสดง', () => {
    expect(quoteTimeText({})).toBeNull();
    expect(quoteTimeText({ estimated_minutes: 0, eta_min_minutes: 40, eta_max_minutes: 20 })).toBeNull();
    expect(etaRangeText({ eta_min_minutes: 30, eta_max_minutes: null })).toBeNull();
  });

  it('หลายร้าน = ยึดร้านที่ช้าที่สุด · มีร้านที่ไม่บอกช่วง = ไม่บอกช่วงรวม', () => {
    expect(slowestQuote([full, { estimated_minutes: 20, eta_min_minutes: 30, eta_max_minutes: 45 }])).toEqual({
      estimated_minutes: 20,
      eta_min_minutes: 30,
      eta_max_minutes: 45,
    });
    expect(quoteTimeText(slowestQuote([full, { estimated_minutes: 20 }]))).toBe('ช่วงส่ง ~20 นาที');
    expect(quoteTimeText(slowestQuote([]))).toBeNull();
  });
});
