/**
 * จุดรับของที่ร้าน — ชื่อร้าน · ที่อยู่ · โทร · ปุ่มเปิดแผนที่
 * ใช้ในหน้าชำระเงิน (เลือก "รับที่ร้าน") และการ์ดรับที่ร้านในหน้าคำสั่งซื้อ
 * วางไว้ใน Card3D ของหน้าที่เรียก (คอมโพเนนต์นี้ไม่มีกรอบเอง)
 */

import React from 'react';
import { Alert, Linking, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D } from '@/components/ui';
import { IconTile } from '@/components/shop/ShopKit';
import type { StorePickupPoint } from '@/services/api/shopApi';
import { pickupMapUrl } from '@/utils/storePickup';
import { useTheme, spacing, typography } from '@/theme';

interface PickupPointBlockProps {
  point: StorePickupPoint | null;
  /** ชื่อร้านสำรอง เมื่อ server ยังไม่ส่งจุดรับของ */
  fallbackName?: string;
}

const openUrl = async (url: string, failTitle: string, failText: string) => {
  try {
    await Linking.openURL(url);
  } catch {
    Alert.alert(failTitle, failText);
  }
};

export const PickupPointBlock: React.FC<PickupPointBlockProps> = ({ point, fallbackName }) => {
  const { colors } = useTheme();
  const mapUrl = pickupMapUrl(point);
  const name = point?.store_name || fallbackName || 'ร้านค้า';
  const phone = point?.phone ? point.phone.replace(/[^\d+]/g, '') : '';

  return (
    <View>
      <View style={styles.row}>
        <IconTile icon="storefront" tone="gold" weight="fill" />
        <View style={styles.flex}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{name}</Text>
          <Text style={[typography.bodySm, styles.gapTopXs, { color: colors.text }]}>
            {point?.address || 'ร้านยังไม่ได้ใส่ที่อยู่จุดรับของ ทักแชทถามร้านได้เลย'}
          </Text>
          {!!point?.phone && (
            <Text style={[typography.caption, styles.gapTopXs, { color: colors.textMuted }]}>โทร {point.phone}</Text>
          )}
        </View>
      </View>
      {(!!mapUrl || !!phone) && (
        <View style={styles.actions}>
          {!!mapUrl && (
            <Button3D
              title="เปิดแผนที่"
              icon="map-trifold"
              size="sm"
              variant="secondary"
              onPress={() => openUrl(mapUrl, 'เปิดแผนที่ไม่ได้', 'ติดตั้งหรือเปิดใช้ Google Maps แล้วลองใหม่นะ')}
              accessibilityLabel={`เปิดแผนที่ไป ${name}`}
            />
          )}
          {!!phone && (
            <Button3D
              title="โทรหาร้าน"
              icon="phone"
              size="sm"
              variant="ghost"
              onPress={() => openUrl(`tel:${phone}`, 'โทรไม่ได้', 'เครื่องนี้โทรออกไม่ได้')}
            />
          )}
        </View>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: spacing.md },
  flex: { flex: 1 },
  gapTopXs: { marginTop: 2 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.md },
});

export default PickupPointBlock;
