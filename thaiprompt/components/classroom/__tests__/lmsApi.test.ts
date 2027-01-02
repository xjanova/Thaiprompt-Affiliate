/**
 * ทดสอบตัวแปลงข้อมูลหลักสูตรครบชุด (2026-12-20) — รูปแบบใหม่ + server รุ่นเก่า (ฟิลด์หาย) ต้องไม่ล้ม
 *
 * รัน: npx jest components/classroom/__tests__/lmsApi.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  indexList,
  isMissingEndpoint,
  normalizeAchievements,
  normalizeCatalog,
  normalizeCertificate,
  normalizeExerciseResult,
  normalizeLessonDetail,
  normalizeLmsCourseDetail,
  normalizeLmsProgress,
  normalizeLmsQuizResult,
  normalizeLmsQuizStart,
  normalizeMy,
  normalizeShelves,
  waitSecondsFromFailure,
  withoutNetworkShelves,
} from '../lmsApi';

describe('indexList', () => {
  it('ค่าเดี่ยว / array / null → index ไม่ซ้ำ เรียง', () => {
    expect(indexList(2)).toEqual([2]);
    expect(indexList([3, '1', 3, -1, 1.5])).toEqual([1, 3]);
    expect(indexList(null)).toEqual([]);
    expect(indexList(undefined)).toEqual([]);
  });
});

describe('normalizeLmsCourseDetail', () => {
  it('server รุ่นเก่า (ไม่มี kind/modules/has_exam/type) = อบรมตามบทบาท มีแบบทดสอบ บทเป็นวิดีโอกลุ่มเดียว', () => {
    const d = normalizeLmsCourseDetail({
      id: 3,
      role: 'rider',
      title: 'อบรมไรเดอร์',
      lessons: [
        { id: 10, title: 'บท 1', youtube_id: 'abcdefghijk', duration_seconds: 120, watched_seconds: 120, completed: true },
        { id: 11, title: 'บท 2', youtube_id: 'abcdefghijk', duration_seconds: 60 },
      ],
      quiz_unlocked: false,
    });
    expect(d.kind).toBe('role_training');
    expect(d.has_exam).toBe(true);
    expect(d.enrolled).toBe(false);
    expect(d.certificate).toBeNull();
    expect(d.lessons.map((l) => l.type)).toEqual(['video', 'video']);
    expect(d.lessons[0].estimated_seconds).toBe(120);
    expect(d.modules).toHaveLength(1);
    expect(d.modules[0].title).toBe('บทเรียนทั้งหมด');
    expect(d.modules[0].lessons.map((l) => l.id)).toEqual([10, 11]);
  });

  it('หลักสูตรทั่วไป: โมดูล + บทนอกโมดูล + ใบประกาศ', () => {
    const d = normalizeLmsCourseDetail({
      id: 7,
      role: 'general',
      kind: 'general',
      title: 'ขายของออนไลน์',
      has_exam: false,
      enrolled: true,
      resume_lesson_id: 21,
      lessons: [
        { id: 20, type: 'article', title: 'เริ่มต้น', estimated_seconds: 180, completed: true },
        { id: 21, type: 'exercise', title: 'ฝึก', xp_reward: 10 },
        { id: 22, type: 'video', title: 'คลิป', youtube_id: 'abcdefghijk', duration_seconds: 90 },
      ],
      modules: [{ id: 5, title: 'พื้นฐาน', lessons: [{ id: 20 }, { id: 21 }, { id: 999 }] }],
      certificate: { id: 1, code: 'TP-ABC123', course_title: 'ขายของออนไลน์', verify_url: 'https://x.test/verify/TP-ABC123' },
    });
    expect(d.kind).toBe('general');
    expect(d.role).toBeNull();
    expect(d.has_exam).toBe(false);
    expect(d.enrolled).toBe(true);
    expect(d.resume_lesson_id).toBe(21);
    expect(d.lessons.map((l) => l.type)).toEqual(['article', 'exercise', 'video']);
    expect(d.lessons[0].type_label).toBe('บทความ');
    expect(d.modules.map((m) => m.title)).toEqual(['พื้นฐาน', 'บทเรียนเพิ่มเติม']);
    expect(d.modules[0].lessons.map((l) => l.id)).toEqual([20, 21]);
    expect(d.modules[1].lessons.map((l) => l.id)).toEqual([22]);
    expect(d.certificate?.code).toBe('TP-ABC123');
  });
});

describe('normalizeCertificate', () => {
  it('ไม่มี code = null · verify_url ต้องเป็น https', () => {
    expect(normalizeCertificate({ id: 1 })).toBeNull();
    expect(normalizeCertificate(null)).toBeNull();
    const c = normalizeCertificate({ id: 2, code: 'X1', course_title: 'A', verify_url: 'javascript:alert(1)', score: '8', total: 10 });
    expect(c?.verify_url).toBeNull();
    expect(c?.score).toBe(8);
    expect(c?.total).toBe(10);
  });
});

describe('normalizeLessonDetail', () => {
  it('บทความ: content_html + เวลารอ + บทถัดไป', () => {
    const l = normalizeLessonDetail({
      id: 20,
      type: 'article',
      title: 'เริ่มต้น',
      content_html: '<p>สวัสดี</p>',
      read_wait_seconds: 45,
      next_lesson: { id: 21, title: 'ฝึก', type: 'exercise' },
      previous_lesson: null,
      course: { id: 7, title: 'ขายของ', kind: 'general', has_exam: false },
    });
    expect(l.type).toBe('article');
    expect(l.content_html).toBe('<p>สวัสดี</p>');
    expect(l.read_wait_seconds).toBe(45);
    expect(l.next_lesson).toEqual({ id: 21, title: 'ฝึก', type: 'exercise' });
    expect(l.previous_lesson).toBeNull();
    expect(l.course).toEqual({ id: 7, title: 'ขายของ', kind: 'general', has_exam: false });
    expect(l.exercise).toBeNull();
  });

  it('แบบฝึกหัด: คำถามที่ใช้ไม่ได้ถูกตัด · ชนิดไม่รู้จัก = single', () => {
    const l = normalizeLessonDetail({
      id: 21,
      type: 'exercise',
      exercise: {
        questions: [
          { id: 1, question: 'ข้อ 1', type: 'multiple', choices: ['a', 'b', 'c'] },
          { id: 2, question: 'ข้อ 2', type: 'weird', choices: ['ถูก', 'ผิด'] },
          { id: 3, question: '', choices: ['a', 'b'] },
          { id: 4, question: 'ตัวเลือกเดียว', choices: ['a'] },
        ],
        pass_percent: 80,
        best_score: null,
        attempts: 2,
      },
    });
    expect(l.exercise?.questions.map((q) => [q.id, q.type])).toEqual([
      [1, 'multiple'],
      [2, 'single'],
    ]);
    expect(l.exercise?.pass_percent).toBe(80);
    expect(l.exercise?.best_score).toBeNull();
    expect(l.exercise?.attempts).toBe(2);
  });
});

describe('ผลแบบฝึกหัด / ผลสอบ', () => {
  it('normalizeExerciseResult: chosen เป็นค่าเดี่ยวหรือ array', () => {
    const r = normalizeExerciseResult({
      score: 1,
      total: 2,
      required: 2,
      passed: false,
      results: [
        { question_id: 1, type: 'single', choices: ['a', 'b'], chosen: 1, correct: true, correct_indexes: [1] },
        { question_id: 2, type: 'multiple', choices: ['a', 'b', 'c'], chosen: [2, 0], correct: false, correct_indexes: [0, 1] },
      ],
      xp_awarded: 0,
      badges: [{ id: 1, key: 'first-exercise', name: 'ลองฝีมือ', rule: 'exercises_passed' }, { id: 2 }],
    });
    expect(r.results[0].chosen_indexes).toEqual([1]);
    expect(r.results[1].chosen_indexes).toEqual([0, 2]);
    expect(r.results[1].correct_indexes).toEqual([0, 1]);
    expect(r.badges.map((b) => b.name)).toEqual(['ลองฝีมือ']);
  });

  it('normalizeLmsQuizResult: รูปแบบเก่า (correct_index ตัวเดียว ไม่มี XP) ไม่ล้ม', () => {
    const r = normalizeLmsQuizResult({
      score: 4,
      total: 5,
      pass_score: 4,
      passed: true,
      results: [{ question_id: 9, correct: false, correct_index: 2, explanation: 'เพราะ...' }],
      certification: { role: 'rider', points_awarded: 10 },
    });
    expect(r.results[0].correct_indexes).toEqual([2]);
    expect(r.results[0].chosen_indexes).toEqual([]);
    expect(r.certification?.points_awarded).toBe(10);
    expect(r.xp_awarded).toBe(0);
    expect(r.badges).toEqual([]);
    expect(r.certificate).toBeNull();
  });

  it('normalizeLmsQuizResult: รูปแบบใหม่ (chosen_indexes / correct_indexes / ใบประกาศ / XP)', () => {
    const r = normalizeLmsQuizResult({
      passed: true,
      results: [{ question_id: 1, type: 'multiple', chosen_index: 0, chosen_indexes: [0, 2], correct: true, correct_index: 0, correct_indexes: [0, 2] }],
      certificate: { code: 'TP-1', course_title: 'A' },
      xp_awarded: 50,
      badges_awarded: [{ id: 3, key: 'first-course', name: 'จบหลักสูตรแรก', rule: 'courses_completed' }],
      course_completed: true,
    });
    expect(r.results[0].chosen_indexes).toEqual([0, 2]);
    expect(r.results[0].type).toBe('multiple');
    expect(r.certificate?.code).toBe('TP-1');
    expect(r.xp_awarded).toBe(50);
    expect(r.badges).toHaveLength(1);
    expect(r.course_completed).toBe(true);
  });

  it('normalizeLmsQuizStart: ชนิดคำถาม (ไม่ส่ง = single)', () => {
    const q = normalizeLmsQuizStart({
      attempt_id: 5,
      questions: [
        { id: 1, question: 'ก', choices: ['a', 'b'] },
        { id: 2, question: 'ข', type: 'true_false', choices: ['ถูก', 'ผิด'] },
      ],
    });
    expect(q.questions.map((x) => x.type)).toEqual(['single', 'true_false']);
  });

  it('normalizeLmsProgress: heartbeat รุ่นเก่าไม่มีรางวัล = 0/ว่าง', () => {
    const p = normalizeLmsProgress({ watched_seconds: 30, completed: false, course_quiz_unlocked: false });
    expect(p.xp_awarded).toBe(0);
    expect(p.badges).toEqual([]);
    expect(p.course_completed).toBe(false);
    expect(p.watched_seconds).toBe(30);
  });
});

describe('my / catalog / achievements', () => {
  it('normalizeMy: ค่าหาย = ค่าปลอดภัย', () => {
    const m = normalizeMy({ summary: { xp: 250, level: { level: 2, level_floor: 100, next_level_xp: 300, progress_pct: 75 } }, courses: [{ id: 0 }, { id: 4, title: 'A', enrolled: true }] });
    expect(m.summary.xp).toBe(250);
    expect(m.summary.level.level).toBe(2);
    expect(m.summary.level.xp).toBe(250);
    expect(m.summary.badges_total).toBe(0);
    expect(m.courses.map((c) => c.id)).toEqual([4]);
    expect(m.courses[0].enrolled).toBe(true);
    expect(normalizeMy(null).summary.level.level).toBe(1);
    // server รุ่นเก่าไม่ส่งชื่อบนใบประกาศ → null = หน้าจอซ่อนแถวชื่อ
    expect(m.summary.certificate_name).toBeNull();
    expect(normalizeMy({ summary: { certificate_name: ' สมชาย ใจกล้า ', certificates_other_name: '2' } }).summary).toMatchObject({
      certificate_name: 'สมชาย ใจกล้า',
      certificates_other_name: 2,
    });
  });

  it('normalizeCatalog: หมวดที่ไม่มีชื่อถูกตัด', () => {
    const c = normalizeCatalog({
      categories: [{ id: 1, name: 'การตลาด', slug: 'marketing', icon: '📣', course_count: 2 }, { id: 2 }],
      courses: [{ id: 9, title: 'X', kind: 'general', lesson_types: { article: 2, video: 0, other: 3 } }],
    });
    expect(c.categories).toHaveLength(1);
    expect(c.categories[0].course_count).toBe(2);
    expect(c.courses[0].kind).toBe('general');
    expect(c.courses[0].lesson_types).toEqual({ article: 2 });
    // server รุ่นเก่าไม่ส่งกลุ่มผู้เรียน → ว่าง / 'all'
    expect(c.audiences).toEqual([]);
    expect(c.courses[0].audience).toBe('all');
  });

  it('normalizeCatalog: กลุ่มผู้เรียน 4 กลุ่ม (ค่าแปลก/all ถูกตัด)', () => {
    const c = normalizeCatalog({
      audiences: [
        { key: 'seller', label: 'ร้านค้า', course_count: 3, role_course_id: 1 },
        { key: 'partner', label: 'พาร์ทเนอร์', course_count: '2', role_course_id: null },
        { key: 'admin', label: 'แอดมิน' },
        { key: 'all', label: 'ทุกคน' },
      ],
      courses: [{ id: 5, title: 'Y', kind: 'general', audience: 'rider', audience_label: 'ไรเดอร์' }],
    });
    expect(c.audiences.map((a) => a.key)).toEqual(['seller', 'partner']);
    expect(c.audiences[1]).toEqual({ key: 'partner', label: 'พาร์ทเนอร์', course_count: 2, role_course_id: null });
    expect(c.courses[0].audience).toBe('rider');
    expect(c.courses[0].audience_label).toBe('ไรเดอร์');
  });

  it('normalizeAchievements: อันดับเรียงตาม rank · ตราความคืบหน้าไม่เกินเป้า', () => {
    const a = normalizeAchievements({
      summary: { xp: 10 },
      badges: [{ id: 1, key: 'ten-lessons', name: 'นักเรียนขยัน', rule: 'lessons_completed', earned: false, progress_current: 15, progress_target: 10 }],
      leaderboard: [
        { rank: 2, name: 'บี', xp: 50 },
        { rank: 1, name: 'เอ', xp: 90, is_me: true },
      ],
    });
    expect(a.badges[0].progress_current).toBe(10);
    expect(a.leaderboard.map((r) => r.rank)).toEqual([1, 2]);
    expect(a.leaderboard[0].is_me).toBe(true);
  });
});

describe('error helpers', () => {
  it('isMissingEndpoint: 404 ที่ไม่ใช่ code ของห้องเรียน', () => {
    expect(isMissingEndpoint({ status: 404, code: 'NOT_FOUND' })).toBe(true);
    expect(isMissingEndpoint({ status: 404, code: 'LESSON_NOT_FOUND' })).toBe(false);
    expect(isMissingEndpoint({ status: 500, code: 'SERVER_ERROR' })).toBe(false);
  });
  it('waitSecondsFromFailure', () => {
    expect(waitSecondsFromFailure({ data: { wait_seconds: 12.2 } })).toBe(13);
    expect(waitSecondsFromFailure({ data: {} })).toBeNull();
    expect(waitSecondsFromFailure(null)).toBeNull();
  });
});

describe('normalizeShelves', () => {
  const raw = {
    courses: [
      { id: 1, title: 'พื้นฐาน', audience: 'all', shelf_label: 'ขั้นต้น', course_completed: true },
      { id: 2, title: 'เปิดร้าน', audience: 'seller', role: 'seller', shelf_label: 'ขั้นต้น', required: true },
      { id: 3, title: 'ดูแลทีม', audience: 'partner', shelf_label: 'ขั้นสูง' },
    ],
    levels: [
      {
        key: 'beginner',
        label: 'ขั้นต้น',
        groups: [
          { key: 'all', label: 'ทุกคน', course_ids: [1], home_ids: [1] },
          { key: 'seller', label: 'คนขาย', course_ids: [2, 99], home_ids: [2] },
          { key: 'zone', label: 'ผู้จัดการเขต', course_ids: [1], home_ids: [] },
        ],
      },
      { key: 'advanced', label: 'ขั้นสูง', groups: [{ key: 'partner', label: 'นักธุรกิจ', course_ids: [3], home_ids: [3] }] },
      { key: 'extra', label: 'เสริมความรู้', groups: [] },
    ],
    results: null,
  };

  it('นับจากหลักสูตรที่มีจริง ตัดเลขที่ไม่รู้จักและระดับว่าง', () => {
    const s = normalizeShelves(raw);
    expect(s.levels.map((l) => [l.key, l.course_count, l.completed_count])).toEqual([['beginner', 2, 1], ['advanced', 1, 0]]);
    expect(s.levels[0].groups[1].course_ids).toEqual([2]);
    expect(s.courses[1].required).toBe(true);
    expect(s.results).toBeNull();
    expect(normalizeShelves(null)).toEqual({ levels: [], courses: [], results: null });
  });

  it('build Play: ไม่มีกลุ่มนักธุรกิจ ผู้จัดการเขต และไม่โผล่ในผลค้นหา', () => {
    const s = withoutNetworkShelves(normalizeShelves({ ...raw, results: [1, 3] }));
    expect(s.levels.map((l) => l.key)).toEqual(['beginner']);
    expect(s.levels[0].groups.map((g) => g.key)).toEqual(['all', 'seller']);
    expect(s.courses.map((c) => c.id)).toEqual([1, 2]);
    expect(s.results).toEqual([1]);
  });
});
