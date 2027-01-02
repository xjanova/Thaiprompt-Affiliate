/**
 * ห้องเรียนครบชุด (2026-12-20) — แคตตาล็อก · คอร์สของฉัน · บทความ · แบบฝึกหัด · XP/เลเวล · ตรา · ใบประกาศ
 *
 * ต่อยอดจาก services/api/classroomApi.ts (ไม่แก้ไฟล์นั้น — แอปรุ่นเก่า/หน้าจออื่นยังใช้อยู่)
 * prefix /api/v1/classroom · ทุกคำตอบ {success, data, message, code?} · ทุกฟิลด์ผ่านตัวแปลง (ค่าหาย = ค่าปลอดภัย)
 *
 *   GET  /classroom/catalog?audience=&category=&q=&mine=1  → กลุ่มผู้เรียน + หมวด + หลักสูตรทั่วไป
 *   GET  /classroom/shelves?q=               → ชั้นเรียน: ระดับ → กลุ่มอาชีพ → หลักสูตร (ชุดเดียวกับหน้าเว็บ)
 *   GET  /classroom/my                           → สรุป XP/เลเวล/ตรา/ใบประกาศ + คอร์สที่ลงทะเบียน
 *   POST /classroom/courses/{id}/enroll          → รายละเอียดหลักสูตร
 *   GET  /classroom/lessons/{id}                 → บทเรียนเต็ม (เปิดแล้ว server เริ่มนับเวลาอ่านบทความ)
 *   POST /classroom/lessons/{id}/complete        → อ่านบทความจบ · 422 READ_TOO_FAST {wait_seconds}
 *   POST /classroom/lessons/{id}/exercise        → ตรวจแบบฝึกหัด + เฉลย
 *   POST /classroom/courses/{id}/quiz/start      → ข้อสอบ (มี type)
 *   POST /classroom/attempts/{id}/submit         → ผลสอบ (คำตอบข้อหลายตัวเลือกส่งเป็น array)
 *   GET  /classroom/achievements                 → สรุป + ตรา + อันดับ XP
 *   GET  /classroom/certificates                 → ใบประกาศของฉัน
 *   POST /classroom/certificate-name {name}      → ตั้งชื่อบนใบประกาศ (ใบเดิมเปลี่ยนตาม) ตอบสรุปล่าสุด
 *
 * server รุ่นเก่าที่ยังไม่มีเส้นใหม่ = 404 → หน้าจอซ่อนส่วนนั้นเงียบๆ (ไม่ทำให้ส่วนอบรมตามบทบาทพัง)
 * XP ไม่ใช่เงิน — ห้ามแสดงเป็นเหรียญ/บาท
 */

import { isFeatureEnabled } from '@/config/appConfig';
import { apiGet, apiPost, num, type ApiResult } from '@/services/api/client';
import { isTruthyFlag } from '@/components/badges/trainingBadge';
import {
  normalizeCourse,
  normalizeCourseDetail,
  normalizeLesson,
  normalizeProgress,
  type ClassroomCourse,
  type ClassroomCourseDetail,
  type ClassroomLesson,
  type LessonProgressResult,
} from '@/services/api/classroomApi';

// =====================================================
// ชนิดข้อมูล
// =====================================================

export type LmsLessonType = 'video' | 'article' | 'exercise';
export type LmsQuestionType = 'single' | 'multiple' | 'true_false';
export type LmsCourseKind = 'role_training' | 'general';

/** คำตอบ: { question_id: index (ข้อเดียว/ถูกผิด) | [index, ...] (หลายคำตอบ) } */
export type LmsAnswerValue = number | number[];
export type LmsAnswers = Record<number, LmsAnswerValue>;

export interface LmsCategory {
  id: number;
  name: string;
  slug: string;
  /** server ส่งอีโมจิ — แอปไม่แสดง (ใช้ไอคอนเส้นตาม slug แทน) */
  icon: string | null;
  course_count: number;
}

export interface LmsCertificate {
  id: number;
  code: string;
  course_id: number | null;
  course_title: string;
  recipient_name: string;
  score: number | null;
  total: number | null;
  issued_at: string | null;
  /** หน้าตรวจสอบใบประกาศบนเว็บ (https เท่านั้น · ไม่มี = null) */
  verify_url: string | null;
}

/** กลุ่มผู้เรียน (2026-12-20) — server รุ่นเก่าไม่ส่ง = 'all' */
export type LmsAudienceKey = 'market' | 'seller' | 'rider' | 'buyer' | 'partner' | 'all';

export interface LmsAudience {
  key: LmsAudienceKey;
  label: string;
  course_count: number;
  /** คอร์สอบรมตามบทบาทของกลุ่มนี้ (ป้าย "ผ่านการอบรม") · ไม่มี = null */
  role_course_id: number | null;
}

export interface LmsCourseSummary extends ClassroomCourse {
  kind: LmsCourseKind;
  audience: LmsAudienceKey;
  audience_label: string | null;
  category: Omit<LmsCategory, 'course_count'> | null;
  level_label: string | null;
  cover_url: string | null;
  is_featured: boolean;
  xp_reward: number;
  estimated_seconds: number;
  enrolled: boolean;
  course_completed: boolean;
  resume_lesson_id: number | null;
  certificate: LmsCertificate | null;
  /** จำนวนบทแยกชนิด เช่น {video: 3, article: 2} */
  lesson_types: Partial<Record<LmsLessonType, number>>;
}

