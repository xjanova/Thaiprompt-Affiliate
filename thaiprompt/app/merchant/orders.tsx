/**
 * ออเดอร์ของร้าน — GET /seller/orders?status= (SHOP-13)
 *
 * - แท็บตัวกรองตรงกับ server (to_confirm / to_ship / shipping / delivered / completed / cancelled / awaiting_payment)
 *   พร้อมตัวเลขงานค้างจาก counts
 * - เปลี่ยนแท็บระหว่างโหลด → ทิ้งผลเก่า (requestId)
 * - หน้าแรกรีเฟรชเงียบๆ ทุก 30 วินาทีระหว่างเปิดหน้า + ดึงลงเพื่อรีเฟรช + เลื่อนโหลดเพิ่ม
 * - แสดงเฉพาะสินค้า/ยอดของร้านนี้ (ออเดอร์หลายร้านแยกให้แล้วที่ server)
 * - ป้าย "ข้อความใหม่ N" บนการ์ด (unread_messages) + แท็บ "ข้อความใหม่" (unread_chat) แตะแล้วเปิดแท็บแชทของออเดอร์
 *
 * หน้าตา: การ์ดออเดอร์ขาว — หัว (เลขออเดอร์ + ป้ายสถานะ) · สินค้า · แถบล่างวิธีส่ง + ยอดทอง/รับสุทธิเขียว
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Image } from 'expo-image';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { useKeepScreenOn } from '@/hooks/useKeepScreenOn';
import { getSellerOrders, type SellerOrderFilter, type SellerOrderListItem } from '@/services/api/merchantApi';
import { Card3D, Chip, EmptyState, Icon, Pill, PriceText, Screen, formatBaht } from '@/components/ui';
import { ORDER_STATUS_TONE, formatThaiDateTime, toNumber } from '@/components/shop';
import { IconTile } from '@/components/merchant';
import { deliveryMethodInfo } from '@/components/seller';
import { useTheme, radii, spacing, typography } from '@/theme';
import { TrainingBadgeSeal } from '@/components/badges/TrustSeals';
import { TourTarget } from '@/components/eve/tour/EveTour';

const FILTERS: Array<{ key: SellerOrderFilter; label: string; countKey?: string }> = [
  { key: 'to_confirm', label: 'รอยืนยัน', countKey: 'to_confirm' },
  { key: 'to_ship', label: 'รอจัดส่ง', countKey: 'to_ship' },
  { key: 'shipping', label: 'กำลังส่ง', countKey: 'shipping' },
  { key: 'awaiting_payment', label: 'รอชำระ', countKey: 'awaiting_payment' },
  { key: 'unread_chat', label: 'ข้อความใหม่', countKey: 'unread_chat' },
  { key: 'delivered', label: 'ส่งถึงแล้ว' },
  { key: 'completed', label: 'สำเร็จ' },
  { key: 'cancelled', label: 'ยกเลิก' },
  { key: 'all', label: 'ทั้งหมด' },
];

const VALID = new Set<string>(FILTERS.map((f) => f.key));
const POLL_MS = 30000;
const PER_PAGE = 20;

const OrderRow: React.FC<{ order: SellerOrderListItem; openChat?: boolean }> = ({ order, openChat = false }) => {
  const { colors } = useTheme();
  const delivery = deliveryMethodInfo(order.delivery_method);
  const unread = toNumber(order.unread_messages);
  return (
    <Card3D
      onPress={() => router.push(`/merchant/order/${order.id}${openChat ? '?tab=chat' : ''}` as never)}
      padding={spacing.lg}
      radius={radii.xl}
      shadow="sm"
      style={styles.card}
      accessibilityLabel={`ออเดอร์ ${order.order_number} ${order.status_label}${unread > 0 ? ` มีข้อความใหม่ ${unread} ข้อความ` : ''}`}
    >
      <View style={styles.rowTop}>
        <View style={styles.flex}>
          <Text numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {order.order_number}
          </Text>
          <Text style={[typography.caption, { color: colors.textFaint }]}>{formatThaiDateTime(order.created_at)}</Text>
        </View>
        <View style={styles.pills}>
          <Pill label={order.status_label} tone={ORDER_STATUS_TONE[order.status] || 'neutral'} size="md" />
          {unread > 0 && <Pill label={`ข้อความใหม่ ${unread > 99 ? '99+' : unread}`} tone="gold" icon="chat-circle-dots" />}
        </View>
      </View>

      <View style={styles.rowItem}>
        {order.first_item?.product_image ? (
          <Image source={{ uri: order.first_item.product_image }} style={[styles.thumb, { backgroundColor: colors.inset }]} contentFit="cover" />
        ) : (
          <IconTile icon="package" size={56} />
        )}
        <View style={styles.flex}>
          <Text numberOfLines={2} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {order.first_item?.product_name || 'คำสั่งซื้อ'}
          </Text>
          <View style={styles.metaLine}>
            <Icon name="user" size={14} color={colors.textMuted} />
            <Text numberOfLines={1} style={[typography.caption, styles.shrinkText, { color: colors.textMuted }]}>
              {order.customer_name} · {toNumber(order.items_count)} ชิ้น
            </Text>
            {/* ตรา "ผ่านการอบรม" ของลูกค้า (server รุ่นเก่าไม่ส่ง = ไม่แสดง) */}
            <TrainingBadgeSeal value={order.customer_training_badge} role="buyer" size={14} compact />
            <View style={styles.flex} />
          </View>
          {order.is_multi_seller && (
            <View style={styles.metaLine}>
              <Icon name="info" size={13} color={colors.info} />
              <Text style={[typography.micro, styles.flex, { color: colors.info }]}>ออเดอร์รวมหลายร้าน แสดงเฉพาะของร้านคุณ</Text>
            </View>
          )}
        </View>
      </View>

      <View style={[styles.rowBottom, { backgroundColor: colors.inset }]}>
        <Icon name={delivery.icon} size={16} color={colors.textMuted} />
        <Text numberOfLines={2} style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
          {delivery.label} · {order.payment_method_label}
        </Text>
        <View style={styles.amounts}>
          <PriceText amount={order.seller_total} size="md" tone="gold" />
          {/* แบ่งเงินแล้ว = ยอดที่ร้านได้รับจริง · ยังไม่แบ่ง = ค่าสินค้าส่วนของร้าน (ยังไม่หักต้นทุนไรเดอร์/ยังไม่รวมค่าส่งพัสดุ) */}
          <Text style={[typography.micro, { color: colors.success }]}>
            {typeof order.net_payout === 'number'
              ? `ได้รับจริง ${formatBaht(order.net_payout)}`
              : `ส่วนของร้าน ${formatBaht(order.seller_earning)}`}
          </Text>
        </View>
      </View>
    </Card3D>
  );
};

