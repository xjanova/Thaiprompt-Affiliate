/**
 * ช่องทางแจกแอป — ตัดสินตอน build (ค่า EXPO_PUBLIC_* ถูกฝังลง bundle ตอน build)
 *
 *   EXPO_PUBLIC_DISTRIBUTION=play  → build ที่ส่งขึ้น Google Play
 *   ไม่ตั้ง / ค่าอื่น              → APK ที่แจกผ่านเว็บเอง (มีระบบดาวน์โหลด-ติดตั้งอัปเดตในแอป)
 *
 * ทำไมต้องแยก: นโยบาย Google Play ห้ามแอปที่ลงผ่าน Play อัปเดตตัวเองด้วยวิธีอื่นนอกจาก Play
 * และจำกัดสิทธิ์ REQUEST_INSTALL_PACKAGES → build Play ปิดระบบอัปเดตในแอป (app.config.js บล็อกสิทธิ์นี้ด้วย)
 * แล้วพาไปหน้าแอปใน Play Store แทน
 */

import { Linking } from 'react-native';

/** แพ็กเกจแอปนี้ — ต้องตรงกับ android.package ใน app.json */
export const ANDROID_PACKAGE = 'com.thaiprompt.affiliate';

/** true = build สำหรับ Google Play */
export const IS_PLAY_BUILD = process.env.EXPO_PUBLIC_DISTRIBUTION === 'play';

const PLAY_APP_URL = `market://details?id=${ANDROID_PACKAGE}`;
const PLAY_WEB_URL = `https://play.google.com/store/apps/details?id=${ANDROID_PACKAGE}`;

/**
 * เปิดหน้าแอปนี้ใน Play Store (แอป Play ก่อน ไม่มีค่อยเปิดเว็บ)
 * @returns true = เปิดได้
 */
export const openPlayStoreListing = async (): Promise<boolean> => {
  for (const url of [PLAY_APP_URL, PLAY_WEB_URL]) {
    try {
      await Linking.openURL(url);
      return true;
    } catch {
      // ลองลิงก์ถัดไป
    }
  }
  return false;
};
