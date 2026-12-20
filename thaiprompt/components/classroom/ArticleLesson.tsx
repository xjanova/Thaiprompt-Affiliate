/**
 * บทเรียนชนิดบทความ — อ่านเนื้อหา → นับถอยหลังตามเวลาอ่านขั้นต่ำ → "อ่านจบแล้ว" (POST /lessons/{id}/complete)
 *
 * - server เริ่มนับเวลาอ่านตอนเปิดบท (GET /lessons/{id}) และส่ง read_wait_seconds = เวลาที่ยังต้องรอ
 * - กดเร็วเกิน → 422 READ_TOO_FAST {wait_seconds} → ตั้งนับถอยหลังใหม่ตามเวลาที่ server บอก
 * - จบแล้ว → การ์ดรางวัล (XP · ตราใหม่ · จบหลักสูตร · ใบประกาศ) + ปุ่มบทถัดไป / แบบทดสอบ / กลับหน้าหลักสูตร
 */

import React, { useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Icon, Pill, Screen, resultHaptic } from '@/components/ui';
import { useTheme, radii, spacing, typography } from '@/theme';
import { ArticleView } from './ArticleView';
import { RewardBanner } from './LmsKit';
import { invalidateClassroomCourses } from './classroomCache';
import { formatCountdown, formatThaiDuration, lessonHref, xpGainLabel } from './classroomLogic';
import { completeLmsArticle, waitSecondsFromFailure, type LmsCompleteResult, type LmsLessonDetail } from './lmsApi';

export interface ArticleLessonProps {
  lesson: LmsLessonDetail;
}

