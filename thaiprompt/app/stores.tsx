/**
 * รายชื่อร้านค้า — GET /mobile/stores?search=&page=&per_page= (ร้านที่เปิดอยู่และมีสินค้าทั้งหมด)
 *
 * หน้าตา: ช่องค้นหาร้าน → แถวเลื่อนข้าง "ร้านแนะนำ" / "ร้านยืนยันแล้ว" (ซ่อนตอนค้นหา) → การ์ดร้านทั้งหมด เลื่อนลงโหลดต่อ
 * - featured = ร้านแนะนำที่แอดมินเลือก · official = ร้านที่ยืนยันตัวตนแล้ว
 * - /stores?type=official → แถว "ร้านยืนยันแล้ว" ขึ้นก่อน
 * - ร้านปิดรับออเดอร์ → ป้าย "ร้านปิดอยู่"
 * - ตัวเลขจริงจาก server (จำนวนสินค้า/เรตติ้ง) ไม่มีค่าสมมติ (SHOP-17)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { router, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { getFeaturedStores, getOfficialStores, getStores, isStoreClosed, type StoreListItem } from '@/services/api/shopApi';
import { Card3D, EmptyState, Icon, Pill, Screen, SectionHeader } from '@/components/ui';
import { CartButton, SearchField, StoreLogo } from '@/components/shop';
import { useTheme, spacing, typography } from '@/theme';
import { TourTarget } from '@/components/eve/tour/EveTour';

const PER_PAGE = 20;
const SEARCH_DEBOUNCE_MS = 400;

const StoreRow: React.FC<{ store: StoreListItem }> = ({ store }) => {
  const { colors } = useTheme();
  const rating = Number(store.rating) || 0;
  const ratingCount = Number(store.rating_count) || 0;
  const closed = isStoreClosed(store);

  return (
    <Card3D
      onPress={() => router.push(`/store/${store.id}` as never)}
      padding={spacing.md}
      radius={20}
      shadow="sm"
      style={styles.card}
      accessibilityLabel={`ร้าน ${store.name}${closed ? ' ร้านปิดอยู่' : ''}`}
    >
      <View style={styles.row}>
        <View style={closed ? styles.dim : undefined}>
          <StoreLogo uri={store.logo} size={60} radius={18} />
        </View>
        <View style={styles.flex}>
          <View style={styles.nameRow}>
            <Text numberOfLines={1} style={[typography.serifSm, styles.name, { color: colors.textStrong }]}>
              {store.name}
            </Text>
            {store.isOfficial && <Icon name="seal-check" size={17} color={colors.goldDeep} weight="fill" />}
          </View>
          <View style={styles.metaRow}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>{(Number(store.productCount) || 0).toLocaleString('th-TH')} สินค้า</Text>
            {ratingCount > 0 && (
              <>
                <Text style={[typography.caption, { color: colors.textFaint }]}>·</Text>
                <Icon name="star" size={13} color={colors.gold} weight="fill" />
                <Text style={[typography.caption, styles.rating, { color: colors.text }]}>{rating.toFixed(1)}</Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>({ratingCount})</Text>
              </>
            )}
          </View>
          {(closed || store.isOfficial || store.express_delivery) && (
            <View style={styles.pills}>
              {closed && <Pill label="ร้านปิดอยู่" tone="danger" icon="clock" />}
              {store.isOfficial && <Pill label="ยืนยันแล้ว" tone="success" icon="seal-check" />}
              {store.express_delivery && <Pill label="ส่งของด่วน" tone="gold" icon="moped" />}
            </View>
          )}
        </View>
        <View style={[styles.chevron, { backgroundColor: colors.navySoft }]}>
          <Icon name="caret-right" size={16} color={colors.textMuted} weight="bold" />
        </View>
      </View>
    </Card3D>
  );
};

/** การ์ดเล็กในแถวเลื่อนข้าง (ร้านแนะนำ / ร้านยืนยันแล้ว) */
const StoreMini: React.FC<{ store: StoreListItem }> = ({ store }) => {
  const { colors } = useTheme();
  const closed = isStoreClosed(store);
  return (
    <Card3D
      onPress={() => router.push(`/store/${store.id}` as never)}
      padding={spacing.sm}
      radius={18}
      shadow="sm"
      style={styles.mini}
      contentStyle={styles.miniContent}
      accessibilityLabel={`ร้าน ${store.name}${closed ? ' ร้านปิดอยู่' : ''}`}
    >
      <View style={closed ? styles.dim : undefined}>
        <StoreLogo uri={store.logo} size={56} radius={16} />
      </View>
      <Text numberOfLines={1} style={[typography.caption, styles.miniName, { color: colors.textStrong }]}>
        {store.name}
      </Text>
      {closed ? (
        <Pill label="ปิดอยู่" tone="danger" />
      ) : store.isOfficial ? (
        <Icon name="seal-check" size={15} color={colors.goldDeep} weight="fill" />
      ) : null}
    </Card3D>
  );
};

