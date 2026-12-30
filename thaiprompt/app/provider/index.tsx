/**
 * รับงานช่าง/บริการ — หน้าหลักของช่าง (เลือกหน้าตาม GET /provider/me)
 *
 * none     → แนะนำ "สมัครเป็นช่างกับไทยพร้อม" (ประเภทงานจาก registration-options) + ปุ่มสมัคร
 * pending  → การ์ดรอตรวจสอบ
 * rejected → เหตุผล + ติดต่อทีมงาน + สมัครใหม่
 * approved → แดชบอร์ด: ปุ่มออนไลน์/ออฟไลน์ · ตัวเลขสรุป · แท็บงานใหม่/กำลังทำ/ประวัติ · ลิงก์รายได้/โปรไฟล์
 *
 * ตำแหน่ง: ส่งตอนกดออนไลน์ และทุก 3 นาทีระหว่างเปิดหน้านี้และออนไลน์อยู่ (ไม่มีติดตามเบื้องหลัง)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Linking, Pressable, StyleSheet, Switch, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { LinearGradient } from 'expo-linear-gradient';
import * as Location from 'expo-location';
import { Text } from '@/components/ui/Text';
import {
  Button3D,
  Card3D,
  Chip,
  EmptyState,
  Icon,
  Pill,
  PriceText,
  Screen,
  SectionHeader,
  StatTile,
  resultHaptic,
} from '@/components/ui';
import { CategoryBadge, NoticeBar } from '@/components/services/ServiceKit';
import { ProviderJobCard } from '@/components/services/ProviderJobCard';
import { WorkModeBar } from '@/components/work/WorkModeBar';
import { useAuthStore } from '@/stores/authStore';
import { addNotificationReceivedListener } from '@/services/notifications';
import { getCurrentCoords } from '@/services/location';
import { useTheme, spacing, radii, typography } from '@/theme';
import {
  getProviderJobs,
  getProviderMe,
  getProviderRegistrationOptions,
  sendProviderLocation,
  setProviderAvailability,
  type ProviderCategoryOption,
  type ProviderJob,
  type ProviderJobList,
  type ProviderMe,
} from '@/services/api/providerApi';
import { PROVIDER_TABS, type ProviderJobTab } from '@/utils/serviceBooking';

const LOCATION_PING_MS = 3 * 60_000;
const DEFAULT_JOB_TYPES = ['ช่างแอร์', 'ช่างไฟ', 'ช่างประปา', 'หมอนวด', 'แม่บ้าน', 'ช่างทั่วไป'];

/** ขอสิทธิ์ตำแหน่งขณะใช้แอป แล้วอ่านพิกัด (ไม่ได้ = null) */
const askCoords = async (): Promise<{ latitude: number; longitude: number } | null> => {
  try {
    const current = await Location.getForegroundPermissionsAsync();
    if (current.status !== 'granted') {
      const asked = await Location.requestForegroundPermissionsAsync();
      if (asked.status !== 'granted') return null;
    }
    const c = await getCurrentCoords();
    return c ? { latitude: c.latitude, longitude: c.longitude } : null;
  } catch {
    return null;
  }
};

