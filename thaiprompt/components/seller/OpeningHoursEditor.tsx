/**
 * OpeningHoursEditor — ตั้งเวลาเปิด-ปิดร้านรายวัน (ใช้ร่วมกัน: ตั้งค่าร้าน e-commerce + ตั้งค่าร้านอาหาร)
 *
 * - สวิตช์ "กำหนดเวลาเปิด-ปิด": ปิด = ไม่จำกัดเวลา (หน้าที่เรียกส่ง opening_hours: null)
 * - แต่ละวันเปิด/ปิดได้ · พิมพ์ตัวเลข 4 หลัก แอปเติม ":" ให้ · ปิดน้อยกว่าเปิด = ปิดหลังเที่ยงคืน
 * - ปุ่ม "ใช้เวลาเดียวกันทุกวัน" คัดลอกเวลาของวันแรกที่เปิด
 * - ตัวคอมโพเนนต์ไม่เก็บค่าเอง: ตรวจ/บันทึกที่หน้าที่เรียก (openingHoursError + hoursForSave)
 */

import React from 'react';
import { Alert, StyleSheet, Switch, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D } from '@/components/ui';
import { Field } from '@/components/shop';
import { STORE_DAYS, type StoreDayKey, type StoreWeekHours } from '@/services/api/sellerStoreApi';
import { applySameHoursToAll, crossesMidnight, firstOpenDay, formatTimeInput } from '@/utils/storeHours';
import { spacing, typography, useTheme } from '@/theme';
import { ToggleRow } from './SellerKit';

/** ชื่อวันสำหรับข้อความผิดพลาดของ openingHoursError */
export const DAY_LABELS = Object.fromEntries(STORE_DAYS.map((d) => [d.key, d.label])) as Record<StoreDayKey, string>;

export interface OpeningHoursEditorProps {
  enabled: boolean;
  onEnabledChange: (enabled: boolean) => void;
  hours: StoreWeekHours;
  onHoursChange: (hours: StoreWeekHours) => void;
  /** ข้อความผิดพลาดใต้ตาราง */
  error?: string | null;
  /** คำอธิบายใต้สวิตช์เมื่อเปิด / ปิดการกำหนดเวลา */
  enabledText?: string;
  disabledText?: string;
  /** คัดลอกเวลาให้ทุกวันแล้ว (ส่งชื่อวันต้นแบบ) */
  onCopied?: (dayLabel: string) => void;
  disabled?: boolean;
}

export const OpeningHoursEditor: React.FC<OpeningHoursEditorProps> = ({
  enabled,
  onEnabledChange,
  hours,
  onHoursChange,
  error,
  enabledText = 'รับออเดอร์เฉพาะช่วงเวลาที่ตั้งไว้',
  disabledText = 'ปิดอยู่ = รับออเดอร์ตลอด 24 ชม.',
  onCopied,
  disabled = false,
}) => {
  const { colors } = useTheme();

  const setDay = (day: StoreDayKey, change: Partial<StoreWeekHours[StoreDayKey]>) =>
    onHoursChange({ ...hours, [day]: { ...hours[day], ...change } });

  const copyToAll = () => {
    const source = firstOpenDay(hours);
    if (!source) {
      Alert.alert('ยังไม่มีวันที่เปิด', 'เปิดอย่างน้อย 1 วันและกรอกเวลาก่อน แล้วค่อยกดใช้เวลาเดียวกันทุกวัน');
      return;
    }
    onHoursChange(applySameHoursToAll(hours, source));
    onCopied?.(DAY_LABELS[source]);
  };

  return (
    <>
      <ToggleRow
        icon="calendar"
        title="กำหนดเวลาเปิด-ปิด"
        description={enabled ? enabledText : disabledText}
        value={enabled}
        onValueChange={onEnabledChange}
        tone={enabled ? 'gold' : 'neutral'}
        disabled={disabled}
      />
      {enabled && (
        <View style={styles.days}>
          {STORE_DAYS.map(({ key, label }) => {
            const day = hours[key];
            return (
              <View key={key} style={[styles.dayRow, { borderTopColor: colors.divider }]}>
                <View style={styles.dayHead}>
                  <Text style={[typography.bodyStrong, styles.flex, { color: day.open ? colors.textStrong : colors.textMuted }]}>{label}</Text>
                  <Switch
                    value={day.open}
                    onValueChange={(v) => setDay(key, { open: v })}
                    disabled={disabled}
                    trackColor={{ false: colors.border, true: colors.success }}
                    thumbColor={colors.card}
                    accessibilityLabel={`วัน${label} ${day.open ? 'เปิด' : 'ปิด'}`}
                  />
                </View>
                {day.open ? (
                  <View style={styles.dayTimes}>
                    <Field
                      label="เปิด"
                      value={day.from}
                      onChangeText={(v) => setDay(key, { from: formatTimeInput(v) })}
                      editable={!disabled}
                      keyboardType="number-pad"
                      placeholder="09:00"
                      maxLength={5}
                      accessibilityLabel={`วัน${label} เวลาเปิด`}
                      containerStyle={styles.flex}
                    />
                    <Field
                      label={crossesMidnight(day) ? 'ปิด (วันถัดไป)' : 'ปิด'}
                      value={day.to}
                      onChangeText={(v) => setDay(key, { to: formatTimeInput(v) })}
                      editable={!disabled}
                      keyboardType="number-pad"
                      placeholder="18:00"
                      maxLength={5}
                      accessibilityLabel={`วัน${label} เวลาปิด`}
                      containerStyle={styles.flex}
                    />
                  </View>
                ) : (
                  <Text style={[typography.caption, { color: colors.textMuted }]}>ร้านหยุดวันนี้</Text>
                )}
              </View>
            );
          })}
          {!!error && (
            <Text style={[typography.caption, styles.gapXs, { color: colors.danger }]} accessibilityRole="alert">
              {error}
            </Text>
          )}
          <Button3D
            title="ใช้เวลาเดียวกันทุกวัน"
            icon="copy"
            variant="secondary"
            size="sm"
            disabled={disabled}
            onPress={copyToAll}
            style={styles.gapMd}
          />
          <Text style={[typography.micro, styles.gapXs, { color: colors.textMuted }]}>
            ใช้เวลาของวันแรกที่เปิดกับทุกวัน · เวลาปิดน้อยกว่าเวลาเปิด = ปิดหลังเที่ยงคืน
          </Text>
        </View>
      )}
    </>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  days: {
    marginTop: spacing.sm,
  },
  dayRow: {
    borderTopWidth: StyleSheet.hairlineWidth,
    paddingVertical: spacing.sm,
    gap: spacing.xs,
  },
  dayHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  dayTimes: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapMd: {
    marginTop: spacing.md,
  },
});
