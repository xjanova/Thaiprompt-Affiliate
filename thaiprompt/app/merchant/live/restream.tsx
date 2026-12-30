/**
 * ส่งต่อไลฟ์ไปแพลตฟอร์มอื่น (ร้านของฉัน › ไลฟ์สด) — GET /seller/live/restream
 *
 * ไลฟ์ครั้งเดียวออกหลายที่: ภาพจากไลฟ์ในแอปถูกส่งต่อไปยังบัญชี Facebook / YouTube / TikTok ของร้านเอง
 * (ตรงกับหน้าเว็บ /seller/live/restream)
 * - บริการยังไม่เปิด (billing.enabled=false) → การ์ดอธิบาย แล้วจบแค่นั้น
 * - ค่าบริการ: ฟรี / คิดตามนาที (หักกระเป๋าเงินทุก block_minutes นาที) / แพ็กรายวัน (ซื้อ/ต่ออายุได้ — ถามยืนยันก่อน)
 *   + ยอดกระเป๋าเงิน + ส่งต่อพร้อมกันได้กี่ปลายทางต่อไลฟ์
 * - ส่งต่อได้เฉพาะไลฟ์ที่ส่งภาพผ่าน OBS / Larix (RTMPS) — กล้องมือถือในแอป (WebRTC) ส่งต่อไม่ได้
 * - ปลายทางของร้าน (สูงสุด 10): สวิตช์เปิด/ปิด (บันทึกทันที พลาด = คืนค่าเดิม) · แก้ไข · ลบ (ถามก่อน)
 * - เพิ่ม/แก้ปลายทางในแผ่นล่าง RestreamDestinationSheet
 * - ดึงลงเพื่อรีเฟรช · กลับมาหน้านี้ (เช่น หลังเติมเงิน) โหลดใหม่เงียบๆ · โหลดใหม่พลาด = รายการเดิมค้างบนจอ
 *
 * ⚠️ คีย์สตรีมเป็นความลับ: กรอกในแผ่นล่างเท่านั้น (ล้างทิ้งเมื่อปิดแผ่น) · server ส่งกลับแค่ 4 ตัวท้าย
 *    ห้าม log / ห้ามใส่ใน Alert / route param / ที่เก็บในเครื่อง · ระหว่างเปิดแผ่นกันแคปหน้าจอ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, StyleSheet, Switch, View, type AlertButton } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { Button3D, Card3D, EmptyState, Icon, Pill, Screen, SectionHeader, resultHaptic, type IconName } from '@/components/ui';
import { IconTile, NoticeBanner } from '@/components/merchant';
import { ProductListSkeleton, SellerGateNotice, isGateFailure } from '@/components/seller';
import {
  alertLiveFailure,
  billingDescription,
  formatClock,
  formatDayShort,
  formatMoney,
  parseIso,
  platformLabel,
} from '@/components/merchant/live';
import { RESTREAM_PLATFORM_LOOK, RestreamDestinationSheet } from '@/components/merchant/live/RestreamDestinationSheet';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { useAuthStore } from '@/stores/authStore';
import type { ApiFailure } from '@/services/api/client';
import {
  buyRestreamPass,
  deleteRestreamDestination,
  getSellerRestream,
  saveRestreamDestination,
  type RestreamBilling,
  type RestreamDestination,
  type RestreamDestinationInput,
  type SellerRestreamInfo,
} from '@/services/api/sellerLiveApi';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, radii, spacing, typography, type Tone } from '@/theme';

/** บันทึกปลายทางได้สูงสุด (LiveRestreamService::saveDestination) */
const MAX_DESTINATIONS = 10;

/** code ที่แปลว่าข้อมูลบนจอเก่าแล้ว (ปิดบริการ / ปลายทางหาย / เปลี่ยนโหมดคิดเงิน) → โหลดใหม่เงียบๆ */
const STALE_CODES = ['RESTREAM_DISABLED', 'LIVE_NOT_FOUND', 'LIVE_INVALID_STATE'];

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; data: SellerRestreamInfo }
  | { kind: 'gate'; failure: ApiFailure }
  | { kind: 'error'; message: string };

type RowBusy = 'toggle' | 'delete';

