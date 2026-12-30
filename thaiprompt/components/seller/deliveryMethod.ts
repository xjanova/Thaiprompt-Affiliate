/**
 * วิธีส่งของออเดอร์ร้าน e-commerce → ป้าย + ไอคอน (ใช้ทั้งหน้าร้านของฉันและหน้ารายการออเดอร์)
 *
 * pickup = ลูกค้ามารับเองที่ร้าน — ห้ามแสดงเป็น "พัสดุ" (ร้านจะแพ็กส่งทั้งที่ลูกค้ามารับ)
 */

export interface DeliveryMethodInfo {
  label: string;
  icon: 'storefront' | 'moped' | 'package';
}

export const deliveryMethodInfo = (method: string | null | undefined): DeliveryMethodInfo => {
  if (method === 'pickup') return { label: 'รับที่ร้าน', icon: 'storefront' };
  if (method === 'express') return { label: 'ส่งของด่วน', icon: 'moped' };
  if (method === 'rider') return { label: 'ไรเดอร์', icon: 'moped' };
  return { label: 'พัสดุ', icon: 'package' };
};
