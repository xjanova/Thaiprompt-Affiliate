/**
 * RiderPickerSection — ร้านเลือกวิธีเรียกไรเดอร์ (2026-12-19)
 *
 * เจ้าของ: "การเรียกไรเดอร์ร้านต้องเลือกไรเดอร์ได้ เห็นคะแนนไรเดอร์ หรือจะเลือกยิงไปหาไรเดอร์ที่ใกล้ฉันทั้งหมดก็ได้
 *           ที่รับงานได้คือยังว่าง … เพิ่มระบบไรเดอร์คนโปรด … มีระบบแบนไรเดอร์ของร้านได้"
 *
 * - "ทุกคนที่ว่างใกล้ร้าน" (ค่าเริ่มต้น) = ยิงงานหาไรเดอร์ว่างทุกคน ใครกดก่อนได้งาน
 * - "เลือกไรเดอร์เอง" = โหลดรายชื่อ (คนโปรดขึ้นก่อน) แสดงดาว/งานที่ส่ง/หัวใจ/คะแนนความน่าเชื่อถือ
 *   ไรเดอร์ที่เลือกได้สิทธิ์รับก่อน lock_seconds วินาที ไม่รับ/ไม่ว่าง → server ยิงหาทุกคนต่อให้เอง
 * - แตะ 🤍 = เพิ่มคนโปรด · แตะ 🚫 = แบน (ยืนยันก่อน · แอดมินเห็น)
 * - 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรดไว้และเขาว่าง (pick_disabled) → "ลูกค้าเลือกไรเดอร์ไว้แล้ว" ซ่อนตัวเลือก
 *   ส่ง nearby = ระบบส่งงานให้คนที่ลูกค้าเลือกก่อน (server ปฏิเสธถ้าร้านเลือกคนอื่น: 409 CUSTOMER_RIDER_LOCKED)
 * - ใช้ได้ทั้งร้านค้าและร้านตลาดสด (loadCandidates = เส้นของตลาดสด)
 * ตัวเลขทั้งหมดมาจาก server — แอปไม่คำนวณเอง
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Chip } from '@/components/ui';
import {
  getRiderCandidates,
  setBannedRider,
  setFavoriteRider,
  type StoreRiderCandidate,
  type StoreRiderCandidates,
} from '@/services/api/merchantApi';
import type { ApiResult } from '@/services/api/client';
import { availabilityText, normalizeCustomerLock, type CustomerRiderLock } from '@/services/api/riderSocialApi';
import { useTheme, radii, spacing, typography } from '@/theme';

export interface RiderPickValue {
  rider_pick: 'nearby' | 'rider';
  pick_rider_id?: number;
}

export interface RiderPickerSectionProps {
  orderId: number;
  visible: boolean;
  onChange: (value: RiderPickValue, ready: boolean) => void;
  /** 💛 ล็อกของลูกค้าจากรายละเอียดออเดอร์ (null/ไม่ส่ง = ไม่ได้ล็อก) */
  customerLock?: CustomerRiderLock | null;
  /** โหลดรายชื่อไรเดอร์ (ไม่ส่ง = เส้นของร้านค้า) */
  loadCandidates?: (orderId: number) => Promise<ApiResult<StoreRiderCandidates>>;
}

const stars = (r: StoreRiderCandidate) => (r.rating !== null ? `⭐ ${r.rating.toFixed(1)} (${r.rating_count})` : '⭐ ยังไม่มีคะแนน');

