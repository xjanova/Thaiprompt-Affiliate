/**
 * กติกาเดินขั้นของโหมดสอนน้อง Eve — ขั้นต้องตรงกับหน้าจอเสมอ
 *
 * รัน: npx jest components/eve/tour/__tests__/tourLogic.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import type { Tour, TourStep } from '@/services/api/eveTourApi';
import { clickOutcome, isTourScreen, nextIndex, prevIndex, restIsOptional, stopMessage, teachableTours } from '../tourLogic';

const step = (id: string, target: string | null, more: Partial<TourStep> = {}): TourStep => ({
  id, title: id, body: id, target, action: 'info', require: false, navigates: false, optional: false, ...more,
});
const tour = (id: string, pages: string[], steps: TourStep[]): Tour => ({
  id, group: 'g', groupLabel: 'g', title: id, summary: '', pages, steps,
});
const on = (...ids: string[]) => (s: TourStep) => !!s.target && ids.includes(s.target);

describe('เลือกบทที่สอนได้', () => {
  const apply = tour('apply', ['rider'], [step('0', null), step('1', 'apply.name')]);
  const use = tour('use', ['rider'], [step('0', null), step('1', 'use.online')]);
  const cards = tour('cards', ['rider'], [step('0', null)]);

  it('ต้องตรงจอ และมีจุดชี้อยู่บนจออย่างน้อย 1 จุด', () => {
    expect(isTourScreen(apply, 'rider')).toBe(true);
    expect(isTourScreen(apply, 'rider-jobs')).toBe(false);
    expect(teachableTours([apply, use, cards], 'rider', (id) => id === 'use.online').map((t) => t.id)).toEqual(['use', 'cards']);
    expect(teachableTours([apply, use], 'shop', () => true)).toEqual([]);
  });
});

describe('ขั้นถัดไป / ก่อนหน้า', () => {
  const steps = [
    step('intro', null),
    step('empty', 'empty', { optional: true }),
    step('items', 'items', { optional: true }),
    step('must', 'must'),
    step('end', 'end', { optional: true }),
  ];

  it('ขั้น optional ที่ไม่มีบนจอไม่ถูกนำมาสอน', () => {
    expect(nextIndex(steps, 0, on('items'))).toBe(2);
    expect(nextIndex(steps, 0, on())).toBe(3);
  });
  it('ขั้นที่ต้องมี ไม่ถูกเลยไปแม้ไม่อยู่บนจอ (ให้ตัวขับหยุดสอนเอง)', () => {
    expect(nextIndex(steps, 2, on())).toBe(3);
  });
  it('ไม่เหลือขั้นให้สอน = จบบท', () => {
    expect(nextIndex(steps, 3, on())).toBe(steps.length);
  });
  it('เพิ่งแตะ จอยังเปลี่ยนไม่เสร็จ = ยังไม่ตัดสิน', () => {
    expect(nextIndex(steps, 0, on(), true)).toBe(1);
  });
  it('ย้อนได้เฉพาะจุดที่ยังอยู่บนจอ', () => {
    expect(prevIndex(steps, 3, on('empty'))).toBe(1);
    expect(prevIndex(steps, 3, on())).toBe(0);
    expect(prevIndex(steps, 4, on())).toBe(-1);
    expect(prevIndex(steps, 0, on())).toBe(-1);
  });
});

describe('ผลของการแตะ', () => {
  const steps = [
    step('next1', 'next1', { action: 'click' }),
    step('password', 'password', { action: 'input', require: true }),
    step('next2', 'next2', { action: 'click' }),
    step('opt', 'opt', { optional: true }),
  ];

  it('ฟอร์มยังไม่ผ่าน (ช่องรหัสผ่านยังไม่โผล่) = ยังไม่ไปต่อ', () => {
    expect(clickOutcome(steps, 0, on('next1'))).toBe('wait');
    expect(clickOutcome(steps, 0, on('password'))).toBe('pass');
  });
  it('ที่เหลือเป็น optional ทั้งหมดและไม่โผล่ = รอ แล้วรู้ว่าไม่ใช่ฟอร์มผิด', () => {
    expect(clickOutcome(steps, 2, on())).toBe('wait');
    expect(restIsOptional(steps, 2)).toBe(true);
    expect(restIsOptional(steps, 0)).toBe(false);
  });
  it('ขั้นสุดท้าย หรือขั้นถัดไปไม่มีจุดชี้ = ผ่าน', () => {
    expect(clickOutcome(steps, 3, on())).toBe('pass');
    expect(clickOutcome([steps[0], step('card', null)], 0, on())).toBe('pass');
  });
});

describe('ข้อความตอนหยุดสอนเอง', () => {
  it('ทุกเหตุผลมีข้อความ ไม่มีอีโมจิ และบอกชื่อขั้นที่ไม่ตรง', () => {
    for (const r of ['screen-left', 'screen-opened', 'target-missing', 'target-lost'] as const) {
      const m = stopMessage(r, 'ราคา', true);
      expect(m.title + m.body).not.toMatch(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}]/u);
      expect(m.body.length).toBeGreaterThan(10);
    }
    expect(stopMessage('target-missing', 'ราคา', false).body).toContain('ราคา');
  });
});
