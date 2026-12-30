/**
 * หน้าร้าน — GET /mobile/stores/{id} + /mobile/stores/{id}/products (SHOP-18)
 *
 * หน้าตา (ธีมรอยัล): การ์ดหน้าร้านขอบทอง — ปก (รูปร้าน หรือพื้นน้ำเงินลายกนก) · โลโก้ลอยทับปก
 *   · ชื่อร้านฟอนต์มีเชิง · ป้ายสถานะ · แถวสถิติ 3 ช่องคั่นเส้น · ช่องค้นหาในร้าน · ตารางสินค้า 2 คอลัมน์
 * - อ่าน data[] + pagination.has_more ตาม contract ใหม่ (เดิมอ่าน .items จึงว่างเสมอ)
 * - ค้นหาในร้าน (หน่วง 400ms) · เรียงลำดับ · เลื่อนโหลดเพิ่ม · ดึงลงเพื่อรีเฟรช
 * - ตัวเลขร้านเป็นค่าจริงทั้งหมด (ไม่มีอัตราตอบกลับสมมติ)
 * - 🎨 (2026-12-19) หน้าร้านที่ผู้ขายจัดเอง (data.storefront): ธีมตามเทมเพลต (Royal Night มืด / Fresh Cream / Gallery)
 *   ส่วนต่าง ๆ เรียงตามที่ร้านจัดบนเว็บ — แบนเนอร์ · คูปอง · หมวดหมู่ (กรองสินค้า) · สินค้าแนะนำ · โปรโมชัน · รีวิว
 *   ปุ่มติดตามร้าน + ติดต่อร้าน · server รุ่นเก่า (ไม่มี storefront) = หน้าตาเดิมทุกอย่าง
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  RefreshControl,
  ScrollView,
  StyleSheet,
  View,
  useWindowDimensions,
} from 'react-native';
import { Text } from '@/components/ui/Text';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { router, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import {
  getStore,
  getStoreProducts,
  isStoreClosed,
  setStoreFollow,
  type ShopProduct,
  type StoreDetail,
} from '@/services/api/shopApi';
import { todayHoursLabel } from '@/utils/storeHours';
import { Button3D, Card3D, Chip, EmptyState, Icon, Pill, RoyalHeader, Screen, SectionHeader } from '@/components/ui';
import { ShopCallButton } from '@/components/order-chat/ShopCallButton';
import {
  CartButton,
  MetaItem,
  ProductCard,
  SearchField,
  StoreLogo,
  StorefrontCategories,
  StorefrontCoupons,
  StorefrontFeatured,
  StorefrontPromotion,
  StorefrontReviews,
  StorefrontSlides,
  formatThaiDateTime,
  openContact,
  storefrontTheme,
} from '@/components/shop';
import { VerifiedBadge, isVerifiedFlag } from '@/components/people/VerifiedBadge';
import { TrainingSeal } from '@/components/badges/TrustSeals';
import { parseTrainingBadge } from '@/components/badges/trainingBadge';
import { DecoratedName } from '@/components/gifts';
import { normalizeUserCosmetics } from '@/services/api/giftsApi';
import { ReportContentButton } from '@/components/moderation/ReportContentButton';
import { ThemeOverrideProvider, useTheme, shadowStyle, spacing, typography } from '@/theme';
import { TourTarget } from '@/components/eve/tour/EveTour';

const PER_PAGE = 20;

type SortKey = 'newest' | 'popular' | 'price_asc' | 'price_desc';
const SORTS: Array<{ key: SortKey; label: string; sort: string; order: 'asc' | 'desc' }> = [
  { key: 'newest', label: 'มาใหม่', sort: 'newest', order: 'desc' },
  { key: 'popular', label: 'ขายดี', sort: 'popular', order: 'desc' },
  { key: 'price_asc', label: 'ราคาต่ำไปสูง', sort: 'price', order: 'asc' },
  { key: 'price_desc', label: 'ราคาสูงไปต่ำ', sort: 'price', order: 'desc' },
];

/** มุมการ์ดหน้าร้าน */
const HERO_RADIUS = 22;

