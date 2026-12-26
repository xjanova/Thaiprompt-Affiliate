/**
 * กติกาการเดินขั้นของโหมดสอน (น้อง Eve) — ส่วนที่ไม่ผูกกับจอ เพื่อให้เทสต์ได้ทุกกรณี
 *
 * เจ้าของสั่ง 2026-12-22: "การสอนในแอพควรมีสเต็ปที่ถูกต้อง ถ้าข้ามหรือหน้าไม่ถูกต้องสอดคล้องควรหยุดการสอนเอง"
 *   - สอนได้เฉพาะจอที่บทนั้นประกาศไว้ (tour.pages) · ออกจากจอนั้น = หยุดเอง
 *   - ขั้นที่ต้องมีจุดชี้ แต่จุดนั้นไม่อยู่บนจอ = หยุดเอง (ไม่ปล่อยให้กดผ่านทั้งที่หน้าไม่ตรง)
 *   - ขั้น optional คือของที่มีเฉพาะบางสถานะ (เช่น ตะกร้าว่าง) — ไม่มีบนจอ = ไม่นำมาสอนตั้งแต่แรก ไม่ใช่การข้าม
 *   - ขั้นที่ต้องแตะ ไปต่อเมื่อหน้าจอเปลี่ยนตามจริงเท่านั้น (แตะแล้วฟอร์มยังไม่ผ่าน = อยู่ขั้นเดิม)
 */

import type { Tour, TourStep } from '@/services/api/eveTourApi';

/** จุดชี้นี้พร้อมสอนไหม: อยู่บนจอ + (ขั้นที่ต้องแตะ) ปุ่มกดได้จริง */
export type HasTarget = (step: TourStep) => boolean;

export type StopReason =
  /** ไปจอที่ไม่ใช่ของบทนี้ */
  | 'screen-left'
  /** แตะตามที่สอนแล้วเปิดจอใหม่ — บทของจอนี้จบแค่นี้ */
  | 'screen-opened'
  /** หาจุดที่ต้องสอนไม่เจอบนจอ */
  | 'target-missing'
  /** จุดที่กำลังสอนหายไประหว่างทาง */
  | 'target-lost';

/** จอนี้เป็นจอของบทสอนนี้ไหม */
export const isTourScreen = (tour: Tour, screen: string): boolean => tour.pages.includes(screen);

/**
 * บทที่สอนได้จริงตอนนี้: ตรงจอ และมีจุดชี้อย่างน้อย 1 จุดอยู่บนจอ
 * เช่นจอไรเดอร์มีสองบท (สมัคร / ใช้งาน) — คนที่เป็นไรเดอร์แล้วต้องไม่เห็นบทสมัคร
 */
export function teachableTours(tours: Tour[], screen: string, has: (target: string) => boolean): Tour[] {
  return tours.filter((t) => {
    if (!isTourScreen(t, screen)) return false;
    const targets = t.steps.map((s) => s.target).filter((x): x is string => !!x);
    return !targets.length || targets.some(has);
  });
}

/**
 * ขั้นถัดไปที่สอนได้ — ขั้น optional ที่ไม่มีบนจอถูกเลยไปทันที (ไม่โผล่การ์ดให้เห็นแวบๆ)
 * settle = เพิ่งแตะ/กรอก จอยังเปลี่ยนไม่เสร็จ → ยังไม่ตัดสิน คืนขั้นถัดไปตรงๆ แล้วให้ตัวหาเป้ารอเอง
 * คืน steps.length = จบบท
 */
export function nextIndex(steps: TourStep[], from: number, has: HasTarget, settle = false): number {
  let i = from + 1;
  if (settle) return Math.min(i, steps.length);
  while (i < steps.length) {
    const s = steps[i];
    if (!s.target || !s.optional || has(s)) return i;
    i += 1;
  }
  return steps.length;
}

/**
 * ขั้นก่อนหน้าที่ย้อนไปได้ — จุดนั้นต้องยังอยู่บนจอ · -1 = ย้อนไม่ได้ (ซ่อนปุ่ม ย้อนกลับ)
 * เช่นหน้าสมัครไปถึงขั้นตั้งรหัสผ่านแล้ว ช่องชื่อไม่อยู่บนจอแล้ว ย้อนไปสอนไม่ได้
 */
export function prevIndex(steps: TourStep[], from: number, has: HasTarget): number {
  for (let i = from - 1; i >= 0; i -= 1) {
    const s = steps[i];
    if (!s.target || has(s)) return i;
    if (!s.optional) return -1;
  }
  return -1;
}

/**
 * แตะตามที่สอนแล้ว จอเปลี่ยนตามจริงหรือยัง
 *   pass = ไปต่อได้ · wait = ยังไม่เห็นผล (รอ หรือฟอร์มยังไม่ผ่าน)
 * ดูจากจุดของขั้นถัดๆ ไปจนถึงขั้นแรกที่ต้องมีแน่ๆ — เจออันใดอันหนึ่ง = จอไปถึงแล้ว
 */
export function clickOutcome(steps: TourStep[], index: number, has: HasTarget): 'pass' | 'wait' {
  for (let i = index + 1; i < steps.length; i += 1) {
    const s = steps[i];
    if (!s.target) return 'pass';
    if (has(s)) return 'pass';
    if (!s.optional) return 'wait';
  }
  // เป็นขั้นสุดท้าย หรือที่เหลือเป็น optional ทั้งหมด (ไม่มีอะไรบังคับให้รอ)
  return index >= steps.length - 1 ? 'pass' : 'wait';
}

/** หลังแตะแล้วที่เหลือเป็น optional ทั้งหมดและไม่โผล่เลย = จบบทได้ (ไม่ใช่ฟอร์มไม่ผ่าน) */
export const restIsOptional = (steps: TourStep[], index: number): boolean =>
  steps.slice(index + 1).every((s) => !!s.target && s.optional);

/** ข้อความที่น้อง Eve บอกเมื่อหยุดสอนเอง */
export function stopMessage(reason: StopReason, stepTitle: string, moreHere: boolean): { title: string; body: string } {
  const more = moreHere ? ' หน้านี้ก็มีเรื่องให้เรียน กดปุ่ม สอน ได้เลยค่ะ' : '';
  switch (reason) {
    case 'screen-opened':
      return { title: 'เปิดหน้าใหม่แล้วค่ะ', body: `บทของหน้าที่แล้วจบตรงนี้ค่ะ${more}` };
    case 'screen-left':
      return { title: 'หยุดการสอนแล้วค่ะ', body: `ออกจากหน้าที่กำลังสอนแล้ว น้อง Eve เลยหยุดให้ค่ะ${more}` };
    case 'target-lost':
      return {
        title: 'หยุดการสอนแล้วค่ะ',
        body: `หน้าจอเปลี่ยนไป จุดที่กำลังสอน (${stepTitle}) ไม่อยู่แล้วค่ะ พร้อมเมื่อไหร่กดปุ่ม สอน เพื่อเริ่มใหม่ได้เลย`,
      };
    default:
      return {
        title: 'หยุดการสอนแล้วค่ะ',
        body: `หน้าจอตอนนี้ไม่ตรงกับขั้นที่จะสอน (${stepTitle}) น้อง Eve เลยหยุดไว้ก่อน จะได้ไม่พาไปผิดจุดค่ะ กดปุ่ม สอน เพื่อเริ่มใหม่ได้เลย`,
      };
  }
}