export const RiderPickerSection: React.FC<RiderPickerSectionProps> = ({
  orderId,
  visible,
  onChange,
  customerLock = null,
  loadCandidates = getRiderCandidates,
}) => {
  const { colors } = useTheme();
  const [lock, setLock] = useState<CustomerRiderLock | null>(customerLock);
  /** ลูกค้าล็อกไรเดอร์ที่ว่างอยู่ไว้แล้ว → ร้านเลือกเองไม่ได้ */
  const locked = !!lock?.pick_disabled;
  const [mode, setMode] = useState<'nearby' | 'rider'>('nearby');
  const [riders, setRiders] = useState<StoreRiderCandidate[]>([]);
  const [lockSeconds, setLockSeconds] = useState(60);
  const [picked, setPicked] = useState<number | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  // เปิดแผ่นใหม่ = เริ่มที่ "ทุกคนใกล้ร้าน" (ไม่ค้างไรเดอร์ที่เลือกรอบก่อน ซึ่งอาจไม่ว่างแล้ว)
  useEffect(() => {
    if (!visible) return;
    setMode('nearby');
    setPicked(null);
    setRiders([]);
    setError(null);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible, orderId]);

  // ข้อมูลล็อกจากหน้าออเดอร์เปลี่ยน (รีเฟรช) → อัปเดตป้าย (ไม่ล้างไรเดอร์ที่ร้านกำลังเลือก)
  useEffect(() => {
    setLock(customerLock);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [customerLock?.rider.id, customerLock?.status, customerLock?.pick_disabled, customerLock?.pending]);

  useEffect(() => {
    if (locked || mode === 'nearby') onChange({ rider_pick: 'nearby' }, true);
    else onChange({ rider_pick: 'rider', pick_rider_id: picked ?? undefined }, picked !== null);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [mode, picked, locked]);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    const res = await loadCandidates(orderId);
    if (!mounted.current) return;
    setLoading(false);
    if (!res.success) {
      setError(res.message);
      return;
    }
    // ลูกค้าเพิ่งล็อก/ไรเดอร์ของลูกค้าเพิ่งว่าง → ร้านเลือกเองไม่ได้แล้ว
    const fresh = normalizeCustomerLock(res.data.customer_lock);
    if (fresh) setLock(fresh);
    if (fresh?.pick_disabled) {
      setMode('nearby');
      setPicked(null);
      return;
    }
    setRiders(res.data.riders);
    setLockSeconds(res.data.lock_seconds);
    setPicked((prev) => (prev !== null && res.data.riders.some((r) => r.id === prev && r.selectable) ? prev : null));
  }, [orderId, loadCandidates]);

  const chooseRider = () => {
    setMode('rider');
    if (riders.length === 0 && !loading) load();
  };

  const toggleFavorite = async (r: StoreRiderCandidate) => {
    const next = !r.is_favorite;
    setRiders((list) => list.map((x) => (x.id === r.id ? { ...x, is_favorite: next } : x)));
    const res = await setFavoriteRider(r.id, next);
    if (!mounted.current) return;
    if (!res.success) {
      setRiders((list) => list.map((x) => (x.id === r.id ? { ...x, is_favorite: !next } : x)));
      Alert.alert('ทำรายการไม่สำเร็จ', res.message);
    }
  };

  const ban = (r: StoreRiderCandidate) => {
    Alert.alert(
      `แบน ${r.display_name}?`,
      'ไรเดอร์คนนี้จะไม่ได้รับแจ้งและรับงานของร้านคุณไม่ได้อีก (เลิกแบนได้ที่หน้าไรเดอร์ของร้าน) · แอดมินเห็นการแบนนี้',
      [
        { text: 'ไม่แบน', style: 'cancel' },
        {
          text: 'แบน',
          style: 'destructive',
          onPress: async () => {
            const res = await setBannedRider(r.id, true);
            if (!mounted.current) return;
            if (!res.success) {
              Alert.alert('แบนไม่สำเร็จ', res.message);
              return;
            }
            setRiders((list) => list.filter((x) => x.id !== r.id));
            setPicked((prev) => (prev === r.id ? null : prev));
          },
        },
      ]
    );
  };

  const repTone = (level?: string) =>
    level === 'risk' ? colors.danger : level === 'watch' ? colors.warning : colors.success;

  const selected = riders.find((r) => r.id === picked);

  const lockBanner = lock ? (
    <View
      style={[styles.lockCard, { borderColor: locked ? colors.warning : colors.border, backgroundColor: colors.inset }]}
      accessible
      accessibilityLabel={`ลูกค้าเลือกไรเดอร์ไว้แล้ว ${lock.rider.display_name} ${lock.status_label}`}
    >
      {lock.rider.photo_url ? (
        <Image source={{ uri: lock.rider.photo_url }} style={styles.avatar} contentFit="cover" />
      ) : (
        <View style={[styles.avatar, styles.avatarEmpty, { backgroundColor: colors.card }]}>
          <Text>🛵</Text>
        </View>
      )}
      <View style={styles.info}>
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
          💛 ลูกค้าเลือกไรเดอร์ไว้แล้ว · {lock.rider.display_name}
        </Text>
        <Text style={[typography.caption, { color: colors.textMuted }]}>{lock.status_label}</Text>
        {locked ? (
          <Text style={[typography.caption, { color: colors.text }]}>
            {`กดเรียกไรเดอร์แล้วระบบส่งงานให้คนนี้รับก่อน ${lock.lock_seconds} วินาที — ร้านเลือกไรเดอร์คนอื่นไม่ได้ ถ้าไม่รับ/ไม่ว่าง ระบบหาไรเดอร์ใกล้ร้านต่อให้`}
          </Text>
        ) : lock.pending ? (
          <Text style={[typography.caption, { color: colors.text }]}>
            {`ตอนนี้: ${availabilityText(lock.availability) ?? 'รับงานไม่ได้'} — เลือกวิธีเรียกได้ตามปกติ ระบบแจ้งลูกค้าให้เอง`}
          </Text>
        ) : null}
      </View>
    </View>
  ) : null;

  if (locked) {
    return <View style={styles.wrap}>{lockBanner}</View>;
  }

  return (
    <View style={styles.wrap}>
      {lockBanner}
      <Text style={[typography.caption, lockBanner ? styles.gapTop : null, { color: colors.textMuted }]}>วิธีเรียกไรเดอร์</Text>
      <View style={styles.chipWrap}>
        <Chip label="📡 ทุกคนที่ว่างใกล้ร้าน" size="sm" selected={mode === 'nearby'} onPress={() => setMode('nearby')} />
        <Chip label="⭐ เลือกไรเดอร์เอง" size="sm" selected={mode === 'rider'} onPress={chooseRider} />
      </View>

      {mode === 'nearby' && (
        <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>
          แจ้งไรเดอร์ที่ว่างใกล้ร้านทุกคนพร้อมกัน ใครกดรับก่อนได้งาน — เร็วที่สุด
        </Text>
      )}

      {mode === 'rider' && (
        <View style={styles.gapTop}>
          {loading && (
            <View style={styles.row}>
              <ActivityIndicator color={colors.goldDeep} />
              <Text style={[typography.caption, { color: colors.textMuted }]}>กำลังหาไรเดอร์ใกล้ร้าน…</Text>
            </View>
          )}
          {!!error && (
            <Pressable onPress={load}>
              <Text style={[typography.caption, { color: colors.danger }]}>{error} · แตะเพื่อลองใหม่</Text>
            </Pressable>
          )}
          {!loading && !error && riders.length === 0 && (
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              ตอนนี้ไม่มีไรเดอร์ว่างใกล้ร้าน — เลือก "ทุกคนที่ว่างใกล้ร้าน" ระบบจะขยายรัศมีหาให้อัตโนมัติ
            </Text>
          )}

          {riders.map((r) => {
            const active = picked === r.id;
            return (
              <Pressable
                key={r.id}
                onPress={() => r.selectable && setPicked(r.id)}
                accessibilityRole="button"
                accessibilityState={{ selected: active, disabled: !r.selectable }}
                accessibilityLabel={`${r.display_name} ${r.status_label ?? ''}`}
                style={[
                  styles.card,
                  { borderColor: active ? colors.success : colors.border, backgroundColor: colors.card },
                  !r.selectable && styles.dim,
                ]}
              >
                {r.photo_url ? (
                  <Image source={{ uri: r.photo_url }} style={styles.avatar} contentFit="cover" />
                ) : (
                  <View style={[styles.avatar, styles.avatarEmpty, { backgroundColor: colors.inset }]}>
                    <Text>🛵</Text>
                  </View>
                )}
                <View style={styles.info}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
                    {r.display_name}
                    {r.verified ? ' ✅' : ''}
                    {r.is_favorite ? ' 💛' : ''}
                  </Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={1}>
                    {stars(r)} · 🏁 {r.completed_jobs} งาน · ❤️ {r.hearts_total}
                    {r.distance_km != null ? ` · 📍 ${r.distance_km} กม.` : ''}
                  </Text>
                  <Text style={[typography.caption, { color: r.selectable ? colors.success : colors.textFaint }]} numberOfLines={1}>
                    {r.status_label}
                    {r.reputation ? (
                      <Text style={{ color: repTone(r.reputation.level) }}>
                        {`  🛡️ ${r.reputation.score} · ถูกรายงาน ${r.reputation.reports_total} ครั้ง`}
                      </Text>
                    ) : null}
                  </Text>
                </View>
                <View style={styles.actions}>
                  <Pressable hitSlop={8} onPress={() => toggleFavorite(r)} accessibilityLabel={r.is_favorite ? 'เอาออกจากคนโปรด' : 'เพิ่มเป็นคนโปรด'}>
                    <Text style={styles.actionIcon}>{r.is_favorite ? '💛' : '🤍'}</Text>
                  </Pressable>
                  <Pressable hitSlop={8} onPress={() => ban(r)} accessibilityLabel="แบนไรเดอร์คนนี้">
                    <Text style={styles.actionIcon}>🚫</Text>
                  </Pressable>
                </View>
              </Pressable>
            );
          })}

          {selected ? (
            <Text style={[typography.caption, styles.gapTop, { color: colors.success }]}>
              {`เลือก ${selected.display_name} แล้ว · ได้สิทธิ์รับก่อน ${lockSeconds} วินาที ถ้าไม่รับระบบแจ้งไรเดอร์ใกล้ร้านทุกคนต่อให้`}
            </Text>
          ) : (
            riders.length > 0 && (
              <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>แตะเลือกไรเดอร์ที่ "ว่าง พร้อมรับงาน" 1 คน</Text>
            )
          )}
        </View>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  wrap: { marginTop: spacing.md },
  gapTop: { marginTop: spacing.sm },
  chipWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginTop: spacing.xs },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderWidth: 1.5,
    borderRadius: radii.md,
    padding: spacing.sm,
    marginTop: spacing.xs,
  },
  dim: { opacity: 0.55 },
  lockCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderWidth: 1.5,
    borderRadius: radii.md,
    padding: spacing.sm,
  },
  avatar: { width: 44, height: 44, borderRadius: 22 },
  avatarEmpty: { alignItems: 'center', justifyContent: 'center' },
  info: { flex: 1, minWidth: 0 },
  actions: { gap: spacing.xs, alignItems: 'center' },
  actionIcon: { fontSize: 18 },
});
