/**
 * 📦 ไรเดอร์เปิดรับงานส่งของด่วนของร้านค้าออนไลน์ (2026-12-30)
 * POST /rider/courier {join, latitude?, longitude?} — ไรเดอร์ที่อนุมัติแล้วเปิดได้เองครั้งเดียว ไม่ต้องสมัครช่างใหม่
 * ค่าวิ่งตกลงกับผู้ซื้อเอง · งานอาหารและรับหิ้วเหมือนเดิม · server รุ่นเก่าไม่ส่ง courier = ไม่แสดงการ์ด
 */
import React, { useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Icon, Pill, resultHaptic } from '@/components/ui';
import { setRiderCourier, type RiderCourier } from '@/services/api/riderApi';
import { getCurrentCoords } from '@/services/location';
import { useTheme, spacing, typography } from '@/theme';

export const ParcelCourierCard: React.FC<{ courier: RiderCourier | null | undefined; onChanged: () => void }> = ({
  courier,
  onChanged,
}) => {
  const { colors } = useTheme();
  const [busy, setBusy] = useState(false);
  if (!courier || (!courier.joined && !courier.can_join && !courier.reason)) return null;

  const change = async (join: boolean) => {
    if (busy) return;
    setBusy(true);
    // ตำแหน่งไม่ได้ = ส่งไปโดยไม่มี ระบบใช้ตำแหน่งล่าสุดของไรเดอร์แทน
    const coords = join ? await getCurrentCoords().catch(() => null) : null;
    const res = await setRiderCourier(join, coords);
    setBusy(false);
    resultHaptic(res.success ? 'success' : 'error');
    Alert.alert(res.success ? (join ? 'เปิดรับงานแล้ว' : 'เลิกรับงานแล้ว') : 'ทำรายการไม่สำเร็จ', res.message || courier.text);
    if (res.success) onChanged();
  };

  const confirmLeave = () =>
    Alert.alert('เลิกรับงานส่งของด่วน?', 'งานอาหารและงานอื่นยังรับได้เหมือนเดิม กลับมาเปิดเมื่อไหร่ก็ได้', [
      { text: 'ไม่ใช่', style: 'cancel' },
      { text: 'เลิกรับ', style: 'destructive', onPress: () => change(false) },
    ]);

  return (
    <Card3D padding={spacing.lg} radius={20} style={styles.card}>
      <View style={styles.head}>
        <Icon name="package" size={24} color={colors.goldDeep} weight="fill" />
        <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>{courier.title}</Text>
        {courier.joined && <Pill label={courier.open ? 'เปิดรับงาน' : 'พักรับงาน'} tone={courier.open ? 'success' : 'neutral'} />}
      </View>
      <Text style={[typography.bodySm, styles.gap, { color: colors.textMuted }]}>{courier.text}</Text>
      {!courier.joined && !!courier.reason && (
        <Text style={[typography.bodySm, styles.gap, { color: colors.warning }]}>{courier.reason}</Text>
      )}
      {courier.joined ? (
        <View style={styles.row}>
          <Button3D title="ไปหน้างานช่าง" icon="gear-six" size="md" onPress={() => router.push('/provider' as never)} style={styles.flex} />
          <Button3D title="เลิกรับ" variant="ghost" size="md" loading={busy} disabled={busy} onPress={confirmLeave} />
        </View>
      ) : (
        courier.can_join && (
          <Button3D title="เปิดรับงานส่งของด่วน" icon="package" size="md" fullWidth loading={busy} disabled={busy} onPress={() => change(true)} style={styles.gap} />
        )
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  card: { marginTop: spacing.lg },
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  gap: { marginTop: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginTop: spacing.md },
});

export default ParcelCourierCard;
