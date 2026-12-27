/**
 * เรียกบริการที่มีราคาอ้างอิง — ฟอร์มเดียวกับหน้าหมวด (components/services/CallForm) แต่ผูกกับบริการที่เลือก
 *
 * จ่ายผ่านแอปเฉพาะค่าธรรมเนียมต่อบิล · ราคาของบริการเป็นตัวเลขให้คุยกัน ไม่ถูกหักผ่านระบบ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, EmptyState, PriceText, Screen } from '@/components/ui';
import { CallForm } from '@/components/services/CallForm';
import { CategoryBadge } from '@/components/services/ServiceKit';
import { useTheme, spacing, typography } from '@/theme';
import { getService, getTradeForm, type ServiceItem } from '@/services/api/serviceBookingApi';
import { toNum } from '@/utils/serviceBooking';
import type { TradeForm } from '@/utils/serviceTrades';

export default function BookServiceScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ id?: string }>();
  const serviceId = Number(params.id);

  const [service, setService] = useState<ServiceItem | null>(null);
  const [form, setForm] = useState<TradeForm | null>(null);
  const [error, setError] = useState<string | null>(null);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (!Number.isInteger(serviceId) || serviceId <= 0) {
      setError('ไม่พบบริการนี้');
      return;
    }
    setError(null);
    const svc = await getService(serviceId);
    if (!mountedRef.current) return;
    if (!svc.success || !svc.data) {
      setError(svc.message || 'ไม่พบบริการนี้');
      return;
    }
    const categoryId = Number(svc.data.category?.id ?? svc.data.category_id);
    const res = await getTradeForm(categoryId);
    if (!mountedRef.current) return;
    if (!res.success) {
      setError(res.message);
      return;
    }
    setService(svc.data);
    setForm(res.data.form);
  }, [serviceId]);

  useEffect(() => {
    load();
  }, [load]);

  if (!service || !form) {
    return (
      <Screen title="เรียกบริการ">
        {error ? <EmptyState variant="error" message={error} onAction={load} /> : <EmptyState icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />}
      </Screen>
    );
  }

  const price = toNum(service.base_price);

  return (
    <Screen title={service.name} subtitle={service.category?.name || undefined}>
      <Card3D padding={spacing.md} style={styles.block}>
        <View style={styles.row}>
          <CategoryBadge name={service.category?.name || service.name} color={service.category?.color} size={48} />
          <View style={styles.flex}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>ราคาอ้างอิง</Text>
            {price > 0 ? <PriceText amount={price} size="lg" tone="gold" bold /> : <Text style={[typography.bodyStrong, { color: colors.goldDeep }]}>สอบถามราคา</Text>}
          </View>
        </View>
        <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>คุยราคาจริงกับ{form.provider}หลังรับงาน</Text>
      </Card3D>
      <CallForm form={form} categoryId={Number(service.category?.id ?? service.category_id)} serviceId={service.id} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  gapTop: { marginTop: spacing.sm },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
});