export interface LmsLessonItem extends ClassroomLesson {
  type: LmsLessonType;
  type_label: string;
  summary: string | null;
  estimated_seconds: number;
  xp_reward: number;
  module_id: number | null;
}

export interface LmsModule {
  id: number | null;
  title: string;
  description: string | null;
  lessons: LmsLessonItem[];
}

export interface LmsCourseDetail extends ClassroomCourseDetail {
  kind: LmsCourseKind;
  lessons: LmsLessonItem[];
  modules: LmsModule[];
  has_exam: boolean;
  enrolled: boolean;
  course_completed: boolean;
  resume_lesson_id: number | null;
  certificate: LmsCertificate | null;
  category: Omit<LmsCategory, 'course_count'> | null;
  level_label: string | null;
  xp_reward: number;
  estimated_seconds: number;
}

export interface LmsQuestion {
  id: number;
  question: string;
  type: LmsQuestionType;
  choices: string[];
}

export interface LmsLessonNav {
  id: number;
  title: string;
  type: LmsLessonType;
}

export interface LmsExercise {
  questions: LmsQuestion[];
  pass_percent: number;
  best_score: number | null;
  best_total: number | null;
  passed: boolean;
  attempts: number;
}

export interface LmsLessonDetail extends LmsLessonItem {
  content_html: string | null;
  read_wait_seconds: number;
  min_read_seconds: number;
  exercise: LmsExercise | null;
  previous_lesson: LmsLessonNav | null;
  next_lesson: LmsLessonNav | null;
  quiz_unlocked: boolean;
  lesson_number: number | null;
  lesson_total: number;
  course: { id: number; title: string; kind: LmsCourseKind; has_exam: boolean };
}

export interface LmsBadge {
  id: number;
  key: string;
  name: string;
  description: string | null;
  rule: string;
  rule_label: string | null;
  xp_reward: number;
}

export interface LmsBadgeBoardItem extends LmsBadge {
  earned: boolean;
  awarded_at: string | null;
  progress_current: number;
  progress_target: number;
}

export interface LmsCompleteResult {
  completed: boolean;
  xp_awarded: number;
  badges: LmsBadge[];
  course_completed: boolean;
  course_quiz_unlocked: boolean;
  certificate_code: string | null;
}

/** ผล heartbeat วิดีโอ + รางวัลเมื่อดูจบ (server รุ่นเก่าไม่ส่ง = 0/ว่าง) */
export interface LmsProgressResult extends LessonProgressResult {
  xp_awarded: number;
  badges: LmsBadge[];
  course_completed: boolean;
}

export interface LmsResultItem {
  question_id: number;
  question: string;
  type: LmsQuestionType;
  choices: string[];
  chosen_indexes: number[];
  correct: boolean;
  correct_indexes: number[];
  explanation: string | null;
}

export interface LmsExerciseResult {
  score: number;
  total: number;
  required: number;
  pass_percent: number;
  passed: boolean;
  lesson_completed: boolean;
  results: LmsResultItem[];
  xp_awarded: number;
  badges: LmsBadge[];
  course_completed: boolean;
  certificate_code: string | null;
}

export interface LmsQuizStart {
  attempt_id: number;
  expires_at: string | null;
  questions: LmsQuestion[];
}

export interface LmsQuizResult {
  score: number;
  total: number;
  pass_score: number;
  passed: boolean;
  results: LmsResultItem[];
  /** ตรา "ผ่านการอบรม" (เฉพาะหลักสูตรตามบทบาท) */
  certification: { points_awarded: number; newly_certified: boolean } | null;
  certificate: LmsCertificate | null;
  course_completed: boolean;
  xp_awarded: number;
  badges: LmsBadge[];
  retry_available_at: string | null;
}

export interface LmsLevel {
  level: number;
  xp: number;
  level_floor: number;
  next_level_xp: number;
  progress_pct: number;
}

export interface LmsSummary {
  xp: number;
  level: LmsLevel;
  badges_earned: number;
  badges_total: number;
  certificates: number;
  courses_completed: number;
  current_streak: number;
  /** ชื่อที่จะพิมพ์บนใบประกาศ — null = server รุ่นเก่ายังตั้งเองไม่ได้ (ซ่อนแถวชื่อ) */
  certificate_name: string | null;
  /** ใบเดิมที่ยังเป็นชื่ออื่น */
  certificates_other_name: number;
}

export interface LmsMy {
  summary: LmsSummary;
  courses: LmsCourseSummary[];
}

export interface LmsCatalog {
  audiences: LmsAudience[];
  categories: LmsCategory[];
  courses: LmsCourseSummary[];
}

/** หลักสูตรในชั้นเรียน (GET /classroom/shelves) */
export interface LmsShelfCourse extends LmsCourseSummary {
  /** ชื่อระดับที่หลักสูตรนี้อยู่ เช่น "ขั้นต้น" */
  shelf_label: string;
  /** ผู้ใช้คนนี้ต้องสอบผ่านก่อนเปิดร้าน/รับงาน */
  required: boolean;
}

