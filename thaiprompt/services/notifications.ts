/**
 * Push Notification Service
 *
 * จัดการการตั้งค่าและรับ Push Notification
 * รองรับทั้ง Expo Push และ FCM
 *
 * v1.6.4 - แก้ไข crash หลังอนุญาต push notification
 * - ย้าย setNotificationHandler ไปใน function
 * - เพิ่ม flag ป้องกันการเรียกซ้ำ
 * - เพิ่ม error handling ทุกขั้นตอน
 */

import * as Notifications from 'expo-notifications';
import * as Device from 'expo-device';
import * as SecureStore from 'expo-secure-store';
import Constants from 'expo-constants';
import { Platform } from 'react-native';
import { registerPushToken, removePushToken } from './api';
import { APP_INFO } from '@/config/appConfig';
import { CALL_CHANNEL_ID, CALL_DONE_CHANNEL_ID, CALL_SOUND } from '@/constants/callAlert';
import { isRestrictedNotification } from '@/utils/storePolicy';
import {
  ALARM_CHANNEL_GROUP,
  ALARM_CHANNEL_GROUP_NAME,
  ALARM_KEYS,
  VOICE_ALERT_CLIPS,
  VOICE_CHANNEL_GROUP,
  alarmChannelId,
  isAlarmKey,
  voiceChannelId,
  voiceSoundFile,
  type AlarmKey,
} from '@/constants/voiceAlerts';
import { IMPORTANCE_NONE, type AlarmChannelState } from '@/components/alerts/alertHealth';
import { LOCAL_ALERT_MARK, type ForegroundAlert } from '@/components/alerts/foregroundAlert';
import { NOTIFICATION_CATEGORIES, notificationCategoryFor } from '@/components/alerts/notificationActions';

// Key สำหรับเก็บ device_id
const DEVICE_ID_STORAGE_KEY = 'device_id';
// Key สำหรับเก็บ push token ล่าสุดที่ลงทะเบียนกับ server (ใช้ถอดตอน logout)
const PUSH_TOKEN_STORAGE_KEY = 'push_token_registered';
// 🔊 สวิตช์เสียงน้องพร้อมของเครื่องนี้ ('0' = ปิด · ไม่มีค่า = เปิด)
const VOICE_ALERTS_STORAGE_KEY = 'voice_alerts_enabled';

/** เสียงน้องพร้อมเปิดอยู่ไหม (ค่าเริ่มต้น = เปิด) */
export const getVoiceAlertsEnabled = async (): Promise<boolean> => {
  try {
    return (await SecureStore.getItemAsync(VOICE_ALERTS_STORAGE_KEY)) !== '0';
  } catch {
    return true;
  }
};

/**
 * เปิด/ปิดเสียงน้องพร้อม → บอกเซิร์ฟเวอร์ทันที (ลงทะเบียน token ซ้ำพร้อมสวิตช์ใหม่)
 *
 * @returns true = เซิร์ฟเวอร์รับค่าแล้ว · false = เก็บในเครื่องแล้วแต่ยังส่งไม่ได้ (ส่งให้ตอนเปิดแอปครั้งหน้า)
 */
export const setVoiceAlertsEnabled = async (enabled: boolean): Promise<boolean> => {
  try {
    await SecureStore.setItemAsync(VOICE_ALERTS_STORAGE_KEY, enabled ? '1' : '0');
  } catch {
    // เก็บไม่ได้ก็ยังส่งค่าให้เซิร์ฟเวอร์รอบนี้
  }
  const token = await fetchPushToken().catch(() => null);
  if (!token) return false;
  return sendTokenToServer(token);
};

/**
 * push token + device_id ของเครื่องนี้ (ส่งไปกับ POST /logout เพื่อให้ server ถอด token)
 */
export const getPushIdentity = async (): Promise<{ token: string | null; deviceId: string | null }> => {
  let token: string | null = null;
  let deviceId: string | null = null;
  try {
    token = await SecureStore.getItemAsync(PUSH_TOKEN_STORAGE_KEY);
  } catch {
    token = null;
  }
  try {
    deviceId = await SecureStore.getItemAsync(DEVICE_ID_STORAGE_KEY);
  } catch {
    deviceId = null;
  }
  return { token, deviceId };
};

/** ลืม push token ในเครื่อง (หลัง logout / ลบบัญชี) — device_id เก็บไว้ใช้ต่อ */
export const clearStoredPushToken = async (): Promise<void> => {
  try {
    await SecureStore.deleteItemAsync(PUSH_TOKEN_STORAGE_KEY);
  } catch {
    // ไม่มีก็ไม่เป็นไร
  }
};

