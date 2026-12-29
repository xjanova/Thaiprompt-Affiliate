/**
 * ชิ้นส่วนร่วมของหน้า "เรียกช่าง/บริการ" (ลูกค้า) และ "รับงานช่าง" (ผู้ให้บริการ)
 *
 * ใช้ธีมรอยัลเท่านั้น (สีจาก useTheme) · สีหมวดจาก server ใช้เป็นจุดเน้นเล็กๆ เมื่อเป็น hex ที่ถูกต้อง
 */

import React from 'react';
import { Pressable, StyleSheet, View, type KeyboardTypeOptions, type StyleProp, type ViewStyle } from 'react-native';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, Pill, isIconName, selectionHaptic, type IconName } from '@/components/ui';
import { FocusInput } from '@/components/rider/RiderVisuals';
import { useTheme, spacing, radii, typography, toneColors } from '@/theme';
import { APP_INFO } from '@/config/appConfig';
import { serviceArtFor } from '@/constants/serviceArt';
import { stepNumber, withProviderWord } from '@/utils/serviceTrades';
import {
  BOOKING_STEPS,
  bookingStatusInfo,
  bookingStepIndex,
  resolveImageList,
  safeHexColor,
  serviceCategoryIcon,
} from '@/utils/serviceBooking';

/** รูปแรกของบริการ/หมวด (https เท่านั้น) */
export const firstImage = (raw: unknown): string | null => resolveImageList(raw, APP_INFO.WEBSITE)[0] ?? null;

/** ไอคอนของหมวด (ไม่ใช้อีโมจิจาก server) */
export const categoryIconName = (name: string | null | undefined, icon?: string | null): IconName => {
  if (isIconName(icon)) return icon;
  const guess = serviceCategoryIcon(name);
  return isIconName(guess) ? guess : 'squares-four';
};

// =====================================================
// กล่องไอคอนหมวด
// =====================================================

/**
 * กล่องภาพหมวด — ภาพ 3D ชุดแบรนด์ (constants/serviceArt) เลือกจากชื่อหมวด
 * icon จาก server ไม่ใช้แล้ว (คง prop ไว้ให้จุดที่เรียกเดิมไม่ต้องแก้)
 */
export const CategoryBadge: React.FC<{ name: string; icon?: string | null; color?: string | null; size?: number }> = ({
  name,
  color,
  size = 48,
}) => {
  const { colors } = useTheme();
  const accent = safeHexColor(color);
  return (
    <View
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
      style={[
        styles.center,
        {
          width: size,
          height: size,
          borderRadius: Math.round(size * 0.34),
          backgroundColor: colors.goldSoft,
          borderWidth: accent ? 1.5 : 0,
          borderColor: accent ?? 'transparent',
        },
      ]}
    >
      <Image source={serviceArtFor(name)} style={{ width: size * 0.9, height: size * 0.9 }} contentFit="contain" />
    </View>
  );
};

// =====================================================
// การ์ดหมวดบริการ (กริด 2 คอลัมน์)
// =====================================================

export const CategoryCard: React.FC<{
  name: string;
  description?: string | null;
  icon?: string | null;
  color?: string | null;
  image?: string | null;
  count?: number | null;
  onPress: () => void;
  style?: StyleProp<ViewStyle>;
}> = ({ name, description, icon, color, image, count, onPress, style }) => {
  const { colors } = useTheme();
  const img = firstImage(image);
  return (
    <Card3D onPress={onPress} padding={spacing.md} radius={radii.lg} shadow="sm" style={style} accessibilityLabel={`หมวด ${name}`}>
      {img ? (
        <Image source={{ uri: img }} style={styles.catImage} contentFit="cover" />
      ) : (
        <CategoryBadge name={name} icon={icon} color={color} />
      )}
      <Text numberOfLines={1} style={[typography.bodyStrong, styles.gapTop, { color: colors.textStrong }]}>
        {name}
      </Text>
      {!!description && (
        <Text numberOfLines={2} style={[typography.caption, { color: colors.textMuted }]}>
          {description}
        </Text>
      )}
      {typeof count === 'number' && count > 0 && (
        <Text style={[typography.micro, styles.gapTopXs, { color: colors.goldDeep }]}>{count} บริการ</Text>
      )}
    </Card3D>
  );
};

// =====================================================
// ป้ายสถานะการจอง
// =====================================================

export const BookingStatusPill: React.FC<{ status: string | null | undefined; label?: string | null; word?: string | null }> = ({ status, label, word }) => {
  const info = bookingStatusInfo(status);
  return <Pill label={label || withProviderWord(info.label, word)} tone={info.tone} icon={info.icon} />;
};

