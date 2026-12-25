/**
 * jobBar — ตัดสินว่าแถบปุ่มท้ายจอของหน้างานไรเดอร์ต้องมีปุ่มอะไร (ตรรกะล้วน ไม่มี UI)
 *
 * หลักคิด: ไรเดอร์ถือมือถือมือเดียว ปุ่มที่ต้องกดต่อไปอยู่ตำแหน่งเดิมล่างจอเสมอ
 *   - ปุ่มสถานะกับปุ่มนำทางเป็นปุ่มเดียว: picking_up = "นำทางไปร้าน" · delivering = "นำทางไปหาลูกค้า"
 *   - ระหว่างทาง: ปุ่มหลัก = สิ่งที่ทำตอนถึง (สแกน/รับของ/ส่งสำเร็จ) · ปุ่มรอง = เปิดแผนที่อีกครั้ง
 *   - ปุ่มสถานะมาจาก job.allowed_actions ของ server เท่านั้น (ปุ่มนำทางไม่เปลี่ยนสถานะ จึงคิดในแอปได้)
 */

import type { RiderJobAction, RiderJobDetail, RiderJobSummary } from '@/services/api/riderApi';

/** ปุ่มท้ายจอ = การกระทำของ server + ปุ่มเปิดแผนที่ซ้ำ (ไม่เปลี่ยนสถานะงาน) */
export type JobBarAction = RiderJobAction | 'navigate_pickup' | 'navigate_dropoff';

export interface JobBar {
  primary: JobBarAction | null;
  secondary: JobBarAction | null;
}

/** ลำดับขั้นของงาน — ตัวแรกที่ server อนุญาต = ปุ่มหลัก */
const FLOW_ORDER: RiderJobAction[] = [
  'accept',
  'picking_up',
  'picked_up',
  'pickup_scan',
  'delivering',
  'deliver',
  'handover_scan',
];

type BarJob = Pick<RiderJobDetail, 'status' | 'is_mine' | 'allowed_actions' | 'handover' | 'errand'>;

/** จุดหมายตอนนี้: ยังไม่ได้ของ = จุดรับ · ได้ของแล้ว = จุดส่ง · ไม่ใช่งานของเรา/งานจบ = null */
export const jobDestination = (job: Pick<BarJob, 'status' | 'is_mine'>): 'pickup' | 'dropoff' | null => {
  if (!job.is_mine) return null;
  switch (job.status) {
    case 'accepted':
    case 'picking_up':
      return 'pickup';
    case 'picked_up':
    case 'delivering':
      return 'dropoff';
    default:
      return null;
  }
};

/** ปุ่มหลัก + ปุ่มรองของแถบท้ายจอ */
export const jobBarActions = (job: BarJob): JobBar => {
  const allowed = new Set<RiderJobAction>(job.allowed_actions || []);
  const handoverRequired = !!job.handover?.required;
  // งานฝากซื้อ: กดรับของได้หลังลูกค้ายืนยันราคาแล้วเท่านั้น
  const errandWaiting = !!job.errand && !job.errand.can_pick_up;

  const steps: JobBarAction[] = FLOW_ORDER.filter((action) => {
    if (!allowed.has(action)) return false;
    // งานส่งมอบด้วย QR ไม่มีปุ่ม "ส่งสำเร็จ" (กันไว้แม้ server จะยังส่ง deliver มา) · งานแบบเดิมไม่มีปุ่มสแกนลูกค้า
    if (action === 'deliver') return !handoverRequired;
    if (action === 'handover_scan') return handoverRequired;
    if (action === 'picked_up') return !errandWaiting;
    return true;
  });

  const destination = jobDestination(job);
  const navigates = steps.includes('picking_up') || steps.includes('delivering');
  if (destination && !navigates) {
    const navigate: JobBarAction = destination === 'pickup' ? 'navigate_pickup' : 'navigate_dropoff';
    if (steps.length > 0) {
      steps.splice(1, 0, navigate);
    } else if (errandWaiting && destination === 'pickup') {
      // รอลูกค้ายืนยันราคา: ยังไม่มีขั้นให้กด (แจ้งราคาอยู่ในการ์ดฝากซื้อ) เหลือแค่เปิดแผนที่ → เป็นปุ่มรอง ไม่ชวนให้กดผิดขั้น
      return { primary: null, secondary: navigate };
    }
    // ไม่มีขั้นให้กดเลย (เช่น ลูกค้าแจ้งปัญหา รอทีมงานตัดสิน) = ไม่มีปุ่มนำทาง
  }

  return { primary: steps[0] ?? null, secondary: steps[1] ?? null };
};

/** งานที่จุดรับใกล้ที่สุด 1 ใบ (ไม่รู้ระยะ = ท้ายแถว · ระยะเท่ากัน = ตามลำดับของ server) */
export const nearestJob = (
  jobs: readonly RiderJobSummary[] | null | undefined,
  exclude: ReadonlySet<number> = new Set()
): RiderJobSummary | null => {
  let best: RiderJobSummary | null = null;
  let bestKm = Infinity;
  for (const job of jobs ?? []) {
    if (exclude.has(job.id) || !(job.allowed_actions || []).includes('accept')) continue;
    const km = typeof job.distance_to_pickup_km === 'number' ? job.distance_to_pickup_km : Infinity;
    if (!best || km < bestKm) {
      best = job;
      bestKm = km;
    }
  }
  return best;
};