export default function ProviderHomeScreen() {
  const { colors, gradients } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const userId = useAuthStore((s) => s.user?.id ?? null);

  const [me, setMe] = useState<ProviderMe | null>(null);
  const [categories, setCategories] = useState<ProviderCategoryOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [tab, setTab] = useState<ProviderJobTab>('new');
  const [jobs, setJobs] = useState<ProviderJobList | null>(null);
  const [jobsLoading, setJobsLoading] = useState(false);
  const [jobsError, setJobsError] = useState<string | null>(null);
  const [toggling, setToggling] = useState(false);

  const mountedRef = useRef(true);
  const loadedRef = useRef(false);
  const jobsReqRef = useRef(0);
  const toggleRef = useRef(false);
  const tabRef = useRef<ProviderJobTab>('new');

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // เปลี่ยนบัญชี → ล้างข้อมูลเดิม
  useEffect(() => {
    loadedRef.current = false;
    setMe(null);
    setJobs(null);
    setLoading(true);
  }, [userId]);

  const loadJobs = useCallback(async (which: ProviderJobTab) => {
    const id = ++jobsReqRef.current;
    setJobsLoading(true);
    const res = await getProviderJobs(which);
    if (!mountedRef.current || id !== jobsReqRef.current) return;
    if (res.success) {
      setJobs(res.data);
      setJobsError(null);
    } else {
      setJobsError(res.message);
    }
    setJobsLoading(false);
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!isAuthenticated) {
        setLoading(false);
        return;
      }
      if (mode === 'refresh') setRefreshing(true);
      const res = await getProviderMe();
      if (!mountedRef.current) return;
      if (res.success) {
        setMe(res.data);
        setError(null);
        loadedRef.current = true;
        if (res.data.status === 'approved') loadJobs(tabRef.current);
        else if (categories.length === 0) {
          getProviderRegistrationOptions().then((o) => {
            if (mountedRef.current && o.success) setCategories(o.data.categories);
          });
        }
      } else if (mode !== 'silent' || !loadedRef.current) {
        setError(res.message);
      }
      setLoading(false);
      setRefreshing(false);
    },
    // userId: เปลี่ยนบัญชี → ฟังก์ชันใหม่ โหลดข้อมูลบัญชีใหม่
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [isAuthenticated, loadJobs, categories.length, userId]
  );

  useFocusEffect(
    useCallback(() => {
      load(loadedRef.current ? 'silent' : 'initial');
      const sub = addNotificationReceivedListener((n) => {
        const type = (n?.request?.content?.data as Record<string, unknown> | undefined)?.type;
        if (typeof type === 'string' && type.startsWith('service_booking_provider_')) load('silent');
      });
      return () => sub.remove();
    }, [load])
  );

  const approved = me?.status === 'approved' && !!me.provider;
  const online = approved && me?.provider?.status !== 'offline';

  // ออนไลน์อยู่ + เปิดหน้านี้ → ส่งตำแหน่งเป็นระยะ
  useFocusEffect(
    useCallback(() => {
      if (!online) return undefined;
      const ping = async () => {
        const c = await getCurrentCoords();
        if (c) sendProviderLocation({ latitude: c.latitude, longitude: c.longitude }).catch(() => {});
      };
      const t = setInterval(ping, LOCATION_PING_MS);
      return () => clearInterval(t);
    }, [online])
  );

  const changeTab = (next: ProviderJobTab) => {
    if (next === tab) return;
    tabRef.current = next;
    setTab(next);
    setJobs((prev) => (prev ? { ...prev, items: [] } : prev));
    loadJobs(next);
  };

  // ---------- ออนไลน์ / ออฟไลน์ ----------
  const toggleOnline = async (next: boolean) => {
    if (toggleRef.current || !me?.provider) return;
    toggleRef.current = true;
    setToggling(true);
    try {
      let coords: { latitude: number; longitude: number } | null = null;
      if (next) {
        coords = await askCoords();
        if (!mountedRef.current) return;
        if (!coords) {
          Alert.alert('ยังไม่ได้ตำแหน่ง', 'เปิดสิทธิ์ตำแหน่งให้แอป ลูกค้าใกล้คุณจะได้เห็นและส่งงานให้', [
            { text: 'ไว้ก่อน', style: 'cancel' },
            { text: 'เปิดการตั้งค่า', onPress: () => Linking.openSettings().catch(() => {}) },
          ]);
        }
      }
      const res = await setProviderAvailability(next, coords);
      if (!mountedRef.current) return;
      if (res.success) {
        resultHaptic('success');
        // ใช้สถานะจาก server (มีงานค้าง = busy แม้กดเปิดรับงาน)
        const serverStatus = (res.data as { status?: string } | undefined)?.status;
        setMe((prev) =>
          prev && prev.provider
            ? { ...prev, provider: { ...prev.provider, status: (serverStatus ?? (next ? 'available' : 'offline')) as typeof prev.provider.status } }
            : prev
        );
        if (next && coords) sendProviderLocation(coords).catch(() => {});
        load('silent');
      } else {
        resultHaptic('error');
        const title = res.code === 'HAS_ACTIVE_JOB' ? 'ยังออฟไลน์ไม่ได้' : res.code === 'NOT_APPROVED' ? 'บัญชียังไม่พร้อม' : 'เปลี่ยนสถานะไม่สำเร็จ';
        Alert.alert(title, res.message);
      }
    } finally {
      toggleRef.current = false;
      if (mountedRef.current) setToggling(false);
    }
  };

  // =====================================================

  if (!isAuthenticated) {
    return (
      <Screen title="รับงานช่าง">
        <EmptyState
          icon="gear-six"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อสมัครเป็นช่างและเริ่มรับงานบริการ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login' as never)}
        />
      </Screen>
    );
  }
  if (loading && !me) {
    return (
      <Screen title="รับงานช่าง">
        <EmptyState icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />
      </Screen>
    );
  }
  if (!me) {
    return (
      <Screen title="รับงานช่าง" onRefresh={() => load('refresh')} refreshing={refreshing}>
        <EmptyState variant="error" message={error || 'โหลดข้อมูลช่างไม่สำเร็จ'} onAction={() => load('initial')} />
      </Screen>
    );
  }

  // ---------- ยังไม่สมัคร ----------
  if (me.status === 'none' || !me.provider) {
    const jobTypes = categories.length > 0 ? categories : DEFAULT_JOB_TYPES.map((name, i) => ({ id: -i - 1, name }) as ProviderCategoryOption);
    return (
      <Screen title="สมัครเป็นช่าง" subtitle="รับงานบริการใกล้บ้าน เลือกเวลาได้เอง" onRefresh={() => load('refresh')} refreshing={refreshing}>
        <Card3D gradientBorder padding={0} style={styles.block}>
          <LinearGradient colors={gradients.hero} style={styles.hero}>
            <Text style={[typography.serifLg, { color: colors.onHeader }]}>สมัครเป็นช่างกับไทยพร้อม</Text>
            <Text style={[typography.body, { color: colors.onHeaderMuted }]}>
              มีงานจากลูกค้าในพื้นที่ส่งตรงถึงมือถือ คุยราคาและตกลงกันเองในแอป
            </Text>
          </LinearGradient>
          <View style={styles.benefits}>
            {[
              { icon: 'coins', text: 'ตกลงค่างานกับลูกค้าเอง เก็บตรงได้เต็มจำนวน' },
              { icon: 'clock', text: 'กำหนดเวลาทำงานและพื้นที่รับงานได้เอง' },
              { icon: 'bell-ringing', text: 'แจ้งเตือนทันทีเมื่อมีลูกค้าจองบริการ' },
              { icon: 'shield-check', text: 'หรือให้ลูกค้าจ่ายผ่านแพลตฟอร์ม ระบบพักเงินไว้ให้ หัก GP 10%' },
            ].map((b) => (
              <View key={b.text} style={styles.benefitRow}>
                <View style={[styles.benefitIcon, { backgroundColor: colors.goldSoft }]}>
                  <Icon name={b.icon as never} size={19} color={colors.goldDeep} />
                </View>
                <Text style={[typography.body, styles.flex, { color: colors.text }]}>{b.text}</Text>
              </View>
            ))}
          </View>
        </Card3D>

        <SectionHeader title="งานที่เปิดรับช่าง" />
        <View style={[styles.typeGrid, styles.block]}>
          {jobTypes.map((c) => (
            <View key={c.id} style={[styles.typeItem, { backgroundColor: colors.card, borderColor: colors.border }]}>
              <CategoryBadge name={c.name} icon={c.icon} color={c.color} size={40} />
              <Text numberOfLines={2} style={[typography.bodySm, styles.typeLabel, { color: colors.textStrong }]}>
                {c.name}
              </Text>
            </View>
          ))}
        </View>

        <Card3D variant="inset" padding={spacing.lg} style={styles.block}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>สิ่งที่ต้องเตรียม</Text>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>
            บัตรประชาชน (ถ่ายรูปบัตร) · เบอร์มือถือ · บัญชีธนาคารรับเงิน · ยืนยันตัวตนในแอป
          </Text>
        </Card3D>

        <Button3D title="สมัครเลย" iconRight="arrow-right" size="lg" fullWidth onPress={() => router.push('/provider/register' as never)} />
      </Screen>
    );
  }

  const p = me.provider;

  // ---------- รอตรวจ / ไม่ผ่าน ----------
  if (me.status === 'pending' || me.status === 'rejected') {
    const pending = me.status === 'pending';
    return (
      <Screen title="รับงานช่าง" subtitle={p.display_name} onRefresh={() => load('refresh')} refreshing={refreshing}>
        <Card3D padding={spacing.xl} style={styles.block}>
          <View style={styles.row}>
            <View style={[styles.statusIcon, { backgroundColor: pending ? colors.warningSoft : colors.dangerSoft }]}>
              <Icon name={pending ? 'hourglass' : 'note-pencil'} size={26} color={pending ? colors.warning : colors.danger} weight="fill" />
            </View>
            <View style={styles.flex}>
              <Text style={[typography.serif, { color: colors.textStrong }]}>{pending ? 'รอตรวจสอบ' : 'ใบสมัครยังไม่ผ่าน'}</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{p.categories.map((c) => c.name).join(' · ') || 'ช่างบริการ'}</Text>
            </View>
          </View>
          <Text style={[typography.bodySm, styles.gapTop, { color: colors.text }]}>
            {pending
              ? 'ทีมงานกำลังตรวจใบสมัครของคุณ ปกติใช้เวลา 1-3 วันทำการ เมื่ออนุมัติแล้วจะแจ้งเตือนทันที'
              : p.rejection_reason
                ? `เหตุผล: ${p.rejection_reason}`
                : 'ติดต่อทีมงานเพื่อสอบถามรายละเอียด แล้วแก้ไขข้อมูลส่งใหม่ได้'}
          </Text>
        </Card3D>
        {!pending && (
          <Button3D title="แก้ไขข้อมูล" icon="pencil-simple" fullWidth onPress={() => router.push('/provider/profile' as never)} style={styles.block} />
        )}
        <Button3D title="ติดต่อทีมงาน" icon="headset" variant="secondary" fullWidth onPress={() => router.push('/support' as never)} />
      </Screen>
    );
  }

  // ---------- อนุมัติแล้ว: แดชบอร์ด ----------
  const counts = jobs?.counts || { new: me.stats.new, active: me.stats.active };
  const busy = p.status === 'busy';

  return (
    <Screen
      title="รับงานช่าง"
      subtitle={p.display_name}
      onRefresh={() => load('refresh')}
      refreshing={refreshing}
      right={<Pill label={busy ? 'กำลังทำงาน' : online ? 'ออนไลน์' : 'ออฟไลน์'} tone={busy ? 'gold' : online ? 'success' : 'neutral'} icon={online ? 'broadcast' : 'moon'} />}
    >
      {!p.is_active && <NoticeBar tone="warning" icon="warning" text="บัญชีช่างถูกปิดใช้งานชั่วคราว ติดต่อทีมงานนะ" style={styles.block} />}

      <Card3D padding={0} radius={24} shadow="lg" style={styles.block}>
        <LinearGradient
          colors={online ? gradients.success : gradients.surface}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 1 }}
          style={styles.toggleCard}
        >
          <View style={styles.flex}>
            <Text style={[typography.serif, { color: online ? colors.textOnAccent : colors.textStrong }]}>
              {online ? 'เปิดรับงานอยู่' : 'ปิดรับงาน (ออฟไลน์)'}
            </Text>
            <Text style={[typography.bodySm, { color: online ? colors.textOnAccent : colors.textMuted }]}>
              {online ? 'ระบบจะส่งงานใกล้คุณให้ทันที' : 'กดเปิดเมื่อพร้อมรับงาน'}
            </Text>
          </View>
          <Switch
            value={online}
            onValueChange={toggleOnline}
            disabled={toggling || !p.is_active}
            trackColor={{ false: colors.border, true: colors.gold }}
            thumbColor={colors.card}
            accessibilityLabel={online ? 'ปิดรับงาน' : 'เปิดรับงาน'}
            style={styles.switch}
          />
        </LinearGradient>
      </Card3D>

      {online && p.work_hours && !p.work_hours.on_shift && (
        <NoticeBar
          tone="info"
          icon="clock"
          text={`อยู่นอกเวลาทำงานของคุณ${p.work_hours.next_shift_text ? ` เริ่มอีกครั้ง${p.work_hours.next_shift_text}` : ''} ระหว่างนี้ยังได้งานนัดที่ตรงเวลา${p.work_hours.urgent_anytime ? ' และงานด่วนที่ต้องกดรับเอง' : ''}`}
          style={styles.block}
        />
      )}
      {p.work_hours && !p.work_hours.confirmed && (
        <Pressable onPress={() => router.push('/provider/profile' as never)} accessibilityRole="button" style={styles.block}>
          <NoticeBar tone="gold" icon="clock" text="ยังไม่ได้ตั้งเวลาทำงาน ตอนนี้ได้งานทุกเวลา แตะเพื่อเลือกวันและเวลาที่สะดวก" />
        </Pressable>
      )}

      <View style={styles.grid}>
        <StatTile label="รายได้วันนี้" icon="money" tone="gold" value={<PriceText amount={me.stats.today_earnings} size="lg" tone="gold" />} onPress={() => router.push('/provider/earnings' as never)} style={styles.gridItem} />
        <StatTile label="งานใหม่" icon="bell-ringing" tone="warning" value={counts.new} caption="รอตอบรับ" style={styles.gridItem} />
        <StatTile label="กำลังทำ" icon="gear-six" tone="info" value={counts.active} caption="งาน" style={styles.gridItem} />
        <StatTile
          label="คะแนน"
          icon="star"
          tone="gold"
          value={p.total_reviews > 0 ? p.rating.toFixed(1) : '-'}
          caption={p.total_reviews > 0 ? `${p.total_reviews} รีวิว · รับงาน ${Math.round(p.acceptance_rate)}%` : 'ยังไม่มีรีวิว'}
          style={styles.gridItem}
        />
      </View>

      <View style={[styles.row, styles.block]}>
        <Button3D title="รายได้" icon="chart-bar" variant="secondary" onPress={() => router.push('/provider/earnings' as never)} style={styles.flex} />
        <Button3D title="โปรไฟล์ช่าง" icon="user-circle" variant="secondary" onPress={() => router.push('/provider/profile' as never)} style={styles.flex} />
      </View>

      <SectionHeader title="งานของฉัน" />
      <View style={[styles.tabs]}>
        {PROVIDER_TABS.map((t) => (
          <Chip
            key={t.key}
            label={t.label}
            selected={tab === t.key}
            count={t.key === 'new' ? counts.new || undefined : t.key === 'active' ? counts.active || undefined : undefined}
            onPress={() => changeTab(t.key)}
          />
        ))}
      </View>

      {jobsLoading && !(jobs?.items.length) ? (
        <EmptyState compact icon="list" title="กำลังโหลดงาน..." message="รอสักครู่นะ" />
      ) : jobsError && !(jobs?.items.length) ? (
        <EmptyState compact variant="error" message={jobsError} onAction={() => loadJobs(tab)} />
      ) : !jobs || jobs.items.length === 0 ? (
        <EmptyState
          compact
          icon={tab === 'new' ? 'bell' : tab === 'active' ? 'gear-six' : 'clock-counter-clockwise'}
          title={tab === 'new' ? 'ยังไม่มีงานใหม่' : tab === 'active' ? 'ไม่มีงานที่กำลังทำ' : 'ยังไม่มีประวัติงาน'}
          message={tab === 'new' ? (online ? 'เปิดรับงานไว้ มีงานจะแจ้งเตือนทันที' : 'เปิดรับงานก่อน ลูกค้าจะได้ส่งงานให้') : 'งานจะแสดงที่นี่'}
        />
      ) : (
        jobs.items.map((job: ProviderJob) => (
          <ProviderJobCard key={job.id} job={job} onPress={() => router.push(`/provider/job/${job.id}` as never)} />
        ))
      )}
      <WorkModeBar mode="provider" style={styles.block} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  gapTop: { marginTop: spacing.md },
  hero: { padding: spacing.xl, paddingTop: spacing.xxl, gap: spacing.xs, borderTopLeftRadius: radii.xl, borderTopRightRadius: radii.xl },
  benefits: { padding: spacing.lg, gap: spacing.md },
  benefitRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  benefitIcon: { width: 38, height: 38, borderRadius: 13, alignItems: 'center', justifyContent: 'center' },
  typeGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  typeItem: { width: '31.5%', alignItems: 'center', padding: spacing.sm + 2, borderRadius: radii.md, borderWidth: StyleSheet.hairlineWidth, gap: spacing.xs },
  typeLabel: { textAlign: 'center' },
  statusIcon: { width: 56, height: 56, borderRadius: 20, alignItems: 'center', justifyContent: 'center' },
  toggleCard: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.lg + 2, borderRadius: 24, minHeight: 96 },
  switch: { transform: [{ scale: 1.25 }] },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.md, marginBottom: spacing.lg },
  gridItem: { flexBasis: '47%', flexGrow: 1 },
  tabs: { flexDirection: 'row', gap: spacing.sm, marginBottom: spacing.md },
});
