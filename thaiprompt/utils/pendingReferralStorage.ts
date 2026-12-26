/**
 * เก็บรหัสชวนเพื่อนของการเข้าสู่ระบบด้วย LINE รอบนี้ไว้ในเครื่อง
 *
 * ทำไม: ระหว่างผู้ใช้อยู่ในแอป LINE Android อาจฆ่าแอปทิ้ง ค่าใน utils/referralCode.ts (หน่วยความจำ) หายหมด
 *   → บัญชีใหม่ไปอยู่ใต้ผู้แนะนำตั้งต้นแทนคนที่ชวนจริง และย้ายเองไม่ได้
 * ผูกกับ state ของรอบนั้น + อายุ 15 นาที (เท่ากับอายุ state ฝั่งเซิร์ฟเวอร์) → รหัสเก่าไม่ติดไปถึงคนถัดไปที่ใช้เครื่องเดียวกัน
 */

import * as SecureStore from 'expo-secure-store';
import { normalizeReferralCode } from './referralCode';

/** คีย์ใน SecureStore (อักษร a-z0-9._- เท่านั้น) */
const STORAGE_KEY = 'line_pending_referral';

/** อายุสูงสุด (มิลลิวินาที) */
export const PENDING_REFERRAL_MAX_AGE_MS = 15 * 60 * 1000;

/** จำรหัสก่อนเปิดหน้า LINE — ไม่มีรหัส = ล้างของรอบก่อน (เก็บไม่ได้ไม่ขวางการเข้าสู่ระบบ) */
export const savePendingReferral = async (raw: unknown, state: string | undefined): Promise<void> => {
  const code = normalizeReferralCode(raw);
  if (!code || !state) {
    await clearPendingReferral();
    return;
  }
  try {
    await SecureStore.setItemAsync(STORAGE_KEY, JSON.stringify({ code, state, createdAt: Date.now() }));
  } catch {
    // เซิร์ฟเวอร์จำรหัสไว้คู่กับ state อีกชั้นอยู่แล้ว
  }
};

/** อ่านรหัสของรอบนี้ — state ต้องตรงและยังไม่หมดอายุ */
export const loadPendingReferral = async (state: string): Promise<string | undefined> => {
  try {
    const raw = await SecureStore.getItemAsync(STORAGE_KEY);
    if (!raw) return undefined;
    const saved = JSON.parse(raw) as { code?: unknown; state?: unknown; createdAt?: unknown } | null;
    if (!saved || saved.state !== state || typeof saved.createdAt !== 'number') return undefined;
    if (Date.now() - saved.createdAt > PENDING_REFERRAL_MAX_AGE_MS) return undefined;
    return normalizeReferralCode(saved.code);
  } catch {
    return undefined;
  }
};

/** ลบหลังแลก code แล้ว */
export const clearPendingReferral = async (): Promise<void> => {
  try {
    await SecureStore.deleteItemAsync(STORAGE_KEY);
  } catch {
    // ลบไม่ได้ก็หมดอายุเอง
  }
};
