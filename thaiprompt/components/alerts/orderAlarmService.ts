/**
 * ต่อ OrderAlarm / แจ้งเตือนหน้าจอ เข้ากับของจริง (expo-notifications + API ของร้าน)
 *
 * ทำไมใช้แจ้งเตือนในเครื่องซ้ำๆ ไม่ใช้ expo-audio:
 * แจ้งเตือนบนช่อง al_ เล่นผ่านเสียงปลุกของ Android จึงดังแม้ปิดเสียง/สั่นอยู่ และผ่านโหมดห้ามรบกวนได้เมื่ออนุญาต
 * ส่วน expo-audio เล่นผ่านเสียงสื่อ — ผู้ใช้ลดเสียงสื่อไว้ก็ไม่ได้ยิน และโหมดห้ามรบกวนบางแบบปิดได้
 */

import { Platform } from 'react-native';
import { getSellerOrder } from '@/services/api/merchantApi';
import { getSellerStore } from '@/services/api/sellerStoreApi';
import { getFmSellerOrder, getFmSellerPresence } from '@/services/api/taladsodSellerApi';
import type { ApiFailure } from '@/services/api/client';
import { dismissAlerts, getPresentedAlerts, presentLocalAlert } from '@/services/notifications';
import { planForegroundNotification, type IncomingNotification } from './foregroundAlert';
import {
  OrderAlarm,
  RESUME_MS,
  orderAlarmRefFrom,
  orderAlarmTrayId,
  type OrderAlarmEntry,
  type OrderAlarmRef,
  type OrderSource,
  type OrderWaitState,
} from './orderAlarm';

/** เวลาที่ออเดอร์เริ่มเตือน — แนบไว้ในแจ้งเตือน เผื่อแอปถูกปิดแล้วเปิดใหม่จะได้ไม่เริ่มนับ 10 นาทีใหม่ */
const STARTED_AT_KEY = 'np_started';
/** ท้ายข้อความเมื่อมีออเดอร์อื่นรออยู่ด้วย */
const OTHERS_PREFIX = '\nและยังมีอีก ';

/** ถามไม่ได้เพราะออเดอร์นี้ไม่ใช่ของบัญชีนี้แล้ว (เปลี่ยนบัญชี / ถูกลบ) = เลิกเตือน · เน็ตหลุด/เซิร์ฟเวอร์ช้า = ยังไม่รู้ */
const fromFailure = (failure: ApiFailure): OrderWaitState =>
  [401, 403, 404, 419].includes(failure.status) ? 'done' : 'unknown';

/** หลายออเดอร์ถามพร้อมกันในรอบเดียว → ถามสถานะร้านแค่ครั้งเดียว */
const closedRequests: Partial<Record<OrderSource, Promise<boolean>>> = {};
const shopClosed = (source: OrderSource): Promise<boolean> => {
  const running = closedRequests[source];
  if (running) return running;
  const ask = async (): Promise<boolean> => {
    if (source === 'shop') {
      const store = await getSellerStore();
      return store.success && !!store.data.order_block_reason;
    }
    const presence = await getFmSellerPresence();
    return presence.success && !presence.data.is_open;
  };
  const request = ask()
    // ถามไม่ได้ = ไม่ถือว่าปิด (ออเดอร์ยังรออยู่ ร้านต้องได้ยิน)
    .catch(() => false)
    .finally(() => {
      delete closedRequests[source];
    });
  closedRequests[source] = request;
  return request;
};

/** ออเดอร์นี้ยังรอร้านกดรับ และร้านยังเปิดอยู่ไหม (ถาม server ทุกครั้งก่อนดังซ้ำ) */
export const checkOrderWaiting = async (ref: OrderAlarmRef): Promise<OrderWaitState> => {
  const closed = shopClosed(ref.source);
  if (ref.source === 'shop') {
    const order = await getSellerOrder(ref.orderId);
    if (!order.success) return fromFailure(order);
    if (!order.data?.allowed_actions?.includes('confirm')) return 'done';
  } else {
    const order = await getFmSellerOrder(ref.orderId);
    if (!order.success) return fromFailure(order);
    if (order.data.order_status !== 'pending') return 'done';
  }
  return (await closed) ? 'closed' : 'waiting';
};

const ringOnce = (entry: OrderAlarmEntry, others: number): Promise<boolean> =>
  presentLocalAlert({
    identifier: orderAlarmTrayId(entry),
    title: entry.title,
    body: others > 0 ? `${entry.body}${OTHERS_PREFIX}${others} ออเดอร์ที่รอรับ` : entry.body,
    data: { ...entry.data, [STARTED_AT_KEY]: entry.startedAt },
    channelId: entry.channelId,
    sound: entry.sound,
  });

/** ตัวเตือนวนตัวเดียวของทั้งแอป */
export const orderAlarm = new OrderAlarm({
  now: () => Date.now(),
  setTimer: (fn, ms) => setTimeout(fn, ms),
  clearTimer: (timer) => clearTimeout(timer as ReturnType<typeof setTimeout>),
  check: checkOrderWaiting,
  ring: ringOnce,
  dismiss: (ids) => {
    dismissAlerts(ids).catch(() => {});
  },
});