/** "18 ธ.ค. 2569 เวลา 14:30 น." (ตามนาฬิกาเครื่อง ปี พ.ศ.) */
const formatThaiDateTime = (iso: string | null): string | null => {
  const d = parseIso(iso);
  if (!d) return null;
  return `${formatDayShort(d)} ${d.getFullYear() + 543} เวลา ${formatClock(iso)} น.`;
};

const billingBadge = (b: RestreamBilling): { label: string; tone: Tone } => {
  if (b.mode === 'per_minute') return { label: `${formatMoney(b.rate_per_minute)}/นาที`, tone: 'info' };
  if (b.mode === 'pass') return { label: `แพ็ก ${b.pass_days} วัน`, tone: 'gold' };
  return { label: 'ฟรี', tone: 'success' };
};

function SellerLiveRestreamScreenContent() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const [rowBusy, setRowBusy] = useState<Record<number, RowBusy>>({});
  const [buying, setBuying] = useState(false);
  const [sheetOpen, setSheetOpen] = useState(false);
  // ปลายทางที่กำลังแก้ (null = เพิ่มใหม่) — ค้างค่าไว้ระหว่างแผ่นกำลังเลื่อนปิด ไม่ให้หัวแผ่นเปลี่ยนกลางทาง
  const [sheetTarget, setSheetTarget] = useState<RestreamDestination | null>(null);

  const mountedRef = useRef(true);
  const loadingRef = useRef(false);
  /** เคยโหลดสำเร็จแล้ว (มีข้อมูลบนจอ) */
  const loadedOkRef = useRef(false);
  /** กันกดซ้ำต่อแถว (สวิตช์ / ลบ) */
  const rowBusyRef = useRef<Set<number>>(new Set());
  const buyingRef = useRef(false);
  /**
   * นับการแก้ข้อมูล — ขยับตอนเริ่มและตอนจบทุกครั้ง
   * ผลโหลดที่เริ่มก่อน/ระหว่างแก้ข้อมูลอาจเก่ากว่าบนจอ → ทิ้งไป (ไม่ให้สวิตช์เด้งกลับ)
   */
  const mutationSeqRef = useRef(0);

  // ระหว่างเปิดแผ่นกรอกคีย์สตรีม → กันแคป/อัดหน้าจอ
  useSensitiveScreen('live-restream', sheetOpen);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async (mode: 'initial' | 'silent' | 'refresh') => {
    if (loadingRef.current) return;
    loadingRef.current = true;
    if (mode === 'refresh') setRefreshing(true);
    const seq = mutationSeqRef.current;
    const res = await getSellerRestream();
    loadingRef.current = false;
    if (!mountedRef.current) return;
    if (mode === 'refresh') setRefreshing(false);
    if (res.success) {
      loadedOkRef.current = true;
      setState((prev) => (prev.kind === 'ready' && seq !== mutationSeqRef.current ? prev : { kind: 'ready', data: res.data }));
    } else if (isGateFailure(res)) {
      setSheetOpen(false);
      setState({ kind: 'gate', failure: res });
    } else {
      // มีข้อมูลบนจออยู่แล้วแต่โหลดใหม่พลาด (เน็ตสะดุด) → ข้อมูลเดิมค้างไว้ · ดึงลงเองแล้วพลาด = บอกเหตุผล
      setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
      if (mode === 'refresh' && loadedOkRef.current) Alert.alert('รีเฟรชไม่สำเร็จ', res.message);
    }
  }, []);

  // เข้าหน้า/กลับมาจากหน้าอื่น (เช่น เติมเงิน) → โหลดใหม่ (ครั้งแรกโชว์โครงกระพริบ ครั้งต่อไปเงียบ)
  const focusedOnceRef = useRef(false);
  useFocusEffect(
    useCallback(() => {
      if (!isAuthenticated) return;
      load(focusedOnceRef.current ? 'silent' : 'initial');
      focusedOnceRef.current = true;
    }, [isAuthenticated, load])
  );

  const onRefresh = () => load('refresh');

  // ---------- ตัวช่วยแก้ข้อมูลบนจอ ----------
  const updateData = (fn: (d: SellerRestreamInfo) => SellerRestreamInfo) =>
    setState((prev) => (prev.kind === 'ready' ? { kind: 'ready', data: fn(prev.data) } : prev));

  const patchDestination = (id: number, patch: Partial<RestreamDestination>) =>
    updateData((d) => ({ ...d, destinations: d.destinations.map((x) => (x.id === id ? { ...x, ...patch } : x)) }));

  const markRow = (id: number, busy: RowBusy | null) => {
    if (busy) rowBusyRef.current.add(id);
    else rowBusyRef.current.delete(id);
    setRowBusy((prev) => {
      const next = { ...prev };
      if (busy) next[id] = busy;
      else delete next[id];
      return next;
    });
  };

  /**
   * ผลล้มเหลวที่ต้องจัดการระดับหน้า — true = จัดการแล้ว (ไม่ต้องแจ้งซ้ำ)
   * ด่านผู้ขาย → การ์ดด่าน · ข้อมูลเก่า (ปิดบริการ/ปลายทางหาย) → โหลดใหม่เงียบๆ แล้วแจ้งตามปกติ
   */
  const handlePageFailure = (res: ApiFailure): boolean => {
    if (isGateFailure(res)) {
      setSheetOpen(false);
      setState({ kind: 'gate', failure: res });
      return true;
    }
    if (STALE_CODES.includes(res.code)) load('silent');
    return false;
  };

  // ---------- เปิด/ปิดปลายทาง (บันทึกทันที พลาด = คืนค่าเดิม) ----------
  const toggleActive = async (d: RestreamDestination, next: boolean) => {
    if (rowBusyRef.current.has(d.id)) return;
    markRow(d.id, 'toggle');
    mutationSeqRef.current += 1;
    patchDestination(d.id, { is_active: next });
    const res = await saveRestreamDestination({ is_active: next }, d.id);
    mutationSeqRef.current += 1;
    rowBusyRef.current.delete(d.id);
    if (!mountedRef.current) return;
    markRow(d.id, null);
    if (res.success) {
      patchDestination(d.id, res.data);
      return;
    }
    patchDestination(d.id, { is_active: d.is_active });
    resultHaptic('error');
    if (handlePageFailure(res)) return;
    Alert.alert(next ? 'เปิดใช้ปลายทางไม่สำเร็จ' : 'ปิดปลายทางไม่สำเร็จ', res.message);
  };

  // ---------- ลบปลายทาง (ถามก่อน) ----------
  const removeDestination = async (d: RestreamDestination) => {
    if (rowBusyRef.current.has(d.id)) return;
    markRow(d.id, 'delete');
    mutationSeqRef.current += 1;
    const res = await deleteRestreamDestination(d.id);
    mutationSeqRef.current += 1;
    rowBusyRef.current.delete(d.id);
    if (!mountedRef.current) return;
    markRow(d.id, null);
    if (res.success) {
      resultHaptic('success');
      updateData((data) => ({ ...data, destinations: data.destinations.filter((x) => x.id !== d.id) }));
      return;
    }
    resultHaptic('error');
    if (handlePageFailure(res)) return;
    Alert.alert('ลบปลายทางไม่สำเร็จ', res.message);
  };

  const confirmDelete = (d: RestreamDestination) => {
    if (rowBusyRef.current.has(d.id)) return;
    Alert.alert('ลบปลายทาง', `ลบปลายทาง "${d.label}" ใช่ไหม?\nถ้าจะใช้อีกครั้งต้องเพิ่มใหม่และวางคีย์สตรีมอีกครั้ง`, [
      { text: 'ยกเลิก', style: 'cancel' },
      { text: 'ลบ', style: 'destructive', onPress: () => void removeDestination(d) },
    ]);
  };

  // ---------- เพิ่ม/แก้ปลายทาง ----------
  const openSheet = (target: RestreamDestination | null, count: number) => {
    if (!target && count >= MAX_DESTINATIONS) {
      Alert.alert('ปลายทางเต็มแล้ว', `บันทึกปลายทางได้สูงสุด ${MAX_DESTINATIONS} รายการ กรุณาลบรายการที่ไม่ใช้ก่อน`);
      return;
    }
    setSheetTarget(target);
    setSheetOpen(true);
  };

  const submitDestination = async (input: RestreamDestinationInput): Promise<ApiFailure | null> => {
    const target = sheetTarget;
    mutationSeqRef.current += 1;
    const res = await saveRestreamDestination(input, target?.id);
    mutationSeqRef.current += 1;
    if (!mountedRef.current) return null;
    if (res.success) {
      resultHaptic('success');
      const saved = res.data;
      updateData((d) => ({
        ...d,
        destinations: target
          ? d.destinations.map((x) => (x.id === saved.id ? saved : x))
          : [...d.destinations.filter((x) => x.id !== saved.id), saved],
      }));
      setSheetOpen(false);
      return null;
    }
    if (isGateFailure(res)) {
      handlePageFailure(res);
      return null;
    }
    if (target && res.code === 'LIVE_NOT_FOUND') {
      // ปลายทางถูกลบจากเครื่องอื่น/หน้าเว็บไปแล้ว
      setSheetOpen(false);
      Alert.alert('ไม่พบปลายทางนี้', 'ปลายทางนี้อาจถูกลบไปแล้ว ระบบโหลดรายการใหม่ให้');
      load('silent');
      return null;
    }
    handlePageFailure(res);
    return res;
  };

  // ---------- ซื้อ/ต่ออายุแพ็กส่งต่อ (ถามยืนยันก่อน) ----------
  const buyPass = async () => {
    if (buyingRef.current) return;
    buyingRef.current = true;
    setBuying(true);
    mutationSeqRef.current += 1;
    const res = await buyRestreamPass();
    mutationSeqRef.current += 1;
    buyingRef.current = false;
    if (!mountedRef.current) return;
    setBuying(false);
    if (res.success) {
      resultHaptic('success');
      updateData((d) => ({ ...d, billing: res.data }));
      const until = formatThaiDateTime(res.data.pass_expires_at);
      Alert.alert('ซื้อแพ็กส่งต่อไลฟ์แล้ว', until ? `ส่งต่อไลฟ์ได้ถึง ${until}` : 'ส่งต่อไลฟ์ได้แล้ว');
      return;
    }
    resultHaptic('error');
    if (handlePageFailure(res)) return;
    alertLiveFailure('ซื้อแพ็กไม่สำเร็จ', res);
  };

  const confirmBuyPass = (b: RestreamBilling) => {
    if (buyingRef.current) return;
    const renew = b.has_pass;
    const short = b.wallet_balance < b.pass_price;
    const until = formatThaiDateTime(b.pass_expires_at);
    const lines = [
      `แพ็กส่งต่อไลฟ์ ${b.pass_days} วัน ราคา ${formatMoney(b.pass_price)}`,
      'หักจากกระเป๋าเงินของคุณ',
      `ยอดกระเป๋าเงินตอนนี้ ${formatMoney(b.wallet_balance)}`,
    ];
    if (renew && until) lines.push(`วันใช้งานนับต่อจากแพ็กเดิม (หมดอายุ ${until})`);
    if (short) lines.push('ยอดในกระเป๋าไม่พอ เติมเงินก่อนนะ');
    const buttons: AlertButton[] = [{ text: 'ยกเลิก', style: 'cancel' }];
    if (short) buttons.push({ text: 'เติมเงิน', onPress: () => router.push('/wallet-topup' as never) });
    buttons.push({ text: renew ? 'ต่ออายุแพ็ก' : 'ซื้อแพ็ก', onPress: () => void buyPass() });
    Alert.alert(renew ? 'ต่ออายุแพ็กส่งต่อไลฟ์' : 'ซื้อแพ็กส่งต่อไลฟ์', lines.join('\n'), buttons);
  };

  // ---------- หน้าจอ ----------
  const title = 'ส่งต่อไลฟ์';
  const subtitle = 'Facebook · YouTube · TikTok';

  if (!isAuthenticated) {
    return (
      <Screen title={title} scroll={false}>
        <EmptyState
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบด้วยบัญชีร้านค้าเพื่อตั้งค่าการส่งต่อไลฟ์"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  if (state.kind === 'loading') {
    return (
      <Screen title={title} subtitle={subtitle}>
        <ProductListSkeleton count={3} />
      </Screen>
    );
  }

  if (state.kind === 'gate') {
    return (
      <Screen title={title} subtitle={subtitle} refreshing={refreshing} onRefresh={onRefresh}>
        <SellerGateNotice failure={state.failure} />
      </Screen>
    );
  }

  if (state.kind === 'error') {
    return (
      <Screen title={title} subtitle={subtitle} refreshing={refreshing} onRefresh={onRefresh}>
        <EmptyState variant="error" message={state.message} actionLabel="ลองใหม่" onAction={() => load('refresh')} />
      </Screen>
    );
  }

  const { billing, destinations, platform_default_urls: defaultUrls } = state.data;

  // บริการยังไม่เปิด → อธิบายแล้วจบ (ตรงกับหน้าเว็บ)
  if (!billing.enabled) {
    return (
      <Screen title={title} subtitle={subtitle} refreshing={refreshing} onRefresh={onRefresh}>
        <TourTarget id="shop.restream-app.off">
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.rowTop}>
            <IconTile icon="share-network" tone="warning" />
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>บริการส่งต่อไลฟ์ยังไม่เปิดให้บริการ</Text>
              <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
                เมื่อเปิดแล้ว ร้านจะเพิ่มบัญชี Facebook / YouTube / TikTok ไว้ที่หน้านี้ แล้วไลฟ์ครั้งเดียวออกหลายที่ได้
              </Text>
            </View>
          </View>
          <Button3D
            title="กลับไปหน้าไลฟ์สด"
            icon="broadcast"
            variant="secondary"
            fullWidth
            onPress={() => (router.canGoBack() ? router.back() : router.replace('/merchant/live' as never))}
            style={styles.gapMd}
          />
        </Card3D>
        </TourTarget>
      </Screen>
    );
  }

  const count = destinations.length;
  const badge = billingBadge(billing);
  const passUntil = billing.has_pass ? formatThaiDateTime(billing.pass_expires_at) : null;

  return (
    <Screen title={title} subtitle={subtitle} refreshing={refreshing} onRefresh={onRefresh}>
      <Text style={[typography.bodySm, styles.intro, { color: colors.textMuted }]}>
        ไลฟ์ครั้งเดียวออกหลายที่ — ภาพจากไลฟ์ในแอปถูกส่งต่อไปยังบัญชี Facebook / YouTube / TikTok ของร้านเอง
      </Text>

      <TourTarget id="shop.restream-app.notice">
      <NoticeBanner
        tone="info"
        text="ส่งต่อได้เฉพาะไลฟ์ที่ส่งภาพผ่านโปรแกรม OBS / Larix (โหมด RTMPS) เท่านั้น — ไลฟ์จากกล้องมือถือในแอป (WebRTC) ส่งต่อไม่ได้ · เลือกปลายทางตอนกดเริ่มไลฟ์ที่หน้าควบคุมไลฟ์"
        style={styles.block}
      />
      </TourTarget>

      {/* ค่าบริการ */}
      <TourTarget id="shop.restream-app.billing">
      <Card3D padding={spacing.lg} style={styles.block}>
        <View style={styles.rowCenter}>
          <IconTile icon="credit-card" tone="gold" />
          <View style={styles.flex}>
            <Text style={[typography.h3, { color: colors.textStrong }]}>ค่าบริการ</Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>คิดจากกระเป๋าเงินของร้าน</Text>
          </View>
          <Pill label={badge.label} tone={badge.tone} size="md" />
        </View>

        <Text style={[typography.bodySm, styles.gapMd, { color: colors.textStrong }]}>{billingDescription(billing)}</Text>
        {billing.mode === 'per_minute' && billing.rate_per_minute > 0 && (
          <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
            ก่อนเริ่มส่งต่อ ต้องมีเงินในกระเป๋าอย่างน้อย {formatMoney(billing.rate_per_minute * billing.block_minutes)} ต่อ 1 ปลายทาง ·
            ตัวอย่าง: ส่งต่อ 1 ปลายทาง นาน 1 ชม. ≈ {formatMoney(billing.rate_per_minute * 60)}
          </Text>
        )}

        <View style={[styles.statRow, { borderTopColor: colors.divider }]}>
          <StatItem icon="share-network" label="ส่งต่อพร้อมกันสูงสุด" value={`${billing.max_targets} ปลายทาง/ไลฟ์`} />
          <StatItem icon="wallet" label="ยอดกระเป๋าเงิน" value={formatMoney(billing.wallet_balance)} />
        </View>

        {billing.mode === 'pass' && (
          <View style={[styles.passBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
            <View style={styles.rowCenter}>
              <Icon name="ticket" size={18} color={billing.has_pass ? colors.success : colors.warning} />
              <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>
                {billing.has_pass ? (passUntil ? `แพ็กใช้ได้ถึง ${passUntil}` : 'มีแพ็กที่ใช้งานได้') : 'ยังไม่มีแพ็ก'}
              </Text>
            </View>
            {!billing.has_pass && (
              <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
                ต้องมีแพ็กที่ยังไม่หมดอายุก่อน จึงจะเลือกปลายทางตอนเริ่มไลฟ์ได้
              </Text>
            )}
            <Button3D
              title={`${billing.has_pass ? 'ต่ออายุแพ็ก' : 'ซื้อแพ็ก'} ${formatMoney(billing.pass_price)}`}
              icon="ticket"
              fullWidth
              loading={buying}
              loadingText="กำลังซื้อแพ็ก…"
              disabled={buying}
              onPress={() => confirmBuyPass(billing)}
              style={styles.gapMd}
            />
          </View>
        )}

        {billing.mode !== 'free' && (
          <Button3D
            title="เติมเงินเข้ากระเป๋า"
            icon="wallet"
            variant="secondary"
            size="sm"
            fullWidth
            onPress={() => router.push('/wallet-topup' as never)}
            style={styles.gapMd}
          />
        )}
      </Card3D>
      </TourTarget>

      {/* ปลายทางของร้าน */}
      <TourTarget id="shop.restream-app.list">
      <SectionHeader
        title="ปลายทางของร้าน"
        subtitle={`${count}/${MAX_DESTINATIONS} รายการ · ปิดสวิตช์ = ไม่ให้เลือกตอนเริ่มไลฟ์`}
        icon="target"
        actionLabel={count > 0 && count < MAX_DESTINATIONS ? 'เพิ่ม' : undefined}
        onAction={count > 0 && count < MAX_DESTINATIONS ? () => openSheet(null, count) : undefined}
        style={styles.section}
      />

      {count === 0 ? (
        <EmptyState
          compact
          icon="share-network"
          title="ยังไม่มีปลายทาง"
          message="เพิ่มบัญชี Facebook / YouTube / TikTok ของร้าน แล้วเลือกปลายทางตอนกดเริ่มไลฟ์ในแอป"
          actionLabel="เพิ่มปลายทาง"
          onAction={() => openSheet(null, count)}
        />
      ) : (
        <>
          {destinations.map((d) => (
            <DestinationRow
              key={d.id}
              destination={d}
              busy={rowBusy[d.id] ?? null}
              onToggle={(next) => void toggleActive(d, next)}
              onEdit={() => openSheet(d, count)}
              onDelete={() => confirmDelete(d)}
            />
          ))}
          {count < MAX_DESTINATIONS ? (
            <Button3D
              title="เพิ่มปลายทาง"
              icon="plus"
              variant="secondary"
              fullWidth
              onPress={() => openSheet(null, count)}
              style={styles.gapSm}
            />
          ) : (
            <Text style={[typography.caption, styles.center, styles.gapSm, { color: colors.textMuted }]}>
              บันทึกครบ {MAX_DESTINATIONS} ปลายทางแล้ว ลบรายการที่ไม่ใช้ก่อนจึงจะเพิ่มใหม่ได้
            </Text>
          )}
        </>
      )}
      </TourTarget>

      <View style={styles.footRow}>
        <Icon name="lock" size={14} color={colors.textFaint} />
        <Text style={[typography.caption, styles.flex, { color: colors.textFaint }]}>
          คีย์สตรีมถูกเข้ารหัสก่อนเก็บ และไม่แสดงซ้ำในแอป (เห็นแค่ 4 ตัวท้าย)
        </Text>
      </View>

      <RestreamDestinationSheet
        visible={sheetOpen}
        destination={sheetTarget}
        defaultUrls={defaultUrls}
        onSubmit={submitDestination}
        onClose={() => setSheetOpen(false)}
      />
    </Screen>
  );
}

// =====================================================
// ชิ้นส่วนภายในหน้า
// =====================================================

const StatItem: React.FC<{ icon: IconName; label: string; value: string }> = ({ icon, label, value }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.statItem}>
      <View style={styles.statLabelRow}>
        <Icon name={icon} size={14} color={colors.textMuted} />
        <Text style={[typography.caption, { color: colors.textMuted }]}>{label}</Text>
      </View>
      <Text style={[typography.bodyStrong, styles.tabular, { color: colors.textStrong }]}>{value}</Text>
    </View>
  );
};

