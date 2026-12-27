/**
 * เรียกบริการตามอาชีพ — GET /service-categories/{id}/form
 *
 * แตะหมวดแล้วเข้าฟอร์มของอาชีพนั้นทันที (ไม่ต้องเลือกบริการก่อน) · บริการที่มีราคาตั้งไว้อยู่ท้ายหน้าเป็นราคาอ้างอิง
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, EmptyState, Icon, PriceText, Screen, SectionHeader } from '@/components/ui';
import { CallForm } from '@/components/services/CallForm';
import { useTheme, spacing, radii, typography } from '@/theme';
import { getCategoryServices, getTradeForm, type ServiceItem } from '@/services/api/serviceBookingApi';
import { formatDurationMinutes, toNum } from '@/utils/serviceBooking';
import type { TradeForm } from '@/utils/serviceTrades';

export default function ServiceCategoryScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ id?: string; name?: string }>();
  const categoryId = Number(params.id);

  const [form, setForm] = useState<TradeForm | null>(null);
  const [name, setName] = useState(typeof params.name === 'string' && params.name.trim() ? params.name : 'เรียกบริการ');
  const [items, setItems] = useState<ServiceItem[]>([]);
  const [error, setError] = useState<string | null>(null);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (!Number.isInteger(categoryId) || categoryId <= 0) {
      setError('ไม่พบหมวดบริการนี้');
      return;
    }
    setError(null);
    const [res, services] = await Promise.all([getTradeForm(categoryId), getCategoryServices(categoryId)]);
    if (!mountedRef.current) return;
    if (services.success) setItems(services.data);
    if (res.success) {
      setForm(res.data.form);
      if (res.data.category?.name) setName(res.data.category.name);
    } else {
      setError(res.message);
    }
  }, [categoryId]);

  useEffect(() => {
    load();
  }, [load]);

  return (
    <Screen title={name} subtitle={form ? `บอกให้ครบ ${form.provider}จะได้เตรียมตัวถูก` : undefined}>
      {!form ? (
        error ? (
          <EmptyState variant="error" message={error} onAction={load} />
        ) : (
          <EmptyState icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />
        )
      ) : (
        <>
          <CallForm form={form} categoryId={categoryId} />
          {items.length > 0 && (
            <>
              <SectionHeader title="ราคาอ้างอิง" subtitle="แตะเพื่อดูรายละเอียดหรือเรียกบริการนี้" />
              {items.map((s) => {
                const duration = formatDurationMinutes(s.duration_minutes);
                return (
                  <Card3D key={s.id} onPress={() => router.push(`/services/${s.id}` as never)} padding={spacing.md} radius={radii.lg} style={styles.card} accessibilityLabel={s.name}>
                    <View style={styles.row}>
                      <View style={styles.flex}>
                        <Text numberOfLines={2} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                          {s.name}
                        </Text>
                        {!!duration && <Text style={[typography.caption, { color: colors.textMuted }]}>{duration}</Text>}
                      </View>
                      {toNum(s.base_price) > 0 ? (
                        <PriceText amount={toNum(s.base_price)} size="md" tone="gold" bold />
                      ) : (
                        <Text style={[typography.bodySm, { color: colors.goldDeep }]}>สอบถามราคา</Text>
                      )}
                      <Icon name="caret-right" size={18} color={colors.goldDeep} weight="bold" />
                    </View>
                  </Card3D>
                );
              })}
            </>
          )}
        </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, gap: 2 },
  card: { marginBottom: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
});