// =====================================================
// State
// =====================================================

let isNotificationHandlerSet = false;
let isRegistering = false;

/** ผู้ที่อยากรู้เมื่อการลงทะเบียนเครื่องเริ่ม/จบ (แถบเตือน "แจ้งเตือนพร้อมไหม") */
const registrationListeners = new Set<() => void>();
const setRegistering = (value: boolean): void => {
  isRegistering = value;
  registrationListeners.forEach((listener) => {
    try {
      listener();
    } catch {
      // ผู้ฟังพังหนึ่งรายไม่กระทบการลงทะเบียน
    }
  });
};

/** ฟังตอนการลงทะเบียนเครื่องเริ่ม/จบ */
export const addPushRegistrationListener = (listener: () => void): { remove: () => void } => {
  registrationListeners.add(listener);
  return { remove: () => registrationListeners.delete(listener) };
};

/**
 * เซิร์ฟเวอร์รู้จักเครื่องนี้แล้วไหม (เคยรับ token ของบัญชีนี้ — ออกจากระบบแล้วค่านี้ถูกล้าง)
 *
 * @returns null = กำลังลงทะเบียนอยู่ ยังตอบไม่ได้
 */
export const getPushRegistrationState = async (): Promise<boolean | null> => {
  try {
    if (await SecureStore.getItemAsync(PUSH_TOKEN_STORAGE_KEY)) return true;
  } catch {
    // อ่านไม่ได้ → ดูจากสถานะการลงทะเบียนแทน
  }
  return isRegistering ? null : false;
};

// =====================================================
// Configuration
// =====================================================

/**
 * ตั้งค่า Notification Handler อย่างปลอดภัย
 * เรียกครั้งเดียวตอนเริ่มแอพ
 */
export const setupNotificationHandler = (): void => {
  if (isNotificationHandlerSet) return;

  try {
    Notifications.setNotificationHandler({
      // SDK 53+: shouldShowAlert เลิกใช้ ต้องระบุ shouldShowBanner / shouldShowList แทน
      // (ถ้าไม่ระบุ แจ้งเตือนจะไม่เด้งตอนเปิดแอปอยู่)
      // นโยบาย Google Play: แจ้งเตือนระบบเครือข่าย (คอมมิชชั่น/สายงาน/rank) ไม่แสดงในแอป
      handleNotification: async (notification) => {
        const content = notification?.request?.content;
        const show = !isRestrictedNotification({
          title: content?.title,
          body: content?.body,
          data: content?.data,
        });
        return {
          shouldShowBanner: show,
          shouldShowList: show,
          shouldPlaySound: show,
          shouldSetBadge: show,
        };
      },
    });
    isNotificationHandlerSet = true;
    console.log('✅ Notification handler set successfully');
  } catch (error) {
    console.warn('⚠️ Failed to set notification handler:', error);
  }
};

// =====================================================
// Types
// =====================================================

export interface PushNotificationData {
  type?: string;
  ticketId?: number;
  orderId?: number;
  order_id?: number;  // รองรับทั้ง snake_case และ camelCase
  messageId?: number;
  orderNumber?: string;
  order_number?: string;
  url?: string;
  channel?: string;
  [key: string]: unknown;
}

// =====================================================
// Functions
// =====================================================

/**
 * ตรวจสอบและขอสิทธิ์ Push Notification
 *
 * @returns Promise<boolean> - ได้รับอนุญาตหรือไม่
 */
export const requestNotificationPermission = async (): Promise<boolean> => {
  try {
    // ไม่รองรับบนอุปกรณ์ที่ไม่ใช่ physical device
    if (!Device.isDevice) {
      console.log('Push notifications are not supported on simulator/emulator');
      return false;
    }

    // ตรวจสอบสถานะปัจจุบัน
    const { status: existingStatus } = await Notifications.getPermissionsAsync();
    let finalStatus = existingStatus;

    // ขอสิทธิ์ถ้ายังไม่ได้รับ
    if (existingStatus !== 'granted') {
      const { status } = await Notifications.requestPermissionsAsync();
      finalStatus = status;
    }

    if (finalStatus !== 'granted') {
      console.log('Failed to get push notification permission');
      return false;
    }

    return true;
  } catch (error) {
    console.error('Request notification permission error:', error);
    return false;
  }
};

/**
 * ดึง push token ของเครื่องนี้
 *
 * 🔔 (2026-10-13) Android = FCM device token ตรงจาก Firebase (project plptdb · google-services.json)
 *   เซิร์ฟเวอร์ส่งผ่าน FCM HTTP v1 ของเราเอง (ExpoPushService) ไม่ต้องฝากคีย์ FCM ไว้กับ Expo
 *   — เดิมขอ Expo push token ซึ่งต้องมีคีย์ FCM บน Expo ด้วย จึงไม่เคยได้ token สักเครื่อง
 * iOS = Expo push token เหมือนเดิม
 */
