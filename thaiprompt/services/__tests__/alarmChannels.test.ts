/**
 * ช่องแจ้งเตือนสำคัญ al_* และการแสดงแจ้งเตือนตอนเปิดแอปอยู่ (จำลอง expo-notifications ฝั่ง Android)
 *
 * รัน: npx jest services/__tests__/alarmChannels.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

type Options = Record<string, any>;
const mockChannels = new Map<string, Options>();
const mockScheduled: Options[] = [];
const mockState = { status: 'granted', failChannel: '', missingAfterCreate: '' };
const mockSecure = new Map<string, string>();

jest.mock('react-native', () => ({ Platform: { OS: 'android', Version: 34 } }));
jest.mock('expo-device', () => ({ isDevice: true, modelName: 'Test' }));
jest.mock('expo-constants', () => ({ __esModule: true, default: { expoConfig: {} } }));
jest.mock('expo-application', () => ({ nativeApplicationVersion: '3.403.0', nativeBuildVersion: '60' }));
jest.mock('expo-secure-store', () => ({
  getItemAsync: async (key: string) => mockSecure.get(key) ?? null,
  setItemAsync: async (key: string, value: string) => {
    mockSecure.set(key, value);
  },
  deleteItemAsync: async (key: string) => {
    mockSecure.delete(key);
  },
}));
jest.mock('../api', () => ({ registerPushToken: async () => ({ success: true }), removePushToken: async () => ({ success: true }) }));
jest.mock('expo-notifications', () => ({
  AndroidImportance: { NONE: 2, LOW: 4, DEFAULT: 5, HIGH: 6, MAX: 7 },
  AndroidAudioUsage: { ALARM: 4, NOTIFICATION_EVENT: 10 },
  AndroidAudioContentType: { SPEECH: 1, SONIFICATION: 4 },
  AndroidNotificationVisibility: { PUBLIC: 1 },
  AndroidNotificationPriority: { MAX: 'max' },
  getPermissionsAsync: async () => ({ status: mockState.status }),
  requestPermissionsAsync: async () => ({ status: mockState.status }),
  getDevicePushTokenAsync: async () => ({ data: 'token' }),
  addPushTokenListener: () => ({ remove: () => {} }),
  setNotificationHandler: () => {},
  setNotificationChannelGroupAsync: async () => null,
  getNotificationChannelGroupAsync: async () => ({ isBlocked: false }),
  setNotificationChannelAsync: async (id: string, options: Options) => {
    if (id === mockState.failChannel) throw new Error('boom');
    // Android ไม่เปลี่ยนค่าของช่องที่มีอยู่แล้ว
    if (!mockChannels.has(id)) mockChannels.set(id, { ...options, id, sound: options.sound ? 'custom' : 'default' });
    return mockChannels.get(id);
  },
  getNotificationChannelAsync: async (id: string) => mockChannels.get(id) ?? null,
  scheduleNotificationAsync: async (request: Options) => {
    mockScheduled.push(request);
    return request.identifier ?? 'id';
  },
}));

import { ALARM_KEYS, VOICE_ALERT_CLIPS } from '@/constants/voiceAlerts';
import {
  ensureNotificationChannels,
  getAlarmChannelHealth,
  getPushRegistrationState,
  presentLocalAlert,
  previewVoiceAlert,
  registerForPushNotifications,
} from '../notifications';

const ALERT = {
  identifier: 'np-order-shop-1',
  title: 'มีออเดอร์ใหม่',
  body: 'ยอด 120 บาท',
  data: { type: 'shop_order', order_id: 1 },
  channelId: 'al_seller_new_order',
  sound: 'np_seller_new_order.wav',
};

beforeEach(() => {
  mockChannels.clear();
  mockScheduled.length = 0;
  mockSecure.clear();
  mockState.status = 'granted';
  mockState.failChannel = '';
});

describe('ensureNotificationChannels', () => {
  it('สร้างช่อง al_ ผ่านเสียงปลุก ทะลุห้ามรบกวน และยังมีช่องเดิมครบ', async () => {
    await ensureNotificationChannels();
    for (const key of ALARM_KEYS) {
      const channel = mockChannels.get(`al_${key}`);
      expect(channel).toMatchObject({
        importance: 7,
        bypassDnd: true,
        lockscreenVisibility: 1,
        groupId: 'nongprom_alarm',
        audioAttributes: { usage: 4, contentType: 4 },
      });
    }
    for (const clip of VOICE_ALERT_CLIPS) {
      expect(mockChannels.get(`np_${clip.key}`)?.audioAttributes).toEqual({ usage: 10, contentType: 1 });
    }
    for (const id of ['default', 'important', 'orders', 'messages', 'promotions']) expect(mockChannels.has(id)).toBe(true);
  });

  it('ช่องหนึ่งสร้างไม่ได้ ช่องอื่นยังครบ', async () => {
    mockState.failChannel = 'default';
    await ensureNotificationChannels();
    expect(mockChannels.has('orders')).toBe(true);
    expect(mockChannels.has('al_rider_new_job')).toBe(true);
    expect(mockChannels.has('np_buyer_delivered')).toBe(true);
  });

  it('ไม่ต้องมีสิทธิ์แจ้งเตือนก็สร้างช่องรอไว้ได้', async () => {
    mockState.status = 'denied';
    await ensureNotificationChannels();
    expect(mockChannels.has('al_seller_new_order')).toBe(true);
  });
});

describe('getAlarmChannelHealth', () => {
  it('คืนค่าที่ผู้ใช้ปรับไว้จริง ไม่ใช่ค่าที่แอปขอ', async () => {
    mockChannels.set('al_seller_new_order', { id: 'al_seller_new_order', importance: 2, sound: null, bypassDnd: false });
    const { channels, groupBlocked } = await getAlarmChannelHealth();
    expect(groupBlocked).toBe(false);
    expect(channels.find((c) => c.key === 'seller_new_order')).toEqual({
      key: 'seller_new_order',
      exists: true,
      importance: 2,
      hasSound: false,
      bypassDnd: false,
    });
    expect(channels.find((c) => c.key === 'rider_new_job')).toMatchObject({ exists: true, importance: 7, hasSound: true, bypassDnd: true });
  });
});

describe('presentLocalAlert', () => {
  it('แสดงบนช่องที่ส่งมา พร้อมเครื่องหมายกันจัดการซ้ำ', async () => {
    await ensureNotificationChannels();
    expect(await presentLocalAlert(ALERT)).toBe(true);
    expect(mockScheduled).toHaveLength(1);
    expect(mockScheduled[0]).toMatchObject({
      identifier: 'np-order-shop-1',
      content: { title: 'มีออเดอร์ใหม่', data: { type: 'shop_order', order_id: 1, np_local: 1 } },
      trigger: { channelId: 'al_seller_new_order' },
    });
  });

  it('ช่องที่เครื่องไม่มี → ใช้ช่องออเดอร์ (ไม่งั้น Android ไม่แสดงเลย)', async () => {
    expect(await presentLocalAlert({ ...ALERT, channelId: 'al_future_clip' })).toBe(true);
    expect(mockScheduled[0].trigger).toEqual({ channelId: 'orders' });
  });

  it('ไม่มีสิทธิ์ / ผู้ใช้ปิดช่อง → บอกว่าแสดงไม่ได้ ไม่เงียบหาย', async () => {
    mockState.status = 'denied';
    expect(await presentLocalAlert(ALERT)).toBe(false);
    mockState.status = 'granted';
    mockChannels.set('al_seller_new_order', { id: 'al_seller_new_order', importance: 2 });
    expect(await presentLocalAlert(ALERT)).toBe(false);
    expect(mockScheduled).toHaveLength(0);
  });
});

describe('previewVoiceAlert', () => {
  it('คลิปสำคัญทดสอบผ่านช่อง al_ คลิปอื่นผ่าน np_', async () => {
    await previewVoiceAlert('seller_new_order');
    await previewVoiceAlert('buyer_delivered');
    expect(mockScheduled.map((r) => r.trigger.channelId)).toEqual(['al_seller_new_order', 'np_buyer_delivered']);
  });
});

describe('getPushRegistrationState', () => {
  it('ยังไม่เคยลงทะเบียน = false · ระหว่างลงทะเบียน = null · สำเร็จ = true', async () => {
    expect(await getPushRegistrationState()).toBe(false);
    const pending = registerForPushNotifications();
    expect(await getPushRegistrationState()).toBeNull();
    expect(await pending).toBe('token');
    expect(await getPushRegistrationState()).toBe(true);
  });
});
