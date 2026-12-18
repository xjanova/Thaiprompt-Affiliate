/**
 * ตัวเลือกวันเวลาไลฟ์แบบง่าย (แอปไม่มีไลบรารีปฏิทิน) — ชิปวัน 30 วันข้างหน้า + ปุ่มเพิ่ม/ลดชั่วโมงและนาที
 *
 * - เวลาตามนาฬิกาเครื่อง (ผู้เรียกแปลงเป็นเวลาไทยตอนส่ง server ด้วย toBangkokIso)
 * - นาทีขยับทีละ 5 · ชั่วโมงวน 0–23 (ไม่พาวันเปลี่ยน — เปลี่ยนวันด้วยชิปวัน)
 * - ตรวจช่วงเวลา (ตอนนี้ถึง 60 วันข้างหน้า) ให้ผู้เรียกเป็นคนทำ แล้วส่ง error กลับมาแสดง
 */

import React, { useMemo } from 'react';
import { Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Chip, Icon, type IconName } from '@/components/ui';
import { useTheme, radii, spacing, typography } from '@/theme';
import { formatScheduleLong, isSameDay, thaiWeekdayShort } from './liveHelpers';

const DAY_COUNT = 30;
const MINUTE_STEP = 5;

const pad2 = (n: number): string => (n < 10 ? `0${n}` : String(n));

export interface ScheduleChooserProps {
  value: Date;
  onChange: (next: Date) => void;
  error?: string | null;
  disabled?: boolean;
}

export const ScheduleChooser: React.FC<ScheduleChooserProps> = ({ value, onChange, error, disabled = false }) => {
  const { colors } = useTheme();

  // วันให้เลือก: วันนี้ + 29 วันถัดไป (ข้ามเที่ยงคืนแล้วรายการเลื่อนเองในการวาดรอบถัดไป)
  const now = new Date();
  const todayStamp = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
  const days = useMemo(() => {
    const base = new Date(todayStamp);
    return Array.from({ length: DAY_COUNT }, (_, i) => new Date(base.getFullYear(), base.getMonth(), base.getDate() + i));
  }, [todayStamp]);

  const pickDay = (day: Date) => {
    onChange(new Date(day.getFullYear(), day.getMonth(), day.getDate(), value.getHours(), value.getMinutes(), 0, 0));
  };

  const shiftHour = (delta: number) => {
    const next = new Date(value);
    next.setHours((value.getHours() + delta + 24) % 24, value.getMinutes(), 0, 0);
    onChange(next);
  };

  const shiftMinute = (delta: number) => {
    const rounded = Math.round(value.getMinutes() / MINUTE_STEP) * MINUTE_STEP;
    const minute = (((rounded + delta * MINUTE_STEP) % 60) + 60) % 60;
    const next = new Date(value);
    next.setHours(value.getHours(), minute, 0, 0);
    onChange(next);
  };

  const dayLabel = (day: Date, index: number): string =>
    index === 0 ? 'วันนี้' : index === 1 ? 'พรุ่งนี้' : `${thaiWeekdayShort(day)} ${day.getDate()}`;

  return (
    <View style={disabled ? styles.disabled : undefined} pointerEvents={disabled ? 'none' : 'auto'}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.days}>
        {days.map((day, i) => (
          <Chip
            key={day.toDateString()}
            label={dayLabel(day, i)}
            selected={isSameDay(day, value)}
            onPress={() => pickDay(day)}
            accessibilityLabel={`เลือกวัน ${dayLabel(day, i)}`}
          />
        ))}
      </ScrollView>

      <View style={styles.timeRow}>
        <Stepper
          label="ชั่วโมง"
          value={pad2(value.getHours())}
          onMinus={() => shiftHour(-1)}
          onPlus={() => shiftHour(1)}
        />
        <Text style={[typography.h1, { color: colors.textStrong }]}>:</Text>
        <Stepper
          label="นาที"
          value={pad2(value.getMinutes())}
          onMinus={() => shiftMinute(-1)}
          onPlus={() => shiftMinute(1)}
        />
      </View>

      <View style={[styles.summary, { backgroundColor: colors.inset }]}>
        <Icon name="calendar" size={16} color={colors.textMuted} />
        <Text style={[typography.bodySm, styles.flex, { color: colors.textStrong }]}>{formatScheduleLong(value)}</Text>
      </View>
      {!!error && (
        <Text style={[typography.caption, styles.error, { color: colors.danger }]} accessibilityRole="alert">
          {error}
        </Text>
      )}
    </View>
  );
};

const StepButton: React.FC<{ icon: IconName; label: string; onPress: () => void }> = ({ icon, label, onPress }) => {
  const { colors } = useTheme();
  return (
    <Pressable
      onPress={onPress}
      accessibilityRole="button"
      accessibilityLabel={label}
      hitSlop={6}
      style={({ pressed }) => [styles.stepBtn, { backgroundColor: colors.inset, borderColor: colors.border, opacity: pressed ? 0.6 : 1 }]}
    >
      <Icon name={icon} size={18} color={colors.textStrong} />
    </Pressable>
  );
};

const Stepper: React.FC<{ label: string; value: string; onMinus: () => void; onPlus: () => void }> = ({
  label,
  value,
  onMinus,
  onPlus,
}) => {
  const { colors } = useTheme();
  return (
    <View style={styles.stepper}>
      <Text style={[typography.caption, { color: colors.textMuted }]}>{label}</Text>
      <View style={styles.stepRow}>
        <StepButton icon="minus" label={`ลด${label}`} onPress={onMinus} />
        <Text
          style={[typography.h1, styles.stepValue, { color: colors.textStrong }]}
          accessibilityLabel={`${label} ${value}`}
          accessibilityLiveRegion="polite"
        >
          {value}
        </Text>
        <StepButton icon="plus" label={`เพิ่ม${label}`} onPress={onPlus} />
      </View>
    </View>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  disabled: {
    opacity: 0.5,
  },
  days: {
    gap: spacing.sm,
    paddingVertical: spacing.xs,
  },
  timeRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    justifyContent: 'center',
    gap: spacing.md,
    marginTop: spacing.md,
  },
  stepper: {
    alignItems: 'center',
    gap: spacing.xs,
  },
  stepRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  stepBtn: {
    width: 44,
    height: 44,
    borderRadius: radii.md,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepValue: {
    minWidth: 44,
    textAlign: 'center',
    fontVariant: ['tabular-nums'],
  },
  summary: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
  },
  error: {
    marginTop: spacing.xs,
  },
});
