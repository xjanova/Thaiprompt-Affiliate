/**
 * queuedStatus — หน้างานไรเดอร์ตอนมีปุ่มสถานะค้างรอเน็ต (ตรรกะล้วน ไม่มี UI)
 *
 * server ยังไม่รู้ว่ากดไปแล้ว แต่ไรเดอร์ต้องทำขั้นต่อไปได้ → แสดงงานเหมือนปุ่มนั้นสำเร็จแล้ว
 * พอส่งถึง server จริง ข้อมูลจาก server จะแทนที่เอง
 */

import type { QueuedAction } from '@/services/actionQueue';
import type { RiderJobAction, RiderJobDetail } from '@/services/api/riderApi';
import { JOB_STATUS_LABEL } from './riderHelpers';

/** ปุ่มที่เก็บไว้ส่งทีหลังได้ (server รับซ้ำได้โดยไม่เกิดผลสองครั้ง) */
export type QueueableRiderStatus = 'picking_up' | 'picked_up' | 'delivering';

const ORDER: Record<string, number> = { accepted: 1, picking_up: 2, picked_up: 3, delivering: 4 };

/** ปุ่มที่กดต่อได้หลังขั้นนั้น */
const nextActions = (job: RiderJobDetail, status: QueueableRiderStatus): RiderJobAction[] => {
  const allowed = job.allowed_actions || [];
  if (status === 'picking_up') return allowed.filter((a) => a !== 'picking_up');
  const atCustomer: RiderJobAction = job.handover?.required ? 'handover_scan' : 'deliver';
  return status === 'picked_up' ? ['delivering', atCustomer, 'fail'] : [atCustomer, 'fail'];
};

/** งานจบ/หลุดมือไปแล้ว หรือ server ถึงขั้นนั้นแล้ว = ปุ่มที่ค้างไม่มีผล */
export const isQueuedStatusStale = (job: Pick<RiderJobDetail, 'status' | 'is_mine'>, action: string): boolean => {
  const current = ORDER[job.status];
  const target = ORDER[action];
  return !job.is_mine || !current || !target || current >= target;
};

/** งานตามที่ไรเดอร์เห็น = งานจาก server + ปุ่มที่กดค้างไว้ตามลำดับ */
export const applyQueuedStatus = (job: RiderJobDetail, queued: readonly QueuedAction[]): RiderJobDetail =>
  queued.reduce<RiderJobDetail>((view, item) => {
    if (item.kind !== 'rider_status' || item.targetId !== job.id || isQueuedStatusStale(view, item.action)) return view;
    const status = item.action as QueueableRiderStatus;
    return { ...view, status, status_text: JOB_STATUS_LABEL[status], allowed_actions: nextActions(view, status) };
  }, job);
