/**
 * ตรวจว่าเครื่องนี้พร้อมให้แจ้งเตือนสำคัญดังไหม + ปุ่มแก้ของแต่ละเรื่อง
 *
 * ตรวจใหม่เองเมื่อ: เปิดหน้านั้น · กลับมาจากตั้งค่าเครื่อง · การลงทะเบียนเครื่องกับเซิร์ฟเวอร์จบ
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { AppState, Linking, Platform } from 'react-native';
import { useFocusEffect } from 'expo-router';
import * as Application from 'expo-application';
import * as IntentLauncher from 'expo-intent-launcher';
import * as Notifications from 'expo-notifications';
import { useAuthStore } from '@/stores/authStore';
import { alarmChannelId } from '@/constants/voiceAlerts';
import {
  addPushRegistrationListener,
  getAlarmChannelHealth,
  getPushRegistrationState,
  registerForPushNotifications,
  requestNotificationPermission,
} from '@/services/notifications';
import { alertIssues, type AlertHealthSnapshot, type AlertIssue, type AlertRole } from './alertHealth';

export interface AlertHealth {
  /** null = ยังตรวจไม่เสร็จ */
  issues: AlertIssue[] | null;
  /** กำลังแก้เรื่องไหนอยู่ */
  fixing: AlertIssue['kind'] | null;
  refresh: () => Promise<void>;
  /** @returns ข้อความภาษาไทยเมื่อแก้ไม่สำเร็จ (null = เปิดหน้าตั้งค่าให้แล้ว หรือแก้เสร็จแล้ว) */
  fix: (issue: AlertIssue) => Promise<string | null>;
}

const readSnapshot = async (signedIn: boolean): Promise<AlertHealthSnapshot> => {
  const platform = Platform.OS === 'android' || Platform.OS === 'ios' ? Platform.OS : 'other';
  if (platform === 'other') {
    return { platform, permissionGranted: false, canAskAgain: false, tokenRegistered: null, groupBlocked: false, channels: [] };
  }
  const permission = await Notifications.getPermissionsAsync();
  const { groupBlocked, channels } = await getAlarmChannelHealth();
  return {
    platform,
    permissionGranted: permission.status === 'granted',
    canAskAgain: permission.canAskAgain !== false,
    tokenRegistered: signedIn ? await getPushRegistrationState() : null,
    groupBlocked,
    channels,
  };
};

/** เปิดหน้าตั้งค่าของ Android — รุ่น/ยี่ห้อที่ไม่มีหน้านั้น ใช้ตัวถัดไป สุดท้ายคือหน้าข้อมูลแอป */
const openFirst = async (attempts: Array<() => Promise<unknown>>): Promise<string | null> => {
  for (const attempt of [...attempts, () => Linking.openSettings()]) {
    try {
      await attempt();
      return null;
    } catch {
      // ลองทางถัดไป
    }
  }
  return 'เปิดหน้าตั้งค่าไม่ได้ ไปที่ตั้งค่าเครื่อง > แอป > Thai Prompt APP > การแจ้งเตือน';
};

const packageName = (): string => Application.applicationId ?? 'com.thaiprompt.affiliate';

const openAppNotificationSettings = (): Promise<string | null> =>
  openFirst(
    Platform.OS === 'android'
      ? [
          () =>
            IntentLauncher.startActivityAsync(IntentLauncher.ActivityAction.APP_NOTIFICATION_SETTINGS, {
              extra: { 'android.provider.extra.APP_PACKAGE': packageName() },
            }),
        ]
      : []
  );

const openChannelSettings = (channelId: string): Promise<string | null> =>
  openFirst([
    () =>
      IntentLauncher.startActivityAsync(IntentLauncher.ActivityAction.CHANNEL_NOTIFICATION_SETTINGS, {
        extra: { 'android.provider.extra.APP_PACKAGE': packageName(), 'android.provider.extra.CHANNEL_ID': channelId },
      }),
    openAppNotificationSettings,
  ]);

