/**
 * 💛 ไรเดอร์คนโปรดของฉัน (2026-12-20) — GET /riders/my-favorites + POST /riders/{id}/favorite
 *
 * - คนโปรด: ดาว/งานที่ส่ง/จำนวนครั้งที่ส่งให้ฉัน + สถานะตอนนี้ (ว่าง / กำลังส่งงานอื่น · ว่างประมาณ HH:MM / ออฟไลน์)
 *   ล็อกให้ส่งได้ตอนชำระเงินเฉพาะคนที่ว่าง — ร้านเลือกไรเดอร์คนอื่นแทนไม่ได้ (server ตัดสินทั้งหมด)
 * - เคยส่งให้ฉัน (ยังไม่เป็นคนโปรด): แตะ 💛 เพิ่มได้ · เพิ่มได้เฉพาะคนที่เคยส่งของถึงมือ (409 FAVORITE_NOT_ALLOWED)
 * - เอาออกจากคนโปรดต้องยืนยันก่อน · กันกดซ้ำต่อแถว · ดึงลงเพื่อรีเฟรช (ไม่กระพริบทั้งหน้า) · ออกจากหน้าระหว่างโหลด = ไม่ setState
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Button3D, Card3D, EmptyState, Screen, SectionHeader } from '@/components/ui';
import { Text } from '@/components/ui/Text';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import { useAuthStore } from '@/stores/authStore';
import {
  availabilityText,
  getMyFavoriteRiders,
  setMyFavoriteRider,
  type MyFavoriteRider,
} from '@/services/api/riderSocialApi';
import { useTheme, spacing, typography } from '@/theme';

/** "⭐ 4.8 (12) · ส่งแล้ว 30 งาน · ส่งให้คุณ 3 ครั้ง" */
const statsLine = (r: MyFavoriteRider): string => {
  const parts = [r.rating !== null ? `⭐ ${r.rating.toFixed(1)} (${r.rating_count})` : '⭐ ยังไม่มีคะแนน'];
  if (r.completed_jobs > 0) parts.push(`ส่งแล้ว ${r.completed_jobs} งาน`);
  if (r.trips > 0) parts.push(`ส่งให้คุณ ${r.trips} ครั้ง`);
  return parts.join(' · ');
};

