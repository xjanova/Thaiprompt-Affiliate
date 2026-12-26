/**
 * RiderWeightSection — น้ำหนักของ + เตือนค่าของหนัก ตอนร้านเรียกไรเดอร์ (2026-12-20)
 *
 * เจ้าของ: "ของหนัก ร้านต้องเพิ่มค่าไรเดอร์ และระบบต้องเตือน"
 *
 * - น้ำหนักจากสินค้ามาจาก server (rider_boost.weight) · สินค้าไม่มีน้ำหนัก (ของตลาดไทยพร้อม) → ร้านกรอกน้ำหนักรวมเอง
 * - ค่าของหนักบนจอเป็นตัวอย่าง (สูตรเดียวกับ DeliveryFeeCalculator::weightRule) — server ตรวจซ้ำตอนกดเรียกเสมอ
 */

import React from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { formatBaht } from '@/components/ui';
import { Field } from '@/components/shop';
import type { RiderWeightQuote } from '@/services/api/merchantApi';
import { useTheme, radii, spacing, typography } from '@/theme';

/** น้ำหนักที่ใช้คิด = max(จากสินค้า, ที่ร้านกรอก) */
export const effectiveWeightKg = (weight: RiderWeightQuote | null | undefined, enteredKg: number | null): number =>
  Math.max(Number(weight?.computed_weight_kg) || 0, enteredKg ?? (Number(weight?.entered_weight_kg) || 0));

/** โบนัสขั้นต่ำที่ร้านต้องตั้ง (ค่าของหนัก · ขั้นต่ำ ฿10) — 0 = ไม่หนัก */
export const heavyRequiredBonus = (weight: RiderWeightQuote | null | undefined, enteredKg: number | null): number => {
  if (!weight) return 0;
  const kg = effectiveWeightKg(weight, enteredKg);
  const extra = Math.ceil(Math.round(Math.max(0, kg - (Number(weight.free_kg) || 0)) * 1000) / 1000);
  const fee = extra * (Number(weight.per_kg) || 0);
  // ปัดขึ้นเป็นบาทเต็ม (สูตรเดียวกับ server)
  return fee > 0 ? Math.ceil(Math.round(Math.max(fee, Number(weight.min_bonus) || 10) * 100) / 100) : 0;
};

/**
 * รายได้ร้านจากออเดอร์นี้ไม่พอจ่ายค่าของหนัก (budget_max จาก server) → server ปฏิเสธแน่นอน
 * ใช้ปิดปุ่มเรียกไรเดอร์ + บอกเหตุผลก่อนกด · server รุ่นเก่าไม่ส่ง budget_max = ไม่บล็อก
 */
export const heavyBudgetBlocked = (weight: RiderWeightQuote | null | undefined, enteredKg: number | null): boolean => {
  if (!weight?.enforceable || weight.budget_max == null) return false;
  return heavyRequiredBonus(weight, enteredKg) > Number(weight.budget_max);
};

/** "2.5" → 2.5 · ว่าง/ผิด = null */
export const parseKg = (text: string): number | null => {
  const cleaned = text.replace(/[^0-9.]/g, '');
  if (!cleaned) return null;
  const value = Number(cleaned);
  return Number.isFinite(value) ? Math.round(value * 100) / 100 : null;
};

const fmtKg = (kg: number): string => String(Math.round(kg * 100) / 100);

export interface RiderWeightSectionProps {
  weight: RiderWeightQuote;
  /** true = ร้านกรอกน้ำหนักได้ (ตอนเรียกไรเดอร์) · false = แสดงอย่างเดียว (ระหว่างรอไรเดอร์) */
  editable: boolean;
  /** true = ร้านต้องตั้งโบนัส ≥ ค่าของหนัก (ออเดอร์หักเงินร้านได้ + กำลังเรียกไรเดอร์) · false = แนะนำอย่างเดียว */
  enforced?: boolean;
  weightText: string;
  onChangeWeight: (text: string) => void;
}

export const RiderWeightSection: React.FC<RiderWeightSectionProps> = ({ weight, editable, enforced = false, weightText, onChangeWeight }) => {
  const { colors } = useTheme();
  const entered = editable ? parseKg(weightText) : null;
  const kg = effectiveWeightKg(weight, entered);
  const required = heavyRequiredBonus(weight, entered);
  const over = (Number(weight.max_kg) || 0) > 0 && kg > Number(weight.max_kg);
  const missing = Number(weight.missing_weight_count) || 0;
  const computed = Number(weight.computed_weight_kg) || 0;
  const blocked = editable && heavyBudgetBlocked(weight, entered);

  return (
    <View style={styles.wrap}>
      {editable && (
        <Field
          label="น้ำหนักรวมโดยประมาณ (กก.)"
          value={weightText}
          onChangeText={(t) => onChangeWeight(t.replace(/[^0-9.]/g, '').slice(0, 6))}
          keyboardType="decimal-pad"
          placeholder={computed > 0 ? fmtKg(computed) : 'เช่น 2.5'}
          hint={
            `น้ำหนักจากสินค้า ${fmtKg(computed)} กก.` +
            (missing > 0 ? ` · ไม่ทราบน้ำหนัก ${missing} รายการ กรุณากรอกน้ำหนักรวม` : '') +
            ` · เกิน ${fmtKg(Number(weight.free_kg) || 0)} กก. คิดกิโลละ ${formatBaht(Number(weight.per_kg) || 0)} (ไรเดอร์ได้เต็ม)`
          }
        />
      )}

      {(required > 0 || over) && (
        <View
          style={[styles.warn, { backgroundColor: over ? colors.dangerSoft : colors.warningSoft }]}
          accessible
          accessibilityRole="alert"
        >
          <Text style={[typography.bodySm, styles.bold, { color: over ? colors.danger : colors.text }]}>
            {over
              ? `⚠️ ของหนัก ${fmtKg(kg)} กก. เกินที่ไรเดอร์มอเตอร์ไซค์รับได้ (${fmtKg(Number(weight.max_kg))} กก.) — ควรแยกส่งหลายรอบ ไรเดอร์อาจไม่รับงาน`
              : `⚖️ ของหนัก ${fmtKg(kg)} กก.`}
          </Text>
          {required > 0 && (
            <Text style={[typography.caption, { color: colors.text }]}>
              {enforced
                ? `ต้องให้โบนัสไรเดอร์อย่างน้อย ${formatBaht(required)} (ค่าของหนัก)`
                : `ค่าของหนักที่ควรให้ไรเดอร์ ${formatBaht(required)}${editable && !weight.enforceable ? ' (ออเดอร์นี้ระบบหักเงินร้านไม่ได้ กรุณาตกลงกับไรเดอร์)' : ''}`}
            </Text>
          )}
        </View>
      )}

      {blocked && (
        <View style={[styles.warn, { backgroundColor: colors.dangerSoft }]} accessible accessibilityRole="alert">
          <Text style={[typography.bodySm, styles.bold, { color: colors.danger }]}>
            {`⛔ รายได้ร้านจากออเดอร์นี้ตั้งโบนัสได้สูงสุด ${formatBaht(Math.floor(Number(weight.budget_max) || 0))} ไม่พอจ่ายค่าของหนัก ${formatBaht(required)} — ลดน้ำหนัก/แยกส่ง หรือติดต่อแอดมิน`}
          </Text>
        </View>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  wrap: {
    marginTop: spacing.sm,
    gap: spacing.xs,
  },
  warn: {
    borderRadius: radii.md,
    padding: spacing.sm,
    gap: 2,
  },
  bold: {
    fontWeight: '700',
  },
});

export default RiderWeightSection;