export interface LmsShelfGroup {
  key: string;
  label: string;
  hint: string;
  image: string | null;
  /** ทุกหลักสูตรของกลุ่ม */
  course_ids: number[];
  /** เฉพาะหลักสูตรที่กลุ่มนี้เป็นกลุ่มหลัก — ใช้ตอนดูทั้งหมด จะได้ไม่เห็นซ้ำ */
  home_ids: number[];
}

export interface LmsShelfLevel {
  key: string;
  label: string;
  hint: string;
  image: string | null;
  course_count: number;
  completed_count: number;
  groups: LmsShelfGroup[];
}

export interface LmsShelves {
  levels: LmsShelfLevel[];
  courses: LmsShelfCourse[];
  /** ผลค้นหาจากทุกระดับ · null = ไม่ได้ค้น */
  results: number[] | null;
}

/** ถ้วยเกียรติยศของสายที่เรียนผ่าน (server: CourseHonours) */
export interface LmsHonour {
  field: string;
  label: string;
  count: number;
  image: string;
}

export interface LmsLeaderRow {
  rank: number;
  name: string;
  xp: number;
  is_me: boolean;
  honours: LmsHonour[];
}

export interface LmsAchievements {
  summary: LmsSummary;
  badges: LmsBadgeBoardItem[];
  leaderboard: LmsLeaderRow[];
}

// =====================================================
// ตัวแปลงค่า (export ให้เทสต์)
// =====================================================

const str = (value: unknown): string | null =>
  typeof value === 'string' && value.trim().length > 0 ? value.trim() : null;

const isoOrNull = (value: unknown): string | null => {
  const s = str(value);
  return s && Number.isFinite(Date.parse(s)) ? s : null;
};

const nonNeg = (value: unknown, fallback: number = 0): number => Math.max(0, num(value, fallback));

const intOrNull = (value: unknown): number | null => {
  if (value === null || value === undefined || value === '') return null;
  const n = num(value, Number.NaN);
  return Number.isFinite(n) ? Math.round(n) : null;
};

const posIdOrNull = (value: unknown): number | null => {
  const n = intOrNull(value);
  return n !== null && n > 0 ? n : null;
};

const httpsOrNull = (value: unknown): string | null => {
  const s = str(value);
  return s && /^https:\/\//i.test(s) ? s : null;
};

const textList = (value: unknown): string[] =>
  (Array.isArray(value) ? value : []).map((c: unknown) => (typeof c === 'string' ? c : c === null || c === undefined ? '' : String(c)));

/** รายการ index (ตัวเลขเต็ม ≥ 0 ไม่ซ้ำ เรียงน้อยไปมาก) จากค่าเดี่ยว/array/null */
export const indexList = (value: unknown): number[] => {
  const raw = Array.isArray(value) ? value : value === null || value === undefined || value === '' ? [] : [value];
  const out = new Set<number>();
  for (const v of raw) {
    const n = num(v, Number.NaN);
    if (Number.isInteger(n) && n >= 0) out.add(n);
  }
  return [...out].sort((a, b) => a - b);
};

export const parseLessonType = (value: unknown): LmsLessonType =>
  value === 'article' || value === 'exercise' ? value : 'video';

export const parseQuestionType = (value: unknown): LmsQuestionType =>
  value === 'multiple' || value === 'true_false' ? value : 'single';

export const parseCourseKind = (value: unknown): LmsCourseKind => (value === 'general' ? 'general' : 'role_training');

const LESSON_TYPE_LABEL: Record<LmsLessonType, string> = {
  video: 'วิดีโอ',
  article: 'บทความ',
  exercise: 'แบบฝึกหัด',
};

export const normalizeCertificate = (raw: any): LmsCertificate | null => {
  if (!raw || typeof raw !== 'object') return null;
  const code = str(raw.code);
  if (!code) return null;
  return {
    id: nonNeg(raw.id),
    code,
    course_id: posIdOrNull(raw.course_id),
    course_title: str(raw.course_title) ?? 'หลักสูตร',
    recipient_name: str(raw.recipient_name) ?? '',
    score: intOrNull(raw.score),
    total: intOrNull(raw.total),
    issued_at: isoOrNull(raw.issued_at),
    verify_url: httpsOrNull(raw.verify_url),
  };
};

const normalizeCategoryRef = (raw: any): Omit<LmsCategory, 'course_count'> | null => {
  if (!raw || typeof raw !== 'object') return null;
  const id = nonNeg(raw.id);
  const name = str(raw.name);
  if (!id || !name) return null;
  return { id, name, slug: str(raw.slug) ?? '', icon: str(raw.icon) };
};

export const normalizeCategory = (raw: any): LmsCategory | null => {
  const base = normalizeCategoryRef(raw);
  return base ? { ...base, course_count: nonNeg(raw?.course_count) } : null;
};

const lessonTypeCounts = (raw: unknown): Partial<Record<LmsLessonType, number>> => {
  const out: Partial<Record<LmsLessonType, number>> = {};
  if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return out;
  for (const [k, v] of Object.entries(raw as Record<string, unknown>)) {
    if (k === 'video' || k === 'article' || k === 'exercise') {
      const n = nonNeg(v);
      if (n > 0) out[k] = n;
    }
  }
  return out;
};

