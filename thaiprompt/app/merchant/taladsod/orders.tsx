/**
 * ออเดอร์ร้านตลาดไทยพร้อม — GET /fresh-market/seller/orders?status= + POST /seller/orders/{id}/action
 *
 * - รีเฟรชเงียบๆ ทุก 15 วินาทีเฉพาะตอนเปิดหน้านี้ (หยุดเมื่อออกจากหน้า) + รีเฟรชทันทีเมื่อมีแจ้งเตือนออเดอร์
 * - ปุ่มตาม allowed_actions: รับออเดอร์ → เริ่มเตรียม → พร้อมส่ง/พร้อมรับ → ส่งมอบ (มารับเอง) · ยกเลิกต้องเลือกเหตุผล (DeclineReasonSheet)
 * - ออเดอร์ที่จ่ายแล้วแต่ร้านยกเลิกหรือไม่กดรับ = มีลิงก์ไปเรื่องที่แอดมินตรวจ
 * - กันกดซ้ำต่อออเดอร์ (กดสองปุ่มของออเดอร์เดียวกันพร้อมกันไม่ได้)
 * - ?status= เลือกแท็บ · ?focus=<id> ไฮไลต์ออเดอร์ที่มาจากแจ้งเตือน
 *
 * หน้าตา: แถบสลับร้าน + ชิปสถานะ (ใหม่ = ส้มเตือน) → คิวการ์ดออเดอร์ (FmOrderCard) ปุ่มขั้นถัดไปสีทอง
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import {
  fmSellerOrderAction,
  getFmSellerDashboard,
  getFmSellerOrder,
  getFmSellerOrders,
  type FmOrderFilter,
  type FmSellerAction,
  type FmSellerOrder,
} from '@/services/api/taladsodSellerApi';
import { getFmRiderCandidates } from '@/services/api/merchantApi';
import { addNotificationReceivedListener } from '@/services/notifications';
import { Button3D, Chip, EmptyState, Icon, Screen, formatBaht, resultHaptic } from '@/components/ui';
import { stopOrderAlarm } from '@/components/alerts/orderAlarmService';
import {
  FM_ORDER_FILTERS,
  FmOrderCard,
  MerchantModeSwitch,
  NoticeBanner,
  RiderBoostSheet,
  fmActionLook,
  isFmOrderFilter,
  type RiderBoostChoice,
} from '@/components/merchant';
import { DeclineReasonSheet } from '@/components/merchant/DeclineReasonSheet';
import { parsePickOutcome, pickOutcomeTitle } from '@/components/merchant/riderPickText';
import { useOrderCases } from '@/components/merchant/useOrderCases';
import type { DeclinePayload } from '@/services/api/orderCasesApi';
import { useTheme, spacing, typography, type Tone } from '@/theme';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { useKeepScreenOn } from '@/hooks/useKeepScreenOn';

const POLL_MS = 15_000;
const NOTICE_MS = 4_000;

const toId = (value: unknown): number | null => {
  const n = Number(value);
  return Number.isInteger(n) && n > 0 ? n : null;
};

/** ถามยืนยันแบบ Promise (Alert ของระบบ) */
const confirmAsync = (title: string, message: string, okLabel: string): Promise<boolean> =>
  new Promise((resolve) => {
    Alert.alert(
      title,
      message,
      [
        { text: 'ยังก่อน', style: 'cancel', onPress: () => resolve(false) },
        { text: okLabel, onPress: () => resolve(true) },
      ],
      { cancelable: true, onDismiss: () => resolve(false) }
    );
  });

