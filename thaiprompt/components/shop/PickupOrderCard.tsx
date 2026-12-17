/**
 * การ์ด "รับที่ร้าน" ในหน้าคำสั่งซื้อของผู้ซื้อ
 *   - จุดรับของ (ชื่อร้าน · ที่อยู่ · เปิดแผนที่)
 *   - สถานะ: รอชำระ → ร้านกำลังเตรียม → พร้อมให้รับ → รับแล้ว
 *   - มีรหัสจาก server (จ่ายแล้ว) → QR ตัวใหญ่ + รหัส 6 หลักให้อ่านให้ร้านฟัง
 * QR พิมพ์สีเข้มบนพื้นขาวเสมอ (โหมดมืดก็สแกนติด)
 */

import React from 'react';
import { StyleSheet, View, useWindowDimensions } from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { Text } from '@/components/ui/Text';
import { Card3D, Pill } from '@/components/ui';
import { IconTile, NoticeBanner } from '@/components/shop/ShopKit';
import { PickupPointBlock } from '@/components/shop/PickupPointBlock';
import type { OrderPickup } from '@/services/api/shopApi';
import { formatThaiDateTime } from '@/components/shop/helpers';
import { useTheme, LIGHT_THEME, spacing, typography } from '@/theme';

const TP_MARK = require('@/assets/images/brand/tp-mark.webp');

interface PickupOrderCardProps {
  pickup: OrderPickup;
  storeName?: string | null;
  style?: object;
}

const toneOf = (status: string): 'success' | 'gold' | 'warning' | 'danger' | 'neutral' => {
  switch (status) {
    case 'ready':
      return 'gold';
    case 'picked_up':
      return 'success';
    case 'awaiting_payment':
      return 'warning';
    case 'cancelled':
      return 'danger';
    default:
      return 'neutral';
  }
};

export const PickupOrderCard: React.FC<PickupOrderCardProps> = ({ pickup, storeName, style }) => {
  const { colors } = useTheme();
  const { width } = useWindowDimensions();
  const qrSize = Math.min(260, Math.max(180, width - 2 * spacing.xl - 64));
  const showCode = !!pickup.code && pickup.status !== 'picked_up' && pickup.status !== 'cancelled';

  const hint =
    pickup.status === 'awaiting_payment'
      ? 'ชำระเงินแล้วร้านจะเริ่มเตรียมของ แล้วรหัสรับของจะขึ้นที่นี่'
      : pickup.status === 'preparing'
        ? 'ร้านกำลังเตรียมของ จะมีแจ้งเตือนเมื่อพร้อมให้รับ'
        : pickup.status === 'ready'
          ? 'ไปที่ร้านได้เลย ให้ร้านสแกน QR นี้ หรืออ่านรหัส 6 หลักให้ร้านฟัง'
          : pickup.status === 'picked_up'
            ? `รับของแล้ว${pickup.picked_up_at ? ` เมื่อ ${formatThaiDateTime(pickup.picked_up_at)}` : ''}`
            : null;

  return (
    <Card3D gradientBorder={pickup.status === 'ready'} padding={spacing.lg} radius={20} style={style}>
      <View style={styles.head}>
        <IconTile icon="storefront" tone="gold" weight="fill" />
        <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>รับที่ร้าน</Text>
        <Pill label={pickup.status_label} tone={toneOf(pickup.status)} />
      </View>
      {!!hint && <Text style={[typography.bodySm, styles.gapTop, { color: colors.textMuted }]}>{hint}</Text>}
      {pickup.status === 'ready' && !!pickup.ready_at && (
        <Text style={[typography.caption, styles.gapTopXs, { color: colors.textFaint }]}>
          พร้อมตั้งแต่ {formatThaiDateTime(pickup.ready_at)}
        </Text>
      )}

      {showCode && (
        <View style={styles.codeWrap}>
          {!!pickup.qr_payload && (
            <View
              style={[styles.qrBox, { backgroundColor: LIGHT_THEME.colors.card }]}
              accessible
              accessibilityLabel="QR รับของ ให้ร้านสแกน"
            >
              <QRCode
                value={pickup.qr_payload}
                size={qrSize}
                color={LIGHT_THEME.colors.navyFill}
                backgroundColor={LIGHT_THEME.colors.card}
                ecl="H"
                logo={TP_MARK}
                logoSize={Math.round(qrSize * 0.2)}
              />
            </View>
          )}
          <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>รหัสรับของ</Text>
          <Text
            selectable
            style={[styles.code, { color: colors.textStrong }]}
            accessibilityLabel={`รหัสรับของ ${pickup.code!.split('').join(' ')}`}
          >
            {pickup.code!.slice(0, 3)} {pickup.code!.slice(3)}
          </Text>
          <NoticeBanner
            tone="warning"
            icon="lock-key"
            text="แสดงรหัสนี้เฉพาะตอนอยู่ที่ร้าน อย่าส่งให้คนอื่น ร้านใช้รหัสนี้ยืนยันว่าคุณรับของแล้ว"
            style={styles.gapTop}
          />
        </View>
      )}

      <View style={[styles.point, { borderTopColor: colors.divider }]}>
        <PickupPointBlock point={pickup.point} fallbackName={storeName ?? undefined} />
      </View>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  gapTop: { marginTop: spacing.md },
  gapTopXs: { marginTop: 2 },
  codeWrap: { alignItems: 'center', marginTop: spacing.lg },
  qrBox: { padding: 12, borderRadius: 20 },
  code: { fontSize: 40, lineHeight: 48, fontWeight: '800', letterSpacing: 6, fontVariant: ['tabular-nums'] },
  point: { marginTop: spacing.lg, paddingTop: spacing.lg, borderTopWidth: 1 },
});

export default PickupOrderCard;