export const normalizeCourseSummary = (raw: any): LmsCourseSummary => ({
  ...normalizeCourse(raw),
  kind: parseCourseKind(raw?.kind),
  audience: parseAudienceKey(raw?.audience),
  audience_label: str(raw?.audience_label),
  category: normalizeCategoryRef(raw?.category),
  level_label: str(raw?.level_label),
  cover_url: httpsOrNull(raw?.cover_url),
  is_featured: isTruthyFlag(raw?.is_featured),
  xp_reward: nonNeg(raw?.xp_reward),
  estimated_seconds: nonNeg(raw?.estimated_seconds),
  enrolled: isTruthyFlag(raw?.enrolled),
  course_completed: isTruthyFlag(raw?.course_completed),
  resume_lesson_id: posIdOrNull(raw?.resume_lesson_id),
  certificate: normalizeCertificate(raw?.certificate),
  lesson_types: lessonTypeCounts(raw?.lesson_types),
});

export const normalizeLessonItem = (raw: any): LmsLessonItem => {
  const type = parseLessonType(raw?.type);
  const base = normalizeLesson(raw);
  const estimated = nonNeg(raw?.estimated_seconds);
  return {
    ...base,
    type,
    type_label: str(raw?.type_label) ?? LESSON_TYPE_LABEL[type],
    summary: str(raw?.summary),
    // server รุ่นเก่าไม่ส่ง estimated_seconds → ใช้ความยาววิดีโอ
    estimated_seconds: estimated > 0 ? estimated : base.duration_seconds,
    xp_reward: nonNeg(raw?.xp_reward),
    module_id: posIdOrNull(raw?.module_id),
  };
};

export const normalizeLmsCourseDetail = (raw: any): LmsCourseDetail => {
  const base = normalizeCourseDetail(raw);
  const lessons: LmsLessonItem[] = (Array.isArray(raw?.lessons) ? raw.lessons : [])
    .map(normalizeLessonItem)
    .filter((l: LmsLessonItem) => l.id > 0);
  const byId = new Map(lessons.map((l) => [l.id, l]));

  // โมดูลจาก server (อ้างบทจากรายการหลักด้วย id ให้ข้อมูลตรงกัน) · ไม่มี = กลุ่มเดียว
  const modules: LmsModule[] = [];
  const used = new Set<number>();
  for (const m of Array.isArray(raw?.modules) ? raw.modules : []) {
    const items: LmsLessonItem[] = [];
    for (const l of Array.isArray(m?.lessons) ? m.lessons : []) {
      const id = num(l?.id);
      const hit = byId.get(id);
      if (hit && !used.has(id)) {
        items.push(hit);
        used.add(id);
      }
    }
    if (items.length > 0) {
      modules.push({ id: posIdOrNull(m?.id), title: str(m?.title) ?? 'บทเรียน', description: str(m?.description), lessons: items });
    }
  }
  const loose = lessons.filter((l) => !used.has(l.id));
  if (loose.length > 0) {
    modules.push({ id: null, title: modules.length === 0 ? 'บทเรียนทั้งหมด' : 'บทเรียนเพิ่มเติม', description: null, lessons: loose });
  }

  return {
    ...base,
    kind: parseCourseKind(raw?.kind),
    lessons,
    modules,
    // server รุ่นเก่าไม่ส่ง has_exam = มีแบบทดสอบเสมอ (อบรมตามบทบาท)
    has_exam: raw?.has_exam === undefined || raw?.has_exam === null ? true : isTruthyFlag(raw.has_exam),
    enrolled: isTruthyFlag(raw?.enrolled),
    course_completed: isTruthyFlag(raw?.course_completed),
    resume_lesson_id: posIdOrNull(raw?.resume_lesson_id),
    certificate: normalizeCertificate(raw?.certificate),
    category: normalizeCategoryRef(raw?.category),
    level_label: str(raw?.level_label),
    xp_reward: nonNeg(raw?.xp_reward),
    estimated_seconds: nonNeg(raw?.estimated_seconds) || lessons.reduce((s, l) => s + l.estimated_seconds, 0),
  };
};

export const normalizeLmsQuestion = (raw: any): LmsQuestion => ({
  id: num(raw?.id),
  question: str(raw?.question) ?? '',
  type: parseQuestionType(raw?.type),
  choices: textList(raw?.choices),
});

const usableQuestion = (q: LmsQuestion): boolean => q.id > 0 && q.question.length > 0 && q.choices.length >= 2;

const navOrNull = (raw: any): LmsLessonNav | null => {
  const id = posIdOrNull(raw?.id);
  return id ? { id, title: str(raw?.title) ?? 'บทเรียน', type: parseLessonType(raw?.type) } : null;
};

