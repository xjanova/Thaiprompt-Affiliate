/**
 * ส่วนแสดงภาษีหัก ณ ที่จ่ายของหน้าถอนเงิน — ตัวเลขและเหตุผลมาจาก server ทั้งหมด
 *
 * - TaxPolicyCard    กติกาก่อนกรอกยอด: เงินของฉันมาจากทางไหน เสียภาษีเท่าไร เพราะอะไร
 * - WithdrawAmounts  ค่าธรรมเนียม / ภาษี / ยอดที่จะได้รับ ของยอดที่กรอก (แยกตามที่มาของเงิน)
 * - TaxSplitLines    แถวสั้นๆ ในประวัติการถอน
 *
 * server รุ่นเก่าไม่ส่งรายละเอียด → TaxPolicyCard ไม่แสดง · WithdrawAmounts เหลือยอดรวมแบบเดิม
 */

import React, { useState } from 'react';
import { Pressable, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, Pill, PriceText, formatBaht } from '@/components/ui';
import { IconTile, InfoRow } from '@/components/wallet/WalletKit';
import type { WithdrawPreview, WithdrawTaxLine, WithdrawTaxRule } from '@/services/api/accountApi';
import { taxLineDetail, taxRateLabel, taxRuleReason } from '@/utils/walletMath';
import { radii, spacing, typography, useTheme } from '@/theme';

const baht = (n: number): string => formatBaht(n, { decimals: 2 });

// =====================================================
// กติกาก่อนกรอกยอด
// =====================================================

export interface TaxPolicyCardProps {
  policy: WithdrawTaxRule[];
  /** ข้อความเมื่อเงินมาจากหลายทาง */
  mixedNote?: string;
  style?: StyleProp<ViewStyle>;
}

/** แสดงอัตราของเงินที่มีอยู่จริงก่อน · รายได้แบบอื่นกดดูเพิ่มได้ */
export const TaxPolicyCard: React.FC<TaxPolicyCardProps> = ({ policy, mixedNote, style }) => {
  const { colors } = useTheme();
  const [expanded, setExpanded] = useState(false);
  if (policy.length === 0) return null;

  const yours = policy.filter((rule) => rule.is_yours);
  const canToggle = yours.length > 0 && yours.length < policy.length;
  const shown = canToggle && !expanded ? yours : policy;

  return (
    <Card3D padding={0} style={style} contentStyle={styles.clip}>
      <View style={styles.head}>
        <IconTile icon="percent" tone="gold" />
        <View style={styles.flex}>
          <Text accessibilityRole="header" style={[typography.bodyStrong, { color: colors.textStrong }]}>
            ภาษีหัก ณ ที่จ่ายตอนถอน
          </Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>อัตราขึ้นกับว่าเงินมาจากทางไหน</Text>
        </View>
      </View>

      {shown.map((rule, index) => (
        <View key={`${rule.source}-${index}`} style={[styles.rule, { borderTopColor: colors.divider }]}>
          <View style={styles.ruleTop}>
            <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>{rule.label}</Text>
            <Pill label={taxRateLabel(rule.rate)} tone={rule.rate > 0 ? 'neutral' : 'success'} />
          </View>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>{taxRuleReason(rule)}</Text>
          {rule.is_yours && shown.length > yours.length && (
            <Text style={[typography.caption, { color: colors.goldDeep }]}>มีอยู่ในกระเป๋าของคุณ</Text>
          )}
        </View>
      ))}

      {yours.length > 1 && !!mixedNote && (
        <View style={[styles.rule, styles.noteRow, { borderTopColor: colors.divider }]}>
          <Icon name="info" size={16} color={colors.info} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{mixedNote}</Text>
        </View>
      )}

      {canToggle && (
        <Pressable
          onPress={() => setExpanded((v) => !v)}
          accessibilityRole="button"
          accessibilityState={{ expanded }}
          accessibilityLabel={expanded ? 'แสดงเฉพาะเงินของฉัน' : 'ดูอัตราภาษีของรายได้แบบอื่น'}
          style={({ pressed }) => [styles.toggle, { borderTopColor: colors.divider }, pressed && styles.pressed]}
        >
          <Text style={[typography.bodySm, styles.strong, { color: colors.goldDeep }]}>
            {expanded ? 'แสดงเฉพาะเงินของฉัน' : 'ดูอัตราของรายได้แบบอื่น'}
          </Text>
          <Icon name={expanded ? 'caret-up' : 'caret-down'} size={15} color={colors.goldDeep} weight="bold" />
        </Pressable>
      )}
    </Card3D>
  );
};

// =====================================================
// ยอดของคำขอที่กำลังจะส่ง
// =====================================================

export interface WithdrawAmountsProps {
  preview: WithdrawPreview;
  /** true = แบบย่อในแผ่นใส่ PIN (ไม่แสดงเหตุผลทีละส่วน) */
  compact?: boolean;
}

