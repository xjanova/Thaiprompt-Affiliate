/**
 * RiderPickerSection — ร้านเลือกวิธีเรียกไรเดอร์ (2026-12-19)
 *
 * เจ้าของ: "การเรียกไรเดอร์ร้านต้องเลือกไรเดอร์ได้ เห็นคะแนนไรเดอร์ หรือจะเลือกยิงไปหาไรเดอร์ที่ใกล้ฉันทั้งหมดก็ได้
 *           ที่รับงานได้คือยังว่าง … เพิ่มระบบไรเดอร์คนโปรด … มีระบบแบนไรเดอร์ของร้านได้"
 *
 * - "ทุกคนที่ว่างใกล้ร้าน" (ค่าเริ่มต้น) = ยิงงานหาไรเดอร์ว่างทุกคน ใครกดก่อนได้งาน
 * - "เลือกไรเดอร์เอง" = โหลดรายชื่อ (คนโปรดขึ้นก่อน) แสดงดาว/งานที่ส่ง/หัวใจ/คะแนนความน่าเชื่อถือ
 *   ไรเดอร์ที่เลือกได้สิทธิ์รับก่อน lock_seconds วินาที ไม่รับ/ไม่ว่าง → server ยิงหาทุกคนต่อให้เอง
 *   (2026-12-23) บอกเวลาถึงร้าน ป้าย "ใกล้ที่สุด" เตือนตำแหน่งเก่า และเวลาที่คนติดงานน่าจะว่าง
 *   รายชื่อโหลดใหม่ทุกครั้งที่เปิด + ทุก 30 วินาทีระหว่างเปิดค้าง + ปุ่มอัปเดต
 * - แตะ 🤍 = เพิ่มคนโปรด · แตะ 🚫 = แบน (ยืนยันก่อน · แอดมินเห็น) · ลิงก์ไปหน้าไรเดอร์ของร้าน (เลิกแบน)
 * - 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรดไว้และเขาว่าง (pick_disabled) → "ลูกค้าเลือกไรเดอร์ไว้แล้ว" ซ่อนตัวเลือก
 *   ส่ง nearby = ระบบส่งงานให้คนที่ลูกค้าเลือกก่อน (server ปฏิเสธถ้าร้านเลือกคนอื่น: 409 CUSTOMER_RIDER_LOCKED)
 * - ใช้ได้ทั้งร้านค้าและร้านตลาดไทยพร้อม (loadCandidates = เส้นของตลาดไทยพร้อม)
 * ตัวเลขทั้งหมดมาจาก server — แอปไม่คำนวณเอง
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Chip, Icon, Pill } from '@/components/ui';
import {
  getRiderCandidates,
  setBannedRider,
  setFavoriteRider,
  type StoreRiderCandidate,
  type StoreRiderCandidates,
} from '@/services/api/merchantApi';
import type { ApiResult } from '@/services/api/client';
import { availabilityText, normalizeCustomerLock, type CustomerRiderLock } from '@/services/api/riderSocialApi';
import { useFocusedInterval } from '@/components/taladsod/hooks';
import { useTheme, radii, spacing, typography } from '@/theme';
import { PICK_REFRESH_MS, pickArrivalText, pickStaleText, pickStatusText } from './riderPickText';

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
  /** เปิดหน้า "ไรเดอร์ของร้าน" (คนโปรด/ที่แบนไว้) — แผ่นที่ครอบอยู่ต้องปิดตัวเองก่อน · ไม่ส่ง = ไม่แสดงลิงก์ */
  onManageRiders?: () => void;
}

const stars = (r: StoreRiderCandidate) => (r.rating !== null ? `⭐ ${r.rating.toFixed(1)} (${r.rating_count})` : '⭐ ยังไม่มีคะแนน');

