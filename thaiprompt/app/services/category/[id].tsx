/**
 * รายการบริการในหมวด — GET /service-categories/{id}/services
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { router, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, EmptyState, Icon, PriceText, Screen } from '@/components/ui';
import { CategoryBadge, firstImage } from '@/components/services/ServiceKit';
import { useTheme, spacing, radii, typography } from '@/theme';
import { getCategoryServices, type ServiceItem } from '@/services/api/serviceBookingApi';
import { formatDurationMinutes, toNum } from '@/utils/serviceBooking';

export default function ServiceCategoryScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ id?: string; name?: string }>();
  const categoryId = Number(params.id);
  const title = typeof params.name === 'string' && params.name.trim() ? params.name : 'บริการ';

  const [items, setItems] = useState<ServiceItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(
    async (refresh = false) => {
      if (!Number.isInteger(categoryId) || categoryId <= 0) {
        setError('ไม่พบหมวดบริการนี้');
        setLoading(false);
        return;
      }
      if (refresh) setRefreshing(true);
      const res = await getCategoryServices(categoryId);
      if (!mountedRef.current) return;
      if (res.success) {
        setItems(res.data);
        setError(null);
      } else {
        setError(res.message);
      }
      setLoading(false);
      setRefreshing(false);
    },
    [categoryId]
  );

  useEffect(() => {
    load();
  }, [load]);

  return (
    <Screen title={title} subtitle="เลือกบริการที่ต้องการ" onRefresh={() => load(true)} refreshing={refreshing}>
      {loading && items.length === 0 ? (
        <EmptyState icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />
      ) : error && items.length === 0 ? (
        <EmptyState variant="error" message={error} onAction={() => load()} />
      ) : items.length === 0 ? (
        <EmptyState icon="squares-four" title="ยังไม่มีบริการในหมวดนี้" message="ลองดูหมวดอื่นก่อนนะ" actionLabel="กลับ" onAction={() => router.back()} />
      ) : (
        items.map((s) => {
          const img = firstImage(s.images);
          const duration = formatDurationMinutes(s.duration_minutes);
          return (
            <Card3D
              key={s.id}
              onPress={() => router.push(`/services/${s.id}` as never)}
              padding={spacing.md}
              radius={radii.lg}
              style={styles.card}
              accessibilityLabel={s.name}
            >
              <View style={styles.row}>
                {img ? (
                  <Image source={{ uri: img }} style={styles.thumb} contentFit="cover" />
                ) : (
                  <CategoryBadge name={s.category?.name || title} icon={s.category?.icon} color={s.category?.color} size={72} />
                )}
                <View style={styles.flex}>
                  <Text numberOfLines={2} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                    {s.name}
                  </Text>
                  {!!s.short_description && (
                    <Text numberOfLines={2} style={[typography.caption, { color: colors.textMuted }]}>
                      {s.short_description}
                    </Text>
                  )}
                  <View style={styles.meta}>
                    {toNum(s.base_price) > 0 ? (
                      <>
                        <Text style={[typography.caption, { color: colors.textMuted }]}>เริ่มต้น </Text>
                        <PriceText amount={toNum(s.base_price)} size="md" tone="gold" bold />
                      </>
                    ) : (
                      <Text style={[typography.bodyStrong, { color: colors.goldDeep }]}>สอบถามราคา</Text>
                    )}
                    {!!duration && (
                      <View style={styles.duration}>
                        <Icon name="clock" size={14} color={colors.textMuted} />
                        <Text style={[typography.caption, { color: colors.textMuted }]}>{duration}</Text>
                      </View>
                    )}
                  </View>
                </View>
                <Icon name="caret-right" size={18} color={colors.goldDeep} weight="bold" />
              </View>
            </Card3D>
          );
        })
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, gap: 2 },
  card: { marginBottom: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  thumb: { width: 72, height: 72, borderRadius: 18 },
  meta: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', marginTop: spacing.xs },
  duration: { flexDirection: 'row', alignItems: 'center', gap: 3, marginLeft: spacing.md },
});
