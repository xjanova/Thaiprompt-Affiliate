/**
 * เรียกช่าง/บริการ — หน้ารวมอาชีพ (แบ่งกลุ่มตาม server) + ค้นหาด้วยชื่ออาชีพหรืออาการ
 *
 * - GET /service-categories (pull-to-refresh ไม่โชว์สปินเนอร์เต็มจอ)
 * - ค้นหา: กรองชื่อหมวดทันที + โหลดบริการของทุกหมวดครั้งเดียวเมื่อเริ่มค้น แล้วกรองชื่อบริการ
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { LinearGradient } from 'expo-linear-gradient';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, PriceText, Screen, SectionHeader } from '@/components/ui';
import { CategoryBadge, CategoryCard } from '@/components/services/ServiceKit';
import { useAuthStore } from '@/stores/authStore';
import { useTheme, spacing, radii, typography, shadowStyle } from '@/theme';
import {
  getCategoryServices,
  getServiceCategories,
  type ServiceCategory,
  type ServiceItem,
} from '@/services/api/serviceBookingApi';
import { formatDurationMinutes, toNum } from '@/utils/serviceBooking';
import { groupCategories } from '@/utils/serviceTrades';

export default function ServicesHomeScreen() {
  const { colors, gradients } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const [categories, setCategories] = useState<ServiceCategory[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [query, setQuery] = useState('');
  const [allServices, setAllServices] = useState<ServiceItem[] | null>(null);
  const [servicesLoading, setServicesLoading] = useState(false);

  const mountedRef = useRef(true);
  const loadedRef = useRef(false);
  const servicesReqRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!isAuthenticated) {
        setLoading(false);
        return;
      }
      if (mode === 'refresh') setRefreshing(true);
      const res = await getServiceCategories();
      if (!mountedRef.current) return;
      if (res.success) {
        setCategories(res.data);
        setError(null);
        loadedRef.current = true;
      } else if (mode !== 'silent' || !loadedRef.current) {
        setError(res.message);
      }
      if (mode === 'refresh') {
        // รีเฟรช = ล้างผลค้นหาบริการเดิม ให้โหลดใหม่ตอนค้นครั้งหน้า
        setAllServices(null);
        servicesReqRef.current = false;
      }
      setLoading(false);
      setRefreshing(false);
    },
    [isAuthenticated]
  );

  useFocusEffect(
    useCallback(() => {
      load(loadedRef.current ? 'silent' : 'initial');
    }, [load])
  );

  // เริ่มค้นหา → โหลดบริการทุกหมวด (ครั้งเดียว)
  const q = query.trim().toLowerCase();
  useEffect(() => {
    if (q.length < 2 || allServices || servicesReqRef.current || categories.length === 0) return;
    servicesReqRef.current = true;
    setServicesLoading(true);
    Promise.all(categories.map((c) => getCategoryServices(c.id)))
      .then((results) => {
        if (!mountedRef.current) return;
        const list: ServiceItem[] = [];
        results.forEach((r, i) => {
          if (r.success) r.data.forEach((s) => list.push({ ...s, category: s.category ?? categories[i] }));
        });
        setAllServices(list);
      })
      .catch(() => {
        servicesReqRef.current = false;
      })
      .finally(() => {
        if (mountedRef.current) setServicesLoading(false);
      });
  }, [q, allServices, categories]);

  const filteredCategories = useMemo(
    () =>
      q
        ? categories.filter((c) => `${c.name} ${c.description || ''} ${c.keywords || ''}`.toLowerCase().includes(q))
        : categories,
    [categories, q]
  );
  const matchedServices = useMemo(
    () =>
      q.length >= 2 && allServices
        ? allServices.filter((s) => `${s.name} ${s.short_description || ''}`.toLowerCase().includes(q)).slice(0, 30)
        : [],
    [allServices, q]
  );

  const right = isAuthenticated ? (
    <Button3D title="การจอง" size="sm" variant="secondary" icon="receipt" onPress={() => router.push('/services/bookings' as never)} />
  ) : null;

  if (!isAuthenticated) {
    return (
      <Screen title="เรียกช่าง/บริการ">
        <EmptyState
          icon="gear-six"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อเรียกช่างและบริการ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login' as never)}
        />
      </Screen>
    );
  }

  return (
    <Screen title="เรียกช่าง/บริการ" right={right} onRefresh={() => load('refresh')} refreshing={refreshing}>
      {/* ---------- แบนเนอร์ ---------- */}
      <Card3D padding={0} radius={radii.xl} shadow="md" style={styles.block}>
        <LinearGradient colors={gradients.hero} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.banner}>
          <View style={styles.flex}>
            <Text style={[typography.serif, { color: colors.onHeader }]}>เรียกคนช่วยได้ทุกเรื่อง</Text>
            <Text style={[typography.bodySm, { color: colors.onHeaderMuted }]}>
              รถเสีย ช่างซ่อม แม่บ้าน หมอนวด ครูสอนพิเศษ จ่ายแค่ค่าธรรมเนียมต่อบิล ค่างานตกลงกันในแอป จ่ายกันเองหรือผ่านแพลตฟอร์มก็ได้
            </Text>
          </View>
          <View style={[styles.bannerIcon, { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder }]}>
            <Icon name="gear-six" size={34} color={colors.goldLight} weight="fill" />
          </View>
        </LinearGradient>
      </Card3D>

      {/* ---------- ค้นหา ---------- */}
      <View style={[styles.search, { backgroundColor: colors.card, borderColor: colors.border }, shadowStyle('sm', colors.shadowDark)]}>
        <Icon name="magnifying-glass" size={20} color={colors.navy} />
        <TextInput
          value={query}
          onChangeText={setQuery}
          placeholder="พิมพ์อาการหรือบริการ เช่น ยางแตก ล้างแอร์"
          placeholderTextColor={colors.textFaint}
          returnKeyType="search"
          accessibilityLabel="ค้นหาบริการ"
          style={[typography.body, styles.searchInput, { color: colors.textStrong }]}
        />
        {query.length > 0 && (
          <Pressable onPress={() => setQuery('')} hitSlop={10} accessibilityRole="button" accessibilityLabel="ล้างคำค้นหา">
            <Icon name="x-circle" size={20} color={colors.textFaint} weight="fill" />
          </Pressable>
        )}
      </View>

      {/* ---------- ผลค้นหาบริการ ---------- */}
      {q.length >= 2 && (servicesLoading || matchedServices.length > 0) && (
        <View style={styles.block}>
          <SectionHeader title="บริการที่ตรงกับคำค้น" />
          {servicesLoading && !allServices ? (
            <Text style={[typography.bodySm, { color: colors.textMuted }]}>กำลังค้นหา...</Text>
          ) : (
            <Card3D padding={0}>
              {matchedServices.map((s, i) => (
                <Pressable
                  key={s.id}
                  onPress={() => router.push(`/services/${s.id}` as never)}
                  accessibilityRole="button"
                  accessibilityLabel={s.name}
                  style={({ pressed }) => [
                    styles.resultRow,
                    i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider },
                    { opacity: pressed ? 0.7 : 1 },
                  ]}
                >
                  <CategoryBadge name={s.category?.name || s.name} icon={s.category?.icon} color={s.category?.color} size={40} />
                  <View style={styles.flex}>
                    <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                      {s.name}
                    </Text>
                    <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
                      {[s.category?.name, formatDurationMinutes(s.duration_minutes)].filter(Boolean).join(' · ')}
                    </Text>
                  </View>
                  <PriceText amount={toNum(s.base_price)} size="sm" tone="gold" />
                </Pressable>
              ))}
            </Card3D>
          )}
        </View>
      )}

      {/* ---------- หมวด ---------- */}
      {q.length > 0 && <SectionHeader title="อาชีพที่ตรงกับคำค้น" />}
      {loading && categories.length === 0 ? (
        <EmptyState compact icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />
      ) : error && categories.length === 0 ? (
        <EmptyState compact variant="error" message={error} onAction={() => load('initial')} />
      ) : filteredCategories.length === 0 ? (
        <EmptyState
          compact
          icon="magnifying-glass"
          title={q ? 'ไม่พบหมวดที่ค้นหา' : 'ยังไม่มีบริการเปิดให้เรียก'}
          message={q ? 'ลองคำอื่น เช่น ชื่ออาชีพหรืออาการ' : 'ลองใหม่อีกครั้งภายหลังนะ'}
          actionLabel={q ? 'ล้างคำค้นหา' : undefined}
          onAction={q ? () => setQuery('') : undefined}
        />
      ) : (
        groupCategories(filteredCategories).map((g) => (
          <View key={g.title || 'all'} style={styles.block}>
            {!!g.title && q.length === 0 && <SectionHeader title={g.title} />}
            <View style={styles.grid}>
              {g.items.map((c) => (
                <CategoryCard
                  key={c.id}
                  name={c.name}
                  description={c.description}
                  color={c.color}
                  image={c.image}
                  onPress={() => router.push(`/services/category/${c.id}?name=${encodeURIComponent(c.name)}` as never)}
                  style={styles.gridItem}
                />
              ))}
            </View>
          </View>
        ))
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  banner: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.lg + 2, borderRadius: radii.xl },
  bannerIcon: { width: 64, height: 64, borderRadius: 22, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  search: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderWidth: 1,
    borderRadius: 16,
    paddingHorizontal: spacing.md,
    minHeight: 50,
    marginBottom: spacing.xl,
  },
  searchInput: { flex: 1, paddingVertical: spacing.sm },
  resultRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.md },
  gridItem: { flexBasis: '47%', flexGrow: 1, minHeight: 130 },
});