export const normalizeLessonDetail = (raw: any): LmsLessonDetail => {
  const item = normalizeLessonItem(raw);
  const ex = raw?.exercise;
  const course = raw?.course;
  return {
    ...item,
    content_html: typeof raw?.content_html === 'string' && raw.content_html.trim() ? raw.content_html : null,
    read_wait_seconds: nonNeg(raw?.read_wait_seconds),
    min_read_seconds: nonNeg(raw?.min_read_seconds),
    exercise:
      ex && typeof ex === 'object'
        ? {
            questions: (Array.isArray(ex.questions) ? ex.questions : []).map(normalizeLmsQuestion).filter(usableQuestion),
            pass_percent: Math.min(100, Math.max(1, num(ex.pass_percent, 60))),
            best_score: intOrNull(ex.best_score),
            best_total: intOrNull(ex.best_total),
            passed: isTruthyFlag(ex.passed),
            attempts: nonNeg(ex.attempts),
          }
        : null,
    previous_lesson: navOrNull(raw?.previous_lesson),
    next_lesson: navOrNull(raw?.next_lesson),
    quiz_unlocked: isTruthyFlag(raw?.quiz_unlocked),
    lesson_number: posIdOrNull(raw?.lesson_number),
    lesson_total: nonNeg(raw?.lesson_total),
    course: {
      id: nonNeg(course?.id) || nonNeg(raw?.course_id),
      title: str(course?.title) ?? 'หลักสูตร',
      kind: parseCourseKind(course?.kind),
      has_exam: course?.has_exam === undefined || course?.has_exam === null ? true : isTruthyFlag(course.has_exam),
    },
  };
};

export const normalizeBadge = (raw: any): LmsBadge | null => {
  if (!raw || typeof raw !== 'object') return null;
  const name = str(raw.name);
  if (!name) return null;
  return {
    id: nonNeg(raw.id),
    key: str(raw.key) ?? '',
    name,
    description: str(raw.description),
    rule: str(raw.rule) ?? '',
    rule_label: str(raw.rule_label),
    xp_reward: nonNeg(raw.xp_reward),
  };
};

const badgeList = (raw: unknown): LmsBadge[] =>
  (Array.isArray(raw) ? raw : []).map(normalizeBadge).filter((b): b is LmsBadge => b !== null);

export const normalizeBadgeBoardItem = (raw: any): LmsBadgeBoardItem | null => {
  const base = normalizeBadge(raw);
  if (!base) return null;
  const target = Math.max(1, nonNeg(raw?.progress_target, 1));
  return {
    ...base,
    earned: isTruthyFlag(raw?.earned),
    awarded_at: isoOrNull(raw?.awarded_at),
    progress_current: Math.min(target, nonNeg(raw?.progress_current)),
    progress_target: target,
  };
};

export const normalizeCompleteResult = (raw: any): LmsCompleteResult => ({
  completed: isTruthyFlag(raw?.completed),
  xp_awarded: nonNeg(raw?.xp_awarded),
  badges: badgeList(raw?.badges),
  course_completed: isTruthyFlag(raw?.course_completed),
  course_quiz_unlocked: isTruthyFlag(raw?.course_quiz_unlocked),
  certificate_code: str(raw?.certificate_code),
});

export const normalizeLmsProgress = (raw: any): LmsProgressResult => ({
  ...normalizeProgress(raw),
  xp_awarded: nonNeg(raw?.xp_awarded),
  badges: badgeList(raw?.badges),
  course_completed: isTruthyFlag(raw?.course_completed),
});

/** ผลรายข้อ — รองรับทั้งรูปแบบใหม่ (chosen/chosen_indexes/correct_indexes) และเก่า (chosen_index/correct_index) */
export const normalizeResultItem = (raw: any): LmsResultItem => {
  const chosenSource =
    raw?.chosen_indexes !== undefined ? raw.chosen_indexes : raw?.chosen !== undefined ? raw.chosen : raw?.chosen_index;
  const correctSource = Array.isArray(raw?.correct_indexes) ? raw.correct_indexes : raw?.correct_index;
  return {
    question_id: num(raw?.question_id),
    question: str(raw?.question) ?? '',
    type: parseQuestionType(raw?.type),
    choices: textList(raw?.choices),
    chosen_indexes: indexList(chosenSource),
    correct: isTruthyFlag(raw?.correct),
    correct_indexes: indexList(correctSource),
    explanation: str(raw?.explanation),
  };
};

const resultList = (raw: unknown): LmsResultItem[] =>
  (Array.isArray(raw) ? raw : []).map(normalizeResultItem).filter((r) => r.question_id > 0);

export const normalizeExerciseResult = (raw: any): LmsExerciseResult => ({
  score: nonNeg(raw?.score),
  total: nonNeg(raw?.total),
  required: nonNeg(raw?.required),
  pass_percent: nonNeg(raw?.pass_percent),
  passed: isTruthyFlag(raw?.passed),
  lesson_completed: isTruthyFlag(raw?.lesson_completed),
  results: resultList(raw?.results),
  xp_awarded: nonNeg(raw?.xp_awarded),
  badges: badgeList(raw?.badges),
  course_completed: isTruthyFlag(raw?.course_completed),
  certificate_code: str(raw?.certificate_code),
});

export const normalizeLmsQuizStart = (raw: any): LmsQuizStart => ({
  attempt_id: num(raw?.attempt_id),
  expires_at: isoOrNull(raw?.expires_at),
  questions: (Array.isArray(raw?.questions) ? raw.questions : []).map(normalizeLmsQuestion).filter(usableQuestion),
});