const fetchPushToken = async (): Promise<string | null> => {
  if (Platform.OS === 'android') {
    try {
      const deviceToken = await Notifications.getDevicePushTokenAsync();
      const value = typeof deviceToken?.data === 'string' ? deviceToken.data : null;
      return value && value.length > 0 ? value : null;
    } catch (tokenError) {
      console.warn('⚠️ Failed to get FCM device token:', tokenError);
      return null;
    }
  }

  const projectId = Constants.expoConfig?.extra?.eas?.projectId;
  if (!projectId) {
    console.warn('⚠️ No EAS project ID found, skipping push token registration');
    return null;
  }
  try {
    const tokenData = await Notifications.getExpoPushTokenAsync({ projectId });
    return tokenData.data;
  } catch (tokenError) {
    console.warn('⚠️ Failed to get Expo push token:', tokenError);
    return null;
  }
};

/** device_id ของเครื่องนี้ (สร้างและเก็บไว้ครั้งแรก) */
const getOrCreateDeviceId = async (): Promise<string> => {
  let deviceId: string | null = null;
  try {
    deviceId = await SecureStore.getItemAsync(DEVICE_ID_STORAGE_KEY);
  } catch (e) {
    console.warn('⚠️ Failed to get device_id from storage:', e);
  }

  if (!deviceId) {
    deviceId = `${Platform.OS}_${Date.now()}_${Math.random().toString(36).substring(7)}`;
    try {
      await SecureStore.setItemAsync(DEVICE_ID_STORAGE_KEY, deviceId);
    } catch (e) {
      console.warn('⚠️ Failed to save device_id:', e);
    }
  }
  return deviceId;
};

/**
 * ส่ง token ไปผูกกับบัญชีบนเซิร์ฟเวอร์
 *
 * @returns true = เซิร์ฟเวอร์รับแล้ว (ส่งแจ้งเตือนถึงเครื่องนี้ได้)
 */
const sendTokenToServer = async (token: string): Promise<boolean> => {
  try {
    const deviceId = await getOrCreateDeviceId();
    const response = await registerPushToken({
      token,
      platform: Platform.OS as 'android' | 'ios',
      device_id: deviceId || undefined,
      device_name: Device.modelName || undefined,
      app_version: APP_INFO.VERSION,
      voice_alerts: await getVoiceAlertsEnabled(),
    });

    if (!response.success) {
      console.warn('⚠️ Failed to register push token:', response.message);
      return false;
    }

    try {
      await SecureStore.setItemAsync(PUSH_TOKEN_STORAGE_KEY, token);
    } catch {
      // เก็บไม่ได้ก็ยังใช้งาน push ได้ แค่ถอดตอน logout ด้วย device_id อย่างเดียว
    }
    return true;
  } catch (registerError) {
    // ไม่ crash ถ้าลงทะเบียนไม่สำเร็จ
    console.warn('⚠️ Push token registration error (non-critical):', registerError);
    return false;
  }
};

/**
 * FCM หมุน token ใหม่ได้เอง (ล้างข้อมูลแอป / Google หมุนรอบ) → ผูก token ใหม่กับบัญชีทันที
 * ไม่งั้นเซิร์ฟเวอร์ยิงไป token เก่าที่ตายแล้ว และเครื่องนี้เงียบไปจนกว่าจะเปิดแอปใหม่
 */
let tokenRefreshSubscription: { remove: () => void } | null = null;
const ensureTokenRefreshListener = (): void => {
  // Android เท่านั้น — iOS ยิง event นี้เป็น APNs token ดิบ (ไม่ใช่ Expo token) ห้ามส่งไปแทน token ที่ลงทะเบียนไว้
  if (tokenRefreshSubscription || Platform.OS !== 'android') return;
  try {
    tokenRefreshSubscription = Notifications.addPushTokenListener((next) => {
      const value = typeof next?.data === 'string' ? next.data : null;
      if (!value) return;
      sendTokenToServer(value).catch(() => {});
    });
  } catch (e) {
    console.warn('⚠️ Push token listener error (non-critical):', e);
  }
};

/**
 * ดึง Push Token และลงทะเบียนกับ server
 * ป้องกันการเรียกซ้ำซ้อน
 *
 * @returns Promise<string | null> - Push Token ที่เซิร์ฟเวอร์รับแล้ว หรือ null ถ้าไม่สำเร็จ
 */
