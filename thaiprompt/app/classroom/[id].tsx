/**
 * หลักสูตร (ห้องเรียน) — รายการบทเรียน + แบบทดสอบ
 *
 * - บทเรียนเรียนตามลำดับ: ดูจบแล้ว (เขียว) · บทที่ต้องดูต่อ (ทอง) · ล็อก (รอบทก่อนหน้าจบ) — บทที่จบแล้วดูซ้ำได้
 * - ปุ่มทำแบบทดสอบล็อกจนกว่า server บอก quiz_unlocked · มีเวลารอ (retry_available_at) → นับถอยหลังแล้วปลดเอง
 * - สรุปผลสอบครั้งล่าสุด · ผ่านแล้ว = ตรา "ผ่านการอบรม" · ต้องอบรมเพิ่ม (กฎใหม่) = ตราจาง + คำอธิบาย
 * - กลับมาจากหน้าเล่นวิดีโอ/แบบทดสอบ → โหลดใหม่เงียบๆ (ไม่หมุนเต็มจอ)
 *
 * (2026-12-20) หลักสูตรทั่วไป (kind = general):
 * - บทเรียนจัดกลุ่มตามโมดูล · ไอคอนตามชนิดบท (วิดีโอ / บทความ / แบบฝึกหัด)
 * - ยังไม่ลงทะเบียน = ปุ่ม "เริ่มเรียน" (POST enroll) · ลงทะเบียนแล้ว = "เรียนต่อ" ไปบท resume_lesson_id
 * - แบบทดสอบแสดงเฉพาะหลักสูตรที่มี (has_exam) · มีใบประกาศแล้ว = การ์ดใบประกาศ
 * หลักสูตรตามบทบาท (role_training) ทำงานเหมือนเดิมทุกอย่าง
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Linking, Pressable, StyleSheet, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Pill, Screen, SectionHeader, tapHaptic } from '@/components/ui';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { TrainingSeal } from '@/components/badges/TrustSeals';
import { TRAINING_ROLE_NAME } from '@/components/badges/trainingBadge';
import { ProgressBar, RoleArt } from '@/components/classroom/ClassroomKit';
import { useCountdownMs } from '@/components/classroom/useCountdown';
import {
  LESSON_TYPE_LOOK,
  categoryIconName,
  courseProgressPct,
  formatClock,
  formatCountdown,
  formatThaiDuration,
  lessonHref,
  lessonStates,
  lessonWatchPct,
  pointsLabel,
  xpGainLabel,
  type LessonState,
} from '@/components/classroom/classroomLogic';
import {
  enrollLmsCourse,
  getLmsCourse,
  type LmsCertificate,
  type LmsCourseDetail,
  type LmsLessonItem,
} from '@/components/classroom/lmsApi';
import { invalidateClassroomCourses } from '@/components/classroom/classroomCache';
import { formatThaiDateTime } from '@/components/shop/helpers';
import { useTheme, radii, spacing, typography } from '@/theme';

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; course: LmsCourseDetail }
  | { kind: 'error'; message: string; notFound: boolean };

const LessonRow: React.FC<{
  lesson: LmsLessonItem;
  /** ลำดับบทในหลักสูตร (เริ่ม 0) */
  index: number;
  state: LessonState;
  last: boolean;
  onPress: () => void;
}> = ({ lesson, index, state, last, onPress }) => {
  const { colors } = useTheme();
  const isVideo = lesson.type === 'video';
  const look = LESSON_TYPE_LOOK[lesson.type];
  const watchPct = isVideo ? lessonWatchPct(lesson.watched_seconds, lesson.duration_seconds) : 0;
  const locked = state === 'locked';
  const doneLabel = isVideo ? 'ดูจบแล้ว' : lesson.type === 'article' ? 'อ่านจบแล้ว' : 'ทำผ่านแล้ว';
  const stateLabel =
    state === 'done'
      ? doneLabel
      : state === 'current'
        ? isVideo
          ? 'บทที่ต้องดูต่อ'
          : 'บทที่ต้องเรียนต่อ'
        : 'ล็อกอยู่ เรียนบทก่อนหน้าให้จบก่อน';

  return (
    <Pressable
      onPress={() => {
        tapHaptic();
        onPress();
      }}
      accessibilityRole="button"
      accessibilityLabel={`บทที่ ${index + 1} ${look.label} ${lesson.title} ${stateLabel}`}
      accessibilityState={{ disabled: locked }}
      style={({ pressed }) => [
        styles.lessonRow,
        !last && { borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.divider },
        pressed && !locked && { backgroundColor: colors.inset },
      ]}
    >
      <View
        style={[
          styles.lessonIcon,
          {
            backgroundColor: state === 'done' ? colors.successSoft : state === 'current' ? colors.navyFill : colors.inset,
          },
        ]}
      >
        <Icon
          name={state === 'done' ? 'check-circle' : state === 'current' ? look.icon : 'lock'}
          size={state === 'current' ? 18 : 20}
          color={state === 'done' ? colors.success : state === 'current' ? colors.goldLight : colors.textFaint}
          weight="fill"
        />
      </View>
      <View style={styles.flex}>
        <Text style={[typography.micro, { color: state === 'current' ? colors.goldDeep : colors.textFaint }]}>
          บทที่ {index + 1}
          {isVideo ? '' : ` · ${lesson.type_label}`}
          {state === 'current' ? (isVideo ? ' · ดูต่อได้เลย' : ' · เรียนต่อได้เลย') : ''}
        </Text>
        <Text numberOfLines={2} style={[typography.bodyStrong, { color: locked ? colors.textMuted : colors.textStrong }]}>
          {lesson.title}
        </Text>
        <View style={styles.lessonMeta}>
          {isVideo && lesson.duration_seconds > 0 && (
            <Text style={[typography.caption, { color: colors.textMuted }]}>{formatClock(lesson.duration_seconds)} นาที</Text>
          )}
          {!isVideo && lesson.estimated_seconds > 0 && (
            <Text style={[typography.caption, { color: colors.textMuted }]}>ประมาณ {formatThaiDuration(lesson.estimated_seconds)}</Text>
          )}
          {state === 'current' && watchPct > 0 && (
            <Text style={[typography.caption, { color: colors.goldDeep }]}>ดูแล้ว {watchPct}%</Text>
          )}
          {lesson.xp_reward > 0 && state !== 'done' && (
            <Text style={[typography.caption, { color: colors.goldDeep }]}>{xpGainLabel(lesson.xp_reward)}</Text>
          )}
        </View>
        {state === 'current' && watchPct > 0 && <ProgressBar pct={watchPct} height={5} targetPct={90} style={styles.lessonBar} />}
      </View>
      {!locked && <Icon name="caret-right" size={16} color={colors.textFaint} weight="bold" />}
    </Pressable>
  );
};

