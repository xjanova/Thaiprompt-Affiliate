/**
 * AlertHealthBanner — บอกร้าน/ไรเดอร์ให้ชัดเมื่อเครื่องนี้ยังไม่พร้อมให้แจ้งเตือนสำคัญดัง
 *
 * - แถบแดง: ปิดแจ้งเตือน / ปิดเสียงช่องออเดอร์ / ยังไม่เชื่อมกับระบบ — พร้อมปุ่มแก้ทีละเรื่อง ซ่อนไม่ได้จนกว่าจะแก้
 * - แถบเหลือง (กด "ไว้ก่อน" ได้): โหมดห้ามรบกวน · แบตเตอรี่ของบางยี่ห้อ · iPhone ที่ปิดเสียงอยู่
 * - ทุกแบบมีปุ่ม "ทดสอบเสียง" ที่เล่นผ่านช่องสำคัญจริง
 * - พร้อมแล้วทุกอย่าง = ไม่แสดงอะไร (หน้าตั้งค่าแจ้งเตือนส่ง always มาเพื่อแสดงเสมอ)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Platform, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import AsyncStorage from '@react-native-async-storage/async-storage';
import * as Device from 'expo-device';
import { Text } from '@/components/ui/Text';
import { Button3D, Icon, type IconName } from '@/components/ui';
import { previewVoiceAlert } from '@/services/notifications';
import { radii, spacing, toneColors, typography, useTheme } from '@/theme';
import { batteryHintFor, type AlertIssue, type AlertRole } from './alertHealth';
import { useAlertHealth } from './useAlertHealth';

export interface AlertHealthBannerProps {
  role: AlertRole;
  /** แสดงเสมอ (หน้าตั้งค่าแจ้งเตือน) — พร้อมแล้วก็บอกว่าพร้อม และคำแนะนำที่เคยกด "ไว้ก่อน" กลับมาให้อ่าน */
  always?: boolean;
  style?: StyleProp<ViewStyle>;
}

const HIDDEN_TIPS_KEY = 'alert_tips_hidden';
type TipKind = 'dnd' | 'battery' | 'ios';

interface Row {
  id: string;
  tone: 'danger' | 'warning';
  icon: IconName;
  title: string;
  detail: string;
  issue?: AlertIssue;
  tip?: TipKind;
}

/** คำแนะนำที่ผู้ใช้กดซ่อนไว้ในเครื่องนี้ (null = ยังอ่านไม่เสร็จ — ยังไม่แสดง กันแวบขึ้นแล้วหาย) */
const useHiddenTips = (): [TipKind[] | null, (tip: TipKind) => void] => {
  const [hidden, setHidden] = useState<TipKind[] | null>(null);
  useEffect(() => {
    let mounted = true;
    AsyncStorage.getItem(HIDDEN_TIPS_KEY)
      .then((raw) => (raw ? (raw.split(',') as TipKind[]) : []))
      .catch((): TipKind[] => [])
      .then((tips) => {
        if (mounted) setHidden(tips);
      });
    return () => {
      mounted = false;
    };
  }, []);
  const hide = useCallback((tip: TipKind) => {
    setHidden((prev) => {
      const next = [...new Set([...(prev ?? []), tip])];
      AsyncStorage.setItem(HIDDEN_TIPS_KEY, next.join(',')).catch(() => {});
      return next;
    });
  }, []);
  return [hidden, hide];
};

