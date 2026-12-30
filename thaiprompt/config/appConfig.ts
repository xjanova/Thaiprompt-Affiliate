/**
 * App Configuration — ค่าคงที่ของแอป + Feature Flags
 *
 * Feature Flags ถูกอ่านจริงในแอป (แท็บ / หน้าแรก / โปรไฟล์ / กระเป๋าเงิน) ผ่าน isFeatureEnabled()
 * เปลี่ยนค่าแล้วต้องออก build ใหม่
 *
 * ⚠️ นโยบาย Google Play (build ที่ขึ้นสโตร์):
 *   - ห้ามมีเนื้อหา MLM / สายงาน / rank / PV / คอมมิชชั่นหลายชั้น / คริปโต / ลงทุน / ดูคลิปได้เงิน ในแอป
 *   - ทุกอย่างที่เกี่ยวกับเครือข่ายอยู่บนเว็บไซต์ แอปมีแค่ปุ่ม "จัดการบนเว็บไซต์" (WebsiteButton)
 *   - ห้ามขายสินค้าดิจิทัล (เช่น ดูดวงแบบเสียเงิน) ผ่านกระเป๋าเงิน/ช่องทางอื่นที่ไม่ใช่ Play Billing
 */

import * as Application from 'expo-application';
import { resolveBuildNumber, resolveRequestBuild, resolveVersionName } from './appBuild';
import { IS_PLAY_BUILD } from './distribution';

// =====================================================
// App Info
// =====================================================

/**
 * ค่าสำรองเมื่ออ่านจาก native ไม่ได้ (เว็บ / เทสต์) — ตรงกับ app.json ตอนออก build ล่าสุด
 * build จริงบนเครื่องอ่านจาก expo-application เสมอ (ไม่ต้องแก้เลขนี้ทุกครั้งที่ออกเวอร์ชัน)
 */
const FALLBACK_VERSION = '3.390.0';
const FALLBACK_BUILD = 47;

export const APP_INFO = {
  NAME: 'Thai Prompt APP',
  /** ชื่อเวอร์ชันที่ติดตั้งอยู่จริง (nativeApplicationVersion) */
  VERSION: resolveVersionName(Application.nativeApplicationVersion, FALLBACK_VERSION),
  /** versionCode ที่ติดตั้งอยู่จริง (nativeBuildVersion) */
  BUILD_NUMBER: resolveBuildNumber(Application.nativeBuildVersion, FALLBACK_BUILD),
  BUILD_DATE: '2026-10-05',
  BUNDLE_ID: 'com.thaiprompt.affiliate',

  // App URLs (EXPO_PUBLIC_WEB_URL ใช้เฉพาะตอนทดสอบกับเว็บในเครื่อง — build จริงไม่ตั้ง)
  WEBSITE: process.env.EXPO_PUBLIC_WEB_URL?.trim() || 'https://main.thaiprompt.online',
  SUPPORT_EMAIL: 'support@thaiprompt.online',
  TERMS_URL: 'https://main.thaiprompt.online/terms-of-service',
  PRIVACY_URL: 'https://main.thaiprompt.online/privacy-policy',
  /** หน้าอธิบายการลบบัญชี (กรอกใน Play Console > Data safety) */
  ACCOUNT_DELETION_URL: 'https://main.thaiprompt.online/account/delete',
};

/**
 * เลขชุดฟีเจอร์ขั้นต่ำที่โค้ดแอปนี้รองรับ — "พื้น" ของ header X-App-Build
 * server ใช้ตัดสินว่าแอปรองรับฟีเจอร์ใหม่หรือยัง (≥ 43 = ส่งมอบด้วย QR · ≥ 44 = ไรเดอร์ + ด่านยืนยันตัวตน AI eKYC)
 *
 * เพิ่มเลขนี้เฉพาะเมื่อโค้ดรองรับสัญญาฟีเจอร์ชุดใหม่ของ server แล้วจริง
 */
export const APP_FEATURE_BUILD = 44;

/**
 * เลขที่ส่งใน header X-App-Build ทุก request (2026-10-13)
 * = versionCode จริงของเครื่อง (APP_INFO.BUILD_NUMBER) แต่ไม่ต่ำกว่า APP_FEATURE_BUILD
 *   → server เห็นเลข build จริง (ตัวอัปเดตในแอป / บันทึก client_app_build) และ build ทดสอบที่เลขต่ำผิดปกติยังไม่ตกด่านไรเดอร์/eKYC
 */
