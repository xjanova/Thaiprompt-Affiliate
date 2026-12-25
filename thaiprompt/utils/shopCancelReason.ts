/**
 * เหตุผลที่ร้านยกเลิก สำหรับหน้าออเดอร์ของผู้ซื้อ — ตัวช่วยล้วน ทดสอบด้วย jest ได้
 *
 * - ร้าน e-commerce: server เติมคำนำ "ร้านยกเลิก: " ไว้หน้า cancellation_reason
 * - ตลาดไทยพร้อม: server ส่ง cancelled_by = "seller" มาคู่กับ cancel_reason
 * คืน null เมื่อร้านไม่ได้เป็นคนยกเลิก หรือไม่มีเหตุผล (หน้าจอแสดงแบบเดิม)
 */

const SHOP_PREFIX = /^ร้านยกเลิก\s*:\s*/;

const clean = (value: unknown): string => (typeof value === 'string' ? value.trim() : '');

/** ออเดอร์ร้าน e-commerce */
export const onlineShopCancelReason = (
  order: { status?: unknown; cancellation_reason?: unknown } | null | undefined
): string | null => {
  if (order?.status !== 'cancelled' && order?.status !== 'refunded') return null;
  const text = clean(order.cancellation_reason);
  if (!SHOP_PREFIX.test(text)) return null;
  return text.replace(SHOP_PREFIX, '').trim() || null;
};

/** ออเดอร์ตลาดไทยพร้อม */
export const freshShopCancelReason = (
  order: { order_status?: unknown; cancelled_by?: unknown; cancel_reason?: unknown } | null | undefined
): string | null => {
  if (order?.order_status !== 'cancelled' || order.cancelled_by !== 'seller') return null;
  return clean(order.cancel_reason).replace(SHOP_PREFIX, '').trim() || null;
};