const StoreStrip: React.FC<{ title: string; icon: 'star' | 'seal-check'; stores: StoreListItem[] }> = ({ title, icon, stores }) => {
  const { colors } = useTheme();
  if (stores.length === 0) return null;
  return (
    <View style={styles.strip}>
      <View style={styles.stripHead}>
        <Icon name={icon} size={16} color={colors.goldDeep} weight="fill" />
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{title}</Text>
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.stripList}>
        {stores.map((s) => (
          <StoreMini key={String(s.id)} store={s} />
        ))}
      </ScrollView>
    </View>
  );
};

export default function StoresScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ type?: string }>();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const officialFirst = params.type === 'official';

  const [query, setQuery] = useState('');
  const [search, setSearch] = useState('');
  const [stores, setStores] = useState<StoreListItem[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [featured, setFeatured] = useState<StoreListItem[]>([]);
  const [official, setOfficial] = useState<StoreListItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [moreError, setMoreError] = useState<string | null>(null);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const loadingMoreRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // พิมพ์ค้นหา → รอหยุดพิมพ์ก่อนค่อยยิง
  useEffect(() => {
    const t = setTimeout(() => setSearch(query.trim()), SEARCH_DEBOUNCE_MS);
    return () => clearTimeout(t);
  }, [query]);

  /** แถวร้านแนะนำ/ยืนยันแล้ว — ล้มก็ไม่เป็นไร (ซ่อนแถว) */
  const loadStrips = useCallback(async () => {
    const [f, o] = await Promise.all([getFeaturedStores(), getOfficialStores()]);
    if (!mountedRef.current) return;
    if (f.success) setFeatured(Array.isArray(f.data) ? f.data : []);
    if (o.success) setOfficial(Array.isArray(o.data) ? o.data : []);
  }, []);

  /** หน้าแรกของรายชื่อร้าน (เปลี่ยนคำค้น / ดึงรีเฟรช) */
  const loadFirst = useCallback(
    async (mode: 'initial' | 'refresh') => {
      if (!isAuthenticated) {
        setLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      loadingMoreRef.current = false;
      setLoadingMore(false);
      setMoreError(null);
      if (mode === 'initial') setLoading(true);
      else setRefreshing(true);

      const [result] = await Promise.all([
        getStores({ search, page: 1, per_page: PER_PAGE }),
        mode === 'refresh' && !search ? loadStrips() : Promise.resolve(),
      ]);
      if (!mountedRef.current || requestId !== requestIdRef.current) return;

      if (result.success) {
        setStores(result.data.stores);
        setPage(result.data.page);
        setLastPage(result.data.lastPage);
        setTotal(result.data.total);
        setError(null);
      } else if (mode === 'initial' || stores.length === 0) {
        setStores([]);
        setError(result.message);
      } else {
        // รีเฟรชล้ม → เก็บรายการเดิมไว้
        setMoreError(result.message);
      }
      setLoading(false);
      setRefreshing(false);
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps -- stores.length ใช้ตัดสินใจตอนล้มเท่านั้น
    [isAuthenticated, search, loadStrips]
  );

  useEffect(() => {
    loadFirst('initial');
  }, [loadFirst]);

  useEffect(() => {
    if (isAuthenticated) loadStrips();
  }, [isAuthenticated, loadStrips]);

  const loadMore = async () => {
    if (loadingMoreRef.current || loading || refreshing || error || page >= lastPage) return;
    loadingMoreRef.current = true;
    const requestId = requestIdRef.current;
    setLoadingMore(true);
    setMoreError(null);
    const result = await getStores({ search, page: page + 1, per_page: PER_PAGE });
    if (!mountedRef.current || requestId !== requestIdRef.current) return;
    loadingMoreRef.current = false;
    setLoadingMore(false);
    if (result.success) {
      // กันร้านซ้ำ (ร้านใหม่เข้ามาระหว่างเลื่อน ทำให้หน้าเลื่อน)
      setStores((prev) => {
        const seen = new Set(prev.map((s) => String(s.id)));
        return [...prev, ...result.data.stores.filter((s) => !seen.has(String(s.id)))];
      });
      setPage(result.data.page);
      setLastPage(result.data.lastPage);
      setTotal(result.data.total);
    } else {
      setMoreError(result.message);
    }
  };

  const searching = search.length > 0;
  const strips = officialFirst
    ? [
        { key: 'official', title: 'ร้านยืนยันแล้ว', icon: 'seal-check' as const, data: official },
        { key: 'featured', title: 'ร้านแนะนำ', icon: 'star' as const, data: featured },
      ]
    : [
        { key: 'featured', title: 'ร้านแนะนำ', icon: 'star' as const, data: featured },
        { key: 'official', title: 'ร้านยืนยันแล้ว', icon: 'seal-check' as const, data: official },
      ];

  const header = (
    <View>
      <TourTarget id="order.stores.search">
        <SearchField
          value={query}
          onChangeText={setQuery}
          placeholder="ค้นหาชื่อร้าน"
          returnKeyType="search"
          onSubmitEditing={() => setSearch(query.trim())}
          maxLength={100}
          style={styles.search}
        />
      </TourTarget>
      {!searching && (featured.length > 0 || official.length > 0) && (
        <TourTarget id="order.stores.strips">
          {strips.map((s) => <StoreStrip key={s.key} title={s.title} icon={s.icon} stores={s.data} />)}
        </TourTarget>
      )}
      {(stores.length > 0 || searching) && (
        <SectionHeader
          title={searching ? `ผลการค้นหา "${search}"` : 'ร้านทั้งหมด'}
          subtitle={total > 0 ? `${total.toLocaleString('th-TH')} ร้าน` : undefined}
          style={styles.sectionHeader}
        />
      )}
    </View>
  );

  const footer = loadingMore ? (
    <ActivityIndicator color={colors.gold} style={styles.footer} />
  ) : moreError ? (
    <View style={styles.footer}>
      <Text style={[typography.caption, styles.center, { color: colors.danger }]}>{moreError}</Text>
      <Text
        onPress={loadMore}
        accessibilityRole="button"
        style={[typography.bodyStrong, styles.center, styles.retry, { color: colors.goldDeep }]}
      >
        ลองใหม่
      </Text>
    </View>
  ) : null;

  const renderBody = () => {
    if (!isAuthenticated) {
      return (
        <EmptyState
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูร้านค้าและสั่งซื้อ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      );
    }

    return (
      <FlatList
        data={stores}
        keyExtractor={(item) => String(item.id)}
        renderItem={({ item, index }) =>
          index === 0 ? (
            <TourTarget id="order.stores.row">
              <StoreRow store={item} />
            </TourTarget>
          ) : (
            <StoreRow store={item} />
          )
        }
        ListHeaderComponent={header}
        ListFooterComponent={footer}
        ListEmptyComponent={
          loading ? (
            <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
          ) : error ? (
            <EmptyState compact variant="error" message={error} onAction={() => loadFirst('initial')} />
          ) : searching ? (
            <EmptyState
              compact
              icon="magnifying-glass"
              title="ไม่เจอร้านที่ค้นหา"
              message="ลองพิมพ์ชื่อร้านให้สั้นลง หรือค้นหาเป็นชื่อสินค้าในหน้าช้อป"
              actionLabel="ล้างคำค้นหา"
              onAction={() => {
                setQuery('');
                setSearch('');
              }}
            />
          ) : (
            <EmptyState
              compact
              art="store"
              title="ยังไม่มีร้านที่เปิดขาย"
              message="ลองดูสินค้าทั้งหมดในหน้าช้อปก่อนนะ"
              actionLabel="ไปหน้าช้อป"
              onAction={() => router.push('/(tabs)/shop' as never)}
            />
          )
        }
        onEndReached={loadMore}
        onEndReachedThreshold={0.4}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode="on-drag"
        contentContainerStyle={styles.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => loadFirst('refresh')}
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
    <Screen title="ร้านค้า" subtitle="เลือกช้อปจากร้านที่ใช่" scroll={false} right={isAuthenticated ? <CartButton /> : undefined}>
      {renderBody()}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  list: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    paddingBottom: spacing.xxxl,
  },
  search: {
    marginBottom: spacing.lg,
  },
  strip: {
    marginBottom: spacing.lg,
  },
  stripHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginBottom: spacing.sm,
  },
  stripList: {
    gap: spacing.sm,
    paddingRight: spacing.md,
    paddingBottom: spacing.xs,
  },
  mini: {
    width: 104,
  },
  miniContent: {
    alignItems: 'center',
    gap: 4,
  },
  miniName: {
    textAlign: 'center',
    fontWeight: '700',
  },
  sectionHeader: {
    marginBottom: spacing.md,
  },
  card: {
    marginBottom: spacing.md,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  dim: {
    opacity: 0.5,
  },
  nameRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
  },
  name: {
    flexShrink: 1,
  },
  metaRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: 1,
  },
  rating: {
    fontWeight: '700',
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.sm,
  },
  chevron: {
    width: 30,
    height: 30,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  footer: {
    paddingVertical: spacing.lg,
  },
  center: {
    textAlign: 'center',
  },
  retry: {
    marginTop: spacing.xs,
    paddingVertical: spacing.sm,
  },
});
