/**
 * การจองบริการของฉัน — แท็บ กำลังดำเนินการ / ประวัติ
 *
 * GET /bookings?page= (paginator ของ Laravel) แล้วแยกแท็บในแอปตามสถานะ
 * (server กรองได้ทีละสถานะเท่านั้น จึงดึงรวมแล้วแบ่งเอง) · เลื่อนสุด = โหลดหน้าถัดไป
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { FlatList, RefreshControl, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Card3D, Chip, EmptyState, Icon, PriceText, Screen } from '@/components/ui';
import { BookingStatusPill, CategoryBadge, firstImage } from '@/components/services/ServiceKit';
import { useTheme, spacing, radii, typography } from '@/theme';
import { getMyBookings, type ServiceBooking } from '@/services/api/serviceBookingApi';
import { formatThaiDateTimeShort, isActiveBooking, toNum } from '@/utils/serviceBooking';

type Tab = 'active' | 'history';

export default function MyServiceBookingsScreen() {
  const { colors } = useTheme();
  const [tab, setTab] = useState<Tab>('active');
  const [items, setItems] = useState<ServiceBooking[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const mountedRef = useRef(true);
  const loadedRef = useRef(false);
  const reqRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async (mode: 'initial' | 'refresh' | 'silent' | 'more', nextPage = 1) => {
    const id = ++reqRef.current;
    if (mode === 'refresh') setRefreshing(true);
    if (mode === 'more') setLoadingMore(true);
    const res = await getMyBookings({ page: nextPage });
    if (!mountedRef.current || id !== reqRef.current) return;
    if (res.success) {
      const list = res.data.data || [];
      setItems((prev) => (mode === 'more' ? [...prev, ...list.filter((b) => !prev.some((p) => p.id === b.id))] : list));
      setPage(res.data.current_page || nextPage);
      setLastPage(res.data.last_page || 1);
      setError(null);
      loadedRef.current = true;
    } else if (mode !== 'silent' || !loadedRef.current) {
      setError(res.message);
    }
    setLoading(false);
    setRefreshing(false);
    setLoadingMore(false);
  }, []);

  useFocusEffect(
    useCallback(() => {
      load(loadedRef.current ? 'silent' : 'initial');
    }, [load])
  );

  const shown = useMemo(
    () => items.filter((b) => (tab === 'active' ? isActiveBooking(b.status) : !isActiveBooking(b.status))),
    [items, tab]
  );
  const activeCount = useMemo(() => items.filter((b) => isActiveBooking(b.status)).length, [items]);

  const onEnd = () => {
    if (loadingMore || loading || page >= lastPage) return;
    load('more', page + 1);
  };

  const renderItem = ({ item }: { item: ServiceBooking }) => {
    const p = item.provider;
    const photo = firstImage(p?.profile_photo_url || p?.profile_photo);
    const providerName = p?.display_name || p?.name;
    return (
      <Card3D
        onPress={() => router.push(`/services/bookings/${item.id}` as never)}
        padding={spacing.md}
        radius={radii.lg}
        style={styles.card}
        accessibilityLabel={`การจอง ${item.booking_number}`}
      >
        <View style={styles.row}>
          <CategoryBadge name={item.category?.name || item.service?.category?.name || item.service?.name || ''} size={44} />
          <View style={styles.flex}>
            <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
              {item.job?.headline || item.service?.name || 'บริการ'}
            </Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              {item.job ? `${item.job.name} · ${item.job.when_text}` : `${formatThaiDateTimeShort(item.scheduled_at)} · ${item.booking_number}`}
            </Text>
          </View>
          <PriceText amount={toNum(item.total_amount)} size="sm" tone="gold" bold />
        </View>
        <View style={[styles.row, styles.gapTop]}>
          <BookingStatusPill status={item.status} word={item.job?.provider_word} />
          <View style={styles.flex} />
          {!!providerName && (
            <View style={styles.provider}>
              {photo ? (
                <Image source={{ uri: photo }} style={styles.avatar} contentFit="cover" />
              ) : (
                <Icon name="user-circle" size={20} color={colors.navy} />
              )}
              <Text numberOfLines={1} style={[typography.caption, { color: colors.text }]}>
                {providerName}
              </Text>
            </View>
          )}
        </View>
      </Card3D>
    );
  };

  return (
    <Screen title="การจองบริการของฉัน" scroll={false}>
      <View style={styles.tabs}>
        <Chip label="กำลังดำเนินการ" selected={tab === 'active'} count={activeCount || undefined} onPress={() => setTab('active')} />
        <Chip label="ประวัติ" selected={tab === 'history'} onPress={() => setTab('history')} />
      </View>
      <FlatList
        data={shown}
        keyExtractor={(b) => String(b.id)}
        renderItem={renderItem}
        contentContainerStyle={styles.list}
        onEndReached={onEnd}
        onEndReachedThreshold={0.4}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load('refresh')}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
        ListEmptyComponent={
          loading ? (
            <EmptyState icon="receipt" title="กำลังโหลด..." message="รอสักครู่นะ" />
          ) : error ? (
            <EmptyState variant="error" message={error} onAction={() => load('initial')} />
          ) : (
            <EmptyState
              icon="calendar"
              title={tab === 'active' ? 'ยังไม่มีการจองที่กำลังดำเนินการ' : 'ยังไม่มีประวัติการจอง'}
              message="เลือกอาชีพ บอกอาการหรือสิ่งที่ต้องการ แล้วรอคนรับงาน"
              actionLabel="เรียกช่าง/บริการ"
              onAction={() => router.push('/services' as never)}
            />
          )
        }
        ListFooterComponent={
          loadingMore ? <Text style={[typography.caption, styles.more, { color: colors.textMuted }]}>กำลังโหลดเพิ่ม...</Text> : null
        }
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  tabs: { flexDirection: 'row', gap: spacing.sm, paddingHorizontal: spacing.screen, paddingTop: spacing.lg, paddingBottom: spacing.sm },
  list: { paddingHorizontal: spacing.screen, paddingBottom: spacing.xxxl * 2, paddingTop: spacing.sm, flexGrow: 1 },
  card: { marginBottom: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  gapTop: { marginTop: spacing.sm },
  provider: { flexDirection: 'row', alignItems: 'center', gap: 6, maxWidth: '55%' },
  avatar: { width: 22, height: 22, borderRadius: 11 },
  more: { textAlign: 'center', paddingVertical: spacing.md },
});
