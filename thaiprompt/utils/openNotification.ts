/**
 * เปิดปลายทางของแจ้งเตือน — ใช้ร่วมกันทั้งตอนแตะ push และแตะรายการในกล่องแจ้งเตือน
 *
 * แอปมีหน้าจอของเรื่องนั้น → ไปหน้านั้น · ยังไม่มี (เช่น งานฝากซื้อ) → เปิดหน้าเว็บแบบล็อกอินให้
 */

import { router } from 'expo-router';
import { openWebsite } from '@/components/ui/WebsiteButton';
import { useAuthStore } from '@/stores/authStore';
import { routeForNotification, webPathForNotification } from './notificationRouting';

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

  const webPath = webPathForNotification(data);
  if (webPath && (await openWebsite(webPath)) !== 'failed') return;

  const path = routeForNotification(data);
  if (path !== '/notifications' || fallbackToInbox) router.push(path as never);
};
