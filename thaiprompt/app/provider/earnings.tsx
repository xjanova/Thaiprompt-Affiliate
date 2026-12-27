/**
 * รายได้ของช่าง — GET /provider/earnings?days=7|30|90
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, Chip, EmptyState, PriceText, Screen, SectionHeader, StatTile } from '@/components/ui';
import { useTheme, spacing, typography } from '@/theme';
import { getProviderEarnings, type ProviderEarnings } from '@/services/api/providerApi';
import { formatThaiDateTimeShort } from '@/utils/serviceBooking';

const RANGES = [7, 30, 90];

export default function ProviderEarningsScreen() {
  const { colors } = useTheme();
  const [days, setDays] = useState(30);
  const [data, setData] = useState<ProviderEarnings | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const mountedRef = useRef(true);
  const reqRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async (range: number, refresh = false) => {
    const id = ++reqRef.current;
    if (refresh) setRefreshing(true);
    else setLoading(true);
    const res = await getProviderEarnings(range);
    if (!mountedRef.current || id !== reqRef.current) return;
    if (res.success) {
      setData(res.data);
      setError(null);
    } else {
      setError(res.message);
    }
    setLoading(false);
    setRefreshing(false);
  }, []);

  useEffect(() => {
    load(days);
  }, [days, load]);

  // แสดงกราฟแท่งเฉพาะวันล่าสุด (สูงสุด 14 แท่ง) — server เรียงใหม่สุดก่อน กราฟอ่านซ้าย (เก่า) → ขวา (ใหม่)
  const daily = (data?.daily || []).slice(0, 14).reverse();
  const maxDay = Math.max(1, ...daily.map((d) => d.total));

  return (
    <Screen title="รายได้ช่าง" onRefresh={() => load(days, true)} refreshing={refreshing}>
      <View style={styles.chips}>
        {RANGES.map((r) => (
          <Chip key={r} label={`${r} วัน`} selected={days === r} onPress={() => setDays(r)} />
        ))}
      </View>

      {loading && !data ? (
        <EmptyState icon="chart-bar" title="กำลังโหลด..." message="รอสักครู่นะ" />
      ) : error && !data ? (
        <EmptyState variant="error" message={error} onAction={() => load(days)} />
      ) : data ? (
        <>
          <View style={styles.grid}>
            <StatTile label={`รายได้ ${data.days} วัน`} icon="money" tone="gold" value={<PriceText amount={data.total} size="lg" tone="gold" />} caption={`${data.jobs} งาน`} style={styles.gridItem} />
            <StatTile label="วันนี้" icon="sun" tone="success" value={<PriceText amount={data.today} size="lg" />} style={styles.gridItem} />
            <StatTile label="รายได้ทั้งหมด" icon="trophy" tone="info" value={<PriceText amount={data.lifetime} size="lg" />} onPress={() => router.push('/(tabs)/wallet' as never)} style={styles.gridItem} />
          </View>

          {daily.length > 0 && (
            <>
              <SectionHeader title="รายวัน" />
              <Card3D padding={spacing.lg} style={styles.block}>
                <View style={styles.bars}>
                  {daily.map((d) => (
                    <View key={d.date} style={styles.barCol} accessibilityLabel={`${d.date} ${d.total} บาท`}>
                      <View style={[styles.bar, { height: Math.max(3, Math.round((d.total / maxDay) * 110)), backgroundColor: d.total > 0 ? colors.gold : colors.divider }]} />
                      <Text style={[typography.micro, { color: colors.textMuted }]}>{d.date.slice(-2)}</Text>
                    </View>
                  ))}
                </View>
              </Card3D>
            </>
          )}

          <SectionHeader title="งานล่าสุด" />
          {data.recent.length === 0 ? (
            <EmptyState compact icon="clock-counter-clockwise" title="ยังไม่มีงานที่เสร็จ" message="งานที่ทำเสร็จจะแสดงรายได้ที่นี่" />
          ) : (
            <Card3D padding={0} style={styles.block}>
              {data.recent.map((r, i) => (
                <View key={r.id} style={[styles.recentRow, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}>
                  <View style={styles.flex}>
                    <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>{r.service_name || 'งานบริการ'}</Text>
                    <Text style={[typography.caption, { color: colors.textMuted }]}>
                      {r.booking_number} · {formatThaiDateTimeShort(r.completed_at)}
                    </Text>
                  </View>
                  <PriceText amount={r.earnings} size="md" tone="success" signed />
                </View>
              ))}
            </Card3D>
          )}
        </>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  chips: { flexDirection: 'row', gap: spacing.sm, marginBottom: spacing.lg },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.md, marginBottom: spacing.lg },
  gridItem: { flexBasis: '47%', flexGrow: 1 },
  bars: { flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'space-between', height: 130 },
  barCol: { alignItems: 'center', gap: 4, flex: 1 },
  bar: { width: 12, borderRadius: 6 },
  recentRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md },
});