/** หน้าอนุญาต "เข้าถึงโหมดห้ามรบกวน" ของแอปนี้ (Android 11+ เปิดตรงหน้าแอป · ต่ำกว่านั้นเป็นรายชื่อแอป) */
const openDndAccessSettings = (): Promise<string | null> =>
  openFirst([
    ...(Number(Platform.Version) >= 30
      ? [
          () =>
            IntentLauncher.startActivityAsync(IntentLauncher.ActivityAction.NOTIFICATION_POLICY_ACCESS_DETAIL_SETTINGS, {
              data: `package:${packageName()}`,
            }),
        ]
      : []),
    () => IntentLauncher.startActivityAsync(IntentLauncher.ActivityAction.NOTIFICATION_POLICY_ACCESS_SETTINGS),
  ]);

export const useAlertHealth = (role: AlertRole): AlertHealth => {
  const signedIn = useAuthStore((s) => s.isAuthenticated);
  const [snapshot, setSnapshot] = useState<AlertHealthSnapshot | null>(null);
  const [fixing, setFixing] = useState<AlertIssue['kind'] | null>(null);
  const mountedRef = useRef(true);
  const fixingRef = useRef(false);
  /** รอบตรวจล่าสุด — ผลของรอบเก่าที่มาช้ากว่าต้องไม่ทับ */
  const roundRef = useRef(0);
  /** เคยพาไปหน้าอนุญาตห้ามรบกวนแล้วแต่ช่องยังไม่ทะลุ → ครั้งต่อไปพาไปตั้งที่ตัวช่องเอง */
  const dndAskedRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const refresh = useCallback(async () => {
    const round = ++roundRef.current;
    try {
      const next = await readSnapshot(signedIn);
      if (mountedRef.current && round === roundRef.current) setSnapshot(next);
    } catch {
      // อ่านสถานะไม่ได้ → คงผลเดิม ไม่ขึ้นเตือนมั่ว
    }
  }, [signedIn]);

  useFocusEffect(
    useCallback(() => {
      refresh();
      const appSub = AppState.addEventListener('change', (state) => {
        if (state === 'active') refresh();
      });
      const pushSub = addPushRegistrationListener(() => {
        refresh();
      });
      return () => {
        appSub.remove();
        pushSub.remove();
      };
    }, [refresh])
  );

  const fix = useCallback(
    async (issue: AlertIssue): Promise<string | null> => {
      if (fixingRef.current) return null;
      fixingRef.current = true;
      setFixing(issue.kind);
      try {
        switch (issue.kind) {
          case 'permission': {
            const current = await Notifications.getPermissionsAsync();
            if (current.status !== 'granted' && current.canAskAgain === false) return await openAppNotificationSettings();
            if (!(await requestNotificationPermission())) return 'ยังไม่ได้เปิดแจ้งเตือน เปิดได้ในตั้งค่าเครื่อง';
            if (signedIn) await registerForPushNotifications();
            return null;
          }
          case 'channel':
            return issue.channelKey && !snapshot?.groupBlocked
              ? await openChannelSettings(alarmChannelId(issue.channelKey))
              : await openAppNotificationSettings();
          case 'token':
            return (await registerForPushNotifications()) ? null : 'ยังเชื่อมต่อไม่ได้ ตรวจอินเทอร์เน็ตแล้วลองอีกครั้ง';
          case 'dnd':
            if (dndAskedRef.current && issue.channelKey) return await openChannelSettings(alarmChannelId(issue.channelKey));
            dndAskedRef.current = true;
            return await openDndAccessSettings();
          default:
            return null;
        }
      } catch {
        return 'ทำรายการไม่สำเร็จ ลองอีกครั้ง';
      } finally {
        fixingRef.current = false;
        if (mountedRef.current) setFixing(null);
        refresh();
      }
    },
    [refresh, signedIn, snapshot?.groupBlocked]
  );

  const issues = useMemo(() => (snapshot ? alertIssues(snapshot, role) : null), [snapshot, role]);
  return { issues, fixing, refresh, fix };
};
