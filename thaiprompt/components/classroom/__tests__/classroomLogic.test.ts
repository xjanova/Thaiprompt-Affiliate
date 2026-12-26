/**
 * ทดสอบตรรกะห้องเรียน — ความคืบหน้า · สถานะบทเรียน · เวลารอ · ตรวจคำตอบ · ลำดับหลักสูตร
 *
 * รัน: npx jest components/classroom/__tests__/classroomLogic.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  LESSON_TYPE_LOOK,
  allLessonsDone,
  answeredCount,
  answeredQuestionCount,
  badgeIconName,
  badgeProgressPct,
  buildAnswersPayload,
  categoryIconName,
  checkAllAnswered,
  choicesText,
  formatXp,
  isChoiceSelected,
  isQuestionAnswered,
  lessonHref,
  levelProgress,
  questionTypeHint,
  streakLabel,
  toggleAnswer,
  xpGainLabel,
  type AnswerableQuestion,
  checkAnswers,
  cooldownRemainingMs,
  courseProgressPct,
  courseStatus,
  formatClock,
  formatCountdown,
  formatThaiDuration,
  isLessonPlayable,
  isValidChoice,
  lessonStates,
  lessonWatchPct,
  missingAnswersMessage,
  nextLessonOf,
  orderCourses,
  playerWindow,
  pointsLabel,
} from '../classroomLogic';
import type { QuizQuestion } from '@/services/api/classroomApi';
import type { LmsAnswers } from '../lmsApi';

describe('lessonWatchPct', () => {
  it('คิดเป็น % ปัดเศษ ไม่เกิน 100', () => {
    expect(lessonWatchPct(30, 120)).toBe(25);
    expect(lessonWatchPct(500, 120)).toBe(100);
  });
  it('ความยาว 0/ค่าแปลก = 0', () => {
    expect(lessonWatchPct(30, 0)).toBe(0);
    expect(lessonWatchPct(Number.NaN, 100)).toBe(0);
    expect(lessonWatchPct(-5, 100)).toBe(0);
  });
});

describe('courseProgressPct', () => {
  it('ใช้ progress_pct ของ server', () => {
    expect(courseProgressPct({ progress_pct: 67, completed_lessons: 2, lesson_count: 3 })).toBe(67);
  });
  it('server ส่ง 0 แต่มีบทที่จบ → นับจากบท', () => {
    expect(courseProgressPct({ progress_pct: 0, completed_lessons: 1, lesson_count: 4 })).toBe(25);
  });
  it('ไม่มีบท = 0', () => {
    expect(courseProgressPct({ progress_pct: 0, completed_lessons: 0, lesson_count: 0 })).toBe(0);
  });
});

describe('lessonStates (เรียนตามลำดับ)', () => {
  it('จบแล้ว = done · บทแรกที่ยังไม่จบ = current · ที่เหลือ = locked', () => {
    expect(lessonStates([{ completed: true }, { completed: false }, { completed: false }])).toEqual([
      'done',
      'current',
      'locked',
    ]);
  });
  it('บทที่จบแล้วหลังบท current ยังดูซ้ำได้', () => {
    expect(lessonStates([{ completed: false }, { completed: true }])).toEqual(['current', 'done']);
  });
  it('isLessonPlayable / nextLessonOf / allLessonsDone', () => {
    const lessons = [
      { id: 11, completed: true },
      { id: 12, completed: false },
      { id: 13, completed: false },
    ];
    expect(isLessonPlayable(lessons, 12)).toBe(true);
    expect(isLessonPlayable(lessons, 13)).toBe(false);
    expect(isLessonPlayable(lessons, 99)).toBe(false);
    expect(nextLessonOf(lessons, 12)?.id).toBe(13);
    expect(nextLessonOf(lessons, 13)).toBeNull();
    expect(allLessonsDone(lessons)).toBe(false);
    expect(allLessonsDone([])).toBe(false);
    expect(allLessonsDone([{ completed: true }])).toBe(true);
  });
});

describe('playerWindow', () => {
  it('ยังไม่จบ: เล่นต่อจากที่ดู (ถอย 3 วิ) เลื่อนได้ไม่เกินที่ดูแล้ว', () => {
    expect(playerWindow({ watched_seconds: 100, duration_seconds: 300, completed: false })).toEqual({ start: 97, maxAllowed: 100 });
  });
  it('ดูเกือบจบ: ไม่เริ่มที่ท้ายคลิปพอดี', () => {
    expect(playerWindow({ watched_seconds: 299, duration_seconds: 300, completed: false })).toEqual({ start: 292, maxAllowed: 299 });
  });
  it('ดูจบแล้ว: เริ่มใหม่ เลื่อนได้ทั้งคลิป', () => {
    expect(playerWindow({ watched_seconds: 280, duration_seconds: 300, completed: true })).toEqual({ start: 0, maxAllowed: 300 });
  });
  it('ยังไม่เคยดู', () => {
    expect(playerWindow({ watched_seconds: 0, duration_seconds: 300, completed: false })).toEqual({ start: 0, maxAllowed: 0 });
  });
  it('มี last_position_seconds: เล่นต่อจากตำแหน่งล่าสุดของ server (ย้อนไปทบทวนไว้)', () => {
    expect(
      playerWindow({ watched_seconds: 200, duration_seconds: 300, completed: false, last_position_seconds: 120 })
    ).toEqual({ start: 117, maxAllowed: 200 });
  });
  it('last_position_seconds = 0 → ใช้ watched_seconds', () => {
    expect(
      playerWindow({ watched_seconds: 100, duration_seconds: 300, completed: false, last_position_seconds: 0 })
    ).toEqual({ start: 97, maxAllowed: 100 });
  });
});

describe('เวลา', () => {
  const NOW = Date.parse('2026-10-13T10:00:00.000Z');
  it('cooldownRemainingMs: เหลือเวลา / เลยแล้ว / ไม่มีค่า', () => {
    expect(cooldownRemainingMs('2026-10-13T10:00:45.000Z', 0, NOW)).toBe(45_000);
    expect(cooldownRemainingMs('2026-10-13T09:59:00.000Z', 0, NOW)).toBe(0);
    expect(cooldownRemainingMs(null, 0, NOW)).toBe(0);
    expect(cooldownRemainingMs('ไม่ใช่วันที่', 0, NOW)).toBe(0);
  });
  it('cooldownRemainingMs: แก้นาฬิกาเครื่องเพี้ยนด้วย offset', () => {
    // เครื่องช้ากว่า server 10 วิ (offset +10000) → เหลือน้อยลง 10 วิ
    expect(cooldownRemainingMs('2026-10-13T10:00:45.000Z', 10_000, NOW)).toBe(35_000);
  });
  it('formatCountdown', () => {
    expect(formatCountdown(45_000)).toBe('0:45');
    expect(formatCountdown(61_500)).toBe('1:02');
    expect(formatCountdown(3_725_000)).toBe('1:02:05');
    expect(formatCountdown(-1)).toBe('0:00');
  });
  it('formatClock', () => {
    expect(formatClock(0)).toBe('0:00');
    expect(formatClock(83.7)).toBe('1:23');
  });
  it('formatThaiDuration', () => {
    expect(formatThaiDuration(45)).toBe('45 วินาที');
    expect(formatThaiDuration(720)).toBe('12 นาที');
    expect(formatThaiDuration(3900)).toBe('1 ชม. 5 นาที');
    expect(formatThaiDuration(7200)).toBe('2 ชม.');
  });
});

describe('แบบทดสอบ', () => {
  const qs: QuizQuestion[] = [
    { id: 5, question: 'ข้อหนึ่ง', choices: ['ก', 'ข'] },
    { id: 9, question: 'ข้อสอง', choices: ['ก', 'ข', 'ค'] },
    { id: 2, question: 'ข้อสาม', choices: ['ก', 'ข', 'ค', 'ง'] },
  ];

  it('isValidChoice: ต้องเป็นจำนวนเต็มในช่วงตัวเลือก', () => {
    expect(isValidChoice(qs[0], 1)).toBe(true);
    expect(isValidChoice(qs[0], 2)).toBe(false);
    expect(isValidChoice(qs[0], -1)).toBe(false);
    expect(isValidChoice(qs[0], 0.5)).toBe(false);
    expect(isValidChoice(qs[0], undefined)).toBe(false);
  });

  it('checkAnswers: ตอบครบ', () => {
    expect(checkAnswers(qs, { 5: 0, 9: 2, 2: 3 })).toEqual({ ok: true, missingNumbers: [], firstMissingIndex: -1 });
  });

  it('checkAnswers: ขาดข้อ/ตัวเลือกเกินช่วง = ยังไม่ครบ (บอกลำดับข้อเริ่ม 1)', () => {
    expect(checkAnswers(qs, { 5: 0, 9: 7 })).toEqual({ ok: false, missingNumbers: [2, 3], firstMissingIndex: 1 });
  });

  it('checkAnswers: ไม่มีคำถาม = ส่งไม่ได้', () => {
    expect(checkAnswers([], {}).ok).toBe(false);
  });

  it('answeredCount', () => {
    expect(answeredCount(qs, { 5: 1, 2: 9 })).toBe(1);
  });

  it('missingAnswersMessage', () => {
    expect(missingAnswersMessage([])).toBe('');
    expect(missingAnswersMessage([3])).toBe('ยังไม่ได้ตอบข้อ 3 เลือกคำตอบก่อนส่งนะ');
    expect(missingAnswersMessage([2, 3])).toBe('ยังไม่ได้ตอบอีก 2 ข้อ (ข้อ 2, 3) เลือกคำตอบให้ครบก่อนส่งนะ');
    expect(missingAnswersMessage([1, 2, 3, 4, 5, 6, 7])).toBe(
      'ยังไม่ได้ตอบอีก 7 ข้อ (ข้อ 1, 2, 3, 4, 5 …) เลือกคำตอบให้ครบก่อนส่งนะ'
    );
  });
});

describe('หลักสูตร', () => {
  it('pointsLabel', () => {
    expect(pointsLabel(10)).toBe('+10 คะแนนความประพฤติ');
    expect(pointsLabel(5)).toBe('+5 คะแนนความประพฤติ');
    expect(pointsLabel(0)).toBe('');
  });

  it('orderCourses: บทบาทของผู้ใช้ขึ้นก่อน แล้วตามลำดับมาตรฐาน · บทบาทไม่รู้จักท้ายสุด', () => {
    const courses = [
      { id: 1, role: 'buyer' as const },
      { id: 2, role: null },
      { id: 3, role: 'seller' as const },
      { id: 4, role: 'rider' as const },
    ];
    expect(orderCourses(courses, []).map((c) => c.id)).toEqual([3, 4, 1, 2]);
    expect(orderCourses(courses, ['rider']).map((c) => c.id)).toEqual([4, 3, 1, 2]);
    expect(orderCourses(courses, ['rider', 'seller']).map((c) => c.id)).toEqual([3, 4, 1, 2]);
  });

  it('courseStatus', () => {
    const base = { certified: false, needs_refresh: false, progress_pct: 0, completed_lessons: 0, lesson_count: 3 };
    expect(courseStatus(base)).toBe('not_started');
    expect(courseStatus({ ...base, progress_pct: 30, completed_lessons: 1 })).toBe('in_progress');
    expect(courseStatus({ ...base, progress_pct: 100, completed_lessons: 3 })).toBe('quiz_ready');
    expect(courseStatus({ ...base, certified: true, progress_pct: 100 })).toBe('certified');
    expect(courseStatus({ ...base, certified: true, needs_refresh: true })).toBe('needs_refresh');
  });
});

// =====================================================
// หลักสูตรครบชุด (2026-12-20)
// =====================================================

const single: AnswerableQuestion = { id: 1, type: 'single', choices: ['ก', 'ข', 'ค'] };
const tf: AnswerableQuestion = { id: 2, type: 'true_false', choices: ['ถูก', 'ผิด'] };
const multi: AnswerableQuestion = { id: 3, type: 'multiple', choices: ['a', 'b', 'c', 'd'] };

describe('toggleAnswer', () => {
  it('ข้อเดียว / ถูกผิด = แทนที่', () => {
    let a: LmsAnswers = {};
    a = toggleAnswer(a, single, 1);
    expect(a[1]).toBe(1);
    a = toggleAnswer(a, single, 2);
    expect(a[1]).toBe(2);
    a = toggleAnswer(a, tf, 0);
    expect(a[2]).toBe(0);
  });

  it('หลายคำตอบ = สลับเลือก เรียงน้อยไปมาก · ไม่เหลือ = ลบข้อ', () => {
    let a: LmsAnswers = {};
    a = toggleAnswer(a, multi, 2);
    a = toggleAnswer(a, multi, 0);
    expect(a[3]).toEqual([0, 2]);
    a = toggleAnswer(a, multi, 2);
    expect(a[3]).toEqual([0]);
    a = toggleAnswer(a, multi, 0);
    expect(a).not.toHaveProperty('3');
  });

  it('index นอกช่วง = คืนชุดเดิม (ไม่แก้ของเดิม)', () => {
    const a: LmsAnswers = { 1: 0 };
    expect(toggleAnswer(a, single, 5)).toBe(a);
    expect(toggleAnswer(a, multi, -1)).toBe(a);
    const b = toggleAnswer(a, single, 2);
    expect(a[1]).toBe(0);
    expect(b[1]).toBe(2);
  });

  it('ค่าเดิมของข้อหลายคำตอบเป็นตัวเลขเดี่ยว → แปลงเป็น array', () => {
    expect(toggleAnswer({ 3: 1 }, multi, 3)[3]).toEqual([1, 3]);
  });
});

describe('isChoiceSelected / isQuestionAnswered', () => {
  it('เลือกอยู่ไหม', () => {
    expect(isChoiceSelected(1, 1)).toBe(true);
    expect(isChoiceSelected([0, 2], 2)).toBe(true);
    expect(isChoiceSelected([0, 2], 1)).toBe(false);
    expect(isChoiceSelected(undefined, 0)).toBe(false);
  });

  it('ตอบแล้ว', () => {
    expect(isQuestionAnswered(single, 0)).toBe(true);
    expect(isQuestionAnswered(single, 3)).toBe(false);
    expect(isQuestionAnswered(single, undefined)).toBe(false);
    expect(isQuestionAnswered(multi, [])).toBe(false);
    expect(isQuestionAnswered(multi, [1, 3])).toBe(true);
    expect(isQuestionAnswered(multi, [1, 9])).toBe(false);
    expect(isQuestionAnswered(multi, 2)).toBe(true);
  });
});

describe('checkAllAnswered / answeredQuestionCount', () => {
  const qs = [single, tf, multi];
  it('ครบ', () => {
    const a: LmsAnswers = { 1: 0, 2: 1, 3: [0, 1] };
    expect(checkAllAnswered(qs, a)).toEqual({ ok: true, missingNumbers: [], firstMissingIndex: -1 });
    expect(answeredQuestionCount(qs, a)).toBe(3);
  });
  it('ไม่ครบ → ลำดับข้อที่ขาด', () => {
    const a: LmsAnswers = { 2: 1, 3: [] };
    expect(checkAllAnswered(qs, a)).toEqual({ ok: false, missingNumbers: [1, 3], firstMissingIndex: 0 });
    expect(answeredQuestionCount(qs, a)).toBe(1);
  });
  it('ไม่มีคำถาม = ไม่ ok', () => {
    expect(checkAllAnswered([], {}).ok).toBe(false);
  });
});

describe('buildAnswersPayload', () => {
  it('ข้อเดียวเป็นตัวเลข · หลายคำตอบเป็น array เรียง ไม่ซ้ำ · คีย์เป็นข้อความ', () => {
    const payload = buildAnswersPayload([single, tf, multi], { 1: 2, 2: 0, 3: [3, 1, 3] });
    expect(payload).toEqual({ '1': 2, '2': 0, '3': [1, 3] });
  });
  it('ข้อที่ยังไม่ตอบ/ค่าผิดรูป = ไม่ส่ง', () => {
    expect(buildAnswersPayload([single, multi], { 1: 7, 3: [] })).toEqual({});
  });
  it('ข้อหลายคำตอบที่เก็บเป็นตัวเลขเดี่ยว → ส่งเป็น array', () => {
    expect(buildAnswersPayload([multi], { 3: 2 })).toEqual({ '3': [2] });
  });
});

describe('ข้อความของคำถาม', () => {
  it('questionTypeHint', () => {
    expect(questionTypeHint('multiple')).toContain('หลายข้อ');
    expect(questionTypeHint('true_false')).toContain('ถูก');
    expect(questionTypeHint('single')).toContain('1 ข้อ');
  });
  it('choicesText ข้าม index นอกช่วง', () => {
    expect(choicesText(['ก', 'ข', 'ค'], [0, 2, 9])).toBe('ก · ค');
    expect(choicesText(['ก'], [])).toBe('');
  });
});

describe('XP / เลเวล', () => {
  it('formatXp / xpGainLabel', () => {
    expect(formatXp(1234)).toBe('1,234 XP');
    expect(formatXp(-5)).toBe('0 XP');
    expect(formatXp(Number.NaN)).toBe('0 XP');
    expect(xpGainLabel(15)).toBe('+15 XP');
    expect(xpGainLabel(0)).toBe('');
  });

  it('levelProgress ในช่วงเลเวล', () => {
    const v = levelProgress({ level: 2, xp: 150, level_floor: 100, next_level_xp: 300 });
    expect(v.pct).toBe(25);
    expect(v.toNext).toBe(150);
    expect(v.title).toBe('เลเวล 2');
    expect(v.caption).toBe('อีก 150 XP ถึงเลเวล 3');
  });

  it('levelProgress ค่าแปลก (ช่วงเป็น 0 / XP ต่ำกว่าพื้น) ไม่ล้ม', () => {
    expect(levelProgress({ level: 5, xp: 500, level_floor: 500, next_level_xp: 500 }).pct).toBe(100);
    const low = levelProgress({ level: 1, xp: 0, level_floor: 0, next_level_xp: 100 });
    expect(low.pct).toBe(0);
    expect(low.toNext).toBe(100);
    expect(levelProgress({ level: 1, xp: 120, level_floor: 0, next_level_xp: 100 }).pct).toBe(100);
  });

  it('badgeProgressPct', () => {
    expect(badgeProgressPct(3, 10)).toBe(30);
    expect(badgeProgressPct(20, 10)).toBe(100);
    expect(badgeProgressPct(1, 0)).toBe(0);
  });

  it('streakLabel', () => {
    expect(streakLabel(3)).toBe('เรียนต่อเนื่อง 3 วัน');
    expect(streakLabel(0)).toContain('เริ่มเรียน');
  });
});

describe('ไอคอน / เส้นทาง', () => {
  it('ไอคอนตราตามกฎ (ไม่ใช้อีโมจิจาก server)', () => {
    expect(badgeIconName({ key: 'streak-7', rule: 'streak_days' })).toBe('fire');
    expect(badgeIconName({ key: 'first-lesson', rule: 'lessons_completed' })).toBe('plant');
    expect(badgeIconName({ key: 'x', rule: 'unknown' })).toBe('medal');
  });
  it('ไอคอนหมวด', () => {
    expect(categoryIconName('marketing')).toBe('megaphone');
    expect(categoryIconName(null)).toBe('book-open');
  });
  it('ชนิดบทเรียน + ลิงก์บทเรียน', () => {
    expect(LESSON_TYPE_LOOK.article.icon).toBe('file-text');
    expect(LESSON_TYPE_LOOK.video.icon).toBe('play');
    expect(lessonHref(12, 3)).toBe('/classroom/lesson/12?courseId=3');
  });
});
