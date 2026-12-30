/**
 * 📞 ปุ่ม "โทรหาร้าน" (โทรสอบถามผ่านแอป ไม่ใช้เบอร์โทร) — หน้าร้าน/หน้าสินค้า ทั้งตลาดไทยพร้อมและร้าน e-commerce
 *
 * - เซิร์ฟเวอร์ตัดสินว่าโทรได้ไหม (ร้านเปิด + มีเครื่องรับสาย) ปุ่มแค่แสดงผลและเหตุผล
 * - ร้านที่ไม่มีการโทร / เซิร์ฟเวอร์รุ่นเก่า / แอป build ที่ไม่มีเครื่องโทร = ไม่แสดงอะไรเลย
 */

import React, { useCallback, useMemo, useState } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, tapHaptic } from '@/components/ui';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { getShopCallStatus, type ShopCallStatus, type ShopCallType } from '@/services/api/orderChatApi';
import { useAuthStore } from '@/stores/authStore';
import { spacing, typography, useTheme } from '@/theme';
import { canUseCallEngine } from './OrderChatEngine';
import { rememberCallPress } from './shopCallIntent';

interface Props {
  type: ShopCallType;
  shopId: number;
  /** ค่าเปลี่ยน (เช่น ร้านเพิ่งเปิด) = ถามเซิร์ฟเวอร์ใหม่ */
  refreshKey?: unknown;
  style?: StyleProp<ViewStyle>;
}

export const ShopCallButton = ({ type, shopId, refreshKey, style }: Props) => {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const supported = useMemo(() => canUseCallEngine(), []);
  const [status, setStatus] = useState<ShopCallStatus | null>(null);

  useFocusEffect(
    useCallback(() => {
      if (!supported || !isAuthenticated || !shopId) return undefined;
      let alive = true;
      getShopCallStatus(type, shopId).then((res) => {
        if (alive) setStatus(res.success ? res.data : null);
      });
      return () => {
        alive = false;
      };
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [supported, isAuthenticated, type, shopId, refreshKey])
  );

  if (!supported || !shopId) return null;
  // ผู้เยี่ยมชม: เห็นปุ่ม แต่ต้องล็อกอินก่อน (กันโทรก่อกวน)
  if (isAuthenticated && !status?.available) return null;

  const open = () => {
    tapHaptic();
    if (!isAuthenticated) {
      router.push('/login');
      return;
    }
    rememberCallPress(type, shopId);
    router.push(`/shop-call/${type}/${shopId}` as never);
  };

  const blocked = isAuthenticated && !status?.can_call;

  return (
    <TourTarget id="shop-call.button">
      <View style={[styles.box, style]}>
        <Button3D
          title={isAuthenticated ? 'โทรหาร้าน' : 'เข้าสู่ระบบเพื่อโทรหาร้าน'}
          icon="phone"
          size="sm"
          variant="success"
          disabled={blocked}
          onPress={open}
          accessibilityHint="โทรผ่านแอป ไม่เสียค่าโทร ไม่เห็นเบอร์ของกัน"
        />
        {blocked && !!status?.reason && <Text style={[typography.caption, { color: colors.textMuted }]}>{status.reason}</Text>}
      </View>
    </TourTarget>
  );
};

const styles = StyleSheet.create({
  box: { gap: spacing.xs, alignItems: 'flex-start' },
});