export const RiderPickerSection: React.FC<RiderPickerSectionProps> = ({
  orderId,
  visible,
  onChange,
  customerLock = null,
  loadCandidates = getRiderCandidates,
  onManageRiders,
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
  /** โหลดใหม่เงียบๆ (มีรายชื่อเดิมให้ดูอยู่) */
  const [refreshing, setRefreshing] = useState(false);
  /** โหลดรายชื่อสำเร็จแล้วอย่างน้อยหนึ่งครั้งในการเปิดแผ่นนี้ (รอบต่อไปไม่ต้องขึ้นตัวหมุนเต็ม) */
  const [loaded, setLoaded] = useState(false);
  /** รอบล่าสุดโหลดไม่สำเร็จ แต่ยังมีรายชื่อเดิม */
  const [staleList, setStaleList] = useState(false);
  /** ไรเดอร์ที่เลือกไว้ไม่ว่างแล้วตอนโหลดใหม่ */
  const [dropped, setDropped] = useState(false);
  const mounted = useRef(true);
  /** ลำดับคำขอ — คำตอบของคำขอเก่า (ออเดอร์ก่อน / ก่อนแบน) ไม่ถูกนำมาใช้ */
  const seqRef = useRef(0);
  const inFlightRef = useRef(false);
  const pickedRef = useRef<number | null>(null);
  pickedRef.current = picked;

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  /** ทิ้งคำตอบที่กำลังรออยู่ */
  const dropInFlight = useCallback(() => {
    seqRef.current += 1;
    inFlightRef.current = false;
    setLoading(false);
    setRefreshing(false);
  }, []);

  // เปิดแผ่นใหม่ = เริ่มที่ "ทุกคนใกล้ร้าน" (ไม่ค้างไรเดอร์ที่เลือกรอบก่อน ซึ่งอาจไม่ว่างแล้ว)
  useEffect(() => {
    dropInFlight();
    if (!visible) return;
    setMode('nearby');
    setPicked(null);
    setRiders([]);
    setError(null);
    setLoaded(false);
    setStaleList(false);
    setDropped(false);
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

  /** silent = มีรายชื่อเดิมอยู่แล้ว โหลดทับเงียบๆ (พลาด = เก็บรายชื่อเดิมไว้ บอกว่าอาจไม่ล่าสุด) */
  const load = useCallback(async (silent = false) => {
    const seq = ++seqRef.current;
    inFlightRef.current = true;
    if (silent) setRefreshing(true);
    else {
      setLoading(true);
      setError(null);
    }
    const res = await loadCandidates(orderId);
    if (!mounted.current || seq !== seqRef.current) return;
    inFlightRef.current = false;
    setLoading(false);
    setRefreshing(false);
    if (!res.success) {
      if (silent) setStaleList(true);
      else setError(res.message);
      return;
    }
    setError(null);
    setStaleList(false);
    setLoaded(true);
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
    const chosen = pickedRef.current;
    if (chosen !== null && !res.data.riders.some((r) => r.id === chosen && r.selectable)) {
      setPicked(null);
      setDropped(true);
    }
  }, [orderId, loadCandidates]);

  // เปิดรายชื่อทุกครั้ง = โหลดใหม่ (ไรเดอร์ย้ายที่/รับงานไปแล้วได้ตลอด)
  const chooseRider = () => {
    setMode('rider');
    if (!inFlightRef.current) load(loaded);
  };

  // เปิดรายชื่อค้างไว้ → อัปเดตเองเป็นระยะ (ออกจากหน้า/พับแอป/ปิดแผ่น = หยุด)
  useFocusedInterval(
    () => (inFlightRef.current ? undefined : load(loaded)),
    PICK_REFRESH_MS,
    visible && mode === 'rider' && !locked
  );

  const toggleFavorite = async (r: StoreRiderCandidate) => {
    const next = !r.is_favorite;
    dropInFlight();
    setRiders((list) => list.map((x) => (x.id === r.id ? { ...x, is_favorite: next } : x)));
    const res = await setFavoriteRider(r.id, next);
    if (!mounted.current) return;
    dropInFlight();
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
            dropInFlight();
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
          <Text>{lock.rider.vehicle_symbol || '📍'}</Text>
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
            <Pressable onPress={() => load()} accessibilityRole="button">
              <Text style={[typography.caption, { color: colors.danger }]}>{error} · แตะเพื่อลองใหม่</Text>
            </Pressable>
          )}
          {!loading && !error && loaded && riders.length === 0 && (
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              ตอนนี้ไม่มีไรเดอร์ว่างใกล้ร้าน — เลือก "ทุกคนที่ว่างใกล้ร้าน" ระบบจะขยายรัศมีหาให้อัตโนมัติ
            </Text>
          )}

          {!error && loaded && (
            <View style={styles.listHead}>
              <Text style={[typography.caption, styles.info, { color: staleList ? colors.warning : colors.textMuted }]}>
                {staleList
                  ? 'อัปเดตไม่สำเร็จ รายชื่อนี้อาจไม่ล่าสุด'
                  : riders.length > 0
                    ? 'ระยะเป็นเส้นตรงจากร้าน เวลาเป็นค่าประมาณ'
                    : 'รายชื่ออัปเดตเองทุก 30 วินาที'}
              </Text>
              <Pressable
                hitSlop={10}
                onPress={() => load(true)}
                disabled={refreshing}
                accessibilityRole="button"
                accessibilityLabel="อัปเดตรายชื่อไรเดอร์"
                style={[styles.refresh, refreshing && styles.dim]}
              >
                {refreshing ? <ActivityIndicator size="small" color={colors.goldDeep} /> : <Icon name="arrows-clockwise" size={15} color={colors.goldDeep} />}
                <Text style={[typography.caption, { color: colors.goldDeep }]}>อัปเดต</Text>
              </Pressable>
            </View>
          )}

          {riders.map((r) => {
            const active = picked === r.id;
            const arrival = pickArrivalText(r);
            const staleNote = pickStaleText(r);
            const status = pickStatusText(r);
            return (
              <Pressable
                key={r.id}
                onPress={() => {
                  if (!r.selectable) return;
                  setDropped(false);
                  setPicked(r.id);
                }}
                accessibilityRole="button"
                accessibilityState={{ selected: active, disabled: !r.selectable }}
                accessibilityLabel={[r.display_name, r.is_nearest ? 'ใกล้ที่สุด' : null, status, arrival, staleNote].filter(Boolean).join(' ')}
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
                    <Text>{r.vehicle_symbol || '📍'}</Text>
                  </View>
                )}
                <View style={styles.info}>
                  <View style={styles.nameRow}>
                    <Text style={[typography.bodyStrong, styles.shrink, { color: colors.textStrong }]} numberOfLines={1}>
                      {r.display_name}
                      {r.verified ? ' ✅' : ''}
                      {r.is_favorite ? ' 💛' : ''}
                    </Text>
                    {!!r.is_nearest && <Pill label="ใกล้ที่สุด" tone="success" />}
                  </View>
                  {!!arrival && (
                    <Text style={[typography.bodySm, { color: colors.text }]} numberOfLines={1}>
                      {arrival}
                    </Text>
                  )}
                  {!!staleNote && <Text style={[typography.caption, { color: colors.warning }]}>{staleNote}</Text>}
                  <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={1}>
                    {stars(r)} · 🏁 {r.completed_jobs} งาน · ❤️ {r.hearts_total}
                  </Text>
                  <Text style={[typography.caption, { color: r.selectable ? colors.success : colors.textMuted }]} numberOfLines={2}>
                    {status}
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
              <Text style={[typography.caption, styles.gapTop, { color: dropped ? colors.warning : colors.textMuted }]}>
                {dropped
                  ? 'ไรเดอร์ที่เลือกไว้ไม่ว่างแล้ว เลือกคนใหม่ หรือแจ้งทุกคนที่ว่างใกล้ร้าน'
                  : 'แตะเลือกไรเดอร์ที่ "ว่าง พร้อมรับงาน" 1 คน'}
              </Text>
            )
          )}

          {!!onManageRiders && (
            <Pressable hitSlop={8} onPress={onManageRiders} accessibilityRole="link" style={[styles.manage, styles.gapTop]}>
              <Icon name="moped" size={15} color={colors.goldDeep} />
              <Text style={[typography.caption, { color: colors.goldDeep }]}>ไรเดอร์ของร้าน (คนโปรด / เลิกแบน) ›</Text>
            </Pressable>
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
  shrink: { flexShrink: 1 },
  nameRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs },
  listHead: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginTop: spacing.xs },
  refresh: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs, minHeight: 32 },
  manage: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs, minHeight: 32 },
  actions: { gap: spacing.xs, alignItems: 'center' },
  actionIcon: { fontSize: 18 },
});
