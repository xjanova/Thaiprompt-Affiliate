/**
 * BackToWorkCard — ใช้โหมดทำงานอยู่แต่แวะมาหน้าซื้อของ: แตะเดียวกลับหน้างาน (โหมดซื้อของ = ไม่แสดง)
 */

import React from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Image } from 'expo-image';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon } from '@/components/ui';
import { useAuthStore } from '@/stores/authStore';
import { useWorkMode } from '@/stores/workModeStore';
import { useTheme, spacing, typography } from '@/theme';
import { modeInfo } from './modes';

export const BackToWorkCard: React.FC<{ style?: StyleProp<ViewStyle> }> = ({ style }) => {
  const { colors } = useTheme();
  const userId = useAuthStore((s) => (s.isAuthenticated ? s.user?.id : undefined));
  const mode = useWorkMode((s) => (userId && s.userId === String(userId) ? s.mode : 'customer'));
  if (mode === 'customer') return null;
  const info = modeInfo(mode);

  return (
    <Card3D
      onPress={() => router.push(info.home as never)}
      padding={spacing.md}
      style={style}
      accessibilityLabel={`กลับหน้างาน โหมด${info.label}`}
    >
      <View style={styles.row}>
        <Image source={info.art} style={styles.art} contentFit="contain" accessible={false} />
        <View style={styles.flex}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>กลับหน้างาน</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>คุณใช้โหมด{info.label}อยู่</Text>
        </View>
        <Icon name="caret-right" size={18} color={colors.goldDeep} weight="bold" />
      </View>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  art: { width: 44, height: 44 },
});

export default BackToWorkCard;
