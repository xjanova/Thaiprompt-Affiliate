/**
 * บอกผู้ซื้อว่าของน่าจะเสร็จกี่โมง — จากเวลาที่ร้านกดตอนรับออเดอร์ (2026-12-25)
 *
 * แสดงเฉพาะตอนร้านกำลังทำ · ร้านไม่ได้บอกเวลา = ไม่แสดงอะไร (ไม่เดาแทนร้าน)
 */

import { clockTh } from '@/components/merchant/fmHelpers';
import type { FmOrder } from '@/services/api/taladsodApi';
import { lastClockOffset, msUntil } from '@/utils/serverClock';

export const prepExpectText = (
  order: Pick<FmOrder, 'order_status' | 'prep_due_at'>,
  now: number = Date.now(),
  clockOffset: number = lastClockOffset()
): string | null => {
  if (!['accepted', 'preparing'].includes(String(order.order_status))) return null;
  const left = msUntil(order.prep_due_at, clockOffset, now);
  if (left === null) return null;
  if (left <= 0) return 'ใกล้เสร็จแล้ว ร้านกำลังเร่งทำให้อยู่';
  return `ร้านบอกว่าน่าจะเสร็จประมาณ ${clockTh(order.prep_due_at, new Date(now))}`;
};