interface DestinationRowProps {
  destination: RestreamDestination;
  busy: RowBusy | null;
  onToggle: (next: boolean) => void;
  onEdit: () => void;
  onDelete: () => void;
}

/** แถวปลายทาง 1 รายการ: แพลตฟอร์ม · ชื่อเรียก · URL · คีย์ (4 ตัวท้าย) · สวิตช์ · แก้ไข/ลบ */
const DestinationRow: React.FC<DestinationRowProps> = ({ destination: d, busy, onToggle, onEdit, onDelete }) => {
  const { colors } = useTheme();
  const look = RESTREAM_PLATFORM_LOOK[d.platform];
  return (
    <Card3D padding={spacing.md} radius={radii.xl} style={[styles.card, { opacity: busy === 'delete' ? 0.55 : 1 }]}>
      <View style={styles.rowCenter}>
        <IconTile icon={look.icon} tone={d.is_active ? look.tone : 'neutral'} />
        <View style={styles.flex}>
          <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {d.label}
          </Text>
          <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
            {platformLabel(d.platform)} · {d.is_active ? 'ใช้งาน' : 'ปิดไว้'}
          </Text>
        </View>
        <Switch
          value={d.is_active}
          onValueChange={onToggle}
          disabled={busy !== null}
          trackColor={{ false: colors.border, true: colors.success }}
          thumbColor={colors.card}
          accessibilityLabel={`ใช้งานปลายทาง ${d.label}`}
        />
      </View>

      <View style={[styles.detailBox, { backgroundColor: colors.inset }]}>
        <View style={styles.detailRow}>
          <Icon name="globe" size={14} color={colors.textMuted} style={styles.detailIcon} />
          <Text numberOfLines={2} style={[typography.caption, styles.flex, { color: colors.textStrong }]}>
            {d.rtmp_url || '—'}
          </Text>
        </View>
        <View style={[styles.detailRow, styles.gapXs]}>
          <Icon name="key" size={14} color={colors.textMuted} style={styles.detailIcon} />
          <Text style={[typography.caption, styles.flex, styles.tabular, { color: colors.textStrong }]}>
            คีย์ {d.stream_key_masked}
          </Text>
        </View>
      </View>

      <View style={styles.actionRow}>
        <Button3D
          title="แก้ไข"
          icon="pencil-simple"
          variant="secondary"
          size="sm"
          disabled={busy !== null}
          onPress={onEdit}
          accessibilityLabel={`แก้ไขปลายทาง ${d.label}`}
          style={styles.flex}
        />
        <Button3D
          title="ลบ"
          icon="trash"
          variant="ghost"
          size="sm"
          loading={busy === 'delete'}
          loadingText="กำลังลบ…"
          disabled={busy !== null}
          onPress={onDelete}
          accessibilityLabel={`ลบปลายทาง ${d.label}`}
          textStyle={{ color: colors.danger }}
          style={styles.flex}
        />
      </View>
    </Card3D>
  );
};

