/**
 * ไรเดอร์ของร้าน (2026-12-19) — ไรเดอร์คนโปรด + ไรเดอร์ที่แบน
 *
 * เจ้าของ: "เพิ่มระบบไรเดอร์คนโปรด … มีระบบแบนไรเดอร์ของร้านได้"
 * - คนโปรดขึ้นก่อนในแผ่น "เลือกไรเดอร์" ตอนกดเรียกไรเดอร์ (เพิ่มได้จากแผ่นนั้น)
 * - ไรเดอร์ที่แบนไม่ได้รับแจ้งและรับงานของร้านนี้ไม่ได้ · แอดมินเห็นการแบนทุกครั้ง
 * ลบ/เลิกแบน = ถามยืนยันก่อนเสมอ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Screen, SectionHeader, type IconName } from '@/components/ui';
import {
  getStoreRiders,
  setBannedRider,
  setFavoriteRider,
  type StoreBannedRider,
  type StoreRiderCandidate,
} from '@/services/api/merchantApi';
import { useTheme, radii, spacing, typography } from '@/theme';
import { TourTarget } from '@/components/eve/tour/EveTour';

export default function MerchantRidersScreen() {
  const { colors } = useTheme();
  const [favorites, setFavorites] = useState<StoreRiderCandidate[]>([]);
  const [banned, setBanned] = useState<StoreBannedRider[]>([]);
  const [loaded, setLoaded] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const load = useCallback(async (mode: 'initial' | 'refresh') => {
    if (mode === 'refresh') setRefreshing(true);
    const res = await getStoreRiders();
    if (!mounted.current) return;
    setRefreshing(false);
    setLoaded(true);
    if (!res.success) {
      setError(res.message);
      return;
    }
    setError(null);
    setFavorites(res.data.favorites);
    setBanned(res.data.banned);
  }, []);

  useFocusEffect(
    useCallback(() => {
      load('initial');
    }, [load])
  );

  const removeFavorite = (r: StoreRiderCandidate) => {
    Alert.alert(`เอา ${r.display_name} ออกจากคนโปรด?`, undefined, [
      { text: 'ไม่', style: 'cancel' },
      {
        text: 'เอาออก',
        style: 'destructive',
        onPress: async () => {
          const res = await setFavoriteRider(r.id, false);
          if (!mounted.current) return;
          if (!res.success) return Alert.alert('ทำรายการไม่สำเร็จ', res.message);
          setFavorites((list) => list.filter((x) => x.id !== r.id));
        },
      },
    ]);
  };

  const unban = (r: StoreBannedRider) => {
    Alert.alert(`เลิกแบน ${r.display_name}?`, 'ไรเดอร์คนนี้จะกลับมารับงานของร้านคุณได้', [
      { text: 'ไม่', style: 'cancel' },
      {
        text: 'เลิกแบน',
        onPress: async () => {
          const res = await setBannedRider(r.id, false);
          if (!mounted.current) return;
          if (!res.success) return Alert.alert('ทำรายการไม่สำเร็จ', res.message);
          setBanned((list) => list.filter((x) => x.id !== r.id));
        },
      },
    ]);
  };

  const avatar = (r: StoreRiderCandidate, fallback: IconName) =>
    r.photo_url ? (
      <Image source={{ uri: r.photo_url }} style={styles.avatar} contentFit="cover" />
    ) : (
      <View style={[styles.avatar, styles.avatarEmpty, { backgroundColor: colors.inset }]}>
        <Icon name={fallback} size={24} color={colors.textMuted} />
      </View>
    );

  return (
    <Screen title="ไรเดอร์ของร้าน" subtitle="คนโปรดและไรเดอร์ที่แบน" refreshing={refreshing} onRefresh={() => load('refresh')}>
      {!!error && <Text style={[typography.caption, styles.error, { color: colors.danger }]}>{error}</Text>}

      <TourTarget id="shop.riders.favorites">
      <SectionHeader title={`ไรเดอร์คนโปรด (${favorites.length})`} />
      {loaded && favorites.length === 0 ? (
        <EmptyState
          art="scooter"
          title="ยังไม่มีไรเดอร์คนโปรด"
          message='ตอนกด "เรียกไรเดอร์" เลือก "เลือกไรเดอร์เอง" แล้วแตะหัวใจที่ไรเดอร์ที่ไว้ใจ'
        />
      ) : (
        favorites.map((r) => (
          <Card3D key={r.id} padding={spacing.md} radius={radii.lg} style={styles.card}>
            <View style={styles.row}>
              {avatar(r, 'moped')}
              <View style={styles.info}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
                  {r.display_name}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={2}>
                  {r.verified ? 'ยืนยันตัวตนแล้ว · ' : ''}
                  {r.rating !== null ? `${r.rating.toFixed(1)} ดาว (${r.rating_count.toLocaleString('th-TH')} รีวิว)` : 'ยังไม่มีคะแนน'} · ส่งแล้ว{' '}
                  {r.completed_jobs.toLocaleString('th-TH')} งาน
                  {r.reputation ? ` · ความน่าไว้ใจ ${r.reputation.score}` : ''}
                </Text>
              </View>
              <Button3D title="เอาออก" size="sm" variant="secondary" onPress={() => removeFavorite(r)} accessibilityLabel="เอาออกจากคนโปรด" />
            </View>
          </Card3D>
        ))
      )}
      </TourTarget>

      <TourTarget id="shop.riders.banned">
      <SectionHeader title={`ไรเดอร์ที่แบน (${banned.length})`} />
      {loaded && banned.length === 0 ? (
        <Text style={[typography.caption, styles.muted, { color: colors.textMuted }]}>ยังไม่ได้แบนไรเดอร์คนใด</Text>
      ) : (
        banned.map((r) => (
          <Card3D key={r.id} padding={spacing.md} radius={radii.lg} style={styles.card}>
            <View style={styles.row}>
              {avatar(r, 'prohibit')}
              <View style={styles.info}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
                  {r.display_name}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={2}>
                  {r.reason ? `เหตุผล: ${r.reason}` : 'ไม่ได้ระบุเหตุผล'}
                </Text>
              </View>
              <Button3D title="เลิกแบน" size="sm" variant="secondary" onPress={() => unban(r)} accessibilityLabel="เลิกแบนไรเดอร์" />
            </View>
          </Card3D>
        ))
      )}
      </TourTarget>
      <Text style={[typography.caption, styles.muted, { color: colors.textFaint }]}>
        การแบนทุกครั้งแอดมินเห็น · ไรเดอร์ทำผิดร้ายแรงให้กด "รายงาน" ในหน้าคำสั่งซื้อด้วย แอดมินจะตรวจสอบ
      </Text>
    </Screen>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: spacing.sm },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  info: { flex: 1, minWidth: 0 },
  avatar: { width: 46, height: 46, borderRadius: 23 },
  avatarEmpty: { alignItems: 'center', justifyContent: 'center' },
  error: { marginBottom: spacing.sm },
  muted: { marginTop: spacing.sm, marginBottom: spacing.md },
});
