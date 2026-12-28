/**
 * ระยะวิ่งจริงจาก GPS และต้นทุนเที่ยว (job.trip_cost) — ตัวเลขทดลอง ยังไม่จ่ายจริง
 *
 * ทุกตัวเลขและข้อความมาจาก server ห้ามคำนวณเอง · ต้องแสดงป้าย notice ("ยังไม่จ่ายจริง") เสมอ
 */

import React from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Card3D, Pill } from '@/components/ui';
import { useTheme, spacing, typography } from '@/theme';
import type { RiderTripCost } from '@/services/api/riderApi';
import { num } from '@/services/api/client';
import { IconTile } from './RiderVisuals';

const baht = (value: unknown) => `฿${num(value).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const km = (value: unknown) => `${num(value).toFixed(2)} กม.`;

export const RiderTripCostCard: React.FC<{ trip: RiderTripCost; style?: StyleProp<ViewStyle> }> = ({ trip, style }) => {
  const { colors } = useTheme();

  const rows: Array<[string, string]> = [
    ['วิ่งจริง (GPS)', km(trip.gps_km)],
    ['ระยะที่คำนวณไว้', km(trip.planned_km)],
    ['รถติด', `${Math.round(num(trip.traffic_minutes))} นาที`],
    ['ค่าเชื้อเพลิงโดยประมาณ', baht(trip.fuel_cost)],
    ['ค่าวิ่งที่แจ้งไว้', baht(trip.quoted_earnings)],
  ];
  if (num(trip.distance_extra) > 0) rows.push(['ระยะที่วิ่งเพิ่ม', `+${baht(trip.distance_extra)}`]);
  if (num(trip.fuel_extra) > 0) rows.push(['เชื้อเพลิงตามขนาดเครื่อง', `+${baht(trip.fuel_extra)}`]);
  if (num(trip.traffic_extra) > 0) rows.push(['เวลารถติด', `+${baht(trip.traffic_extra)}`]);

  return (
    <Card3D padding={spacing.lg} style={style}>
      <View style={styles.head}>
        <IconTile icon="path" size={40} />
        <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>ระยะวิ่งจริงและต้นทุนเที่ยว</Text>
      </View>
      <View style={styles.notice}>
        <Pill label={trip.notice} tone="warning" />
      </View>
      {rows.map(([label, value]) => (
        <View key={label} style={styles.row}>
          <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>{label}</Text>
          <Text style={[typography.bodySm, { color: colors.textStrong }]}>{value}</Text>
        </View>
      ))}
      <View style={[styles.row, styles.total, { borderTopColor: colors.divider }]}>
        <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>ค่าวิ่งตามต้นทุนจริง</Text>
        <Text style={[typography.bodyStrong, { color: colors.goldDeep }]}>{baht(trip.suggested_earnings)}</Text>
      </View>
      {!!trip.vehicle_text && (
        <Text style={[typography.caption, styles.note, { color: colors.textMuted }]}>รถที่ใช้คำนวณ: {trip.vehicle_text}</Text>
      )}
      <Text style={[typography.caption, styles.note, { color: colors.textMuted }]}>{trip.verdict_text}</Text>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  head: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  notice: {
    alignItems: 'flex-start',
    marginTop: spacing.sm,
  },
  row: {
    flexDirection: 'row',
    gap: spacing.md,
    marginTop: spacing.sm,
  },
  total: {
    paddingTop: spacing.sm,
    borderTopWidth: 1,
  },
  note: {
    marginTop: spacing.sm,
  },
});
