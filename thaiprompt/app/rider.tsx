/**
 * หน้าไรเดอร์ (ศูนย์กลาง) — สมัคร · สถานะบัญชี · เริ่ม/หยุดรับงาน · รายได้วันนี้ · สิทธิ์ตำแหน่ง
 *
 * แก้ audit: RIDER-APP-12 (ไม่เปิดติดตามเบื้องหลังตอนไม่มีงาน), RIDER-APP-13/PLAY-13/PLAY-14
 * (prominent disclosure + ออนไลน์ได้ด้วยสิทธิ์ "ขณะใช้แอป"), RIDER-APP-18 (ปุ่มอัปโหลดเอกสารเมื่อยังไม่ครบ),
 * RIDER-APP-21 (ลิงก์หน้ารายได้), RIDER-APP-22 (busy/suspended/rejected แสดงถูก + สมัครใหม่ได้),
 * RIDER-APP-26 (ไม่มีแถวไมโครโฟน)
 * ถอนความยินยอมแชร์ตำแหน่งให้ลูกค้าได้เองในแอป (POST /rider/consent {location_consent:false})
 * — ระหว่างมีงานถอนไม่ได้ (409 HAS_ACTIVE_JOB) · ถอนแล้วต้องยอมรับใหม่ก่อนรับงานถัดไป
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Linking, Platform, Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { router, useFocusEffect } from 'expo-router';
import { LinearGradient } from 'expo-linear-gradient';
import { useAuthStore } from '@/stores/authStore';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, spacing, radii, typography, toneColors, type Tone } from '@/theme';
import {
  BannerSlider,
  Button3D,
  Card3D,
  EmptyState,
  Pill,
  PriceText,
  Screen,
  SectionHeader,
  StatTile,
  resultHaptic,
  BrandArt,
  Icon,
  IconSlot,
  openWebsite,
} from '@/components/ui';
import {
  getRiderEarnings,
  getRiderStatus,
  setRiderConsent,
  updateRiderPermissions,
  type RiderEarningsResponse,
  type RiderStatus,
  type RiderStatusResponse,
} from '@/services/api/riderApi';
import { num } from '@/services/api/client';
import { addNotificationReceivedListener } from '@/services/notifications';
import {
  getJobTrackingState,
  getLocationPermissionState,
  isLocationServiceEnabled,
  reconcileJobTracking,
  type TrackingMode,
} from '@/services/location';
import { ParcelCourierCard } from '@/components/rider/ParcelCourierCard';
import { showPreciseLocationHelp, useRiderPermissionFlow } from '@/components/rider/useRiderPermissionFlow';
import { useRiderAvailability } from '@/components/rider/useRiderAvailability';
import { useRiderPresenceStore } from '@/components/rider/riderPresenceStore';
import { AlertHealthBanner } from '@/components/alerts/AlertHealthBanner';
import { WorkModeBar } from '@/components/work/WorkModeBar';
import { NoticeCard } from '@/components/rider/RiderVisuals';
import { SAME_VEHICLE_RULE } from '@/components/rider/riderHelpers';
import { purgeHandoverCache } from '@/components/rider/handoverCache';
import { RiderRegisterForm } from '@/components/rider/RiderRegisterForm';
import { pendingRiderMessage, pendingRiderTodo } from '@/components/rider/pendingRider';
import { ekycPathFor } from '@/services/ekyc/kycGate';
import { RiderDepositCard } from '@/components/rider/RiderDepositCard';
import { TrainingInviteCard } from '@/components/classroom/ClassroomKit';
import { GuideInviteCard } from '@/components/classroom/GuideKit';
import { TourTarget } from '@/components/eve/tour/EveTour';

// =====================================================
// ชิ้นส่วนย่อย
// =====================================================

const PermissionRow: React.FC<{
  icon: string;
  title: string;
  description: string;
  granted: boolean;
  optional?: boolean;
  actionLabel?: string;
  onPress?: () => unknown;
}> = ({ icon, title, description, granted, optional, actionLabel = 'เปิดใช้', onPress }) => {
  const { colors } = useTheme();
  const tone: Tone = granted ? 'success' : optional ? 'neutral' : 'warning';
  const t = toneColors(tone, colors);
  return (
    <View style={[styles.permRow, { borderBottomColor: colors.divider }]}>
      <View style={[styles.permIcon, { backgroundColor: t.bg }]}>
        <IconSlot icon={icon} size={20} color={t.fg} />
      </View>
      <View style={styles.flex}>
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{title}</Text>
        <Text style={[typography.caption, { color: colors.textMuted }]}>{description}</Text>
      </View>
      {granted ? (
        <Pill label="พร้อม" tone="success" icon="check" />
      ) : onPress ? (
        <Button3D title={actionLabel} size="sm" variant={optional ? 'secondary' : 'primary'} onPress={onPress} />
      ) : (
        <Pill label={optional ? 'ไม่บังคับ' : 'ยังไม่พร้อม'} tone={optional ? 'neutral' : 'warning'} />
      )}
    </View>
  );
};

const ActionTile: React.FC<{ icon: string; title: string; caption: string; onPress: () => void; highlight?: boolean }> = ({
  icon,
  title,
  caption,
  onPress,
  highlight,
}) => {
  const { colors } = useTheme();
  return (
    <Card3D
      onPress={onPress}
      style={styles.tile}
      padding={spacing.md}
      radius={radii.lg}
      shadow="sm"
      gradientBorder={highlight}
      accessibilityLabel={title}
    >
      <View style={[styles.tileIconBox, { backgroundColor: highlight ? colors.goldSoft : colors.navySoft }]}>
        <IconSlot icon={icon} size={21} color={highlight ? colors.goldDeep : colors.navy} />
      </View>
      <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
        {title}
      </Text>
      <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={2}>
        {caption}
      </Text>
    </Card3D>
  );
};

// =====================================================
// หน้าจอ
// =====================================================

export default function RiderScreen() {
  const { colors, gradients } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const user = useAuthStore((s) => s.user);

  const [data, setData] = useState<RiderStatusResponse | null>(null);
  const [earnings, setEarnings] = useState<RiderEarningsResponse | null>(null);
  const [earningsLoading, setEarningsLoading] = useState(false);
  const [initialLoading, setInitialLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [showForm, setShowForm] = useState(false);
  const [trackingMode, setTrackingMode] = useState<TrackingMode | 'none'>('none');
  const [gpsOff, setGpsOff] = useState(false);
  const [bannerKey, setBannerKey] = useState(0);
  const [withdrawing, setWithdrawing] = useState(false);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const loadedOnceRef = useRef(false);
  const withdrawingRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // เปลี่ยนบัญชี → ล้างข้อมูลของบัญชีเดิมทิ้ง ไม่ให้เห็นข้อมูลคนอื่นแวบขึ้นมา
  const userId = user?.id ?? null;
  useEffect(() => {
    requestIdRef.current += 1;
    loadedOnceRef.current = false;
    setData(null);
    setEarnings(null);
    setShowForm(false);
    setErrorMessage(null);
    setInitialLoading(true);
  }, [userId]);

  const loadEarnings = useCallback(async () => {
    setEarningsLoading(true);
    const result = await getRiderEarnings('today');
    if (!mountedRef.current) return;
    if (result.success) setEarnings(result.data);
    setEarningsLoading(false);
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!isAuthenticated) {
        setInitialLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      if (mode === 'initial') setInitialLoading(true);
      if (mode === 'refresh') setRefreshing(true);

      const requestedAt = Date.now();
      const result = await getRiderStatus();
      if (!mountedRef.current || requestId !== requestIdRef.current) return;

      if (result.success) {
        setData(result.data);
        setErrorMessage(null);
        loadedOnceRef.current = true;
        const rider = result.data?.rider;

        // บอกตัวส่งตำแหน่งกลางของแอป (RiderPresenceKeeper) ว่าตอนนี้เปิดรับงานอยู่ไหม — หน้านี้ไม่ส่งตำแหน่งเองแล้ว
        useRiderPresenceStore.getState().report(
          userId,
          {
            type: 'server',
            availability: rider ? (rider.active_job_id ? 'busy' : rider.availability) : 'offline',
            active: rider?.status === 'approved',
          },
          requestedAt
        );

        // ตัวติดตามตำแหน่งต้องตรงกับงานที่ server บอก (แอปถูกปิดกลางงาน / งานถูกยกเลิก)
        reconcileJobTracking(rider?.active_job_id ?? null)
          .then((m) => mountedRef.current && setTrackingMode(m))
          .catch(() => {});

        // รูปส่งมอบที่ค้างในเครื่อง: เก็บไว้เฉพาะงานที่ยังส่งอยู่ งานอื่นลบทิ้ง (FIXES M1)
        if (rider) purgeHandoverCache(rider.active_job_id ?? null).catch(() => {});

        // ผู้ใช้ไปเปิดสิทธิ์ตำแหน่งในตั้งค่าเครื่องเอง → แจ้ง server ให้ตรงกัน (RIDER-APP-13)
        if (rider && !rider.permissions?.gps) {
          getLocationPermissionState()
            .then((p) => (p.foreground ? updateRiderPermissions({ gps: true }) : null))
            .catch(() => null);
        }

        if (rider?.status === 'approved') {
          loadEarnings();
        }
      } else if (mode !== 'silent' || !loadedOnceRef.current) {
        setErrorMessage(result.message);
      }

      setInitialLoading(false);
      setRefreshing(false);
    },
    // userId: เปลี่ยนบัญชีแล้วต้องได้ฟังก์ชันใหม่ → หน้าโหลดข้อมูลของบัญชีใหม่ทันที
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [isAuthenticated, loadEarnings, userId]
  );

  const flow = useRiderPermissionFlow({ onServerUpdated: () => load('silent') });
  const { goOnline, goOffline } = useRiderAvailability(flow);

  const rider: RiderStatus | null = data?.rider ?? null;
  const isApproved = rider?.status === 'approved';
  const isOnline = rider?.availability === 'online';
  const isBusy = rider?.availability === 'busy' || !!rider?.active_job_id;
  /** เคยเปิดรับงานไว้ แต่ระบบปิดให้ไปแล้ว (ไม่ได้กดหยุดเอง) → ต้องบอกให้ชัด */
  const autoOffline = useRiderPresenceStore(
    (s) => userId !== null && s.presence.userId === String(userId) && s.presence.autoOffline
  );

  // เข้าหน้านี้ทุกครั้ง: รีเฟรชเงียบๆ + ตรวจสิทธิ์ในเครื่อง (ผู้ใช้อาจไปเปิดในตั้งค่ามา)
  useFocusEffect(
    useCallback(() => {
      load(loadedOnceRef.current ? 'silent' : 'initial');
      flow.refreshPermissions().catch(() => {});
      isLocationServiceEnabled().then((on) => mountedRef.current && setGpsOff(!on)).catch(() => {});
      getJobTrackingState()
        .then((s) => mountedRef.current && setTrackingMode(s ? s.mode : 'none'))
        .catch(() => {});

      // แจ้งเตือนเรื่องบัญชีไรเดอร์ (อนุมัติ/ระงับ/ออฟไลน์อัตโนมัติ) → รีเฟรช
      const sub = addNotificationReceivedListener((notification) => {
        const type = (notification?.request?.content?.data as Record<string, unknown> | undefined)?.type;
        if (type === 'rider_account' || type === 'rider_job_update') {
          load('silent');
        }
      });
      return () => sub.remove();
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [load])
  );

  const onRefresh = useCallback(() => {
    setBannerKey((k) => k + 1);
    load('refresh');
  }, [load]);

  const handleGoOnline = useCallback(async () => {
    const ok = await goOnline({ hasConsent: !!rider?.permissions?.location_consent });
    await load('silent');
    if (ok && mountedRef.current) {
      // รอ sheet ขอสิทธิ์ปิดสนิทก่อน (iOS)
      setTimeout(() => {
        if (!mountedRef.current) return;
        Alert.alert('พร้อมรับทรัพย์แล้ว!', 'ระบบจะแจ้งเตือนทันทีเมื่อมีงานใกล้คุณ', [
          { text: 'อยู่หน้านี้', style: 'cancel' },
          { text: 'ดูงานใกล้ฉัน', onPress: () => router.push('/rider-jobs' as never) },
        ]);
      }, 450);
    }
  }, [goOnline, load, rider?.permissions?.location_consent]);

  // ---------- ถอนความยินยอมแชร์ตำแหน่งให้ลูกค้า ----------
  const doWithdrawConsent = useCallback(async () => {
    if (withdrawingRef.current) return;
    withdrawingRef.current = true;
    setWithdrawing(true);
    try {
      const result = await setRiderConsent(false);
      if (!mountedRef.current) return;
      if (result.success) {
        resultHaptic('success');
        Alert.alert('ถอนความยินยอมแล้ว', 'ลูกค้าจะไม่เห็นตำแหน่งของคุณอีก ถ้าจะรับงานใหม่ ต้องกดยอมรับอีกครั้งก่อนนะ');
      } else if (result.code === 'HAS_ACTIVE_JOB') {
        resultHaptic('warning');
        Alert.alert('ตอนนี้ยังถอนไม่ได้', 'คุณกำลังส่งงานอยู่ ลูกค้ายังต้องติดตามของ ส่งงานนี้ให้เสร็จก่อนแล้วค่อยถอนนะ');
      } else {
        resultHaptic('error');
        Alert.alert('ถอนความยินยอมไม่สำเร็จ', result.message);
      }
      load('silent');
    } finally {
      withdrawingRef.current = false;
      if (mountedRef.current) setWithdrawing(false);
    }
  }, [load]);

  const handleWithdrawConsent = useCallback(() => {
    if (withdrawingRef.current) return;
    if (isBusy) {
      Alert.alert('ตอนนี้ยังถอนไม่ได้', 'คุณกำลังส่งงานอยู่ ลูกค้ายังต้องติดตามของ ส่งงานนี้ให้เสร็จก่อนแล้วค่อยถอนนะ');
      return;
    }
    Alert.alert(
      'ถอนความยินยอม?',
      'ลูกค้าจะไม่เห็นตำแหน่งของคุณระหว่างส่งอีก และคุณจะรับงานใหม่ไม่ได้จนกว่าจะกดยอมรับอีกครั้ง',
      [
        { text: 'ไม่ถอน', style: 'cancel' },
        { text: 'ถอนความยินยอม', style: 'destructive', onPress: () => doWithdrawConsent() },
      ]
    );
  }, [isBusy, doWithdrawConsent]);

  const handleGoOffline = useCallback(async () => {
    await goOffline();
    await load('silent');
  }, [goOffline, load]);

  const handleRegistered = useCallback(
    (result: { outcome: string; rider: RiderStatus }, message: string) => {
      setShowForm(false);
      setData({ is_rider: true, rider: result.rider });
      load('silent');
      const needDocs = (result.rider?.documents_missing || []).length > 0;
      Alert.alert(
        result.outcome === 'created' ? 'สมัครสำเร็จ!' : 'ส่งใบสมัครแล้ว',
        needDocs ? `${message || 'บันทึกใบสมัครแล้ว'}\nขั้นต่อไป อัปโหลดเอกสารให้ครบนะ` : message || 'ทีมงานจะตรวจสอบโดยเร็ว',
        needDocs
          ? [
              { text: 'ไว้ก่อน', style: 'cancel' },
              { text: 'อัปโหลดเอกสาร', onPress: () => router.push('/rider-documents' as never) },
            ]
          : [{ text: 'ตกลง' }]
      );
    },
    [load]
  );

  const openJob = useCallback(() => {
    const id = rider?.active_job_id;
    router.push((id ? `/rider-job-detail?id=${id}` : '/rider-job-detail') as never);
  }, [rider?.active_job_id]);

  // =====================================================
  // สถานะพิเศษ
  // =====================================================

  if (!isAuthenticated) {
    return (
      <Screen title="ไรเดอร์">
        <EmptyState
          art="scooter"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อสมัครเป็นไรเดอร์และเริ่มรับงานส่งใกล้บ้าน"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login' as never)}
        />
      </Screen>
    );
  }

  if (initialLoading && !data) {
    return (
      <Screen title="ไรเดอร์">
        <EmptyState art="scooter" title="กำลังโหลด..." message="รอสักครู่นะ" />
      </Screen>
    );
  }

  if (!data) {
    return (
      <Screen title="ไรเดอร์" onRefresh={onRefresh} refreshing={refreshing}>
        <EmptyState
          variant="error"
          message={errorMessage || 'โหลดข้อมูลไรเดอร์ไม่สำเร็จ'}
          onAction={() => load('initial')}
        />
      </Screen>
    );
  }

  // =====================================================
  // ยังไม่ได้สมัคร
  // =====================================================

  if (!rider) {
    return (
      <Screen title="มาเป็นไรเดอร์" subtitle="รับงานส่งใกล้บ้าน เลือกเวลาได้เอง" onRefresh={onRefresh} refreshing={refreshing}>
        <TourTarget id="signup.rider-apply.benefits">
          <Card3D gradientBorder padding={0} style={styles.block}>
            <LinearGradient colors={gradients.hero} style={styles.heroInner}>
              <BrandArt name="scooter" size={120} style={styles.heroArt} />
              <Text style={[typography.serifLg, styles.heroText, { color: colors.onHeader }]}>ขับไป รับทรัพย์ไป</Text>
              <Text style={[typography.body, styles.heroText, { color: colors.onHeaderMuted }]}>
                เห็นค่าส่งก่อนกดรับทุกงาน ส่งเสร็จเงินเข้ากระเป๋าทันที
              </Text>
            </LinearGradient>
            <View style={styles.benefits}>
              {[
                { icon: 'coins', text: 'ค่าส่งแสดงชัดก่อนรับงาน ไม่มีหักแอบแฝง' },
                { icon: 'clock', text: 'ออนไลน์เมื่อไหร่ก็ได้ พักเมื่อไหร่ก็ได้' },
                { icon: 'map-pin', text: 'รับงานใกล้ตัว วิ่งไม่ไกล' },
                { icon: 'wallet', text: 'รายได้เข้ากระเป๋าเงินในแอปทันทีที่ส่งสำเร็จ' },
              ].map((b) => (
                <View key={b.text} style={styles.benefitRow}>
                  <View style={[styles.benefitIcon, { backgroundColor: colors.goldSoft }]}>
                    <IconSlot icon={b.icon} size={19} color={colors.goldDeep} />
                  </View>
                  <Text style={[typography.body, styles.flex, { color: colors.text }]}>{b.text}</Text>
                </View>
              ))}
            </View>
          </Card3D>
        </TourTarget>

        <TourTarget id="signup.rider-apply.prepare">
          <Card3D variant="inset" style={styles.block} padding={spacing.lg}>
            <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>สิ่งที่ต้องเตรียม</Text>
            <Text style={[typography.bodySm, { color: colors.textMuted }]}>
              มอเตอร์ไซค์/รถยนต์: ใบขับขี่ · รูปรถด้านหน้าและด้านหลังที่เห็นป้ายทะเบียน · พ.ร.บ. · เล่มทะเบียนหรือป้ายภาษี{'\n'}
              บัตรประชาชนใช้จากการยืนยันตัวตน (KYC) ไม่ต้องส่งซ้ำ
            </Text>
            <Text style={[typography.bodySm, { color: colors.textMuted, marginTop: spacing.sm }]}>
              แอปจะขอใช้ตำแหน่งตอนคุณออนไลน์รับงาน และกล้องตอนถ่ายรูปเอกสาร/หลักฐานการส่ง
            </Text>
          </Card3D>
        </TourTarget>

        {showForm ? (
          <RiderRegisterForm
            defaultName={user?.name}
            defaultPhone={user?.phone}
            onDone={handleRegistered}
            onCancel={() => setShowForm(false)}
          />
        ) : (
          <TourTarget id="signup.rider-apply.start">
            <Button3D title="สมัครเลย" iconRight="arrow-right" size="lg" fullWidth onPress={() => setShowForm(true)} />
          </TourTarget>
        )}
      </Screen>
    );
  }

  // =====================================================
  // สมัครแล้ว — การ์ดสถานะตามบัญชี
  // =====================================================

  const docsRequired = rider.documents_required?.length ?? 0;
  const docsMissing = rider.documents_missing?.length ?? 0;
  const docsDone = Math.max(0, docsRequired - docsMissing);
  const canReapply = !!rider.can_reapply;
  const onlineBlock = rider.online_block_reason;
  /** บล็อกเพราะยังไม่ยืนยันตัวตน (eKYC) — แก้ได้เองในแอป */
  const needsKyc = onlineBlock?.code === 'KYC_REQUIRED';
  /** ใบสมัครรอตรวจ แต่ทีมงานอนุมัติไม่ได้จนกว่าผู้สมัครจะยืนยันตัวตน / ยินยอม PDPA เอง (server บังคับตั้งแต่ 2026-12-19) */
  const todo = pendingRiderTodo(rider);

  const statusLook = (() => {
    switch (rider.status) {
      case 'pending':
        return { icon: 'hourglass', title: 'รอตรวจใบสมัคร', tone: 'warning' as Tone, gradient: gradients.surface };
      case 'rejected':
        return { icon: 'note-pencil', title: 'ใบสมัครยังไม่ผ่าน', tone: 'danger' as Tone, gradient: gradients.surface };
      case 'suspended':
        return { icon: 'prohibit', title: 'บัญชีถูกระงับ', tone: 'danger' as Tone, gradient: gradients.surface };
      case 'inactive':
        return { icon: 'moon', title: 'บัญชีไม่ได้ใช้งาน', tone: 'neutral' as Tone, gradient: gradients.surface };
      default:
        if (isBusy) return { icon: 'moped', title: 'กำลังส่งงาน', tone: 'gold' as Tone, gradient: gradients.primary };
        if (isOnline) return { icon: 'broadcast', title: 'ออนไลน์ รอรับงาน', tone: 'success' as Tone, gradient: gradients.success };
        return { icon: 'coffee', title: 'พักอยู่ (ออฟไลน์)', tone: 'neutral' as Tone, gradient: gradients.surface };
    }
  })();
  const heroOnAccent = isApproved && (isBusy || isOnline);
  // กำลังส่งงาน = พื้นทอง → ตัวอักษรเข้ม · ออนไลน์ = พื้นเขียวเข้ม → ตัวอักษรขาว
  const heroOnColor = isBusy ? colors.textOnGold : colors.textOnAccent;
  const heroText = heroOnAccent ? heroOnColor : colors.textStrong;
  const heroSub = heroOnAccent ? heroOnColor : colors.textMuted;

  const perms = flow.permissions;
  const fgGranted = perms?.foreground ?? !!rider.permissions?.gps;
  const bgGranted = perms?.background ?? false;
  const consentGiven = !!rider.permissions?.location_consent;

  return (
    <Screen
      title="ไรเดอร์"
      subtitle={rider.full_name}
      onRefresh={onRefresh}
      refreshing={refreshing}
      right={
        isApproved ? (
          <Pill
            label={isBusy ? 'กำลังส่งงาน' : isOnline ? 'ออนไลน์' : 'ออฟไลน์'}
            tone={isBusy ? 'gold' : isOnline ? 'success' : 'neutral'}
            icon={isBusy ? 'moped' : isOnline ? 'broadcast' : 'moon'}
          />
        ) : null
      }
    >
      {/* ---------- การ์ดสถานะ ---------- */}
      <TourTarget id="rider.app.status">
        <Card3D padding={0} radius={24} shadow="lg" style={styles.block}>
          <LinearGradient colors={statusLook.gradient} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.statusInner}>
            <View style={styles.statusRow}>
              <View
                style={[
                  styles.statusIcon,
                  { backgroundColor: heroOnAccent ? 'rgba(255,255,255,0.22)' : toneColors(statusLook.tone, colors).bg },
                ]}
              >
                {heroOnAccent ? (
                  <BrandArt name="scooter" size={50} />
                ) : (
                  <Icon name={statusLook.icon as never} size={26} color={toneColors(statusLook.tone, colors).fg} weight="fill" />
                )}
              </View>
              <View style={styles.flex}>
                <Text style={[typography.serif, { color: heroText }]}>{statusLook.title}</Text>
                <Text style={[typography.caption, { color: heroSub }]}>
                  {[rider.vehicle_symbol, rider.vehicle_type_text].filter(Boolean).join(' ')}
                  {rider.vehicle_plate ? ` · ${rider.vehicle_plate}` : ''}
                </Text>
              </View>
            </View>

            {rider.status === 'pending' && (
              <Text style={[typography.bodySm, { color: colors.text }]}>
                {pendingRiderMessage(docsMissing, todo)}
              </Text>
            )}
            {rider.status === 'rejected' && (
              <Text style={[typography.bodySm, { color: colors.text }]}>
                {rider.rejection_reason ? `เหตุผล: ${rider.rejection_reason}` : 'แก้ไขข้อมูลหรือเอกสาร แล้วส่งใบสมัครใหม่ได้เลย'}
              </Text>
            )}
            {rider.status === 'suspended' && (
              <Text style={[typography.bodySm, { color: colors.text }]}>
                {rider.suspension_reason ? `เหตุผล: ${rider.suspension_reason}` : 'ติดต่อทีมงานเพื่อสอบถามรายละเอียด'}
              </Text>
            )}
            {rider.status === 'inactive' && (
              <Text style={[typography.bodySm, { color: colors.text }]}>ส่งใบสมัครอีกครั้งเพื่อกลับมารับงาน</Text>
            )}
            {isApproved && isBusy && (
              <Text style={[typography.bodySm, { color: heroSub }]}>ส่งงานนี้ให้เสร็จ แล้วระบบจะเปิดรับงานถัดไปให้เอง</Text>
            )}
            {isApproved && !isBusy && isOnline && (
              <Text style={[typography.bodySm, { color: heroSub }]}>
                ระบบจะแจ้งเตือนเมื่อมีงานใกล้คุณ · เปิดแอปค้างไว้หน้าไหนก็ได้ ถ้าล็อกจอหรือไม่ได้เปิดแอปเกิน 15 นาที ระบบจะปิดรับงานให้เอง
              </Text>
            )}
            {isApproved && !isBusy && !isOnline && !onlineBlock && (
              <Text style={[typography.bodySm, { color: heroSub }]}>พร้อมเมื่อไหร่ กดเริ่มรับงานได้เลย</Text>
            )}
            {isApproved && !!onlineBlock && !isBusy && (
              <View style={[styles.blockNote, { backgroundColor: colors.warningSoft }]}>
                <Icon name="warning" size={16} color={colors.warning} weight="fill" />
                <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{onlineBlock.message}</Text>
              </View>
            )}
          </LinearGradient>
        </Card3D>
      </TourTarget>

      {/* ---------- เตือนใช้รถคันที่ลงทะเบียน (จักรยานและเดินเท้าไม่มีป้าย แต่เปลี่ยนรถก็ต้องแจ้งเหมือนกัน) ---------- */}
      {isApproved && !isBusy && (
        <NoticeCard
          icon="moped"
          tone="warning"
          title="ใช้รถคันที่ลงทะเบียนไว้เท่านั้น"
          message={SAME_VEHICLE_RULE}
          style={styles.block}
        />
      )}

      {/* ---------- ระบบปิดรับงานให้ไปแล้ว (ไม่ได้กดหยุดเอง) — ปุ่มเริ่มรับงานอยู่ถัดลงไป ---------- */}
      {isApproved && !isBusy && !isOnline && autoOffline && (
        <NoticeCard
          icon="warning"
          tone="warning"
          title="ระบบปิดรับงานให้แล้ว"
          message="ส่วนใหญ่เพราะไม่ได้รับตำแหน่งจากแอปนานเกินไป ตอนนี้ร้านมองไม่เห็นคุณ และงานใหม่จะไม่เข้า กดเริ่มรับงานเพื่อเปิดอีกครั้ง"
          style={styles.block}
        />
      )}

      {/* ---------- ตำแหน่งโดยประมาณ: ระยะผิดเป็นกิโลเมตร และส่งมอบไม่ผ่านรัศมี ---------- */}
      {isApproved && !!perms?.approximate && (
        <NoticeCard
          icon="crosshair"
          tone="warning"
          title="เปิดตำแหน่งแม่นยำก่อนนะ"
          message={
            Platform.OS === 'android'
              ? 'ตอนนี้เครื่องให้แค่ตำแหน่งโดยประมาณ คลาดได้เป็นกิโลเมตร จึงยังเริ่มรับงานไม่ได้'
              : 'ตอนนี้เครื่องให้แค่ตำแหน่งโดยประมาณ คลาดได้เป็นกิโลเมตร ร้านจะเห็นระยะผิด และอาจกดส่งของไม่ได้'
          }
          style={styles.block}
        >
          <Button3D title="ดูวิธีเปิด" icon="gear-six" size="sm" variant="navy" onPress={showPreciseLocationHelp} style={styles.alignStart} />
        </NoticeCard>
      )}

      {/* ---------- iPhone: ไม่ได้เปิด "ตลอดเวลา" = ตำแหน่งหยุดตอนสลับไปแผนที่ (เตือน ไม่บล็อก) ---------- */}
      {isApproved && Platform.OS === 'ios' && !!perms?.foreground && !bgGranted && (
        <NoticeCard
          icon="broadcast"
          tone="warning"
          title='ต้องเปิดตำแหน่งแบบ "ตลอดเวลา"'
          message="ตอนนี้ iPhone ให้ตำแหน่งแค่ขณะใช้แอป พอล็อกจอหรือสลับไปแผนที่ระหว่างส่งงาน ตำแหน่งจะหยุดส่ง และระบบอาจคืนงานให้คนอื่น"
          style={styles.block}
        >
          <Button3D
            title="ตั้งค่า"
            icon="gear-six"
            size="sm"
            variant="navy"
            onPress={() => flow.offerBackground({ force: true }).then(() => load('silent'))}
            style={styles.alignStart}
          />
        </NoticeCard>
      )}

      {/* ---------- เครื่องนี้พร้อมให้เสียงงานเข้าดังหรือยัง (พร้อมแล้ว = ไม่แสดง) ---------- */}
      {isApproved && <AlertHealthBanner role="rider" />}

      {/* ---------- ปุ่มหลักตามสถานะ ---------- */}
      {isApproved && isBusy && (
        <TourTarget id="rider.app.go-job">
          <Button3D title="ไปที่งานที่กำลังส่ง" icon="navigation-arrow" size="lg" fullWidth onPress={openJob} style={styles.block} />
        </TourTarget>
      )}
      {isApproved && !isBusy && isOnline && (
        <TourTarget id="rider.app.online-actions" style={styles.block}>
          <Button3D title="ดูงานใกล้ฉัน" icon="list" size="lg" fullWidth onPress={() => router.push('/rider-jobs' as never)} />
          <Button3D
            title="หยุดรับงาน"
            icon="power"
            variant="secondary"
            fullWidth
            onPress={handleGoOffline}
            style={styles.gapTop}
          />
        </TourTarget>
      )}
      {isApproved && !isBusy && !isOnline && (
        <TourTarget id="rider.app.go-online">
          <Button3D
            // ยังไม่ยืนยันตัวตน: ปุ่มต้องกดได้ → server ตอบ KYC_REQUIRED แล้วแผ่น "ยืนยันตัวตนก่อนเริ่มรับงาน" พาไปทำต่อ
            // (เดิมปุ่มถูกปิดตาย เห็นแค่ข้อความ ไม่มีทางไปยืนยันตัวตนจากหน้านี้)
            title={needsKyc ? 'ยืนยันตัวตนเพื่อเริ่มรับงาน' : 'เริ่มรับงาน'}
            icon={needsKyc ? 'identification-card' : 'power'}
            variant="primary"
            size="lg"
            fullWidth
            disabled={!rider.can_go_online && !needsKyc}
            onPress={handleGoOnline}
            loadingText="กำลังเปิดรับงาน..."
            style={styles.block}
          />
        </TourTarget>
      )}
      {(rider.status === 'pending' || canReapply) && docsMissing > 0 && (
        <TourTarget id="rider.app.upload-docs">
          <Button3D
            title={`อัปโหลดเอกสาร (${docsDone}/${docsRequired})`}
            icon="upload-simple"
            size="lg"
            fullWidth
            onPress={() => router.push('/rider-documents' as never)}
            style={styles.block}
          />
        </TourTarget>
      )}
      {todo.kyc !== 'none' && (
        <TourTarget id="rider.app.verify">
          <Button3D
            title={todo.kyc === 'reviewing' ? 'ดูสถานะการยืนยันตัวตน' : 'ยืนยันตัวตน'}
            icon="identification-card"
            variant={docsMissing > 0 ? 'secondary' : 'primary'}
            size="lg"
            fullWidth
            onPress={() => router.push(ekycPathFor('rider', todo.kyc === 'reviewing' ? 'pending' : 'none') as never)}
            style={styles.block}
          />
        </TourTarget>
      )}
      {(canReapply || rider.status === 'pending') && !showForm && (
        <TourTarget id="rider.app.reapply">
          <Button3D
            title={canReapply ? 'แก้ไขแล้วส่งใบสมัครใหม่' : 'แก้ไขใบสมัคร'}
            icon="pencil-simple"
            variant="secondary"
            fullWidth
            onPress={() => setShowForm(true)}
            style={styles.block}
          />
        </TourTarget>
      )}
      {showForm && (
        <RiderRegisterForm
          rider={rider}
          defaultName={user?.name}
          defaultPhone={user?.phone}
          onDone={handleRegistered}
          onCancel={() => setShowForm(false)}
        />
      )}
      {rider.status === 'suspended' && (
        <TourTarget id="rider.app.contact">
          <Button3D
            title="ติดต่อทีมงาน"
            icon="chat-circle-dots"
            variant="secondary"
            fullWidth
            onPress={() => router.push('/support' as never)}
            style={styles.block}
          />
        </TourTarget>
      )}

      {/* ---------- แบนเนอร์แคมเปญไรเดอร์ ---------- */}
      {isApproved && (
        <View style={styles.bleed}>
          <BannerSlider placement="rider" height={148} refreshKey={bannerKey} />
        </View>
      )}

      {/* ---------- รายได้วันนี้ ---------- */}
      {isApproved && (
        <>
          <SectionHeader
            title="รายได้วันนี้"
            actionLabel="ดูทั้งหมด"
            onAction={() => router.push('/rider-earnings' as never)}
            style={styles.section}
          />
          <TourTarget id="rider.app.today" style={styles.grid}>
            <StatTile
              label="รายได้วันนี้"
              icon="money"
              tone="gold"
              loading={earningsLoading && !earnings}
              value={<PriceText amount={earnings?.gross_earnings ?? 0} size="lg" tone="gold" />}
              onPress={() => router.push('/rider-earnings' as never)}
              style={styles.gridItem}
            />
            <StatTile
              label="ส่งสำเร็จวันนี้"
              icon="package"
              tone="success"
              loading={earningsLoading && !earnings}
              value={earnings?.completed_jobs ?? 0}
              caption="งาน"
              style={styles.gridItem}
            />
            <StatTile
              label="ยอดในกระเป๋า"
              icon="wallet"
              tone="info"
              value={<PriceText amount={rider.wallet_balance} size="lg" />}
              onPress={() => router.push('/(tabs)/wallet' as never)}
              style={styles.gridItem}
            />
            <StatTile
              label="วงเงินรับงานเก็บเงินปลายทาง"
              icon="coins"
              tone="warning"
              value={<PriceText amount={rider.cod_credit_available} size="lg" />}
              style={styles.gridItem}
            />
          </TourTarget>
        </>
      )}

      {/* ---------- ชวนอบรมไรเดอร์ (ห้องเรียน · ไม่บังคับ — ผ่านแล้ว/ยังไม่มีหลักสูตร = ซ่อนเอง) ---------- */}
      <TrainingInviteCard role="rider" style={styles.section} />
      <GuideInviteCard role="rider" />

      {/* ---------- เมนูลัด ---------- */}
      <SectionHeader title="เมนูไรเดอร์" style={styles.section} />
      <TourTarget id="rider.app.menu" style={styles.grid}>
        {isApproved && (
          <ActionTile icon="list" title="งานใกล้ฉัน" caption="ดูงานที่รอคนรับ" onPress={() => router.push('/rider-jobs' as never)} />
        )}
        {isApproved && isBusy && (
          <ActionTile icon="navigation-arrow" title="งานปัจจุบัน" caption="ขั้นตอนและนำทาง" onPress={openJob} highlight />
        )}
        {isApproved && (
          <ActionTile icon="chart-bar" title="รายได้ & ประวัติ" caption="สรุปรายวัน รายเดือน" onPress={() => router.push('/rider-earnings' as never)} />
        )}
        {isApproved && (
          <ActionTile
            icon="calculator"
            title="ลองคิดค่าส่ง"
            caption="สูตรจริง เปิดบนเว็บไซต์"
            onPress={() => {
              openWebsite('/user/rider/fee-simulator').catch(() => {});
            }}
          />
        )}
        <ActionTile
          icon="identification-card"
          title="เอกสาร"
          caption={docsMissing > 0 ? `ยังขาด ${docsMissing} รายการ` : rider.documents_pending_review ? 'รอทีมงานตรวจ' : 'ครบแล้ว'}
          onPress={() => router.push('/rider-documents' as never)}
          highlight={docsMissing > 0}
        />
        {isApproved && (
          <ActionTile
            icon="sliders-horizontal"
            title="ตั้งค่าไรเดอร์"
            caption="ยานพาหนะ งานที่อยากรับ"
            onPress={() => router.push('/rider-settings' as never)}
          />
        )}
        {isFeatureEnabled('SERVICES_ENABLED') && (
          <ActionTile
            icon="gear-six"
            title="รับงานช่างด้วย"
            caption="ซ่อมแอร์ ไฟ ประปา แม่บ้าน นวด"
            onPress={() => router.push('/provider' as never)}
          />
        )}
      </TourTarget>

      {/* ---------- 📦 งานส่งของด่วนของร้านค้าออนไลน์ ---------- */}
      {isApproved && (
        <TourTarget id="rider.app.courier">
          <ParcelCourierCard courier={data?.courier} onChanged={() => load('silent')} />
        </TourTarget>
      )}

      {/* ---------- 🛡️ เงินประกันไรเดอร์ (เลือกยอดหักต่อบิล · เติมเอง · ครบแล้วสีเขียว) ---------- */}
      {isApproved && (
        <TourTarget id="rider.app.deposit">
          <RiderDepositCard deposit={rider.deposit} onChanged={() => load('silent')} />
        </TourTarget>
      )}

      {/* ---------- ตำแหน่ง & ความเป็นส่วนตัว ---------- */}
      <SectionHeader
        title="ตำแหน่ง & ความเป็นส่วนตัว"
        subtitle="ใช้ตำแหน่งเฉพาะตอนออนไลน์หรือกำลังส่งงาน"
        style={styles.section}
      />
      <TourTarget id="rider.app.location">
        <Card3D padding={spacing.md} style={styles.block}>
          {gpsOff && (
            <Pressable
              onPress={() => Linking.openSettings().catch(() => {})}
              style={[styles.gpsOff, { backgroundColor: colors.dangerSoft }]}
              accessibilityRole="button"
            >
              <Icon name="warning" size={16} color={colors.danger} weight="fill" />
              <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>GPS ของเครื่องปิดอยู่ — แตะเพื่อเปิดในตั้งค่า</Text>
            </Pressable>
          )}
          <PermissionRow
            icon="map-pin"
            title="ตำแหน่งขณะใช้แอป"
            description="จำเป็นสำหรับเริ่มรับงานและนำทาง"
            granted={fgGranted}
            onPress={() => flow.ensureForeground().then(() => load('silent'))}
          />
          <PermissionRow
            icon="handshake"
            title="แชร์ตำแหน่งให้ลูกค้าระหว่างส่ง"
            description="ลูกค้าเห็นเฉพาะออเดอร์ที่คุณกำลังส่ง ต้องยอมรับก่อนรับงานแรก"
            granted={consentGiven}
            actionLabel="ยอมรับ"
            onPress={() => flow.requestConsent().then(() => load('silent'))}
          />
          {consentGiven && (
            <Button3D
              title="ถอนความยินยอม"
              size="sm"
              variant="ghost"
              loading={withdrawing}
              loadingText="กำลังถอน…"
              onPress={handleWithdrawConsent}
              style={styles.revoke}
              accessibilityHint="ลูกค้าจะไม่เห็นตำแหน่งของคุณอีก และต้องยอมรับใหม่ก่อนรับงาน"
            />
          )}
          <PermissionRow
            icon="broadcast"
            title="ติดตามต่อแม้ปิดหน้าจอ"
            description={
              Platform.OS === 'android'
                ? 'ช่วงมีงาน แอปส่งตำแหน่งต่อให้เองผ่านแจ้งเตือนที่ค้างบนเครื่อง และหยุดเมื่อจบงาน (อย่าปัดแอปทิ้ง)'
                : bgGranted
                  ? 'ทำงานเฉพาะช่วงมีงาน และหยุดเองเมื่อจบงาน'
                  : 'ไม่บังคับ — ถ้าไม่เปิด ตำแหน่งจะหยุดส่งเมื่อปิดหน้าจอหรือสลับแอป และระบบอาจคืนงานให้คนอื่น'
            }
            granted={Platform.OS === 'android' ? fgGranted : bgGranted}
            optional
            actionLabel="ตั้งค่า"
            onPress={
              fgGranted && Platform.OS === 'ios' // Android ไม่มีสิทธิ์เพิ่มให้ขอ
                ? () => flow.offerBackground({ force: true }).then(() => load('silent')) // มีงานอยู่ → สลับไปติดตามแบบเบื้องหลัง
                : undefined
            }
          />
          {isBusy && (
            <Text style={[typography.caption, styles.trackingNote, { color: colors.textMuted }]}>
              {trackingMode === 'background'
                ? 'กำลังแชร์ตำแหน่งงานปัจจุบัน (ทำงานแม้ปิดหน้าจอ)'
                : trackingMode === 'foreground'
                  ? 'กำลังแชร์ตำแหน่งงานปัจจุบัน (เฉพาะตอนเปิดแอป)'
                  : 'ยังไม่ได้แชร์ตำแหน่งงานปัจจุบัน — เปิดสิทธิ์ตำแหน่งก่อนนะ'}
            </Text>
          )}
        </Card3D>
      </TourTarget>

      {/* ---------- ข้อมูลบัญชี ---------- */}
      {isApproved && (
        <>
          <SectionHeader title="ผลงานของฉัน" style={styles.section} />
          <TourTarget id="rider.app.stats" style={styles.grid}>
            <StatTile
              label="คะแนน"
              icon="star"
              tone="gold"
              value={rider.rating_count > 0 ? num(rider.rating).toFixed(1) : '-'}
              caption={rider.rating_count > 0 ? `จาก ${num(rider.rating_count).toLocaleString('th-TH')} รีวิว` : 'ยังไม่มีรีวิว'}
              style={styles.gridItem}
            />
            <StatTile
              label="ส่งสำเร็จทั้งหมด"
              icon="flag"
              tone="success"
              value={rider.completed_jobs}
              caption={rider.total_jobs > 0 ? `สำเร็จ ${Math.round(num(rider.completion_rate))}%` : undefined}
              style={styles.gridItem}
            />
            {/* หัวใจจากลูกค้า (ไรเดอร์รอบ 2 — server รุ่นเก่าไม่ส่งมา = ไม่แสดง) */}
            {typeof rider.hearts_count === 'number' && (
              <StatTile
                label="หัวใจจากลูกค้า"
                icon="heart"
                tone="danger"
                value={Math.max(0, Math.round(rider.hearts_count)).toLocaleString('th-TH')}
                caption="ลูกค้าประจำเรียกคุณได้โดยตรง"
                onPress={() => router.push('/rider-settings' as never)}
                style={styles.gridItem}
              />
            )}
          </TourTarget>
        </>
      )}

      {isApproved && (
        <View style={styles.webBox}>
          <Text style={[typography.caption, styles.center, { color: colors.textMuted }]}>
            เปลี่ยนยานพาหนะ เบอร์ติดต่อ รัศมีและประเภทงานที่อยากรับ
          </Text>
          <Button3D
            title="ตั้งค่าไรเดอร์"
            icon="sliders-horizontal"
            variant="secondary"
            fullWidth
            onPress={() => router.push('/rider-settings' as never)}
          />
        </View>
      )}

      {/* ใช้โหมดอื่นอยู่ → ชวนเปลี่ยนมาใช้โหมดไรเดอร์เป็นหลัก */}
      {isApproved && <WorkModeBar mode="rider" style={styles.workMode} />}

      {flow.element}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  center: {
    textAlign: 'center',
  },
  block: {
    marginBottom: spacing.lg,
  },
  gapTop: {
    marginTop: spacing.sm,
  },
  workMode: {
    marginTop: spacing.lg,
  },
  alignStart: {
    alignSelf: 'flex-start',
  },
  section: {
    marginTop: spacing.sm,
    marginBottom: spacing.md,
  },
  bleed: {
    marginHorizontal: -spacing.screen,
    marginBottom: spacing.md,
  },
  heroInner: {
    padding: spacing.xl,
    paddingTop: spacing.xxl,
    gap: spacing.xs,
    borderTopLeftRadius: radii.xl,
    borderTopRightRadius: radii.xl,
    overflow: 'hidden',
  },
  heroArt: {
    position: 'absolute',
    right: -6,
    top: -4,
  },
  heroText: {
    maxWidth: '72%',
  },
  benefits: {
    padding: spacing.lg,
    gap: spacing.md,
  },
  benefitRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  benefitIcon: {
    width: 38,
    height: 38,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
  },
  statusInner: {
    padding: spacing.lg + 2,
    gap: spacing.sm,
    borderRadius: 24,
  },
  statusRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  statusIcon: {
    width: 58,
    height: 58,
    borderRadius: 20,
    alignItems: 'center',
    justifyContent: 'center',
  },
  blockNote: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderRadius: radii.md,
    padding: spacing.sm + 2,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.md,
    marginBottom: spacing.lg,
  },
  gridItem: {
    flexBasis: '47%',
    flexGrow: 1,
  },
  tile: {
    flexBasis: '47%',
    flexGrow: 1,
    minHeight: 112,
  },
  tileIconBox: {
    width: 42,
    height: 42,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: spacing.sm,
  },
  permRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.md,
    borderBottomWidth: StyleSheet.hairlineWidth,
  },
  permIcon: {
    width: 42,
    height: 42,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  gpsOff: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderRadius: radii.md,
    padding: spacing.sm + 2,
    marginBottom: spacing.xs,
  },
  trackingNote: {
    marginTop: spacing.md,
  },
  revoke: {
    alignSelf: 'flex-end',
    marginTop: spacing.xs,
  },
  webBox: {
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
});
