/**
 * shopPrepText — บอกไรเดอร์ว่าของที่ร้านเสร็จหรือยัง (job.shop_prep จาก server · เฉพาะตลาดไทยพร้อมก่อนรับของ)
 *
 * ร้านไม่ได้บอกเวลา / server รุ่นเก่า / รับของไปแล้ว = null (ไม่แสดง)
 */

import { msUntil } from '@/utils/serverClock';

export interface ShopPrep {
  ready: boolean;
  ready_at: string | null;
  due_at: string | null;
}

export const shopPrepText = (
  prep: ShopPrep | null | undefined,
  now: number = Date.now(),
  clockOffset: number = 0
): { title: string; message: string; ready: boolean } | null => {
  if (!prep) return null;
  if (prep.ready) return { title: 'ของพร้อมแล้ว', message: 'ร้านทำเสร็จแล้ว ไปรับได้เลย', ready: true };

  const left = msUntil(prep.due_at, clockOffset, now);
  if (left === null) return null;
  const due = new Date(prep.due_at as string);
  const clock = `${String(due.getHours()).padStart(2, '0')}:${String(due.getMinutes()).padStart(2, '0')} น.`;
  return left > 0
    ? { title: `ของเสร็จ ${clock}`, message: `อีกประมาณ ${Math.ceil(left / 60_000)} นาที ร้านกำลังทำอยู่`, ready: false }
    : { title: 'ของใกล้เสร็จแล้ว', message: `ร้านบอกไว้ว่าเสร็จ ${clock}`, ready: false };
};