type Blocked = { kind: 'not_seller' } | { kind: 'pending' } | { kind: 'suspended'; message: string } | null;

export default function MerchantOrdersScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ status?: string }>();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  // ร้านวางมือถือไว้ดูออเดอร์ระหว่างเตรียมของ → จอไม่ดับตอนหน้านี้อยู่ด้านหน้า
  useKeepScreenOn('merchant-orders', isAuthenticated);

  const [filter, setFilter] = useState<SellerOrderFilter>(
    params.status && VALID.has(params.status) ? (params.status as SellerOrderFilter) : 'to_confirm'
  );
  // ลิงก์เข้าหน้านี้ซ้ำขณะหน้ายังเปิดอยู่ (เช่น แตะช่อง "รอส่ง" บนวิดเจ็ตหน้าจอหลัก) → เปลี่ยนแท็บตามลิงก์ใหม่
  useEffect(() => {
    const next = params.status;
    if (next && VALID.has(next)) setFilter(next as SellerOrderFilter);
  }, [params.status]);
  const [orders, setOrders] = useState<SellerOrderListItem[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [initialLoading, setInitialLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [blocked, setBlocked] = useState<Blocked>(null);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const pageRef = useRef(1);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'more' | 'silent', targetFilter: SellerOrderFilter, targetPage: number) => {
      if (!isAuthenticated) {
        setInitialLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      if (mode === 'initial') setInitialLoading(true);
      if (mode === 'refresh') setRefreshing(true);
      if (mode === 'more') setLoadingMore(true);

      const res = await getSellerOrders({ status: targetFilter, page: targetPage, per_page: PER_PAGE });
      if (!mountedRef.current || requestId !== requestIdRef.current) return;

      if (res.success) {
        const list = Array.isArray(res.data?.orders) ? res.data.orders : [];
        setOrders((prev) => {
          if (mode !== 'more') return list;
          const seen = new Set(prev.map((o) => o.id));
          return [...prev, ...list.filter((o) => !seen.has(o.id))];
        });
        setPage(targetPage);
        pageRef.current = targetPage;
        const p = res.data?.pagination;
        setHasMore(!!p && (p.has_more ?? p.current_page < p.last_page));
        if (res.data?.counts && typeof res.data.counts === 'object') setCounts(res.data.counts);
        setError(null);
        setBlocked(null);
      } else if (res.code === 'NOT_A_SELLER') {
        setBlocked({ kind: 'not_seller' });
      } else if (res.code === 'STORE_PENDING') {
        // ร้านใหม่รอทีมงานอนุมัติ (server ใหม่บอก STORE_PENDING แทน "ถูกระงับ")
        setBlocked({ kind: 'pending' });
      } else if (res.code === 'STORE_SUSPENDED') {
        setBlocked({ kind: 'suspended', message: res.message });
      } else if (mode === 'initial' || mode === 'refresh') {
        setError(res.message);
      }

      setInitialLoading(false);
      setRefreshing(false);
      setLoadingMore(false);
    },
    [isAuthenticated]
  );

  useEffect(() => {
    setOrders([]);
    load('initial', filter, 1);
  }, [filter, load]);

  // กลับมาจากหน้าออเดอร์/แชท → รีเฟรชทันที (ป้ายข้อความใหม่/สถานะไม่ค้าง) — ครั้งแรกให้ useEffect ด้านบนโหลด
  const filterRef = useRef(filter);
  filterRef.current = filter;
  const focusedOnceRef = useRef(false);
  useFocusEffect(
    useCallback(() => {
      if (focusedOnceRef.current && pageRef.current === 1) load('silent', filterRef.current, 1);
      focusedOnceRef.current = true;
    }, [load])
  );

  // รีเฟรชเงียบๆ เฉพาะตอนดูหน้าแรก (ไม่ดึงรายการที่เลื่อนโหลดไว้ทิ้ง)
  useFocusEffect(
    useCallback(() => {
      const timer = setInterval(() => {
        if (pageRef.current === 1) load('silent', filter, 1);
      }, POLL_MS);
      return () => clearInterval(timer);
    }, [filter, load])
  );

  const header = (
    <TourTarget id="shop.orders-app.filters">
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}>
      {FILTERS.map((f) => (
        <Chip
          key={f.key}
          label={f.label}
          size="sm"
          selected={filter === f.key}
          count={f.countKey ? toNumber(counts[f.countKey]) || undefined : undefined}
          onPress={() => setFilter(f.key)}
        />
      ))}
    </ScrollView>
    </TourTarget>
  );

  const renderBody = () => {
    if (!isAuthenticated) {
      return (
        <EmptyState art="store" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      );
    }
    if (blocked?.kind === 'not_seller') {
      return (
        <EmptyState
          art="store"
          title="บัญชีนี้ยังไม่ได้เปิดร้าน"
          message="สมัครเปิดร้านในแอปได้เลย เมื่อร้านผ่านแล้วออเดอร์จะแสดงที่นี่"
          actionLabel="สมัครเปิดร้าน e-commerce"
          onAction={() => router.push('/merchant/apply' as never)}
        />
      );
    }
    if (blocked?.kind === 'pending') {
      return (
        <EmptyState
          icon="hourglass"
          title="คำขอเปิดร้านรอตรวจสอบ"
          message="ทีมงานจะแจ้งผลผ่านการแจ้งเตือน เมื่อร้านได้รับอนุมัติจะจัดการออเดอร์ที่นี่ได้ทันที"
          actionLabel="ดูสถานะคำขอ"
          onAction={() => router.push('/merchant/apply' as never)}
        />
      );
    }
    if (blocked?.kind === 'suspended') {
      return (
        <EmptyState
          variant="error"
          icon="prohibit"
          title="ร้านถูกระงับชั่วคราว"
          message={blocked.message}
          actionLabel="ติดต่อทีมงาน"
          onAction={() => router.push('/support')}
        />
      );
    }

    return (
      <FlatList
        data={orders}
        keyExtractor={(item) => String(item.id)}
        renderItem={({ item, index }) =>
          index === 0 ? (
            <TourTarget id="shop.orders-app.first">
              <OrderRow order={item} openChat={filter === 'unread_chat'} />
            </TourTarget>
          ) : (
            <OrderRow order={item} openChat={filter === 'unread_chat'} />
          )
        }
        ListHeaderComponent={header}
        ListEmptyComponent={
          initialLoading ? (
            <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
          ) : error ? (
            <EmptyState compact variant="error" message={error} onAction={() => load('initial', filter, 1)} />
          ) : (
            <EmptyState
              compact
              art="bag"
              title="ไม่มีออเดอร์ในสถานะนี้"
              message={
                filter === 'to_confirm'
                  ? 'ออเดอร์ใหม่จะแจ้งเตือนมาที่แอปทันที'
                  : filter === 'unread_chat'
                    ? 'ตอบลูกค้าครบแล้ว ข้อความใหม่จะแจ้งเตือนมาที่แอป'
                    : 'ลองดูแท็บอื่นนะ'
              }
            />
          )
        }
        ListFooterComponent={loadingMore ? <ActivityIndicator color={colors.gold} style={styles.footer} /> : null}
        contentContainerStyle={styles.list}
        onEndReached={() => {
          if (hasMore && !loadingMore && !initialLoading && !refreshing) load('more', filter, page + 1);
        }}
        onEndReachedThreshold={0.4}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load('refresh', filter, 1)}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
        showsVerticalScrollIndicator={false}
      />
    );
  };

  return (
    <Screen title="ออเดอร์ของร้าน" subtitle="ยืนยัน · เรียกไรเดอร์ · จัดส่ง" scroll={false}>
      {renderBody()}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  shrinkText: {
    flexShrink: 1,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  filters: {
    gap: spacing.sm,
    paddingTop: spacing.xs,
    paddingBottom: spacing.lg,
    paddingRight: spacing.sm,
  },
  list: {
    paddingHorizontal: spacing.screen,
    paddingBottom: spacing.xxxl,
  },
  card: {
    marginBottom: spacing.md,
  },
  rowTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    marginBottom: spacing.md,
  },
  pills: {
    alignItems: 'flex-end',
    gap: spacing.xs,
  },
  rowItem: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  thumb: {
    width: 56,
    height: 56,
    borderRadius: 15,
  },
  metaLine: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: 3,
  },
  rowBottom: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
    borderRadius: radii.md,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.md,
  },
  amounts: {
    alignItems: 'flex-end',
  },
  footer: {
    marginVertical: spacing.lg,
  },
});