/** หน้าออเดอร์กดรับ/ปฏิเสธแล้ว เรียกให้หยุดทันทีได้ (ไม่เรียกก็หยุดเองในรอบถัดไป เพราะถาม server ก่อนดังเสมอ) */
export const stopOrderAlarm = (source: OrderSource, orderId: number): void => orderAlarm.stop({ source, orderId });

/** แตะแจ้งเตือนของออเดอร์ = เห็นแล้ว → เลิกวน */
export const stopOrderAlarmForData = (data: unknown): void => {
  const ref = orderAlarmRefFrom(data);
  if (ref) orderAlarm.stop(ref);
};

/**
 * ข้อความเพิ่งมาถึงตอนเปิดแอปอยู่
 *
 * @returns 'dialog' = ให้ผู้เรียกแสดงกล่องข้อความแบบเดิม · 'handled' = จัดการแล้ว ไม่ต้องทำอะไรต่อ
 */
export const handleIncomingNotification = async (notification: IncomingNotification): Promise<'handled' | 'dialog'> => {
  const plan = planForegroundNotification(notification, Platform.OS);
  if (plan.action === 'ignore') return 'handled';
  if (plan.action === 'clear') {
    await dismissAlerts(plan.identifiers);
    return 'handled';
  }

  const content = notification.request?.content;
  const ref = orderAlarmRefFrom(content?.data);
  const startedAt = Date.now();
  let presented = false;

  if (plan.action === 'present') {
    presented = await presentLocalAlert(
      // ออเดอร์เดียวกัน = รายการเดียวในถาด (เสียงเตือนวนจะมาอัปเดตรายการนี้)
      ref ? { ...plan.alert, identifier: orderAlarmTrayId(ref), data: { ...plan.alert.data, [STARTED_AT_KEY]: startedAt } } : plan.alert
    );
  }

  // iOS: ระบบแสดงและเล่นเสียงครั้งแรกให้แล้ว · Android ที่แสดงไม่ได้ (ไม่มีสิทธิ์/ปิดช่อง) วนไปก็ไม่ดัง
  if (ref && (presented || Platform.OS === 'ios')) {
    orderAlarm.add({
      ...ref,
      title: content?.title || 'มีออเดอร์รอรับ',
      body: content?.body || 'กดรับออเดอร์ในแอปได้เลย',
      data: (content?.data as Record<string, unknown>) ?? {},
      channelId: plan.action === 'present' ? plan.alert.channelId : null,
      sound: plan.action === 'present' ? plan.alert.sound : soundOf(content?.data),
      trayIds: notification.request?.identifier ? [notification.request.identifier] : [],
      startedAt,
    });
  }

  return presented && plan.action === 'present' && !plan.dialogToo ? 'handled' : 'dialog';
};

const soundOf = (data: unknown): string => {
  const voice = (data as Record<string, unknown> | undefined)?.voice;
  return typeof voice === 'string' && voice ? `np_${voice}.wav` : 'default';
};

/**
 * เปิดแอป/กลับเข้าแอป: ออเดอร์ที่เตือนไว้ในถาดระหว่างแอปอยู่เบื้องหลังยังรอรับอยู่ → เตือนวนต่อ
 * (ถาม server ก่อนดังเสมอ ออเดอร์ที่รับไปแล้วจึงไม่ดัง แค่ถูกเก็บออกจากถาด)
 */
export const resumeOrderAlarmsFromTray = async (stillValid: () => boolean): Promise<void> => {
  const presented = await getPresentedAlerts();
  // เปลี่ยนบัญชี/ออกจากระบบไประหว่างอ่านถาด
  if (!stillValid()) return;
  for (const item of presented) {
    const content = item.request?.content;
    const data = content?.data as Record<string, unknown> | undefined;
    const ref = orderAlarmRefFrom(data);
    if (!ref) continue;
    const posted = Number(item.date) || 0;
    const trigger = item.request.trigger as { channelId?: string; remoteMessage?: { data?: Record<string, string> } } | null;
    orderAlarm.add(
      {
        ...ref,
        title: content?.title || 'มีออเดอร์รอรับ',
        // รายการในถาดอาจเป็นของเสียงเตือนวนรอบก่อน → ตัดท้าย "และยังมีอีก…" ออก ไม่ให้ต่อซ้ำ
        body: content?.body?.split(OTHERS_PREFIX)[0] || 'กดรับออเดอร์ในแอปได้เลย',
        data: data ?? {},
        channelId: trigger?.remoteMessage?.data?.channelId ?? trigger?.channelId ?? null,
        sound: soundOf(data),
        trayIds: [item.request.identifier],
        // บางระบบให้เวลาเป็นวินาที
        startedAt: Number(data?.[STARTED_AT_KEY]) || (posted > 0 && posted < 1e12 ? posted * 1000 : posted),
      },
      RESUME_MS
    );
  }
};