/** วินาทีที่เหลือถึงเวลาเป้าหมาย (อัปเดตทุกวินาที · ถึงแล้วหยุดเอง) */
const useSecondsLeft = (deadlineMs: number | null): number => {
  const calc = () => (deadlineMs === null ? 0 : Math.max(0, Math.ceil((deadlineMs - Date.now()) / 1000)));
  const [left, setLeft] = useState(calc);
  useEffect(() => {
    setLeft(calc());
    if (deadlineMs === null) return undefined;
    const timer = setInterval(() => {
      const next = calc();
      setLeft(next);
      if (next <= 0) clearInterval(timer);
    }, 1000);
    return () => clearInterval(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [deadlineMs]);
  return left;
};

export const ArticleLesson: React.FC<ArticleLessonProps> = ({ lesson }) => {
  const { colors } = useTheme();
  const courseId = lesson.course.id;

  const [completed, setCompleted] = useState(lesson.completed);
  const [deadline, setDeadline] = useState<number | null>(() =>
    !lesson.completed && lesson.read_wait_seconds > 0 ? Date.now() + lesson.read_wait_seconds * 1000 : null
  );
  const [submitting, setSubmitting] = useState(false);
  const [notice, setNotice] = useState<{ tone: 'warning' | 'danger'; text: string } | null>(null);
  const [result, setResult] = useState<LmsCompleteResult | null>(null);
  const [quizUnlocked, setQuizUnlocked] = useState(lesson.quiz_unlocked);
  const submittingRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const secondsLeft = useSecondsLeft(deadline);
  const waiting = !completed && secondsLeft > 0;

  const finish = async () => {
    if (submittingRef.current || completed) return;
    submittingRef.current = true;
    setSubmitting(true);
    setNotice(null);
    try {
      const res = await completeLmsArticle(lesson.id);
      if (!mountedRef.current) return;
      if (res.success) {
        setCompleted(true);
        setResult(res.data);
        if (res.data.course_quiz_unlocked) setQuizUnlocked(true);
        setDeadline(null);
        invalidateClassroomCourses();
        resultHaptic('success');
        return;
      }
      if (res.code === 'READ_TOO_FAST') {
        const wait = waitSecondsFromFailure(res);
        if (wait !== null && wait > 0) setDeadline(Date.now() + wait * 1000);
        setNotice({ tone: 'warning', text: res.message || 'อ่านอีกสักครู่ แล้วค่อยกด "อ่านจบแล้ว" นะ' });
        resultHaptic('warning');
        return;
      }
      setNotice({ tone: 'danger', text: res.message });
      resultHaptic('error');
    } finally {
      submittingRef.current = false;
      if (mountedRef.current) setSubmitting(false);
    }
  };

  const next = lesson.next_lesson;
  const prev = lesson.previous_lesson;
  const goTo = (id: number) => router.replace(lessonHref(id, courseId) as never);
  const subtitle =
    lesson.lesson_number && lesson.lesson_total ? `บทที่ ${lesson.lesson_number} จาก ${lesson.lesson_total}` : lesson.course.title;
  const readTime = lesson.min_read_seconds || lesson.estimated_seconds;

  return (
    <Screen title="บทความ" subtitle={subtitle}>
      <View style={styles.pillRow}>
        <Pill label="บทความ" tone="info" icon="file-text" />
        {readTime > 0 && <Pill label={`อ่านประมาณ ${formatThaiDuration(readTime)}`} tone="neutral" icon="clock" />}
        {lesson.xp_reward > 0 && <Pill label={xpGainLabel(lesson.xp_reward)} tone="gold" icon="lightning" />}
        {completed && <Pill label="อ่านจบแล้ว" tone="success" icon="check-circle" />}
      </View>
      <Text style={[typography.h2, styles.title, { color: colors.textStrong }]}>{lesson.title}</Text>
      <Text style={[typography.caption, { color: colors.textMuted }]}>{lesson.course.title}</Text>
      {!!lesson.summary && (
        <View style={[styles.summary, { backgroundColor: colors.navySoft }]}>
          <Icon name="info" size={16} color={colors.navy} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{lesson.summary}</Text>
        </View>
      )}

      <Card3D padding={spacing.lg} style={styles.block}>
        {lesson.content_html ? (
          <ArticleView html={lesson.content_html} />
        ) : (
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>บทนี้ยังไม่มีเนื้อหา แจ้งทีมงานได้ที่หน้าช่วยเหลือนะ</Text>
        )}
      </Card3D>

      {/* ---------- อ่านจบ ---------- */}
      {!completed && (
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.row}>
            <View style={[styles.iconTile, { backgroundColor: waiting ? colors.inset : colors.goldSoft }]}>
              <Icon name={waiting ? 'hourglass' : 'book-open'} size={22} color={waiting ? colors.textMuted : colors.goldDeep} />
            </View>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                {waiting ? 'อ่านให้จบก่อนนะ' : 'อ่านจบแล้วใช่ไหม'}
              </Text>
              <Text style={[typography.caption, { color: colors.textMuted }]} accessibilityLiveRegion="polite">
                {waiting
                  ? `กดยืนยันได้ในอีก ${formatCountdown(secondsLeft * 1000)} ระหว่างนี้อ่านเนื้อหาให้ครบ`
                  : 'กดปุ่มด้านล่างเพื่อบันทึกว่าอ่านจบบทนี้แล้ว'}
              </Text>
            </View>
          </View>
          {!!notice && (
            <View
              style={[styles.notice, { backgroundColor: notice.tone === 'danger' ? colors.dangerSoft : colors.warningSoft }]}
              accessibilityLiveRegion="polite"
            >
              <Icon
                name={notice.tone === 'danger' ? 'warning-circle' : 'timer'}
                size={16}
                color={notice.tone === 'danger' ? colors.danger : colors.warning}
                weight="fill"
              />
              <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{notice.text}</Text>
            </View>
          )}
          <Button3D
            title={waiting ? `อ่านต่ออีก ${formatCountdown(secondsLeft * 1000)}` : 'อ่านจบแล้ว'}
            icon={waiting ? 'hourglass' : 'check-circle'}
            size="lg"
            fullWidth
            loading={submitting}
            loadingText="กำลังบันทึก..."
            disabled={waiting || submitting}
            onPress={finish}
            style={styles.block}
          />
        </Card3D>
      )}

      {!!result && (
        <RewardBanner
          xp={result.xp_awarded}
          badges={result.badges}
          courseCompleted={result.course_completed}
          hasCertificate={!!result.certificate_code}
          onOpenCertificates={() => router.push('/classroom/certificates' as never)}
          style={styles.block}
        />
      )}

      {/* ---------- ไปต่อ ---------- */}
      {completed && (
        <View style={styles.block}>
          {next ? (
            <Button3D title="บทถัดไป" icon="skip-forward" iconRight="arrow-right" size="lg" variant="navy" fullWidth onPress={() => goTo(next.id)} />
          ) : lesson.course.has_exam && quizUnlocked ? (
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
      )}
      {!!prev && (
        <Button3D
          title="บทก่อนหน้า"
          icon="arrow-left"
          variant="ghost"
          size="sm"
          onPress={() => goTo(prev.id)}
          style={styles.prev}
        />
      )}
    </Screen>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  pillRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
  },
  title: {
    marginTop: spacing.md,
  },
  summary: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
  },
  block: {
    marginTop: spacing.lg,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  iconTile: {
    width: 44,
    height: 44,
    borderRadius: 15,
    alignItems: 'center',
    justifyContent: 'center',
  },
  notice: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
    padding: spacing.sm + 2,
    borderRadius: radii.md,
  },
  prev: {
    marginTop: spacing.md,
    alignSelf: 'center',
  },
});
