/**
 * OrderAlarmHost — คุมเสียงเตือนวน "ออเดอร์ยังรอรับ" ของทั้งแอป (วางครั้งเดียวใน app/_layout.tsx ไม่มีหน้าตา)
 *
 * หยุดเมื่อ: เปิดหน้าออเดอร์นั้น · พับแอป (หยุดพัก) · ออกจากระบบ/เปลี่ยนบัญชี
 * ส่วนกดรับ ปฏิเสธ ปิดร้าน จากเครื่องไหนก็ตาม orderAlarm ถาม server ก่อนดังทุกครั้งอยู่แล้ว
 */

import { useEffect } from 'react';
import { AppState } from 'react-native';
import { useGlobalSearchParams, usePathname } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { openedOrderFrom } from './orderAlarm';
import { orderAlarm, resumeOrderAlarmsFromTray } from './orderAlarmService';

export const OrderAlarmHost = (): null => {
  const userId = useAuthStore((s) => (s.isAuthenticated ? (s.user?.id ?? null) : null));
  const pathname = usePathname();
  const { focus } = useGlobalSearchParams<{ focus?: string }>();

  useEffect(() => {
    orderAlarm.setOpened(openedOrderFrom(pathname, focus));
  }, [pathname, focus]);

  useEffect(() => {
    if (userId === null) return undefined;
    let valid = true;
    const resume = () => {
      resumeOrderAlarmsFromTray(() => valid).catch(() => {});
    };
    orderAlarm.setActive(AppState.currentState !== 'background');
    resume();
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active') {
        orderAlarm.setActive(true);
        resume();
      } else if (state === 'background') {
        orderAlarm.setActive(false);
      }
    });
    return () => {
      valid = false;
      sub.remove();
      orderAlarm.stopAll();
    };
  }, [userId]);

  return null;
};