export const WithdrawAmounts: React.FC<WithdrawAmountsProps> = ({ preview, compact = false }) => {
  const { colors } = useTheme();
  const lines = preview.tax_breakdown;
  /** ไม่ถูกหักภาษีแต่ server บอกที่มา → ยังแสดงแถวภาษี ฿0.00 พร้อมเหตุผล */
  const showTax = preview.tax > 0 || lines.length > 0;
  /** ข้อความรวม: ใช้เมื่อเงินมาจากหลายทาง (ทางเดียว = ซ้ำกับเหตุผลในแถว) */
  const note = lines.length === 1 ? '' : preview.tax_note;

  return (
    <View>
      <InfoRow label="ค่าธรรมเนียม">
        <PriceText amount={preview.fee} size="sm" decimals={2} bold={false} />
      </InfoRow>
      {showTax && (
        <InfoRow label="หักภาษี ณ ที่จ่าย">
          <PriceText amount={preview.tax} size="sm" decimals={2} bold={false} />
        </InfoRow>
      )}

      {!compact && lines.length > 0 && (
        <View style={[styles.lines, { backgroundColor: colors.card, borderColor: colors.border }]}>
          {!!note && <Text style={[typography.caption, { color: colors.textMuted }]}>{note}</Text>}
          {lines.map((line, index) => (
            <View key={`${line.source}-${index}`} style={styles.line}>
              <View style={styles.lineTop}>
                <Text style={[typography.bodySm, styles.strong, styles.flex, { color: colors.textStrong }]}>{line.label}</Text>
                <PriceText amount={line.amount} size="sm" tone="strong" decimals={2} />
              </View>
              <Text style={[typography.bodySm, { color: colors.text }]}>{taxLineDetail(line, baht)}</Text>
              {!!line.reason && <Text style={[typography.caption, { color: colors.textMuted }]}>{line.reason}</Text>}
            </View>
          ))}
        </View>
      )}
      {!compact && lines.length === 0 && preview.tax > 0 && !!note && (
        <Text style={[typography.caption, { color: colors.textMuted }]}>{note}</Text>
      )}

      {preview.tax_platform_share > 0 && (
        <View style={[styles.share, { backgroundColor: colors.successSoft }]}>
          <Icon name="hand-coins" size={17} color={colors.success} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.success }]}>
            แพลตฟอร์มออกภาษีให้คุณ {baht(preview.tax_platform_share)} ไม่หักจากยอดของคุณ
          </Text>
        </View>
      )}

      <InfoRow label="ยอดที่จะได้รับ" strong style={[styles.total, { borderTopColor: colors.divider }]}>
        <PriceText amount={preview.net_amount} size="lg" tone="success" decimals={2} />
      </InfoRow>
    </View>
  );
};

// =====================================================
// ประวัติการถอน
// =====================================================

/** ภาษีแยกตามที่มาของคำขอที่ส่งไปแล้ว (คำขอเก่าไม่มีรายละเอียด = ไม่แสดง) */
export const TaxSplitLines: React.FC<{ lines: WithdrawTaxLine[]; style?: StyleProp<ViewStyle> }> = ({ lines, style }) => {
  const { colors } = useTheme();
  if (lines.length === 0) return null;
  return (
    <View style={[styles.split, { borderLeftColor: colors.border }, style]}>
      {lines.map((line, index) => (
        <Text key={`${line.source}-${index}`} style={[typography.caption, { color: colors.textMuted }]}>
          {`${line.label} ${baht(line.amount)} · ${taxLineDetail(line, baht)}`}
        </Text>
      ))}
    </View>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  clip: {
    overflow: 'hidden',
  },
  strong: {
    fontWeight: '700',
  },
  pressed: {
    opacity: 0.7,
  },
  head: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: 14,
  },
  rule: {
    borderTopWidth: StyleSheet.hairlineWidth,
    paddingHorizontal: 14,
    paddingVertical: spacing.md,
    gap: spacing.xxs,
  },
  ruleTop: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  noteRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  toggle: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.xs,
    minHeight: 46,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  lines: {
    borderWidth: 1,
    borderRadius: radii.sm,
    padding: spacing.md,
    marginVertical: spacing.xs,
    gap: spacing.md,
  },
  line: {
    gap: 2,
  },
  lineTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  share: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    borderRadius: radii.sm,
    padding: spacing.sm,
    marginVertical: spacing.xs,
  },
  total: {
    borderTopWidth: StyleSheet.hairlineWidth,
    paddingTop: spacing.sm,
    marginTop: spacing.xs,
  },
  split: {
    borderLeftWidth: 2,
    paddingLeft: spacing.sm,
    marginTop: spacing.xs,
    gap: 2,
  },
});
