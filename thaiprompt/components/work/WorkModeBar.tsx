/**
 * WorkModeBar — แถบในหน้างาน (ไรเดอร์/ร้าน): เปิดแอปครั้งหน้ามาหน้านี้เลยไหม + ทางกลับหน้าลูกค้า (2026-12-25)
 *
 * แสดงหน้านี้ = เป็นไรเดอร์/มีร้านจริงแล้ว → จำโหมดไว้ให้เอง (ผู้ใช้ปิดได้ และแอปจะไม่เปิดกลับให้เอง)
 */

import React, { useEffect } from 'react';
import { StyleSheet, Switch, View, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, selectionHaptic } from '@/components/ui';
import { useAuthStore } from '@/stores/authStore';
import { useWorkMode } from '@/stores/workModeStore';
import { useTheme, radii, spacing, typography } from '@/theme';

export interface WorkModeBarProps {
  mode: 'rider' | 'shop';
  style?: StyleProp<ViewStyle>;
}

export const WorkModeBar: React.FC<WorkModeBarProps> = ({ mode, style }) => {
  const { colors } = useTheme();
  const userId = useAuthStore((s) => s.user?.id);
  const isMine = useWorkMode((s) => s.userId === String(userId));
  const current = useWorkMode((s) => s.mode);
  const choose = useWorkMode((s) => s.choose);

  useEffect(() => {
    if (userId) useWorkMode.getState().visited(userId, mode).catch(() => {});
  }, [userId, mode]);

  if (!userId || !isMine) return null;
  const on = current === mode;

  return (
    <View style={[styles.bar, { backgroundColor: colors.card, borderColor: colors.border }, style]}>
      <View style={styles.row}>
        <View style={styles.flex}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>เปิดแอปมาหน้างานเลย</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            {on
              ? mode === 'rider'
                ? 'เปิดแอปครั้งหน้าเจองานไรเดอร์ก่อน'
                : 'เปิดแอปครั้งหน้าเจอกระดานออเดอร์ก่อน'
              : 'ตอนนี้เปิดแอปมาไม่ได้มาหน้านี้ก่อน'}
          </Text>
        </View>
        <Switch
          value={on}
          onValueChange={(next) => {
            selectionHaptic();
            choose(userId, next ? mode : 'customer');
          }}
          trackColor={{ false: colors.border, true: colors.gold }}
          thumbColor="#FFFFFF"
          accessibilityLabel="เปิดแอปมาหน้างานเลย"
        />
      </View>
      <Button3D
        title="ไปหน้าลูกค้า"
        icon="house"
        variant="ghost"
        size="sm"
        onPress={() => router.navigate('/(tabs)' as never)}
        style={styles.home}
      />
    </View>
  );
};

const styles = StyleSheet.create({
  bar: { borderWidth: 1, borderRadius: radii.lg, padding: spacing.lg },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  home: { alignSelf: 'flex-start', marginTop: spacing.sm },
});

export default WorkModeBar;
