/**
 * บทเรียนชนิดแบบฝึกหัด — ตอบทุกข้อในหน้าเดียว → ส่ง (POST /lessons/{id}/exercise) → คะแนน + เฉลยรายข้อ → ทำใหม่ได้
 *
 * - ข้อเดียว / ถูก-ผิด = เลือก 1 ตัว (วงกลม) · หลายคำตอบ = เลือกได้หลายตัว (สี่เหลี่ยม) → ส่งเป็น array
 * - ต้องตอบครบทุกข้อก่อนส่ง (เลื่อนไปข้อแรกที่ยังไม่ตอบ + ข้อความเตือน)
 * - ผ่านตามเกณฑ์ (pass_percent) = บทนี้นับว่าจบ → XP / ตราใหม่ / จบหลักสูตร / ใบประกาศ + ปุ่มบทถัดไป
 */

import React, { useEffect, useRef, useState } from 'react';
import { ScrollView, StyleSheet, View, type LayoutChangeEvent } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Pill, Screen, resultHaptic } from '@/components/ui';
import { useTheme, radii, spacing, typography } from '@/theme';
import { ProgressBar } from './ClassroomKit';
import { ChoiceList, ResultReviewCard, RewardBanner } from './LmsKit';
import { invalidateClassroomCourses } from './classroomCache';
import {
  answeredQuestionCount,
  buildAnswersPayload,
  checkAllAnswered,
  lessonHref,
  missingAnswersMessage,
  toggleAnswer,
  xpGainLabel,
} from './classroomLogic';
import { submitLmsExercise, type LmsAnswers, type LmsExerciseResult, type LmsLessonDetail } from './lmsApi';

export interface ExerciseLessonProps {
  lesson: LmsLessonDetail;
}