export const normalizeLmsQuizResult = (raw: any): LmsQuizResult => {
  const cert = raw?.certification;
  return {
    score: nonNeg(raw?.score),
    total: nonNeg(raw?.total),
    pass_score: nonNeg(raw?.pass_score),
    passed: isTruthyFlag(raw?.passed),
    results: resultList(raw?.results),
    certification:
      cert && typeof cert === 'object'
        ? { points_awarded: nonNeg(cert.points_awarded), newly_certified: isTruthyFlag(cert.newly_certified) }
        : null,
    certificate: normalizeCertificate(raw?.certificate),
    course_completed: isTruthyFlag(raw?.course_completed),
    xp_awarded: nonNeg(raw?.xp_awarded),
    badges: badgeList(raw?.badges_awarded),
    retry_available_at: isoOrNull(raw?.retry_available_at),
  };
};

export const normalizeLevel = (raw: any, xpFallback: number = 0): LmsLevel => {
  const xp = nonNeg(raw?.xp, xpFallback);
  const floor = nonNeg(raw?.level_floor);
  const next = nonNeg(raw?.next_level_xp);
  return {
    level: Math.max(1, Math.round(num(raw?.level, 1))),
    xp,
    level_floor: floor,
    next_level_xp: next > floor ? next : floor,
    progress_pct: Math.min(100, Math.max(0, Math.round(num(raw?.progress_pct, 0)))),
  };
};

export const normalizeSummary = (raw: any): LmsSummary => {
  const xp = nonNeg(raw?.xp);
  return {
    xp,
    level: normalizeLevel(raw?.level, xp),
    badges_earned: nonNeg(raw?.badges_earned),
    badges_total: nonNeg(raw?.badges_total),
    certificates: nonNeg(raw?.certificates),
    courses_completed: nonNeg(raw?.courses_completed),
    current_streak: nonNeg(raw?.current_streak),
    certificate_name: str(raw?.certificate_name),
    certificates_other_name: nonNeg(raw?.certificates_other_name),
  };
};

const courseSummaryList = (raw: unknown): LmsCourseSummary[] =>
  (Array.isArray(raw) ? raw : []).map(normalizeCourseSummary).filter((c) => c.id > 0);

export const normalizeMy = (raw: any): LmsMy => ({
  summary: normalizeSummary(raw?.summary),
  courses: courseSummaryList(raw?.courses),
});

const AUDIENCE_KEYS: readonly LmsAudienceKey[] = ['market', 'seller', 'rider', 'buyer', 'partner', 'all'];

export const parseAudienceKey = (value: unknown): LmsAudienceKey =>
  typeof value === 'string' && (AUDIENCE_KEYS as readonly string[]).includes(value) ? (value as LmsAudienceKey) : 'all';

const normalizeAudience = (raw: any): LmsAudience | null => {
  const key = parseAudienceKey(raw?.key);
  const label = str(raw?.label);
  if (key === 'all' || !label) return null;
  const roleCourse = num(raw?.role_course_id, Number.NaN);
  return {
    key,
    label,
    course_count: nonNeg(raw?.course_count),
    role_course_id: Number.isFinite(roleCourse) && roleCourse > 0 ? Math.round(roleCourse) : null,
  };
};

export const normalizeCatalog = (raw: any): LmsCatalog => ({
  audiences: (Array.isArray(raw?.audiences) ? raw.audiences : [])
    .map(normalizeAudience)
    .filter((a: LmsAudience | null): a is LmsAudience => a !== null),
  categories: (Array.isArray(raw?.categories) ? raw.categories : [])
    .map(normalizeCategory)
    .filter((c: LmsCategory | null): c is LmsCategory => c !== null),
  courses: courseSummaryList(raw?.courses),
});

/** ตัดกลุ่มและหลักสูตรพาร์ทเนอร์ (เรื่องเครือข่าย) ออก — ใช้กับ build Play */
export const withoutPartnerCourses = (catalog: LmsCatalog): LmsCatalog => ({
  ...catalog,
  audiences: catalog.audiences.filter((a) => a.key !== 'partner'),
  courses: catalog.courses.filter((c) => c.audience !== 'partner'),
});

/**
 * ตัดชั้นเรียนให้เหลือเฉพาะกลุ่มและหลักสูตรที่แสดงได้ แล้วนับใหม่ (กลุ่ม/ระดับที่ว่าง = ไม่แสดง)
 * hidden = กลุ่มที่ไม่แสดง เช่น build Play ไม่มีเรื่องเครือข่าย
 */
const trimShelves = (shelves: LmsShelves, hidden: readonly string[]): LmsShelves => {
  const courses = shelves.courses.filter((c) => !hidden.includes(c.audience));
  const byId = new Map(courses.map((c) => [c.id, c]));
  const known = (ids: number[]) => ids.filter((id) => byId.has(id));
  const levels = shelves.levels
    .map((level) => {
      const groups = level.groups
        .filter((g) => !hidden.includes(g.key))
        .map((g) => ({ ...g, course_ids: known(g.course_ids), home_ids: known(g.home_ids) }))
        .filter((g) => g.course_ids.length > 0);
      const ids = [...new Set(groups.flatMap((g) => g.course_ids))];
      return { ...level, groups, course_count: ids.length, completed_count: ids.filter((id) => byId.get(id)?.course_completed).length };
    })
    .filter((level) => level.groups.length > 0);
  return { levels, courses, results: shelves.results ? known(shelves.results) : null };
};