export const registerForPushNotifications = async (): Promise<string | null> => {
  // ป้องกันการเรียกซ้ำ
  if (isRegistering) {
    console.log('Push notification registration already in progress');
    return null;
  }

  setRegistering(true);

  try {
    // ตั้งค่า handler ก่อน (ถ้ายังไม่ได้ตั้ง)
    setupNotificationHandler();

    // ขอสิทธิ์
    const hasPermission = await requestNotificationPermission();
    if (!hasPermission) {
      return null;
    }

    // ช่องแจ้งเตือน Android ต้องมีก่อนข้อความแรกจะมาถึง (เซิร์ฟเวอร์ระบุ channelId มาในข้อความ)
    await ensureNotificationChannels();

    const token = await fetchPushToken();
    if (!token) {
      return null;
    }

    ensureTokenRefreshListener();

    const registered = await sendTokenToServer(token);
    return registered ? token : null;
  } catch (error) {
    console.error('Register push notification error:', error);
    return null;
  } finally {
    setRegistering(false);
  }
};

/**
 * ยกเลิกการลงทะเบียน Push Token
 *
 * @param token - Token ที่ต้องการยกเลิก
 */
export const unregisterPushNotifications = async (token?: string): Promise<void> => {
  try {
    const identity = await getPushIdentity();
    const target = token || identity.token;
    if (target) {
      await removePushToken(target, identity.deviceId);
    }
    await clearStoredPushToken();
  } catch (error) {
    console.error('Unregister push notification error');
  }
};

/** ช่องแจ้งเตือนทั่วไป (ไม่มีเสียงน้องพร้อม) */
const BASIC_CHANNELS: Array<{ id: string; options: Notifications.NotificationChannelInput }> = [
  {
    // 📞 ลูกค้าโทรสอบถามร้าน — เสียงกริ่งยาว เด้งบนจอแม้ล็อกเครื่อง
    id: CALL_CHANNEL_ID,
    options: {
      name: 'สายเข้าจากลูกค้า',
      description: 'ลูกค้าโทรสอบถามร้านของคุณ',
      importance: Notifications.AndroidImportance.MAX,
      vibrationPattern: [0, 800, 600, 800, 600, 800, 600, 800],
      lightColor: '#10B981',
      sound: CALL_SOUND,
      lockscreenVisibility: Notifications.AndroidNotificationVisibility.PUBLIC,
    },
  },
  {
    id: CALL_DONE_CHANNEL_ID,
    options: {
      name: 'สายที่รับแล้ว',
      description: 'สายที่รับจากเครื่องอื่นหรือจบแล้ว (เงียบ)',
      importance: Notifications.AndroidImportance.LOW,
    },
  },
  {
    id: 'default',
    options: {
      name: 'ทั่วไป',
      description: 'การแจ้งเตือนทั่วไป',
      importance: Notifications.AndroidImportance.DEFAULT,
      vibrationPattern: [0, 250, 250, 250],
      lightColor: '#3B82F6',
    },
  },
  {
    id: 'important',
    options: {
      name: 'สำคัญ',
      description: 'การแจ้งเตือนที่สำคัญ',
      importance: Notifications.AndroidImportance.HIGH,
      vibrationPattern: [0, 250, 250, 250],
      lightColor: '#EF4444',
      sound: 'default',
    },
  },
  {
    id: 'orders',
    options: {
      name: 'ออเดอร์',
      description: 'การแจ้งเตือนเกี่ยวกับออเดอร์',
      importance: Notifications.AndroidImportance.HIGH,
      vibrationPattern: [0, 500, 250, 500],
      lightColor: '#10B981',
      sound: 'default',
    },
  },
  {
    id: 'messages',
    options: {
      name: 'ข้อความ',
      description: 'การแจ้งเตือนข้อความใหม่',
      importance: Notifications.AndroidImportance.DEFAULT,
      vibrationPattern: [0, 250, 250, 250],
      lightColor: '#8B5CF6',
    },
  },
  {
    id: 'promotions',
    options: {
      name: 'โปรโมชั่น',
      description: 'ข่าวสารและโปรโมชั่น',
      importance: Notifications.AndroidImportance.LOW,
      lightColor: '#F59E0B',
    },
  },
];

/** ช่องแจ้งเตือนมีเฉพาะ Android 8 (API 26) ขึ้นไป */
const hasChannels = (): boolean => Platform.OS === 'android' && Number(Platform.Version) >= 26;

let channelsPromise: Promise<void> | null = null;

