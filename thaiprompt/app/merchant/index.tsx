/**
 * ร้าน e-commerce ของฉัน (โหมดร้านค้า) — GET /seller/summary + ออเดอร์ใหม่ล่าสุด (SHOP-13 / SELLER-21)
 *
 * - ตัวเลขงานค้าง (กดแล้วไปรายการที่กรองไว้) + ยอดขาย/รายรับสุทธิ/ค่า GP ของเดือนนี้
 * - ออเดอร์ใหม่รอยืนยัน 5 รายการล่าสุด → แตะเพื่อจัดการในแอป
 * - (2026-09-26) จัดการสินค้า (/merchant/products) · ตั้งค่าร้าน/ปักหมุด (/merchant/store-settings) · สมัครเปิดร้าน e-commerce
 *   (/merchant/apply) ทำในแอปได้แล้ว — วางแผนราคา/กลยุทธ์ GP ยังอยู่บนเว็บไซต์ (WebsiteButton — ล็อกอินให้อัตโนมัติ)
 * - (ไรเดอร์รอบ 2) แถว "ค่าตอบแทนไรเดอร์" → /merchant/rider-pay?kind=shop
 * - ยังไม่มีร้าน (403 NOT_A_SELLER) → ชวนสมัครเปิดร้านในแอป · ร้านถูกระงับ (STORE_SUSPENDED) → แจ้งเหตุผล
 *   (คำขอเปิดร้านที่รออนุมัติ/ไม่ผ่าน ก็ได้ STORE_SUSPENDED จาก /seller/summary → เช็คสถานะคำขอแล้วแสดงให้ถูก)
 * - รีเฟรชเงียบๆ ทุก 30 วินาทีระหว่างเปิดหน้านี้ (ไม่มีสปินเนอร์เต็มจอ)
 * - AlertHealthBanner: เตือนเมื่อเครื่องนี้ตั้งค่าไว้จนเสียงออเดอร์อาจไม่ดัง
 * - ปุ่มสลับด้านบน → ร้านตลาดไทยพร้อม (/merchant/taladsod) ซึ่งเป็นอีกระบบ (รถเข็น/ตลาดนัด/ร้านอาหาร)
 *
 * หน้าตา: การ์ดน้ำเงินกรมท่าลายกนก (ชื่อร้านตัวมีเชิง + ยอดขายวันนี้ตัวเลขทอง) → งานค้าง (StatTile)
 *         → ออเดอร์ใหม่ → ปุ่มทองจัดการออเดอร์ → งานบนเว็บ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Image } from 'expo-image';
import { router, useFocusEffect } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { ReceivedGiftsCard } from '@/components/gifts';
import {
  getSellerOrders,
  getSellerSummary,
  type SellerOrderFilter,
  type SellerOrderListItem,
  type SellerSummary,
} from '@/services/api/merchantApi';
import {
  BannerSlider,
  BrandArt,
  Button3D,
  Card3D,
  EmptyState,
  Icon,
  Pill,
  PriceText,
  Screen,
  SectionHeader,
  StatTile,
  WebsiteButton,
} from '@/components/ui';
import { ORDER_STATUS_TONE, formatThaiDateTime, toNumber } from '@/components/shop';
import { HeroCard, IconTile, MerchantModeSwitch } from '@/components/merchant';
import { OrderCasesEntry } from '@/components/merchant/OrderCaseKit';
import { checkIsFreshMarketSeller } from '@/services/api/taladsodSellerApi';
import {
  getSellerApplication,
  getSellerStore,
  updateSellerStore,
  type SellerApplicationStatus,
} from '@/services/api/sellerStoreApi';
import { ToggleRow, deliveryMethodInfo } from '@/components/seller';
import { AlertHealthBanner } from '@/components/alerts/AlertHealthBanner';
import { BoardEntryCard } from '@/components/merchant/BoardEntryCard';
import { WorkModeBar } from '@/components/work/WorkModeBar';
import { DARK_THEME, useTheme, radii, spacing, typography } from '@/theme';
import { TrainingSeal } from '@/components/badges/TrustSeals';
import { parseTrainingBadges } from '@/components/badges/trainingBadge';
import { TrainingInviteCard } from '@/components/classroom/ClassroomKit';
import { GuideInviteCard } from '@/components/classroom/GuideKit';
import { TourTarget } from '@/components/eve/tour/EveTour';

const POLL_MS = 30000;

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; summary: SellerSummary }
  | { kind: 'not_seller' }
  | { kind: 'suspended'; message: string; reason: string | null }
  | { kind: 'error'; message: string };

/** กันคีย์หาย/เป็นสตริง — ตัวเลขเป็น number เสมอ */
const normalizeSummary = (d: SellerSummary): SellerSummary => ({
  store: d.store ?? null,
  counts: {
    to_confirm: toNumber(d.counts?.to_confirm),
    to_ship: toNumber(d.counts?.to_ship),
    shipping: toNumber(d.counts?.shipping),
    awaiting_payment: toNumber(d.counts?.awaiting_payment),
    rider_active: toNumber(d.counts?.rider_active),
  },
  sales: {
    today: toNumber(d.sales?.today),
    month: toNumber(d.sales?.month),
    month_net_earning: toNumber(d.sales?.month_net_earning),
    month_gp: toNumber(d.sales?.month_gp),
  },
});

