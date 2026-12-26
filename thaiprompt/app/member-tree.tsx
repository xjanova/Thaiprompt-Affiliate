/**
 * ผังสมาชิก (บอสสั่ง 2026-12-18 — "ระบบผังดูและจัดการแบบเดียวกับในเว็บ")
 *
 * 3 แท็บ เหมือนหน้าเว็บ:
 *   - ผังผู้บริโภค  (/user/mlm/genealogy)   วงแหวน 5 ชั้น + ไล่ดูทีละชั้น + ค้นหา
 *   - ผังผู้บริหาร  (/user/mlm/management)  นักธุรกิจ 20 ชั้น + รายชื่อรายชั้น + ค้นหา + อัปเกรดนักธุรกิจ
 *   - รายชื่อ       (/user/mlm/team)         รายชื่อทั้งหมด กรอง/ค้นหา + เส้นทางในทั้งสองผัง
 *
 * นโยบาย Google Play: แอปแสดงแค่โครงสร้างผัง (ชื่อ รหัส ชั้น ประเภทสมาชิก วันที่)
 * ไม่มีตัวเลขเงิน อัตรา % คะแนน PV สถานะรักษายอด หรือคำชวนหารายได้ — เรื่องเหล่านั้นอยู่บนเว็บเท่านั้น
 * ปิดทั้งหน้าได้ด้วย FEATURES.MEMBER_TREE_ENABLED
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { isFeatureEnabled } from '@/config/appConfig';
import { EmptyState, Screen } from '@/components/ui';
import { useTheme, spacing } from '@/theme';
import { getAvatarUrl } from '@/utils/user';
import { getMemberTreeOverview, type MemberTreeData, type MemberTreeOverview } from '@/services/api/memberTreeApi';
import {
  BusinessTreePanel,
  ConsumerTreePanel,
  MeCard,
  MemberListPanel,
  PathSheet,
  SegmentedTabs,
  type SegmentOption,
} from '@/components/memberTree';

type TabKey = 'consumer' | 'business' | 'members';

const TABS: SegmentOption<TabKey>[] = [
  { key: 'consumer', label: 'ผังผู้บริโภค', icon: 'users-three' },
  { key: 'business', label: 'ผังผู้บริหาร', icon: 'crown-simple' },
  { key: 'members', label: 'รายชื่อ', icon: 'list' },
];

const isTabKey = (v: unknown): v is TabKey => v === 'consumer' || v === 'business' || v === 'members';

export default function MemberTreeScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ tab?: string }>();
  const user = useAuthStore((state) => state.user);
  const isAuthenticated = useAuthStore((state) => state.isAuthenticated);

  const [tab, setTab] = useState<TabKey>(isTabKey(params.tab) ? params.tab : 'consumer');
  const [overview, setOverview] = useState<MemberTreeOverview | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [reloadToken, setReloadToken] = useState(0);
  const [pathCode, setPathCode] = useState<string | null>(null);
  const seq = useRef(0);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  /** initial = หน้าโหลดเต็ม · refresh = ดึงรีเฟรช (ไม่ล้างจอ ข้อมูลเดิมยังอยู่ถ้าโหลดใหม่ไม่ได้) */
  const load = useCallback(async (mode: 'initial' | 'refresh') => {
    const my = ++seq.current;
    if (mode === 'initial') setLoading(true);
    else setRefreshing(true);
    const result = await getMemberTreeOverview();
    if (!mounted.current || my !== seq.current) return;
    if (result.success) {
      setOverview(result.data);
      setError(null);
      if (mode === 'refresh') setReloadToken((n) => n + 1);
    } else if (mode === 'initial') {
      setError(result.message);
    }
    setLoading(false);
    setRefreshing(false);
  }, []);

  useEffect(() => {
    if (isAuthenticated && isFeatureEnabled('MEMBER_TREE_ENABLED')) load('initial');
  }, [isAuthenticated, load]);

  const refresh = useCallback(() => load('refresh'), [load]);
  const invite = useCallback(() => router.push('/referral'), []);

  if (!isFeatureEnabled('MEMBER_TREE_ENABLED')) {
    return (
      <Screen title="ผังสมาชิก" scroll={false}>
        <EmptyState title="ยังไม่เปิดให้ใช้ในแอป" message="ดูผังสมาชิกได้บนเว็บไซต์" actionLabel="กลับ" onAction={() => router.back()} />
      </Screen>
    );
  }

  if (!isAuthenticated) {
    return (
      <Screen title="ผังสมาชิก" scroll={false}>
        <EmptyState
          art="gift"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูผังสมาชิกของคุณ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  let body: React.ReactNode;
  if (loading) {
    body = <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />;
  } else if (error || !overview) {
    body = <EmptyState compact variant="error" message={error || undefined} onAction={() => load('initial')} />;
  } else if (!overview.is_member) {
    body = (
      <EmptyState
        art="gift"
        title="ยังไม่มีผังสมาชิก"
        message="เมื่อเพื่อนสมัครด้วยรหัสแนะนำของคุณ ผังและรายชื่อจะแสดงที่นี่"
        actionLabel="ชวนเพื่อน"
        onAction={invite}
      />
    );
  } else {
    const data: MemberTreeData = overview;
    const avatar = getAvatarUrl(user?.avatar);
    const header = (
      <MeCard
        name={data.me.name || user?.name || 'สมาชิก'}
        avatarUri={avatar}
        memberCode={data.me.member_code}
        type={data.me.type}
        stats={[
          { label: 'แนะนำโดยตรง', value: data.direct.total },
          { label: `ผังผู้บริโภค ${data.consumer.max_levels} ชั้น`, value: data.consumer.team_total },
          ...(data.business.is_business ? [{ label: 'นักธุรกิจในผัง', value: data.business.total_downline }] : []),
        ]}
      />
    );

    body = (
      <>
        <View style={styles.tabs}>
          <SegmentedTabs options={TABS} value={tab} onChange={setTab} />
        </View>
        {tab === 'consumer' && (
          <ConsumerTreePanel
            data={data}
            header={header}
            meAvatar={avatar}
            refreshing={refreshing}
            onRefresh={refresh}
            reloadToken={reloadToken}
            onOpenPath={setPathCode}
            onInvite={invite}
          />
        )}
        {tab === 'business' && (
          <BusinessTreePanel data={data} header={header} refreshing={refreshing} onRefresh={refresh} onUpgraded={refresh} />
        )}
        {tab === 'members' && (
          <MemberListPanel
            data={data}
            header={header}
            refreshing={refreshing}
            onRefresh={refresh}
            reloadToken={reloadToken}
            onOpenPath={setPathCode}
            onInvite={invite}
          />
        )}
        <PathSheet code={pathCode} onClose={() => setPathCode(null)} />
      </>
    );
  }

  return (
    <Screen title="ผังสมาชิก" subtitle="ดูและจัดการสมาชิกที่คุณแนะนำ" scroll={false}>
      {body}
    </Screen>
  );
}

const styles = StyleSheet.create({
  loader: {
    marginTop: spacing.xxxl,
  },
  tabs: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
  },
});