export const APP_REQUEST_BUILD = resolveRequestBuild(APP_INFO.BUILD_NUMBER, APP_FEATURE_BUILD);

// =====================================================
// Feature Flags (Local)
// =====================================================

export const FEATURES = {
  // Authentication
  LINE_LOGIN_ENABLED: true,
  // Facebook / Google: ปุ่มแสดงจริงเมื่อเซิร์ฟเวอร์เปิดใช้ด้วย (/api/v1/auth/social/status) — false = ปิดในแอปแม้เซิร์ฟเวอร์เปิด
  FACEBOOK_LOGIN_ENABLED: true,
  GOOGLE_LOGIN_ENABLED: true,
  APPLE_LOGIN_ENABLED: false,

  // บริการหลักในแอป
  WALLET_ENABLED: true,
  KYC_ENABLED: true,
  RIDER_ENABLED: true,
  SHOPPING_ENABLED: true,
  TALADSOD_ENABLED: true,
  MERCHANT_ENABLED: true,
  /** ชวนเพื่อนแบบชั้นเดียว (รหัส + QR + ลิงก์) */
  REFERRAL_ENABLED: true,
  /**
   * ผังสมาชิก (2026-12-18): ดู/ค้นหาผังผู้บริโภค 5 ชั้น · ผังผู้บริหาร 20 ชั้น · อัปเกรดนักธุรกิจ
   * แสดงแค่โครงสร้างผัง ไม่มีตัวเลขเงิน/อัตรา/คะแนน — false = ซ่อนเมนูและปิดหน้า
   * build Play ปิดไว้ (2026-12-30): ผังหลายชั้น + อัปเกรดนักธุรกิจ เสี่ยงโดนมองว่าเป็นแอปเครือข่าย
   */
  MEMBER_TREE_ENABLED: !IS_PLAY_BUILD,
  /** ดูดวงไพ่ทาโรต์ — ฟรีในแอปเท่านั้น */
  TAROT_ENABLED: true,
  /** เรียกช่าง/บริการ (ลูกค้า) + รับงานช่าง (ผู้ให้บริการ) */
  SERVICES_ENABLED: true,
  SUPPORT_TICKETS_ENABLED: true,
  PUSH_NOTIFICATIONS_ENABLED: true,

  // ปิดถาวรใน build สโตร์ (นโยบาย Google Play)
  /** rank / คอมมิชชั่นหลายชั้น / รายได้ → อยู่บนเว็บเท่านั้น (ตัวผังสมาชิกเปิดแยกด้วย MEMBER_TREE_ENABLED) */
  MLM_ENABLED: false,
  /** โอนเงินระหว่างผู้ใช้ (P2P) — ต้องทำ Financial features declaration ก่อนเปิด */
  P2P_TRANSFER_ENABLED: false,
  /** ดูดวงแบบเสียเงินผ่านกระเป๋าเงิน (ต้องใช้ Play Billing) */
  PAID_TAROT_ENABLED: false,
  /** แชร์ตำแหน่งให้แอดมิน (เลิกใช้ — ไรเดอร์ใช้ระบบติดตามระหว่างส่งงานแทน) */
  ADMIN_GPS_SHARING_ENABLED: false,
  /** คริปโต / โทเคน / ลงทุน / ดูคลิปได้เงิน */
  CRYPTO_ENABLED: false,

  // ปิดเฉพาะ build Play (2026-12-30) — APK ที่แจกผ่านเว็บยังใช้ได้ครบ
  /** สติ๊กเกอร์ ของแต่ง ของขวัญในไลฟ์ — ของดิจิทัลต้องจ่ายผ่าน Play Billing เท่านั้น (ทิปที่ถึงผู้รับเต็มจำนวนไม่เข้าข่าย) */
  DIGITAL_GIFTS_ENABLED: !IS_PLAY_BUILD,
  /** ส่งไลฟ์ต่อไปแพลตฟอร์มอื่น — ขายเป็นแพ็กในแอป (บริการดิจิทัล) */
  LIVE_RESTREAM_ENABLED: !IS_PLAY_BUILD,
  /** เรื่องเครือข่ายที่เหลือ: เลือกสมัครเป็นนักธุรกิจ · คอร์สพาร์ทเนอร์ · ส่วนแบ่งในเขต · ทางเข้าหลังบ้านเว็บแบบล็อกอินให้ */
  NETWORK_CONTENT_ENABLED: !IS_PLAY_BUILD,

  // App Behaviors
  OFFLINE_MODE_ENABLED: true,
  DARK_MODE_ENABLED: true,
};

