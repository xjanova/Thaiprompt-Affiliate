/**
 * BoardEntryCard — ทางเข้ากระดานออเดอร์รวม วางบนสุดของหน้าร้านทั้งสองแบบ (2026-12-25)
 */

import React from 'react';
import { Pressable, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Icon } from '@/components/ui';
import { useTheme, radii, spacing, typography } from '@/theme';

export const BoardEntryCard: React.FC<{ style?: StyleProp<ViewStyle> }> = ({ style }) => {
  const { colors } = useTheme();
  return (
    <Pressable
      onPress={() => router.push('/merchant/board' as never)}
      accessibilityRole="button"
      accessibilityLabel="เปิดกระดานออเดอร์ ทุกร้านในจอเดียว"
      style={({ pressed }) => [
        styles.card,
        { backgroundColor: colors.goldSoft, borderColor: colors.gold, opacity: pressed ? 0.85 : 1 },
        style,
      ]}
    >
      <Icon name="squares-four" size={26} color={colors.goldDeep} weight="fill" />
      <View style={styles.flex}>
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>กระดานออเดอร์</Text>
        <Text style={[typography.caption, { color: colors.textMuted }]}>ใหม่ ทำอยู่ พร้อม ทุกร้านในจอเดียว</Text>
      </View>
      <Icon name="caret-right" size={18} color={colors.goldDeep} />
    </Pressable>
  );
};

const styles = StyleSheet.create({
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 64,
    paddingHorizontal: spacing.lg,
    paddingVertical: spacing.md,
    borderRadius: radii.lg,
    borderWidth: 1.5,
  },
  flex: { flex: 1 },
});

export default BoardEntryCard;
