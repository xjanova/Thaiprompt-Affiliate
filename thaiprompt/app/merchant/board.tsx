/**
 * กระดานออเดอร์ (2026-12-25) — ร้าน e-commerce + ร้านตลาดไทยพร้อมไว้จอเดียว แบ่งเป็น ใหม่ / ทำอยู่ / พร้อม
 *
 * - GET /seller/board ทุก 15 วินาทีเฉพาะตอนเปิดหน้านี้ + โหลดทันทีเมื่อมีแจ้งเตือนออเดอร์
 * - กดปุ่มแล้วช่องที่เปิดอยู่ว่าง → พาไปช่องที่ออเดอร์ใบนั้นย้ายไปให้เอง (มีออเดอร์เดียวทำต่อได้เลยไม่ต้องหา)
 * - เน็ตหลุด = คงออเดอร์เดิมไว้บนจอ + บอกว่าข้อมูลเมื่อกี่โมง · ปุ่มที่กดเข้าคิวส่งให้เอง
 * - เปิดกระดานค้างไว้เสียงเตือนออเดอร์ใหม่ยังดังตามปกติ (ไม่นับว่าเปิดดูออเดอร์ใบนั้นแล้ว)
 * - server รุ่นเก่าไม่มีกระดาน (404) → ลิงก์ไปหน้ารายการเดิม
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, EmptyState, Screen, selectionHaptic } from '@/components/ui';
import { NoticeBanner } from '@/components/merchant';
import { BoardOrderCard } from '@/components/merchant/BoardOrderCard';
import { clockTh } from '@/components/merchant/fmHelpers';
import { WorkModeBar } from '@/components/work/WorkModeBar';
import { useFmOrderActions } from '@/components/merchant/useFmOrderActions';
import { useShopOrderActions } from '@/components/merchant/useShopOrderActions';
import { useFocusedInterval, useMountedRef } from '@/components/taladsod/hooks';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { useKeepScreenOn } from '@/hooks/useKeepScreenOn';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { getSellerBoard, type BoardCard, type BoardColumn, type SellerBoard } from '@/services/api/sellerBoardApi';
import { addNotificationReceivedListener } from '@/services/notifications';
import { useAuthStore } from '@/stores/authStore';
import { useTheme, radii, spacing, typography } from '@/theme';

const POLL_MS = 15_000;
const NOTICE_MS = 4_000;

const COLUMNS: Array<{ key: BoardColumn; label: string; empty: string }> = [
  { key: 'new', label: 'ใหม่', empty: 'ยังไม่มีออเดอร์ใหม่' },
  { key: 'doing', label: 'ทำอยู่', empty: 'ไม่มีออเดอร์ที่กำลังทำ' },
  { key: 'ready', label: 'พร้อม', empty: 'ยังไม่มีออเดอร์ที่รอคนมารับ' },
];

const keyOf = (card: BoardCard): string => `${card.source}-${card.order.id}`;

/** ช่องแรกที่มีงาน ตามลำดับความด่วน */
export const firstColumnWithWork = (cards: readonly BoardCard[]): BoardColumn =>
  COLUMNS.find((c) => cards.some((card) => card.column === c.key))?.key ?? 'new';

