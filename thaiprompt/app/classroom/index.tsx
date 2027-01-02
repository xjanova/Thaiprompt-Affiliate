/**
 * ห้องเรียนเศรษฐี (หน้าแรก) — หมวดเดียวกับหน้าเว็บ (เจ้าของสั่ง 2027-01-03)
 *
 * ลำดับ: คอร์สแรก (เข้าครั้งแรก) · เลเวลและใบประกาศ · คอร์สของฉัน · ชั้นเรียน (ระดับ → กลุ่มอาชีพ) · คู่มือหน้าจอจริง
 * - ชั้นเรียนมาจาก GET /classroom/shelves ชุดเดียวกับเว็บ ค้นหาได้ทุกระดับพร้อมกัน
 * - build Play ไม่แสดงกลุ่มนักธุรกิจและผู้จัดการเขต (lmsApi ตัดให้)
 * - น้อง Eve เริ่มสอนเมื่อไหร่ หน้ากลับไปขั้นต้น/ทั้งหมดก่อน จุดที่ชี้จึงอยู่บนจอเสมอ
 * - server ยังไม่มีห้องเรียน (404) → บอกว่ายังไม่เปิด · เน็ตหลุด → ลองใหม่ · โหลดครั้งแรกใช้โครงร่าง
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, EmptyState, Icon, Screen, SectionHeader } from '@/components/ui';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { GuideCard } from '@/components/classroom/GuideKit';
import { getGuides, guideProgressPct, loadGuideProgress, type GuideSummary } from '@/components/classroom/guideApi';
import { lessonHref } from '@/components/classroom/classroomLogic';
import { LevelSummaryCard, MyCourseRow } from '@/components/classroom/LmsKit';
import { GroupChips, LevelGrid, ShelfCourseCard, ShelfGroupHead } from '@/components/classroom/ShelfKit';
import { CertificateNameSheet } from '@/components/classroom/CertificateNameSheet';
import { getLmsMy, getLmsShelves, type LmsCourseSummary, type LmsMy, type LmsShelves } from '@/components/classroom/lmsApi';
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
import { useTheme, spacing, typography } from '@/theme';

type LoadState<T> = { kind: 'loading' } | { kind: 'ready'; data: T } | { kind: 'unavailable' } | { kind: 'error'; message: string };

/** บทสอนของหน้านี้ (resources/eve-tours/learn/classroom-app.json) */
const SCREEN_TOUR = 'learn.classroom-app';

/** หน่วงค้นหา (มิลลิวินาที) — พิมพ์ต่อเนื่องไม่ยิง API ทุกตัวอักษร */
const SEARCH_DEBOUNCE_MS = 400;

