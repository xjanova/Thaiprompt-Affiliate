/**
 * ห้องเรียน (หน้าแรก) — หลักสูตรอบรมตามบทบาท: ร้านค้า · ไรเดอร์ · ผู้ซื้อ
 *
 * - การอบรมไม่บังคับ (เปิดร้าน/เป็นไรเดอร์/สั่งของได้ทันที) — ผ่านแล้วได้ตรา "ผ่านการอบรม" ข้างตรายืนยันตัวตน
 *   + คะแนนความประพฤติ (points_reward จาก server)
 * - แสดงครบทั้ง 3 หลักสูตร · บทบาทของผู้ใช้ (ร้าน/ไรเดอร์ จากโปรไฟล์ + ตรวจเงียบๆ) ขึ้นก่อนพร้อมขอบทอง
 * - server ยังไม่มีห้องเรียน (404) → "ห้องเรียนยังไม่เปิดให้บริการ" · เน็ตหลุด → ลองใหม่
 * - โหลดครั้งแรกใช้โครงร่าง (ไม่หมุนเต็มจอ) · ดึงลงเพื่อรีเฟรช = โหลดใหม่จาก server
 *
 * (2026-12-20) หลักสูตรครบชุด:
 * - การ์ดเลเวล/XP/ตรา/ใบประกาศ/วันต่อเนื่อง (GET /classroom/my) + ลิงก์ไปหน้าตราและหน้าใบประกาศ
 * - (2027-01-01) แถวชื่อบนใบประกาศในการ์ดเลเวล กดแก้เองได้ (POST /classroom/certificate-name)
 * - "คอร์สของฉัน" (คอร์สที่ลงทะเบียน · ปุ่มเรียนต่อ)
 * - หลักสูตรทั่วไป (GET /classroom/catalog) กรองตามหมวด + ค้นหา
 * - server รุ่นเก่าที่ยังไม่มีเส้นใหม่ (404) → ซ่อนส่วนใหม่เงียบๆ ส่วนอบรมตามบทบาทใช้ได้ตามเดิม
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { router, useFocusEffect } from 'expo-router';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, Chip, EmptyState, Icon, Screen, SectionHeader } from '@/components/ui';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { TrainingSeal, VerifiedSeal } from '@/components/badges/TrustSeals';
import { TRAINING_ROLES, parseTrainingRole, type TrainingRole } from '@/components/badges/trainingBadge';
import { CourseCard } from '@/components/classroom/ClassroomKit';
import { GuideCard } from '@/components/classroom/GuideKit';
import { getGuides, guideProgressPct, loadGuideProgress, type GuideSummary } from '@/components/classroom/guideApi';
import { loadClassroomCourses, peekClassroomCourses } from '@/components/classroom/classroomCache';
import { audienceIconName, categoryIconName, lessonHref, orderCourses } from '@/components/classroom/classroomLogic';
import { LevelSummaryCard, LmsCourseCard, MyCourseRow } from '@/components/classroom/LmsKit';
import { CertificateNameSheet } from '@/components/classroom/CertificateNameSheet';
import { getLmsCatalog, getLmsMy, type LmsCatalog, type LmsCourseSummary, type LmsMy } from '@/components/classroom/lmsApi';
import { ClassroomFeatureCard } from '@/components/classroom/ClassroomFeatureCard';
import { TourTarget, useEveTour } from '@/components/eve/tour/EveTour';
import {
  CLASSROOM_NAME,
  FIRST_COURSE_TARGET,
  firstCourseTour,
  getClassroomStart,
  markClassroomEntered,
  type ClassroomStartPlan,
} from '@/services/api/classroomStartApi';
import { useAuthStore } from '@/stores/authStore';
import { useEkycStore } from '@/stores/ekycStore';
import { checkIsSeller } from '@/services/api/merchantApi';
import { getRiderStatus } from '@/services/api/riderApi';
import type { ClassroomCourse } from '@/services/api/classroomApi';
import { useTheme, radii, spacing, typography } from '@/theme';

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; courses: ClassroomCourse[] }
  | { kind: 'unavailable' }
  | { kind: 'error'; message: string };

/** ส่วนใหม่ของห้องเรียน: unavailable = server รุ่นเก่ายังไม่มี (ซ่อน) */
type ExtraState<T> = { kind: 'loading' } | { kind: 'ready'; data: T } | { kind: 'unavailable' } | { kind: 'error'; message: string };

