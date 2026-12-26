/**
 * ชิ้นส่วนของ "เรื่องที่แอดมินตรวจ" (ออเดอร์ที่จ่ายแล้วแต่ร้านยกเลิกหรือไม่กดรับ)
 *
 * - OrderCasesEntry  แถวเข้าหน้ารวมในหน้าร้าน + จำนวนเรื่องที่รอเหตุผล (server รุ่นเก่า = ไม่แสดง)
 * - OrderCaseLink    ลิงก์สั้นในออเดอร์ที่มีเรื่อง
 */

import React, { useRef } from 'react';
import { Pressable, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon } from '@/components/ui';
import { IconTile } from '@/components/shop';
import { useTheme, radii, spacing, toneColors, typography } from '@/theme';
import { orderCaseTone, orderCasesPath, type OrderCase } from '@/services/api/orderCasesApi';
import { useNeedsReasonCount } from './useOrderCases';

const TAP_GUARD_MS = 800;

/** เปิดหน้า — กันแตะรัวจนเปิดซ้อนสองชั้น */
const useOpenOnce = (): ((path: string) => void) => {
  const lastRef = useRef(0);
  return (path) => {
    const now = Date.now();
    if (now - lastRef.current < TAP_GUARD_MS) return;
    lastRef.current = now;
    router.push(path as never);
  };
};

export const OrderCasesEntry: React.FC<{ style?: StyleProp<ViewStyle> }> = ({ style }) => {
  const { colors } = useTheme();
  const count = useNeedsReasonCount();
  const open = useOpenOnce();
  if (count === null) return null;

  const waiting = count > 0;
  const caption = waiting ? `รอเหตุผลจากร้าน ${count} เรื่อง` : 'ออเดอร์ที่ร้านยกเลิกหรือไม่กดรับ และผลพิจารณา';

  return (
    <Card3D
      onPress={() => open(orderCasesPath())}
      padding={spacing.md}
      shadow="sm"
      style={style}
      accessibilityLabel={`เรื่องที่แอดมินตรวจ ${caption}`}
    >
      <View style={styles.row}>
        <IconTile icon="clipboard-text" tone={waiting ? 'warning' : 'navy'} />
        <View style={styles.flex}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>เรื่องที่แอดมินตรวจ</Text>
          <Text style={[typography.caption, { color: waiting ? colors.warning : colors.textMuted }]}>{caption}</Text>
        </View>
        {waiting && (
          <View style={[styles.badge, { backgroundColor: colors.danger }]}>
            <Text style={[typography.micro, { color: colors.textOnAccent }]}>{count > 99 ? '99+' : count}</Text>
          </View>
        )}
        <Icon name="caret-right" size={18} color={colors.textFaint} />
      </View>
    </Card3D>
  );
};

export const OrderCaseLink: React.FC<{ item: OrderCase | null | undefined; style?: StyleProp<ViewStyle> }> = ({
  item,
  style,
}) => {
  const { colors } = useTheme();
  const open = useOpenOnce();
  if (!item) return null;

  const t = toneColors(item.can_give_reason ? 'warning' : orderCaseTone(item.status), colors);
  const text = item.can_give_reason ? 'แอดมินรอเหตุผลจากร้าน แตะเพื่อชี้แจง' : `เรื่องที่แอดมินตรวจ: ${item.status_label}`;

  return (
    <Pressable
      onPress={() => open(orderCasesPath(item))}
      accessibilityRole="button"
      accessibilityLabel={text}
      style={({ pressed }) => [
        styles.link,
        { backgroundColor: t.bg, borderColor: t.border, opacity: pressed ? 0.8 : 1 },
        style,
      ]}
    >
      <Icon name="clipboard-text" size={18} color={t.fg} weight="fill" />
      <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{text}</Text>
      <Icon name="caret-right" size={16} color={t.fg} weight="bold" />
    </Pressable>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 44,
  },
  badge: {
    minWidth: 24,
    height: 24,
    borderRadius: 12,
    paddingHorizontal: 6,
    alignItems: 'center',
    justifyContent: 'center',
  },
  link: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 48,
    borderRadius: radii.lg,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
});
