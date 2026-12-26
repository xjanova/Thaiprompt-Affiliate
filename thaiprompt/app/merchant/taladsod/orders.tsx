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
import { ActivityIndicator, FlatList, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import {
  getFmSellerDashboard,
  getFmSellerOrder,
  getFmSellerOrders,
  type FmOrderFilter,
  type FmSellerOrder,
} from '@/services/api/taladsodSellerApi';
import { addNotificationReceivedListener } from '@/services/notifications';
import { Button3D, Chip, EmptyState, Icon, Screen } from '@/components/ui';
import {
  FM_ORDER_FILTERS,
  FmOrderCard,
  MerchantModeSwitch,
  NoticeBanner,
  isFmOrderFilter,
} from '@/components/merchant';
import { useFmOrderActions } from '@/components/merchant/useFmOrderActions';
import { QUICK_ACCEPT_MINUTES, takeNotificationAccept } from '@/components/alerts/notificationActions';
import { stopOrderAlarm } from '@/components/alerts/orderAlarmService';
import { enqueueAction } from '@/services/actionQueue';
import { useOrderCases } from '@/components/merchant/useOrderCases';
import { useTheme, spacing, typography, type Tone } from '@/theme';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { useKeepScreenOn } from '@/hooks/useKeepScreenOn';

const POLL_MS = 15_000;
const NOTICE_MS = 4_000;

const toId = (value: unknown): number | null => {
  const n = Number(value);
  return Number.isInteger(n) && n > 0 ? n : null;
};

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

  const { caseOf, refresh: refreshCases } = useOrderCases('fresh-market', isAuthenticated ? undefined : null);
  // ออเดอร์จากแจ้งเตือนอาจเก่ากว่ารายการเรื่องล่าสุด → ถามเฉพาะใบนั้น
  const { caseOf: focusCaseOf, refresh: refreshFocusCase } = useOrderCases('fresh-market', isAuthenticated ? focusId : null);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const pageRef = useRef(1);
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

  /** รับออเดอร์จากแจ้งเตือนทั้งที่ยังโหลดออเดอร์ไม่ได้ (เน็ตหลุด) → เข้าคิวส่งเอง */
  const queueAcceptRef = useRef<(orderId: number) => void>(() => {});
  queueAcceptRef.current = (orderId) => {
    const userId = useAuthStore.getState().user?.id;
    if (!userId || !takeNotificationAccept('fresh_order', orderId)) return;
    stopOrderAlarm('fresh-market', orderId);
    enqueueAction({
      userId: Number(userId),
      kind: 'fm_order',
      targetId: orderId,
      action: 'accept',
      payload: { prep_minutes: QUICK_ACCEPT_MINUTES },
      label: `ออเดอร์จากแจ้งเตือน · รับ ${QUICK_ACCEPT_MINUTES} นาที`,
    }).catch(() => {});
  };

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
      if (!alive || !mountedRef.current) return;
      if (res.success) setFocusOrder(res.data);
      // กด "รับ 15 นาที" บนแจ้งเตือนตอนเน็ตหลุด → จำไว้ส่งให้เหมือนกดในหน้า
      else if (res.status === 0) queueAcceptRef.current(focusId);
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

  const { handleAction, sheets } = useFmOrderActions({
    onUpdated: (updated) => {
      applyUpdated(updated);
      loadCounts().catch(() => {});
    },
    onStale: () => {
      load('silent', filter, 1);
      if (focusId) {
        getFmSellerOrder(focusId).then((res) => {
          if (mountedRef.current && res.success) setFocusOrder(res.data);
        });
      }
    },
    onNotice: showNotice,
    onCancelled: () => {
      refreshCases();
      refreshFocusCase();
    },
  });

  // ปุ่ม "รับ 15 นาที" บนแจ้งเตือน → รับให้ทันทีที่ออเดอร์โหลดเสร็จ (ผ่านทางเดียวกับปุ่มในการ์ด)
  useEffect(() => {
    if (!focusOrder || !takeNotificationAccept('fresh_order', focusOrder.id)) return;
    if (focusOrder.allowed_actions.includes('accept')) {
      handleAction(focusOrder, 'accept', { prepMinutes: QUICK_ACCEPT_MINUTES }).catch(() => {});
    } else {
      showNotice('warning', 'ออเดอร์นี้ถูกจัดการไปแล้ว');
    }
  }, [focusOrder, handleAction, showNotice]);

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

      {sheets}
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
