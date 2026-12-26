/**
 * เลือกโหมดการใช้งาน (2026-12-26) — ซื้อของ / ไรเดอร์ / ร้านค้า / ช่าง
 *
 * - เปิดให้เองครั้งแรกหลังล็อกอิน (?first=1) · เปลี่ยนภายหลังจากปุ่ม "โหมด" ที่แถบล่าง หน้าฉัน หรือตั้งค่า
 * - แตะการ์ด = ใช้โหมดนั้นและไปหน้าแรกของโหมดทันที แอปจำไว้เปิดครั้งหน้า
 * - แถวไอคอนในการ์ดคือเมนูล่างจริงของโหมดนั้น เห็นก่อนเลือกว่าจะได้อะไร
 */

import React, { useCallback, useEffect } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { router, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, EmptyState, Icon, Screen, resultHaptic, usePressGuard } from '@/components/ui';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { availableModes, dockTabs, type DockTab, type ModeInfo } from '@/components/work/modes';
import { routesForMode } from '@/services/startScreen';
import { useAuthStore } from '@/stores/authStore';
import { useWorkMode, type WorkMode } from '@/stores/workModeStore';
import { useTheme, radii, shadowStyle, spacing, typography } from '@/theme';

/** เมนูล่างของโหมดซื้อของ (แถบหลักของแอป) */
const CUSTOMER_TABS: Array<Pick<DockTab, 'label' | 'icon'>> = [
  { label: 'หน้าแรก', icon: 'house' },
  { label: 'ช้อป', icon: 'storefront' },
  { label: 'ตลาด', icon: 'basket' },
  { label: 'คำสั่งซื้อ', icon: 'receipt' },
];

const previewTabs = (mode: WorkMode) => (mode === 'customer' ? CUSTOMER_TABS : dockTabs(mode, { hasFreshShop: true }));

const ModeCard: React.FC<{ info: ModeInfo; current: boolean; onPick: (mode: WorkMode) => unknown }> = ({
  info,
  current,
  onPick,
}) => {
  const { colors } = useTheme();
  const { run } = usePressGuard(() => onPick(info.mode));
  return (
    <Pressable
      onPress={run}
      accessibilityRole="button"
      accessibilityState={{ selected: current }}
      accessibilityLabel={`โหมด${info.label} ${info.desc}${current ? ' ใช้อยู่' : ''}`}
      style={({ pressed }) => [
        styles.card,
        { backgroundColor: colors.card, borderColor: current ? colors.gold : colors.border, transform: [{ scale: pressed ? 0.98 : 1 }] },
        shadowStyle('sm', colors.shadowDark),
      ]}
    >
      <View style={styles.head}>
        <Image source={info.art} style={styles.art} contentFit="contain" accessible={false} />
        <View style={styles.flex}>
          <View style={styles.titleRow}>
            <Text style={[typography.serif, styles.flex, { color: colors.textStrong }]}>{info.label}</Text>
            {current ? (
              <View style={styles.current}>
                <Icon name="check-circle" size={18} color={colors.goldDeep} weight="fill" />
                <Text style={[typography.caption, { color: colors.goldDeep }]}>ใช้อยู่</Text>
              </View>
            ) : (
              <Icon name="caret-right" size={18} color={colors.textFaint} weight="bold" />
            )}
          </View>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>{info.desc}</Text>
        </View>
      </View>
      <View style={[styles.preview, { backgroundColor: colors.inset }]}>
        {previewTabs(info.mode).map((tab) => (
          <View key={tab.label} style={styles.previewTab}>
            <Icon name={tab.icon} size={18} color={colors.goldDeep} />
            <Text numberOfLines={1} style={[typography.micro, { color: colors.text }]}>
              {tab.label}
            </Text>
          </View>
        ))}
      </View>
    </Pressable>
  );
};

export default function ModeScreen() {
  const { first } = useLocalSearchParams<{ first?: string }>();
  const isFirst = first === '1';
  const { colors } = useTheme();
  const userId = useAuthStore((s) => (s.isAuthenticated ? s.user?.id ?? null : null));
  const isMine = useWorkMode((s) => userId !== null && s.userId === String(userId));
  const mode = useWorkMode((s) => s.mode);
  const known = useWorkMode((s) => s.known);

  // เปิดหน้านี้แล้วถือว่าถามแล้ว — ปิดไปโดยไม่เลือกก็ไม่เด้งถามซ้ำทุกครั้งที่เปิดแอป
  useEffect(() => {
    if (!userId) return;
    useWorkMode.getState().loadFor(userId).catch(() => {});
    return () => useWorkMode.getState().asked(userId);
  }, [userId]);

  const pick = useCallback(
    async (next: WorkMode) => {
      if (!userId) return;
      useWorkMode.getState().choose(userId, next);
      resultHaptic('success');
      const routes = await routesForMode(next);
      // กลับไปแท็บหลักก่อน แล้ววางหน้าของโหมดทับ → กดย้อนกลับแล้วไม่วนไปหน้าของโหมดเดิม
      router.dismissTo('/(tabs)' as never);
      routes.forEach((route) => router.push(route as never));
    },
    [userId]
  );

  if (!userId) {
    return (
      <Screen title="โหมดการใช้งาน" scroll={false}>
        <EmptyState
          icon="squares-four"
          title="เข้าสู่ระบบก่อนนะ"
          message="แอปจะจำโหมดที่เลือกไว้กับบัญชีของคุณ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  return (
    <Screen
      title={isFirst ? 'คุณใช้แอปทำอะไรเป็นหลัก' : 'โหมดการใช้งาน'}
      subtitle={isFirst ? 'เลือกแล้วเปลี่ยนทีหลังได้เสมอ' : 'แตะเพื่อเปลี่ยน แอปจะจำไว้เปิดครั้งหน้า'}
      showBack={!isFirst}
    >
      <TourTarget id="member.mode-app.list" style={styles.list}>
        {availableModes().map((info) => (
          <ModeCard
            key={info.mode}
            info={info}
            current={isMine && known && mode === info.mode}
            onPick={pick}
          />
        ))}
      </TourTarget>
      <Text style={[typography.caption, styles.note, { color: colors.textMuted }]}>
        ถ้ายังไม่ได้สมัครไรเดอร์ ร้าน หรือช่าง เลือกแล้วจะเจอหน้าสมัครก่อน{'\n'}เปลี่ยนโหมดแล้วงานและออเดอร์ที่ค้างอยู่ไม่หาย
      </Text>
      {isFirst && <Button3D title="ไว้ทีหลัง" variant="ghost" fullWidth onPress={() => router.dismissTo('/(tabs)' as never)} />}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  list: { gap: spacing.md },
  card: { borderWidth: 1.5, borderRadius: radii.xl, padding: spacing.md, gap: spacing.md },
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  art: { width: 60, height: 60 },
  titleRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  current: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs },
  preview: { flexDirection: 'row', borderRadius: radii.md, paddingVertical: spacing.sm },
  previewTab: { flex: 1, alignItems: 'center', gap: 2 },
  note: { textAlign: 'center', marginVertical: spacing.lg },
});
