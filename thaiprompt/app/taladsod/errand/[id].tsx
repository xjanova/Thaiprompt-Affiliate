/**
 * ใบฝากซื้อของผู้ซื้อ — ดูราคาและยืนยันบนเว็บแบบล็อกอินให้ (เปิดเองครั้งแรกที่เข้าหน้านี้)
 *
 * มาจาก push brand_errand (utils/notificationRouting) · params: id = เลขใบฝากซื้อ
 */

import React, { useEffect, useRef } from 'react';
import { StyleSheet, Text } from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { useTheme, spacing, typography } from '@/theme';
import { Card3D, Screen, WebsiteButton, openWebsite } from '@/components/ui';

export default function ErrandScreen() {
  const { colors } = useTheme();
  const { id } = useLocalSearchParams<{ id: string }>();
  const errandId = Number(id);
  const path = Number.isInteger(errandId) && errandId > 0 ? `/taladsod/errands/${errandId}` : '/taladsod/errands';
  const openedRef = useRef<string | null>(null);

  useEffect(() => {
    if (openedRef.current === path) return;
    openedRef.current = path;
    openWebsite(path).catch(() => {});
  }, [path]);

  return (
    <Screen title="ฝากซื้อ">
      <Card3D contentStyle={styles.card} padding={spacing.lg}>
        <Text style={[typography.h3, { color: colors.text }]}>ดูราคาและสถานะ</Text>
        <Text style={[typography.body, { color: colors.textMuted }]}>
          ไรเดอร์แจ้งราคาแล้วต้องกดยืนยันก่อน ไรเดอร์จึงจะซื้อให้
        </Text>
        <WebsiteButton path={path} label="เปิดรายการฝากซื้อ" icon="basket" variant="primary" fullWidth />
        <WebsiteButton path="/taladsod/errands" label="รายการทั้งหมด" icon="receipt" fullWidth />
        <Text style={[typography.caption, { color: colors.textMuted }]}>
          ไทยพร้อมเป็นแค่ระบบกลางในการฝากซื้อ ไม่ใช่ผู้ขาย พันธมิตร หรือตัวแทนของร้าน
        </Text>
      </Card3D>
    </Screen>
  );
}

const styles = StyleSheet.create({
  card: { gap: spacing.md },
});