export default function TaladsodSellerOrdersScreen() {
  const { colors } = useTheme();
  // การ์ดออเดอร์มีชื่อ/ที่อยู่/เบอร์ลูกค้า → กันแคปหน้าจอ (ไรเดอร์รอบ 2)
  useSensitiveScreen('merchant-fm-orders');
  const params = useLocalSearchParams<{ status?: string; focus?: string }>();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const focusId = toId(params.focus);
  // ร้านวางมือถือไว้ดูออเดอร์ระหว่างเตรียมของ → จอไม่ดับตอนหน้านี้อยู่ด้านหน้า
  useKeepScreenOn('merchant-fm-orders', isAuthenticated);

  const [filter, setFilter] = useState<FmOrderFilter>(isFmOrderFilter(params.status) ? params.status : 'all');
  const [orders, setOrders] = useState<FmSellerOrder[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [hasMore, setHasMore] = useState(false);
  const [initialLoading, setInitialLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notSeller, setNotSeller] = useState(false);
  const [focusOrder, setFocusOrder] = useState<FmSellerOrder | null>(null);
  const [notice, setNotice] = useState<{ tone: Tone; text: string } | null>(null);
  const [now, setNow] = useState(Date.now());

  const [cancelTarget, setCancelTarget] = useState<FmSellerOrder | null>(null);
  /**
   * ขนาดของ + โบนัส (2026-12-16): ready = กดพร้อมส่ง (เรียกไรเดอร์) · boost_rider = เพิ่มโบนัสระหว่างรอ
   * call_rider (2026-12-20) = เรียกไรเดอร์ใหม่ เลือกวิธีเรียกได้ (ทุกคนใกล้ร้าน / เลือกเอง) — ลูกค้าล็อกไว้ = ร้านเลือกคนอื่นไม่ได้
   */
  const [boostTarget, setBoostTarget] = useState<{ order: FmSellerOrder; action: 'ready' | 'boost_rider' | 'call_rider' } | null>(null);
  const [boostBusy, setBoostBusy] = useState(false);
  const { caseOf, refresh: refreshCases } = useOrderCases('fresh-market', isAuthenticated ? undefined : null);
  // ออเดอร์จากแจ้งเตือนอาจเก่ากว่ารายการเรื่องล่าสุด → ถามเฉพาะใบนั้น
  const { caseOf: focusCaseOf, refresh: refreshFocusCase } = useOrderCases('fresh-market', isAuthenticated ? focusId : null);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const pageRef = useRef(1);
  const actingRef = useRef(new Set<number>());
  const noticeTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
    };
  }, []);

  useEffect(() => {
    if (isFmOrderFilter(params.status)) setFilter(params.status);
  }, [params.status]);

  const showNotice = useCallback((tone: Tone, text: string) => {
    if (!mountedRef.current) return;
    if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
    setNotice({ tone, text });
    noticeTimerRef.current = setTimeout(() => mountedRef.current && setNotice(null), NOTICE_MS);
  }, []);

  // ---------- โหลด ----------
  const loadCounts = useCallback(async () => {
    const res = await getFmSellerDashboard();
    if (mountedRef.current && res.success) setCounts(res.data.stats.orders_by_status);
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'more' | 'silent', target: FmOrderFilter, page: number) => {
      if (!isAuthenticated) {
        setInitialLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      if (mode === 'initial') setInitialLoading(true);
      if (mode === 'refresh') setRefreshing(true);
      if (mode === 'more') setLoadingMore(true);

      if (page === 1) loadCounts().catch(() => {});
      const res = await getFmSellerOrders({ status: target, page });
      if (!mountedRef.current || requestId !== requestIdRef.current) return;

      if (res.success) {
        const list = res.data.orders;
        setOrders((prev) => {
          if (mode !== 'more') return list;
          const seen = new Set(prev.map((o) => o.id));
          return [...prev, ...list.filter((o) => !seen.has(o.id))];
        });
        pageRef.current = page;
        setHasMore(res.data.pagination.current_page < res.data.pagination.last_page);
        setError(null);
        setNotSeller(false);
      } else if (res.code === 'NOT_SELLER') {
        setNotSeller(true);
      } else if (mode === 'initial' || mode === 'refresh') {
        setError(res.message);
      }

      setInitialLoading(false);
      setRefreshing(false);
      setLoadingMore(false);
    },
    [isAuthenticated, loadCounts]
  );

  useEffect(() => {
    setOrders([]);
    pageRef.current = 1;
    load('initial', filter, 1);
  }, [filter, load]);

  // ออเดอร์จากแจ้งเตือน
  useEffect(() => {
    if (!focusId || !isAuthenticated) {
      setFocusOrder(null);
      return;
    }
    let alive = true;
    getFmSellerOrder(focusId).then((res) => {
      if (alive && mountedRef.current && res.success) setFocusOrder(res.data);
    });
    return () => {
      alive = false;
    };
  }, [focusId, isAuthenticated]);

  // เปิดหน้า: รีเฟรชทุก 15 วิ (เฉพาะหน้าแรก) + ฟังแจ้งเตือนออเดอร์ · ออกจากหน้า = หยุด
  useFocusEffect(
    useCallback(() => {
      setNow(Date.now());
      const timer = setInterval(() => {
        setNow(Date.now());
        if (pageRef.current === 1) load('silent', filter, 1);
      }, POLL_MS);
      const sub = addNotificationReceivedListener((notification) => {
        const data = notification?.request?.content?.data as Record<string, unknown> | undefined;
        if (data?.type === 'fresh_market_order') {
          if (pageRef.current === 1) load('silent', filter, 1);
          else loadCounts().catch(() => {});
        }
        if (data?.type === 'shop_order_case') {
          refreshCases();
          refreshFocusCase();
        }
      });
      return () => {
        clearInterval(timer);
        sub.remove();
      };
    }, [filter, load, loadCounts, refreshCases, refreshFocusCase])
  );

  // ---------- การกระทำ ----------
  const applyUpdated = useCallback(
    (updated: FmSellerOrder) => {
      setOrders((prev) => {
        const next = prev.map((o) => (o.id === updated.id ? updated : o));
        // แท็บที่กรองสถานะ → ออเดอร์ที่ย้ายสถานะแล้วหลุดจากแท็บนี้
        return filter === 'all' ? next : next.filter((o) => o.id !== updated.id || o.order_status === filter);
      });
      setFocusOrder((prev) => (prev && prev.id === updated.id ? updated : prev));
    },
    [filter]
  );

  const runAction = async (
    order: FmSellerOrder,
    action: FmSellerAction,
    reason?: string,
    rider?: RiderBoostChoice
  ): Promise<boolean> => {
    if (actingRef.current.has(order.id)) return false;
    actingRef.current.add(order.id);
    try {
      const res = await fmSellerOrderAction(order.id, action, reason, rider);
      // ร้านจัดการออเดอร์นี้แล้ว → เสียงเตือนวนต้องเงียบทันที แม้ออกจากหน้านี้ไปแล้ว
      if (res.success) stopOrderAlarm('fresh-market', order.id);
      if (!mountedRef.current) return false;
      if (res.success) {
        resultHaptic('success');
        applyUpdated(res.data);
        // ร้านเลือกไรเดอร์เองแต่คนนั้นไม่ว่างแล้ว → ต้องบอกให้เห็นชัด (แถบแจ้งหายเองใน 2-3 วินาที ร้านจะนั่งรอผิดคน)
        const outcome = parsePickOutcome(res.data.pick_outcome);
        if (outcome && outcome.status !== 'sent') Alert.alert(pickOutcomeTitle(outcome), outcome.message);
        showNotice('success', res.message || fmActionLook(action, order.delivery_type).done);
        loadCounts().catch(() => {});
        return true;
      }
      resultHaptic('error');
      Alert.alert('ทำรายการไม่สำเร็จ', res.message);
      if (['INVALID_TRANSITION', 'CONFLICT', 'ORDER_NOT_FOUND', 'VALIDATION_ERROR', 'CUSTOMER_RIDER_LOCKED'].includes(res.code)) {
        load('silent', filter, 1);
      }
      return false;
    } finally {
      actingRef.current.delete(order.id);
    }
  };

  const handleAction = async (order: FmSellerOrder, action: FmSellerAction) => {
    if (action === 'cancel') {
      setCancelTarget(order);
      return;
    }
    // ส่งด้วยไรเดอร์ + server ใหม่: เลือกขนาด/โบนัสก่อนกดพร้อมส่ง และตอนเพิ่มโบนัส (server เก่า = กดพร้อมส่งตามเดิม)
    if ((action === 'ready' && order.delivery_type === 'rider' && order.rider_boost && !order.rider_job) || action === 'boost_rider') {
      if (!order.rider_boost) return;
      setBoostTarget({ order, action });
      return;
    }
    // 🛵 เรียกไรเดอร์ใหม่ (2026-12-20): ให้ร้านเลือกวิธีเรียก (ร้านตลาดไทยพร้อมเลือกไรเดอร์ได้เหมือนร้านค้า)
    if (action === 'call_rider' && order.delivery_type === 'rider') {
      setBoostTarget({ order, action });
      return;
    }
    if (action === 'handover' && order.payment_method === 'cod') {
      const ok = await confirmAsync(
        'ส่งมอบและรับเงินแล้ว?',
        `ยืนยันว่าลูกค้ารับของและจ่ายเงินสด ${formatBaht(order.grand_total || order.total_amount)} แล้ว`,
        'ยืนยัน'
      );
      if (!ok) return;
    }
    await runAction(order, action);
  };

  const submitBoost = async (choice: RiderBoostChoice) => {
    if (!boostTarget || boostBusy) return;
    setBoostBusy(true);
    const ok = await runAction(boostTarget.order, boostTarget.action, undefined, choice);
    if (!mountedRef.current) return;
    setBoostBusy(false);
    if (ok) setBoostTarget(null);
  };

  /** ยกเลิกออเดอร์ — ส่งไม่สำเร็จ = คืนข้อความให้แผ่นเหตุผลแสดง ของที่กรอกไว้ไม่หาย */
  const submitCancel = async (payload: DeclinePayload): Promise<string | null> => {
    const order = cancelTarget;
    if (!order) return null;
    if (actingRef.current.has(order.id)) return 'กำลังทำรายการอื่นของออเดอร์นี้อยู่ รอสักครู่แล้วลองใหม่';
    actingRef.current.add(order.id);
    try {
      const res = await fmSellerOrderAction(order.id, 'cancel', payload.reason, undefined, payload.reason_code);
      if (res.success) stopOrderAlarm('fresh-market', order.id);
      if (!mountedRef.current) return null;
      if (res.success) {
        resultHaptic('success');
        setCancelTarget(null);
        applyUpdated(res.data);
        showNotice('success', res.message || fmActionLook('cancel', order.delivery_type).done);
        loadCounts().catch(() => {});
        refreshCases();
        refreshFocusCase();
        return null;
      }
      resultHaptic('error');
      if (['INVALID_TRANSITION', 'CONFLICT', 'ORDER_NOT_FOUND', 'HANDOVER_PENDING'].includes(res.code)) load('silent', filter, 1);
      if (['INVALID_TRANSITION', 'ORDER_NOT_FOUND'].includes(res.code)) {
        // ออเดอร์เปลี่ยนสถานะไปแล้ว กรอกเหตุผลต่อไม่มีประโยชน์
        setCancelTarget(null);
        Alert.alert('ยกเลิกออเดอร์นี้ไม่ได้แล้ว', res.message);
        return null;
      }
      return res.message;
    } finally {
      actingRef.current.delete(order.id);
    }
  };

  // ---------- แสดงผล ----------
  const focusInList = !!focusOrder && orders.some((o) => o.id === focusOrder.id);

  const header = (
    <View>
      <MerchantModeSwitch current="taladsod" style={styles.mode} />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}>
        {FM_ORDER_FILTERS.map((f) => (
          <Chip
            key={f.key}
            label={f.label}
            size="sm"
            selected={filter === f.key}
            count={f.key === 'all' ? undefined : counts[f.key] || undefined}
            tone={f.key === 'pending' && (counts.pending || 0) > 0 ? 'warning' : 'neutral'}
            onPress={() => setFilter(f.key)}
          />
        ))}
      </ScrollView>
      {!!notice && (
        <NoticeBanner tone={notice.tone === 'success' ? 'success' : 'warning'} text={notice.text} style={styles.notice} />
      )}
      {!!focusOrder && !focusInList && (
        <View>
          <View style={styles.focusLabel}>
            <Icon name="bell-ringing" size={15} color={colors.goldDeep} weight="fill" />
            <Text style={[typography.caption, { color: colors.textMuted }]}>ออเดอร์จากแจ้งเตือน</Text>
          </View>
          <FmOrderCard
            order={focusOrder}
            orderCase={focusCaseOf(focusOrder.id) ?? caseOf(focusOrder.id)}
            onAction={handleAction}
            highlighted
            now={now}
            onRiderPickedUp={() => {
              if (pageRef.current === 1) load('silent', filter, 1);
              getFmSellerOrder(focusOrder.id).then((res) => {
                if (mountedRef.current && res.success) setFocusOrder(res.data);
              });
            }}
          />
        </View>
      )}
    </View>
  );

  const renderEmpty = () => {
    if (initialLoading) return <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />;
    if (error) return <EmptyState compact variant="error" message={error} onAction={() => load('refresh', filter, 1)} />;
    return (
      <EmptyState
        compact
        art="cart"
        title={filter === 'pending' ? 'ยังไม่มีออเดอร์ใหม่' : 'ยังไม่มีออเดอร์ในแท็บนี้'}
        message="ออเดอร์ใหม่จะเด้งแจ้งเตือน และหน้านี้อัปเดตเองทุก 15 วินาที"
      />
    );
  };

  if (!isAuthenticated) {
    return (
      <Screen title="ออเดอร์ตลาดไทยพร้อม" scroll={false}>
        <EmptyState art="cart" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  if (notSeller) {
    return (
      <Screen title="ออเดอร์ตลาดไทยพร้อม" scroll={false} contentStyle={styles.pad}>
        <EmptyState art="cart" title="ยังไม่มีร้านในตลาดไทยพร้อม" message="สมัครเปิดร้านในแอปไม่กี่นาที แล้วรับออเดอร์ได้เลย" />
        <Button3D
          title="สมัครเปิดร้านในตลาดไทยพร้อม"
          icon="basket"
          variant="primary"
          fullWidth
          onPress={() => router.push('/merchant/taladsod/register' as never)}
          style={styles.notSellerCta}
        />
      </Screen>
    );
  }

  return (
    <Screen title="ออเดอร์ตลาดไทยพร้อม" subtitle="อัปเดตเองทุก 15 วินาที" scroll={false}>
      <FlatList
        data={orders}
        keyExtractor={(item) => String(item.id)}
        ListHeaderComponent={header}
        ListEmptyComponent={renderEmpty()}
        renderItem={({ item }) => (
          <FmOrderCard
            order={item}
            orderCase={(item.id === focusId ? focusCaseOf(item.id) : null) ?? caseOf(item.id)}
            onAction={handleAction}
            highlighted={item.id === focusId}
            now={now}
            onRiderPickedUp={() => {
              // ไรเดอร์สแกนรับของแล้ว → โหลดหน้าแรกใหม่ (หน้าถัดไป: การ์ด QR ซ่อนตัวเองอยู่แล้ว)
              if (pageRef.current === 1) load('silent', filter, 1);
            }}
          />
        )}
        contentContainerStyle={styles.list}
        showsVerticalScrollIndicator={false}
        onEndReachedThreshold={0.4}
        onEndReached={() => {
          if (hasMore && !loadingMore && !initialLoading) load('more', filter, pageRef.current + 1);
        }}
        ListFooterComponent={loadingMore ? <ActivityIndicator color={colors.gold} style={styles.more} /> : null}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              load('refresh', filter, 1);
              refreshCases();
              refreshFocusCase();
            }}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
      />

      <RiderBoostSheet
        visible={!!boostTarget}
        mode={boostTarget?.action === 'boost_rider' ? 'boost' : 'request'}
        options={boostTarget?.order.rider_boost}
        busy={boostBusy}
        title={boostTarget?.action === 'ready' ? 'ของพร้อมแล้ว เรียกไรเดอร์' : boostTarget?.action === 'call_rider' ? 'เรียกไรเดอร์ใหม่' : undefined}
        submitLabel={boostTarget?.action === 'ready' ? 'พร้อมส่ง + เรียกไรเดอร์' : undefined}
        // 🛵 (2026-12-20) เลือกไรเดอร์ได้ตอนเรียก (ทุกคนที่ว่างใกล้ร้าน / เลือกเอง + ดาว) · ลูกค้าล็อกไว้ = แสดงป้ายแทนตัวเลือก
        orderId={boostTarget && boostTarget.action !== 'boost_rider' ? boostTarget.order.id : undefined}
        customerLock={boostTarget?.order.customer_rider_lock ?? null}
        loadCandidates={getFmRiderCandidates}
        pickOnly={boostTarget?.action === 'call_rider'}
        onSubmit={submitBoost}
        onClose={() => setBoostTarget(null)}
      />

      <DeclineReasonSheet
        visible={!!cancelTarget}
        targetKey={cancelTarget?.id ?? null}
        title="ยกเลิกออเดอร์นี้?"
        description={
          cancelTarget
            ? `${cancelTarget.order_number} · ลูกค้าจะได้รับแจ้งเตือนพร้อมเหตุผล${cancelTarget.payment_method !== 'cod' ? ' และได้เงินคืนเข้ากระเป๋า' : ''}`
            : undefined
        }
        submitLabel="ยืนยันยกเลิก"
        isPaid={cancelTarget?.payment_status === 'paid'}
        onSubmit={submitCancel}
        onClose={() => setCancelTarget(null)}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  list: {
    paddingHorizontal: spacing.screen,
    paddingBottom: spacing.xxxl * 2,
  },
  pad: {
    paddingHorizontal: spacing.screen,
  },
  notSellerCta: {
    marginBottom: spacing.xxl,
  },
  mode: {
    marginTop: spacing.xs,
    marginBottom: spacing.md,
  },
  filters: {
    gap: spacing.xs,
    paddingBottom: spacing.lg,
  },
  notice: {
    marginBottom: spacing.md,
  },
  focusLabel: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    marginBottom: spacing.sm,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  more: {
    marginVertical: spacing.lg,
  },
});