/**
 * สร้างช่องแจ้งเตือนทั้งหมดของแอป (Android) — เรียกตอนเปิดแอปเสมอ ทั้งล็อกอินและยังไม่ล็อกอิน
 *
 * เรียกซ้ำได้: ช่องที่มีแล้วไม่ถูกรีเซ็ต (ค่าที่ผู้ใช้ปรับเองในตั้งค่าเครื่องยังอยู่) · เรียกพร้อมกันหลายจุด = ทำรอบเดียว
 * ช่องไหนสร้างไม่สำเร็จไม่ทำให้ช่องอื่นหายไปด้วย — ช่องที่ไม่มีในเครื่อง = Android ไม่แสดงแจ้งเตือนเลย
 */
export const ensureNotificationChannels = (): Promise<void> => {
  if (Platform.OS !== 'android') return Promise.resolve();
  if (!channelsPromise) {
    channelsPromise = (async () => {
      // ช่องสำคัญก่อน — แอปถูกปิดกลางคันก็ยังได้ช่องที่ขาดไม่ได้
      await setupAlarmChannels();
      for (const { id, options } of BASIC_CHANNELS) {
        try {
          await Notifications.setNotificationChannelAsync(id, options);
        } catch (e) {
          console.warn(`⚠️ Notification channel ${id} error (non-critical):`, e);
        }
      }
      await setupVoiceChannels();
    })().finally(() => {
      channelsPromise = null;
    });
  }
  return channelsPromise;
};

/**
 * 🚨 ช่อง al_* — แจ้งเตือนที่ต้องดังแม้เครื่องปิดเสียง/สั่นอยู่
 *
 * - usage ALARM: Android เล่นผ่าน "ระดับเสียงปลุก" ของเครื่อง สวิตช์ปิดเสียงและโหมดสั่นจึงไม่มีผล
 *   และโหมดห้ามรบกวนแบบปกติ (ที่ยอมให้นาฬิกาปลุกดัง) ก็ยังดัง
 * - bypassDnd มีผลเมื่อผู้ใช้อนุญาต "เข้าถึงโหมดห้ามรบกวน" ให้แอปแล้วเท่านั้น
 *   → เรียกฟังก์ชันนี้ซ้ำหลังผู้ใช้อนุญาต Android จะเปิดค่านี้ให้ช่องเดิม (ถ้าผู้ใช้ไม่เคยปรับช่องนั้นเอง)
 *
 * @returns สภาพจริงของแต่ละช่องหลังสร้าง (ตามที่ Android ตอบ ไม่ใช่ค่าที่ขอ)
 */
const setupAlarmChannels = async (): Promise<AlarmChannelState[]> => {
  if (!hasChannels()) return [];

  try {
    await Notifications.setNotificationChannelGroupAsync(ALARM_CHANNEL_GROUP, {
      name: ALARM_CHANNEL_GROUP_NAME,
      description: 'ออเดอร์เข้า ไรเดอร์ถึงร้าน และงานใหม่ของไรเดอร์',
    });
  } catch (e) {
    console.warn('⚠️ Alarm channel group error (non-critical):', e);
  }

  const states: AlarmChannelState[] = [];
  for (const key of ALARM_KEYS) {
    const clip = VOICE_ALERT_CLIPS.find((c) => c.key === key);
    let channel: Notifications.NotificationChannel | null = null;
    try {
      channel = await Notifications.setNotificationChannelAsync(alarmChannelId(key), {
        name: clip?.name ?? key,
        description: clip?.text ?? null,
        groupId: ALARM_CHANNEL_GROUP,
        importance: Notifications.AndroidImportance.MAX,
        sound: voiceSoundFile(key),
        vibrationPattern: [0, 700, 300, 700, 300, 700],
        enableVibrate: true,
        lightColor: '#E0553F',
        lockscreenVisibility: Notifications.AndroidNotificationVisibility.PUBLIC,
        bypassDnd: true,
        audioAttributes: {
          usage: Notifications.AndroidAudioUsage.ALARM,
          contentType: Notifications.AndroidAudioContentType.SONIFICATION,
        },
      });
    } catch (e) {
      console.warn(`⚠️ Alarm channel ${key} error (non-critical):`, e);
    }
    states.push(alarmChannelState(key, channel));
  }
  return states;
};

const alarmChannelState = (key: AlarmKey, channel: Notifications.NotificationChannel | null): AlarmChannelState => ({
  key,
  exists: channel !== null,
  importance: channel?.importance ?? IMPORTANCE_NONE,
  hasSound: channel ? channel.sound !== null && channel.sound !== undefined : false,
  bypassDnd: channel?.bypassDnd === true,
});

