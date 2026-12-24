/**
 * ข้อความภาษีตอนถอนของไรเดอร์ — ใช้อัตราจาก server เท่านั้น · server รุ่นเก่า/โหลดไม่ได้ = ไม่แสดง
 *
 * รัน: npx jest components/rider/__tests__/RiderTaxNote.test.tsx
 */

import { afterEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import TestRenderer, { act } from 'react-test-renderer';

const mockInfo = jest.fn<() => Promise<unknown>>();
jest.mock('@/services/api/accountApi', () => ({ getWithdrawInfo: () => mockInfo() }));
jest.mock('@/components/rider/RiderVisuals', () => ({ NoticeCard: () => null }));

import { NoticeCard } from '@/components/rider/RiderVisuals';
import { RiderTaxNote } from '../RiderTaxNote';

let r: TestRenderer.ReactTestRenderer;
const mount = async () => {
  await act(async () => {
    r = TestRenderer.create(<RiderTaxNote />);
  });
  return r.root.findAllByType(NoticeCard as never);
};
const rule = { source: 'rider', label: 'รายได้ไรเดอร์', rate: 1.5, platform_rate: 1.5, reason: '', is_yours: true };

describe('RiderTaxNote', () => {
  afterEach(async () => {
    await act(async () => {
      r.unmount();
    });
  });

  it('ใช้เหตุผลจาก server · ไม่มีเหตุผล = เขียนจากอัตราที่ส่งมา', async () => {
    mockInfo.mockResolvedValueOnce({ success: true, data: { tax_policy: [{ ...rule, reason: 'เหตุผลจากระบบ' }] } });
    expect((await mount())[0].props).toMatchObject({ title: 'ภาษีตอนถอนเงิน: หัก 1.5%', message: 'เหตุผลจากระบบ' });
    await act(async () => r.unmount());
    mockInfo.mockResolvedValueOnce({ success: true, data: { tax_policy: [rule] } });
    expect((await mount())[0].props.message).toBe('คุณจ่าย 1.5% แพลตฟอร์มออกให้อีก 1.5%');
  });

  it('server รุ่นเก่า / โหลดไม่ได้ → ไม่แสดงอะไร', async () => {
    mockInfo.mockResolvedValueOnce({ success: true, data: { tax_policy: [] } });
    expect(await mount()).toHaveLength(0);
    await act(async () => r.unmount());
    mockInfo.mockResolvedValueOnce({ success: false, code: 'NETWORK_ERROR', message: 'x' });
    expect(await mount()).toHaveLength(0);
  });
});
