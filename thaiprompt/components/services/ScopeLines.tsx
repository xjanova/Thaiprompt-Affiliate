/**
 * ขอบเขตงานที่ผู้รับงานบอกไว้ (ก่อนเรียก + หน้าการจอง) — ไม่ได้บอกอะไร = ไม่แสดง
 */

import React from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { useTheme, spacing, typography } from '@/theme';
import type { ProviderScope } from '@/services/api/serviceBookingApi';

export const ScopeLines: React.FC<{ scope: ProviderScope }> = ({ scope }) => {
  const { colors } = useTheme();
  const lines: Array<[string, string]> = [
    ['รับ', scope.skills.join(' · ')],
    ['ทำได้', scope.does ?? ''],
    ['ไม่รับ', scope.not ?? ''],
  ];
  return (
    <View style={styles.box}>
      {lines
        .filter(([, value]) => value)
        .map(([label, value]) => (
          <Text key={label} style={[typography.bodySm, { color: colors.text }]}>
            <Text style={{ color: colors.textMuted }}>{`${label}: `}</Text>
            {value}
          </Text>
        ))}
    </View>
  );
};

const styles = StyleSheet.create({
  box: { gap: spacing.xs, marginTop: spacing.xs },
});
