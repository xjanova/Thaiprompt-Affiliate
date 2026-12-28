/**
 * ตราและอันดับ (ห้องเรียน) — GET /classroom/achievements
 *
 * - การ์ดเลเวล/XP (XP ไม่ใช่เงิน) · ตราทั้งหมด: ได้แล้ว (ทอง + วันที่) / ยังไม่ได้ (จาง + แถบความคืบหน้า)
 * - อันดับ XP 30 วันล่าสุด · แถวของฉันเน้นทอง
 * - server รุ่นเก่ายังไม่มีเส้นนี้ (404) → "ยังไม่เปิดให้บริการ"
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Image, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, EmptyState, Pill, Screen, SectionHeader } from '@/components/ui';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { ProgressBar } from '@/components/classroom/ClassroomKit';
import { BadgeMedal, LevelSummaryCard } from '@/components/classroom/LmsKit';
import { badgeProgressPct, formatXp, xpGainLabel } from '@/components/classroom/classroomLogic';
import { getLmsAchievements, type LmsAchievements, type LmsBadgeBoardItem } from '@/components/classroom/lmsApi';
import { formatThaiDateTime } from '@/components/shop/helpers';
import { useTheme, spacing, typography } from '@/theme';

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; data: LmsAchievements }
  | { kind: 'unavailable' }
  | { kind: 'error'; message: string };

const BadgeTile: React.FC<{ badge: LmsBadgeBoardItem }> = ({ badge }) => {
  const { colors } = useTheme();
  const pct = badgeProgressPct(badge.progress_current, badge.progress_target);
  const earnedAt = formatThaiDateTime(badge.awarded_at, false);
  return (
    <Card3D
      padding={spacing.md}
      style={styles.tile}
      gradientBorder={badge.earned}
      accessibilityLabel={`ตรา ${badge.name} ${badge.earned ? 'ได้รับแล้ว' : `ความคืบหน้า ${badge.progress_current} จาก ${badge.progress_target}`}`}
    >
      <View style={styles.tileTop}>
        <BadgeMedal badge={badge} earned={badge.earned} size={48} />
        {badge.xp_reward > 0 && <Pill label={xpGainLabel(badge.xp_reward)} tone={badge.earned ? 'gold' : 'neutral'} />}
      </View>
      <Text numberOfLines={2} style={[typography.bodyStrong, styles.tileName, { color: badge.earned ? colors.textStrong : colors.textMuted }]}>
        {badge.name}
      </Text>
      {!!(badge.description || badge.rule_label) && (
        <Text numberOfLines={3} style={[typography.caption, { color: colors.textMuted }]}>
          {badge.description || badge.rule_label}
        </Text>
      )}
      <View style={styles.tileBottom}>
        {badge.earned ? (
          <Text style={[typography.caption, { color: colors.success }]}>ได้รับแล้ว{earnedAt ? ` · ${earnedAt}` : ''}</Text>
        ) : (
          <>
            <Text style={[typography.micro, { color: colors.textFaint }]}>
              {badge.progress_current}/{badge.progress_target}
            </Text>
            <ProgressBar pct={pct} height={5} style={styles.tileBar} />
          </>
        )}
      </View>
    </Card3D>
  );
};

export default function ClassroomAchievementsScreen() {
  const { colors } = useTheme();
  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    const res = await getLmsAchievements();
    if (!mountedRef.current) return;
    if (res.success) setState({ kind: 'ready', data: res.data });
    else if (res.status === 404) setState({ kind: 'unavailable' });
    else setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
  }, []);

  useFocusEffect(
    useCallback(() => {
      load().catch(() => {});
    }, [load])
  );

  const onRefresh = async () => {
    setRefreshing(true);
    try {
      await load();
    } finally {
      if (mountedRef.current) setRefreshing(false);
    }
  };

  if (state.kind !== 'ready') {
    return (
      <Screen title="ตราและอันดับ" scroll={state.kind === 'loading'}>
        {state.kind === 'loading' ? (
          <View accessibilityLabel="กำลังโหลดตรา">
            <SkeletonCard lines={3} withTile style={styles.skeleton} />
            <SkeletonCard lines={4} style={styles.skeleton} />
          </View>
        ) : state.kind === 'unavailable' ? (
          <EmptyState
            icon="medal"
            title="ยังไม่เปิดให้บริการ"
            message="ระบบตราและอันดับกำลังจะมาเร็วๆ นี้"
            actionLabel="กลับห้องเรียนเศรษฐี"
            onAction={() => router.back()}
          />
        ) : (
          <EmptyState variant="error" message={state.message} onAction={load} secondaryActionLabel="กลับ" onSecondaryAction={() => router.back()} />
        )}
      </Screen>
    );
  }

  const { summary, badges, leaderboard } = state.data;
  const earned = badges.filter((b) => b.earned);
  const pending = badges.filter((b) => !b.earned);
  const ordered = [...earned, ...pending];
  const meInBoard = leaderboard.some((r) => r.is_me);

  return (
    <Screen title="ตราและอันดับ" subtitle="ห้องเรียนเศรษฐี" refreshing={refreshing} onRefresh={onRefresh}>
      <LevelSummaryCard summary={summary} onPressCertificates={() => router.push('/classroom/certificates' as never)} />

      {/* ---------- ตรา ---------- */}
      <SectionHeader
        title="ตราของฉัน"
        subtitle={badges.length > 0 ? `ได้แล้ว ${earned.length} จาก ${badges.length} ตรา` : undefined}
        style={styles.section}
      />
      {badges.length === 0 ? (
        <Card3D variant="flat" padding={spacing.lg}>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>ยังไม่มีตราให้สะสม รอทีมงานเพิ่มเร็วๆ นี้</Text>
        </Card3D>
      ) : (
        <View style={styles.grid}>
          {ordered.map((b) => (
            <View key={`${b.id}-${b.key}`} style={styles.gridCell}>
              <BadgeTile badge={b} />
            </View>
          ))}
        </View>
      )}

      {/* ---------- อันดับ ---------- */}
      <SectionHeader title="อันดับ XP" subtitle="30 วันล่าสุด" style={styles.section} />
      {leaderboard.length === 0 ? (
        <Card3D variant="flat" padding={spacing.lg}>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>ยังไม่มีอันดับ เริ่มเรียนเพื่อขึ้นเป็นคนแรก</Text>
        </Card3D>
      ) : (
        <Card3D padding={0} style={styles.board}>
          {leaderboard.map((row, i) => {
            const top = row.rank <= 3;
            return (
              <View
                key={`${row.rank}-${i}`}
                accessible
                accessibilityLabel={`อันดับ ${row.rank} ${row.is_me ? 'คุณ' : row.name} ${row.honours.map((h) => h.label).join(' ')} ${formatXp(row.xp)}`}
                style={[
                  styles.boardRow,
                  i < leaderboard.length - 1 && { borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.divider },
                  row.is_me && { backgroundColor: colors.goldSoft },
                ]}
              >
                <View
                  style={[
                    styles.rankBubble,
                    { backgroundColor: top ? colors.navyFill : colors.inset, borderColor: row.is_me ? colors.gold : 'transparent' },
                  ]}
                >
                  <Text style={[typography.bodyStrong, { color: top ? colors.goldLight : colors.textMuted }]}>{row.rank}</Text>
                </View>
                <Text numberOfLines={1} style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>
                  {row.name}
                </Text>
                {row.honours.map((h) => (
                  <Image key={h.field} source={{ uri: h.image }} style={styles.cup} accessibilityLabel={`${h.label} ${h.count} คอร์ส`} />
                ))}
                {row.is_me && <Pill label="คุณ" tone="gold" />}
                <Text style={[typography.bodySm, styles.xp, { color: row.is_me ? colors.goldDeep : colors.textMuted }]}>{formatXp(row.xp)}</Text>
              </View>
            );
          })}
        </Card3D>
      )}
      {leaderboard.length > 0 && !meInBoard && (
        <Text style={[typography.caption, styles.note, { color: colors.textMuted }]}>
          คุณยังไม่ติดอันดับ เรียนบทเรียนและทำแบบฝึกหัดเพื่อสะสม XP
        </Text>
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
  section: {
    marginTop: spacing.xxl,
    marginBottom: spacing.md,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    marginHorizontal: -spacing.xs,
  },
  gridCell: {
    width: '50%',
    padding: spacing.xs,
  },
  tile: {
    flex: 1,
    minHeight: 190,
  },
  tileTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: spacing.xs,
  },
  tileName: {
    marginTop: spacing.sm,
  },
  tileBottom: {
    marginTop: 'auto',
    paddingTop: spacing.sm,
  },
  tileBar: {
    marginTop: spacing.xs,
  },
  board: {
    overflow: 'hidden',
  },
  cup: { width: 24, height: 24, marginLeft: 2 },
  boardRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingHorizontal: 14,
    paddingVertical: spacing.md,
  },
  rankBubble: {
    width: 34,
    height: 34,
    borderRadius: 17,
    borderWidth: 1.5,
    alignItems: 'center',
    justifyContent: 'center',
  },
  xp: {
    fontVariant: ['tabular-nums'],
  },
  note: {
    marginTop: spacing.sm,
    textAlign: 'center',
  },
});
