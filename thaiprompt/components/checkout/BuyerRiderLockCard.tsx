/**
 * การ์ด "ไรเดอร์คนโปรด" บนหน้าออเดอร์ของผู้ซื้อ (ร้านค้า + ตลาดไทยพร้อม) — 💛 2026-12-20
 *
 * - ลูกค้าล็อกไรเดอร์ไว้ตอนสั่ง (customer_rider_lock) → ชื่อ + สถานะล็อก (รอร้านเรียก / ส่งงานให้แล้ว / รับงานแล้ว / เปลี่ยนคน)
 *   ไรเดอร์ยังไม่ว่างตอนนี้ → บอกเวลาที่น่าจะว่าง และบอกว่าถ้าร้านเรียกตอนเขายังไม่ว่าง ระบบจะหาคนอื่นให้
 * - ไรเดอร์ส่งของถึงมือแล้ว (favorite_rider) → ปุ่ม 💛 เพิ่ม/เอาออกจากคนโปรด (เอาออกต้องยืนยันก่อน)
 * - ไม่มีทั้งสองอย่าง = ไม่แสดงอะไร · ตัวเลขและสิทธิ์ทั้งหมดมาจาก server
 */

import React, { useEffect, useRef, useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D } from '@/components/ui';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import {
  availabilityText,
  setMyFavoriteRider,
  type CustomerRiderLock,
  type DeliveredFavoriteRider,
} from '@/services/api/riderSocialApi';
import { useTheme, spacing, typography } from '@/theme';
import type { StyleProp, ViewStyle } from 'react-native';

export interface BuyerRiderLockCardProps {
  lock: CustomerRiderLock | null;
  delivered: DeliveredFavoriteRider | null;
  style?: StyleProp<ViewStyle>;
}

export const BuyerRiderLockCard: React.FC<BuyerRiderLockCardProps> = ({ lock, delivered, style }) => {
  const { colors } = useTheme();
  const [favorite, setFavorite] = useState<boolean>(!!delivered?.is_favorite);
  const [busy, setBusy] = useState(false);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  // ข้อมูลออเดอร์รีเฟรช (เช่น เพิ่มคนโปรดจากหน้าอื่น) → ใช้ค่าล่าสุดของ server
  useEffect(() => {
    setFavorite(!!delivered?.is_favorite);
  }, [delivered?.rider.id, delivered?.is_favorite]);

  if (!lock && !delivered) return null;

  const save = async (next: boolean) => {
    if (!delivered || busy) return;
    setBusy(true);
    const res = await setMyFavoriteRider(delivered.rider.id, next);
    if (!mounted.current) return;
    setBusy(false);
    if (!res.success) {
      Alert.alert(next ? 'เพิ่มคนโปรดไม่สำเร็จ' : 'เอาออกไม่สำเร็จ', res.message);
      return;
    }
    setFavorite(res.data.is_favorite);
  };

  const toggle = () => {
    if (!delivered || busy) return;
    if (!favorite) {
      void save(true);
      return;
    }
    Alert.alert('เอาออกจากไรเดอร์คนโปรด?', `${delivered.rider.display_name} จะไม่อยู่ในตัวเลือกล็อกไรเดอร์ตอนสั่งของ`, [
      { text: 'ยกเลิก', style: 'cancel' },
      { text: 'เอาออก', style: 'destructive', onPress: () => void save(false) },
    ]);
  };

  // ไรเดอร์ที่ล็อกยังไม่ว่างตอนนี้ (ล็อกยังรอร้านเรียก) → บอกเวลาที่น่าจะว่าง
  const notFree = lock?.pending && lock.availability && !lock.availability.lockable ? availabilityText(lock.availability) : null;

  return (
    <Card3D padding={spacing.md} radius={18} style={style}>
      {!!lock && (
        <View style={styles.row} accessible accessibilityLabel={`ไรเดอร์ที่คุณเลือก ${lock.rider.display_name} ${lock.status_label}`}>
          <PersonAvatar uri={lock.rider.photo_url} name={lock.rider.display_name} size={42} verified={lock.rider.verified} training={lock.rider.training_badge} trainingRole="rider" />
          <View style={styles.flex}>
            <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
              💛 ไรเดอร์ที่คุณเลือก · {lock.rider.display_name}
            </Text>
            <Text style={[typography.caption, { color: lock.pending ? colors.goldDeep : colors.textMuted }]}>{lock.status_label}</Text>
            {!!notFree && (
              <Text style={[typography.caption, { color: colors.warning }]}>
                {`ตอนนี้: ${notFree} — ถ้าร้านเรียกไรเดอร์ตอนที่เขายังไม่ว่าง ระบบจะหาไรเดอร์คนอื่นให้และแจ้งคุณ`}
              </Text>
            )}
          </View>
        </View>
      )}

      {!!delivered && (
        <View style={[styles.row, lock ? styles.gapTop : null]}>
          {!lock && (
            <PersonAvatar
              uri={delivered.rider.photo_url}
              name={delivered.rider.display_name}
              size={42}
              verified={delivered.rider.verified}
              training={delivered.rider.training_badge}
              trainingRole="rider"
            />
          )}
          <View style={styles.flex}>
            <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
              {favorite ? '💛 ' : ''}
              {delivered.rider.display_name} ส่งของให้คุณแล้ว
            </Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              {favorite ? 'อยู่ในไรเดอร์คนโปรด — ล็อกให้ส่งออเดอร์ถัดไปได้เมื่อเขาว่าง' : 'ชอบไหม? เพิ่มเป็นไรเดอร์คนโปรด แล้วเลือกให้มาส่งครั้งหน้าได้'}
            </Text>
          </View>
          <Button3D
            title={favorite ? 'คนโปรดแล้ว' : '💛 คนโปรด'}
            variant={favorite ? 'secondary' : 'primary'}
            size="sm"
            loading={busy}
            disabled={busy}
            onPress={toggle}
            accessibilityLabel={favorite ? 'เอาออกจากไรเดอร์คนโปรด' : 'เพิ่มเป็นไรเดอร์คนโปรด'}
          />
        </View>
      )}

      <Text
        onPress={() => router.push('/favorite-riders' as never)}
        accessibilityRole="link"
        style={[typography.caption, styles.link, { color: colors.goldDeep }]}
      >
        จัดการไรเดอร์คนโปรด ›
      </Text>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  flex: { flex: 1, minWidth: 0, gap: 2 },
  gapTop: { marginTop: spacing.md },
  link: { marginTop: spacing.sm, fontWeight: '600' },
});
