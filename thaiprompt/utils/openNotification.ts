/**
 * เปิดปลายทางของแจ้งเตือน — ใช้ร่วมกันทั้งตอนแตะ push และแตะรายการในกล่องแจ้งเตือน
 */

import { Alert } from 'react-native';
import { router } from 'expo-router';
import { openWebsite } from '@/components/ui/WebsiteButton';
import { useAuthStore } from '@/stores/authStore';
import { waitForHome } from './homeReady';
import { routeForNotification, websitePathForNotification } from './notificationRouting';

/** รอตรวจ token ไม่เกินเท่านี้ (ms) แล้วไปต่อ */
const AUTH_WAIT_MS = 8000;

/** แตะแจ้งเตือนตอนแอปปิดอยู่ → รอตรวจ token เสร็จก่อน ไม่งั้นหน้าที่เปิดจะยังไม่ล็อกอิน */
const waitForAuth = (): Promise<void> =>
  new Promise((resolve) => {
    if (useAuthStore.getState().isInitialized) {
      resolve();
      return;
    }
    const finish = () => {
      clearTimeout(timer);
      unsubscribe();
      resolve();
    };
    const timer = setTimeout(finish, AUTH_WAIT_MS);
    const unsubscribe = useAuthStore.subscribe((state) => {
      if (state.isInitialized) finish();
    });
  });

/**
 * @param data payload ของ push หรือผลจาก inboxNotificationData()
 * @param options.fallbackToInbox ไม่มีหน้าเฉพาะ → ไปกล่องแจ้งเตือน (ค่าเริ่มต้น true)
 */
export const openNotificationTarget = async (
  data: Record<string, unknown> | null | undefined,
  { fallbackToInbox = true }: { fallbackToInbox?: boolean } = {}
): Promise<void> => {
  await waitForAuth();
  // ล็อกอินอยู่ = หน้าต้อนรับกำลังจะพาไปแท็บหลัก → รอให้จบก่อน ไม่งั้นหน้าที่เปิดโดนทับหาย
  if (useAuthStore.getState().isAuthenticated) await waitForHome();

  // เรื่องที่มีเฉพาะบนเว็บ (ตั๋วช่วยเหลือ · คำเชิญประชุม · งานผู้จัดการเขต) → เปิดเว็บแบบล็อกอินให้ · เปิดไม่ได้ → บอกผู้ใช้ แล้วไปกล่องแจ้งเตือนให้แตะใหม่ได้
  const webPath = websitePathForNotification(data);
  if (webPath) {
    if ((await openWebsite(webPath)) !== 'failed') return;
    Alert.alert('เปิดเว็บไซต์ไม่สำเร็จ', 'ลองใหม่อีกครั้งนะ');
  }

  const path = routeForNotification(data);
  if (path !== '/notifications' || fallbackToInbox) router.push(path as never);
};
