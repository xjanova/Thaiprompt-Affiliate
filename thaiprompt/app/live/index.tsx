/**
 * ไลฟ์สดขายของ — หน้ารวม (GET /live)
 *
 * - 3 กลุ่ม: กำลังไลฟ์ (เรียงตามคนดู) · นัดไลฟ์ไว้ · ดูย้อนหลัง
 * - ดึงลงเพื่อรีเฟรช · กลับมาที่หน้าแล้วโหลดใหม่เงียบๆ (ไม่มีสปินเนอร์เต็มจอหลังโหลดครั้งแรก)
 * - ระบบไลฟ์ปิดอยู่ = server ตอบว่างทั้งหมด → หน้าว่างพร้อมคำอธิบาย
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View, useWindowDimensions } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { EmptyState, Screen, SectionHeader } from '@/components/ui';
import { LiveCardTile } from '@/components/live/LiveKit';
import { getLiveLists, type LiveLists } from '@/services/api/liveApi';
import { useTheme, spacing } from '@/theme';

type LoadState = { kind: 'loading' } | { kind: 'ready'; lists: LiveLists } | { kind: 'error'; message: string };

export default function LiveListScreen() {
  const { colors } = useTheme();
  const { width } = useWindowDimensions();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const mountedRef = useRef(true);
  const busyRef = useRef(false);
  const cardWidth = Math.floor((width - spacing.screen * 2 - spacing.md) / 2);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (!isAuthenticated || busyRef.current) return;
    busyRef.current = true;
    const res = await getLiveLists();
    busyRef.current = false;
    if (!mountedRef.current) return;
    if (res.success) {
      setState({ kind: 'ready', lists: res.data });
    } else {
      // โหลดซ้ำแล้วล้ม → เก็บรายการเดิมไว้
      setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
    }
  }, [isAuthenticated]);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load])
  );

  const onRefresh = async () => {
    setRefreshing(true);
    await load();
    if (mountedRef.current) setRefreshing(false);
  };

  if (!isAuthenticated) {
    return (
      <Screen title="ไลฟ์สด" scroll={false}>
        <EmptyState
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูไลฟ์และซื้อของราคาพิเศษ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  const renderGrid = (title: string, subtitle: string, items: LiveLists['live']) =>
    items.length === 0 ? null : (
      <View style={styles.section}>
        <SectionHeader title={title} subtitle={subtitle} />
        <View style={styles.grid}>
          {items.map((l) => (
            <LiveCardTile key={l.id} live={l} width={cardWidth} />
          ))}
        </View>
      </View>
    );

  const renderBody = () => {
    switch (state.kind) {
      case 'loading':
        return <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />;
      case 'error':
        return <EmptyState compact variant="error" message={state.message} onAction={load} />;
      case 'ready': {
        const { live, upcoming, replays } = state.lists;
        if (live.length + upcoming.length + replays.length === 0) {
          return (
            <EmptyState
              icon="broadcast"
              title="ยังไม่มีไลฟ์ตอนนี้"
              message="เมื่อร้านเริ่มไลฟ์ขายของ จะเห็นที่นี่ ติดตามร้านที่ชอบไว้เพื่อรับแจ้งเตือนตอนเริ่มไลฟ์"
              actionLabel="เลือกซื้อสินค้า"
              onAction={() => router.push('/shopping' as never)}
            />
          );
        }
        return (
          <>
            {renderGrid('กำลังไลฟ์', 'ราคาไลฟ์ใช้ได้เฉพาะระหว่างไลฟ์', live)}
            {renderGrid('นัดไลฟ์ไว้', 'กดเข้าไปเปิดแจ้งเตือนได้', upcoming)}
            {renderGrid('ดูย้อนหลัง', 'ไลฟ์ที่จบแล้ว', replays)}
          </>
        );
      }
      default:
        return null;
    }
  };

  return (
    <Screen title="ไลฟ์สด" subtitle="ดูไลฟ์ ซื้อของราคาพิเศษ" refreshing={refreshing} onRefresh={onRefresh}>
      {renderBody()}
    </Screen>
  );
}

const styles = StyleSheet.create({
  loader: {
    marginTop: spacing.xxxl,
  },
  section: {
    marginBottom: spacing.xl,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    rowGap: spacing.md,
    marginTop: spacing.sm,
  },
});
