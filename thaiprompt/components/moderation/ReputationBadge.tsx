/**
 * ReputationBadge — ป้ายคะแนนความน่าไว้ใจ (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * - good = เขียว · watch = ส้ม · risk = แดง
 * - detail = แสดง "โดนเรื่องอะไร กี่ครั้ง" ใต้ป้าย (ไม่เปิดเผยผู้รายงาน)
 */

import React from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Pill } from '@/components/ui';
import { Text } from '@/components/ui/Text';
import { useTheme, spacing, radii, typography, type Tone } from '@/theme';
import type { Reputation } from '@/services/api/moderationApi';

export interface ReputationBadgeProps {
  reputation: Reputation | null | undefined;
  detail?: boolean;
  style?: StyleProp<ViewStyle>;
}

const toneFor = (level: Reputation['level']): Tone => (level === 'risk' ? 'danger' : level === 'watch' ? 'warning' : 'success');

export const ReputationBadge: React.FC<ReputationBadgeProps> = ({ reputation, detail = false, style }) => {
  const { colors } = useTheme();
  if (!reputation) return null;

  const categories = Object.entries(reputation.by_category);

  return (
    <View style={[styles.wrap, style]} accessibilityLabel={`คะแนนความน่าไว้ใจ ${reputation.score} จาก 100 ${reputation.label_th}`}>
      <Pill tone={toneFor(reputation.level)} label={`${reputation.score} · ${reputation.label_th}`} />
      {detail &&
        (categories.length === 0 ? (
          <Text style={[typography.caption, { color: colors.textMuted }]}>ยังไม่มีรายงาน</Text>
        ) : (
          <View style={styles.cats}>
            {categories.map(([label, count]) => (
              <View key={label} style={[styles.cat, { backgroundColor: colors.inset }]}>
                <Text style={[typography.micro, { color: colors.text }]}>
                  {label} × {count}
                </Text>
              </View>
            ))}
          </View>
        ))}
    </View>
  );
};

const styles = StyleSheet.create({
  wrap: { gap: spacing.xs, alignItems: 'flex-start' },
  cats: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs },
  cat: { paddingHorizontal: spacing.sm, paddingVertical: spacing.xxs, borderRadius: radii.xs },
});

export default ReputationBadge;