export default function StoreDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const storeId = String(id || '');
  const appTheme = useTheme();
  const { width } = useWindowDimensions();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const cardWidth = Math.floor((width - spacing.screen * 2 - spacing.md) / 2);

  const [store, setStore] = useState<StoreDetail | null>(null);
  // ธีมของเทมเพลตร้าน (null = ธีมแอปปกติ) — ครอบทั้งจอด้วย ThemeOverrideProvider ด้านล่าง
  const storefront = store?.storefront ?? null;
  const storeTheme = useMemo(() => storefrontTheme(storefront), [storefront]);
  // 🏅 สีชื่อ/ป้าย/กรอบเกียรติยศของเจ้าของร้าน (null = หัวร้านแบบเดิม)
  const ownerCosmetics = useMemo(() => normalizeUserCosmetics(store?.owner_cosmetics), [store?.owner_cosmetics]);
  const logoFrameColors = ownerCosmetics?.frame?.colors ?? [];
  const { colors, gradients } = storeTheme ?? appTheme;
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [following, setFollowing] = useState(false);
  const [followerCount, setFollowerCount] = useState(0);
  const [followBusy, setFollowBusy] = useState(false);
  const [followError, setFollowError] = useState<string | null>(null);
  // ป้ายทองเจ้าของร้าน (ยืนยันตัวตนด้วย eKYC แล้ว) — server ส่ง owner_verified มา ห้ามเดาเอง
  const ownerVerified = isVerifiedFlag(store?.owner_verified);
  // ตรา "ผ่านการอบรม" ของร้าน (ห้องเรียน) — server รุ่นเก่าไม่ส่ง = null ไม่แสดง
  const storeTraining = parseTrainingBadge(store?.training_badge, 'seller');
  const [storeError, setStoreError] = useState<{ message: string; notFound: boolean } | null>(null);
  const [products, setProducts] = useState<ShopProduct[]>([]);
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [productsError, setProductsError] = useState<string | null>(null);
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [sort, setSort] = useState<SortKey>('newest');

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => setSearch(searchInput.trim()), 400);
    return () => clearTimeout(timer);
  }, [searchInput]);

  const loadStore = useCallback(async () => {
    if (!isAuthenticated || !/^\d+$/.test(storeId)) {
      if (!/^\d+$/.test(storeId)) setStoreError({ message: 'ไม่พบร้านค้านี้', notFound: true });
      return;
    }
    const result = await getStore(storeId);
    if (!mountedRef.current) return;
    if (result.success && result.data) {
      setStore(result.data);
      setFollowing(!!result.data.storefront?.is_following);
      setFollowerCount(Number(result.data.follower_count) || 0);
      setStoreError(null);
    } else if (!result.success) {
      setStoreError({ message: result.message, notFound: result.status === 404 });
    }
  }, [isAuthenticated, storeId]);

  const loadProducts = useCallback(
    async (mode: 'initial' | 'refresh' | 'more', targetPage: number) => {
      if (!isAuthenticated || !/^\d+$/.test(storeId)) {
        setLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      if (mode === 'initial') setLoading(true);
      if (mode === 'refresh') setRefreshing(true);
      if (mode === 'more') setLoadingMore(true);

      const sortSpec = SORTS.find((s) => s.key === sort) ?? SORTS[0];
      const result = await getStoreProducts(storeId, {
        page: targetPage,
        per_page: PER_PAGE,
        sort: sortSpec.sort,
        order: sortSpec.order,
        ...(search ? { search } : {}),
        ...(categoryId ? { category_id: categoryId } : {}),
      });
      if (!mountedRef.current || requestId !== requestIdRef.current) return;

      if (result.success) {
        const list = result.data.products;
        setProducts((prev) => {
          if (mode !== 'more') return list;
          const seen = new Set(prev.map((p) => p.id));
          return [...prev, ...list.filter((p) => !seen.has(p.id))];
        });
        setPage(targetPage);
        const p = result.data.pagination;
        setHasMore(!!p && (p.has_more ?? p.current_page < p.last_page));
        setProductsError(null);
      } else if (mode !== 'more') {
        setProductsError(result.message);
      }
      setLoading(false);
      setRefreshing(false);
      setLoadingMore(false);
    },
    [isAuthenticated, storeId, sort, search, categoryId]
  );

  useEffect(() => {
    loadStore();
  }, [loadStore]);

  useEffect(() => {
    loadProducts('initial', 1);
  }, [loadProducts]);

  const onRefresh = () => {
    loadStore();
    loadProducts('refresh', 1);
  };

  // ติดตาม/เลิกติดตาม — ระบุสถานะที่ต้องการ (กดซ้ำไม่สลับกลับ) · ปุ่มกันกดซ้อนระหว่างรอ
  const toggleFollow = async () => {
    if (followBusy || !/^\d+$/.test(storeId)) return;
    const want = !following;
    setFollowBusy(true);
    setFollowError(null);
    const result = await setStoreFollow(storeId, want);
    if (!mountedRef.current) return;
    setFollowBusy(false);
    if (result.success && result.data) {
      setFollowing(!!result.data.following);
      setFollowerCount(Number(result.data.follower_count) || 0);
    } else if (!result.success) {
      setFollowError(result.message);
    }
  };

  if (!isAuthenticated) {
    return (
      <Screen title="ร้านค้า" scroll={false}>
        <EmptyState
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูสินค้าของร้าน"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  if (storeError && !store) {
    return (
      <Screen title="ร้านค้า" scroll={false}>
        <EmptyState
          variant={storeError.notFound ? 'empty' : 'error'}
          art={storeError.notFound ? 'store' : undefined}
          title={storeError.notFound ? 'ไม่พบร้านค้านี้' : undefined}
          message={storeError.notFound ? 'ร้านอาจปิดให้บริการแล้ว ลองดูร้านอื่นนะ' : storeError.message}
          actionLabel={storeError.notFound ? 'ดูร้านอื่น' : 'ลองใหม่'}
          onAction={storeError.notFound ? () => router.replace('/stores' as never) : loadStore}
        />
      </Screen>
    );
  }

  // ลำดับส่วนตามที่ร้านจัด — header = การ์ดหัวร้าน · all_products = รายการสินค้า (FlatList)
  // แอปแสดงรายการสินค้าเสมอแม้ร้านปิดส่วนนี้บนเว็บ (ลูกค้าต้องซื้อได้) โดยวางไว้ท้ายสุดแทน
  const sectionKeys = (storefront?.sections ?? []).map((s) => String(s.key)).filter((k) => k !== 'header');
  const productsAt = sectionKeys.indexOf('all_products');
  const sectionsBefore = productsAt === -1 ? sectionKeys : sectionKeys.slice(0, productsAt);
  const sectionsAfter = productsAt === -1 ? [] : sectionKeys.slice(productsAt + 1);
  const activeCategory = categoryId ? storefront?.categories?.find((c) => c.id === categoryId) ?? null : null;

  const renderSection = (key: string) => {
    if (!storefront) return null;
    switch (key) {
      case 'slider':
        return <StorefrontSlides key={key} slides={storefront.slides} />;
      case 'coupons':
        return (
          <TourTarget key={key} id="order.store.coupons">
            <StorefrontCoupons coupons={storefront.coupons} iconUrl={storefront.section_icons?.coupons} />
          </TourTarget>
        );
      case 'categories':
        return (
          <TourTarget key={key} id="order.store.categories">
            <StorefrontCategories
              title={storefront.categories_title}
              categories={storefront.categories}
              selected={categoryId}
              onSelect={setCategoryId}
              iconUrl={storefront.section_icons?.categories}
              allIconUrl={storefront.categories_all_icon}
            />
          </TourTarget>
        );
      case 'featured_products':
        return (
          <TourTarget key={key} id="order.store.featured">
            <StorefrontFeatured
              title={storefront.featured_title}
              products={storefront.featured}
              iconUrl={storefront.section_icons?.featured}
            />
          </TourTarget>
        );
      case 'promotion':
        return <StorefrontPromotion key={key} promotion={storefront.promotion} />;
      case 'reviews':
        return (
          <TourTarget key={key} id="order.store.reviews">
            <StorefrontReviews reviews={storefront.reviews} iconUrl={storefront.section_icons?.reviews} />
          </TourTarget>
        );
      default:
        return null;
    }
  };

  const rating = Number(store?.rating) || 0;
  const ratingCount = Number(store?.rating_count) || 0;
  const todayLabel = todayHoursLabel(store?.opening_hours);

  const header = (
    <View>
      {/* หัวร้าน */}
      <TourTarget id="order.store.header">
      <Card3D padding={0} radius={HERO_RADIUS} gradientBorder shadow="lg" style={styles.hero}>
        <View style={styles.bannerBox}>
          {storefront?.header?.cover || store?.banner ? (
            <>
              <Image
                source={{ uri: (storefront?.header?.cover || store?.banner) as string }}
                style={StyleSheet.absoluteFill}
                contentFit="cover"
                transition={150}
              />
              <LinearGradient colors={gradients.bannerScrim} style={StyleSheet.absoluteFill} />
            </>
          ) : (
            // ไม่มีรูปปก → พื้นน้ำเงินกรมท่าลายกนกทอง (ตัวตนแบรนด์)
            <RoyalHeader ornamentWidth={190} ornamentTop={-26} style={StyleSheet.absoluteFill} />
          )}
        </View>
        <View style={styles.heroBody}>
          <View style={styles.heroRow}>
            {logoFrameColors.length > 0 ? (
              // 🏅 กรอบเกียรติยศรอบโลโก้ร้าน (ไล่สีตามของที่ได้รับ)
              <LinearGradient
                colors={(logoFrameColors.length === 1 ? [logoFrameColors[0], logoFrameColors[0]] : logoFrameColors) as [string, string, ...string[]]}
                start={{ x: 0, y: 0 }}
                end={{ x: 1, y: 1 }}
                style={[styles.logoFrame, styles.logoFrameHonor, shadowStyle('md', colors.shadowDark)]}
                accessible
                accessibilityLabel={`กรอบ${ownerCosmetics!.frame!.name_th} ได้รับจาก ${ownerCosmetics!.frame!.given_by}`}
              >
                <StoreLogo uri={store?.logo} size={72} radius={20} />
              </LinearGradient>
            ) : (
              <View style={[styles.logoFrame, { backgroundColor: colors.card }, shadowStyle('md', colors.shadowDark)]}>
                <StoreLogo uri={store?.logo} size={72} radius={20} />
              </View>
            )}
            {!!store?.joinedAt && (
              <MetaItem
                icon="calendar-blank"
                text={`เปิดร้านเมื่อ ${formatThaiDateTime(store.joinedAt, false)}`}
                color={colors.textFaint}
                style={styles.joined}
              />
            )}
          </View>

          <View style={styles.nameRow}>
            <DecoratedName
              name={store?.name || 'ร้านค้า'}
              cosmetics={ownerCosmetics}
              numberOfLines={2}
              badgeSize={22}
              style={[typography.serif, styles.name, { color: colors.textStrong }]}
            />
            {store?.is_verified && <Icon name="seal-check" size={20} color={colors.goldDeep} weight="fill" />}
          </View>

          {(store?.is_verified || ownerVerified || !!storeTraining || store?.express_delivery || store?.cod_available) && (
            <View style={styles.pills}>
              {store?.is_verified && <Pill label="ร้านยืนยันแล้ว" tone="success" icon="seal-check" />}
              {ownerVerified && (
                <View style={styles.ownerBadge} accessible accessibilityLabel="เจ้าของร้านยืนยันตัวตนแล้ว">
                  <VerifiedBadge size={15} />
                  <Text style={[typography.caption, { color: colors.success }]}>เจ้าของร้านยืนยันตัวตนแล้ว</Text>
                </View>
              )}
              {!!storeTraining && (
                <TrainingSeal size={15} withLabel label={storeTraining.label} needsRefresh={storeTraining.needs_refresh} />
              )}
              {store?.express_delivery && <Pill label="ส่งของด่วน" tone="gold" icon="moped" />}
              {/* (2026-12-20) ไม่มีเก็บเงินปลายทางแล้วตั้งแต่ 2026-12-17 — เลิกแสดงป้ายนี้ */}
            </View>
          )}

          {isStoreClosed(store) ? (
            <View
              style={[styles.closedBanner, { backgroundColor: colors.dangerSoft }]}
              accessible
              accessibilityRole="alert"
              accessibilityLabel={`ร้านปิดอยู่ ${store?.closed_reason ?? ''}`}
            >
              <Icon name="clock" size={18} color={colors.danger} />
              <View style={styles.flexOne}>
                <Text style={[typography.bodyStrong, { color: colors.danger }]}>ร้านปิดอยู่</Text>
                <Text style={[typography.caption, { color: colors.text }]}>
                  {store?.closed_reason || 'ตอนนี้ร้านยังไม่รับออเดอร์ ดูสินค้าไว้ก่อนได้ แล้วกลับมาสั่งตอนร้านเปิดนะ'}
                </Text>
                {!!todayLabel && <Text style={[typography.micro, { color: colors.textMuted }]}>{todayLabel}</Text>}
              </View>
            </View>
          ) : todayLabel ? (
            <View style={styles.hoursLine}>
              <Icon name="clock" size={14} color={colors.success} />
              <Text style={[typography.caption, { color: colors.textMuted }]}>{todayLabel}</Text>
            </View>
          ) : null}

          {!!store?.description && storefront?.header?.show_description !== false && (
            <Text numberOfLines={4} style={[typography.bodySm, styles.description, { color: colors.textMuted }]}>
              {store.description}
            </Text>
          )}

          {!!storefront && (!storefront.is_owner || !!storefront.contact) && (
            <TourTarget id="order.store.actions">
            <View style={styles.actions}>
              {!storefront.is_owner && (
              <Button3D
                title={following ? 'ติดตามแล้ว' : 'ติดตามร้าน'}
                icon={following ? 'check' : 'plus'}
                variant={following ? 'secondary' : 'primary'}
                size="sm"
                loading={followBusy}
                onPress={toggleFollow}
                accessibilityLabel={following ? 'เลิกติดตามร้านนี้' : 'ติดตามร้านนี้'}
                style={styles.flexOne}
              />
              )}
              {!!storefront.contact && (
                <Button3D
                  title={storefront.contact.label}
                  icon={storefront.contact.href.startsWith('tel:') ? 'phone' : 'chat-circle-dots'}
                  variant="secondary"
                  size="sm"
                  onPress={() => openContact(storefront.contact?.href)}
                  style={styles.flexOne}
                />
              )}
            </View>
            </TourTarget>
          )}
          {!!storefront && !storefront.is_owner && <ShopCallButton type="store" shopId={Number(storeId) || 0} style={styles.callBtn} />}
          {!!followError && (
            <Text accessibilityRole="alert" style={[typography.caption, styles.followError, { color: colors.danger }]}>
              {followError}
            </Text>
          )}

          {storefront?.header?.show_stats !== false && (
          <View style={[styles.stats, { borderTopColor: colors.divider }]}>
            <View style={styles.stat}>
              <Text style={[typography.h3, styles.statValue, { color: colors.textStrong }]}>{(Number(store?.product_count) || 0).toLocaleString('th-TH')}</Text>
              <Text style={[typography.micro, { color: colors.textMuted }]}>สินค้า</Text>
            </View>
            <View style={[styles.statDivider, { backgroundColor: colors.divider }]} />
            <View style={styles.stat}>
              <View style={styles.statValueRow}>
                {ratingCount > 0 && <Icon name="star" size={16} color={colors.gold} weight="fill" />}
                <Text style={[typography.h3, styles.statValue, { color: colors.textStrong }]}>
                  {ratingCount > 0 ? rating.toFixed(1) : '—'}
                </Text>
              </View>
              <Text style={[typography.micro, { color: colors.textMuted }]}>{ratingCount > 0 ? `${ratingCount.toLocaleString('th-TH')} รีวิว` : 'ยังไม่มีรีวิว'}</Text>
            </View>
            <View style={[styles.statDivider, { backgroundColor: colors.divider }]} />
            <View style={styles.stat}>
              <Text style={[typography.h3, styles.statValue, { color: colors.textStrong }]}>{followerCount.toLocaleString('th-TH')}</Text>
              <Text style={[typography.micro, { color: colors.textMuted }]}>ผู้ติดตาม</Text>
            </View>
          </View>
          )}
        </View>
      </Card3D>
      </TourTarget>

      {/* ส่วนที่ร้านจัดไว้ก่อน "สินค้าทั้งหมด" */}
      {sectionsBefore.map(renderSection)}

      {/* ค้นหาในร้าน */}
      <TourTarget id="order.store.filter">
        <SearchField
          value={searchInput}
          onChangeText={setSearchInput}
          placeholder="ค้นหาสินค้าในร้านนี้"
          returnKeyType="search"
          onSubmitEditing={() => setSearch(searchInput.trim())}
          accessibilityLabel="ค้นหาสินค้าในร้าน"
          maxLength={100}
        />
      </TourTarget>

      <SectionHeader
        title={search ? `ผลการค้นหา "${search}"` : activeCategory ? `หมวด ${activeCategory.name}` : 'สินค้าในร้าน'}
        actionLabel={activeCategory ? 'ดูทั้งหมด' : undefined}
        onAction={activeCategory ? () => setCategoryId(null) : undefined}
        style={styles.section}
      />

      {/* เรียงลำดับ */}
      <TourTarget id="order.store.sort">
      <View style={styles.sortRow}>
        <View style={[styles.sortIcon, { backgroundColor: colors.card, borderColor: colors.border }]}>
          <Icon name="sliders-horizontal" size={16} color={colors.goldDeep} weight="bold" />
        </View>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
          {SORTS.map((s) => (
            <Chip key={s.key} label={s.label} size="sm" selected={sort === s.key} onPress={() => setSort(s.key)} />
          ))}
        </ScrollView>
      </View>
      </TourTarget>
    </View>
  );

  return (
    <ThemeOverrideProvider theme={storeTheme}>
    <Screen title={store?.name || 'ร้านค้า'} scroll={false} right={
      <>
        {!!store && !storefront?.is_owner && (
          <ReportContentButton variant="icon" iconColor={colors.onHeader} target={{ type: 'store', id: Number(store.id), name: store.name }} />
        )}
        <CartButton />
      </>
    }>
      <FlatList
        data={products}
        keyExtractor={(item) => String(item.id)}
        numColumns={2}
        columnWrapperStyle={styles.column}
        renderItem={({ item, index }) =>
          index === 0 ? (
            <TourTarget id="order.store.grid">
              <ProductCard product={item} width={cardWidth} />
            </TourTarget>
          ) : (
            <ProductCard product={item} width={cardWidth} />
          )
        }
        ListHeaderComponent={header}
        ListEmptyComponent={
          loading ? (
            <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
          ) : productsError ? (
            <EmptyState compact variant="error" message={productsError} onAction={() => loadProducts('initial', 1)} />
          ) : (
            <TourTarget id="order.store.empty">
              <EmptyState
                compact
                art="bag"
                title={search ? 'ไม่พบสินค้าที่ค้นหา' : activeCategory ? 'หมวดนี้ยังไม่มีสินค้า' : 'ร้านนี้ยังไม่มีสินค้า'}
                message={search ? 'ลองใช้คำค้นอื่นนะ' : activeCategory ? 'ลองดูหมวดอื่นของร้านนะ' : 'แวะมาดูใหม่เร็วๆ นี้นะ'}
              />
            </TourTarget>
          )
        }
        ListFooterComponent={
          <View>
            {loadingMore ? <ActivityIndicator color={colors.gold} style={styles.footer} /> : null}
            {sectionsAfter.length > 0 && <View style={styles.after}>{sectionsAfter.map(renderSection)}</View>}
            <View style={styles.footerSpace} />
          </View>
        }
        contentContainerStyle={styles.list}
        onEndReached={() => {
          if (hasMore && !loadingMore && !loading && !refreshing) loadProducts('more', page + 1);
        }}
        onEndReachedThreshold={0.5}
        keyboardShouldPersistTaps="handled"
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={onRefresh}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
        showsVerticalScrollIndicator={false}
      />
    </Screen>
    </ThemeOverrideProvider>
  );
}

const styles = StyleSheet.create({
  closedBanner: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    padding: spacing.md,
    borderRadius: 14,
    marginTop: spacing.md,
  },
  hoursLine: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    marginTop: spacing.sm,
  },
  flexOne: {
    flex: 1,
  },
  callBtn: { marginTop: spacing.sm },
  actions: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  followError: {
    marginTop: spacing.xs,
  },
  after: {
    marginTop: spacing.xl,
  },
  list: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
  },
  column: {
    justifyContent: 'space-between',
    marginBottom: spacing.md,
  },
  hero: {
    marginBottom: spacing.lg,
  },
  bannerBox: {
    height: 128,
    // ขอบทองของการ์ดหนา 1.5 → มุมปกเล็กกว่ามุมการ์ดเท่านั้น ให้ชิดขอบพอดี
    borderTopLeftRadius: HERO_RADIUS - 1.5,
    borderTopRightRadius: HERO_RADIUS - 1.5,
    overflow: 'hidden',
  },
  heroBody: {
    padding: spacing.lg,
    paddingTop: 0,
  },
  heroRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.md,
    marginTop: -38,
  },
  logoFrame: {
    padding: 3,
    borderRadius: 23,
  },
  logoFrameHonor: {
    padding: 4,
    borderRadius: 24,
  },
  joined: {
    flex: 1,
    marginBottom: spacing.xs,
  },
  nameRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    marginTop: spacing.md,
  },
  ownerBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  name: {
    flexShrink: 1,
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.xs,
  },
  description: {
    marginTop: spacing.sm,
  },
  stats: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.lg,
    paddingTop: spacing.md,
    borderTopWidth: 1,
  },
  stat: {
    flex: 1,
    alignItems: 'center',
  },
  statValueRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  statValue: {
    fontWeight: '700',
    fontVariant: ['tabular-nums'],
  },
  statDivider: {
    width: 1,
    height: 32,
  },
  section: {
    marginTop: spacing.xl,
  },
  sortRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginBottom: spacing.md,
    marginRight: -spacing.screen,
  },
  sortIcon: {
    width: 32,
    height: 32,
    borderRadius: 11,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  chips: {
    gap: spacing.sm,
    paddingRight: spacing.screen,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  footer: {
    marginVertical: spacing.lg,
  },
  footerSpace: {
    height: spacing.xxl,
  },
});
