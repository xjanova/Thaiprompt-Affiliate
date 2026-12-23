/**
 * แก้สต็อกแบบไม่เขียนทับยอดที่ขายไประหว่างเปิดหน้าแก้ (สินค้าร้านค้า + เมนูร้านอาหาร)
 *
 * ส่ง expected_stock_quantity = จำนวนที่ร้านเห็นก่อนแก้ → ของจริงไม่ตรงแล้ว server ตอบ 409 STOCK_CHANGED ไม่บันทึก
 */

import type { ApiFailure } from '@/services/api/client';

/** จำนวนจริงตอนนี้จากคำตอบ 409 STOCK_CHANGED (null = เป็นปัญหาอื่น หรือ server ไม่ได้บอกจำนวน) */
export const stockChangedTo = (res: Pick<ApiFailure, 'code' | 'data'>): number | null => {
  if (res.code !== 'STOCK_CHANGED') return null;
  const raw = res.data?.stock_quantity ?? res.data?.quantity_available;
  const n = raw === undefined || raw === null || raw === '' ? NaN : Number(raw);
  return Number.isInteger(n) ? Math.max(0, n) : null;
};

/** ข้อความในแผ่นแก้สต็อก — ช่องกรอกเปลี่ยนเป็นจำนวนล่าสุดแล้ว ให้ร้านใส่จำนวนที่ถูกอีกครั้ง */
export const stockChangedText = (latest: number): string =>
  `จำนวนเพิ่งเปลี่ยนระหว่างที่คุณแก้ ตอนนี้เหลือ ${latest.toLocaleString('th-TH')} ใส่จำนวนที่ถูกต้องแล้วบันทึกอีกครั้ง`;

/**
 * แนบจำนวนที่ร้านเห็นก่อนแก้ไปกับการแก้เมนู (เฉพาะเมื่อแก้จำนวนจริง และเดิมนับสต็อกอยู่)
 * เพิ่งเปิดนับสต็อกครั้งแรก = ไม่มีค่าเดิมให้เทียบ → ไม่แนบ
 */
export const withExpectedStock = <T extends { quantity_available?: number }>(
  patch: T,
  base: { trackStock: boolean; qtyText: string }
): T & { expected_stock_quantity?: number } => {
  if (patch.quantity_available === undefined || !base.trackStock || !/^\d+$/.test(base.qtyText.trim())) return patch;
  return { ...patch, expected_stock_quantity: Number(base.qtyText.trim()) };
};
