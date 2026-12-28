/**
 * เข้าห้องเรียนเศรษฐีครั้งแรก — GET/POST /api/v1/classroom/start
 *
 * needed = ยังไม่เคยเข้าห้องเรียน (เว็บหรือแอป) → การ์ดห้องเรียนมีลูกศรชี้ และน้อง Eve พาเข้าเรียนก่อน
 * server รุ่นเก่า (404) / เน็ตหลุด = ถือว่าไม่ต้องพา ใช้แอปได้ตามปกติ
 */

import { apiGet, apiPost } from './client';
import type { Tour } from './eveTourApi';

export interface ClassroomStartPlan {
  needed: boolean;
  /** ล็อกโฟกัสได้ (ไรเดอร์กำลังส่งงาน = false มีแค่ลูกศร) */
  lock: boolean;
  /** รู้ประเภทที่สมัครมา (ไม่รู้ = ไม่อ้างว่าเหมาะกับใคร) */
  known: boolean;
  label: string;
  reason: string;
  course: { id: number; title: string } | null;
}

export const CLASSROOM_NAME = 'ห้องเรียนเศรษฐี';
export const CLASSROOM_CARD_TARGET = 'learn.app.classroom';
export const FIRST_COURSE_TARGET = 'learn.app.first-course';

const NOT_NEEDED: ClassroomStartPlan = { needed: false, lock: false, known: false, label: '', reason: '', course: null };

const text = (v: unknown): string => (typeof v === 'string' ? v : '');

export function normalizeStart(raw: unknown): ClassroomStartPlan {
  if (!raw || typeof raw !== 'object') return NOT_NEEDED;
  const r = raw as Record<string, unknown>;
  const c = r.course && typeof r.course === 'object' ? (r.course as Record<string, unknown>) : null;
  const id = Number(c?.id);
  return {
    needed: r.needed === true,
    lock: r.lock === true,
    known: r.known === true,
    label: text(r.label),
    reason: text(r.reason),
    course: c && Number.isInteger(id) && id > 0 ? { id, title: text(c.title) } : null,
  };
}

// เข้าห้องเรียนแล้วในรอบนี้ → ไม่ต้องถาม server อีก และไม่พาซ้ำแม้บันทึกไม่สำเร็จเพราะเน็ตหลุด
const entered = new Set<number>();

export async function getClassroomStart(userId: number): Promise<ClassroomStartPlan> {
  if (!userId || entered.has(userId)) return NOT_NEEDED;
  const res = await apiGet<unknown>('/classroom/start');
  // ระหว่างรอคำตอบ ผู้ใช้อาจเข้าห้องเรียนไปแล้ว
  if (!res.success || entered.has(userId)) return NOT_NEEDED;
  const plan = normalizeStart(res.data);
  if (!plan.needed) entered.add(userId);
  return plan;
}

export async function markClassroomEntered(userId: number): Promise<void> {
  if (!userId || entered.has(userId)) return;
  entered.add(userId);
  await apiPost('/classroom/start');
}

/** หน้าหลัก: ล็อกโฟกัสที่การ์ดห้องเรียนจนกว่าจะแตะเข้าไป */
export const enterTour = (plan: ClassroomStartPlan): Tour => ({
  id: 'learn.app.first',
  group: 'learn',
  groupLabel: '',
  title: CLASSROOM_NAME,
  summary: '',
  pages: ['index'],
  locked: true,
  steps: [
    {
      id: 'enter',
      title: 'เข้าเรียนก่อนเริ่มใช้งานนะคะ',
      body: `${plan.known ? `สำหรับ${plan.label} ` : ''}น้อง Eve ${plan.reason} เรียนฟรีค่ะ\nแตะ ${CLASSROOM_NAME} ที่ลูกศรชี้อยู่ได้เลย`,
      target: CLASSROOM_CARD_TARGET,
      action: 'click',
      require: false,
      navigates: true,
      optional: false,
    },
  ],
});

/** หน้าห้องเรียน: ชี้คอร์สแรกที่ตรงกับประเภทที่สมัครมา */
export const firstCourseTour = (plan: ClassroomStartPlan): Tour => ({
  id: 'learn.app.first-course',
  group: 'learn',
  groupLabel: '',
  title: CLASSROOM_NAME,
  summary: '',
  pages: ['classroom', 'classroom/index'],
  locked: true,
  steps: [
    {
      id: 'course',
      title: 'เริ่มที่คอร์สนี้ค่ะ',
      body: `คอร์ส "${plan.course?.title ?? ''}"${plan.known ? ` เหมาะกับ${plan.label}ที่สุด` : ' เป็นคอร์สแรกที่แนะนำ'}\nแตะที่ลูกศรชี้อยู่เพื่อเปิดคอร์สได้เลยค่ะ`,
      target: FIRST_COURSE_TARGET,
      action: 'click',
      require: false,
      navigates: true,
      optional: false,
    },
  ],
});