/**
 * สภาพช่องแจ้งเตือนสำคัญของเครื่องตอนนี้ (สร้างซ้ำก่อนอ่าน — ได้ผลของการอนุญาตห้ามรบกวนที่เพิ่งกดทันที)
 * Android ต่ำกว่า 8 / iOS ไม่มีช่อง → รายการว่าง
 */
export const getAlarmChannelHealth = async (): Promise<{ groupBlocked: boolean; channels: AlarmChannelState[] }> => {
  if (!hasChannels()) return { groupBlocked: false, channels: [] };
  const channels = await setupAlarmChannels();
  let groupBlocked = false;
  try {
    groupBlocked = (await Notifications.getNotificationChannelGroupAsync(ALARM_CHANNEL_GROUP))?.isBlocked === true;
  } catch {
    // Android 8 ไม่มีการปิดทั้งกลุ่ม → ดูรายช่องอย่างเดียว
  }
  return { groupBlocked, channels };
};

/**
 * 🔊 ช่องแจ้งเตือนเสียงน้องพร้อม — 1 คลิป = 1 ช่อง (Android ผูกเสียงกับช่อง ดังแม้ปิดแอป)
 * สร้างซ้ำได้ (ช่องเดิมไม่ถูกเปลี่ยนเสียง — Android ไม่ยอมให้แก้เสียงของช่องที่มีแล้ว)
 * ผู้ใช้ปิด/ปรับทีละช่องได้เองในตั้งค่า Android (กลุ่ม "เสียงน้องพร้อม")
 */
const setupVoiceChannels = async (): Promise<void> => {
  if (!hasChannels()) return;
  try {
    await Notifications.setNotificationChannelGroupAsync(VOICE_CHANNEL_GROUP, {
      name: 'เสียงน้องพร้อม',
      description: 'แจ้งเตือนออเดอร์และไรเดอร์ด้วยเสียงน้องพร้อม',
    });
  } catch (e) {
    console.warn('⚠️ Voice channel group error (non-critical):', e);
  }

  for (const clip of VOICE_ALERT_CLIPS) {
    try {
      await Notifications.setNotificationChannelAsync(voiceChannelId(clip.key), {
        name: `น้องพร้อม · ${clip.name}`,
        description: clip.text,
        groupId: VOICE_CHANNEL_GROUP,
        importance: Notifications.AndroidImportance.MAX,
        sound: voiceSoundFile(clip.key),
        vibrationPattern: [0, 400, 200, 400],
        lightColor: '#CFA349',
        lockscreenVisibility: Notifications.AndroidNotificationVisibility.PUBLIC,
        audioAttributes: {
          usage: Notifications.AndroidAudioUsage.NOTIFICATION_EVENT,
          contentType: Notifications.AndroidAudioContentType.SPEECH,
        },
      });
    } catch (e) {
      console.warn(`⚠️ Voice channel ${clip.key} error (non-critical):`, e);
    }
  }
};

/**
 * 🔊 ฟังเสียงน้องพร้อมของคลิปนี้ (แจ้งเตือนในเครื่องทันที ผ่านช่องจริงของคลิป — ได้ยินแบบเดียวกับตอนมีออเดอร์จริง)
 * คลิปสำคัญ (ALARM_KEYS) เล่นผ่านช่อง al_ จึงดังแม้เครื่องปิดเสียงอยู่ เหมือนตอนของจริงเข้ามา
 *
 * @returns false = ไม่มีสิทธิ์แจ้งเตือน / ไม่รู้จักคลิป
 */
