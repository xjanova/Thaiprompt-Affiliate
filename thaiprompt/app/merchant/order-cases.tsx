/**
 * เรื่องที่แอดมินตรวจ — ออเดอร์ที่ลูกค้าจ่ายแล้วแต่ร้านยกเลิกหรือไม่กดรับ (ร้าน e-commerce และร้านตลาดไทยพร้อม)
 *
 * - GET /seller/order-cases + POST /seller/order-cases/{id}/reason
 * - ตัวกรอง: ทั้งหมด / รอเหตุผล / รอแอดมินพิจารณา / มีผลแล้ว · ดึงลงเพื่อรีเฟรช · เลื่อนโหลดเพิ่ม
 * - ?source=shop|fresh-market&order_id=<ออเดอร์>&case=<เรื่อง> (จากแจ้งเตือนหรือจากออเดอร์) = แสดงเฉพาะเรื่องของออเดอร์นั้น
 *   แจ้งเตือนหนึ่งข้อความอาจรวมหลายออเดอร์แต่พามาแค่ใบแรก → บอกจำนวนเรื่องอื่นที่ยังรอเหตุผลด้วย
 * - เหตุผลส่งได้ครั้งเดียว · เรื่องเปลี่ยนไปแล้วระหว่างกรอก (ส่งไปแล้ว / ปิดแล้ว) → ปิดฟอร์มแล้วโหลดใหม่
 * - server รุ่นเก่ายังไม่มีระบบนี้ → บอกสั้นๆ ไม่ใช่ข้อผิดพลาด
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, EmptyState, Pill, Screen, formatBaht, resultHaptic } from '@/components/ui';
import { MetaItem, NoticeBanner, formatThaiDateTime } from '@/components/shop';
import { DeclineReasonSheet } from '@/components/merchant/DeclineReasonSheet';
import { useAuthStore } from '@/stores/authStore';
import { addNotificationReceivedListener } from '@/services/notifications';
import {
  formatWaited,
  getOrderCases,
  giveOrderCaseReason,
  isOrderCasesUnsupported,
  isStaleOrderCase,
  normalizeCaseSource,
  orderCaseMessage,
  orderCaseTone,
  orderPathOfCase,
  type DeclinePayload,
  type OrderCase,
  type OrderCaseFilter,
  type OrderCaseSource,
} from '@/services/api/orderCasesApi';
import { useTheme, radii, spacing, typography } from '@/theme';

const FILTERS: Array<{ key: OrderCaseFilter; label: string }> = [
  { key: 'all', label: 'ทั้งหมด' },
  { key: 'needs_reason', label: 'รอเหตุผล' },
  { key: 'reviewing', label: 'รอแอดมินพิจารณา' },
  { key: 'decided', label: 'มีผลแล้ว' },
];

const EMPTY_TEXT: Record<OrderCaseFilter, { title: string; message: string }> = {
  all: { title: 'ยังไม่มีเรื่องที่แอดมินตรวจ', message: 'ออเดอร์ที่ลูกค้าจ่ายแล้วแต่ร้านยกเลิกหรือไม่กดรับ จะแสดงที่นี่' },
  needs_reason: { title: 'ไม่มีเรื่องที่รอเหตุผล', message: 'ร้านแจ้งเหตุผลครบแล้ว' },
  reviewing: { title: 'ไม่มีเรื่องที่รอพิจารณา', message: 'เมื่อร้านแจ้งเหตุผลแล้ว เรื่องจะมาอยู่ที่นี่จนกว่าแอดมินจะพิจารณา' },
  decided: { title: 'ยังไม่มีผลพิจารณา', message: 'เมื่อแอดมินพิจารณาแล้ว ผลจะแสดงที่นี่' },
};

const SOURCE_LABEL: Record<OrderCaseSource, string> = { shop: 'ร้าน e-commerce', 'fresh-market': 'ร้านตลาดไทยพร้อม' };

const PER_PAGE = 20;

const toId = (value: unknown): number => {
  const n = Number(Array.isArray(value) ? value[0] : value);
  return Number.isInteger(n) && n > 0 ? n : 0;
};

interface CaseTarget {
  source: OrderCaseSource;
  orderId: number;
}

// =====================================================
// การ์ดหนึ่งเรื่อง
// =====================================================

const CaseCard: React.FC<{
  item: OrderCase;
  highlighted: boolean;
  onGiveReason: (item: OrderCase) => void;
  onOpenOrder: (path: string) => void;
}> = ({ item, highlighted, onGiveReason, onOpenOrder }) => {
  const { colors } = useTheme();
  const orderPath = orderPathOfCase(item);
  const message = orderCaseMessage(item);
  const shop = [item.shop_name, item.source ? SOURCE_LABEL[item.source] : ''].filter(Boolean).join(' · ');

  return (
    <Card3D
      padding={spacing.lg}
      radius={radii.xl}
      shadow={item.can_give_reason ? 'md' : 'sm'}
      gradientBorder={highlighted}
      style={styles.card}
    >
      <View style={styles.head}>
        <Text style={[typography.h3, styles.headTitle, { color: colors.textStrong }]}>{item.kind_label}</Text>
        <Pill label={item.status_label} tone={orderCaseTone(item.status)} size="md" />
      </View>

      {!!item.order_number && (
        <Text style={[typography.bodyStrong, styles.order, { color: colors.text }]}>ออเดอร์ {item.order_number}</Text>
      )}
      <View style={styles.meta}>
        {!!shop && <MetaItem icon="storefront" text={shop} />}
        {item.amount !== null && <MetaItem icon="money" text={`ยอดออเดอร์ ${formatBaht(item.amount)}`} />}
        {item.waited_minutes !== null && <MetaItem icon="hourglass" text={`ลูกค้ารอ ${formatWaited(item.waited_minutes)}`} />}
        {!!item.created_at && <MetaItem icon="clock" text={formatThaiDateTime(item.created_at)} color={colors.textFaint} />}
      </View>

      {!!message && <Text style={[typography.bodySm, styles.block, { color: colors.text }]}>{message}</Text>}

      {(!!item.reason || !!item.admin_note || !!item.resolved_at) && (
        <View style={[styles.detail, { backgroundColor: colors.inset }]}>
          {!!item.reason && (
            <View>
              <Text style={[typography.caption, { color: colors.textMuted }]}>เหตุผลของร้าน</Text>
              <Text style={[typography.bodySm, { color: colors.textStrong }]}>{item.reason}</Text>
            </View>
          )}
          {!!item.admin_note && (
            <View>
              <Text style={[typography.caption, { color: colors.textMuted }]}>ข้อความจากแอดมิน</Text>
              <Text style={[typography.bodySm, { color: colors.textStrong }]}>{item.admin_note}</Text>
            </View>
          )}
          {!!item.resolved_at && (
            <Text style={[typography.caption, { color: colors.textFaint }]}>พิจารณาเมื่อ {formatThaiDateTime(item.resolved_at)}</Text>
          )}
        </View>
      )}

      {item.can_give_reason && (
        <Button3D
          title="แจ้งเหตุผล"
          icon="note-pencil"
          variant="primary"
          size="md"
          fullWidth
          onPress={() => onGiveReason(item)}
          style={styles.block}
        />
      )}
      {!!orderPath && (
        <Button3D
          title="ดูออเดอร์"
          icon="receipt"
          variant="ghost"
          size="sm"
          fullWidth
          onPress={() => onOpenOrder(orderPath)}
          style={styles.orderButton}
        />
      )}
    </Card3D>
  );
};

// =====================================================
// หน้าจอ
// =====================================================

export default function MerchantOrderCasesScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ source?: string; order_id?: string; case?: string }>();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const paramSource = normalizeCaseSource(params.source);
  const paramOrderId = toId(params.order_id);
  const focusCaseId = toId(params.case);

  const [filter, setFilter] = useState<OrderCaseFilter>('all');
  const [target, setTarget] = useState<CaseTarget | null>(
    paramSource && paramOrderId ? { source: paramSource, orderId: paramOrderId } : null
  );
  const [cases, setCases] = useState<OrderCase[]>([]);
  const [needsReason, setNeedsReason] = useState(0);
  const [hasMore, setHasMore] = useState(false);
  const [initialLoading, setInitialLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [moreFailed, setMoreFailed] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [unsupported, setUnsupported] = useState(false);
  const [reasonFor, setReasonFor] = useState<OrderCase | null>(null);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const pageRef = useRef(1);
  const lastOpenRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // แตะแจ้งเตือนอีกเรื่องขณะหน้านี้เปิดอยู่ → เปลี่ยนไปเรื่องใหม่
  useEffect(() => {
    setTarget(paramSource && paramOrderId ? { source: paramSource, orderId: paramOrderId } : null);
  }, [paramSource, paramOrderId, focusCaseId]);

  const targetSource = target?.source;
  const targetOrderId = target?.orderId;

  // ---------- โหลด ----------
  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'more' | 'silent', page: number) => {
      if (!isAuthenticated) {
        setInitialLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      if (mode === 'initial') setInitialLoading(true);
      if (mode === 'refresh') setRefreshing(true);
      if (mode === 'more') setLoadingMore(true);
      setMoreFailed(false);

      const res = await getOrderCases(
        targetSource && targetOrderId
          ? { source: targetSource, order_id: targetOrderId, page, per_page: PER_PAGE }
          : { filter, page, per_page: PER_PAGE }
      );
      if (!mountedRef.current || requestId !== requestIdRef.current) return;

      if (res.success) {
        const list = res.data.cases;
        setCases((prev) => {
          if (mode !== 'more') return list;
          const seen = new Set(prev.map((c) => c.id));
          return [...prev, ...list.filter((c) => !seen.has(c.id))];
        });
        pageRef.current = page;
        setNeedsReason(res.data.needs_reason_count);
        setHasMore(res.data.pagination.current_page < res.data.pagination.last_page);
        setError(null);
        setUnsupported(false);
      } else if (isOrderCasesUnsupported(res)) {
        setUnsupported(true);
        setError(null);
      } else if (mode === 'more') {
        setMoreFailed(true);
      } else if (mode !== 'silent') {
        setError(res.message);
      }

      setInitialLoading(false);
      setRefreshing(false);
      setLoadingMore(false);
    },
    [isAuthenticated, filter, targetSource, targetOrderId]
  );

  useEffect(() => {
    setCases([]);
    setHasMore(false);
    setError(null);
    pageRef.current = 1;
    load('initial', 1);
  }, [load]);

  // กลับมาหน้านี้ หรือมีแจ้งเตือนเรื่องใหม่ → โหลดเงียบๆ (เฉพาะตอนดูหน้าแรก ไม่ทิ้งรายการที่เลื่อนโหลดไว้)
  const loadRef = useRef(load);
  loadRef.current = load;
  const focusedOnceRef = useRef(false);
  useFocusEffect(
    useCallback(() => {
      if (focusedOnceRef.current && pageRef.current === 1) loadRef.current('silent', 1);
      focusedOnceRef.current = true;
      const sub = addNotificationReceivedListener((notification) => {
        const data = notification?.request?.content?.data as Record<string, unknown> | undefined;
        if (data?.type === 'shop_order_case' && pageRef.current === 1) loadRef.current('silent', 1);
      });
      return () => sub.remove();
    }, [])
  );

  // ---------- การกระทำ ----------
  const openOrder = (path: string) => {
    const now = Date.now();
    if (now - lastOpenRef.current < 800) return;
    lastOpenRef.current = now;
    router.push(path as never);
  };

  const submitReason = async (payload: DeclinePayload): Promise<string | null> => {
    const item = reasonFor;
    if (!item) return null;
    const res = await giveOrderCaseReason(item.id, payload);
    if (!mountedRef.current) return null;

    if (res.success) {
      resultHaptic('success');
      const updated = res.data;
      if (updated) {
        setCases((prev) => prev.map((c) => (c.id === updated.id ? updated : c)));
        if (!updated.can_give_reason) setNeedsReason((n) => Math.max(0, n - 1));
      }
      setReasonFor(null);
      Alert.alert('ส่งเหตุผลแล้ว', res.message || 'แอดมินจะพิจารณาและแจ้งผลให้ทราบ');
      loadRef.current('silent', 1);
      return null;
    }

    resultHaptic('error');
    if (isStaleOrderCase(res)) {
      setReasonFor(null);
      Alert.alert('เรื่องนี้เปลี่ยนไปแล้ว', `${res.message}\nกำลังโหลดข้อมูลล่าสุดให้`);
      loadRef.current('silent', 1);
      return null;
    }
    return res.message;
  };

  // ---------- แสดงผล ----------
  if (!isAuthenticated) {
    return (
      <Screen title="เรื่องที่แอดมินตรวจ" scroll={false}>
        <EmptyState art="store" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  if (unsupported) {
    return (
      <Screen title="เรื่องที่แอดมินตรวจ" scroll={false}>
        <EmptyState icon="clipboard-text" title="ยังไม่เปิดใช้งาน" message="เมื่อระบบเปิดใช้แล้ว เรื่องที่แอดมินตรวจจะแสดงที่นี่" />
      </Screen>
    );
  }

  /** เรื่องของออเดอร์อื่นที่ยังรอเหตุผล (ออเดอร์นี้ยังโหลดไม่ได้ = ไม่รู้ ไม่บอกตัวเลข) */
  const knowsTarget = !initialLoading && (!error || cases.length > 0);
  const otherNeedsReason =
    target && knowsTarget ? Math.max(0, needsReason - cases.filter((c) => c.can_give_reason).length) : 0;

  const showOtherNeedsReason = () => {
    setFilter('needs_reason');
    setTarget(null);
  };

  const header = (
    <View>
      {target ? (
        <NoticeBanner
          tone={otherNeedsReason > 0 ? 'warning' : 'info'}
          text={
            otherNeedsReason > 0
              ? `กำลังดูเฉพาะเรื่องของออเดอร์ที่เลือก ยังมีอีก ${otherNeedsReason.toLocaleString('th-TH')} เรื่องที่รอเหตุผลจากร้าน`
              : 'กำลังดูเฉพาะเรื่องของออเดอร์ที่เลือก'
          }
          actionBelow
          action={
            otherNeedsReason > 0 ? (
              <Button3D title="ดูเรื่องที่รอเหตุผลทั้งหมด" icon="note-pencil" variant="primary" size="sm" onPress={showOtherNeedsReason} />
            ) : (
              <Button3D title="ดูทุกเรื่องของร้าน" icon="list" variant="secondary" size="sm" onPress={() => setTarget(null)} />
            )
          }
          style={styles.banner}
        />
      ) : (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}>
          {FILTERS.map((f) => (
            <Chip
              key={f.key}
              label={f.label}
              size="sm"
              selected={filter === f.key}
              count={f.key === 'needs_reason' ? needsReason || undefined : undefined}
              tone={f.key === 'needs_reason' && needsReason > 0 ? 'warning' : 'neutral'}
              onPress={() => setFilter(f.key)}
            />
          ))}
        </ScrollView>
      )}
      {!!error && cases.length > 0 && <NoticeBanner tone="warning" text={error} style={styles.banner} />}
    </View>
  );

  const renderEmpty = () => {
    if (initialLoading) return <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />;
    if (error) return <EmptyState compact variant="error" message={error} onAction={() => load('initial', 1)} />;
    if (target) {
      return <EmptyState compact icon="clipboard-text" title="ไม่พบเรื่องของออเดอร์นี้" message="เรื่องนี้อาจเป็นของบัญชีร้านอื่น" />;
    }
    return <EmptyState compact icon="clipboard-text" title={EMPTY_TEXT[filter].title} message={EMPTY_TEXT[filter].message} />;
  };

  const renderFooter = () => {
    if (loadingMore) return <ActivityIndicator color={colors.gold} style={styles.footer} />;
    if (moreFailed) {
      return (
        <Button3D
          title="โหลดเพิ่มไม่สำเร็จ ลองใหม่"
          icon="arrow-clockwise"
          variant="ghost"
          size="sm"
          onPress={() => load('more', pageRef.current + 1)}
          style={styles.footerButton}
        />
      );
    }
    return null;
  };

  const deadline = formatThaiDateTime(reasonFor?.reason_deadline_at);

  return (
    <Screen title="เรื่องที่แอดมินตรวจ" subtitle="ออเดอร์ที่ร้านยกเลิกหรือไม่กดรับ" scroll={false}>
      <FlatList
        data={cases}
        keyExtractor={(item) => String(item.id)}
        ListHeaderComponent={header}
        ListEmptyComponent={renderEmpty()}
        ListFooterComponent={renderFooter()}
        renderItem={({ item }) => (
          <CaseCard
            item={item}
            highlighted={focusCaseId > 0 && item.id === focusCaseId}
            onGiveReason={setReasonFor}
            onOpenOrder={openOrder}
          />
        )}
        contentContainerStyle={styles.list}
        showsVerticalScrollIndicator={false}
        onEndReachedThreshold={0.4}
        onEndReached={() => {
          if (hasMore && !loadingMore && !moreFailed && !initialLoading && !refreshing) load('more', pageRef.current + 1);
        }}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load('refresh', 1)}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
      />

      <DeclineReasonSheet
        visible={!!reasonFor}
        targetKey={reasonFor?.id ?? null}
        icon="note-pencil"
        title="แจ้งเหตุผล"
        description={[
          reasonFor?.order_number ? `ออเดอร์ ${reasonFor.order_number}` : '',
          deadline ? `ส่งได้ถึง ${deadline} น.` : 'ส่งได้จนกว่าแอดมินจะพิจารณา',
          'ส่งได้ครั้งเดียว ตรวจข้อความให้เรียบร้อยก่อนส่ง',
        ]
          .filter(Boolean)
          .join('\n')}
        submitLabel="ส่งเหตุผล"
        submitVariant="primary"
        cancelLabel="ไว้ทีหลัง"
        isPaid
        onSubmit={submitReason}
        onClose={() => setReasonFor(null)}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  list: {
    paddingHorizontal: spacing.screen,
    paddingBottom: spacing.xxxl,
  },
  filters: {
    gap: spacing.sm,
    paddingTop: spacing.xs,
    paddingBottom: spacing.lg,
    paddingRight: spacing.sm,
  },
  banner: {
    marginBottom: spacing.md,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  footer: {
    marginVertical: spacing.lg,
  },
  footerButton: {
    alignSelf: 'center',
    marginVertical: spacing.md,
  },
  card: {
    marginBottom: spacing.md,
  },
  head: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.xs,
  },
  headTitle: {
    flexShrink: 1,
  },
  order: {
    marginTop: spacing.xs,
  },
  meta: {
    gap: 3,
    marginTop: spacing.xs,
  },
  block: {
    marginTop: spacing.md,
  },
  detail: {
    gap: spacing.sm,
    marginTop: spacing.md,
    borderRadius: radii.md,
    padding: spacing.md,
  },
  orderButton: {
    marginTop: spacing.xs,
  },
});
