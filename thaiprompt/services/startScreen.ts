/**
 * หน้าแรกหลังเปิดแอป/ล็อกอิน ตามโหมดทำงาน (2026-12-25)
 *
 * ทำครั้งเดียวต่อการเปิดแอป (หรือต่อการล็อกอิน) ตอนแท็บหลักขึ้นมาอยู่หน้าสุด
 * วางหน้างานทับแท็บหลักไว้ → กดย้อนกลับ = หน้าลูกค้า ไม่มีทางตัน
 *
 * ไม่ทำเมื่อเปิดแอปมาเพราะเรื่องอื่น: แตะแจ้งเตือน / ลิงก์ / วิดเจ็ต
 */

import * as Linking from 'expo-linking';
import { isFeatureEnabled } from '@/config/appConfig';
import { hasPendingNotificationTap } from '@/services/notifications';
import { getJobTrackingState } from '@/services/location';
import { useWorkMode, type WorkMode } from '@/stores/workModeStore';

let handledFor: string | null = null;
let skipOnce = false;
let launchUrlChecked = false;
let inflight: Promise<unknown> = Promise.resolve();

/** เปิดแอปมาด้วยการแตะแจ้งเตือน → หน้าที่แจ้งเตือนพาไปสำคัญกว่า */
export const skipStartScreen = (): void => {
  if (handledFor === null) skipOnce = true;
};

/** ออกจากระบบ → ล็อกอินครั้งหน้าเริ่มใหม่ */
export const resetStartScreen = (): void => {
  handledFor = null;
  skipOnce = false;
};

/** ตัดสินหน้าแรกเสร็จแล้ว (คลิปแนะนำแอปรอให้หน้างานขึ้นก่อน จะได้อยู่บนสุด) */
export const startScreenSettled = (): Promise<unknown> => inflight;

/** แอปถูกเปิดด้วยลิงก์ที่ระบุหน้าไว้ไหม (thaiprompt://rider-jobs, https://…/product/1) */
const openedByLink = async (): Promise<boolean> => {
  if (launchUrlChecked) return false;
  launchUrlChecked = true;
  const url = await Linking.getInitialURL().catch(() => null);
  if (!url) return false;
  const { scheme, hostname, path } = Linking.parse(url);
  const isWeb = scheme === 'http' || scheme === 'https';
  return !!path?.replace(/\//g, '') || (!isWeb && !!hostname && !scheme?.startsWith('exp'));
};

/** หน้าที่ต้องวางทับแท็บหลักของแต่ละโหมด เรียงตามลำดับ (ว่าง = แท็บหลัก) */
export const routesForMode = async (mode: WorkMode): Promise<string[]> => {
  if (mode === 'rider' && isFeatureEnabled('RIDER_ENABLED')) {
    // แอปถูกปิดกลางงาน → เปิดงานที่กำลังส่งทับหน้าไรเดอร์ให้เลย
    const tracking = await getJobTrackingState().catch(() => null);
    return tracking?.jobId ? ['/rider', `/rider-job-detail?id=${tracking.jobId}`] : ['/rider'];
  }
  if (mode === 'shop' && isFeatureEnabled('MERCHANT_ENABLED')) return ['/merchant/board'];
  if (mode === 'provider' && isFeatureEnabled('SERVICES_ENABLED')) return ['/provider'];
  return [];
};

const decide = async (userId: string): Promise<string[]> => {
  if (await openedByLink()) return [];
  if (skipOnce || hasPendingNotificationTap()) {
    skipOnce = false;
    return [];
  }
  const mode = await useWorkMode.getState().loadFor(userId);
  // เครื่องนี้ยังไม่เคยเลือกโหมด → ถามครั้งเดียว (ปิดทุกระบบไว้ = ไม่มีอะไรให้เลือก)
  const hasWorkMode = isFeatureEnabled('RIDER_ENABLED') || isFeatureEnabled('MERCHANT_ENABLED') || isFeatureEnabled('SERVICES_ENABLED');
  if (!useWorkMode.getState().known && hasWorkMode) return ['/mode?first=1'];
  return routesForMode(mode);
};

/** หน้าที่ต้องเปิดต่อจากแท็บหลัก เรียงตามลำดับ (ว่าง = อยู่หน้าลูกค้า) */
export const takeStartRoutes = (rawId: string | number): Promise<string[]> => {
  const userId = String(rawId);
  if (handledFor === userId) return Promise.resolve([]);
  handledFor = userId;
  const result = decide(userId).catch(() => []);
  inflight = result;
  return result;
};
