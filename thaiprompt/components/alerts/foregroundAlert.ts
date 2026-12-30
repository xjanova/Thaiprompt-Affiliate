/**
 * แจ้งเตือนที่มาถึงตอนเปิดแอปค้างอยู่ — ตัดสินว่าต้องแสดงเองพร้อมเสียงไหม (ส่วนคำนวณล้วน ไม่แตะ native)
 *
 * ข้อความ FCM ของเราเป็นแบบ data-only: แอปอยู่เบื้องหลัง = expo-notifications แสดงให้ตามช่องที่ระบุมา
 * แต่แอปอยู่หน้าจอ = ไม่แสดงและไม่มีเสียงเลย แค่บอก JS ว่ามีข้อความมา → แอปต้องแสดงเอง
 */

import { CALL_CHANNEL_ID, CALL_DONE_CHANNEL_ID } from '@/constants/callAlert';
import { VOICE_ALERT_CLIPS, voiceSoundFile } from '@/constants/voiceAlerts';

type AlertData = Record<string, unknown>;

/** เครื่องหมายใน data ของแจ้งเตือนที่แอปแสดงเอง — กลับเข้ามาที่ตัวฟังอีกรอบต้องไม่จัดการซ้ำ */
export const LOCAL_ALERT_MARK = 'np_local';

export interface ForegroundAlert {
  /** รหัสในถาดแจ้งเตือน — รหัสเดิม = แทนที่รายการเดิมแล้วดังซ้ำ */
  identifier: string;
  title: string;
  body: string;
  data: AlertData;
  /** ช่องแจ้งเตือน Android ที่เซิร์ฟเวอร์ระบุมา (null = ไม่ระบุ) */
  channelId: string | null;
  /** ไฟล์เสียง (มีผลเฉพาะ iOS และ Android ก่อนมีช่องแจ้งเตือน) */
  sound: string;
}

/** รูปของ notification ที่ใช้จริง (ชุดย่อยของ expo-notifications — เทสต์สร้างเองได้) */
export interface IncomingNotification {
  request?: {
    identifier?: string;
    content?: { title?: string | null; body?: string | null; data?: unknown } | null;
    trigger?: unknown;
  } | null;
}

export type ForegroundPlan =
  /** ไม่ต้องทำอะไร (แจ้งเตือนที่แอปแสดงเอง / เสียงทดสอบ) */
  | { action: 'ignore' }
  /** เอารายการเดิมออกจากถาดแจ้งเตือน (สายที่ไม่ต้องรับแล้ว) */
  | { action: 'clear'; identifiers: string[] }
  /** กล่องข้อความแบบเดิม */
  | { action: 'dialog' }
  /** แสดงพร้อมเสียง · dialogToo = ช่องนี้ไม่เด้งบนจอเอง จึงแสดงกล่องข้อความด้วย */
  | { action: 'present'; alert: ForegroundAlert; dialogToo: boolean };

const asRecord = (value: unknown): AlertData =>
  value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as AlertData) : {};

const asText = (value: unknown): string | null => (typeof value === 'string' && value.trim() !== '' ? value.trim() : null);

const knownVoice = (value: unknown): string | null => {
  const key = asText(value);
  return key && VOICE_ALERT_CLIPS.some((clip) => clip.key === key) ? key : null;
};

export const isLocalAlert = (data: unknown): boolean => {
  const mark = asRecord(data)[LOCAL_ALERT_MARK];
  return mark === 1 || mark === '1' || mark === true;
};

/** ช่องออเดอร์/ไรเดอร์ที่ตั้งให้มีเสียงและเด้งบนจอ */
const popsOnScreen = (channelId: string | null): boolean =>
  channelId !== null && (/^(al|np)_/.test(channelId) || channelId === 'orders' || channelId === CALL_CHANNEL_ID);

/**
 * ข้อความที่เพิ่งมาถึงต้องทำอะไร
 *
 * iOS: ระบบแสดงแบนเนอร์พร้อมเสียงให้แล้ว (setNotificationHandler) → คงแบบเดิม
 */
export const planForegroundNotification = (notification: IncomingNotification, platform: string): ForegroundPlan => {
  const request = notification?.request;
  const data = asRecord(request?.content?.data);
  if (isLocalAlert(data) || data.type === 'voice_preview') return { action: 'ignore' };

  const trigger = asRecord(request?.trigger);
  const remote = asRecord(trigger.remoteMessage);
  // มีบล็อก notification มาด้วย = expo-notifications แสดงพร้อมเสียงให้แล้ว แสดงเองอีกจะดังสองครั้ง
  if (platform !== 'android' || trigger.type !== 'push' || remote.notification) return { action: 'dialog' };

  const push = asRecord(remote.data);
  const channelId = asText(push.channelId);
  const voice = knownVoice(data.voice);
  // 📞 สายที่รับ/จบไปแล้ว: แค่เอารายการสายเข้าออกจากถาด ไม่ต้องรบกวนคนที่เปิดแอปอยู่
  if (channelId === CALL_DONE_CHANNEL_ID) {
    const tag = asText(push.tag);
    return tag ? { action: 'clear', identifiers: [tag, `np-${tag}`] } : { action: 'ignore' };
  }
  const pops = popsOnScreen(channelId);
  if (!pops && !voice) return { action: 'dialog' };

  return {
    action: 'present',
    dialogToo: !pops,
    alert: {
      identifier: `np-${asText(request?.identifier) ?? asText(remote.messageId) ?? String(Date.now())}`,
      title: asText(request?.content?.title) ?? 'แจ้งเตือน',
      body: asText(request?.content?.body) ?? '',
      data,
      channelId,
      sound: asText(push.sound) ?? (voice ? voiceSoundFile(voice) : 'default'),
    },
  };
};
