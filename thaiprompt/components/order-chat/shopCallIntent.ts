/**
 * กดปุ่ม "โทรหาร้าน" ในแอป → หน้าโทรเริ่มโทรให้เลย · เปิดหน้านั้นจากลิงก์/แจ้งเตือน → ต้องกดโทรเอง
 * (ลิงก์จากภายนอกจึงสั่งให้เครื่องผู้ใช้โทรออกเองไม่ได้)
 */

import type { ShopCallType } from '@/services/api/orderChatApi';

const VALID_MS = 5000;

let pressed: { key: string; at: number } | null = null;

const keyOf = (type: ShopCallType, shopId: number): string => `${type}:${shopId}`;

export const rememberCallPress = (type: ShopCallType, shopId: number): void => {
  pressed = { key: keyOf(type, shopId), at: Date.now() };
};

/** ใช้ได้ครั้งเดียว */
export const takeCallPress = (type: ShopCallType, shopId: number): boolean => {
  const fresh = pressed !== null && pressed.key === keyOf(type, shopId) && Date.now() - pressed.at <= VALID_MS;
  pressed = null;
  return fresh;
};
