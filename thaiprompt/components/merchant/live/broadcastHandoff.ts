/**
 * ส่งลิงก์หน้าส่งภาพ (broadcast_url) จากหน้าควบคุมไปหน้าส่งภาพ — เก็บในหน่วยความจำของแอปเท่านั้น
 *
 * ⚠️ broadcast_url เป็นลิงก์มีลายเซ็นที่เปิดกล้องส่งภาพเข้าไลฟ์ของร้านได้ (อายุ 30 นาที)
 *   - ห้ามส่งเป็น route param (จะไปอยู่ในประวัติการนำทาง/log ของ router)
 *   - ห้ามเก็บลงเครื่อง (AsyncStorage/SecureStore/ไฟล์) และห้าม log
 *   - หน้าส่งภาพ "หยิบ" ไปครั้งเดียวแล้วลบออกจากที่นี่ทันที (take)
 *   - ค้างไว้นานเกินอายุลิงก์ = ทิ้งเอง
 */

import { BROADCAST_URL_TTL_MS, type SellerLiveSession } from '@/services/api/sellerLiveApi';

export interface BroadcastHandoff {
  sessionId: number;
  /** ⚠️ ความลับ */
  url: string;
  /** เวลาที่ server ออกลิงก์ (ms) — ใช้ตัดสินว่าหมดอายุหรือยัง */
  issuedAt: number;
  /** ข้อมูลไลฟ์ล่าสุดตอนเตรียมช่อง (ให้หน้าส่งภาพแสดงสถานะได้ทันทีไม่ต้องรอโหลด) */
  session: SellerLiveSession | null;
}

let pending: BroadcastHandoff | null = null;

/** เผื่อเวลาเครือข่าย/นาฬิกาเครื่อง — เหลือน้อยกว่านี้ถือว่าหมดอายุแล้ว */
const EXPIRY_MARGIN_MS = 60 * 1000;

export const isBroadcastUrlFresh = (issuedAt: number, now: number = Date.now()): boolean =>
  now - issuedAt < BROADCAST_URL_TTL_MS - EXPIRY_MARGIN_MS;

/** หน้าควบคุมวางลิงก์ไว้ก่อนเปิดหน้าส่งภาพ */
export const putBroadcastHandoff = (handoff: BroadcastHandoff): void => {
  pending = handoff;
};

/** หน้าส่งภาพหยิบลิงก์ของไลฟ์นี้ (หยิบแล้วลบทิ้งทันที · ไลฟ์ไม่ตรง/หมดอายุ = null) */
export const takeBroadcastHandoff = (sessionId: number): BroadcastHandoff | null => {
  const item = pending;
  pending = null;
  if (!item || item.sessionId !== sessionId || !isBroadcastUrlFresh(item.issuedAt)) return null;
  return item;
};

/** ล้างลิงก์ที่ค้าง (เช่น เปิดหน้าส่งภาพไม่สำเร็จ) */
export const clearBroadcastHandoff = (): void => {
  pending = null;
};