/** การ์ดใบประกาศของหลักสูตรนี้ (เปิดหน้าตรวจสอบบนเว็บ / ไปหน้าใบประกาศทั้งหมด) */
const CourseCertificateCard: React.FC<{ cert: LmsCertificate }> = ({ cert }) => {
  const { colors } = useTheme();
  return (
    <Card3D padding={spacing.lg} style={styles.block} gradientBorder>
      <View style={styles.certRow}>
        <View style={[styles.quizIcon, { backgroundColor: colors.goldSoft }]}>
          <Icon name="certificate" size={26} color={colors.goldDeep} />
        </View>
        <View style={styles.flex}>
          <Text style={[typography.h3, { color: colors.textStrong }]}>ได้รับใบประกาศนียบัตรแล้ว</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            เลขที่ {cert.code}
            {cert.issued_at ? ` · ${formatThaiDateTime(cert.issued_at, false)}` : ''}
          </Text>
        </View>
      </View>
      <View style={styles.rowButtons}>
        {!!cert.verify_url && (
          <Button3D
            title="เปิดใบประกาศ"
            icon="arrow-square-out"
            size="sm"
            variant="secondary"
            onPress={() => {
              if (cert.verify_url) Linking.openURL(cert.verify_url).catch(() => {});
            }}
            style={styles.flex}
          />
        )}
        <Button3D
          title="ใบประกาศทั้งหมด"
          icon="certificate"
          size="sm"
          variant="ghost"
          onPress={() => router.push('/classroom/certificates' as never)}
          style={styles.flex}
        />
      </View>
    </Card3D>
  );
};

