/**
 * JobCargoList — ของที่ต้องส่ง + น้ำหนัก (2026-12-20)
 *
 * เจ้าของ: "ไรเดอร์ต้องรู้ว่าส่งอะไร มีรูปด้วย" + ของหนักมีป้ายและค่าของหนักให้เห็นก่อนกดรับ
 *
 * ข้อมูลมาจาก server (job.cargo = RiderCargoService::riderPayload) ทั้งหมด — แอปไม่คำนวณเงินเอง
 * server รุ่นเก่าไม่ส่ง cargo มา / งานเก่าไม่มีรายการ = ไม่แสดงอะไร (ยังมี items_summary เดิม)
 */

import React from 'react';
import { StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Icon, Pill, formatBaht } from '@/components/ui';
import { fmImageUrl } from '@/services/api/taladsodSellerApi';
import type { RiderJobCargo } from '@/services/api/riderApi';
import { useTheme, radii, spacing, typography } from '@/theme';

export interface JobCargoListProps {
  cargo: RiderJobCargo | null | undefined;
  /** การ์ดข้อเสนองาน = แสดงไม่เกิน 3 รายการ */
  compact?: boolean;
}

/** 2.50 → "2.5" · 3 → "3" */
const formatKg = (kg: number): string => String(Math.round(kg * 100) / 100);

/** มีอะไรให้แสดงไหม (ใช้ซ่อนกรอบทั้งก้อน) */
export const hasCargo = (cargo: RiderJobCargo | null | undefined): boolean =>
  !!cargo && ((cargo.items?.length ?? 0) > 0 || (typeof cargo.weight_kg === 'number' && cargo.weight_kg > 0));

/** มีรายการสินค้าให้แสดงไหม (ไม่มี = ใช้ข้อความสรุป items_summary เดิมแทน) */
export const hasCargoItems = (cargo: RiderJobCargo | null | undefined): boolean => (cargo?.items?.length ?? 0) > 0;

/** ป้ายน้ำหนัก/ของหนัก (ใช้บนการ์ดข้อเสนองานและหน้ารายละเอียด) */
export const CargoWeightPills: React.FC<{ cargo: RiderJobCargo | null | undefined }> = ({ cargo }) => {
  if (!cargo || typeof cargo.weight_kg !== 'number' || cargo.weight_kg <= 0) return null;
  const kg = formatKg(cargo.weight_kg);
  const surcharge = Number(cargo.heavy_surcharge) || 0;

  return (
    <>
      {cargo.is_overweight ? (
        <Pill label={`หนักมาก ${kg} กก.`} tone="danger" icon="warning" />
      ) : cargo.is_heavy ? (
        <Pill label={`ของหนัก ${kg} กก.`} tone="warning" icon="package" />
      ) : (
        <Pill label={`${kg} กก.${cargo.weight_known ? '' : ' (โดยประมาณ)'}`} tone="neutral" icon="package" />
      )}
      {surcharge > 0 && <Pill label={`+ค่าของหนัก ${formatBaht(surcharge)}`} tone="success" icon="coins" />}
    </>
  );
};

export const JobCargoList: React.FC<JobCargoListProps> = ({ cargo, compact = false }) => {
  const { colors } = useTheme();
  if (!cargo || !hasCargo(cargo)) return null;

  const items = cargo.items ?? [];
  const shown = compact ? items.slice(0, 3) : items;
  const more = Math.max(0, (cargo.item_count || items.length) - shown.length);

  return (
    <View style={styles.wrap}>
      <View style={styles.pills}>
        <CargoWeightPills cargo={cargo} />
      </View>

      {!!cargo.heavy_text && !compact && (
        <Text style={[typography.caption, { color: cargo.is_overweight ? colors.danger : colors.textMuted }]}>{cargo.heavy_text}</Text>
      )}

      {shown.map((item, index) => {
        const uri = fmImageUrl(item.image_url);
        return (
          <View
            key={`${index}-${item.name}`}
            style={styles.row}
            accessible
            accessibilityLabel={`${item.name} จำนวน ${item.quantity}${item.unit ? ` ${item.unit}` : ''}`}
          >
            {uri ? (
              <Image source={{ uri }} style={[styles.thumb, { backgroundColor: colors.inset }]} contentFit="cover" />
            ) : (
              <View style={[styles.thumb, styles.thumbEmpty, { backgroundColor: colors.inset }]}>
                <Icon name="package" size={18} color={colors.textMuted} />
              </View>
            )}
            <View style={styles.flex}>
              <Text numberOfLines={1} style={[typography.bodySm, { color: colors.text }]}>
                {item.name}
              </Text>
              <Text numberOfLines={1} style={[typography.micro, { color: colors.textMuted }]}>
                {`x${item.quantity}${item.unit ? ` ${item.unit}` : ''}${typeof item.weight_kg === 'number' ? ` · ${formatKg(item.weight_kg)} กก.` : ''}`}
              </Text>
            </View>
          </View>
        );
      })}

      {more > 0 && <Text style={[typography.micro, { color: colors.textMuted }]}>{`และอีก ${more} รายการ`}</Text>}
    </View>
  );
};

const styles = StyleSheet.create({
  wrap: {
    gap: spacing.xs,
    marginTop: spacing.sm,
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  thumb: {
    width: 40,
    height: 40,
    borderRadius: radii.sm,
  },
  thumbEmpty: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  flex: {
    flex: 1,
  },
});

export default JobCargoList;
