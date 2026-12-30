/**
 * ไลฟ์สดขายของ (ร้าน e-commerce ของฉัน) — GET /seller/live
 *
 * ผู้ขายเริ่มไลฟ์จากแอปเท่านั้น (หน้าเว็บ /seller/live บอกให้มาที่ "ร้าน e-commerce ของฉัน › ไลฟ์สด")
 * - รายการไลฟ์ของร้าน: กำลังไลฟ์ → ยังไม่เริ่ม → จบแล้ว (server เรียงให้ 50 รายการล่าสุด) · แตะ = หน้าควบคุม
 * - ปุ่มทอง "สร้างไลฟ์ใหม่" (เฉพาะตอนระบบเปิด + ร้านได้รับสิทธิ์)
 * - ระบบไลฟ์ยังไม่เปิด (enabled=false) / ร้านยังไม่ได้รับสิทธิ์ (allowed=false) → การ์ดอธิบายภาษาไทย
 * - ยังไม่ผ่านด่านผู้ขาย (ยังไม่เปิดร้าน / KYC / แพ็กเกจ / ร้านถูกระงับ) → SellerGateNotice
 * - แถว "ส่งต่อไป Facebook / YouTube / TikTok" → /merchant/live/restream (เฉพาะตอนเปิดบริการส่งต่อ)
 * - โหลดใหม่เงียบๆ ทุกครั้งที่กลับมาหน้านี้ · ดึงลงเพื่อรีเฟรช
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Screen, SectionHeader } from '@/components/ui';
import { IconTile, NoticeBanner } from '@/components/merchant';
import { ProductListSkeleton, SellerGateNotice, isGateFailure } from '@/components/seller';
import { SellerLiveCard, formatMinutes, isLiveFinished } from '@/components/merchant/live';
import { useAuthStore } from '@/stores/authStore';
import type { ApiFailure } from '@/services/api/client';
import { getSellerLives, type SellerLiveList } from '@/services/api/sellerLiveApi';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, spacing, typography } from '@/theme';
import { TourTarget } from '@/components/eve/tour/EveTour';

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; data: SellerLiveList }
  | { kind: 'gate'; failure: ApiFailure }
  | { kind: 'error'; message: string };

export default function SellerLiveListScreen() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const mountedRef = useRef(true);
  const busyRef = useRef(false);
  /** เคยโหลดสำเร็จแล้ว (มีรายการบนจอ) */
  const loadedOkRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async (mode: 'initial' | 'silent' | 'refresh') => {
    if (busyRef.current) return;
    busyRef.current = true;
    if (mode === 'refresh') setRefreshing(true);
    const res = await getSellerLives();
    busyRef.current = false;
    if (!mountedRef.current) return;
    if (mode === 'refresh') setRefreshing(false);
    if (res.success) {
      setState({ kind: 'ready', data: res.data });
    } else if (isGateFailure(res)) {
      setState({ kind: 'gate', failure: res });
    } else {
      // มีรายการอยู่แล้วแต่โหลดใหม่พลาด (เน็ตสะดุด) → ข้อมูลเดิมค้างไว้ ไม่ล้างจอ · ดึงลงเองแล้วพลาด = บอกเหตุผล
      setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
      if (mode === 'refresh' && loadedOkRef.current) Alert.alert('รีเฟรชไม่สำเร็จ', res.message);
    }
    if (res.success) loadedOkRef.current = true;
  }, []);

  // เข้าหน้า/กลับมาจากหน้าควบคุม → โหลดใหม่ (ครั้งแรกโชว์โครงกระพริบ ครั้งต่อไปเงียบ)
  const loadedRef = useRef(false);
  useFocusEffect(
    useCallback(() => {
      if (!isAuthenticated) return;
      load(loadedRef.current ? 'silent' : 'initial');
      loadedRef.current = true;
    }, [isAuthenticated, load])
  );

  const onRefresh = () => load('refresh');

  if (!isAuthenticated) {
    return (
      <Screen title="ไลฟ์สดขายของ" scroll={false}>
        <EmptyState
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบด้วยบัญชีร้านค้าเพื่อจัดการไลฟ์สด"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  if (state.kind === 'loading') {
    return (
      <Screen title="ไลฟ์สดขายของ" subtitle="ร้าน e-commerce ของฉัน">
        <ProductListSkeleton count={4} />
      </Screen>
    );
  }

  if (state.kind === 'gate') {
    return (
      <Screen title="ไลฟ์สดขายของ" subtitle="ร้าน e-commerce ของฉัน" refreshing={refreshing} onRefresh={onRefresh}>
        <SellerGateNotice failure={state.failure} />
      </Screen>
    );
  }

  if (state.kind === 'error') {
    return (
      <Screen title="ไลฟ์สดขายของ" subtitle="ร้าน e-commerce ของฉัน" refreshing={refreshing} onRefresh={onRefresh}>
        <EmptyState variant="error" message={state.message} actionLabel="ลองใหม่" onAction={() => load('refresh')} />
      </Screen>
    );
  }

  const { data } = state;
  const canCreate = data.enabled && data.allowed;
  const live = data.sessions.filter((s) => s.status === 'live');
  const upcoming = data.sessions.filter((s) => s.status === 'scheduled');
  const past = data.sessions.filter((s) => isLiveFinished(s.status));

  return (
    <Screen title="ไลฟ์สดขายของ" subtitle="ร้าน e-commerce ของฉัน" refreshing={refreshing} onRefresh={onRefresh}>
      {!data.enabled ? (
        <TourTarget id="shop.live-app.notice">
        <NoticeBanner
          tone="warning"
          text="ระบบไลฟ์สดยังไม่เปิดให้บริการ — เมื่อเปิดแล้วร้านจะสร้างไลฟ์และเริ่มออกอากาศได้จากหน้านี้"
          style={styles.block}
        />
        </TourTarget>
      ) : !data.allowed ? (
        <TourTarget id="shop.live-app.notice">
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.rowTop}>
            <IconTile icon="lock" tone="warning" />
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ร้านของคุณยังไม่ได้รับสิทธิ์ไลฟ์สด</Text>
              <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
                ช่วงนี้เปิดให้เฉพาะร้านที่ได้รับเชิญ กรุณาติดต่อทีมงานเพื่อขอเปิดสิทธิ์
              </Text>
            </View>
          </View>
          <Button3D
            title="ติดต่อทีมงาน"
            icon="headset"
            variant="secondary"
            fullWidth
            onPress={() => router.push('/support')}
            style={styles.gapMd}
          />
        </Card3D>
        </TourTarget>
      ) : (
        <TourTarget id="shop.live-app.create">
        <Button3D
          title="สร้างไลฟ์ใหม่"
          icon="plus"
          iconRight="arrow-right"
          size="lg"
          fullWidth
          onPress={() => router.push('/merchant/live/form' as never)}
          style={styles.block}
        />
        </TourTarget>
      )}

      {isFeatureEnabled('LIVE_RESTREAM_ENABLED') && data.enabled && data.restream.enabled && (
        <TourTarget id="shop.live-app.restream">
        <Card3D padding={spacing.md} style={styles.block}>
          <Pressable
            onPress={() => router.push('/merchant/live/restream' as never)}
            accessibilityRole="button"
            accessibilityLabel="ส่งต่อไลฟ์ไป Facebook YouTube TikTok ตั้งค่าปลายทางและค่าบริการ"
            style={({ pressed }) => [styles.rowCenter, { opacity: pressed ? 0.7 : 1 }]}
          >
            <IconTile icon="share-network" tone="info" />
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ส่งต่อไป Facebook / YouTube / TikTok</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                ไลฟ์ครั้งเดียวออกหลายที่ (เฉพาะไลฟ์ผ่าน OBS/Larix)
              </Text>
            </View>
            <Icon name="caret-right" size={18} color={colors.textFaint} />
          </Pressable>
        </Card3D>
        </TourTarget>
      )}

      <TourTarget id="shop.live-app.list">
      {data.sessions.length === 0 ? (
        <EmptyState
          icon="broadcast"
          title="ยังไม่มีไลฟ์"
          message={!canCreate ? 'ตอนนี้ร้านยังสร้างไลฟ์ใหม่ไม่ได้ ดูเหตุผลด้านบน' : `สร้างไลฟ์แรกของร้าน เลือกสินค้าและตั้งราคาพิเศษเฉพาะช่วงไลฟ์ แล้วกดเริ่มออกอากาศจากแอปนี้ (ไลฟ์ได้ครั้งละไม่เกิน ${formatMinutes(data.max_duration_minutes)})`}
          actionLabel={canCreate ? 'สร้างไลฟ์ใหม่' : undefined}
          onAction={canCreate ? () => router.push('/merchant/live/form' as never) : undefined}
        />
      ) : (
        <>
          {live.length > 0 && (
            <>
              <SectionHeader title="กำลังไลฟ์" icon="broadcast" style={styles.section} />
              {live.map((s) => (
                <SellerLiveCard key={s.id} live={s} style={styles.card} />
              ))}
            </>
          )}
          {upcoming.length > 0 && (
            <>
              <SectionHeader title="ยังไม่เริ่ม" subtitle="แตะเพื่อเตรียมกล้องและเริ่มออกอากาศ" icon="clock" style={styles.section} />
              {upcoming.map((s) => (
                <SellerLiveCard key={s.id} live={s} style={styles.card} />
              ))}
            </>
          )}
          {past.length > 0 && (
            <>
              <SectionHeader title="จบแล้ว" subtitle="ดูยอดขายและรายงานของแต่ละไลฟ์" icon="chart-bar" style={styles.section} />
              {past.map((s) => (
                <SellerLiveCard key={s.id} live={s} style={styles.card} />
              ))}
            </>
          )}
          <Text style={[typography.caption, styles.footNote, { color: colors.textFaint }]}>
            ไลฟ์ได้ครั้งละไม่เกิน {formatMinutes(data.max_duration_minutes)} · แสดง 50 ไลฟ์ล่าสุด
          </Text>
        </>
      )}
      </TourTarget>
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  block: {
    marginBottom: spacing.lg,
  },
  rowTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
  },
  rowCenter: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapMd: {
    marginTop: spacing.md,
  },
  section: {
    marginTop: spacing.sm,
    marginBottom: spacing.sm,
  },
  card: {
    marginBottom: spacing.sm,
  },
  footNote: {
    textAlign: 'center',
    marginTop: spacing.lg,
  },
});