/** build Play ปิดหน้านี้ (ลิงก์จากแจ้งเตือนหรือ Eve ยังพามาถึงได้) */
export default function SellerLiveRestreamScreen() {
  if (!isFeatureEnabled('LIVE_RESTREAM_ENABLED')) {
    return (
      <Screen title="ส่งต่อไลฟ์">
        <EmptyState title="ยังไม่มีในแอปรุ่นนี้" message="ไลฟ์ในแอปได้ตามปกติ" />
      </Screen>
    );
  }
  return <SellerLiveRestreamScreenContent />;
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  center: {
    textAlign: 'center',
  },
  tabular: {
    fontVariant: ['tabular-nums'],
  },
  intro: {
    marginBottom: spacing.md,
  },
  block: {
    marginBottom: spacing.lg,
  },
  rowTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
  },
  rowCenter: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapSm: {
    marginTop: spacing.sm,
  },
  gapMd: {
    marginTop: spacing.md,
  },
  statRow: {
    flexDirection: 'row',
    gap: spacing.md,
    marginTop: spacing.md,
    paddingTop: spacing.md,
    borderTopWidth: 1,
  },
  statItem: {
    flex: 1,
  },
  statLabelRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginBottom: 2,
  },
  passBox: {
    borderWidth: 1,
    borderRadius: radii.md,
    padding: spacing.md,
    marginTop: spacing.md,
  },
  section: {
    marginTop: spacing.sm,
    marginBottom: spacing.sm,
  },
  card: {
    marginBottom: spacing.sm,
  },
  detailBox: {
    borderRadius: radii.sm,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    marginTop: spacing.md,
  },
  detailRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  detailIcon: {
    marginTop: 1.5,
  },
  actionRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  footRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginTop: spacing.xl,
  },
});