export default function MerchantBoardScreen() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  // ?focus=fresh-market-12 / shop-34 → เปิดช่องของออเดอร์นั้นและไฮไลต์
  const { focus } = useLocalSearchParams<{ focus?: string }>();
  useSensitiveScreen('merchant-board');
  useKeepScreenOn('merchant-board', isAuthenticated);

  const [board, setBoard] = useState<SellerBoard | null>(null);
  const [column, setColumn] = useState<BoardColumn | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<{ message: string; code: string; status: number } | null>(null);
  /** โหลดรอบล่าสุดไม่ผ่าน → เวลาของข้อมูลที่ยังแสดงอยู่ */
  const [staleSince, setStaleSince] = useState<number | null>(null);
  const [notice, setNotice] = useState<{ tone: 'success' | 'warning'; text: string } | null>(null);
  const [now, setNow] = useState(Date.now());

  const mountedRef = useMountedRef();
  const requestIdRef = useRef(0);
  const loadedAtRef = useRef(0);
  const noticeTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  /** ออเดอร์ที่ร้านเพิ่งกด — ใช้ตามไปช่องใหม่เมื่อช่องเดิมว่าง */
  const actedRef = useRef<string | null>(null);

  useEffect(
    () => () => {
      if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
    },
    []
  );

  const showNotice = useCallback(
    (tone: 'success' | 'warning', text: string) => {
      if (!mountedRef.current) return;
      if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
      setNotice({ tone, text });
      noticeTimerRef.current = setTimeout(() => mountedRef.current && setNotice(null), NOTICE_MS);
    },
    [mountedRef]
  );

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!isAuthenticated) {
        setLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      if (mode === 'initial') setLoading(true);
      if (mode === 'refresh') setRefreshing(true);
      const res = await getSellerBoard();
      if (!mountedRef.current || requestId !== requestIdRef.current) return;

      if (res.success) {
        const { cards } = res.data;
        const acted = actedRef.current ? cards.find((c) => keyOf(c) === actedRef.current) : undefined;
        actedRef.current = null;
        loadedAtRef.current = Date.now();
        setBoard(res.data);
        setStaleSince(null);
        setError(null);
        setColumn((prev) => {
          if (!prev) return cards.find((c) => keyOf(c) === focus)?.column ?? firstColumnWithWork(cards);
          return acted && !cards.some((c) => c.column === prev) ? acted.column : prev;
        });
      } else if (loadedAtRef.current) {
        setStaleSince(loadedAtRef.current);
      } else {
        setError({ message: res.message, code: res.code, status: res.status });
      }
      setNow(Date.now());
      setLoading(false);
      setRefreshing(false);
    },
    [isAuthenticated, focus, mountedRef]
  );

  // เปลี่ยนบัญชี/ล็อกอินใหม่ → เริ่มใหม่ ไม่โชว์ออเดอร์ของบัญชีเดิม
  useEffect(() => {
    loadedAtRef.current = 0;
    setBoard(null);
    setColumn(null);
    load('initial');
  }, [load]);

  useFocusedInterval(() => load('silent'), POLL_MS, isAuthenticated);

  useFocusEffect(
    useCallback(() => {
      // กลับมาจากหน้ารายละเอียด (เรียกไรเดอร์ / แจ้งพัสดุ) → สถานะเปลี่ยนไปแล้ว
      if (loadedAtRef.current) load('silent');
      const sub = addNotificationReceivedListener((notification) => {
        const data = notification?.request?.content?.data as Record<string, unknown> | undefined;
        if (data?.type === 'fresh_market_order' || data?.type === 'shop_order') load('silent');
      });
      return () => sub.remove();
    }, [load])
  );

  // ---------- ปุ่ม ----------
  const { handleAction, sheets } = useFmOrderActions({
    onUpdated: (updated) => {
      actedRef.current = `fresh-market-${updated.id}`;
      setBoard((prev) =>
        prev
          ? {
              ...prev,
              cards: prev.cards.map((c) => (c.source === 'fresh-market' && c.order.id === updated.id ? { ...c, order: updated } : c)),
            }
          : prev
      );
      load('silent');
    },
    onStale: () => load('silent'),
    onNotice: showNotice,
  });
  const { handleShopAction } = useShopOrderActions({
    onChanged: (orderId) => {
      if (orderId) actedRef.current = `shop-${orderId}`;
      load('silent');
    },
    onNotice: showNotice,
  });

  // ---------- แสดงผล ----------
  const current = column ?? 'new';
  const counts = useMemo(() => {
    const result: Record<BoardColumn, number> = { new: 0, doing: 0, ready: 0 };
    board?.cards.forEach((c) => {
      result[c.column] += 1;
    });
    return result;
  }, [board]);
  const visible = useMemo(() => (board?.cards ?? []).filter((c) => c.column === current), [board, current]);

  if (!isAuthenticated) {
    return (
      <Screen title="กระดานออเดอร์" scroll={false}>
        <EmptyState art="store" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  if (!board) {
    const noShop = error?.code === 'NOT_A_SELLER';
    // ระบบหลังบ้านรุ่นเก่ายังไม่มีกระดาน → หน้ารายการเดิมยังใช้ได้ครบ
    const oldServer = error?.status === 404;
    return (
      <Screen title="กระดานออเดอร์" scroll={false} contentStyle={styles.pad}>
        {loading ? (
          <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
        ) : noShop ? (
          <EmptyState
            art="store"
            title="ยังไม่มีร้าน"
            message="เปิดร้านก่อน แล้วออเดอร์ทุกช่องทางจะมารวมที่นี่"
            actionLabel="สมัครเปิดร้าน"
            onAction={() => router.push('/merchant/taladsod' as never)}
          />
        ) : oldServer ? (
          <View style={styles.fallback}>
            <EmptyState compact art="store" title="กระดานรวมยังไม่พร้อม" message="ดูออเดอร์แยกตามร้านไปก่อนได้เลย" />
            <Button3D title="ออเดอร์ร้านตลาดไทยพร้อม" icon="basket" fullWidth onPress={() => router.replace('/merchant/taladsod/orders' as never)} />
            <Button3D title="ออเดอร์ร้าน e-commerce" icon="storefront" variant="secondary" fullWidth onPress={() => router.replace('/merchant/orders' as never)} />
          </View>
        ) : (
          <EmptyState variant="error" message={error?.message ?? 'โหลดออเดอร์ไม่สำเร็จ'} onAction={() => load('initial')} />
        )}
      </Screen>
    );
  }

  const nextWork = COLUMNS.find((c) => c.key !== current && counts[c.key] > 0);

  return (
    <Screen
      title="กระดานออเดอร์"
      subtitle="ทุกร้านของคุณในจอเดียว"
      scroll={false}
      right={
        <Button3D
          title="จัดการร้าน"
          icon="storefront"
          size="sm"
          variant="ghost"
          onPress={() => router.push((board.hasFreshShop ? '/merchant/taladsod' : '/merchant') as never)}
        />
      }
    >
      <TourTarget id="shop.board-app.tabs">
        <View style={styles.tabs} accessibilityRole="tablist">
          {COLUMNS.map((c) => {
            const selected = c.key === current;
            const urgent = c.key === 'new' && counts.new > 0 && !selected;
            return (
              <Pressable
                key={c.key}
                onPress={() => {
                  selectionHaptic();
                  setColumn(c.key);
                }}
                accessibilityRole="tab"
                accessibilityState={{ selected }}
                accessibilityLabel={`${c.label} ${counts[c.key]} ออเดอร์`}
                style={({ pressed }) => [
                  styles.tab,
                  {
                    backgroundColor: selected ? colors.goldSoft : urgent ? colors.warningSoft : colors.card,
                    borderColor: selected ? colors.gold : urgent ? colors.warning : colors.border,
                    opacity: pressed ? 0.8 : 1,
                  },
                ]}
              >
                <Text style={[typography.h1, { color: urgent ? colors.warning : colors.textStrong }]}>{counts[c.key]}</Text>
                <Text style={[typography.bodyStrong, { color: urgent ? colors.warning : colors.text }]}>{c.label}</Text>
              </Pressable>
            );
          })}
        </View>
      </TourTarget>

      <FlatList
        data={visible}
        keyExtractor={keyOf}
        contentContainerStyle={styles.list}
        showsVerticalScrollIndicator={false}
        ListHeaderComponent={
          <View>
            {staleSince !== null && (
              <NoticeBanner tone="warning" text={`เน็ตมีปัญหา กำลังแสดงข้อมูลเมื่อ ${clockTh(new Date(staleSince).toISOString())}`} style={styles.banner} />
            )}
            {board.freshShopOpen === false && (
              <View style={styles.banner}>
                <NoticeBanner tone="warning" text="ร้านตลาดไทยพร้อมปิดอยู่ ลูกค้ายังสั่งไม่ได้" />
                <Button3D
                  title="ไปเปิดร้าน"
                  icon="storefront"
                  variant="secondary"
                  size="sm"
                  onPress={() => router.push('/merchant/taladsod' as never)}
                  style={styles.openShop}
                />
              </View>
            )}
            {!!notice && <NoticeBanner tone={notice.tone} text={notice.text} style={styles.banner} />}
          </View>
        }
        renderItem={({ item, index }) => {
          const card = (
            <BoardOrderCard
              card={item}
              now={now}
              highlighted={keyOf(item) === focus}
              onFmAction={handleAction}
              onShopAction={handleShopAction}
              onRiderPickedUp={() => load('silent')}
            />
          );
          return index === 0 ? <TourTarget id="shop.board-app.first">{card}</TourTarget> : card;
        }}
        ListEmptyComponent={
          <EmptyState
            compact
            art="cart"
            title={COLUMNS.find((c) => c.key === current)?.empty ?? ''}
            message={nextWork ? undefined : 'ออเดอร์ใหม่จะเด้งแจ้งเตือน และจอนี้อัปเดตเองทุก 15 วินาที'}
            actionLabel={nextWork ? `ดู${nextWork.label} ${counts[nextWork.key]} ออเดอร์` : undefined}
            onAction={nextWork ? () => setColumn(nextWork.key) : undefined}
          />
        }
        ListFooterComponent={<WorkModeBar mode="shop" style={styles.workMode} />}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load('refresh')}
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
  pad: { paddingHorizontal: spacing.screen },
  loader: { marginTop: spacing.xxxl },
  fallback: { gap: spacing.md },
  tabs: { flexDirection: 'row', gap: spacing.sm, paddingHorizontal: spacing.screen, paddingVertical: spacing.md },
  tab: {
    flex: 1,
    minHeight: 72,
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: radii.lg,
    borderWidth: 1.5,
  },
  list: { paddingHorizontal: spacing.screen, paddingBottom: spacing.xxxl * 2 },
  banner: { marginBottom: spacing.md },
  workMode: { marginTop: spacing.xl },
  openShop: { alignSelf: 'flex-start', marginTop: spacing.sm },
});