// =====================================================
// timeline ขั้นตอนการจอง
// =====================================================

/** word = คำเรียกผู้ให้บริการ · online = ไม่มีขั้นเดินทาง */
export const BookingTimeline: React.FC<{ status: string | null | undefined; word?: string | null; online?: boolean }> = ({ status, word, online }) => {
  const { colors } = useTheme();
  const current = bookingStepIndex(status);
  if (current < 0) {
    const t = toneColors('danger', colors);
    return (
      <View style={[styles.cancelBox, { backgroundColor: t.bg }]}>
        <Icon name="x-circle" size={18} color={t.fg} weight="fill" />
        <Text style={[typography.bodySm, { color: t.fg }]}>การจองนี้ถูกยกเลิกแล้ว</Text>
      </View>
    );
  }
  return (
    <View style={styles.timeline}>
      {BOOKING_STEPS.map((step, i) => {
        if (online && step.key === 'on_way') return null;
        const done = i < current;
        const active = i === current;
        const fg = done || active ? colors.goldDeep : colors.textFaint;
        const bg = active ? colors.goldSoft : done ? colors.goldSoft : colors.inset;
        return (
          <View key={step.key} style={styles.stepRow}>
            <View style={styles.stepRail}>
              <View style={[styles.stepDot, { backgroundColor: bg, borderColor: active ? colors.gold : colors.border }]}>
                <Icon
                  name={(done ? 'check' : isIconName(step.icon) ? step.icon : 'clock') as IconName}
                  size={14}
                  color={fg}
                  weight={done || active ? 'bold' : 'regular'}
                />
              </View>
              {i < BOOKING_STEPS.length - 1 && (
                <View style={[styles.stepLine, { backgroundColor: done ? colors.gold : colors.divider }]} />
              )}
            </View>
            <Text
              style={[
                active ? typography.bodyStrong : typography.bodySm,
                styles.stepLabel,
                { color: active ? colors.textStrong : done ? colors.text : colors.textFaint },
              ]}
            >
              {withProviderWord(step.label, word)}
            </Text>
          </View>
        );
      })}
    </View>
  );
};

// =====================================================
// ดาวให้คะแนน
// =====================================================

export const StarRow: React.FC<{ value: number; size?: number; onChange?: (v: number) => void; disabled?: boolean }> = ({
  value,
  size = 30,
  onChange,
  disabled,
}) => {
  const { colors } = useTheme();
  return (
    <View style={styles.stars}>
      {[1, 2, 3, 4, 5].map((n) => {
        const filled = n <= Math.round(value);
        const icon = <Icon name="star" size={size} color={filled ? colors.gold : colors.textFaint} weight={filled ? 'fill' : 'regular'} />;
        if (!onChange) return <View key={n}>{icon}</View>;
        return (
          <Pressable
            key={n}
            onPress={() => !disabled && onChange(n)}
            hitSlop={6}
            accessibilityRole="button"
            accessibilityLabel={`ให้ ${n} ดาว`}
            accessibilityState={{ selected: filled, disabled: !!disabled }}
          >
            {icon}
          </Pressable>
        );
      })}
    </View>
  );
};

// =====================================================
// แถวข้อมูล (ไอคอน + หัวข้อ + ค่า)
// =====================================================

export const InfoRow: React.FC<{ icon: IconName; label: string; value?: React.ReactNode; last?: boolean }> = ({
  icon,
  label,
  value,
  last,
}) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.infoRow, !last && { borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.divider }]}>
      <View style={[styles.infoIcon, { backgroundColor: colors.navySoft }]}>
        <Icon name={icon} size={18} color={colors.navy} />
      </View>
      <View style={styles.flex}>
        <Text style={[typography.caption, { color: colors.textMuted }]}>{label}</Text>
        {typeof value === 'string' || typeof value === 'number' ? (
          <Text style={[typography.body, { color: colors.textStrong }]}>{value}</Text>
        ) : (
          value
        )}
      </View>
    </View>
  );
};

// =====================================================
// ช่องกรอก
// =====================================================

