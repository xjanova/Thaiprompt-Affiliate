/**
 * ทดสอบตัวกรองเนื้อหาตามนโยบาย Google Play (แจ้งเตือน + รายการกระเป๋าเงิน)
 * ใช้ข้อมูลรูปแบบเดียวกับที่ server ส่งจริง (user_notifications + wallet transactions)
 */

import { describe, expect, it } from '@jest/globals';
import {
  isRestrictedNotification,
  walletReferenceLabel,
  walletTransactionTitle,
} from '../storePolicy';

describe('isRestrictedNotification', () => {
  it('ซ่อนแจ้งเตือนคอมมิชชั่นที่ server แปลงเป็น type wallet แล้ว', () => {
    expect(
      isRestrictedNotification({
        type: 'wallet',
        title: 'ได้รับคอมมิชชั่น',
        body: 'คุณได้รับคอมมิชชั่นจำนวน 50.00 THB',
        data: { amount: 50, currency: 'THB', source_notification_id: 9, source_type: 'commission' },
      })
    ).toBe(true);
  });

  it('ซ่อน push payload ที่ type เป็นระบบเครือข่าย', () => {
    expect(isRestrictedNotification({ title: 'ยินดีด้วย', body: 'คุณได้เลื่อนขั้น', data: { type: 'rank_up' } })).toBe(true);
    expect(isRestrictedNotification({ title: 'แจ้งเตือน', body: '', data: { type: 'mlm_team_transfer' } })).toBe(true);
  });

  it('แจ้งเตือนงานไรเดอร์/ออเดอร์/ถอนเงินยังแสดงตามปกติ', () => {
    expect(isRestrictedNotification({ type: 'rider', title: 'มีงานใหม่ใกล้คุณ', body: 'ค่าส่ง 45 บาท' })).toBe(false);
    expect(isRestrictedNotification({ type: 'order', title: 'ร้านยืนยันออเดอร์แล้ว', data: { source_type: 'fresh_market_order' } })).toBe(false);
    expect(isRestrictedNotification({ type: 'wallet', title: 'โอนเงินถอนเรียบร้อย', data: { source_type: 'withdrawal_completed' } })).toBe(false);
  });
});

describe('งานของผู้จัดการเขต', () => {
  it('งาน/ประกาศจาก CEO ต้องเห็น แต่โบนัส leadership และถ้อยคำต้องห้ามยังซ่อน', () => {
    expect(isRestrictedNotification({ type: 'system', title: 'งานใหม่: ตรวจร้าน', data: { source_type: 'leadership_task' } })).toBe(false);
    expect(isRestrictedNotification({ type: 'leadership_announcement', title: 'ประกาศ: วันหยุด' })).toBe(false);
    expect(isRestrictedNotification({ type: 'leadership_bonus', title: 'ยอดเข้า' })).toBe(true);
    expect(isRestrictedNotification({ type: 'leadership_task', title: 'งานใหม่: เพิ่มดาวน์ไลน์' })).toBe(true);
  });
});

describe('walletTransactionTitle', () => {
  it('คอมมิชชั่นหลายชั้น → ค่าแนะนำ', () => {
    expect(walletTransactionTitle('จ่ายคอมมิชชั่นดูดวง L2', 'App\Models\FortuneCommission', true)).toBe('ค่าแนะนำ');
    expect(walletTransactionTitle('คอมมิชชัน', 'commission', true)).toBe('ค่าแนะนำ');
    expect(walletTransactionTitle('หักคืนคอมมิชชั่น', 'mlm_commission_clawback', false)).toBe('ปรับยอดค่าแนะนำ');
  });

  it('ค่าบริหารสายงานจากส่วนแบ่ง GP (จดเป็นรายการของออเดอร์) → ค่าแนะนำ', () => {
    expect(walletTransactionTitle('ค่าบริหารสายงาน ชั้น 2 ออเดอร์ #TP123', 'App\\Models\\Order', true)).toBe('ค่าแนะนำ');
    expect(walletTransactionTitle('ส่วนแบ่ง GP (CEO) ออเดอร์ #TP123', 'App\\Models\\Order', true)).toBe('ส่วนแบ่ง GP (CEO) ออเดอร์ #TP123');
  });

  it('รายการปกติไม่เปลี่ยน', () => {
    expect(walletTransactionTitle('ค่าส่งงาน #123', 'rider_job', true)).toBe('ค่าส่งงาน #123');
    expect(walletTransactionTitle('ชำระคำสั่งซื้อ #A1', 'order', false)).toBe('ชำระคำสั่งซื้อ #A1');
  });
});

describe('walletReferenceLabel', () => {
  it('ไม่แสดงชื่อคลาสดิบของ server', () => {
    expect(walletReferenceLabel('App\Models\FortuneCommission', true)).toBe('ค่าแนะนำ');
    expect(walletReferenceLabel('CoinExchangeRequest', false)).toBe('รายจ่าย');
    expect(walletReferenceLabel('withdrawal', false)).toBe('ถอนเงิน');
    expect(walletReferenceLabel(undefined, true)).toBe('รายรับ');
  });

  it('เงินประกันไรเดอร์ไม่ใช่การเติมเงิน', () => {
    expect(walletReferenceLabel('rider_deposit', false)).toBe('เงินประกันไรเดอร์');
    expect(walletReferenceLabel('rider_deposit_topup', false)).toBe('เงินประกันไรเดอร์');
    expect(walletReferenceLabel('rider_deposit_refund', true)).toBe('คืนเงินประกันไรเดอร์');
    expect(walletReferenceLabel('wallet_topup', true)).toBe('เติมเงิน');
  });

  it('เงินคืนจากคำขอถอนที่ยกเลิก', () => {
    expect(walletReferenceLabel('withdrawal_refund', true)).toBe('คืนเงินคำขอถอน');
    expect(walletReferenceLabel('withdrawal_request', false)).toBe('ถอนเงิน');
  });
});