export default function ClassroomHomeScreen() {
  const { colors } = useTheme();
  const userId = useAuthStore((s) => s.user?.id) ?? 0;

  const [shelves, setShelves] = useState<LoadState<LmsShelves>>({ kind: 'loading' });
  const [levelKey, setLevelKey] = useState('');
  const [groupKey, setGroupKey] = useState('');
  const [my, setMy] = useState<LoadState<LmsMy>>({ kind: 'loading' });
  const [namingCertificate, setNamingCertificate] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [query, setQuery] = useState('');
  const [debouncedQuery, setDebouncedQuery] = useState('');
  const shelvesSeqRef = useRef(0);
  const mountedRef = useRef(true);
  /** เข้าครั้งแรก → น้อง Eve ชี้คอร์สแรกที่ตรงกับประเภทที่สมัครมา */
  const [firstPlan, setFirstPlan] = useState<ClassroomStartPlan | null>(null);
  const eve = useEveTour();
  const startTour = eve?.startTour;
  const touring = eve?.active?.tour.id === SCREEN_TOUR;
  // คู่มือใช้งานทีละขั้น (อ่านอย่างเดียว) — ว่าง/server รุ่นเก่า = ซ่อนทั้งส่วน
  const [guides, setGuides] = useState<GuideSummary[]>([]);
  const [guideProgress, setGuideProgress] = useState<Record<string, number>>({});

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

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

  const loadShelves = useCallback(async () => {
    if (!userId) return;
    const seq = ++shelvesSeqRef.current;
    const res = await getLmsShelves(debouncedQuery);
    // ผลของคำค้นเก่าที่ตอบช้ากว่า = ทิ้ง
    if (!mountedRef.current || seq !== shelvesSeqRef.current) return;
    if (res.success) setShelves({ kind: 'ready', data: res.data });
    else if (res.status === 404) setShelves({ kind: 'unavailable' });
    // ค้นไม่สำเร็จต้องบอก ไม่ปล่อยให้เห็นผลของคำค้นเก่า · แค่รีเฟรชไม่สำเร็จ = คงของเดิมไว้
    else setShelves((prev) => (prev.kind === 'ready' && !debouncedQuery && !prev.data.results ? prev : { kind: 'error', message: res.message }));
  }, [userId, debouncedQuery]);

  useFocusEffect(
    useCallback(() => {
      if (!userId) return;
      loadMy().catch(() => {});
      loadGuides().catch(() => {});
    }, [userId, loadMy, loadGuides])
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

  // ชั้นเรียน: โหลดเมื่อเปิดหน้า (ความคืบหน้าล่าสุด) และเมื่อเปลี่ยนคำค้น
  useFocusEffect(
    useCallback(() => {
      loadShelves().catch(() => {});
    }, [loadShelves])
  );

  const clearSearch = useCallback(() => {
    setQuery('');
    setDebouncedQuery('');
  }, []);

  // น้อง Eve เริ่มสอนหน้านี้ → กลับไปขั้นต้น/ทั้งหมด ให้จุดที่จะชี้อยู่ครบบนจอ
  useEffect(() => {
    if (!touring) return;
    setLevelKey('');
    setGroupKey('');
    clearSearch();
  }, [touring, clearSearch]);

  useEffect(() => {
    const t = setTimeout(() => setDebouncedQuery(query.trim()), SEARCH_DEBOUNCE_MS);
    return () => clearTimeout(t);
  }, [query]);

  const onRefresh = async () => {
    if (!userId) return;
    setRefreshing(true);
    try {
      await Promise.all([loadMy(), loadShelves(), loadGuides()]);
    } finally {
      if (mountedRef.current) setRefreshing(false);
    }
  };

  const openCourse = (course: { id: number }) => router.push(`/classroom/${course.id}` as never);
  const resumeCourse = (course: LmsCourseSummary) =>
    course.resume_lesson_id ? router.push(lessonHref(course.resume_lesson_id, course.id) as never) : openCourse(course);
  const openAchievements = () => router.push('/classroom/achievements' as never);
  const openCertificates = () => router.push('/classroom/certificates' as never);

  const myCourses = my.kind === 'ready' ? my.data.courses : [];
  const data = shelves.kind === 'ready' ? shelves.data : null;
  const byId = useMemo(() => new Map((data?.courses ?? []).map((c) => [c.id, c])), [data]);
  const level = data?.levels.find((l) => l.key === levelKey) ?? data?.levels[0];
  // กลุ่มที่เลือกไว้ไม่มีในระดับนี้ = ดูทั้งหมด
  const group = level?.groups.find((g) => g.key === groupKey);
  const sections = (group ? [{ group, ids: group.course_ids }] : (level?.groups ?? []).map((g) => ({ group: g, ids: g.home_ids }))).filter((s) => s.ids.length > 0);

  const pickLevel = (key: string) => {
    setLevelKey(key);
    if (!data?.levels.find((l) => l.key === key)?.groups.some((g) => g.key === groupKey)) setGroupKey('');
  };

  const renderCourses = (ids: number[], pointAtFirst = false) =>
    ids.map((id, i) => {
      const course = byId.get(id);
      if (!course) return null;
      const card = <ShelfCourseCard key={id} course={course} onPress={() => openCourse(course)} />;
      return pointAtFirst && i === 0 ? (
        <TourTarget key={id} id="learn.app.classroom.card">
          {card}
        </TourTarget>
      ) : (
        card
      );
    });

  const renderShelves = () => {
    if (shelves.kind === 'loading') {
      return (
        <View accessibilityLabel="กำลังโหลดหลักสูตร">
          <SkeletonCard lines={3} withTile style={styles.skeleton} />
          <SkeletonCard lines={3} withTile style={styles.skeleton} />
          <SkeletonCard lines={3} withTile style={styles.skeleton} />
        </View>
      );
    }
    if (shelves.kind === 'error') {
      return <EmptyState compact variant="error" message={shelves.message} onAction={() => loadShelves()} />;
    }
    if (!data || !level) {
      return (
        <EmptyState
          compact
          icon="graduation-cap"
          title="ยังไม่มีหลักสูตรเปิดสอน"
          message="เมื่อมีหลักสูตรใหม่ จะแสดงที่นี่"
          onAction={() => loadShelves()}
        />
      );
    }
    if (data.results) {
      return data.results.length > 0 ? (
        <>
          <Text style={[typography.bodySm, styles.found, { color: colors.textMuted }]}>พบ {data.results.length} หลักสูตรจากทุกระดับ</Text>
          {renderCourses(data.results)}
        </>
      ) : (
        <EmptyState
          compact
          icon="magnifying-glass"
          title="ไม่พบหลักสูตรที่ตรงกับการค้นหา"
          message="ลองใช้คำที่สั้นลง หรือกลับไปเลือกจากชั้นเรียน"
          actionLabel="กลับไปดูชั้นเรียน"
          onAction={clearSearch}
        />
      );
    }
    return (
      <>
        <TourTarget id="learn.app.classroom.levels">
          <LevelGrid levels={data.levels} selected={level.key} onSelect={pickLevel} />
        </TourTarget>
        {level.groups.length > 1 && (
          <TourTarget id="learn.app.classroom.groups" style={styles.groups}>
            <GroupChips groups={level.groups} selected={group?.key ?? ''} onSelect={setGroupKey} />
          </TourTarget>
        )}
        {sections.map((section, i) => (
          <View key={section.group.key}>
            <ShelfGroupHead group={section.group} />
            {renderCourses(section.ids, i === 0)}
          </View>
        ))}
      </>
    );
  };

  // ยังไม่ได้เข้าสู่ระบบ = ไม่ได้โหลดอะไร
  if (!userId) {
    return (
      <Screen title={CLASSROOM_NAME} subtitle="เรียนฟรีทุกหลักสูตร">
        <EmptyState
          compact
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูหลักสูตรและเก็บความคืบหน้า"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login' as never)}
        />
      </Screen>
    );
  }

  if (shelves.kind === 'unavailable') {
    return (
      <Screen title={CLASSROOM_NAME} refreshing={refreshing} onRefresh={onRefresh}>
        <EmptyState
          compact
          icon="graduation-cap"
          title="ห้องเรียนเศรษฐียังไม่เปิดให้บริการ"
          message="ทีมงานกำลังเตรียมหลักสูตร เปิดเมื่อไหร่จะแจ้งให้ทราบนะ"
        />
      </Screen>
    );
  }

  return (
    <Screen title={CLASSROOM_NAME} subtitle="เรียนฟรีทุกหลักสูตร" refreshing={refreshing} onRefresh={onRefresh}>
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
        <TourTarget id="learn.app.classroom.summary">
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
        </TourTarget>
      )}

      {/* ---------- คอร์สของฉัน ---------- */}
      {myCourses.length > 0 && (
        <TourTarget id="learn.app.classroom.mine">
          <SectionHeader title="คอร์สของฉัน" subtitle="เรียนต่อจากบทล่าสุดได้เลย" style={styles.section} />
          <MyCourseRow courses={myCourses} onOpen={openCourse} onResume={resumeCourse} />
        </TourTarget>
      )}

      {/* ---------- ชั้นเรียน: ระดับ → กลุ่มอาชีพ ---------- */}
      <SectionHeader title="เลือกชั้นเรียน" subtitle="เลือกระดับก่อน แล้วเลือกกลุ่มของคุณ" style={styles.section} />
      <TourTarget id="learn.app.classroom.search" style={styles.searchWrap}>
        <View style={[styles.searchBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
          <Icon name="magnifying-glass" size={18} color={colors.textMuted} />
          <TextInput
            value={query}
            onChangeText={setQuery}
            placeholder="ค้นหา เช่น คูปอง ถอนเงิน"
            placeholderTextColor={colors.textFaint}
            returnKeyType="search"
            onSubmitEditing={() => setDebouncedQuery(query.trim())}
            maxLength={100}
            style={[typography.body, styles.searchInput, { color: colors.textStrong }]}
            accessibilityLabel="ค้นหาหลักสูตรหรือชื่อบทเรียน"
          />
          {query.length > 0 && (
            <Pressable onPress={clearSearch} hitSlop={10} accessibilityRole="button" accessibilityLabel="ล้างคำค้น">
              <Icon name="x-circle" size={18} color={colors.textFaint} weight="fill" />
            </Pressable>
          )}
        </View>
      </TourTarget>
      {renderShelves()}

      {/* ---------- คู่มือใช้งานทีละขั้น (จากหน้าจอจริง) ---------- */}
      {guides.length > 0 && (
        <>
          <TourTarget id="learn.app.classroom.guides">
            <SectionHeader title="คู่มือใช้งาน" subtitle="ทีละขั้น จากหน้าจอจริง ไม่ต้องสอบ อ่านทบทวนได้ทุกเมื่อ" style={styles.section} />
          </TourTarget>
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

    </Screen>
  );
}

const styles = StyleSheet.create({
  firstCourse: { marginBottom: spacing.lg },
  section: { marginTop: spacing.xxl, marginBottom: spacing.md },
  skeleton: { marginBottom: spacing.md },
  flex: { flex: 1 },
  linkRow: { flexDirection: 'row', gap: spacing.sm, marginTop: spacing.md },
  guideGroup: { marginTop: 14, marginBottom: 8 },
  groups: { marginTop: spacing.md },
  found: { marginBottom: spacing.sm },
  searchWrap: { marginBottom: spacing.md },
  searchBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 48,
    paddingHorizontal: spacing.md,
    borderRadius: 14,
    borderWidth: 1,
  },
  searchInput: { flex: 1, paddingVertical: spacing.sm },
});