export const FormField: React.FC<{
  label: string;
  value: string;
  onChangeText: (t: string) => void;
  placeholder?: string;
  error?: string | null;
  hint?: string;
  required?: boolean;
  multiline?: boolean;
  keyboardType?: KeyboardTypeOptions;
  maxLength?: number;
  editable?: boolean;
  autoCapitalize?: 'none' | 'sentences' | 'words' | 'characters';
}> = ({ label, value, onChangeText, placeholder, error, hint, required, multiline, keyboardType, maxLength, editable, autoCapitalize }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.field}>
      <Text style={[typography.bodySm, styles.label, { color: colors.textStrong }]}>
        {label}
        {required ? <Text style={{ color: colors.danger }}> *</Text> : null}
      </Text>
      <FocusInput
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        multiline={multiline}
        keyboardType={keyboardType}
        maxLength={maxLength}
        editable={editable}
        autoCapitalize={autoCapitalize}
        accessibilityLabel={label}
        invalid={!!error}
      />
      {!!error && (
        <View style={styles.errRow}>
          <Icon name="warning-circle" size={14} color={colors.danger} weight="fill" />
          <Text style={[typography.caption, styles.flex, { color: colors.danger }]}>{error}</Text>
        </View>
      )}
      {!error && !!hint && <Text style={[typography.caption, { color: colors.textMuted }]}>{hint}</Text>}
    </View>
  );
};

/** ช่องตัวเลขมีปุ่ม − + (พิมพ์เองก็ได้) */
export const NumberStepper: React.FC<{
  label: string;
  value: string;
  onChange: (t: string) => void;
  min?: number | null;
  max?: number | null;
  required?: boolean;
  note?: string;
  error?: string | null;
}> = ({ label, value, onChange, min, max, required, note, error }) => {
  const { colors } = useTheme();
  const step = (by: number) => {
    selectionHaptic();
    onChange(stepNumber(value, by, min, max));
  };
  const button = (by: number, icon: IconName, name: string) => (
    <Pressable onPress={() => step(by)} accessibilityRole="button" accessibilityLabel={`${name}${label}`} style={[styles.center, styles.qtyBtn, { backgroundColor: colors.goldSoft }]}>
      <Icon name={icon} size={18} color={colors.goldDeep} weight="bold" />
    </Pressable>
  );
  return (
    <View style={styles.field}>
      <Text style={[typography.bodySm, styles.label, { color: colors.textStrong }]}>
        {label}
        {required ? <Text style={{ color: colors.danger }}> *</Text> : null}
      </Text>
      <View style={styles.qtyRow}>
        {button(-1, 'minus', 'ลด')}
        <View style={styles.qtyInput}>
          <FocusInput value={value} onChangeText={(t) => onChange(t.replace(/\D/g, '').slice(0, 6))} placeholder={min != null ? String(min) : '0'} keyboardType="number-pad" maxLength={6} accessibilityLabel={label} invalid={!!error} />
        </View>
        {button(1, 'plus', 'เพิ่ม')}
      </View>
      {!!error && <Text style={[typography.caption, { color: colors.danger }]}>{error}</Text>}
      {!error && !!note && <Text style={[typography.caption, { color: colors.textMuted }]}>{note}</Text>}
    </View>
  );
};

/** แถบข้อความแจ้ง (สถานะ/คำเตือน) */
export const NoticeBar: React.FC<{ tone?: 'info' | 'warning' | 'danger' | 'success' | 'gold'; icon?: IconName; text: string; style?: StyleProp<ViewStyle> }> = ({
  tone = 'info',
  icon = 'info',
  text,
  style,
}) => {
  const { colors } = useTheme();
  const t = toneColors(tone, colors);
  return (
    <View style={[styles.notice, { backgroundColor: t.bg }, style]}>
      <Icon name={icon} size={17} color={t.fg} weight="fill" />
      <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{text}</Text>
    </View>
  );
};

const styles = StyleSheet.create({
  qtyRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  qtyBtn: { width: 48, height: 48, borderRadius: 14 },
  qtyInput: { width: 96 },
  flex: { flex: 1 },
  center: { alignItems: 'center', justifyContent: 'center' },
  gapTop: { marginTop: spacing.sm },
  gapTopXs: { marginTop: spacing.xs },
  catImage: { width: 48, height: 48, borderRadius: 16 },
  timeline: { gap: 0 },
  stepRow: { flexDirection: 'row', gap: spacing.md, minHeight: 40 },
  stepRail: { alignItems: 'center', width: 28 },
  stepDot: { width: 28, height: 28, borderRadius: 14, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  stepLine: { width: 2, flex: 1, minHeight: 12 },
  stepLabel: { paddingTop: 4 },
  cancelBox: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, padding: spacing.md, borderRadius: radii.md },
  stars: { flexDirection: 'row', gap: spacing.sm },
  infoRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingVertical: spacing.md },
  infoIcon: { width: 38, height: 38, borderRadius: 13, alignItems: 'center', justifyContent: 'center' },
  field: { gap: 6, marginTop: spacing.md },
  label: { fontWeight: '600' },
  errRow: { flexDirection: 'row', alignItems: 'flex-start', gap: 5 },
  notice: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, padding: spacing.md, borderRadius: radii.md },
});
