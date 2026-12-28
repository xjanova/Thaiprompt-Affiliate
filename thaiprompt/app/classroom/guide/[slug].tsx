/**
 * คู่มือใช้งานทีละขั้น (ห้องเรียน) — GET /classroom/guides/{slug}
 *
 * - เหมือนหน้า /user/classroom/guides/{slug} บนเว็บ: บท → ขั้นตอน → ภาพหน้าจอจริง + กรอบหมายเลขชี้ปุ่ม
 * - อ่านทีละบท (เลือกบทจากแถบด้านบน) · "อ่านบทนี้จบแล้ว" จำในเครื่อง · ไม่ผูกกับการสอบ อ่านทบทวนได้ตลอด
 * - ไม่พบคู่มือ (404 / server รุ่นเก่า) → ข้อความไทย + ปุ่มกลับ · เน็ตหลุด → ลองใหม่
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, EmptyState, Icon, Pill, Screen, openWebsite } from '@/components/ui';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { GuideStepCard } from '@/components/classroom/GuideKit';
import {
  getGuide,
  guideProgressPct,
  guideWebPath,
  loadGuideProgress,
  saveGuideProgress,
  type GuideDetail,
  type GuideStep,
} from '@/components/classroom/guideApi';
import { APP_INFO } from '@/config/appConfig';
import { useTheme, radii, spacing, typography } from '@/theme';

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; guide: GuideDetail }
  | { kind: 'notFound' }
  | { kind: 'error'; message: string };

/** host ของเว็บหลัก (เปิดหน้าจริงเฉพาะลิงก์ของเว็บเราเท่านั้น) */
const webHost = (): string => {
  try {
    return new URL(APP_INFO.WEBSITE).host;
  } catch {
    return '';
  }
};

