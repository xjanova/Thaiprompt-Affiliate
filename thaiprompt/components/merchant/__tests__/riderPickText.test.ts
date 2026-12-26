/**
 * ทดสอบข้อความรายชื่อไรเดอร์ที่ร้านเลือก (eta-1, eta-10, eta-12)
 *
 * รัน: npx jest components/merchant/__tests__/riderPickText.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { parsePickOutcome, pickArrivalText, pickOutcomeTitle, pickStaleText, pickStatusText } from '../riderPickText';

describe('เวลาถึงร้านและอายุตำแหน่ง (eta-1)', () => {
  it('บอกนาทีถึงร้านคู่กับระยะ', () => {
    expect(pickArrivalText({ eta_to_pickup_minutes: 6, distance_km: 1.2 })).toBe('ถึงร้านประมาณ 6 นาที · ห่าง 1.2 กม.');
    expect(pickArrivalText({ eta_to_pickup_minutes: 0, distance_km: 0 })).toBe('ถึงร้านประมาณ 1 นาที · ห่าง 0 กม.');
  });

  it('server รุ่นเก่าส่งแค่ระยะ / ไม่รู้อะไรเลย', () => {
    expect(pickArrivalText({ distance_km: 1.2 })).toBe('ห่าง 1.2 กม.');
    expect(pickArrivalText({ eta_to_pickup_minutes: null, distance_km: null })).toBeNull();
    expect(pickArrivalText({})).toBeNull();
  });

  it('ตำแหน่งเก่า 5 นาทีขึ้นไป = เตือน · ใหม่หรือไม่รู้ = เงียบ', () => {
    expect(pickStaleText({ location_age_minutes: 14 })).toBe('ตำแหน่งเมื่อ 14 นาทีก่อน อาจไม่ได้อยู่ตรงนี้แล้ว');
    expect(pickStaleText({ location_age_minutes: 5 })).not.toBeNull();
    expect(pickStaleText({ location_age_minutes: 4 })).toBeNull();
    expect(pickStaleText({ location_age_minutes: 0 })).toBeNull();
    expect(pickStaleText({ location_age_minutes: null })).toBeNull();
    expect(pickStaleText({})).toBeNull();
  });
});

describe('คนที่ติดงานน่าจะว่างเมื่อไหร่ (eta-12)', () => {
  it('ติดงานและรู้เวลา → บอกนาที', () => {
    expect(pickStatusText({ status: 'busy', status_label: 'กำลังส่งงานอื่น', free_in_minutes: 3 })).toBe(
      'กำลังส่งงานอื่น · ว่างในประมาณ 3 นาที'
    );
  });

  it('ไม่รู้เวลา / ว่างอยู่แล้ว → สถานะเดิม', () => {
    expect(pickStatusText({ status: 'busy', status_label: 'กำลังส่งงานอื่น', free_in_minutes: null })).toBe('กำลังส่งงานอื่น');
    expect(pickStatusText({ status: 'available', status_label: 'ว่าง พร้อมรับงาน', free_in_minutes: 3 })).toBe('ว่าง พร้อมรับงาน');
    expect(pickStatusText({})).toBe('');
  });
});

describe('ผลการเลือกไรเดอร์ (eta-10)', () => {
  it('คนที่เลือกไม่ว่างแล้ว → หัวข้อต้องบอกตรงๆ', () => {
    const outcome = parsePickOutcome({ status: 'unavailable_opened_to_all', message: 'ไรเดอร์ที่เลือกไม่ว่างแล้ว ระบบแจ้งไรเดอร์ใกล้ร้านทุกคนแทน' });
    expect(outcome?.status).toBe('unavailable_opened_to_all');
    expect(pickOutcomeTitle(outcome!)).toBe('ไรเดอร์ที่เลือกไม่ว่างแล้ว');
  });

  it('server รุ่นเก่า / สถานะที่ไม่รู้จัก / ไม่มีข้อความ = null (ใช้ข้อความเดิม)', () => {
    expect(parsePickOutcome(undefined)).toBeNull();
    expect(parsePickOutcome(null)).toBeNull();
    expect(parsePickOutcome({ status: 'something_new', message: 'x' })).toBeNull();
    expect(parsePickOutcome({ status: 'sent', message: '  ' })).toBeNull();
  });
});