const NewOrderRow: React.FC<{ order: SellerOrderListItem }> = ({ order }) => {
  const { colors } = useTheme();
  const delivery = deliveryMethodInfo(order.delivery_method);
  return (
    <Card3D
      onPress={() => router.push(`/merchant/order/${order.id}` as never)}
      padding={spacing.md}
      radius={radii.xl}
      shadow="sm"
      style={styles.orderCard}
      accessibilityLabel={`ออเดอร์ ${order.order_number} ของ ${order.customer_name}`}
    >
      <View style={styles.orderRow}>
        {order.first_item?.product_image ? (
          <Image source={{ uri: order.first_item.product_image }} style={[styles.thumb, { backgroundColor: colors.inset }]} contentFit="cover" />
        ) : (
          <IconTile icon="package" size={52} />
        )}
        <View style={styles.flex}>
          <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {order.first_item?.product_name || 'คำสั่งซื้อ'}
            {order.items_count > 1 ? ` +${order.items_count - 1}` : ''}
          </Text>
          <View style={styles.metaLine}>
            <Icon name={delivery.icon} size={14} color={colors.textMuted} />
            <Text numberOfLines={1} style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
              {order.customer_name} · {delivery.label} · {formatThaiDateTime(order.created_at)}
            </Text>
          </View>
        </View>
        <View style={styles.orderRight}>
          <PriceText amount={order.seller_total} size="md" tone="gold" />
          <Pill label={order.status_label} tone={ORDER_STATUS_TONE[order.status] || 'neutral'} />
        </View>
      </View>
    </Card3D>
  );
};