/** ตัดเรื่องเครือข่าย (นักธุรกิจ ผู้จัดการเขต) ออก — ใช้กับ build Play */
export const withoutNetworkShelves = (shelves: LmsShelves): LmsShelves => trimShelves(shelves, ['partner', 'zone']);

const idList = (raw: unknown): number[] =>
  (Array.isArray(raw) ? raw : []).map(posIdOrNull).filter((id): id is number => id !== null);

const shelfHead = (raw: any): { key: string; label: string; hint: string; image: string | null } => ({
  key: str(raw?.key) ?? '',
  label: str(raw?.label) ?? '',
  hint: str(raw?.hint) ?? '',
  image: httpsOrNull(raw?.image),
});

export const normalizeShelves = (raw: any): LmsShelves => {
  const list = (value: unknown): any[] => (Array.isArray(value) ? value : []);
  return trimShelves(
    {
      courses: list(raw?.courses)
        .map((c) => ({ ...normalizeCourseSummary(c), shelf_label: str(c?.shelf_label) ?? '', required: isTruthyFlag(c?.required) }))
        .filter((c) => c.id > 0),
      levels: list(raw?.levels)
        .map((l) => ({
          ...shelfHead(l),
          course_count: 0,
          completed_count: 0,
          groups: list(l?.groups)
            .map((g) => ({ ...shelfHead(g), course_ids: idList(g?.course_ids), home_ids: idList(g?.home_ids) }))
            .filter((g) => g.key !== '' && g.label !== ''),
        }))
        .filter((l) => l.key !== '' && l.label !== ''),
      results: Array.isArray(raw?.results) ? idList(raw.results) : null,
    },
    []
  );
};

export const normalizeAchievements = (raw: any): LmsAchievements => ({
  summary: normalizeSummary(raw?.summary),
  badges: (Array.isArray(raw?.badges) ? raw.badges : [])
    .map(normalizeBadgeBoardItem)
    .filter((b: LmsBadgeBoardItem | null): b is LmsBadgeBoardItem => b !== null),
  leaderboard: (Array.isArray(raw?.leaderboard) ? raw.leaderboard : [])
    .map((r: any) => ({
      rank: Math.max(1, Math.round(num(r?.rank, 1))),
      name: str(r?.name) ?? 'สมาชิก',
      xp: nonNeg(r?.xp),
      is_me: isTruthyFlag(r?.is_me),
      honours: (Array.isArray(r?.honours) ? r.honours : [])
        .map((h: any) => ({ field: str(h?.field) ?? '', label: str(h?.label) ?? '', count: nonNeg(h?.count), image: str(h?.image) ?? '' }))
        .filter((h: LmsHonour) => h.image !== ''),
    }))
    .sort((a: LmsLeaderRow, b: LmsLeaderRow) => a.rank - b.rank),
});

/** แปลงผล ApiResult ด้วยตัวแปลง (ล้มเหลวคืนตามเดิม) */
const mapResult = <T>(result: ApiResult<any>, mapper: (raw: any) => T): ApiResult<T> =>
  result.success ? { ...result, data: mapper(result.data) } : result;

/**
 * server รุ่นเก่ายังไม่มีเส้นนี้ (404 ที่ไม่ใช่ code ของห้องเรียน) → ใช้ตัดสินว่าจะซ่อนส่วนใหม่/ใช้ทางเดิม
 */
export const isMissingEndpoint = (failure: { status: number; code: string }): boolean =>
  failure.status === 404 &&
  !['LESSON_NOT_FOUND', 'COURSE_NOT_FOUND', 'CERTIFICATE_NOT_FOUND', 'GUIDE_NOT_FOUND'].includes(failure.code);

/** เวลาที่ต้องอ่านต่อ (วินาที) จาก error READ_TOO_FAST (data.wait_seconds) · ไม่มี = null */
export const waitSecondsFromFailure = (failure: { data?: any } | null | undefined): number | null => {
  const n = num(failure?.data?.wait_seconds, Number.NaN);
  return Number.isFinite(n) && n >= 0 ? Math.ceil(n) : null;
};

// =====================================================
// เรียก API
// =====================================================

const BASE = '/classroom';

/** GET /classroom/catalog */
export const getLmsCatalog = async (
  filters: { audience?: string | null; category?: string | null; q?: string | null; mine?: boolean } = {},
): Promise<ApiResult<LmsCatalog>> => {
  const params: Record<string, unknown> = {};
  if (filters.audience) params.audience = filters.audience;
  if (filters.category) params.category = filters.category;
  const q = filters.q?.trim();
  if (q) params.q = q.slice(0, 100);
  if (filters.mine) params.mine = 1;
  return mapResult(await apiGet<any>(`${BASE}/catalog`, params), (raw) => {
    const catalog = normalizeCatalog(raw);
    return isFeatureEnabled('NETWORK_CONTENT_ENABLED') ? catalog : withoutPartnerCourses(catalog);
  });
};

