/**
 * ทดสอบข้อความ/ปุ่มของใบสมัครไรเดอร์ที่รอตรวจ — ต้องบอกให้ยืนยันตัวตนเมื่อแอดมินยังอนุมัติไม่ได้
 *
 * รัน: npx jest components/rider/__tests__/pendingRider.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { pendingRiderMessage, pendingRiderTodo } from '../pendingRider';

describe('pendingRiderTodo', () => {
  it('ยังไม่ยืนยันตัวตน = ต้องทำ', () => {
    expect(pendingRiderTodo({ status: 'pending', approval_blockers: ['KYC_REQUIRED'], kyc: { status: 'not_submitted', verified: false } })).toEqual({
      kyc: 'needed',
      pdpa: false,
    });
  });

  it('ส่งแล้วรอเจ้าหน้าที่ = reviewing', () => {
    expect(pendingRiderTodo({ status: 'pending', approval_blockers: ['KYC_REQUIRED'], kyc: { status: 'pending', verified: false } }).kyc).toBe('reviewing');
  });

  it('server รุ่นเก่าไม่ส่งช่องนี้ / สถานะอื่น = ไม่ต้องทำ', () => {
    expect(pendingRiderTodo({ status: 'pending' })).toEqual({ kyc: 'none', pdpa: false });
    expect(pendingRiderTodo({ status: 'approved', approval_blockers: ['KYC_REQUIRED'] })).toEqual({ kyc: 'none', pdpa: false });
  });
});

describe('pendingRiderMessage', () => {
  it('เอกสารขาดมาก่อน แล้ว PDPA แล้วยืนยันตัวตน', () => {
    expect(pendingRiderMessage(2, { kyc: 'needed', pdpa: true })).toContain('เอกสารอีก 2');
    expect(pendingRiderMessage(0, { kyc: 'needed', pdpa: true })).toContain('PDPA');
    expect(pendingRiderMessage(0, { kyc: 'needed', pdpa: false })).toContain('เหลือยืนยันตัวตน');
    expect(pendingRiderMessage(0, { kyc: 'none', pdpa: false })).toContain('ทีมงานกำลังตรวจ');
  });
});