export default function ClassroomCourseScreen() {
  const { colors, gradients } = useTheme();
  const params = useLocalSearchParams<{ id?: string }>();
  const courseId = Number(params.id) || 0;

  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [enrolling, setEnrolling] = useState(false);
  const [enrollError, setEnrollError] = useState<string | null>(null);
  const enrollingRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (!courseId) {
      setState({ kind: 'error', message: 'ไม่พบหลักสูตรนี้', notFound: true });
      return;
    }
    const result = await getLmsCourse(courseId);
    if (!mountedRef.current) return;
    if (result.success) {
      setState({ kind: 'ready', course: result.data });
    } else {
      // โหลดซ้ำไม่สำเร็จแต่มีข้อมูลเดิม → คงหน้าจอเดิมไว้
      setState((prev) =>
        prev.kind === 'ready' ? prev : { kind: 'error', message: result.message, notFound: result.status === 404 }
      );
    }
  }, [courseId]);

  useFocusEffect(
    useCallback(() => {
      load().catch(() => {});
    }, [load])
  );

  const course = state.kind === 'ready' ? state.course : null;
  const cooldownMs = useCountdownMs(course?.retry_available_at);

  const onRefresh = async () => {
    setRefreshing(true);
    try {
      await load();
    } finally {
      if (mountedRef.current) setRefreshing(false);
    }
  };

  /** ลงทะเบียน (ฟรี) · then = เปิดบทเรียนต่อหลังลงทะเบียนสำเร็จ */
  const enroll = async (then?: (fresh: LmsCourseDetail) => void) => {
    if (enrollingRef.current || !courseId) return;
    enrollingRef.current = true;
    setEnrolling(true);
    setEnrollError(null);
    try {
      const res = await enrollLmsCourse(courseId);
      if (!mountedRef.current) return;
      if (res.success) {
        invalidateClassroomCourses();
        setState({ kind: 'ready', course: res.data });
        then?.(res.data);
      } else {
        setEnrollError(res.message);
      }
    } finally {
      enrollingRef.current = false;
      if (mountedRef.current) setEnrolling(false);
    }
  };

  if (!course) {
    return (
      <Screen title="หลักสูตร" scroll={state.kind !== 'error'}>
        {state.kind === 'error' ? (
          <EmptyState
            variant={state.notFound ? 'empty' : 'error'}
            icon={state.notFound ? 'graduation-cap' : undefined}
            title={state.notFound ? 'ไม่พบหลักสูตรนี้' : undefined}
            message={state.notFound ? 'หลักสูตรอาจปิดไปแล้ว กลับไปเลือกหลักสูตรอื่นนะ' : state.message}
            actionLabel={state.notFound ? 'กลับห้องเรียนเศรษฐี' : 'ลองใหม่'}
            onAction={state.notFound ? () => router.back() : load}
          />
        ) : (
          <View accessibilityLabel="กำลังโหลดหลักสูตร">
            <SkeletonCard lines={4} withTile style={styles.skeleton} />
            <SkeletonCard lines={5} style={styles.skeleton} />
          </View>
        )}
      </Screen>
    );
  }

  const states = lessonStates(course.lessons);
  const pct = courseProgressPct(course);
  const remainingLessons = course.lessons.filter((l) => !l.completed).length;
  const roleName = course.role ? TRAINING_ROLE_NAME[course.role] : null;
  const points = pointsLabel(course.points_reward);
  const certifiedOk = course.certified && !course.needs_refresh;
  const cooling = cooldownMs > 0;
  const canStartQuiz = course.quiz_unlocked && !cooling;
  const last = course.last_attempt;

  /** หน้าหลักสูตรทั่วไป (โมดูล · ลงทะเบียน · เรียนต่อ · แบบทดสอบถ้ามี · ใบประกาศ) */
  function renderGeneral() {
    const c = course as LmsCourseDetail;
    const indexById = new Map(c.lessons.map((l, i) => [l.id, i]));
    const resume = (c.resume_lesson_id ? c.lessons.find((l) => l.id === c.resume_lesson_id) : null) ?? continueLesson;
    const resumeIndex = resume ? indexById.get(resume.id) ?? -1 : -1;
    const cert = c.certificate;
    const duration = c.estimated_seconds || c.total_seconds;
    const quizWaiting = c.has_exam && !c.quiz_unlocked;

    return (
      <Screen title="หลักสูตร" subtitle={c.category?.name ?? 'ห้องเรียนเศรษฐี'} refreshing={refreshing} onRefresh={onRefresh}>
        {/* ---------- หัวหลักสูตร ---------- */}
        <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.hero}>
          <View style={styles.heroRow}>
            <View style={[styles.heroArt, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}>
              <Icon name={categoryIconName(c.category?.slug)} size={34} color={colors.goldLight} />
            </View>
            <View style={styles.flex}>
              <Text style={[typography.serifSm, { color: colors.onHeader }]}>{c.title}</Text>
              <View style={styles.pillWrap}>
                {!!c.level_label && <Pill label={c.level_label} tone="neutral" />}
                {c.course_completed ? (
                  <Pill label="เรียนจบแล้ว" tone="success" icon="check-circle" />
                ) : c.enrolled ? (
                  <Pill label="ลงทะเบียนแล้ว" tone="info" />
                ) : null}
              </View>
            </View>
          </View>
          {!!c.description && <Text style={[typography.bodySm, styles.heroDesc, { color: colors.onHeaderMuted }]}>{c.description}</Text>}
          <View style={[styles.heroStats, { borderTopColor: colors.headerGlassBorder }]}>
            <View style={styles.stat}>
              <Text style={[typography.h3, { color: colors.onHeader }]}>{c.lesson_count}</Text>
              <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>บทเรียน</Text>
            </View>
            <View style={[styles.statDivider, { backgroundColor: colors.headerGlassBorder }]} />
            <View style={styles.stat}>
              <Text style={[typography.h3, { color: colors.onHeader }]}>{duration > 0 ? formatThaiDuration(duration) : '-'}</Text>
              <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>เวลาเรียนโดยประมาณ</Text>
            </View>
            <View style={[styles.statDivider, { backgroundColor: colors.headerGlassBorder }]} />
            <View style={styles.stat}>
              <Text style={[typography.h3, { color: colors.goldLight }]}>{c.xp_reward > 0 ? xpGainLabel(c.xp_reward) : c.has_exam ? 'มี' : 'ไม่มี'}</Text>
              <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>{c.xp_reward > 0 ? 'XP เมื่อเรียนจบ' : 'แบบทดสอบ'}</Text>
            </View>
          </View>
          {c.enrolled && !c.course_completed && (
            <View style={styles.heroProgress}>
              <View style={styles.progressHead}>
                <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>
                  เรียนแล้ว {Math.min(c.completed_lessons, c.lesson_count)}/{c.lesson_count} บท
                </Text>
                <Text style={[typography.caption, { color: colors.goldLight }]}>{pct}%</Text>
              </View>
              <ProgressBar pct={pct} onDark accessibilityLabel={`ความคืบหน้า ${pct} เปอร์เซ็นต์`} />
            </View>
          )}
        </LinearGradient>

        {/* ---------- เริ่มเรียน / เรียนต่อ ---------- */}
        {!!enrollError && (
          <View style={[styles.notice, styles.block, { backgroundColor: colors.dangerSoft }]} accessibilityLiveRegion="polite">
            <Icon name="warning-circle" size={15} color={colors.danger} weight="fill" />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{enrollError}</Text>
          </View>
        )}
        {!c.enrolled ? (
          <Button3D
            title="เริ่มเรียน"
            icon="play"
            size="lg"
            fullWidth
            loading={enrolling}
            loadingText="กำลังลงทะเบียน..."
            disabled={enrolling || c.lessons.length === 0}
            onPress={() => enroll()}
            style={styles.block}
            accessibilityHint="ลงทะเบียนเรียนหลักสูตรนี้ ไม่มีค่าใช้จ่าย"
          />
        ) : !c.course_completed && resume ? (
          <Button3D
            title={pct > 0 ? 'เรียนต่อ' : 'เริ่มบทแรก'}
            icon={LESSON_TYPE_LOOK[resume.type].icon}
            size="lg"
            variant="navy"
            fullWidth
            onPress={() => openLesson(resume, resumeIndex >= 0 ? states[resumeIndex] : 'current')}
            style={styles.block}
            accessibilityHint={`บทที่ ${resumeIndex + 1} ${resume.title}`}
          />
        ) : null}

        {/* ---------- ใบประกาศ ---------- */}
        {!!cert && <CourseCertificateCard cert={cert} />}

        {/* ---------- บทเรียน (ตามโมดูล) ---------- */}
        <SectionHeader
          title="บทเรียน"
          subtitle="เรียนตามลำดับ วิดีโอต้องดูอย่างน้อย 90% บทความอ่านให้ครบเวลา แบบฝึกหัดต้องทำผ่าน"
          style={styles.section}
        />
        {!!notice && (
          <View style={[styles.notice, { backgroundColor: colors.warningSoft }]} accessibilityLiveRegion="polite">
            <Icon name="lock" size={15} color={colors.warning} weight="fill" />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{notice}</Text>
          </View>
        )}
        {c.lessons.length === 0 ? (
          <Card3D variant="flat" padding={spacing.lg}>
            <Text style={[typography.bodySm, { color: colors.textMuted }]}>หลักสูตรนี้ยังไม่มีบทเรียน รอทีมงานเพิ่มบทเรียนก่อนนะ</Text>
          </Card3D>
        ) : (
          c.modules.map((m, mi) => (
            <View key={m.id ?? `loose-${mi}`} style={mi > 0 ? styles.moduleGap : undefined}>
              {c.modules.length > 1 && (
                <View style={styles.moduleHead}>
                  <Text style={[typography.overline, { color: colors.goldDeep }]}>ส่วนที่ {mi + 1}</Text>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{m.title}</Text>
                  {!!m.description && <Text style={[typography.caption, { color: colors.textMuted }]}>{m.description}</Text>}
                </View>
              )}
              <Card3D padding={0} style={styles.lessonCard}>
                {m.lessons.map((lesson, li) => {
                  const idx = indexById.get(lesson.id) ?? 0;
                  return (
                    <LessonRow
                      key={lesson.id}
                      lesson={lesson}
                      index={idx}
                      state={states[idx] ?? 'locked'}
                      last={li === m.lessons.length - 1}
                      onPress={() => openLesson(lesson, states[idx] ?? 'locked')}
                    />
                  );
                })}
              </Card3D>
            </View>
          ))
        )}

        {/* ---------- แบบทดสอบท้ายหลักสูตร (เฉพาะที่มี) ---------- */}
        {c.has_exam && (
          <>
            <SectionHeader title="แบบทดสอบท้ายหลักสูตร" style={styles.section} />
            <Card3D padding={spacing.lg}>
              <View style={styles.quizHead}>
                <View style={[styles.quizIcon, { backgroundColor: c.quiz_unlocked ? colors.goldSoft : colors.inset }]}>
                  <Icon name={c.quiz_unlocked ? 'exam' : 'lock'} size={24} color={c.quiz_unlocked ? colors.goldDeep : colors.textFaint} />
                </View>
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                    {c.question_count > 0 ? `${c.question_count} ข้อ` : 'แบบทดสอบท้ายหลักสูตร'}
                    {c.pass_score > 0 ? ` · ตอบถูก ${c.pass_score} ข้อขึ้นไปถือว่าผ่าน` : ''}
                  </Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>
                    {quizWaiting ? `เรียนให้ครบทุกบทก่อน (เหลืออีก ${remainingLessons} บท)` : 'เรียนครบแล้ว ทำแบบทดสอบได้เลย'}
                  </Text>
                </View>
              </View>
              {!!last && (
                <View style={[styles.lastAttempt, { backgroundColor: last.passed ? colors.successSoft : colors.inset }]}>
                  <Icon name={last.passed ? 'check-circle' : 'clock-counter-clockwise'} size={16} color={last.passed ? colors.success : colors.textMuted} />
                  <Text style={[typography.caption, styles.flex, { color: colors.text }]}>
                    ครั้งล่าสุด {last.score}/{last.total} ข้อ · {last.passed ? 'ผ่าน' : 'ยังไม่ผ่าน'}
                    {last.submitted_at ? ` · ${formatThaiDateTime(last.submitted_at)}` : ''}
                  </Text>
                </View>
              )}
              {cooling && (
                <View style={[styles.lastAttempt, { backgroundColor: colors.warningSoft }]} accessibilityLiveRegion="polite">
                  <Icon name="timer" size={16} color={colors.warning} />
                  <Text style={[typography.caption, styles.flex, { color: colors.text }]}>
                    ทำแบบทดสอบใหม่ได้ในอีก {formatCountdown(cooldownMs)} นาที ระหว่างนี้ทบทวนบทเรียนก่อนได้นะ
                  </Text>
                </View>
              )}
              <Button3D
                title={cooling ? `รออีก ${formatCountdown(cooldownMs)}` : last ? 'ทำแบบทดสอบอีกครั้ง' : 'ทำแบบทดสอบ'}
                icon={canStartQuiz ? 'exam' : 'lock'}
                size="lg"
                fullWidth
                variant={last?.passed ? 'secondary' : 'primary'}
                disabled={!canStartQuiz}
                onPress={() => router.push(`/classroom/quiz/${c.id}` as never)}
                style={styles.quizButton}
                accessibilityHint={c.quiz_unlocked ? undefined : 'เรียนให้ครบทุกบทก่อน'}
              />
            </Card3D>
          </>
        )}
      </Screen>
    );
  }

  const openLesson = (lesson: LmsLessonItem, lessonState: LessonState) => {
    if (lessonState === 'locked') {
      setNotice(
        course.kind === 'general'
          ? 'เรียนบทก่อนหน้าให้จบก่อน แล้วบทนี้จะปลดล็อกเองนะ'
          : 'ดูบทก่อนหน้าให้จบก่อน แล้วบทนี้จะปลดล็อกเองนะ'
      );
      return;
    }
    setNotice(null);
    // หลักสูตรทั่วไปที่ยังไม่ลงทะเบียน → ลงทะเบียนให้ก่อนแล้วค่อยเปิดบท
    if (course.kind === 'general' && !course.enrolled) {
      enroll(() => router.push(lessonHref(lesson.id, course.id) as never)).catch(() => {});
      return;
    }
    router.push(lessonHref(lesson.id, course.id) as never);
  };

  const continueLesson = course.lessons.find((_, i) => states[i] === 'current') ?? null;

  if (course.kind === 'general') {
    return renderGeneral();
  }

  return (
    <Screen title={roleName ? `หลักสูตร${roleName}` : 'หลักสูตร'} subtitle="ห้องเรียนเศรษฐี" refreshing={refreshing} onRefresh={onRefresh}>
      {/* ---------- หัวหลักสูตร (การ์ดน้ำเงิน) ---------- */}
      <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.hero}>
        <View style={styles.heroRow}>
          <View style={[styles.heroArt, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}>
            <RoleArt role={course.role} size={58} />
          </View>
          <View style={styles.flex}>
            <Text style={[typography.serifSm, { color: colors.onHeader }]}>{course.title}</Text>
            {!!points && (
              <View style={styles.inlineRow}>
                <Icon name="star" size={13} color={colors.goldLight} weight="fill" />
                <Text style={[typography.caption, { color: colors.goldLight }]}>{points} เมื่อผ่าน</Text>
              </View>
            )}
          </View>
        </View>
        {!!course.description && (
          <Text style={[typography.bodySm, styles.heroDesc, { color: colors.onHeaderMuted }]}>{course.description}</Text>
        )}
        <View style={[styles.heroStats, { borderTopColor: colors.headerGlassBorder }]}>
          <View style={styles.stat}>
            <Text style={[typography.h3, { color: colors.onHeader }]}>{course.lesson_count}</Text>
            <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>บทเรียน</Text>
          </View>
          <View style={[styles.statDivider, { backgroundColor: colors.headerGlassBorder }]} />
          <View style={styles.stat}>
            <Text style={[typography.h3, { color: colors.onHeader }]}>{formatThaiDuration(course.total_seconds)}</Text>
            <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>ความยาวรวม</Text>
          </View>
          <View style={[styles.statDivider, { backgroundColor: colors.headerGlassBorder }]} />
          <View style={styles.stat}>
            <Text style={[typography.h3, { color: colors.onHeader }]}>
              {course.pass_score}/{course.question_count}
            </Text>
            <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>ข้อที่ต้องผ่าน</Text>
          </View>
        </View>
        {!certifiedOk && (
          <View style={styles.heroProgress}>
            <View style={styles.progressHead}>
              <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>ความคืบหน้า</Text>
              <Text style={[typography.caption, { color: colors.goldLight }]}>{pct}%</Text>
            </View>
            <ProgressBar pct={pct} onDark accessibilityLabel={`ความคืบหน้า ${pct} เปอร์เซ็นต์`} />
          </View>
        )}
      </LinearGradient>

      {/* ---------- ผ่านแล้ว / ต้องอบรมเพิ่ม ---------- */}
      {certifiedOk && (
        <Card3D padding={spacing.lg} style={styles.block} gradientBorder>
          <View style={styles.certRow}>
            <TrainingSeal size={52} label={`ผ่านการอบรม${roleName ?? ''}`} />
            <View style={styles.flex}>
              <Text style={[typography.h3, { color: colors.textStrong }]}>ผ่านการอบรมแล้ว</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                ตรา "ผ่านการอบรม" แสดงข้างตรายืนยันตัวตนของคุณ
                {course.certified_at ? ` · ${formatThaiDateTime(course.certified_at, false)}` : ''}
              </Text>
            </View>
          </View>
        </Card3D>
      )}
      {course.certified && course.needs_refresh && (
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.certRow}>
            <TrainingSeal size={48} needsRefresh compact label={`ผ่านการอบรม${roleName ?? ''}`} />
            <View style={styles.flex}>
              <Pill label="ต้องอบรมเพิ่ม" tone="warning" icon="warning" />
              <Text style={[typography.bodySm, styles.gapXs, { color: colors.text }]}>
                กฎมีการปรับปรุง ดูบทเรียนที่อัปเดตแล้วทำแบบทดสอบอีกครั้ง ตราจะกลับมาเต็มเหมือนเดิม
              </Text>
            </View>
          </View>
        </Card3D>
      )}

      {!!course.certificate && <CourseCertificateCard cert={course.certificate} />}

      {/* ---------- บทเรียน ---------- */}
      <SectionHeader
        title="บทเรียน"
        subtitle="ดูตามลำดับ แต่ละบทต้องดูอย่างน้อย 90% ถึงนับว่าจบ"
        style={styles.section}
      />
      {!!notice && (
        <View style={[styles.notice, { backgroundColor: colors.warningSoft }]} accessibilityLiveRegion="polite">
          <Icon name="lock" size={15} color={colors.warning} weight="fill" />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{notice}</Text>
        </View>
      )}
      {course.lessons.length === 0 ? (
        <Card3D variant="flat" padding={spacing.lg}>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>หลักสูตรนี้ยังไม่มีบทเรียน รอทีมงานเพิ่มบทเรียนก่อนนะ</Text>
        </Card3D>
      ) : (
        <Card3D padding={0} style={styles.lessonCard}>
          {course.lessons.map((lesson, i) => (
            <LessonRow
              key={lesson.id}
              lesson={lesson}
              index={i}
              state={states[i]}
              last={i === course.lessons.length - 1}
              onPress={() => openLesson(lesson, states[i])}
            />
          ))}
        </Card3D>
      )}
      {!!continueLesson && (
        <Button3D
          title={pct > 0 ? 'ดูบทเรียนต่อ' : 'เริ่มดูบทแรก'}
          icon="play"
          size="lg"
          variant="navy"
          fullWidth
          onPress={() => openLesson(continueLesson, 'current')}
          style={styles.block}
        />
      )}

      {/* ---------- แบบทดสอบ (server รุ่นเก่าไม่ส่ง has_exam = มีเสมอ) ---------- */}
      {!certifiedOk && course.has_exam && (
        <>
          <SectionHeader title="แบบทดสอบ" style={styles.section} />
          <Card3D padding={spacing.lg}>
            <View style={styles.quizHead}>
              <View style={[styles.quizIcon, { backgroundColor: course.quiz_unlocked ? colors.goldSoft : colors.inset }]}>
                <Icon name={course.quiz_unlocked ? 'exam' : 'lock'} size={24} color={course.quiz_unlocked ? colors.goldDeep : colors.textFaint} />
              </View>
              <View style={styles.flex}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                  {course.question_count > 0 ? `${course.question_count} ข้อ` : 'แบบทดสอบท้ายหลักสูตร'}
                  {course.pass_score > 0 ? ` · ตอบถูก ${course.pass_score} ข้อขึ้นไปถือว่าผ่าน` : ''}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  {course.quiz_unlocked
                    ? 'ดูวิดีโอครบแล้ว ทำแบบทดสอบได้เลย'
                    : `ดูวิดีโอให้ครบทุกบทก่อน (เหลืออีก ${remainingLessons} บท)`}
                </Text>
              </View>
            </View>

            {!!last && (
              <View style={[styles.lastAttempt, { backgroundColor: last.passed ? colors.successSoft : colors.inset }]}>
                <Icon name={last.passed ? 'check-circle' : 'clock-counter-clockwise'} size={16} color={last.passed ? colors.success : colors.textMuted} />
                <Text style={[typography.caption, styles.flex, { color: colors.text }]}>
                  ครั้งล่าสุด {last.score}/{last.total} ข้อ · {last.passed ? 'ผ่าน' : 'ยังไม่ผ่าน'}
                  {last.submitted_at ? ` · ${formatThaiDateTime(last.submitted_at)}` : ''}
                </Text>
              </View>
            )}

            {cooling && (
              <View style={[styles.lastAttempt, { backgroundColor: colors.warningSoft }]} accessibilityLiveRegion="polite">
                <Icon name="timer" size={16} color={colors.warning} />
                <Text style={[typography.caption, styles.flex, { color: colors.text }]}>
                  ทำแบบทดสอบใหม่ได้ในอีก {formatCountdown(cooldownMs)} นาที ระหว่างนี้ทบทวนบทเรียนก่อนได้นะ
                </Text>
              </View>
            )}

            <Button3D
              title={cooling ? `รออีก ${formatCountdown(cooldownMs)}` : last && !last.passed ? 'ทำแบบทดสอบอีกครั้ง' : 'ทำแบบทดสอบ'}
              icon={canStartQuiz ? 'exam' : 'lock'}
              size="lg"
              fullWidth
              disabled={!canStartQuiz}
              onPress={() => router.push(`/classroom/quiz/${course.id}` as never)}
              style={styles.quizButton}
              accessibilityHint={course.quiz_unlocked ? undefined : 'ดูวิดีโอให้ครบทุกบทก่อน'}
            />
          </Card3D>
        </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  skeleton: {
    marginBottom: spacing.md,
  },
  hero: {
    borderRadius: radii.xl,
    padding: spacing.lg,
  },
  heroRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  heroArt: {
    width: 72,
    height: 72,
    borderRadius: radii.lg,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  inlineRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: 2,
  },
  heroDesc: {
    marginTop: spacing.md,
  },
  heroStats: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.lg,
    paddingTop: spacing.md,
    borderTopWidth: 1,
  },
  stat: {
    flex: 1,
    alignItems: 'center',
  },
  statDivider: {
    width: 1,
    height: 30,
  },
  heroProgress: {
    marginTop: spacing.lg,
  },
  progressHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginBottom: spacing.xs + 2,
  },
  block: {
    marginTop: spacing.lg,
  },
  certRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  section: {
    marginTop: spacing.xxl,
    marginBottom: spacing.md,
  },
  notice: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    padding: spacing.md,
    borderRadius: radii.md,
    marginBottom: spacing.md,
  },
  lessonCard: {
    overflow: 'hidden',
  },
  lessonRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: 14,
  },
  lessonIcon: {
    width: 44,
    height: 44,
    borderRadius: 15,
    alignItems: 'center',
    justifyContent: 'center',
  },
  lessonMeta: {
    flexDirection: 'row',
    gap: spacing.md,
    marginTop: 2,
  },
  lessonBar: {
    marginTop: spacing.xs + 2,
  },
  quizHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  quizIcon: {
    width: 48,
    height: 48,
    borderRadius: 16,
    alignItems: 'center',
    justifyContent: 'center',
  },
  lastAttempt: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
    padding: spacing.sm + 2,
    borderRadius: radii.md,
  },
  quizButton: {
    marginTop: spacing.lg,
  },
  pillWrap: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.xs,
  },
  rowButtons: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  moduleGap: {
    marginTop: spacing.lg,
  },
  moduleHead: {
    marginBottom: spacing.sm,
    paddingHorizontal: spacing.xs,
  },
});
