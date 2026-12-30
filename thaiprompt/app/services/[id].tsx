/**
 * รายละเอียดบริการ — GET /services/{id} + ปุ่ม "จองบริการ"
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ScrollView, StyleSheet, View, useWindowDimensions } from 'react-native';
import { Image } from 'expo-image';
import { router, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, PriceText, Screen, SectionHeader } from '@/components/ui';
import { CategoryBadge, InfoRow } from '@/components/services/ServiceKit';
import { useTheme, spacing, radii, typography } from '@/theme';
import { APP_INFO } from '@/config/appConfig';
import { getService, type ServiceItem } from '@/services/api/serviceBookingApi';
import { formatDurationMinutes, resolveImageList, toNum } from '@/utils/serviceBooking';

export default function ServiceDetailScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const params = useLocalSearchParams<{ id?: string }>();
  const serviceId = Number(params.id);

  const [service, setService] = useState<ServiceItem | null>(null);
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
      if (!Number.isInteger(serviceId) || serviceId <= 0) {
        setError('ไม่พบบริการนี้');
        setLoading(false);
        return;
      }
      if (refresh) setRefreshing(true);
      const res = await getService(serviceId);
      if (!mountedRef.current) return;
      if (res.success && res.data) {
        setService(res.data);
        setError(null);
      } else if (!res.success) {
        setError(res.message);
      }
      setLoading(false);
      setRefreshing(false);
    },
    [serviceId]
  );

  useEffect(() => {
    load();
  }, [load]);

  if (loading && !service) {
    return (
      <Screen title="รายละเอียดบริการ">
        <EmptyState icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />
      </Screen>
    );
  }
  if (!service) {
    return (
      <Screen title="รายละเอียดบริการ" onRefresh={() => load(true)} refreshing={refreshing}>
        <EmptyState variant="error" message={error || 'โหลดรายละเอียดบริการไม่สำเร็จ'} onAction={() => load()} />
      </Screen>
    );
  }

  const images = resolveImageList(service.images, APP_INFO.WEBSITE);
  const duration = formatDurationMinutes(service.duration_minutes);
  const imgWidth = width - spacing.screen * 2;

  return (
    <View style={styles.root}>
      <Screen title={service.name} subtitle={service.category?.name || undefined} onRefresh={() => load(true)} refreshing={refreshing}>
        {images.length > 0 ? (
          <ScrollView horizontal pagingEnabled showsHorizontalScrollIndicator={false} style={styles.gallery}>
            {images.map((uri) => (
              <Image key={uri} source={{ uri }} style={[styles.image, { width: imgWidth }]} contentFit="cover" />
            ))}
          </ScrollView>
        ) : null}

        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.head}>
            <CategoryBadge name={service.category?.name || service.name} icon={service.category?.icon} color={service.category?.color} size={52} />
            <View style={styles.flex}>
              <Text style={[typography.h2, { color: colors.textStrong }]}>{service.name}</Text>
              {!!service.short_description && (
                <Text style={[typography.bodySm, { color: colors.textMuted }]}>{service.short_description}</Text>
              )}
            </View>
          </View>
          <InfoRow icon="coins" label="ราคาอ้างอิง" value={toNum(service.base_price) > 0 ? <PriceText amount={toNum(service.base_price)} size="lg" tone="gold" bold /> : 'สอบถามราคา'} />
          {!!duration && <InfoRow icon="clock" label="ใช้เวลาประมาณ" value={duration} />}
          {typeof service.reviews_count === 'number' && (
            <InfoRow icon="star" label="รีวิว" value={service.reviews_count > 0 ? `${service.reviews_count} รีวิว` : 'ยังไม่มีรีวิว'} last />
          )}
        </Card3D>

        {!!service.description && (
          <>
            <SectionHeader title="รายละเอียด" />
            <Card3D padding={spacing.lg} style={styles.block}>
              <Text style={[typography.body, { color: colors.text }]}>{service.description}</Text>
            </Card3D>
          </>
        )}

        <Card3D variant="inset" padding={spacing.lg} style={styles.block}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>เรียกแล้วเป็นอย่างไร</Text>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>
            บอกรายละเอียดงาน จ่ายค่าธรรมเนียมต่อบิล แล้วระบบหาคนใกล้คุณให้ ค่างานตกลงกันหลังรับงาน จ่ายกันเองหรือผ่านแพลตฟอร์มก็ได้ ไม่มีคนรับงานคืนค่าธรรมเนียมเต็มจำนวน
          </Text>
        </Card3D>
      </Screen>

      <View style={[styles.footer, { backgroundColor: colors.card, borderTopColor: colors.divider, paddingBottom: insets.bottom + spacing.md }]}>
        <Button3D
          title="เรียกบริการนี้"
          icon="calendar"
          size="lg"
          fullWidth
          onPress={() => router.push(`/services/book/${service.id}` as never)}
        />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  gallery: { marginBottom: spacing.lg, borderRadius: radii.xl, overflow: 'hidden' },
  image: { height: 200, borderRadius: radii.xl },
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, marginBottom: spacing.sm },
  footer: { paddingHorizontal: spacing.screen, paddingTop: spacing.md, borderTopWidth: StyleSheet.hairlineWidth },
});
