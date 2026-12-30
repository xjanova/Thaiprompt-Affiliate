/**
 * ข้อความที่มาถึงตอนเปิดแอปอยู่ — ออเดอร์/ไรเดอร์ต้องแสดงพร้อมเสียงบนช่องที่ส่งมา ไม่ใช่กล่องเงียบ
 *
 * รัน: npx jest components/alerts/__tests__/foregroundAlert.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { LOCAL_ALERT_MARK, planForegroundNotification, type IncomingNotification } from '../foregroundAlert';

/** ข้อความ FCM data-only รูปเดียวกับที่ expo-notifications ส่งให้ JS (RemoteMessageSerializer + mapNotification) */
const push = (
  data: Record<string, unknown>,
  channelId: string | undefined,
  extra: { sound?: string; notification?: unknown } = {}
): IncomingNotification => ({
  request: {
    identifier: '0:1766@fcm',
    content: { title: 'มีออเดอร์ใหม่', body: 'ยอด 120 บาท', data },
    trigger: {
      type: 'push',
      remoteMessage: { data: { channelId, sound: extra.sound }, notification: extra.notification ?? null },
    },
  },
});

const ORDER = { type: 'shop_order', role: 'seller', order_id: 9, voice: 'seller_new_order' };

describe('planForegroundNotification', () => {
  it('ออเดอร์ใหม่บนช่อง al_ → แสดงพร้อมเสียงบนช่องเดิม data ครบ ไม่มีกล่องซ้อน', () => {
    const plan = planForegroundNotification(push(ORDER, 'al_seller_new_order', { sound: 'np_seller_new_order.wav' }), 'android');
    expect(plan).toEqual({
      action: 'present',
      dialogToo: false,
      alert: {
        identifier: 'np-0:1766@fcm',
        title: 'มีออเดอร์ใหม่',
        body: 'ยอด 120 บาท',
        data: ORDER,
        channelId: 'al_seller_new_order',
        sound: 'np_seller_new_order.wav',
      },
    });
  });

  it('เซิร์ฟเวอร์รุ่นเดิมส่งช่อง np_ หรือ orders → ใช้ช่องนั้น', () => {
    const np = planForegroundNotification(push(ORDER, 'np_seller_new_order'), 'android');
    expect(np.action === 'present' && np.alert.channelId).toBe('np_seller_new_order');
    const orders = planForegroundNotification(push({ type: 'rider_job_offer', job_id: 3 }, 'orders'), 'android');
    expect(orders.action === 'present' && [orders.alert.channelId, orders.alert.sound, orders.dialogToo]).toEqual(['orders', 'default', false]);
  });

  it('ปิดเสียงน้องพร้อม (ช่อง default ไม่เด้งบนจอ) → มีเสียงและยังมีกล่องข้อความ', () => {
    const plan = planForegroundNotification(push({ ...ORDER, voice: 'buyer_rider_arrived' }, 'default'), 'android');
    expect(plan.action === 'present' && plan.dialogToo).toBe(true);
  });

  it('ลูกค้าโทรเข้าร้าน → เด้งพร้อมเสียงกริ่ง · รับที่เครื่องอื่นแล้ว → เอาออกจากถาดเงียบๆ', () => {
    const data = { type: 'order_call', event: 'ringing', order_type: 'inquiry', call_id: 42 };
    const ringing = planForegroundNotification(push(data, 'incoming_call', { sound: 'incoming_call.wav' }), 'android');
    expect(ringing.action === 'present' && [ringing.alert.channelId, ringing.alert.sound, ringing.dialogToo]).toEqual([
      'incoming_call', 'incoming_call.wav', false,
    ]);

    const settled = push({ ...data, event: 'settled' }, 'call_done');
    (settled.request!.trigger as { remoteMessage: { data: Record<string, unknown> } }).remoteMessage.data.tag = 'shop-call-42';
    expect(planForegroundNotification(settled, 'android')).toEqual({ action: 'clear', identifiers: ['shop-call-42', 'np-shop-call-42'] });
  });

  it('แจ้งเตือนที่แอปแสดงเอง / เสียงทดสอบ → ไม่จัดการซ้ำ', () => {
    const local: IncomingNotification = {
      request: { identifier: 'x', content: { title: 'ก', data: { ...ORDER, [LOCAL_ALERT_MARK]: 1 } }, trigger: { channelId: 'al_seller_new_order' } },
    };
    expect(planForegroundNotification(local, 'android')).toEqual({ action: 'ignore' });
    expect(planForegroundNotification(local, 'ios')).toEqual({ action: 'ignore' });
    expect(planForegroundNotification(push({ type: 'voice_preview' }, 'np_seller_new_order'), 'android')).toEqual({ action: 'ignore' });
  });

  it('เรื่องอื่น / iPhone / ข้อความที่ระบบแสดงเสียงให้แล้ว → กล่องข้อความแบบเดิม', () => {
    expect(planForegroundNotification(push({ type: 'ticket' }, 'messages'), 'android')).toEqual({ action: 'dialog' });
    expect(planForegroundNotification(push(ORDER, 'al_seller_new_order'), 'ios')).toEqual({ action: 'dialog' });
    expect(planForegroundNotification(push(ORDER, 'al_seller_new_order', { notification: { title: 'ก' } }), 'android')).toEqual({ action: 'dialog' });
  });

  it('ข้อความผิดรูปไม่ทำให้ล้ม', () => {
    expect(planForegroundNotification({}, 'android')).toEqual({ action: 'dialog' });
    expect(planForegroundNotification({ request: null }, 'android')).toEqual({ action: 'dialog' });
    expect(planForegroundNotification({ request: { content: { data: 'x' }, trigger: 5 } }, 'android')).toEqual({ action: 'dialog' });
  });
});