export type FeatureFlag = keyof typeof FEATURES;

/**
 * ตรวจสอบว่าฟีเจอร์เปิดใช้งานหรือไม่
 *
 * @example if (isFeatureEnabled('P2P_TRANSFER_ENABLED')) { ... }
 */
export const isFeatureEnabled = (feature: FeatureFlag): boolean => FEATURES[feature] ?? false;

// =====================================================
// Theme Configuration (Legacy — หน้าจอใหม่ใช้ '@/theme')
// =====================================================

export const THEME_CONFIG = {
  PRIMARY: '#E6B347',
  PRIMARY_DARK: '#B8892A',
  PRIMARY_LIGHT: '#F6ECCF',

  SECONDARY: '#10B981',
  SECONDARY_DARK: '#059669',
  SECONDARY_LIGHT: '#34D399',

  ACCENT: '#D98E3F',
  ACCENT_DARK: '#B06F2F',
  ACCENT_LIGHT: '#F4E3CC',

  SUCCESS: '#34A96A',
  WARNING: '#D98324',
  ERROR: '#D9483B',
  INFO: '#3A7BC0',

  DARK: {
    BACKGROUND: '#1D1912',
    SURFACE: '#272118',
    CARD: '#2D261C',
    BORDER: '#352B1D',
    TEXT_PRIMARY: '#ECE3D2',
    TEXT_SECONDARY: '#A89C84',
    TEXT_MUTED: '#7D7260',
  },

  LIGHT: {
    BACKGROUND: '#F3EEE4',
    SURFACE: '#ECE5D8',
    CARD: '#F8F4EC',
    BORDER: '#CDC1AD',
    TEXT_PRIMARY: '#544C40',
    TEXT_SECONDARY: '#857A67',
    TEXT_MUTED: '#A89E8B',
  },
};

/** ดึงชุดสีตามโหมด (legacy) */
export const getThemeColors = (isDark: boolean) => (isDark ? THEME_CONFIG.DARK : THEME_CONFIG.LIGHT);

// =====================================================
// API Configuration
// =====================================================

export const API_CONFIG = {
  PRODUCTION_URL: 'https://main.thaiprompt.online/api/v1',
  DEVELOPMENT_URL: 'https://member123.thaiprompt.online/api/v1',

  DEFAULT_TIMEOUT: 30000,
  UPLOAD_TIMEOUT: 120000,

  MAX_RETRIES: 3,
  RETRY_DELAY: 1000,

  CACHE_DURATION: 5 * 60 * 1000,
  OFFLINE_CACHE_DURATION: 24 * 60 * 60 * 1000,
};

// =====================================================
// UI Configuration
// =====================================================

export const UI_CONFIG = {
  ANIMATION_SHORT: 150,
  ANIMATION_MEDIUM: 300,
  ANIMATION_LONG: 500,
  MIN_TOUCH_SIZE: 44,
  CARD_BORDER_RADIUS: 16,
  SPACING_XS: 4,
  SPACING_SM: 8,
  SPACING_MD: 16,
  SPACING_LG: 24,
  SPACING_XL: 32,
};

// =====================================================
// Validation Rules
// =====================================================

export const VALIDATION = {
  PASSWORD_MIN_LENGTH: 8,
  PASSWORD_MAX_LENGTH: 50,
  USERNAME_MIN_LENGTH: 3,
  USERNAME_MAX_LENGTH: 50,
  PHONE_PATTERN: /^[0-9]{10}$/,
  EMAIL_PATTERN: /^[^@\s]+@[^@\s]+\.[^@\s]+$/,
  ID_CARD_PATTERN: /^[0-9]{13}$/,
};