/** GET /classroom/shelves — q = ค้นทุกระดับพร้อมกัน (ได้ results) */
export const getLmsShelves = async (q: string = ''): Promise<ApiResult<LmsShelves>> => {
  const words = q.trim().slice(0, 100);
  return mapResult(await apiGet<any>(`${BASE}/shelves`, words ? { q: words } : {}), (raw) => {
    const shelves = normalizeShelves(raw);
    return isFeatureEnabled('NETWORK_CONTENT_ENABLED') ? shelves : withoutNetworkShelves(shelves);
  });
};

/** GET /classroom/my */
export const getLmsMy = async (): Promise<ApiResult<LmsMy>> => mapResult(await apiGet<any>(`${BASE}/my`), normalizeMy);

/** GET /classroom/courses/{id} (รายละเอียดเต็ม: โมดูล ชนิดบท การลงทะเบียน ใบประกาศ) */
export const getLmsCourse = async (courseId: number): Promise<ApiResult<LmsCourseDetail>> =>
  mapResult(await apiGet<any>(`${BASE}/courses/${courseId}`), normalizeLmsCourseDetail);

/** POST /classroom/courses/{id}/enroll */
export const enrollLmsCourse = async (courseId: number): Promise<ApiResult<LmsCourseDetail>> =>
  mapResult(await apiPost<any>(`${BASE}/courses/${courseId}/enroll`, {}), normalizeLmsCourseDetail);

/** GET /classroom/lessons/{id} — เปิดบทเรียน (บทความเริ่มนับเวลาอ่านฝั่ง server) */
export const getLmsLesson = async (lessonId: number): Promise<ApiResult<LmsLessonDetail>> =>
  mapResult(await apiGet<any>(`${BASE}/lessons/${lessonId}`), normalizeLessonDetail);

/** POST /classroom/lessons/{id}/complete — อ่านบทความจบ · 422 READ_TOO_FAST (data.wait_seconds) */
export const completeLmsArticle = async (lessonId: number): Promise<ApiResult<LmsCompleteResult>> =>
  mapResult(await apiPost<any>(`${BASE}/lessons/${lessonId}/complete`, {}), normalizeCompleteResult);

/** POST /classroom/lessons/{id}/exercise {answers: {"<qid>": index | [index, ...]}} */
export const submitLmsExercise = async (
  lessonId: number,
  answers: Record<string, LmsAnswerValue>
): Promise<ApiResult<LmsExerciseResult>> =>
  mapResult(await apiPost<any>(`${BASE}/lessons/${lessonId}/exercise`, { answers }), normalizeExerciseResult);

/**
 * POST /classroom/lessons/{id}/progress — heartbeat วิดีโอ (body/เวลาหมดเหมือน postLessonProgress เดิมทุกอย่าง)
 * ต่างแค่อ่าน xp_awarded / badges / course_completed เพิ่ม
 */
export const postLmsLessonProgress = async (
  lessonId: number,
  body: { position_seconds: number; playing: boolean }
): Promise<ApiResult<LmsProgressResult>> =>
  mapResult(
    await apiPost<any>(
      `${BASE}/lessons/${lessonId}/progress`,
      { position_seconds: Math.max(0, Math.floor(body.position_seconds)), playing: body.playing },
      { timeout: 8000 }
    ),
    normalizeLmsProgress
  );

/** POST /classroom/courses/{id}/quiz/start — 423 QUIZ_LOCKED · 429 QUIZ_COOLDOWN */
export const startLmsQuiz = async (courseId: number): Promise<ApiResult<LmsQuizStart>> =>
  mapResult(await apiPost<any>(`${BASE}/courses/${courseId}/quiz/start`, {}), normalizeLmsQuizStart);

/** POST /classroom/attempts/{id}/submit {answers: {"<qid>": index | [index, ...]}} */
export const submitLmsQuiz = async (
  attemptId: number,
  answers: Record<string, LmsAnswerValue>,
  integrity?: { leaves: number; away_seconds: number }
): Promise<ApiResult<LmsQuizResult>> =>
  mapResult(
    await apiPost<any>(`${BASE}/attempts/${attemptId}/submit`, integrity ? { answers, integrity } : { answers }),
    normalizeLmsQuizResult
  );

/** GET /classroom/achievements */
export const getLmsAchievements = async (): Promise<ApiResult<LmsAchievements>> =>
  mapResult(await apiGet<any>(`${BASE}/achievements`), normalizeAchievements);

/** POST /classroom/certificate-name — ชื่อใช้ไม่ได้ = 422 พร้อมเหตุผลภาษาไทยใน message */
export const setCertificateName = async (name: string): Promise<ApiResult<LmsSummary>> =>
  mapResult(await apiPost<any>(`${BASE}/certificate-name`, { name }), normalizeSummary);

/** GET /classroom/certificates */
export const getLmsCertificates = async (): Promise<ApiResult<LmsCertificate[]>> =>
  mapResult(await apiGet<any>(`${BASE}/certificates`), (raw) =>
    (Array.isArray(raw) ? raw : Array.isArray(raw?.certificates) ? raw.certificates : [])
      .map(normalizeCertificate)
      .filter((c: LmsCertificate | null): c is LmsCertificate => c !== null)
  );
