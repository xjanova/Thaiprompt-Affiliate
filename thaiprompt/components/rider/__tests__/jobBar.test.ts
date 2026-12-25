/**
 * ปุ่มท้ายจอของหน้างานไรเดอร์: ขั้นไหนต้องมีปุ่มอะไร + เลือกงานใกล้ที่สุด
 *
 * รัน: npx jest components/rider/__tests__/jobBar.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import type { RiderJobSummary } from '@/services/api/riderApi';
import { jobBarActions, jobDestination, nearestJob } from '../jobBar';

type BarJob = Parameters<typeof jobBarActions>[0];

const job = (status: string, allowed: string[], extra: Record<string, unknown> = {}): BarJob =>
  ({ status, is_mine: true, allowed_actions: allowed, handover: null, errand: null, ...extra }) as unknown as BarJob;

const bar = (j: BarJob) => {
  const { primary, secondary } = jobBarActions(j);
  return [primary, secondary];
};

const HANDOVER = { handover: { required: true } };

describe('jobBarActions', () => {
  it('งานที่ยังไม่ได้รับ → ปุ่มรับงานปุ่มเดียว ไม่มีปุ่มนำทาง', () => {
    expect(bar(job('pending', ['accept'], { is_mine: false }))).toEqual(['accept', null]);
    expect(bar(job('pending', [], { is_mine: false }))).toEqual([null, null]);
  });

  it('ไปร้าน: รับงานแล้ว = นำทางเป็นปุ่มหลัก · ออกเดินทางแล้ว = สแกน/รับของเป็นปุ่มหลัก นำทางเป็นปุ่มรอง', () => {
    expect(bar(job('accepted', ['picking_up', 'pickup_scan', 'release']))).toEqual(['picking_up', 'pickup_scan']);
    expect(bar(job('accepted', ['picking_up', 'picked_up', 'release']))).toEqual(['picking_up', 'picked_up']);
    expect(bar(job('picking_up', ['pickup_scan', 'release']))).toEqual(['pickup_scan', 'navigate_pickup']);
    expect(bar(job('picking_up', ['picked_up', 'release']))).toEqual(['picked_up', 'navigate_pickup']);
  });

  it('ไปหาลูกค้า (ส่งมอบด้วย QR): นำทางก่อน แล้วสแกนลูกค้าเป็นปุ่มหลักตอนกำลังส่ง', () => {
    expect(bar(job('picked_up', ['delivering', 'handover_scan', 'arrival_photo', 'fail'], HANDOVER))).toEqual(['delivering', 'handover_scan']);
    expect(bar(job('delivering', ['handover_scan', 'arrival_photo', 'fail'], HANDOVER))).toEqual(['handover_scan', 'navigate_dropoff']);
  });

  it('งานแบบเดิม (ปุ่มส่งสำเร็จ) · งาน QR ไม่มีปุ่มส่งสำเร็จแม้ server ส่งมา', () => {
    expect(bar(job('picked_up', ['delivering', 'deliver', 'fail']))).toEqual(['delivering', 'deliver']);
    expect(bar(job('delivering', ['deliver', 'fail']))).toEqual(['deliver', 'navigate_dropoff']);
    expect(bar(job('delivering', ['deliver', 'handover_scan'], HANDOVER))).toEqual(['handover_scan', 'navigate_dropoff']);
  });

  it('สแกนลูกค้าไปแล้ว/ลูกค้าแจ้งปัญหา/งานจบ → ไม่มีปุ่มให้กดต่อ', () => {
    expect(bar(job('delivering', ['fail'], HANDOVER))).toEqual([null, null]);
    expect(bar(job('delivering', [], HANDOVER))).toEqual([null, null]);
    expect(bar(job('completed', []))).toEqual([null, null]);
  });

  it('งานฝากซื้อ: ลูกค้ายังไม่ยืนยันราคา กดรับของไม่ได้ เหลือแค่เปิดแผนที่ · ยืนยันแล้วกดรับของได้', () => {
    const waiting = { errand: { can_pick_up: false } };
    expect(bar(job('accepted', ['picking_up', 'picked_up', 'release'], waiting))).toEqual(['picking_up', null]);
    expect(bar(job('picking_up', ['picked_up', 'release'], waiting))).toEqual([null, 'navigate_pickup']);
    expect(bar(job('picking_up', ['picked_up', 'release'], { errand: { can_pick_up: true } }))).toEqual(['picked_up', 'navigate_pickup']);
  });

  it('จุดหมายตามสถานะ เฉพาะงานของเรา', () => {
    expect(jobDestination(job('accepted', []))).toBe('pickup');
    expect(jobDestination(job('delivering', []))).toBe('dropoff');
    expect(jobDestination(job('awaiting_release', []))).toBeNull();
    expect(jobDestination(job('accepted', [], { is_mine: false }))).toBeNull();
  });
});

describe('nearestJob', () => {
  const offer = (id: number, km: number | null, allowed: string[] = ['accept']) =>
    ({ id, distance_to_pickup_km: km, allowed_actions: allowed }) as unknown as RiderJobSummary;

  it('เลือกจุดรับใกล้ที่สุด · ข้ามงานที่รู้แล้วว่าไม่ว่างและงานที่กดรับไม่ได้ · ไม่รู้ระยะไว้ท้ายสุด', () => {
    const jobs = [offer(1, null), offer(2, 3.4), offer(3, 0.8), offer(4, 0.2, []), offer(5, 0.8)];
    expect(nearestJob(jobs)?.id).toBe(3);
    expect(nearestJob(jobs, new Set([3]))?.id).toBe(5);
    expect(nearestJob([offer(1, null)])?.id).toBe(1);
    expect(nearestJob([])).toBeNull();
    expect(nearestJob(null)).toBeNull();
  });
});
