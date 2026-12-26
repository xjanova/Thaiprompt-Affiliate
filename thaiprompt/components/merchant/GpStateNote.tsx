/**
 * GpStateNote — บอกสถานะค่า GP ของร้านแบบกระชับ (ตลาดไทยพร้อม + ร้าน e-commerce)
 *
 * บรรทัดหลัก = gp_note จาก server · บรรทัดเสริม = วันที่เหลือ / อัตราหลังจากนั้น / เริ่มนับเมื่อไร
 * ข้อความทั้งหมดมาจาก services/api/gpState.ts (ทดสอบแยกได้) · ไม่มีข้อมูล GP = ไม่แสดงอะไรเลย
 *
 * @example <GpStateNote state={form.gp} />
 */

import React from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Icon, type IconName } from '@/components/ui';
import { GP_MARKUP_TEXT, gpDetailLines, gpEndingSoon, gpHeadline, type GpState } from '@/services/api/gpState';
import { useTheme, radii, spacing, toneColors, typography, type Tone } from '@/theme';

export interface GpStateNoteProps {
  /** null/undefined = server ไม่ได้บอกเรื่อง GP → ไม่แสดง */
  state: GpState | null | undefined;
  /** แสดงประโยค "ค่า GP บวกเพิ่มบนราคาร้าน…" (ค่าเริ่มต้น true) — ปิดเมื่อหน้านั้นอธิบายไว้แล้ว */
  showMarkup?: boolean;
  style?: StyleProp<ViewStyle>;
}

const lookOf = (state: GpState): { tone: Tone; icon: IconName } => {
  if (state.free) return { tone: gpEndingSoon(state) ? 'warning' : 'success', icon: 'gift' };
  if (state.pending) return { tone: 'info', icon: 'gift' };
  return { tone: 'info', icon: 'percent' };
};

export const GpStateNote: React.FC<GpStateNoteProps> = ({ state, showMarkup = true, style }) => {
  const { colors } = useTheme();
  if (!state) return null;
  const { tone, icon } = lookOf(state);
  const t = toneColors(tone, colors);
  const details = gpDetailLines(state);

  return (
    <View accessible style={[styles.box, { backgroundColor: t.bg, borderColor: t.border }, style]}>
      <Icon name={icon} size={20} color={t.fg} />
      <View style={styles.texts}>
        <Text style={[typography.bodySm, styles.strong, { color: colors.textStrong }]}>{gpHeadline(state)}</Text>
        {details.map((line) => (
          <Text key={line} style={[typography.caption, styles.strong, { color: t.fg }]}>
            {line}
          </Text>
        ))}
        {showMarkup && <Text style={[typography.caption, { color: colors.textMuted }]}>{GP_MARKUP_TEXT}</Text>}
      </View>
    </View>
  );
};

const styles = StyleSheet.create({
  box: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    borderRadius: radii.md,
    borderWidth: 1,
    padding: spacing.md,
  },
  texts: {
    flex: 1,
    gap: 2,
  },
  strong: {
    fontWeight: '600',
  },
});

export default GpStateNote;
