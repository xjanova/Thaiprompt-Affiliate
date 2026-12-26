/**
 * 💬 แชทผู้จัดการเขต — รายการห้อง (ในแอป ไม่ส่งไปหน้าเว็บ)
 *
 * - ทุกคนทักผู้จัดการเขตได้ · ผู้จัดการเขตตอบคนที่ทักมาได้ · สมาชิกทั่วไปทักกันเองไม่ได้ (server คุม)
 * - รีเฟรชทุก 15 วินาทีระหว่างเปิดหน้า (แอปอยู่เบื้องหน้า) + ดึงลงเพื่อรีเฟรช
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { EmptyState, Screen } from '@/components/ui';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { useFocusedInterval } from '@/components/taladsod';
import { getZoneThreads, type ZoneThread } from '@/services/api/zoneMapApi';
import { formatChatTime } from '@/components/zoneMap/chatTime';
import { useTheme, radii, spacing, typography } from '@/theme';

type State = { kind: 'loading' } | { kind: 'ready'; threads: ZoneThread[] } | { kind: 'error'; message: string };

export default function ZoneChatThreadsScreen() {
  const { colors } = useTheme();
  const [state, setState] = useState<State>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const mountedRef = useRef(true);
  useEffect(
    () => () => {
      mountedRef.current = false;
    },
    []
  );

  const load = useCallback(async () => {
    const res = await getZoneThreads();
    if (!mountedRef.current) return;
    if (res.success) setState({ kind: 'ready', threads: res.data.threads });
    // โหลดซ้ำล้มแต่มีรายการแล้ว → แสดงของเดิมต่อ
    else setState((cur) => (cur.kind === 'ready' ? cur : { kind: 'error', message: res.message }));
  }, []);

  // โหลดทันทีตอนเปิด/กลับมาที่หน้านี้ แล้วทุก 15 วินาที
  useFocusedInterval(load, 15_000, true, true);

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    await load();
    if (mountedRef.current) setRefreshing(false);
  }, [load]);

  return (
    <Screen title="แชทผู้จัดการเขต" refreshing={refreshing} onRefresh={onRefresh}>
      {state.kind === 'loading' ? (
        <>
          <SkeletonCard />
          <SkeletonCard />
        </>
      ) : state.kind === 'error' ? (
        <EmptyState variant="error" message={state.message} actionLabel="ลองใหม่" onAction={load} />
      ) : !state.threads.length ? (
        <EmptyState
          icon="chats"
          title="ยังไม่มีแชท"
          message="เลือกผู้จัดการเขตจากแผนที่ แล้วกดแชทเพื่อเริ่มคุยได้เลย"
          actionLabel="ไปที่แผนที่"
          onAction={() => (router.canGoBack() ? router.back() : router.replace('/zone-map'))}
        />
      ) : (
        state.threads.map((t) => (
          <Pressable
            key={t.userId}
            onPress={() => router.push({ pathname: '/zone-map/chat/[id]', params: { id: String(t.userId) } })}
            style={({ pressed }) => [
              styles.row,
              { backgroundColor: colors.card, borderColor: t.unread ? colors.gold : colors.border, opacity: pressed ? 0.85 : 1 },
            ]}
            accessibilityRole="button"
            accessibilityLabel={`แชทกับ ${t.name}${t.unread ? ` ยังไม่อ่าน ${t.unread} ข้อความ` : ''}`}
          >
            <View style={[styles.ring, { borderColor: t.color }]}>
              <PersonAvatar uri={t.photo || null} name={t.name} size={44} ring="none" />
            </View>
            <View style={{ flex: 1 }}>
              <View style={styles.titleRow}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong, flex: 1 }]} numberOfLines={1}>
                  {t.name}
                </Text>
                <Text style={[typography.micro, { color: colors.textFaint }]}>{formatChatTime(t.at)}</Text>
              </View>
              <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={1}>
                {t.manager ? 'ผู้จัดการเขต · ' : 'สมาชิกที่ทักมา · '}
                {t.last}
              </Text>
            </View>
            {t.unread ? (
              <View style={[styles.badge, { backgroundColor: colors.danger }]}>
                <Text style={[typography.micro, styles.badgeText]}>{t.unread > 99 ? '99+' : t.unread}</Text>
              </View>
            ) : null}
          </Pressable>
        ))
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.md,
    borderRadius: radii.lg,
    borderWidth: 1,
    marginBottom: spacing.sm,
  },
  ring: { borderWidth: 3, borderRadius: 999, padding: 1 },
  titleRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  badge: { minWidth: 22, height: 22, borderRadius: 11, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 6 },
  badgeText: { color: '#ffffff', fontWeight: '700' },
});