export default function MerchantScreen() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((state) => state.isAuthenticated);
  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [newOrders, setNewOrders] = useState<SellerOrderListItem[]>([]);
  const [refreshing, setRefreshing] = useState(false);
  const [hasFmShop, setHasFmShop] = useState(false);
  /** สถานะคำขอเปิดร้าน (เช็คเมื่อยังไม่มีร้าน/ร้านไม่เปิด — แยก "รออนุมัติ/ไม่ผ่าน" ออกจาก "ถูกระงับ") */
  const [application, setApplication] = useState<SellerApplicationStatus | null>(null);
  const userId = useAuthStore((s) => s.user?.id ?? null);
  const rawTrainingBadges = useAuthStore((s) => s.user?.training_badges);
  const sellerTraining = parseTrainingBadges(rawTrainingBadges)?.seller ?? null;
  const mountedRef = useRef(true);
  const busyRef = useRef(false);
  /** ทางลัดพักร้าน — null = ยังไม่รู้สถานะ (ซ่อนสวิตช์) */
  const [orderSwitch, setOrderSwitch] = useState<{
    accepting: boolean;
    blockReason: string | null;
    hasHours: boolean;
  } | null>(null);
  const [togglingOrders, setTogglingOrders] = useState(false);
  const toggleBusyRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (!isAuthenticated || busyRef.current) return;
    busyRef.current = true;
    const [result, orders] = await Promise.all([
      getSellerSummary(),
      getSellerOrders({ status: 'to_confirm', per_page: 5 }),
    ]);
    busyRef.current = false;
    if (!mountedRef.current) return;

    if (orders.success) {
      setNewOrders(Array.isArray(orders.data?.orders) ? orders.data.orders : []);
    }

    if (result.success && result.data) {
      setState({ kind: 'ready', summary: normalizeSummary(result.data) });
      return;
    }
    if (!result.success) {
      if (result.code === 'NOT_A_SELLER') {
        setState({ kind: 'not_seller' });
      } else if (result.code === 'STORE_SUSPENDED' || result.code === 'STORE_PENDING') {
        // STORE_PENDING (server ใหม่) → การ์ดสถานะคำขอด้านล่างจะแสดงแทนข้อความระงับ
        const reason = typeof result.data?.reason === 'string' && result.data.reason ? result.data.reason : null;
        setState({ kind: 'suspended', message: result.message, reason });
      } else {
        // โหลดซ้ำแล้วล้ม → เก็บข้อมูลเดิมไว้ ไม่ล้างหน้าจอ
        setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: result.message }));
      }
    }
  }, [isAuthenticated]);

  // เปิดหน้า → โหลด + รีเฟรชเงียบๆ ทุก 30 วินาที
  useFocusEffect(
    useCallback(() => {
      load();
      const timer = setInterval(load, POLL_MS);
      return () => clearInterval(timer);
    }, [load])
  );

  // ยังไม่มีร้าน e-commerce → เช็คว่ามีร้านตลาดไทยพร้อมไหม (ชวนไปหน้าร้านตลาดไทยพร้อมแทน)
  useEffect(() => {
    if (state.kind !== 'not_seller' || !userId) return;
    let alive = true;
    checkIsFreshMarketSeller(userId)
      .then((isFm) => {
        if (alive && mountedRef.current) setHasFmShop(isFm);
      })
      .catch(() => {});
    return () => {
      alive = false;
    };
  }, [state.kind, userId]);

  // ยังไม่มีร้าน / ร้านไม่เปิด → ดูสถานะคำขอเปิดร้าน (คำขอรออนุมัติ = ร้าน pending ซึ่ง summary ตอบว่า "ถูกระงับ")
  useEffect(() => {
    if (state.kind !== 'not_seller' && state.kind !== 'suspended') {
      setApplication(null);
      return;
    }
    let alive = true;
    getSellerApplication()
      .then((res) => {
        if (alive && mountedRef.current && res.success) setApplication(res.data);
      })
      .catch(() => {});
    return () => {
      alive = false;
    };
  }, [state.kind]);

  // สถานะรับออเดอร์ (สวิตช์พักร้าน) — โหลดเมื่อเปิดหน้าและร้านพร้อมขาย
  const loadOrderSwitch = useCallback(async () => {
    if (toggleBusyRef.current) return;
    const res = await getSellerStore();
    if (!mountedRef.current || toggleBusyRef.current || !res.success) return;
    setOrderSwitch({
      accepting: res.data.accepting_orders,
      blockReason: res.data.order_block_reason,
      hasHours: res.data.opening_hours !== null,
    });
  }, []);

  const isReady = state.kind === 'ready';
  useFocusEffect(
    useCallback(() => {
      if (isReady) loadOrderSwitch();
    }, [isReady, loadOrderSwitch])
  );

  const applyAccepting = async (next: boolean) => {
    if (toggleBusyRef.current) return;
    toggleBusyRef.current = true;
    setTogglingOrders(true);
    // แสดงผลทันที แล้วย้อนกลับถ้า server ไม่รับ
    setOrderSwitch((prev) => (prev ? { ...prev, accepting: next } : prev));
    const res = await updateSellerStore({ accepting_orders: next });
    toggleBusyRef.current = false;
    if (!mountedRef.current) return;
    setTogglingOrders(false);
    if (res.success) {
      setOrderSwitch({
        accepting: res.data.accepting_orders,
        blockReason: res.data.order_block_reason,
        hasHours: res.data.opening_hours !== null,
      });
    } else {
      setOrderSwitch((prev) => (prev ? { ...prev, accepting: !next } : prev));
      Alert.alert(next ? 'เปิดรับออเดอร์ไม่สำเร็จ' : 'พักร้านไม่สำเร็จ', res.message);
    }
  };

  const onToggleAccepting = (next: boolean) => {
    if (toggleBusyRef.current) return;
    if (next) {
      applyAccepting(true);
      return;
    }
    Alert.alert('พักรับออเดอร์?', 'ลูกค้าจะยังเห็นร้าน แต่สั่งซื้อไม่ได้จนกว่าจะเปิดอีกครั้ง', [
      { text: 'ยกเลิก', style: 'cancel' },
      { text: 'พักร้าน', style: 'destructive', onPress: () => applyAccepting(false) },
    ]);
  };

  const onRefresh = async () => {
    setRefreshing(true);
    await Promise.all([load(), state.kind === 'ready' ? loadOrderSwitch() : Promise.resolve()]);
    if (mountedRef.current) setRefreshing(false);
  };

  const openOrders = (status: SellerOrderFilter) => router.push(`/merchant/orders?status=${status}` as never);

  if (!isAuthenticated) {
    return (
      <Screen title="ร้าน e-commerce ของฉัน" scroll={false}>
        <EmptyState
          art="store"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูออเดอร์และยอดขายของร้าน"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  /** การ์ดสถานะคำขอเปิดร้าน (รออนุมัติ / ไม่ผ่าน) — null = ไม่มีคำขอค้าง */
  const applicationCard =
    application && (application.state === 'pending' || application.state === 'rejected') ? (
      <Card3D gradientBorder padding={spacing.xl} contentStyle={styles.centerBox}>
        <IconTile icon={application.state === 'pending' ? 'hourglass' : 'x-circle'} tone={application.state === 'pending' ? 'info' : 'danger'} size={64} />
        <Text style={[typography.serif, styles.centerText, styles.lead, { color: colors.textStrong }]}>
          {application.state === 'pending' ? 'คำขอเปิดร้านรอตรวจสอบ' : 'คำขอเปิดร้านยังไม่ผ่าน'}
        </Text>
        <Text style={[typography.body, styles.lead, styles.centerText, { color: colors.textMuted }]}>
          {application.state === 'pending'
            ? `ร้าน "${application.application?.store_name ?? ''}" · ทีมงานจะแจ้งผลผ่านการแจ้งเตือน`
            : application.rejection_reason
              ? `เหตุผล: ${application.rejection_reason}`
              : 'แก้ไขข้อมูลแล้วยื่นใหม่ได้เลย'}
        </Text>
        <Button3D
          title={application.state === 'pending' ? 'ดูสถานะคำขอ' : 'แก้ไขแล้วยื่นใหม่'}
          icon={application.state === 'pending' ? 'clipboard-text' : 'pencil-simple'}
          variant={application.state === 'pending' ? 'secondary' : 'primary'}
          size="lg"
          fullWidth
          style={styles.cta}
          onPress={() => router.push('/merchant/apply' as never)}
        />
      </Card3D>
    ) : null;

  const renderBody = () => {
    switch (state.kind) {
      case 'loading':
        return <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />;

      case 'not_seller':
        return (
          <>
            {hasFmShop && (
              <Card3D
                gradientBorder
                padding={spacing.lg}
                style={styles.fmCard}
              >
                <View style={styles.fmRow}>
                  <BrandArt name="basket" size={64} />
                  <View style={styles.flex}>
                    <Text style={[typography.h3, { color: colors.textStrong }]}>คุณมีร้านในตลาดไทยพร้อม</Text>
                    <Text style={[typography.bodySm, { color: colors.textMuted }]}>
                      เปิดร้าน รับออเดอร์ และจัดการสินค้าตลาดไทยพร้อมได้ที่ "ร้านตลาดไทยพร้อม"
                    </Text>
                  </View>
                </View>
                <Button3D
                  title="ไปที่ร้านตลาดไทยพร้อม"
                  icon="basket"
                  iconRight="arrow-right"
                  variant="primary"
                  size="md"
                  fullWidth
                  onPress={() => router.replace('/merchant/taladsod' as never)}
                  style={styles.fmCta}
                />
              </Card3D>
            )}
            {applicationCard ?? (
              <Card3D gradientBorder padding={spacing.xl} contentStyle={styles.centerBox}>
                <BrandArt name="store" size={128} />
                <Text style={[typography.serif, styles.centerText, { color: colors.textStrong }]}>ยังไม่มีร้านค้า</Text>
                <Text style={[typography.body, styles.lead, styles.centerText, { color: colors.textMuted }]}>
                  {application?.state === 'role_not_eligible'
                    ? 'บัญชีของคุณมีบทบาทเฉพาะอยู่แล้ว หากต้องการเปิดร้าน e-commerce ด้วย กรุณาติดต่อทีมงาน'
                    : 'สมัครเปิดร้านในแอปได้เลย เมื่อร้านพร้อมขาย ออเดอร์ใหม่จะแจ้งเตือนมาที่แอปนี้ และจัดการร้านในแอปได้ทันที'}
                </Text>
                {application?.state === 'role_not_eligible' ? (
                  <Button3D title="ติดต่อทีมงาน" icon="headset" variant="secondary" size="lg" fullWidth style={styles.cta} onPress={() => router.push('/support')} />
                ) : (
                  <Button3D
                    title="สมัครเปิดร้าน e-commerce"
                    icon="storefront"
                    iconRight="arrow-right"
                    size="lg"
                    fullWidth
                    style={styles.cta}
                    onPress={() => router.push('/merchant/apply' as never)}
                  />
                )}
              </Card3D>
            )}
          </>
        );

      case 'suspended':
        if (applicationCard) return applicationCard;
        return (
          <EmptyState
            compact
            variant="error"
            icon="prohibit"
            title="ร้านถูกระงับชั่วคราว"
            message={state.reason ? `${state.message}\nเหตุผล: ${state.reason}` : state.message}
            actionLabel="ติดต่อทีมงาน"
            onAction={() => router.push('/support')}
          />
        );

      case 'error':
        return <EmptyState compact variant="error" message={state.message} onAction={load} />;

      case 'ready': {
        const { store, counts, sales } = state.summary;
        return (
          <>
            {/* ร้าน + ยอดขาย (การ์ดน้ำเงินกรมท่า ตัวเลขเงินสีทอง) */}
            <TourTarget id="shop.dash-app.hero">
            <HeroCard>
              <View style={styles.storeRow}>
                {store?.logo ? (
                  <Image
                    source={{ uri: store.logo }}
                    style={[styles.logo, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}
                    contentFit="cover"
                  />
                ) : (
                  <View style={[styles.logo, styles.center, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}>
                    <BrandArt name="store" size={46} />
                  </View>
                )}
                <View style={styles.flex}>
                  <Text numberOfLines={1} style={[typography.serif, { color: colors.onHeader }]}>
                    {store?.name || 'ร้าน e-commerce ของฉัน'}
                  </Text>
                  <View style={styles.pills}>
                    {store?.is_verified && <Pill label="ร้านยืนยันแล้ว" tone="success" icon="seal-check" />}
                    {/* ตรา "ผ่านการอบรม" ของเจ้าของร้าน (โปรไฟล์ /me → training_badges.seller) */}
                    {!!sellerTraining && (
                      <TrainingSeal size={22} needsRefresh={sellerTraining.needs_refresh} label={sellerTraining.label} compact />
                    )}
                    {store && (
                      <Pill
                        label={store.rider_delivery_enabled ? 'เปิดส่งของด่วน' : 'ส่งพัสดุ'}
                        tone={store.rider_delivery_enabled ? 'gold' : 'neutral'}
                        icon={store.rider_delivery_enabled ? 'moped' : 'package'}
                      />
                    )}
                    {store && !store.is_active && <Pill label="ปิดร้านอยู่" tone="danger" />}
                  </View>
                </View>
              </View>

              <TourTarget id="shop.dash-app.sales">
              <View style={[styles.todayBox, { borderTopColor: colors.headerGlassBorder }]}>
                <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>ยอดขายวันนี้</Text>
                <PriceText amount={sales.today} size="xl" style={[typography.moneyLg, { color: colors.goldLight }]} />
              </View>

              <View style={[styles.kpiRow, { borderTopColor: colors.headerGlassBorder }]}>
                <View style={styles.flex}>
                  <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>ยอดขายเดือนนี้</Text>
                  <PriceText amount={sales.month} size="md" style={{ color: colors.onHeader }} />
                </View>
                <View style={[styles.kpiDivider, { backgroundColor: colors.headerGlassBorder }]} />
                {/* เงินเข้าใช้เขียวสว่างของชุดสีโหมดมืด — การ์ดน้ำเงินนี้มืดเสมอทั้งสองโหมด */}
                <View style={styles.flex}>
                  <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>ค่าสินค้าส่วนของร้านเดือนนี้</Text>
                  <PriceText amount={sales.month_net_earning} size="md" style={{ color: DARK_THEME.colors.success }} />
                </View>
              </View>
              <View style={[styles.gpRow, { backgroundColor: colors.headerGlass }]}>
                <Icon name="percent" size={15} color={colors.goldLight} />
                <Text style={[typography.caption, styles.flex, { color: colors.onHeaderMuted }]}>ค่า GP เดือนนี้</Text>
                <PriceText amount={sales.month_gp} size="sm" style={{ color: colors.onHeader }} />
              </View>
              </TourTarget>
            </HeroCard>
            </TourTarget>

            {/* ทางลัดพักร้าน / เปิดรับออเดอร์ */}
            {!!orderSwitch && (
              <TourTarget id="shop.dash-app.switch">
              <Card3D padding={spacing.md} shadow="sm" style={styles.warning}>
                <ToggleRow
                  icon={orderSwitch.accepting ? 'storefront' : 'pause'}
                  title={orderSwitch.accepting ? 'เปิดรับออเดอร์อยู่' : 'พักร้านอยู่'}
                  description={
                    orderSwitch.blockReason
                      ? `ตอนนี้ลูกค้ายังสั่งไม่ได้: ${orderSwitch.blockReason}`
                      : orderSwitch.accepting
                        ? orderSwitch.hasHours
                          ? 'รับออเดอร์ตามเวลาเปิด-ปิดที่ตั้งไว้'
                          : 'รับออเดอร์ตลอด 24 ชม.'
                        : 'ลูกค้าเห็นร้านแต่สั่งซื้อไม่ได้'
                  }
                  value={orderSwitch.accepting}
                  onValueChange={onToggleAccepting}
                  disabled={togglingOrders}
                  tone={orderSwitch.accepting ? 'success' : 'danger'}
                  style={styles.switchRow}
                />
                <Button3D
                  title="ตั้งเวลาเปิด-ปิด"
                  icon="clock"
                  size="sm"
                  variant="ghost"
                  style={styles.warningCta}
                  onPress={() => router.push('/merchant/store-settings' as never)}
                />
              </Card3D>
              </TourTarget>
            )}

            {store?.rider_delivery_enabled && !store.has_pickup_location && (
              <TourTarget id="shop.dash-app.pin">
              <Card3D padding={spacing.md} shadow="sm" style={styles.warning}>
                <View style={styles.warningRow}>
                  <IconTile icon="map-pin" tone="warning" />
                  <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
                    ยังไม่ได้ปักหมุดจุดรับสินค้า ผู้ซื้อจะยังเลือกส่งของด่วนไม่ได้
                  </Text>
                </View>
                <Button3D
                  title="ปักหมุดจุดรับของ"
                  icon="map-pin"
                  size="sm"
                  variant="secondary"
                  style={styles.warningCta}
                  onPress={() => router.push('/merchant/store-settings' as never)}
                />
              </Card3D>
              </TourTarget>
            )}

            {/* งานค้าง */}
            <TourTarget id="shop.dash-app.counts">
            <SectionHeader title="ออเดอร์ที่ต้องจัดการ" actionLabel="ดูทั้งหมด" onAction={() => openOrders('all')} style={styles.sectionHeader} />
            <View style={styles.grid}>
              <StatTile label="รอยืนยัน" value={counts.to_confirm} icon="bell-ringing" tone="warning" style={styles.tile} onPress={() => openOrders('to_confirm')} />
              <StatTile label="รอจัดส่ง" value={counts.to_ship} icon="package" tone="gold" style={styles.tile} onPress={() => openOrders('to_ship')} />
              <StatTile
                label="กำลังจัดส่ง"
                value={counts.shipping}
                icon="truck"
                tone="info"
                caption={counts.rider_active > 0 ? `ไรเดอร์กำลังวิ่ง ${counts.rider_active} งาน` : undefined}
                style={styles.tile}
                onPress={() => openOrders('shipping')}
              />
              <StatTile
                label="รอลูกค้าชำระ"
                value={counts.awaiting_payment}
                icon="hourglass"
                tone="neutral"
                style={styles.tile}
                onPress={() => openOrders('awaiting_payment')}
              />
            </View>
            </TourTarget>

            {/* ออเดอร์ใหม่ */}
            <TourTarget id="shop.dash-app.new-orders">
            <SectionHeader
              title="ออเดอร์ใหม่รอยืนยัน"
              actionLabel={newOrders.length > 0 ? 'ทั้งหมด' : undefined}
              onAction={() => openOrders('to_confirm')}
              style={styles.sectionHeader}
            />
            {newOrders.length === 0 ? (
              <Card3D variant="flat" padding={spacing.lg}>
                <View style={styles.emptyRow}>
                  <IconTile icon="bell-ringing" tone="gold" />
                  <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>
                    ยังไม่มีออเดอร์ใหม่ เมื่อมีออเดอร์เข้า แอปจะแจ้งเตือนทันที
                  </Text>
                </View>
              </Card3D>
            ) : (
              newOrders.map((o) => <NewOrderRow key={o.id} order={o} />)
            )}
            </TourTarget>

            <TourTarget id="shop.dash-app.all-orders">
            <Button3D
              title="จัดการออเดอร์ทั้งหมด"
              icon="receipt"
              iconRight="arrow-right"
              size="lg"
              fullWidth
              onPress={() => openOrders('all')}
              style={styles.sectionHeader}
            />
            </TourTarget>

            {/* เรื่องที่แอดมินตรวจ (ออเดอร์จ่ายแล้วที่ร้านยกเลิกหรือไม่กดรับ · server รุ่นเก่า = ซ่อนเอง) */}
            <OrderCasesEntry style={styles.warning} />

            {/* ชวนอบรมร้านค้า (ห้องเรียน · ไม่บังคับ — ผ่านแล้ว/ยังไม่มีหลักสูตร = ซ่อนเอง) */}
            <TrainingInviteCard role="seller" style={styles.sectionHeader} />
            <GuideInviteCard role="seller" />

            {/* ทิปและสติ๊กเกอร์ของขวัญจากลูกค้า/ผู้ชมไลฟ์ (โหลดใหม่ทุกครั้งที่กลับมาหน้านี้) */}
            <ReceivedGiftsCard title="ทิปและของขวัญจากลูกค้า" limit={3} style={styles.sectionHeader} />

            {/* จัดการร้านในแอป */}
            <TourTarget id="shop.dash-app.manage">
            <SectionHeader title="จัดการร้าน" subtitle="สินค้า สต็อก และข้อมูลร้าน" style={styles.sectionHeader} />
            <Card3D padding={spacing.lg}>
              <Button3D
                title="สินค้าของร้าน"
                icon="package"
                iconRight="arrow-right"
                variant="navy"
                fullWidth
                onPress={() => router.push('/merchant/products' as never)}
              />
              <View style={styles.webRow}>
                <Button3D
                  title="เพิ่มสินค้า"
                  icon="plus"
                  size="sm"
                  variant="secondary"
                  style={styles.flex}
                  onPress={() => router.push('/merchant/products/new' as never)}
                />
                <Button3D
                  title="ตั้งค่าร้าน"
                  icon="gear-six"
                  size="sm"
                  variant="secondary"
                  style={styles.flex}
                  onPress={() => router.push('/merchant/store-settings' as never)}
                />
              </View>
              {/* ค่าตอบแทนไรเดอร์ (ไรเดอร์รอบ 2) — โบนัส / ส่งฟรี / คำแนะนำ */}
              <Pressable
                onPress={() =>
                  router.push(
                    `/merchant/rider-pay?kind=shop${store?.name ? `&name=${encodeURIComponent(store.name)}` : ''}` as never
                  )
                }
                accessibilityRole="button"
                accessibilityLabel="ค่าตอบแทนไรเดอร์ ตั้งโบนัสไรเดอร์และส่งฟรี"
                style={({ pressed }) => [styles.riderPayRow, { borderTopColor: colors.divider, opacity: pressed ? 0.7 : 1 }]}
              >
                <IconTile icon="moped" tone="gold" />
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ค่าตอบแทนไรเดอร์</Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>โบนัสไรเดอร์ของออเดอร์จากเครื่อง POS</Text>
                </View>
                <Icon name="caret-right" size={18} color={colors.textFaint} />
              </Pressable>
              {/* 📞 ลูกค้าโทรสอบถามร้าน — รายการสายและสายที่ไม่ได้รับ */}
              <Pressable
                onPress={() => router.push('/merchant/calls' as never)}
                accessibilityRole="button"
                accessibilityLabel="สายจากลูกค้า ดูคนที่โทรสอบถามร้านและสายที่ไม่ได้รับ"
                style={({ pressed }) => [styles.riderPayRow, { borderTopColor: colors.divider, opacity: pressed ? 0.7 : 1 }]}
              >
                <IconTile icon="phone" tone="success" />
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>สายจากลูกค้า</Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>คนที่โทรสอบถามร้าน และสายที่ไม่ได้รับ</Text>
                </View>
                <Icon name="caret-right" size={18} color={colors.textFaint} />
              </Pressable>
              {/* ไลฟ์สดขายของ — สร้างไลฟ์ ใส่สินค้าราคาไลฟ์ ปักหมุด และเริ่มออกอากาศจากแอปนี้ (หน้าเว็บ /seller/live ส่งผู้ขายมาที่นี่) */}
              <Pressable
                onPress={() => router.push('/merchant/live' as never)}
                accessibilityRole="button"
                accessibilityLabel="ไลฟ์สดขายของ สร้างไลฟ์และเริ่มออกอากาศจากแอป"
                style={({ pressed }) => [styles.riderPayRow, { borderTopColor: colors.divider, opacity: pressed ? 0.7 : 1 }]}
              >
                <IconTile icon="broadcast" tone="danger" />
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ไลฟ์สดขายของ</Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>สร้างไลฟ์ ตั้งราคาไลฟ์ และเริ่มออกอากาศจากแอป</Text>
                </View>
                <Icon name="caret-right" size={18} color={colors.textFaint} />
              </Pressable>
            </Card3D>
            </TourTarget>

            {/* งานบนเว็บ */}
            <TourTarget id="shop.dash-app.web">
            <SectionHeader title="เครื่องมือบนเว็บไซต์" subtitle="วางแผนราคา กลยุทธ์ GP คูปอง วิเคราะห์ยอดขาย และป้ายหน้าร้าน" style={styles.sectionHeader} />
            <Card3D padding={spacing.lg}>
              <WebsiteButton path="/seller/pricing/planner" label="วางแผนราคา & กลยุทธ์ GP" icon="chart-bar" variant="navy" fullWidth />
              {/* คูปองส่วนลดของร้าน + รายงานยอดขาย ยังมีแค่บนเว็บ */}
              <View style={styles.webRow}>
                <WebsiteButton path="/seller/coupons" label="คูปองส่วนลด" icon="ticket" size="sm" variant="secondary" style={styles.flex} />
                <WebsiteButton path="/seller/analytics" label="วิเคราะห์ยอดขาย" icon="chart-line-up" size="sm" variant="secondary" style={styles.flex} />
              </View>
              <View style={styles.webRow}>
                <WebsiteButton path="/qr-barcode/vinyl" label="ป้ายหน้าร้าน" icon="qr-code" size="sm" variant="secondary" style={styles.flex} />
              </View>
              <View style={styles.webNoteRow}>
                <Icon name="lock" size={13} color={colors.textFaint} />
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  เปิดในเบราว์เซอร์และเข้าสู่ระบบให้อัตโนมัติ
                </Text>
              </View>
            </Card3D>
            </TourTarget>
          </>
        );
      }
      default:
        return null;
    }
  };

  return (
    <Screen title="ร้าน e-commerce ของฉัน" subtitle="ออเดอร์และยอดขาย" refreshing={refreshing} onRefresh={onRefresh}>
      <TourTarget id="shop.dash-app.mode">
        <MerchantModeSwitch current="shop" />
      </TourTarget>
      {/* เครื่องนี้ยังไม่พร้อมให้ออเดอร์ดัง → บอกพร้อมปุ่มแก้ (พร้อมแล้ว = ไม่แสดง) */}
      {state.kind === 'ready' && <AlertHealthBanner role="shop" style={styles.alertHealth} />}
      {state.kind === 'ready' && <BoardEntryCard style={styles.alertHealth} />}
      <View style={styles.bannerWrap}>
        <BannerSlider placement="merchant" height={140} autoPlay={false} />
      </View>
      {renderBody()}
      {state.kind === 'ready' && <WorkModeBar mode="shop" style={styles.workMode} />}
      {state.kind !== 'loading' && state.kind !== 'not_seller' && (
        <TourTarget id="shop.dash-app.help" style={{ alignSelf: 'center' }}>
          <Button3D title="ช่วยเหลือร้านค้า" icon="lifebuoy" variant="ghost" size="sm" onPress={() => router.push('/support')} style={styles.help} />
        </TourTarget>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  alertHealth: {
    marginBottom: spacing.lg,
  },
  workMode: {
    marginTop: spacing.xl,
  },
  switchRow: {
    borderTopWidth: 0,
    paddingTop: 0,
  },
  flex: {
    flex: 1,
  },
  center: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  centerText: {
    textAlign: 'center',
  },
  centerBox: {
    alignItems: 'center',
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  bannerWrap: {
    marginHorizontal: -spacing.screen,
    marginBottom: spacing.lg,
  },
  lead: {
    marginTop: spacing.sm,
  },
  cta: {
    marginTop: spacing.xl,
  },
  fmRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  fmCta: {
    marginTop: spacing.md,
  },
  // ---------- การ์ดน้ำเงิน ----------
  storeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  logo: {
    width: 56,
    height: 56,
    borderRadius: 18,
    borderWidth: 1,
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.xs,
  },
  todayBox: {
    marginTop: spacing.lg,
    paddingTop: spacing.md,
    borderTopWidth: 1,
  },
  kpiRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.md,
    paddingTop: spacing.md,
    borderTopWidth: 1,
  },
  kpiDivider: {
    width: 1,
    alignSelf: 'stretch',
  },
  gpRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
    borderRadius: radii.sm,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.md,
  },
  // ---------- เนื้อหา ----------
  warning: {
    marginTop: spacing.md,
  },
  warningRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  warningCta: {
    marginTop: spacing.md,
    alignSelf: 'flex-start',
  },
  sectionHeader: {
    marginTop: spacing.xxl,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    rowGap: spacing.md,
  },
  tile: {
    width: '48%',
  },
  emptyRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  orderCard: {
    marginBottom: spacing.sm,
  },
  orderRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  orderRight: {
    alignItems: 'flex-end',
    gap: spacing.xs,
  },
  metaLine: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: 2,
  },
  thumb: {
    width: 52,
    height: 52,
    borderRadius: 15,
  },
  webRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  riderPayRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    borderTopWidth: 1,
    marginTop: spacing.md,
    paddingTop: spacing.md,
    minHeight: 56,
  },
  webNoteRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 5,
    marginTop: spacing.md,
  },
  help: {
    marginTop: spacing.lg,
    alignSelf: 'center',
  },
  fmCard: {
    marginBottom: spacing.lg,
  },
});
