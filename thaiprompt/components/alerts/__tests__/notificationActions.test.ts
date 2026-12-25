/**
 * ปุ่ม "รับงาน" / "รับ 15 นาที" บนแจ้งเตือน — ปุ่มขึ้นกับข้อความไหน และกดแล้วรับให้ครั้งเดียว ถูกใบ ไม่ค้าง
 *
 * รัน: npx jest components/alerts/__tests__/notificationActions.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

import { openedOrderFrom } from '../orderAlarm';
import {
  NOTIFICATION_CATEGORIES,
  PENDING_TTL_MS,
  clearNotificationAction,
  notificationCategoryFor,
  rememberNotificationAction,
  takeNotificationAccept,
} from '../notificationActions';

const offer = { type: 'rider_job_offer', job_id: 7 };
const fresh = { type: 'fresh_market_order', role: 'seller', order_id: '12', voice: 'seller_new_order' };
const shop = { type: 'shop_order', role: 'seller', order_id: 34, voice: 'seller_order_urgent' };

beforeEach(() => clearNotificationAction());

describe('ชุดปุ่ม', () => {
  it('มีเฉพาะงานใหม่กับออเดอร์ที่รอร้านกดรับ', () => {
    expect(notificationCategoryFor(offer)).toBe('rider_job_offer');
    expect(notificationCategoryFor(fresh)).toBe('fm_new_order');
    expect(notificationCategoryFor(shop)).toBe('shop_new_order');
    for (const data of [null, 'x', {}, { ...fresh, role: 'buyer' }, { ...fresh, voice: undefined }, { type: 'rider_job_offer' }, { ...offer, job_id: -1 }]) {
      expect(notificationCategoryFor(data)).toBeNull();
    }
  });

  it('รหัสไม่มีตัวที่ expo-notifications ห้าม', () => {
    NOTIFICATION_CATEGORIES.forEach((c) => expect(c.id).toMatch(/^[a-z_]+$/));
  });
});

describe('กดปุ่มแล้วรับให้', () => {
  it('ใช้ได้ครั้งเดียว และเฉพาะใบที่กด', () => {
    rememberNotificationAction('accept', offer, 1000);
    expect(takeNotificationAccept('rider_job', 8, 1000)).toBe(false);
    expect(takeNotificationAccept('fresh_order', 7, 1000)).toBe(false);
    expect(takeNotificationAccept('rider_job', 7, 1000)).toBe(true);
    expect(takeNotificationAccept('rider_job', 7, 1000)).toBe(false);
  });

  it('แตะตัวแจ้งเตือน / ดูก่อน = เปิดดูอย่างเดียว และล้างของที่กดไว้ก่อนหน้า', () => {
    rememberNotificationAction('accept', fresh, 1000);
    rememberNotificationAction('expo.modules.notifications.actions.DEFAULT', fresh, 1001);
    expect(takeNotificationAccept('fresh_order', 12, 1002)).toBe(false);
    rememberNotificationAction('open', shop, 1000);
    expect(takeNotificationAccept('shop_order', 34, 1000)).toBe(false);
  });

  it('ไปถึงหน้างานช้าเกินไป / ออกจากระบบ = ไม่รับให้', () => {
    rememberNotificationAction('accept', shop, 1000);
    expect(takeNotificationAccept('shop_order', 34, 1000 + PENDING_TTL_MS + 1)).toBe(false);
    rememberNotificationAction('accept', shop, 1000);
    clearNotificationAction();
    expect(takeNotificationAccept('shop_order', 34, 1000)).toBe(false);
  });
});

it('เปิดกระดานค้างไว้ = ยังไม่นับว่าเปิดดูออเดอร์ เสียงเตือนต้องดังต่อ', () => {
  expect(openedOrderFrom('/merchant/board', '12')).toBeNull();
});