export const ExerciseLesson: React.FC<ExerciseLessonProps> = ({ lesson }) => {
  const { colors } = useTheme();
  const courseId = lesson.course.id;
  const exercise = lesson.exercise;
  const questions = exercise?.questions ?? [];

  const [answers, setAnswers] = useState<LmsAnswers>({});
  const [result, setResult] = useState<LmsExerciseResult | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [missing, setMissing] = useState<Set<number>>(new Set());
  const [completed, setCompleted] = useState(lesson.completed);
  const submittingRef = useRef(false);
  const mountedRef = useRef(true);
  // ตำแหน่งแต่ละข้อ (เลื่อนไปข้อที่ยังไม่ตอบ)
  const scrollRef = useRef<ScrollView | null>(null);
  const offsetsRef = useRef<Record<number, number>>({});

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const subtitle =
    lesson.lesson_number && lesson.lesson_total ? `บทที่ ${lesson.lesson_number} จาก ${lesson.lesson_total}` : lesson.course.title;
  const next = lesson.next_lesson;
  const goTo = (id: number) => router.replace(lessonHref(id, courseId) as never);

  if (!exercise || questions.length === 0) {
    return (
      <Screen title="แบบฝึกหัด" subtitle={subtitle} scroll={false}>
        <EmptyState
          icon="note-pencil"
          title="แบบฝึกหัดนี้ยังไม่มีคำถาม"
          message="ทีมงานกำลังเพิ่มคำถาม ข้ามไปบทถัดไปก่อนได้นะ"
          actionLabel={next ? 'ไปบทถัดไป' : 'กลับไปหน้าหลักสูตร'}
          onAction={() => (next ? goTo(next.id) : router.back())}
        />
      </Screen>
    );
  }

  const answered = answeredQuestionCount(questions, answers);

  const pick = (qIndex: number, choice: number) => {
    const q = questions[qIndex];
    setAnswers((prev) => toggleAnswer(prev, q, choice));
    setError(null);
    if (missing.has(q.id)) {
      setMissing((prev) => {
        const nextSet = new Set(prev);
        nextSet.delete(q.id);
        return nextSet;
      });
    }
  };

  const submit = async () => {
    if (submittingRef.current) return;
    const check = checkAllAnswered(questions, answers);
    if (!check.ok) {
      setMissing(new Set(check.missingNumbers.map((n) => questions[n - 1]?.id).filter((id): id is number => typeof id === 'number')));
      setError(missingAnswersMessage(check.missingNumbers));
      const firstId = questions[check.firstMissingIndex]?.id;
      const y = firstId !== undefined ? offsetsRef.current[firstId] : undefined;
      if (y !== undefined) scrollRef.current?.scrollTo({ y: Math.max(0, y - 12), animated: true });
      resultHaptic('warning');
      return;
    }
    submittingRef.current = true;
    setSubmitting(true);
    setError(null);
    try {
      const res = await submitLmsExercise(lesson.id, buildAnswersPayload(questions, answers));
      if (!mountedRef.current) return;
      if (res.success) {
        setResult(res.data);
        if (res.data.lesson_completed || res.data.passed) {
          setCompleted(true);
          invalidateClassroomCourses();
        }
        resultHaptic(res.data.passed ? 'success' : 'warning');
        scrollRef.current?.scrollTo({ y: 0, animated: true });
        return;
      }
      setError(res.message);
      resultHaptic('error');
    } finally {
      submittingRef.current = false;
      if (mountedRef.current) setSubmitting(false);
    }
  };

  const retry = () => {
    setResult(null);
    setAnswers({});
    setMissing(new Set());
    setError(null);
    scrollRef.current?.scrollTo({ y: 0, animated: true });
  };

  const nextBlock = completed ? (
    <View style={styles.block}>
      {next ? (
        <Button3D title="บทถัดไป" icon="skip-forward" iconRight="arrow-right" size="lg" variant="navy" fullWidth onPress={() => goTo(next.id)} />
      ) : lesson.course.has_exam && (lesson.quiz_unlocked || (result?.passed ?? false)) ? (
        <Button3D
          title="เรียนครบแล้ว ทำแบบทดสอบ"
          icon="exam"
          size="lg"
          fullWidth
          onPress={() => router.replace(`/classroom/quiz/${courseId}` as never)}
        />
      ) : (
        <Button3D title="กลับไปหน้าหลักสูตร" icon="list" variant="secondary" fullWidth onPress={() => router.back()} />
      )}
    </View>
  ) : null;

  // ---------- ผลแบบฝึกหัด ----------
  if (result) {
    const byId = new Map(questions.map((q) => [q.id, q]));
    return (
      <Screen title="แบบฝึกหัด" subtitle="ผลแบบฝึกหัด" scroll={false}>
        <ScrollView ref={scrollRef} contentContainerStyle={styles.scroll} showsVerticalScrollIndicator={false}>
          <Card3D padding={spacing.xl} gradientBorder={result.passed}>
            <View style={styles.center}>
              <View style={[styles.bigIcon, { backgroundColor: result.passed ? colors.successSoft : colors.warningSoft }]}>
                <Icon name={result.passed ? 'check-circle' : 'note-pencil'} size={34} color={result.passed ? colors.success : colors.warning} weight="fill" />
              </View>
              <Text style={[typography.h1, styles.gapTop, { color: colors.textStrong }]}>
                {result.score}/{result.total}
              </Text>
              <Pill label={result.passed ? 'ผ่านแล้ว' : 'ยังไม่ผ่าน'} tone={result.passed ? 'success' : 'warning'} style={{ alignSelf: 'center' }} />
              <Text style={[typography.bodySm, styles.centerText, styles.gapTop, { color: colors.textMuted }]}>
                {result.passed
                  ? 'เก่งมาก ดูเฉลยด้านล่างเพื่อทบทวนได้'
                  : `ต้องตอบถูกอย่างน้อย ${result.required} ข้อ (${result.pass_percent}%) ดูเฉลยแล้วลองใหม่ได้เลย`}
              </Text>
            </View>
            <View style={styles.actions}>
              <Button3D title="ทำอีกครั้ง" icon="arrows-clockwise" variant={result.passed ? 'secondary' : 'primary'} onPress={retry} style={styles.flex} />
            </View>
          </Card3D>

          <RewardBanner
            xp={result.xp_awarded}
            badges={result.badges}
            courseCompleted={result.course_completed}
            hasCertificate={!!result.certificate_code}
            onOpenCertificates={() => router.push('/classroom/certificates' as never)}
            style={styles.block}
          />

          {nextBlock}

          <Text style={[typography.h2, styles.section, { color: colors.textStrong }]}>เฉลยรายข้อ</Text>
          {result.results.map((item, i) => {
            const q = byId.get(item.question_id);
            const no = questions.findIndex((x) => x.id === item.question_id) + 1;
            return (
              <ResultReviewCard
                key={item.question_id}
                number={no > 0 ? no : i + 1}
                item={item}
                fallbackQuestion={q?.question}
                fallbackChoices={q?.choices}
              />
            );
          })}
        </ScrollView>
      </Screen>
    );
  }

  // ---------- ตอบคำถาม ----------
  return (
    <Screen title="แบบฝึกหัด" subtitle={subtitle} scroll={false}>
      <ScrollView ref={scrollRef} contentContainerStyle={styles.scroll} showsVerticalScrollIndicator={false} keyboardShouldPersistTaps="handled">
        <Text style={[typography.h2, { color: colors.textStrong }]}>{lesson.title}</Text>
        <Text style={[typography.caption, { color: colors.textMuted }]}>{lesson.course.title}</Text>

        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.pillRow}>
            <Pill label={`${questions.length} ข้อ`} tone="info" icon="note-pencil" />
            <Pill label={`ผ่านเมื่อถูก ${exercise.pass_percent}%`} tone="neutral" icon="target" />
            {lesson.xp_reward > 0 && <Pill label={xpGainLabel(lesson.xp_reward)} tone="gold" icon="lightning" />}
            {(exercise.passed || completed) && <Pill label="เคยทำผ่านแล้ว" tone="success" icon="check-circle" />}
          </View>
          {exercise.attempts > 0 && exercise.best_score !== null && exercise.best_total !== null && (
            <Text style={[typography.caption, styles.gapSm, { color: colors.textMuted }]}>
              คะแนนดีที่สุด {exercise.best_score}/{exercise.best_total} · ทำมาแล้ว {exercise.attempts} ครั้ง
            </Text>
          )}
          {!!lesson.summary && <Text style={[typography.bodySm, styles.gapSm, { color: colors.text }]}>{lesson.summary}</Text>}
          <View style={[styles.progressHead, styles.gapSm]}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              ตอบแล้ว {answered}/{questions.length} ข้อ
            </Text>
          </View>
          <ProgressBar pct={(answered / questions.length) * 100} height={6} accessibilityLabel={`ตอบแล้ว ${answered} จาก ${questions.length} ข้อ`} />
        </Card3D>

        {questions.map((q, qi) => {
          const isMissing = missing.has(q.id);
          return (
            <View
              key={q.id}
              onLayout={(e: LayoutChangeEvent) => {
                offsetsRef.current[q.id] = e.nativeEvent.layout.y;
              }}
            >
              <Card3D padding={spacing.lg} style={[styles.block, isMissing && { borderWidth: 1.5, borderColor: colors.danger }]}>
                <Text style={[typography.overline, { color: isMissing ? colors.danger : colors.goldDeep }]}>
                  ข้อ {qi + 1}
                  {isMissing ? ' · ยังไม่ได้ตอบ' : ''}
                </Text>
                <Text style={[typography.h3, styles.question, { color: colors.textStrong }]}>{q.question}</Text>
                <ChoiceList question={q} value={answers[q.id]} onPick={(ci) => pick(qi, ci)} disabled={submitting} />
              </Card3D>
            </View>
          );
        })}

        {!!error && (
          <View style={[styles.notice, { backgroundColor: colors.dangerSoft }]} accessibilityLiveRegion="assertive">
            <Icon name="warning-circle" size={16} color={colors.danger} weight="fill" />
            <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>{error}</Text>
          </View>
        )}

        <Button3D
          title="ส่งคำตอบ"
          icon="paper-plane-tilt"
          size="lg"
          fullWidth
          loading={submitting}
          loadingText="กำลังตรวจ..."
          disabled={submitting}
          onPress={submit}
          style={styles.block}
        />

        {completed && nextBlock}
      </ScrollView>
    </Screen>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  scroll: {
    padding: spacing.screen,
    paddingBottom: spacing.xxxl * 2,
  },
  center: {
    alignItems: 'center',
  },
  centerText: {
    textAlign: 'center',
  },
  gapTop: {
    marginTop: spacing.md,
  },
  gapSm: {
    marginTop: spacing.sm,
  },
  block: {
    marginTop: spacing.lg,
  },
  section: {
    marginTop: spacing.xxl,
  },
  bigIcon: {
    width: 72,
    height: 72,
    borderRadius: 36,
    alignItems: 'center',
    justifyContent: 'center',
  },
  actions: {
    flexDirection: 'row',
    gap: spacing.md,
    marginTop: spacing.lg,
  },
  pillRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
  },
  progressHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginBottom: spacing.xs + 2,
  },
  question: {
    marginTop: spacing.xs,
    marginBottom: spacing.xs,
  },
  notice: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.lg,
    padding: spacing.md,
    borderRadius: radii.md,
  },
});
