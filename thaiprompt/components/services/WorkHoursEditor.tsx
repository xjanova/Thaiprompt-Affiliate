/**
 * ตั้งเวลาทำงาน (ใช้ทั้งใบสมัครและโปรไฟล์ช่าง) — รับทุกเวลา หรือเลือกวันและเวลาเอง
 */

import React from 'react';
import { StyleSheet, Switch, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Chip } from '@/components/ui';
import { FormField } from './ServiceKit';
import { useTheme, spacing, typography } from '@/theme';
import { DAY_NAMES, QUICK_HOURS, applyToOpenDays, dayNote, setDay, typeTime, type WorkHours } from '@/utils/workHours';

interface Props {
  value: WorkHours;
  onChange: (next: WorkHours) => void;
  error?: string | null;
}

export const WorkHoursEditor: React.FC<Props> = ({ value, onChange, error }) => {
  const { colors } = useTheme();
  const track = { false: colors.border, true: colors.gold };
  return (
    <View>
      <View style={styles.chips}>
        <Chip label="รับงานทุกเวลา" selected={value.mode === 'any'} onPress={() => onChange({ ...value, mode: 'any' })} />
        <Chip label="เลือกวันและเวลา" icon="clock" selected={value.mode === 'set'} onPress={() => onChange({ ...value, mode: 'set' })} />
      </View>
      <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>
        {value.mode === 'any'
          ? 'เปิดรับงานอยู่เมื่อไหร่ ระบบส่งงานให้เมื่อนั้น'
          : 'งานด่วนส่งให้เฉพาะช่วงที่ตั้งไว้ งานนัดดูจากเวลานัด ตั้งเวลาเลิกน้อยกว่าเวลาเริ่มได้ถ้าทำข้ามคืน'}
      </Text>

      {value.mode === 'set' && (
        <>
          <View style={[styles.chips, styles.gapTopLg]}>
            {QUICK_HOURS.map((q) => (
              <Chip key={q.label} size="sm" label={q.label} onPress={() => onChange(applyToOpenDays(value, q.start, q.end))} />
            ))}
          </View>
          <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>แตะเพื่อใส่เวลานี้ให้ทุกวันที่เปิดอยู่</Text>
          {value.days.map((d) => {
            const note = dayNote(d);
            return (
              <View key={d.day} style={[styles.day, { borderTopColor: colors.divider }]}>
                <View style={styles.row}>
                  <View style={styles.flex}>
                    <Text style={[typography.bodyStrong, { color: d.on ? colors.textStrong : colors.textMuted }]}>{`วัน${DAY_NAMES[d.day]}`}</Text>
                    {(!d.on || !!note) && <Text style={[typography.caption, { color: colors.textMuted }]}>{d.on ? note : 'หยุด'}</Text>}
                  </View>
                  <Switch value={d.on} onValueChange={(on) => onChange(setDay(value, d.day, { on }))} trackColor={track} thumbColor={colors.card} accessibilityLabel={`ทำงานวัน${DAY_NAMES[d.day]}`} />
                </View>
                {d.on && (
                  <View style={styles.row}>
                    <View style={styles.flex}>
                      <FormField label="เริ่ม" value={d.start} onChangeText={(t) => onChange(setDay(value, d.day, { start: typeTime(t) }))} placeholder="08:00" keyboardType="number-pad" maxLength={5} />
                    </View>
                    <View style={styles.flex}>
                      <FormField label="เลิก" value={d.end} onChangeText={(t) => onChange(setDay(value, d.day, { end: typeTime(t) }))} placeholder="18:00" keyboardType="number-pad" maxLength={5} />
                    </View>
                  </View>
                )}
              </View>
            );
          })}
          <View style={[styles.day, styles.row, { borderTopColor: colors.divider }]}>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รับงานด่วนนอกเวลาด้วย</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>ส่งให้หลังคนที่อยู่ในเวลา และต้องกดรับเองทุกงาน</Text>
            </View>
            <Switch value={value.urgent_anytime} onValueChange={(urgent_anytime) => onChange({ ...value, urgent_anytime })} trackColor={track} thumbColor={colors.card} accessibilityLabel="รับงานด่วนนอกเวลาด้วย" />
          </View>
        </>
      )}
      {!!error && <Text style={[typography.caption, styles.gapTop, { color: colors.danger }]}>{error}</Text>}
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  gapTop: { marginTop: spacing.sm },
  gapTopLg: { marginTop: spacing.lg },
  day: { marginTop: spacing.md, paddingTop: spacing.md, borderTopWidth: StyleSheet.hairlineWidth },
});
