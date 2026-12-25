/**
 * ปุ่มบนแจ้งเตือน — "รับงาน" ของไรเดอร์ / "รับ 15 นาที" ของร้าน (2026-12-25)
 *
 * กดปุ่ม → แอปเปิดหน้างาน/ออเดอร์ใบนั้น แล้วรับให้ทันทีที่โหลดเสร็จ (ผ่านทางเดียวกับปุ่มในหน้า: ตรวจสิทธิ์ตำแหน่ง ยอดค้ำ ฯลฯ ครบ)
 *
 * "จะรับให้เอง" จำไว้ในหน่วยความจำของแอปเท่านั้น ไม่ผ่าน URL
 * → ลิงก์จากข้างนอก (thaiprompt://…) สั่งให้แอปกดรับแทนผู้ใช้ไม่ได้
 *
 * รหัสชุดปุ่มห้ามมี : หรือ - (ข้อกำหนดของ expo-notifications) และต้องตรงกับ ExpoPushService::actionCategoryFor()
 */

import { orderAlarmRefFrom } from './orderAlarm';

export const NOTIFICATION_CATEGORY = {
  riderOffer: 'rider_job_offer',
  freshOrder: 'fm_new_order',
  shopOrder: 'shop_new_order',
} as const;

export const ACTION_ACCEPT = 'accept';
export const ACTION_OPEN = 'open';
/** ปุ่มบนแจ้งเตือนของร้านตลาดไทยพร้อม — ปรับเพิ่มเวลาได้ในการ์ดออเดอร์ */
export const QUICK_ACCEPT_MINUTES = 15;

export interface NotificationCategorySpec {
  id: string;
  actions: Array<{ identifier: string; buttonTitle: string }>;
}

const spec = (id: string, accept: string): NotificationCategorySpec => ({
  id,
  actions: [
    { identifier: ACTION_ACCEPT, buttonTitle: accept },
    { identifier: ACTION_OPEN, buttonTitle: 'ดูก่อน' },
  ],
});

export const NOTIFICATION_CATEGORIES: readonly NotificationCategorySpec[] = [
  spec(NOTIFICATION_CATEGORY.riderOffer, 'รับงาน'),
  spec(NOTIFICATION_CATEGORY.freshOrder, `รับ ${QUICK_ACCEPT_MINUTES} นาที`),
  spec(NOTIFICATION_CATEGORY.shopOrder, 'รับออเดอร์'),
];

export type PendingKind = 'rider_job' | 'fresh_order' | 'shop_order';

interface Target {
  category: string;
  kind: PendingKind;
  id: number;
}

const targetOf = (raw: unknown): Target | null => {
  if (raw === null || typeof raw !== 'object') return null;
  const data = raw as Record<string, unknown>;
  if (data.type === 'rider_job_offer') {
    const id = Number(data.job_id);
    return Number.isSafeInteger(id) && id > 0 ? { category: NOTIFICATION_CATEGORY.riderOffer, kind: 'rider_job', id } : null;
  }
  const order = orderAlarmRefFrom(data);
  if (!order) return null;
  return order.source === 'fresh-market'
    ? { category: NOTIFICATION_CATEGORY.freshOrder, kind: 'fresh_order', id: order.orderId }
    : { category: NOTIFICATION_CATEGORY.shopOrder, kind: 'shop_order', id: order.orderId };
};

/** ชุดปุ่มของแจ้งเตือนนี้ (null = ไม่มีปุ่ม) */
export const notificationCategoryFor = (data: unknown): string | null => targetOf(data)?.category ?? null;

/** กดปุ่มแล้วต้องไปถึงหน้างานภายในเวลานี้ ไม่งั้นไม่รับให้ (งาน/ออเดอร์อาจเปลี่ยนไปแล้ว) */
export const PENDING_TTL_MS = 60_000;

let pending: { kind: PendingKind; id: number; at: number } | null = null;

/** ผู้ใช้กดปุ่มไหนบนแจ้งเตือน · แตะตัวแจ้งเตือนเฉยๆ หรือ "ดูก่อน" = เปิดดูอย่างเดียว */
export const rememberNotificationAction = (actionIdentifier: unknown, data: unknown, now: number = Date.now()): void => {
  const target = actionIdentifier === ACTION_ACCEPT ? targetOf(data) : null;
  pending = target ? { kind: target.kind, id: target.id, at: now } : null;
};

/** หน้างาน/ออเดอร์โหลดเสร็จแล้ว ถามว่าต้องรับให้เลยไหม (ใช้ได้ครั้งเดียว) */
export const takeNotificationAccept = (kind: PendingKind, id: number, now: number = Date.now()): boolean => {
  if (!pending || pending.kind !== kind || pending.id !== id) return false;
  const fresh = now - pending.at <= PENDING_TTL_MS;
  pending = null;
  return fresh;
};

/** ออกจากระบบ → ของบัญชีเดิมห้ามค้าง */
export const clearNotificationAction = (): void => {
  pending = null;
};
