/**
 * WorkModeBar — ท้ายหน้างาน (ไรเดอร์ / ร้าน / ช่าง) สำหรับคนที่ใช้โหมดอื่นเป็นหลัก: แตะครั้งเดียวเปลี่ยนมาใช้โหมดนี้
 *
 * แสดงหน้านี้ = ใช้งานโหมดนี้ได้จริงแล้ว → แจ้ง visited ให้แถบเมนูของโหมดแสดงได้
 * ใช้โหมดนี้อยู่แล้ว = ไม่แสดงอะไร (เปลี่ยนโหมดได้จากปุ่ม "โหมด" ที่แถบล่าง)
 */

import React, { useEffect } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, resultHaptic } from '@/components/ui';
import { useAuthStore } from '@/stores/authStore';
import { useWorkMode, type WorkMode } from '@/stores/workModeStore';
import { useTheme, radii, spacing, typography } from '@/theme';
import { modeInfo } from './modes';

export interface WorkModeBarProps {
  mode: Exclude<WorkMode, 'customer'>;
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

  if (!userId || !isMine || current === mode) return null;
  const { label } = modeInfo(mode);

  return (
    <View style={[styles.bar, { backgroundColor: colors.card, borderColor: colors.border }, style]}>
      <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ใช้งานหน้านี้บ่อยไหม</Text>
      <Text style={[typography.caption, { color: colors.textMuted }]}>
        ใช้โหมด{label}เป็นหลัก แล้วเปิดแอปครั้งหน้าจะเจอหน้างานก่อน พร้อมเมนูงานที่แถบล่าง
      </Text>
      <Button3D
        title={`ใช้โหมด${label}`}
        icon={modeInfo(mode).icon}
        variant="secondary"
        size="sm"
        onPress={() => {
          choose(userId, mode);
          resultHaptic('success');
        }}
        style={styles.button}
      />
    </View>
  );
};

const styles = StyleSheet.create({
  bar: { borderWidth: 1, borderRadius: radii.lg, padding: spacing.lg },
  button: { alignSelf: 'flex-start', marginTop: spacing.md },
});

export default WorkModeBar;