/** หน่วงค้นหา (มิลลิวินาที) — พิมพ์ต่อเนื่องไม่ยิง API ทุกตัวอักษร */
const SEARCH_DEBOUNCE_MS = 400;

export default function ClassroomHomeScreen() {
  const { colors, gradients } = useTheme();
  const user = useAuthStore((s) => s.user);
  const userId = user?.id ?? 0;
  const ekycVerified = !!useEkycStore((s) => s.status?.verified);
  const kycVerified = ekycVerified || !!user?.verified;

  const [state, setState] = useState<LoadState>(() => {
    const cached = userId ? peekClassroomCourses(userId) : null;
    return cached ? { kind: 'ready', courses: cached } : { kind: 'loading' };
  });
  const [refreshing, setRefreshing] = useState(false);
  const [extraRoles, setExtraRoles] = useState<TrainingRole[]>([]);
  // หลักสูตรครบชุด
  const [my, setMy] = useState<ExtraState<LmsMy>>({ kind: 'loading' });
  const [namingCertificate, setNamingCertificate] = useState(false);
  const [catalog, setCatalog] = useState<ExtraState<LmsCatalog>>({ kind: 'loading' });
  const [category, setCategory] = useState<string | null>(null);
  // (2026-12-20) หลักสูตรแยกกลุ่ม ร้านค้า / ไรเดอร์ / ผู้ซื้อ / พาร์ทเนอร์
  const [audience, setAudience] = useState<string | null>(null);
  const [query, setQuery] = useState('');
  const [debouncedQuery, setDebouncedQuery] = useState('');
  const catalogSeqRef = useRef(0);
  const mountedRef = useRef(true);
  /** เข้าครั้งแรก → น้อง Eve ชี้คอร์สแรกที่ตรงกับประเภทที่สมัครมา */
  const [firstPlan, setFirstPlan] = useState<ClassroomStartPlan | null>(null);
  const startTour = useEveTour()?.startTour;
  // 📖 คู่มือใช้งานทีละขั้น (อ่านอย่างเดียว) — ว่าง/server รุ่นเก่า = ซ่อนทั้งส่วน
  const [guides, setGuides] = useState<GuideSummary[]>([]);
  const [guideProgress, setGuideProgress] = useState<Record<string, number>>({});

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(
    async (force: boolean) => {
      if (!userId) return;
      const result = await loadClassroomCourses(userId, { force });
      if (!mountedRef.current) return;
      if (result.success) {
        setState({ kind: 'ready', courses: result.data });
      } else if (result.status === 404) {
        setState({ kind: 'unavailable' });
      } else {
        // มีข้อมูลเดิมอยู่แล้ว → คงไว้ ไม่ล้างหน้าจอ (รีเฟรชไม่สำเร็จเฉยๆ)
        setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: result.message }));
      }
    },
    [userId]
  );

  const loadMy = useCallback(async () => {
    const res = await getLmsMy();
    if (!mountedRef.current) return;
    if (res.success) setMy({ kind: 'ready', data: res.data });
    else if (res.status === 404) setMy({ kind: 'unavailable' });
    else setMy((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
  }, []);

  const loadGuides = useCallback(async () => {
    const res = await getGuides();
    if (!mountedRef.current || !res.success) return;
    setGuides(res.data);
    const entries = await Promise.all(
      res.data.map(async (g) => {
        const done = await loadGuideProgress(g.slug);
        return [g.slug, guideProgressPct(g.chapters.map((c) => c.slug), done)] as const;
      })
    );
    if (mountedRef.current) setGuideProgress(Object.fromEntries(entries));
  }, []);

  const loadCatalog = useCallback(async () => {
    const seq = ++catalogSeqRef.current;
    const res = await getLmsCatalog({ audience, category, q: debouncedQuery });
    // ผลของคำค้นเก่าที่ตอบช้ากว่า = ทิ้ง
    if (!mountedRef.current || seq !== catalogSeqRef.current) return;
    if (res.success) setCatalog({ kind: 'ready', data: res.data });
    else if (res.status === 404) setCatalog({ kind: 'unavailable' });
    else setCatalog((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
  }, [audience, category, debouncedQuery]);

  useFocusEffect(
    useCallback(() => {
      load(false).catch(() => {});
      loadMy().catch(() => {});
      loadGuides().catch(() => {});
    }, [load, loadMy, loadGuides])
  );

  // เข้าห้องเรียนครั้งแรก: ถามก่อนว่าเริ่มคอร์สไหน แล้วค่อยบันทึกว่าเข้าแล้ว
  useFocusEffect(
    useCallback(() => {
      if (!userId) return undefined;
      let alive = true;
      getClassroomStart(userId)
        .then((plan) => {
          if (alive && plan.needed && plan.course) setFirstPlan(plan);
          return markClassroomEntered(userId);
        })
        .catch(() => undefined);
      return () => {
        alive = false;
        setFirstPlan(null);
      };
    }, [userId])
  );

  // การ์ดคอร์สแรกขึ้นจอแล้วค่อยเริ่มชี้
  useEffect(() => {
    if (firstPlan?.lock) startTour?.(firstCourseTour(firstPlan)).catch(() => undefined);
  }, [firstPlan, startTour]);

  // แคตตาล็อก: โหลดเมื่อเปิดหน้า และเมื่อเปลี่ยนหมวด/คำค้น
  useFocusEffect(
    useCallback(() => {
      loadCatalog().catch(() => {});
    }, [loadCatalog])
  );

  useEffect(() => {
    const t = setTimeout(() => setDebouncedQuery(query.trim()), SEARCH_DEBOUNCE_MS);
    return () => clearTimeout(t);
  }, [query]);

  // บทบาทของผู้ใช้: role ในโปรไฟล์ก่อน แล้วตรวจเงียบๆ ว่ามีร้าน/เป็นไรเดอร์ (ผิดพลาด = ไม่เป็นไร แค่ไม่จัดลำดับ)
  useEffect(() => {
    if (!userId) return;
    let alive = true;
    Promise.all([
      checkIsSeller(userId).catch(() => false),
      getRiderStatus()
        .then((r) => (r.success ? !!r.data.is_rider : false))
        .catch(() => false),
    ]).then(([seller, rider]) => {
      if (!alive) return;
      const roles: TrainingRole[] = [];
      if (seller) roles.push('seller');
      if (rider) roles.push('rider');
      setExtraRoles(roles);
    });
    return () => {
      alive = false;
    };
  }, [userId]);

  const myRoles = useMemo<TrainingRole[]>(() => {
    const set = new Set<TrainingRole>(extraRoles);
    const fromProfile = parseTrainingRole(user?.role);
    if (fromProfile && fromProfile !== 'buyer') set.add(fromProfile);
    return TRAINING_ROLES.filter((r) => set.has(r));
  }, [extraRoles, user?.role]);

  const onRefresh = async () => {
    setRefreshing(true);
    try {
      await Promise.all([load(true), loadMy(), loadCatalog(), loadGuides()]);
    } finally {
      if (mountedRef.current) setRefreshing(false);
    }
  };

  const courses = state.kind === 'ready' ? orderCourses(state.courses, myRoles) : [];
  const certifiedCount = courses.filter((c) => c.certified && !c.needs_refresh).length;

  const renderBody = () => {
    // ยังไม่ได้เข้าสู่ระบบ = ไม่ได้โหลดอะไร (เดิมค้างที่โครงโหลดตลอด)
    if (!userId) {
      return (
        <EmptyState
          compact
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูหลักสูตรและเก็บความคืบหน้า"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login' as never)}
        />
      );
    }
    switch (state.kind) {
      case 'loading':
        return (
          <View accessibilityLabel="กำลังโหลดหลักสูตร">
            <SkeletonCard lines={3} withTile style={styles.skeleton} />
            <SkeletonCard lines={3} withTile style={styles.skeleton} />
            <SkeletonCard lines={3} withTile style={styles.skeleton} />
          </View>
        );
      case 'unavailable':
        return (
          <EmptyState
            compact
            icon="graduation-cap"
            title="ห้องเรียนเศรษฐียังไม่เปิดให้บริการ"
            message="ทีมงานกำลังเตรียมหลักสูตร เปิดเมื่อไหร่จะแจ้งให้ทราบนะ"
          />
        );
      case 'error':
        return <EmptyState compact variant="error" message={state.message} onAction={() => load(true)} />;
      case 'ready':
        if (courses.length === 0) {
          return (
            <EmptyState
              compact
              icon="graduation-cap"
              title="ยังไม่มีหลักสูตรเปิดสอน"
              message="เมื่อมีหลักสูตรใหม่ จะแสดงที่นี่"
              onAction={() => load(true)}
            />
          );
        }
        return courses.map((course) => (
          <CourseCard
            key={course.id}
            course={course}
            mine={!!course.role && myRoles.includes(course.role)}
            onPress={() => router.push(`/classroom/${course.id}` as never)}
          />
        ));
      default:
        return null;
    }
  };

  const openCourse = (course: { id: number }) => router.push(`/classroom/${course.id}` as never);
  const resumeCourse = (course: LmsCourseSummary) =>
    course.resume_lesson_id ? router.push(lessonHref(course.resume_lesson_id, course.id) as never) : openCourse(course);
  const openAchievements = () => router.push('/classroom/achievements' as never);
  const openCertificates = () => router.push('/classroom/certificates' as never);

  const myCourses = my.kind === 'ready' ? my.data.courses : [];
  const filtering = !!audience || !!category || debouncedQuery.length > 0;
  // ไม่มีหลักสูตรทั่วไปเลย (และไม่ได้กรองอยู่) = ซ่อนทั้งส่วน
  const showCatalog =
    catalog.kind === 'loading' ||
    catalog.kind === 'error' ||
    (catalog.kind === 'ready' && (filtering || catalog.data.courses.length > 0 || catalog.data.categories.length > 0));

  const renderCatalog = () => {
    if (catalog.kind === 'loading') {
      return (
        <View accessibilityLabel="กำลังโหลดหลักสูตรทั่วไป">
          <SkeletonCard lines={3} withTile style={styles.skeleton} />
          <SkeletonCard lines={3} withTile style={styles.skeleton} />
        </View>
      );
    }
    if (catalog.kind === 'error') {
      return <EmptyState compact variant="error" message={catalog.message} onAction={() => loadCatalog()} />;
    }
    if (catalog.kind !== 'ready') return null;
    if (catalog.data.courses.length === 0) {
      return (
        <EmptyState
          compact
          icon="magnifying-glass"
          title={filtering ? 'ไม่พบหลักสูตรที่ตรงกับที่ค้นหา' : 'ยังไม่มีหลักสูตรในหมวดนี้'}
          message={filtering ? 'ลองคำค้นอื่น หรือเลือกหมวด "ทั้งหมด"' : 'เมื่อมีหลักสูตรใหม่ จะแสดงที่นี่'}
          actionLabel={filtering ? 'ล้างตัวกรอง' : undefined}
          onAction={
            filtering
              ? () => {
                  setCategory(null);
                  setQuery('');
                  setDebouncedQuery('');
                }
              : undefined
          }
        />
      );
    }
    return catalog.data.courses.map((course) => <LmsCourseCard key={course.id} course={course} onPress={() => openCourse(course)} />);
  };

  return (
    <Screen title={CLASSROOM_NAME} subtitle="อบรมสั้นๆ รับตราความน่าเชื่อถือ" refreshing={refreshing} onRefresh={onRefresh}>
      {/* ---------- เข้าครั้งแรก: เริ่มที่คอร์สนี้ ---------- */}
      {!!firstPlan?.course && (
        <TourTarget id={FIRST_COURSE_TARGET} style={styles.firstCourse}>
          <ClassroomFeatureCard
            first
            title="เริ่มที่นี่"
            subtitle={firstPlan.course.title}
            onPress={() => router.push(`/classroom/${firstPlan.course?.id}` as never)}
          />
        </TourTarget>
      )}

      {/* ---------- เลเวล / XP / ตรา / ใบประกาศ ---------- */}
      {my.kind === 'ready' && (
        <>
          <LevelSummaryCard
            summary={my.data.summary}
            onPressAchievements={openAchievements}
            onPressCertificates={openCertificates}
            onPressName={() => setNamingCertificate(true)}
          />
          <CertificateNameSheet
            visible={namingCertificate}
            summary={my.data.summary}
            onClose={() => setNamingCertificate(false)}
            onSaved={(summary) => {
              setNamingCertificate(false);
              setMy((prev) => (prev.kind === 'ready' ? { kind: 'ready', data: { ...prev.data, summary } } : prev));
            }}
          />
          <View style={styles.linkRow}>
            <Button3D title="ตราและอันดับ" icon="medal" variant="secondary" size="sm" onPress={openAchievements} style={styles.flex} />
            <Button3D title="ใบประกาศของฉัน" icon="certificate" variant="secondary" size="sm" onPress={openCertificates} style={styles.flex} />
          </View>
        </>
      )}

      {/* ---------- คอร์สของฉัน ---------- */}
      {myCourses.length > 0 && (
        <>
          <SectionHeader title="คอร์สของฉัน" subtitle="เรียนต่อจากบทล่าสุดได้เลย" style={styles.section} />
          <MyCourseRow courses={myCourses} onOpen={openCourse} onResume={resumeCourse} />
        </>
      )}

      {my.kind === 'ready' && <View style={styles.section} />}
      {/* การ์ดน้ำเงินอธิบายตรา: ตรายืนยันตัวตน + ตราผ่านการอบรม วางคู่กัน */}
      <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.hero}>
        <View style={styles.heroSeals}>
          <VerifiedSeal size={38} />
          <TrainingSeal size={58} />
        </View>
        <Text style={[typography.serifSm, styles.heroTitle, { color: colors.onHeader }]}>
          ตรา "ผ่านการอบรม" คู่กับตรายืนยันตัวตน
        </Text>
        <Text style={[typography.bodySm, styles.heroText, { color: colors.onHeaderMuted }]}>
          ดูวิดีโอให้ครบทุกบท แล้วทำแบบทดสอบให้ผ่าน รับตราแสดงข้างชื่อคุณ พร้อมคะแนนความประพฤติ ไม่บังคับ เรียนเมื่อสะดวก
        </Text>
        {state.kind === 'ready' && courses.length > 0 && (
          <View style={[styles.heroStat, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}>
            <Text style={[typography.caption, { color: colors.goldLight }]}>
              ผ่านแล้ว {certifiedCount} จาก {courses.length} หลักสูตร
            </Text>
          </View>
        )}
        {!kycVerified && (
          <Text style={[typography.micro, styles.heroNote, { color: colors.onHeaderMuted }]}>
            ยืนยันตัวตนได้ที่ โปรไฟล์ › ยืนยันตัวตน
          </Text>
        )}
      </LinearGradient>

      <SectionHeader
        title="หลักสูตร"
        subtitle={myRoles.length > 0 ? 'หลักสูตรของบทบาทคุณอยู่ด้านบน' : 'เลือกหลักสูตรที่อยากเรียน'}
        style={styles.section}
      />
      {renderBody()}

      {/* ---------- คู่มือใช้งานทีละขั้น (จากหน้าจอจริง) ---------- */}
      {guides.length > 0 && (
        <>
          <SectionHeader title="คู่มือใช้งาน" subtitle="ทีละขั้น จากหน้าจอจริง ไม่ต้องสอบ อ่านทบทวนได้ทุกเมื่อ" style={styles.section} />
          {guides.map((guide, i) => (
            <View key={guide.slug}>
              {/* หัวหมวดขึ้นเมื่อเริ่มหมวดใหม่ (รายการเรียงตามหมวดมาจากเซิร์ฟเวอร์แล้ว) */}
              {guide.category_label !== '' && guide.category_label !== guides[i - 1]?.category_label && (
                <Text style={[typography.bodyStrong, styles.guideGroup, { color: colors.textStrong }]}>{guide.category_label}</Text>
              )}
              <GuideCard
                guide={guide}
                progressPct={guideProgress[guide.slug]}
                onPress={() => router.push(`/classroom/guide/${guide.slug}` as never)}
              />
            </View>
          ))}
        </>
      )}

      {/* ---------- หลักสูตรทั่วไป ---------- */}
      {showCatalog && (!!userId || catalog.kind === 'ready') && (
        <>
          <SectionHeader title="หลักสูตรทั้งหมด" subtitle="เรียนฟรี เก็บ XP รับตราและใบประกาศ" style={styles.section} />
          <View style={[styles.searchBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
            <Icon name="magnifying-glass" size={18} color={colors.textMuted} />
            <TextInput
              value={query}
              onChangeText={setQuery}
              placeholder="ค้นหาหลักสูตร"
              placeholderTextColor={colors.textFaint}
              returnKeyType="search"
              onSubmitEditing={() => setDebouncedQuery(query.trim())}
              maxLength={100}
              style={[typography.body, styles.searchInput, { color: colors.textStrong }]}
              accessibilityLabel="ค้นหาหลักสูตร"
            />
            {query.length > 0 && (
              <Pressable
                onPress={() => {
                  setQuery('');
                  setDebouncedQuery('');
                }}
                hitSlop={10}
                accessibilityRole="button"
                accessibilityLabel="ล้างคำค้น"
              >
                <Icon name="x-circle" size={18} color={colors.textFaint} weight="fill" />
              </Pressable>
            )}
          </View>
          {catalog.kind === 'ready' && catalog.data.audiences.length > 0 && (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips} style={styles.chipScroll}>
              <Chip label="ทุกกลุ่ม" selected={!audience} onPress={() => setAudience(null)} icon="users-three" />
              {catalog.data.audiences.map((aud) => (
                <Chip
                  key={aud.key}
                  label={aud.label}
                  icon={audienceIconName(aud.key)}
                  count={aud.course_count > 0 ? aud.course_count : undefined}
                  selected={audience === aud.key}
                  onPress={() => setAudience((prev) => (prev === aud.key ? null : aud.key))}
                />
              ))}
            </ScrollView>
          )}
          {!(catalog.kind === 'ready' && catalog.data.categories.length > 0) && <View style={styles.listGap} />}
          {catalog.kind === 'ready' && catalog.data.categories.length > 0 && (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips} style={styles.chipScroll}>
              <Chip label="ทั้งหมด" selected={!category} onPress={() => setCategory(null)} icon="squares-four" />
              {catalog.data.categories.map((cat) => (
                <Chip
                  key={cat.id}
                  label={cat.name}
                  icon={categoryIconName(cat.slug)}
                  count={cat.course_count > 0 ? cat.course_count : undefined}
                  selected={category === cat.slug}
                  onPress={() => setCategory((prev) => (prev === cat.slug ? null : cat.slug))}
                />
              ))}
            </ScrollView>
          )}
          {renderCatalog()}
        </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  firstCourse: { marginBottom: spacing.lg },
  hero: {
    borderRadius: radii.xl,
    padding: spacing.xl,
    alignItems: 'center',
  },
  heroSeals: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.sm,
  },
  heroTitle: {
    textAlign: 'center',
    marginTop: spacing.md,
  },
  heroText: {
    textAlign: 'center',
    marginTop: spacing.xs,
  },
  heroStat: {
    marginTop: spacing.md,
    paddingHorizontal: spacing.md,
    paddingVertical: 4,
    borderRadius: radii.pill,
    borderWidth: 1,
  },
  heroNote: {
    marginTop: spacing.sm,
    textAlign: 'center',
  },
  section: {
    marginTop: spacing.xxl,
    marginBottom: spacing.md,
  },
  skeleton: {
    marginBottom: spacing.md,
  },
  flex: {
    flex: 1,
  },
  linkRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  guideGroup: { marginTop: 14, marginBottom: 8 },
  searchBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 48,
    paddingHorizontal: spacing.md,
    borderRadius: 14,
    borderWidth: 1,
  },
  searchInput: {
    flex: 1,
    paddingVertical: spacing.sm,
  },
  chipScroll: {
    marginTop: spacing.md,
    marginBottom: spacing.md,
  },
  listGap: {
    height: spacing.md,
  },
  chips: {
    gap: spacing.sm,
    paddingRight: spacing.lg,
  },
});
