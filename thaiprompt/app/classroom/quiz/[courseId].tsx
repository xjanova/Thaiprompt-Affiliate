/**
 * แบบทดสอบท้ายหลักสูตร (ห้องเรียน)
 *
 * ลำดับ: หน้าแนะนำ → เริ่ม (POST quiz/start) → ตอบทีละข้อ → ส่งครั้งเดียว (POST attempts/{id}/submit) → ผลสอบ
 * - ต้องเลือกคำตอบก่อนไปข้อถัดไป/ก่อนส่ง (ข้อความเตือนไทยใต้ตัวเลือก) · ส่งแล้วกันกดซ้ำ (in-flight guard)
 * - QUIZ_LOCKED (ยังดูวิดีโอไม่ครบ) · QUIZ_COOLDOWN (นับถอยหลังจาก retry_available_at) · ATTEMPT_EXPIRED (หมดเวลา → เริ่มรอบใหม่)
 * - ผ่าน = การ์ดฉลองพร้อมตรา "ผ่านการอบรม" + "+N คะแนนความประพฤติ" · รีเฟรชโปรไฟล์ให้ตราขึ้นทุกจุด
 * - ไม่ผ่าน = บอกข้อที่ผิดและบทที่ต้องทบทวน (server ไม่ส่งเฉลย กันลอก) + นับถอยหลังทำใหม่
 * - นับการสลับออกจากแอปขณะสอบ ส่งไปกับคำตอบให้ทีมงานดู (integrity)
 * - ออกกลางคัน → ถามยืนยันก่อน (คำตอบที่เลือกไว้จะหาย)
 *
 * (2026-12-20) คำถาม 3 ชนิด: ข้อเดียว · ถูก/ผิด · หลายคำตอบ (ส่งเป็น array) · เฉลยข้อหลายคำตอบแสดงครบทุกตัว
 * ผ่าน → XP / ตราใหม่ / ใบประกาศ (การ์ดรางวัล) · หลักสูตรทั่วไป (kind = general) ไม่มีตรา "ผ่านการอบรม" ใช้ใบประกาศแทน
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, AppState, Linking, Pressable, StyleSheet, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import Animated, { FadeInDown, ZoomIn } from 'react-native-reanimated';
import { router, useLocalSearchParams, useNavigation } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Pill, Screen, resultHaptic } from '@/components/ui';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { TrainingSeal } from '@/components/badges/TrustSeals';
import { TRAINING_ROLE_NAME } from '@/components/badges/trainingBadge';
import { ProgressBar } from '@/components/classroom/ClassroomKit';
import { useCountdownMs } from '@/components/classroom/useCountdown';
import { invalidateClassroomCourses } from '@/components/classroom/classroomCache';
import {
  answeredQuestionCount,
  buildAnswersPayload,
  checkAllAnswered,
  formatCountdown,
  isQuestionAnswered,
  missingAnswersMessage,
  pointsLabel,
  toggleAnswer,
} from '@/components/classroom/classroomLogic';
import { cooldownFromFailure } from '@/services/api/classroomApi';
import {
  getLmsCourse,
  startLmsQuiz,
  submitLmsQuiz,
  type LmsAnswers,
  type LmsCourseDetail,
  type LmsQuizResult,
  type LmsQuizStart,
} from '@/components/classroom/lmsApi';
import { ChoiceList, ResultReviewCard, RewardBanner } from '@/components/classroom/LmsKit';
import { thaiMessageForCode } from '@/services/api/client';
import { useAuthStore } from '@/stores/authStore';
import { useTheme, radii, spacing, typography } from '@/theme';

type Phase =
  | { kind: 'loading' }
  | { kind: 'error'; message: string }
  | { kind: 'intro' }
  | { kind: 'answering'; attempt: LmsQuizStart }
  | { kind: 'result'; attempt: LmsQuizStart; answers: LmsAnswers; result: LmsQuizResult }
  | { kind: 'expired' };

export default function ClassroomQuizScreen() {
  const { colors, gradients } = useTheme();
  const navigation = useNavigation();
  const params = useLocalSearchParams<{ courseId?: string }>();
  const courseId = Number(params.courseId) || 0;

  const [course, setCourse] = useState<LmsCourseDetail | null>(null);
  const [phase, setPhase] = useState<Phase>({ kind: 'loading' });
  const [retryAt, setRetryAt] = useState<string | null>(null);
  const [introError, setIntroError] = useState<string | null>(null);
  const [starting, setStarting] = useState(false);
  // ระหว่างตอบ
  const [index, setIndex] = useState(0);
  const [answers, setAnswers] = useState<LmsAnswers>({});
  const [inlineError, setInlineError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const mountedRef = useRef(true);
  const startingRef = useRef(false);
  const submittingRef = useRef(false);
  const inProgressRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  inProgressRef.current = phase.kind === 'answering';

  // สลับออกจากแอประหว่างสอบ — นับไว้ส่งไปกับคำตอบ (ไม่ตัดสิทธิ์)
  const leavesRef = useRef({ leaves: 0, away_seconds: 0, leftAt: 0 });
  useEffect(() => {
    const sub = AppState.addEventListener('change', (state) => {
      const l = leavesRef.current;
      if (state === 'background' && inProgressRef.current && !l.leftAt) {
        l.leaves += 1;
        l.leftAt = Date.now();
      } else if (state === 'active' && l.leftAt) {
        l.away_seconds += Math.round((Date.now() - l.leftAt) / 1000);
        l.leftAt = 0;
      }
    });
    return () => sub.remove();
  }, []);

  // ออกกลางคันระหว่างตอบ → ถามก่อน (ปุ่มย้อนกลับของหัว/ของเครื่อง/ปัด)
  useEffect(() => {
    const unsub = navigation.addListener('beforeRemove', (e: any) => {
      if (!inProgressRef.current || submittingRef.current) return;
      e.preventDefault();
      Alert.alert('ออกจากแบบทดสอบ?', 'คำตอบที่เลือกไว้จะหาย และรอบนี้จะไม่ถูกนับ', [
        { text: 'ทำต่อ', style: 'cancel' },
        {
          text: 'ออก',
          style: 'destructive',
          onPress: () => {
            inProgressRef.current = false;
            navigation.dispatch(e.data.action);
          },
        },
      ]);
    });
    return unsub;
  }, [navigation]);

  // ---------- โหลดหลักสูตร ----------
  const loadCourse = useCallback(async () => {
    if (!courseId) {
      setPhase({ kind: 'error', message: 'ไม่พบหลักสูตรนี้' });
      return;
    }
    // รายละเอียดชุดเต็ม (เหมือน getClassroomCourse เดิม + kind/has_exam)
    const result = await getLmsCourse(courseId);
    if (!mountedRef.current) return;
    if (result.success) {
      setCourse(result.data);
      setRetryAt(result.data.retry_available_at);
      setPhase((prev) => (prev.kind === 'loading' || prev.kind === 'error' ? { kind: 'intro' } : prev));
    } else {
      setPhase((prev) => (prev.kind === 'loading' || prev.kind === 'error' ? { kind: 'error', message: result.message } : prev));
    }
  }, [courseId]);

  useEffect(() => {
    loadCourse().catch(() => {});
  }, [loadCourse]);

  const cooldownMs = useCountdownMs(retryAt);
  const expiresAt = phase.kind === 'answering' ? phase.attempt.expires_at : null;
  const timeLeftMs = useCountdownMs(expiresAt);

  // ---------- เริ่ม ----------
  const start = async () => {
    if (startingRef.current) return;
    startingRef.current = true;
    setStarting(true);
    setIntroError(null);
    try {
      const res = await startLmsQuiz(courseId);
      if (!mountedRef.current) return;
      if (res.success) {
        if (res.data.questions.length === 0 || res.data.attempt_id <= 0) {
          setIntroError('แบบทดสอบนี้ยังไม่มีคำถาม ลองใหม่ภายหลังนะ');
          return;
        }
        leavesRef.current = { leaves: 0, away_seconds: 0, leftAt: 0 };
        setAnswers({});
        setIndex(0);
        setInlineError(null);
        setPhase({ kind: 'answering', attempt: res.data });
        return;
      }
      if (res.code === 'QUIZ_COOLDOWN') {
        const at = cooldownFromFailure(res);
        if (at) setRetryAt(at);
        setIntroError(res.message || thaiMessageForCode('QUIZ_COOLDOWN'));
      } else if (res.code === 'QUIZ_LOCKED') {
        setCourse((c) => (c ? { ...c, quiz_unlocked: false } : c));
        setIntroError(res.message || thaiMessageForCode('QUIZ_LOCKED'));
      } else {
        setIntroError(res.message);
      }
      resultHaptic('warning');
    } finally {
      startingRef.current = false;
      if (mountedRef.current) setStarting(false);
    }
  };

  // ---------- ตอบ ----------
  const choose = (question: LmsQuizStart['questions'][number], choice: number) => {
    setAnswers((prev) => toggleAnswer(prev, question, choice));
    setInlineError(null);
  };

  const goNext = () => {
    if (phase.kind !== 'answering') return;
    const q = phase.attempt.questions[index];
    if (!isQuestionAnswered(q, answers[q.id])) {
      setInlineError('เลือกคำตอบก่อนไปข้อถัดไปนะ');
      resultHaptic('warning');
      return;
    }
    setInlineError(null);
    setIndex((i) => Math.min(i + 1, phase.attempt.questions.length - 1));
  };

  const goPrev = () => {
    setInlineError(null);
    setIndex((i) => Math.max(0, i - 1));
  };

  const doSubmit = async (attempt: LmsQuizStart) => {
    if (submittingRef.current) return;
    submittingRef.current = true;
    setSubmitting(true);
    setInlineError(null);
    try {
      // ข้อหลายคำตอบส่งเป็น array · ข้อเดียว/ถูกผิดส่งเป็นตัวเลข (เหมือนเดิม)
      const res = await submitLmsQuiz(attempt.attempt_id, buildAnswersPayload(attempt.questions, answers), {
        leaves: leavesRef.current.leaves,
        away_seconds: leavesRef.current.away_seconds,
      });
      if (!mountedRef.current) return;
      if (res.success) {
        inProgressRef.current = false;
        invalidateClassroomCourses();
        setRetryAt(res.data.retry_available_at);
        setPhase({ kind: 'result', attempt, answers, result: res.data });
        resultHaptic(res.data.passed ? 'success' : 'warning');
        if (res.data.passed) {
          // ตรา "ผ่านการอบรม" ในโปรไฟล์ (training_badges) มาจาก /me — ดึงใหม่ให้ขึ้นทุกจุดทันที
          useAuthStore.getState().refreshUser().catch(() => {});
        }
        return;
      }
      if (res.code === 'ATTEMPT_EXPIRED') {
        inProgressRef.current = false;
        setPhase({ kind: 'expired' });
        return;
      }
      if (res.code === 'ATTEMPT_SUBMITTED' || res.code === 'ATTEMPT_NOT_FOUND') {
        // ส่งไปแล้ว (เช่น รอบก่อนเน็ตหลุดแต่ server ได้รับ / ส่งจากอีกเครื่อง) หรือรอบนี้ไม่มีแล้ว
        // → กลับหน้าแนะนำ แล้วโหลดผลสอบล่าสุด/เวลารอสอบใหม่จาก server
        inProgressRef.current = false;
        invalidateClassroomCourses();
        setIntroError(res.message || thaiMessageForCode(res.code));
        setPhase({ kind: 'loading' });
        loadCourse().catch(() => {});
        useAuthStore.getState().refreshUser().catch(() => {});
        return;
      }
      // เน็ตหลุด/ระบบขัดข้อง → คงคำตอบไว้ กดส่งใหม่ได้
      setInlineError(res.message);
      resultHaptic('error');
    } finally {
      submittingRef.current = false;
      if (mountedRef.current) setSubmitting(false);
    }
  };

  const submit = () => {
    if (phase.kind !== 'answering' || submittingRef.current) return;
    const check = checkAllAnswered(phase.attempt.questions, answers);
    if (!check.ok) {
      if (check.firstMissingIndex >= 0) setIndex(check.firstMissingIndex);
      setInlineError(missingAnswersMessage(check.missingNumbers));
      resultHaptic('warning');
      return;
    }
    const attempt = phase.attempt;
    Alert.alert('ส่งคำตอบ?', 'ส่งแล้วแก้ไขคำตอบไม่ได้', [
      { text: 'ตรวจอีกรอบ', style: 'cancel' },
      { text: 'ส่งคำตอบ', onPress: () => doSubmit(attempt) },
    ]);
  };

  // =====================================================
  // หน้าจอตามขั้น
  // =====================================================

  const roleName = course?.role ? TRAINING_ROLE_NAME[course.role] : null;
  const isGeneral = course?.kind === 'general';
  const title = roleName && !isGeneral ? `แบบทดสอบ${roleName}` : 'แบบทดสอบ';
  const openCertificates = () => router.push('/classroom/certificates' as never);

  if (phase.kind === 'loading') {
    return (
      <Screen title={title}>
        <View accessibilityLabel="กำลังโหลดแบบทดสอบ">
          <SkeletonCard lines={4} withTile />
        </View>
      </Screen>
    );
  }

  if (phase.kind === 'error') {
    return (
      <Screen title={title} scroll={false}>
        <EmptyState variant="error" message={phase.message} onAction={loadCourse} secondaryActionLabel="กลับ" onSecondaryAction={() => router.back()} />
      </Screen>
    );
  }

  if (phase.kind === 'expired') {
    return (
      <Screen title={title} scroll={false}>
        <EmptyState
          icon="timer"
          title="หมดเวลาทำแบบทดสอบรอบนี้"
          message={thaiMessageForCode('ATTEMPT_EXPIRED')}
          actionLabel="เริ่มรอบใหม่"
          onAction={async () => {
            setPhase({ kind: 'intro' });
            await loadCourse();
          }}
          secondaryActionLabel="กลับไปหน้าหลักสูตร"
          onSecondaryAction={() => router.back()}
        />
      </Screen>
    );
  }

  // ---------- ผลสอบ ----------
  if (phase.kind === 'result') {
    const { result, attempt } = phase;
    const cert = result.certification;
    const awarded = cert?.points_awarded ?? 0;
    const wrong = result.results.filter((r) => !r.correct);
    const questionById = new Map(attempt.questions.map((q) => [q.id, q]));
    const passScore = result.pass_score || course?.pass_score || 0;
    const certificate = result.certificate;

    return (
      <Screen title={title} subtitle="ผลแบบทดสอบ">
        {result.passed && !isGeneral ? (
          <Animated.View entering={FadeInDown.springify().damping(16)}>
            <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.celebrate}>
              <Animated.View entering={ZoomIn.delay(150).springify().damping(10)}>
                <TrainingSeal size={104} label={roleName ? `ผ่านการอบรม${roleName}` : 'ผ่านการอบรม'} />
              </Animated.View>
              <Text style={[typography.serif, styles.centerText, styles.gapTop, { color: colors.goldLight }]}>ยินดีด้วย ผ่านการอบรมแล้ว</Text>
              <Text style={[typography.bodySm, styles.centerText, { color: colors.onHeaderMuted }]}>
                ตอบถูก {result.score} จาก {result.total} ข้อ · ตรา "ผ่านการอบรม" จะแสดงข้างตรายืนยันตัวตนของคุณ
              </Text>
              {awarded > 0 ? (
                <View style={[styles.pointsBig, { backgroundColor: colors.headerGlass, borderColor: colors.gold }]}>
                  <Icon name="star" size={18} color={colors.goldLight} weight="fill" />
                  <Text style={[typography.h3, { color: colors.goldLight }]}>{pointsLabel(awarded)}</Text>
                </View>
              ) : (
                <View style={[styles.pointsBig, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}>
                  <Icon name="seal-check" size={18} color={colors.goldLight} weight="fill" />
                  <Text style={[typography.bodyStrong, { color: colors.onHeader }]}>ต่ออายุตราเรียบร้อย</Text>
                </View>
              )}
            </LinearGradient>
          </Animated.View>
        ) : result.passed ? (
          <Animated.View entering={FadeInDown.springify().damping(16)}>
            <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.celebrate}>
              <Animated.View
                entering={ZoomIn.delay(150).springify().damping(10)}
                style={[styles.certBadge, { backgroundColor: colors.headerGlass, borderColor: colors.gold }]}
              >
                <Icon name="certificate" size={56} color={colors.goldLight} />
              </Animated.View>
              <Text style={[typography.serif, styles.centerText, styles.gapTop, { color: colors.goldLight }]}>ยินดีด้วย สอบผ่านแล้ว</Text>
              <Text style={[typography.bodySm, styles.centerText, { color: colors.onHeaderMuted }]}>
                ตอบถูก {result.score} จาก {result.total} ข้อ
                {certificate ? ' · ได้รับใบประกาศนียบัตรแล้ว' : ''}
              </Text>
              {!!certificate?.verify_url && (
                <Button3D
                  title="เปิดใบประกาศ"
                  icon="arrow-square-out"
                  size="sm"
                  variant="primary"
                  onPress={() => {
                    if (certificate.verify_url) Linking.openURL(certificate.verify_url).catch(() => {});
                  }}
                  style={styles.gapTop}
                />
              )}
            </LinearGradient>
          </Animated.View>
        ) : (
          <Card3D padding={spacing.xl}>
            <View style={styles.center}>
              <View style={[styles.failIcon, { backgroundColor: colors.warningSoft }]}>
                <Icon name="exam" size={34} color={colors.warning} />
              </View>
              <Text style={[typography.h1, styles.gapTop, { color: colors.textStrong }]}>
                {result.score}/{result.total}
              </Text>
              <Pill label="ยังไม่ผ่าน" tone="warning" style={{ alignSelf: 'center' }} />
              <Text style={[typography.bodySm, styles.centerText, styles.gapTop, { color: colors.textMuted }]}>
                ต้องตอบถูกอย่างน้อย {passScore} ข้อ ดูเรื่องที่ต้องทบทวนด้านล่าง กลับไปอ่านบทเรียนแล้วลองใหม่ได้เลย
              </Text>
              {cooldownMs > 0 && (
                <Text style={[typography.bodyStrong, styles.gapTop, { color: colors.warning }]} accessibilityLiveRegion="polite">
                  ทำใหม่ได้ในอีก {formatCountdown(cooldownMs)}
                </Text>
              )}
            </View>
            <View style={styles.actions}>
              <Button3D title="ทบทวนบทเรียน" icon="play-circle" variant="secondary" onPress={() => router.back()} style={styles.flex} />
              <Button3D
                title={cooldownMs > 0 ? `รอ ${formatCountdown(cooldownMs)}` : 'ทำใหม่'}
                icon="arrows-clockwise"
                disabled={cooldownMs > 0}
                onPress={() => {
                  setIntroError(null);
                  setPhase({ kind: 'intro' });
                }}
                style={styles.flex}
              />
            </View>
          </Card3D>
        )}

        {/* XP / ตราใหม่ / ใบประกาศ (server รุ่นเก่าไม่ส่ง = ไม่แสดง) */}
        {result.passed && (
          <RewardBanner
            xp={result.xp_awarded}
            badges={result.badges}
            courseCompleted={result.course_completed}
            hasCertificate={!!certificate}
            onOpenCertificates={openCertificates}
            style={styles.block}
          />
        )}

        {/* ข้อที่ผิด + บทที่ต้องทบทวน */}
        {wrong.length > 0 && (
          <>
            <Text style={[typography.h2, styles.sectionTitle, { color: colors.textStrong }]}>ข้อที่ต้องทบทวน ({wrong.length} ข้อ)</Text>
            {wrong.map((r, wi) => {
              const q = questionById.get(r.question_id);
              const qNo = attempt.questions.findIndex((x) => x.id === r.question_id) + 1;
              // server รุ่นเก่าไม่ส่งคำตอบที่เลือกกลับมา → ใช้คำตอบในเครื่อง
              const mine = phase.answers[r.question_id];
              const item =
                r.chosen_indexes.length > 0 || mine === undefined
                  ? r
                  : { ...r, chosen_indexes: (Array.isArray(mine) ? mine : [mine]).slice().sort((a, b) => a - b) };
              return (
                <ResultReviewCard
                  key={r.question_id}
                  number={qNo > 0 ? qNo : wi + 1}
                  item={q && !item.question ? { ...item, type: q.type } : item}
                  fallbackQuestion={q?.question}
                  fallbackChoices={q?.choices}
                />
              );
            })}
          </>
        )}

        <Button3D
          title="กลับไปหน้าหลักสูตร"
          icon="arrow-left"
          variant={result.passed ? 'primary' : 'ghost'}
          size={result.passed ? 'lg' : 'md'}
          fullWidth
          onPress={() => router.back()}
          style={styles.sectionTitle}
        />
      </Screen>
    );
  }

  // ---------- หน้าแนะนำ ----------
  if (phase.kind === 'intro' || !course) {
    const unlocked = !!course?.quiz_unlocked;
    const cooling = cooldownMs > 0;
    const points = pointsLabel(course?.points_reward ?? 0);
    return (
      <Screen title={title} subtitle={course?.title}>
        <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.introHero}>
          {/* ยังล็อก = ตราจาง (ยังไม่ถึงขั้นสอบ) */}
          <View style={!unlocked ? styles.dimmed : undefined}>
            {isGeneral ? (
              <View style={[styles.certBadgeSm, { backgroundColor: colors.headerGlass, borderColor: colors.gold }]}>
                <Icon name="certificate" size={34} color={colors.goldLight} />
              </View>
            ) : (
              <TrainingSeal size={64} />
            )}
          </View>
          <Text style={[typography.serifSm, styles.centerText, styles.gapTop, { color: colors.onHeader }]}>
            {isGeneral ? 'แบบทดสอบท้ายหลักสูตร ทำให้ผ่านเพื่อจบหลักสูตร' : 'ทำแบบทดสอบให้ผ่าน รับตรา "ผ่านการอบรม"'}
          </Text>
          {!!points && (
            <View style={[styles.pointsTag, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}>
              <Icon name="star" size={13} color={colors.goldLight} weight="fill" />
              <Text style={[typography.caption, { color: colors.goldLight }]}>{points}</Text>
            </View>
          )}
        </LinearGradient>

        <Card3D padding={spacing.lg} style={styles.block}>
          {[
            { icon: 'exam' as const, text: `มีทั้งหมด ${course?.question_count ?? 0} ข้อ ตอบถูก ${course?.pass_score ?? 0} ข้อขึ้นไปถือว่าผ่าน` },
            { icon: 'hand-tap' as const, text: 'ตอบทีละข้อ ต้องเลือกคำตอบก่อนไปข้อถัดไป ย้อนกลับไปแก้ได้ก่อนส่ง · บางข้อเลือกได้หลายคำตอบ' },
            { icon: 'timer' as const, text: 'ถ้ายังไม่ผ่าน รอสักครู่แล้วทำใหม่ได้ ไม่จำกัดจำนวนครั้ง' },
          ].map((row) => (
            <View key={row.icon} style={styles.ruleRow}>
              <View style={[styles.ruleIcon, { backgroundColor: colors.navySoft }]}>
                <Icon name={row.icon} size={18} color={colors.navy} />
              </View>
              <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{row.text}</Text>
            </View>
          ))}
        </Card3D>

        {!unlocked && (
          <View style={[styles.notice, { backgroundColor: colors.warningSoft }]}>
            <Icon name="lock" size={16} color={colors.warning} weight="fill" />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
              {isGeneral ? 'เรียนให้ครบทุกบทก่อน แล้วค่อยทำแบบทดสอบนะ' : thaiMessageForCode('QUIZ_LOCKED')}
            </Text>
          </View>
        )}
        {cooling && (
          <View style={[styles.notice, { backgroundColor: colors.warningSoft }]} accessibilityLiveRegion="polite">
            <Icon name="timer" size={16} color={colors.warning} />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>ทำแบบทดสอบใหม่ได้ในอีก {formatCountdown(cooldownMs)}</Text>
          </View>
        )}
        {!!introError && !cooling && (
          <View style={[styles.notice, { backgroundColor: colors.dangerSoft }]} accessibilityLiveRegion="polite">
            <Icon name="warning-circle" size={16} color={colors.danger} weight="fill" />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{introError}</Text>
          </View>
        )}

        {unlocked ? (
          <Button3D
            title={cooling ? `รออีก ${formatCountdown(cooldownMs)}` : 'เริ่มทำแบบทดสอบ'}
            icon="exam"
            size="lg"
            fullWidth
            loading={starting}
            loadingText="กำลังเตรียมคำถาม..."
            disabled={cooling || starting}
            onPress={start}
            style={styles.block}
          />
        ) : (
          <Button3D title="กลับไปดูบทเรียน" icon="play-circle" variant="navy" size="lg" fullWidth onPress={() => router.back()} style={styles.block} />
        )}
      </Screen>
    );
  }

  // ---------- ตอบคำถาม ----------
  const questions = phase.attempt.questions;
  const q = questions[Math.min(index, questions.length - 1)];
  const isLast = index >= questions.length - 1;
  const answered = answeredQuestionCount(questions, answers);
  const progressPct = (answered / questions.length) * 100;

  return (
    <Screen title={title} subtitle={`ข้อ ${index + 1} จาก ${questions.length}`}>
      <View style={styles.answerHead}>
        <Text style={[typography.caption, { color: colors.textMuted }]}>
          ตอบแล้ว {answered}/{questions.length} ข้อ
        </Text>
        {!!expiresAt && (
          <View style={styles.inline}>
            <Icon name="timer" size={14} color={timeLeftMs < 60_000 ? colors.danger : colors.textMuted} />
            <Text style={[typography.caption, { color: timeLeftMs < 60_000 ? colors.danger : colors.textMuted }]}>
              {timeLeftMs > 0 ? `เหลือเวลา ${formatCountdown(timeLeftMs)}` : 'หมดเวลาแล้ว'}
            </Text>
          </View>
        )}
      </View>
      <ProgressBar pct={progressPct} height={6} accessibilityLabel={`ตอบแล้ว ${answered} จาก ${questions.length} ข้อ`} />

      {/* จุดบอกข้อ (แตะเพื่อกระโดดไปข้อนั้น) */}
      <View style={styles.dots}>
        {questions.map((item, i) => {
          const done = isQuestionAnswered(item, answers[item.id]);
          const current = i === index;
          return (
            <Pressable
              key={item.id}
              onPress={() => {
                setInlineError(null);
                setIndex(i);
              }}
              hitSlop={4}
              accessibilityRole="button"
              accessibilityLabel={`ข้อ ${i + 1}${done ? ' ตอบแล้ว' : ' ยังไม่ตอบ'}`}
              style={[
                styles.dot,
                {
                  backgroundColor: done ? colors.gold : colors.inset,
                  borderColor: current ? colors.navy : 'transparent',
                },
              ]}
            >
              <Text style={[styles.dotText, { color: done ? colors.textOnGold : colors.textMuted }]}>{i + 1}</Text>
            </Pressable>
          );
        })}
      </View>

      <Animated.View key={q.id} entering={FadeInDown.duration(220)}>
        <Card3D padding={spacing.lg} style={styles.block}>
          <Text style={[typography.overline, { color: colors.goldDeep }]}>ข้อ {index + 1}</Text>
          <Text style={[typography.h3, styles.question, { color: colors.textStrong }]}>{q.question}</Text>
          <ChoiceList question={q} value={answers[q.id]} onPick={(ci) => choose(q, ci)} disabled={submitting} />
          {!!inlineError && (
            <View style={[styles.inlineError, { backgroundColor: colors.dangerSoft }]} accessibilityLiveRegion="assertive">
              <Icon name="warning-circle" size={16} color={colors.danger} weight="fill" />
              <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>{inlineError}</Text>
            </View>
          )}
        </Card3D>
      </Animated.View>

      <View style={styles.actions}>
        <Button3D title="ข้อก่อนหน้า" icon="arrow-left" variant="secondary" disabled={index === 0 || submitting} onPress={goPrev} style={styles.flex} />
        {isLast ? (
          <Button3D
            title="ส่งคำตอบ"
            icon="paper-plane-tilt"
            loading={submitting}
            loadingText="กำลังส่ง..."
            disabled={submitting}
            onPress={submit}
            style={styles.flex}
          />
        ) : (
          <Button3D title="ข้อถัดไป" iconRight="arrow-right" onPress={goNext} style={styles.flex} />
        )}
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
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
  block: {
    marginTop: spacing.lg,
  },
  inline: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  dimmed: {
    opacity: 0.5,
  },
  introHero: {
    alignItems: 'center',
    borderRadius: radii.xl,
    padding: spacing.xl,
  },
  pointsTag: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: spacing.md,
    paddingHorizontal: spacing.md,
    paddingVertical: 4,
    borderRadius: radii.pill,
    borderWidth: 1,
  },
  ruleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.sm,
  },
  ruleIcon: {
    width: 36,
    height: 36,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  notice: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    padding: spacing.md,
    borderRadius: radii.md,
    marginTop: spacing.md,
  },
  answerHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: spacing.xs + 2,
  },
  dots: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 6,
    marginTop: spacing.md,
  },
  dot: {
    width: 30,
    height: 30,
    borderRadius: 15,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  dotText: {
    fontSize: 12,
    lineHeight: 16,
    fontWeight: '700',
  },
  question: {
    marginTop: spacing.xs,
    marginBottom: spacing.md,
  },
  inlineError: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
    padding: spacing.sm + 2,
    borderRadius: radii.md,
  },
  actions: {
    flexDirection: 'row',
    gap: spacing.md,
    marginTop: spacing.lg,
  },
  certBadge: {
    width: 104,
    height: 104,
    borderRadius: 52,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  certBadgeSm: {
    width: 64,
    height: 64,
    borderRadius: 32,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  celebrate: {
    alignItems: 'center',
    borderRadius: radii.xl,
    padding: spacing.xl,
  },
  pointsBig: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.lg,
    paddingHorizontal: spacing.lg,
    paddingVertical: spacing.sm,
    borderRadius: radii.pill,
    borderWidth: 1.5,
  },
  failIcon: {
    width: 68,
    height: 68,
    borderRadius: 34,
    alignItems: 'center',
    justifyContent: 'center',
  },
  sectionTitle: {
    marginTop: spacing.xxl,
    marginBottom: spacing.sm,
  },
});
