/**
 * ShopStatusCard — การ์ดเตือนเมื่อลูกค้ายังมองไม่เห็นร้านตลาดไทยพร้อม พร้อมปุ่มขั้นต่อไป (ขายได้ตามปกติ = ไม่แสดง)
 */

import React from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D } from '@/components/ui';
import { spacing, typography, useTheme } from '@/theme';
import { IconTile } from './MerchantUi';
import { SHOP_KYC_PATH, shopStatusInfo, type ShopStatusSource } from './shopStatus';

export const ShopStatusCard: React.FC<{ shop: ShopStatusSource; style?: StyleProp<ViewStyle> }> = ({ shop, style }) => {
  const { colors } = useTheme();
  const info = shopStatusInfo(shop);
  if (!info) return null;
  return (
    <Card3D padding={spacing.md} shadow="sm" style={style}>
      <View style={styles.row}>
        <IconTile icon={info.action === 'kyc' ? 'identification-card' : info.action === 'none' ? 'hourglass' : 'eye-slash'} tone="warning" />
        <View style={styles.flex}>
          <Text style={[typography.bodyStrong, { color: colors.warning }]}>{info.title}</Text>
          <Text style={[typography.bodySm, { color: colors.text }]}>{info.message}</Text>
        </View>
      </View>
      {info.action === 'kyc' && (
        <Button3D
          title="ยืนยันตัวตน"
          icon="identification-card"
          size="md"
          variant="primary"
          fullWidth
          onPress={() => router.push(SHOP_KYC_PATH as never)}
          style={styles.cta}
        />
      )}
      {info.action === 'support' && (
        <Button3D
          title="ติดต่อทีมงาน"
          icon="headset"
          size="sm"
          variant="secondary"
          onPress={() => router.push('/support')}
          style={styles.cta}
        />
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
  },
  flex: {
    flex: 1,
    gap: 2,
  },
  cta: {
    marginTop: spacing.md,
  },
});