export const AlertHealthBanner: React.FC<AlertHealthBannerProps> = ({ role, always = false, style }) => {
  const { colors } = useTheme();
  const { issues, fixing, fix } = useAlertHealth(role);
  const [hidden, hideTip] = useHiddenTips();
  const [testing, setTesting] = useState(false);
  const testingRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const testSound = async () => {
    if (testingRef.current) return;
    testingRef.current = true;
    setTesting(true);
    const ok = await previewVoiceAlert(role === 'shop' ? 'seller_new_order' : 'rider_new_job');
    if (!mountedRef.current) return;
    if (!ok) {
      Alert.alert('ยังเล่นเสียงไม่ได้', 'เปิดแจ้งเตือนของแอปก่อน แล้วลองอีกครั้ง');
    }
    // กันกดรัวระหว่างเสียงกำลังพูด
    setTimeout(() => {
      testingRef.current = false;
      if (mountedRef.current) setTesting(false);
    }, 2500);
  };

  const onFix = async (issue: AlertIssue) => {
    const problem = await fix(issue);
    if (problem && mountedRef.current) Alert.alert('ยังไม่เรียบร้อย', problem);
  };

  if (issues === null || hidden === null || (Platform.OS !== 'android' && Platform.OS !== 'ios')) return null;

  const showTip = (tip: TipKind) => always || !hidden.includes(tip);
  const rows: Row[] = [];
  for (const issue of issues) {
    if (issue.kind === 'dnd') {
      if (showTip('dnd')) rows.push({ id: 'dnd', tone: 'warning', icon: 'moon', title: issue.title, detail: issue.detail, issue, tip: 'dnd' });
    } else {
      rows.push({ id: issue.kind, tone: 'danger', icon: 'warning', title: issue.title, detail: issue.detail, issue });
    }
  }
  const permissionOff = issues.some((issue) => issue.kind === 'permission');
  const battery = Platform.OS === 'android' ? batteryHintFor(Device.brand, Device.manufacturer) : null;
  // ยังไม่เปิดแจ้งเตือน = เรื่องเดียวที่ต้องทำก่อน ไม่ต้องยัดคำแนะนำอื่น
  if (!permissionOff && battery && showTip('battery')) {
    rows.push({
      id: 'battery',
      tone: 'warning',
      icon: 'battery-full',
      title: `มือถือ ${battery.brand} อาจปิดแอปเพื่อประหยัดแบต`,
      detail: `แจ้งเตือนอาจมาช้าหรือไม่มา ไปที่ ${battery.steps}`,
      tip: 'battery',
    });
  }
  if (!permissionOff && Platform.OS === 'ios' && showTip('ios')) {
    rows.push({
      id: 'ios',
      tone: 'warning',
      icon: 'bell-simple',
      title: 'iPhone ที่ปิดเสียงอยู่จะไม่มีเสียงแจ้งเตือน',
      detail: `เปิดสวิตช์เสียงข้างเครื่องไว้ระหว่าง${role === 'shop' ? 'เปิดร้าน' : 'รับงาน'}`,
      tip: 'ios',
    });
  }

  const ready = rows.length === 0;
  if (ready && !always) return null;

  const danger = rows.some((row) => row.tone === 'danger');
  const box = toneColors(ready ? 'success' : danger ? 'danger' : 'warning', colors);

  return (
    <View style={[styles.box, { backgroundColor: box.bg, borderColor: box.border }, style]} accessibilityRole="alert">
      {ready && (
        <View style={styles.row}>
          <Icon name="bell-ringing" size={22} color={box.fg} weight="fill" />
          <View style={styles.flex}>
            <Text style={[typography.bodyStrong, { color: box.fg }]}>เครื่องนี้พร้อมแจ้งเตือนแล้ว</Text>
          </View>
        </View>
      )}

      {rows.map((row) => {
        const tone = toneColors(row.tone, colors);
        const { issue, tip } = row;
        const canHide = !!tip && !always;
        return (
          <View key={row.id} style={styles.item}>
            <View style={styles.row}>
              <Icon name={row.icon} size={22} color={tone.fg} weight="fill" />
              <View style={styles.flex}>
                <Text style={[typography.bodyStrong, { color: tone.fg }]}>{row.title}</Text>
                <Text style={[typography.bodySm, { color: colors.text }]}>{row.detail}</Text>
              </View>
            </View>
            {(issue || canHide) && (
              <View style={styles.actions}>
                {issue && (
                  <Button3D
                    title={issue.action}
                    size="sm"
                    variant={row.tone === 'danger' ? 'danger' : 'primary'}
                    loading={fixing === issue.kind}
                    disabled={fixing !== null}
                    onPress={() => onFix(issue)}
                  />
                )}
                {canHide && tip && (
                  <Button3D title={issue ? 'ไว้ก่อน' : 'เข้าใจแล้ว'} size="sm" variant="ghost" onPress={() => hideTip(tip)} />
                )}
              </View>
            )}
          </View>
        );
      })}

      {!permissionOff && (
        <View style={styles.test}>
          <Button3D title="ทดสอบเสียง" icon="bell-ringing" size="sm" variant="secondary" loading={testing} onPress={testSound} />
          {Platform.OS === 'android' && (
            <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>เบาไปให้เพิ่ม "เสียงปลุก" ของเครื่อง</Text>
          )}
        </View>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  box: {
    borderWidth: 1,
    borderRadius: radii.lg,
    padding: spacing.md,
    gap: spacing.md,
    marginBottom: spacing.lg,
  },
  item: { gap: spacing.sm },
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: spacing.sm },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, paddingLeft: 22 + spacing.sm },
  test: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
});
