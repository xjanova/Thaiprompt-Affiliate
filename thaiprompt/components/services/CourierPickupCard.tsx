/**
 * 📦 การ์ด "รับของที่ร้าน" ในหน้างานของคนส่ง (ส่งของด่วน 2026-12-30)
 * รับงานแล้ว server ส่งรหัสรับของมาให้ → ยื่น QR หรืออ่านรหัสให้ร้านก่อนรับของ · รับของแล้วรหัสหาย
 */
import React from 'react';
import { StyleSheet, View } from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon } from '@/components/ui';
import type { CourierOrder } from '@/utils/expressDelivery';
import { useTheme, LIGHT_THEME, spacing, typography } from '@/theme';

export const CourierPickupCard: React.FC<{ order: CourierOrder; style?: object }> = ({ order, style }) => {
  const { colors } = useTheme();
  return (
    <Card3D gradientBorder={!!order.code} padding={spacing.lg} style={style}>
      <View style={styles.head}>
        <Icon name="storefront" size={24} color={colors.goldDeep} weight="fill" />
        <View style={styles.flex}>
          <Text style={[typography.h3, { color: colors.textStrong }]}>รับของที่ {order.store_name}</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            คำสั่งซื้อ {order.order_number} · {order.items_count} ชิ้น
          </Text>
        </View>
      </View>
      {order.code ? (
        <View style={styles.codeWrap}>
          {!!order.qr_payload && (
            <View style={[styles.qrBox, { backgroundColor: LIGHT_THEME.colors.card }]} accessible accessibilityLabel="QR รับของ ให้ร้านสแกน">
              <QRCode value={order.qr_payload} size={170} color={LIGHT_THEME.colors.navyFill} backgroundColor={LIGHT_THEME.colors.card} />
            </View>
          )}
          <Text selectable style={[styles.code, { color: colors.textStrong }]} accessibilityLabel={`รหัสรับของ ${order.code.split('').join(' ')}`}>
            {order.code.slice(0, 3)} {order.code.slice(3)}
          </Text>
          <Text style={[typography.bodySm, styles.center, { color: colors.textMuted }]}>
            ตกลงค่าวิ่งกับผู้ซื้อก่อน แล้วให้ร้านสแกนตอนรับของ
          </Text>
        </View>
      ) : (
        order.handed_over && (
          <Text style={[typography.bodySm, styles.gap, { color: colors.success }]}>รับของจากร้านแล้ว ไปส่งให้ผู้ซื้อได้เลย</Text>
        )
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  gap: { marginTop: spacing.md },
  center: { textAlign: 'center' },
  codeWrap: { alignItems: 'center', marginTop: spacing.md },
  qrBox: { padding: 12, borderRadius: 20 },
  code: { fontSize: 36, lineHeight: 44, fontWeight: '800', letterSpacing: 6, fontVariant: ['tabular-nums'], marginTop: spacing.sm },
});

export default CourierPickupCard;
