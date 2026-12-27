/**
 * ModeDock — แถบเมนูล่างของโหมดทำงาน (ไรเดอร์ / ร้านค้า / ช่าง) (2026-12-26)
 *
 * - ครอบ Stack ใน app/_layout: แสดงเฉพาะหน้าหลักของโหมดที่เลือกอยู่ และเฉพาะคนที่ใช้งานโหมดนั้นได้จริงแล้ว
 * - อยู่นอก Stack → เปลี่ยนเมนูแล้วแถบนิ่ง เลื่อนเฉพาะเนื้อหา
 * - ในสแต็กมีหน้าแรกของโหมด + เมนูที่เปิดอยู่ไม่เกินหนึ่งหน้า → กดย้อนกลับถึงหน้าแรกของโหมดเสมอ
 * - คีย์บอร์ดเปิด = ซ่อนแถบ ไม่ลอยบังช่องกรอก
 */

import React, { useEffect, useMemo, useState } from 'react';
import { Keyboard, StyleSheet, View } from 'react-native';
import { router, usePathname } from 'expo-router';
import { SafeAreaInsetsContext, useSafeAreaInsets } from 'react-native-safe-area-context';
import { KANOK_BAR_HEIGHT, TabSlot, useBarColors } from '@/components/ui/KanokTabBar';
import { selectionHaptic } from '@/components/ui/haptics';
import { checkIsSeller } from '@/services/api/merchantApi';
import { checkIsFreshMarketSeller } from '@/services/api/taladsodSellerApi';
import { getJobTrackingState } from '@/services/location';
import { useAuthStore } from '@/stores/authStore';
import { useWorkMode } from '@/stores/workModeStore';
import { dockTabs, isDockPath, modeInfo, type DockContext, type DockTab } from './modes';

export const ModeDockLayout: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const insets = useSafeAreaInsets();
  const pathname = usePathname();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const userId = useAuthStore((s) => s.user?.id ?? null);
  const mode = useWorkMode((s) => s.mode);
  const ready = useWorkMode((s) => s.userId === String(userId) && s.ready.includes(s.mode));
  const [keyboardOpen, setKeyboardOpen] = useState(false);
  /** ข้อมูลของบัญชีไหน — สลับบัญชีแล้วต้องไม่ใช้เมนูของบัญชีเดิม */
  const [info, setInfo] = useState<DockContext & { userId: number | string | null }>({ userId: null });

  // เปิดแอปมาจากลิงก์/แจ้งเตือน = ข้ามหน้าเลือกโหมด โหมดที่จำไว้จึงยังไม่ถูกอ่าน → อ่านเองที่นี่ ไม่งั้นแถบเมนูหาย
  useEffect(() => {
    if (isAuthenticated && userId) useWorkMode.getState().loadFor(userId).catch(() => {});
  }, [isAuthenticated, userId]);

  const onDockPage = isAuthenticated && ready && isDockPath(mode, pathname);

  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', () => setKeyboardOpen(true));
    const hide = Keyboard.addListener('keyboardDidHide', () => setKeyboardOpen(false));
    return () => {
      show.remove();
      hide.remove();
    };
  }, []);

  // ทุกครั้งที่เข้าหน้าหลักของโหมด: ไรเดอร์ = อ่านงานที่ถืออยู่จากเครื่อง · ร้าน = มีร้านแบบไหนบ้าง (มี cache ในตัว)
  useEffect(() => {
    if (!onDockPage || !userId) return;
    let cancelled = false;
    const apply = (next: DockContext) => {
      if (!cancelled) setInfo({ userId, ...next });
    };
    if (mode === 'rider') {
      getJobTrackingState()
        .then((job) => apply({ jobId: job?.jobId ?? null }))
        .catch(() => {});
    } else if (mode === 'shop') {
      Promise.all([checkIsFreshMarketSeller(userId), checkIsSeller(userId)])
        .then(([hasFreshShop, hasOnlineShop]) => apply({ hasFreshShop, hasOnlineShop }))
        .catch(() => {});
    }
    return () => {
      cancelled = true;
    };
  }, [onDockPage, mode, userId, pathname]);

  const visible = onDockPage && !keyboardOpen;
  // แถบกินขอบล่างของเครื่องไปแล้ว → หน้าข้างบนไม่ต้องเผื่อซ้ำ
  const innerInsets = useMemo(() => (visible ? { ...insets, bottom: 0 } : insets), [visible, insets]);

  const open = (tab: DockTab) => {
    if (tab.path === pathname) return;
    selectionHaptic();
    const home = modeInfo(mode).home;
    const href = (tab.href ?? tab.path) as never;
    if (tab.path === home) router.dismissTo(home as never);
    else if (tab.href || pathname === home) router.push(href);
    else router.replace(href);
  };

  return (
    <View style={styles.flex}>
      <View style={styles.flex}>
        <SafeAreaInsetsContext.Provider value={innerInsets}>{children}</SafeAreaInsetsContext.Provider>
      </View>
      {visible && (
        <DockBar
          tabs={dockTabs(mode, info.userId === userId ? info : {})}
          pathname={pathname}
          bottom={insets.bottom}
          onOpen={open}
          onMode={() => {
            selectionHaptic();
            router.push('/mode' as never);
          }}
        />
      )}
    </View>
  );
};

const noop = () => {};

const DockBar: React.FC<{
  tabs: DockTab[];
  pathname: string;
  bottom: number;
  onOpen: (tab: DockTab) => void;
  onMode: () => void;
}> = ({ tabs, pathname, bottom, onOpen, onMode }) => {
  const { barColor, hairline } = useBarColors();
  const bottomPad = Math.max(bottom, 8);
  return (
    <View
      accessibilityRole="tablist"
      style={[styles.bar, { height: KANOK_BAR_HEIGHT + bottomPad, paddingBottom: bottomPad, backgroundColor: barColor, borderTopColor: hairline }]}
    >
      {tabs.map((tab) => (
        <TabSlot
          key={tab.path}
          tab={{ name: tab.path, label: tab.label, icon: tab.icon }}
          focused={tab.path === pathname}
          onPress={() => onOpen(tab)}
          onLongPress={noop}
        />
      ))}
      <TabSlot tab={{ name: 'mode', label: 'โหมด', icon: 'squares-four' }} focused={false} onPress={onMode} onLongPress={noop} />
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  bar: { flexDirection: 'row', alignItems: 'flex-start', paddingTop: 10, borderTopWidth: 1.2 },
});

export default ModeDockLayout;