export default function ClassroomGuideScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ slug?: string | string[] }>();
  const slug = Array.isArray(params.slug) ? params.slug[0] ?? '' : params.slug ?? '';

  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const [chapterSlug, setChapterSlug] = useState<string | null>(null);
  const [done, setDone] = useState<string[]>([]);
  const mountedRef = useRef(true);
  const scrollRef = useRef<ScrollView>(null);
  const seqRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    const seq = ++seqRef.current;
    const [res, saved] = await Promise.all([getGuide(slug), loadGuideProgress(slug)]);
    // ผลของคำขอเก่า / ปิดหน้าไปแล้ว = ทิ้ง
    if (!mountedRef.current || seq !== seqRef.current) return;
    if (res.success) {
      setState({ kind: 'ready', guide: res.data });
      setDone(saved);
      setChapterSlug((prev) => prev ?? res.data.chapters[0]?.slug ?? null);
    } else if (res.status === 404) {
      setState({ kind: 'notFound' });
    } else {
      setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
    }
  }, [slug]);

  useEffect(() => {
    load().catch(() => {});
  }, [load]);

  const onRefresh = async () => {
    setRefreshing(true);
    try {
      await load();
    } finally {
      if (mountedRef.current) setRefreshing(false);
    }
  };

  const guide = state.kind === 'ready' ? state.guide : null;
  const chapters = guide?.chapters ?? [];
  const chapterIndex = Math.max(
    0,
    chapters.findIndex((c) => c.slug === chapterSlug)
  );
  const chapter = chapters[chapterIndex] ?? null;
  const slugs = useMemo(() => chapters.map((c) => c.slug), [chapters]);
  const pct = guideProgressPct(slugs, done);
  const chapterDone = chapter ? done.includes(chapter.slug) : false;
  const stepTotal = chapters.reduce((sum, c) => sum + c.steps.length, 0);
  const host = useMemo(webHost, []);

  const selectChapter = (next: string) => {
    setChapterSlug(next);
    scrollRef.current?.scrollTo({ y: 0, animated: true });
  };

  const markDone = () => {
    if (!chapter) return;
    const next = chapterDone ? done.filter((s) => s !== chapter.slug) : [...done, chapter.slug];
    setDone(next);
    saveGuideProgress(slug, next).catch(() => {});
    // อ่านจบแล้วไปบทถัดไปให้เลย (ถ้ามี)
    if (!chapterDone && chapters[chapterIndex + 1]) selectChapter(chapters[chapterIndex + 1].slug);
  };

  const openStepOnWeb = (step: GuideStep) => {
    const path = guideWebPath(step.open_url, host);
    if (path) openWebsite(path).catch(() => {});
  };

  const renderBody = () => {
    if (state.kind === 'loading') {
      return (
        <View accessibilityLabel="กำลังโหลดคู่มือ">
          <SkeletonCard lines={3} withTile style={styles.gap} />
          <SkeletonCard lines={4} style={styles.gap} />
        </View>
      );
    }
    if (state.kind === 'notFound') {
      return (
        <EmptyState
          compact
          icon="book-open"
          title="ไม่พบคู่มือนี้"
          message="คู่มือเล่มนี้อาจถูกย้ายหรือยังไม่เปิดให้ใช้งาน"
          actionLabel="กลับไปห้องเรียนเศรษฐี"
          onAction={() => router.replace('/classroom' as never)}
        />
      );
    }
    if (state.kind === 'error') {
      return <EmptyState compact variant="error" message={state.message} onAction={() => load()} />;
    }
    if (!guide || !chapter) return null;

    return (
      <>
        {/* สรุปเล่ม + ความคืบหน้า */}
        <Card3D padding={spacing.lg} gradientBorder style={styles.gap}>
          <View style={styles.pillRow}>
            <Pill label="คู่มือใช้งาน" tone="gold" icon="book-open" />
            <Pill label={`${chapters.length} บท · ${stepTotal} ขั้นตอน`} />
          </View>
          {!!guide.summary && <Text style={[typography.bodySm, styles.gapTop, { color: colors.textMuted }]}>{guide.summary}</Text>}
          <View style={[styles.progressRow, styles.gapTop]}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              อ่านจบแล้ว {done.filter((s) => slugs.includes(s)).length}/{chapters.length} บท
            </Text>
            <Text style={[typography.caption, { color: pct >= 100 ? colors.success : colors.goldDeep }]}>{pct}%</Text>
          </View>
          <View style={[styles.track, { backgroundColor: colors.inset }]} accessibilityLabel={`ความคืบหน้า ${pct}%`}>
            <View style={[styles.fill, { width: `${pct}%`, backgroundColor: pct >= 100 ? colors.success : colors.gold }]} />
          </View>
          {!!guide.captured_note && (
            <View style={[styles.note, styles.gapTop, { backgroundColor: colors.infoSoft }]}>
              <Icon name="info" size={18} color={colors.info} />
              <Text style={[typography.caption, styles.flex, { color: colors.text }]}>{guide.captured_note}</Text>
            </View>
          )}
        </Card3D>

        {/* เลือกบท */}
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips} style={styles.chipScroll}>
          {chapters.map((c, i) => (
            <Chip
              key={c.slug}
              label={`${i + 1}. ${c.title}`}
              selected={c.slug === chapter.slug}
              icon={done.includes(c.slug) ? 'check-circle' : undefined}
              onPress={() => selectChapter(c.slug)}
            />
          ))}
        </ScrollView>

        <View style={styles.chapterHead}>
          <Text style={[typography.micro, { color: colors.goldDeep }]}>
            บทที่ {chapterIndex + 1} จาก {chapters.length}
          </Text>
          <Text style={[typography.serifSm, { color: colors.textStrong }]}>{chapter.title}</Text>
          {!!chapter.summary && <Text style={[typography.bodySm, { color: colors.textMuted }]}>{chapter.summary}</Text>}
        </View>

        {chapter.steps.length === 0 ? (
          <EmptyState compact icon="book-open" title="บทนี้ยังไม่มีขั้นตอน" message="เมื่อทีมงานเพิ่มเนื้อหา จะแสดงที่นี่" />
        ) : (
          chapter.steps.map((step) => <GuideStepCard key={step.id} step={step} onOpenWeb={host ? openStepOnWeb : undefined} />)
        )}

        <View style={styles.actions}>
          <Button3D
            title={chapterDone ? 'ยกเลิก "อ่านจบแล้ว"' : chapters[chapterIndex + 1] ? 'อ่านบทนี้จบแล้ว · ไปบทถัดไป' : 'อ่านบทนี้จบแล้ว'}
            icon={chapterDone ? 'arrow-counter-clockwise' : 'check-circle'}
            variant={chapterDone ? 'secondary' : 'primary'}
            onPress={markDone}
            fullWidth
          />
          {chapterIndex > 0 && (
            <Button3D
              title="บทก่อนหน้า"
              icon="caret-left"
              variant="ghost"
              onPress={() => selectChapter(chapters[chapterIndex - 1].slug)}
              fullWidth
              style={styles.gapTop}
            />
          )}
        </View>
      </>
    );
  };

  return (
    <Screen title={guide?.title || 'คู่มือใช้งาน'} subtitle="ทีละขั้น จากหน้าจอจริง" showBack scroll={false}>
      <ScrollView
        ref={scrollRef}
        contentContainerStyle={styles.scroll}
        showsVerticalScrollIndicator={false}
        keyboardShouldPersistTaps="handled"
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={onRefresh}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
      >
        {renderBody()}
      </ScrollView>
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  scroll: { paddingHorizontal: spacing.screen, paddingTop: spacing.xl, paddingBottom: spacing.xxl * 2 },
  gap: { marginBottom: spacing.md },
  gapTop: { marginTop: spacing.md },
  pillRow: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs },
  progressRow: { flexDirection: 'row', justifyContent: 'space-between' },
  track: { height: 8, borderRadius: 4, overflow: 'hidden', marginTop: spacing.xs },
  fill: { height: 8, borderRadius: 4 },
  note: { flexDirection: 'row', gap: spacing.sm, padding: spacing.md, borderRadius: radii.md, alignItems: 'flex-start' },
  chipScroll: { marginBottom: spacing.md },
  chips: { gap: spacing.sm, paddingRight: spacing.lg },
  chapterHead: { marginBottom: spacing.md, gap: 2 },
  actions: { marginTop: spacing.md },
});