export const previewVoiceAlert = async (key: string): Promise<boolean> => {
  const clip = VOICE_ALERT_CLIPS.find((c) => c.key === key);
  if (!clip) return false;

  try {
    const { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') return false;

    await ensureNotificationChannels();

    await Notifications.scheduleNotificationAsync({
      content: {
        title: `🔊 น้องพร้อม · ${clip.name}`,
        body: clip.text,
        sound: voiceSoundFile(clip.key),
        data: { type: 'voice_preview', voice: clip.key },
      },
      trigger:
        Platform.OS === 'android'
          ? { channelId: isAlarmKey(clip.key) ? alarmChannelId(clip.key) : voiceChannelId(clip.key) }
          : null,
    });
    return true;
  } catch (e) {
    console.warn('⚠️ Voice preview error:', e);
    return false;
  }
};

/**
 * 🔔 แสดงแจ้งเตือนที่มาถึงตอนเปิดแอปค้างอยู่ เป็นแจ้งเตือนในเครื่อง — มีเสียง สั่น และเด้งบนจอ
 *
 * ทำไม: ข้อความ FCM แบบ data-only ที่มาถึงตอนแอปอยู่หน้าจอ expo-notifications ไม่แสดงให้เลย
 * (NotificationsHandler.kt คืนทันทีเมื่อ isDataOnly) ร้านที่เปิดแอปทิ้งไว้จึงไม่ได้ยินอะไร
 *
 * - ใช้ช่องเดียวกับที่ข้อความระบุมา (al_ / np_) และ data ชุดเดิม → กดแล้วไปหน้าเดิม
 * - identifier เดิม = อัปเดตรายการเดิมในถาดแล้วดังซ้ำ (ใช้กับเสียงเตือนวนของออเดอร์ที่ยังรอ)
 *
 * @returns false = แสดงไม่ได้ (ไม่มีสิทธิ์ / ผู้ใช้ปิดช่องนี้ไว้) ผู้เรียกควรบอกบนจอด้วยวิธีอื่น
 */
export const presentLocalAlert = async (alert: ForegroundAlert): Promise<boolean> => {
  try {
    const { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') return false;

    let channelId = alert.channelId || 'orders';
    if (hasChannels()) {
      let channel = await Notifications.getNotificationChannelAsync(channelId);
      if (!channel) {
        // เซิร์ฟเวอร์ใหม่กว่าแอปส่งช่องที่เครื่องนี้ไม่มี → ใช้ช่องออเดอร์ (ไม่มีช่อง = Android ไม่แสดงเลย)
        await ensureNotificationChannels();
        channel = await Notifications.getNotificationChannelAsync(channelId);
        if (!channel) {
          channelId = 'orders';
          channel = await Notifications.getNotificationChannelAsync(channelId);
        }
      }
      if (channel && channel.importance === Notifications.AndroidImportance.NONE) return false;
    }

    const category = notificationCategoryFor(alert.data);
    await Notifications.scheduleNotificationAsync({
      identifier: alert.identifier,
      content: {
        title: alert.title,
        body: alert.body,
        sound: alert.sound,
        data: { ...alert.data, [LOCAL_ALERT_MARK]: 1 },
        // ปุ่ม "รับงาน" / "รับ 15 นาที" (แจ้งเตือนอื่น = ไม่มีปุ่ม)
        ...(category ? { categoryIdentifier: category } : null),
        priority: Notifications.AndroidNotificationPriority.MAX,
        interruptionLevel: 'timeSensitive',
      },
      trigger: Platform.OS === 'android' ? { channelId } : null,
    });
    return true;
  } catch (e) {
    console.warn('⚠️ Present local alert error:', e);
    return false;
  }
};

/**
 * ลงทะเบียนชุดปุ่มบนแจ้งเตือน (ระบบจำไว้ในเครื่อง ข้อความที่มาตอนแอปปิดอยู่ก็มีปุ่ม)
 * ลงไม่สำเร็จ / แพลตฟอร์มไม่รองรับ = แจ้งเตือนไม่มีปุ่ม แตะตัวแจ้งเตือนได้เหมือนเดิม
 */
export const ensureNotificationCategories = async (): Promise<void> => {
  for (const { id, actions } of NOTIFICATION_CATEGORIES) {
    try {
      await Notifications.setNotificationCategoryAsync(
        id,
        // ต้องเปิดแอป: การรับงานใช้ตำแหน่งล่าสุดและต้องปลดล็อกหน้าจอก่อน
        actions.map((action) => ({ ...action, options: { opensAppToForeground: true } }))
      );
    } catch (e) {
      console.warn('⚠️ Notification category error:', e);
    }
  }
};

/** ลบแจ้งเตือนออกจากถาดตามรหัส (ไม่มีอยู่แล้วก็ไม่เป็นไร) */
export const dismissAlerts = async (identifiers: string[]): Promise<void> => {
  for (const id of identifiers) {
    try {
      await Notifications.dismissNotificationAsync(id);
    } catch {
      // ถูกปัดทิ้งไปแล้ว
    }
  }
};

/** แจ้งเตือนของแอปที่ยังค้างอยู่ในถาด (อ่านไม่ได้ = ว่าง) */
export const getPresentedAlerts = async (): Promise<Notifications.Notification[]> => {
  try {
    return await Notifications.getPresentedNotificationsAsync();
  } catch {
    return [];
  }
};

/**
 * ฟังการรับ notification (พร้อม error handling)
 *
 * @param callback - Function ที่จะทำงานเมื่อได้รับ notification
 * @returns Subscription
 */
export const addNotificationReceivedListener = (
  callback: (notification: Notifications.Notification) => void
): Notifications.Subscription => {
  try {
    return Notifications.addNotificationReceivedListener((notification) => {
      try {
        callback(notification);
      } catch (e) {
        console.error('Notification received callback error:', e);
      }
    });
  } catch (e) {
    console.error('Add notification listener error:', e);
    // Return a dummy subscription that does nothing
    return { remove: () => {} } as Notifications.Subscription;
  }
};

/**
 * ฟังการกด notification (พร้อม error handling)
 *
 * แตะแจ้งเตือนตอนแอปปิดอยู่: ระบบส่ง event ตั้งแต่โหลดโมดูล ก่อนที่แอปจะลงทะเบียนตัวฟัง (รอหน้าโหลดก่อน)
 * → event หาย แอปเปิดมาหน้าแรกเฉยๆ จึงต้องหยิบการแตะล่าสุดที่ระบบเก็บไว้มาทำต่อเอง
 *
 * @param callback - Function ที่จะทำงานเมื่อกด notification
 * @returns Subscription
 */
export const addNotificationResponseListener = (
  callback: (response: Notifications.NotificationResponse) => void
): Notifications.Subscription => {
  const handle = (response: Notifications.NotificationResponse) => {
    try {
      callback(response);
    } catch (e) {
      console.error('Notification response callback error:', e);
    }
    try {
      // จัดการแล้ว → ล้างทิ้ง ไม่ให้โหลดแอปใหม่แล้วพาไปหน้าเดิมซ้ำ
      Notifications.clearLastNotificationResponse();
    } catch {
      // แพลตฟอร์มที่ไม่รองรับ (เว็บ) — ไม่มีของค้างอยู่แล้ว
    }
  };

  try {
    const subscription = Notifications.addNotificationResponseReceivedListener(handle);
    try {
      const pending = Notifications.getLastNotificationResponse();
      if (pending) handle(pending);
    } catch {
      // แพลตฟอร์มที่ไม่รองรับ (เว็บ)
    }
    return subscription;
  } catch (e) {
    console.error('Add notification response listener error:', e);
    // Return a dummy subscription that does nothing
    return { remove: () => {} } as Notifications.Subscription;
  }
};

/**
 * แอปถูกเปิดจากการแตะแจ้งเตือนที่ยังไม่ได้พาไปหน้าไหนหรือเปล่า (อ่านอย่างเดียว ไม่ล้างของค้าง)
 * ใช้ตอนเปิดแอป: มีงานรออยู่ → ไม่หน่วงหน้าโหลดให้ครบเวลาขั้นต่ำ
 */
export const hasPendingNotificationTap = (): boolean => {
  try {
    return !!Notifications.getLastNotificationResponse();
  } catch {
    // แพลตฟอร์มที่ไม่รองรับ (เว็บ)
    return false;
  }
};

/**
 * ดึงข้อมูลจาก notification response
 *
 * @param response - Notification response
 * @returns PushNotificationData
 */
export const getNotificationData = (
  response: Notifications.NotificationResponse
): PushNotificationData => {
  try {
    return (response.notification.request.content.data as PushNotificationData) || {};
  } catch (e) {
    console.error('Get notification data error:', e);
    return {};
  }
};

/**
 * ตั้งค่า badge count
 *
 * @param count - จำนวน badge
 */
export const setBadgeCount = async (count: number): Promise<void> => {
  try {
    await Notifications.setBadgeCountAsync(count);
  } catch (e) {
    console.warn('Set badge count error:', e);
  }
};

/**
 * ดึง badge count
 *
 * @returns Promise<number>
 */
export const getBadgeCount = async (): Promise<number> => {
  try {
    return await Notifications.getBadgeCountAsync();
  } catch (e) {
    console.warn('Get badge count error:', e);
    return 0;
  }
};

/**
 * ล้าง notification ทั้งหมด
 */
export const dismissAllNotifications = async (): Promise<void> => {
  try {
    await Notifications.dismissAllNotificationsAsync();
  } catch (e) {
    console.warn('Dismiss notifications error:', e);
  }
};

/**
 * ตรวจสอบว่าอุปกรณ์รองรับ Push Notification หรือไม่
 *
 * @returns boolean
 */
export const isPushNotificationSupported = (): boolean => {
  return Device.isDevice;
};

/**
 * ส่ง local notification (สำหรับทดสอบ)
 *
 * @param title - หัวข้อ
 * @param body - เนื้อหา
 * @param data - ข้อมูลเพิ่มเติม
 */
export const sendLocalNotification = async (
  title: string,
  body: string,
  data?: PushNotificationData
): Promise<void> => {
  try {
    await Notifications.scheduleNotificationAsync({
      content: {
        title,
        body,
        data,
        sound: 'default',
      },
      trigger: null, // ส่งทันที
    });
  } catch (e) {
    console.error('Send local notification error:', e);
  }
};