export default function FavoriteRidersScreen() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const [favorites, setFavorites] = useState<MyFavoriteRider[]>([]);
  const [recent, setRecent] = useState<MyFavoriteRider[]>([]);
  const [lockSeconds, setLockSeconds] = useState(60);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const load = useCallback(
    async (isRefresh = false) => {
      if (!isAuthenticated) {
        setLoading(false);
        return;
      }
      if (isRefresh) setRefreshing(true);
      const res = await getMyFavoriteRiders();
      if (!mounted.current) return;
      setLoading(false);
      setRefreshing(false);
      if (!res.success) {
        setError(res.message);
        return;
      }
      setError(null);
      setFavorites(res.data.favorites);
      setRecent(res.data.recent);
      setLockSeconds(res.data.lock_seconds);
    },
    [isAuthenticated]
  );

  useEffect(() => {
    void load();
  }, [load]);

  const save = async (rider: MyFavoriteRider, next: boolean) => {
    if (busyId !== null) return;
    setBusyId(rider.id);
    const res = await setMyFavoriteRider(rider.id, next);
    if (!mounted.current) return;
    setBusyId(null);
    if (!res.success) {
      Alert.alert(next ? 'เพิ่มคนโปรดไม่สำเร็จ' : 'เอาออกไม่สำเร็จ', res.message);
      return;
    }
    // ย้ายแถวระหว่างสองกลุ่มทันที (ไม่ต้องโหลดใหม่ทั้งหน้า)
    const moved = { ...rider, is_favorite: res.data.is_favorite };
    if (res.data.is_favorite) {
      setRecent((list) => list.filter((r) => r.id !== rider.id));
      setFavorites((list) => [moved, ...list.filter((r) => r.id !== rider.id)]);
    } else {
      setFavorites((list) => list.filter((r) => r.id !== rider.id));
      setRecent((list) => [moved, ...list.filter((r) => r.id !== rider.id)]);
    }
  };

  const remove = (rider: MyFavoriteRider) => {
    if (busyId !== null) return;
    Alert.alert('เอาออกจากไรเดอร์คนโปรด?', `${rider.display_name} จะไม่อยู่ในตัวเลือกล็อกไรเดอร์ตอนสั่งของ`, [
      { text: 'ยกเลิก', style: 'cancel' },
      { text: 'เอาออก', style: 'destructive', onPress: () => void save(rider, false) },
    ]);
  };

  const renderRow = (rider: MyFavoriteRider, index: number) => {
    const a = rider.availability;
    const free = !!a?.lockable;
    const status = a ? (free ? 'ว่างตอนนี้ · ล็อกให้ส่งได้ตอนชำระเงิน' : availabilityText(a)) : null;
    return (
      <View
        key={rider.id}
        style={[styles.row, index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}
      >
        <PersonAvatar
          uri={rider.photo_url}
          name={rider.display_name}
          size={46}
          verified={rider.verified}
          training={rider.training_badge}
          trainingRole="rider"
        />
        <View style={styles.flex}>
          <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {rider.is_favorite ? '💛 ' : ''}
            {rider.display_name}
          </Text>
          <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
            {statsLine(rider)}
          </Text>
          {!!status && (
            <Text style={[typography.caption, { color: free ? colors.success : a?.status === 'busy' ? colors.warning : colors.textMuted }]}>
              {status}
            </Text>
          )}
        </View>
        {rider.is_favorite ? (
          <Button3D
            title="เอาออก"
            variant="secondary"
            size="sm"
            loading={busyId === rider.id}
            disabled={busyId !== null}
            onPress={() => remove(rider)}
          />
        ) : (
          <Button3D
            title="💛 เพิ่ม"
            variant="primary"
            size="sm"
            loading={busyId === rider.id}
            disabled={busyId !== null}
            onPress={() => save(rider, true)}
          />
        )}
      </View>
    );
  };

  if (!isAuthenticated) {
    return (
      <Screen title="ไรเดอร์คนโปรด" scroll={false}>
        <EmptyState art="cart" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  return (
    <Screen
      title="ไรเดอร์คนโปรด"
      subtitle="เลือกให้มาส่งออเดอร์ของคุณได้ เมื่อเขาว่าง"
      refreshing={refreshing}
      onRefresh={() => void load(true)}
    >
      {loading ? (
        <ActivityIndicator style={styles.loader} color={colors.gold} />
      ) : (
        <View style={styles.stack}>
          {!!error && favorites.length === 0 && recent.length === 0 ? (
            <EmptyState variant="error" message={error} onAction={() => load()} />
          ) : (
            !!error && <Text style={[typography.bodySm, { color: colors.danger }]}>{error}</Text>
          )}

          {(!error || favorites.length > 0 || recent.length > 0) && (
          <>
          <Card3D contentStyle={styles.card}>
            <SectionHeader
              title="คนโปรดของฉัน"
              subtitle={`เลือกล็อกคนที่ว่างได้ตอนชำระเงิน ถ้าไม่รับใน ${lockSeconds} วินาที ระบบหาคนอื่นให้`}
            />
            {favorites.length === 0 ? (
              <EmptyState
                compact
                icon="heart"
                title="ยังไม่มีไรเดอร์คนโปรด"
                message="กด 💛 ให้ไรเดอร์ที่เคยส่งของให้คุณ (ด้านล่าง หรือในหน้าออเดอร์หลังส่งถึง)"
              />
            ) : (
              favorites.map(renderRow)
            )}
          </Card3D>

          <Card3D contentStyle={styles.card}>
            <SectionHeader title="เคยส่งของให้คุณ" subtitle="เพิ่มเป็นคนโปรดได้เฉพาะไรเดอร์ที่เคยส่งของถึงมือคุณ" />
            {recent.length === 0 ? (
              <EmptyState compact icon="moped" title="ยังไม่มีรายการ" message="สั่งของแบบส่งด้วยไรเดอร์ แล้วไรเดอร์ที่ส่งถึงจะขึ้นที่นี่" />
            ) : (
              recent.map(renderRow)
            )}
          </Card3D>
          </>
          )}
        </View>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  loader: { marginTop: spacing.xxxl },
  stack: { gap: spacing.lg, paddingBottom: spacing.xxxl },
  card: { padding: spacing.lg, gap: spacing.sm },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingVertical: spacing.md },
  flex: { flex: 1, minWidth: 0, gap: 2 },
});
