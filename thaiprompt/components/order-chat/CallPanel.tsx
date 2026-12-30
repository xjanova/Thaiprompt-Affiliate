/**
 * 📞 จอสาย (เรียกเข้า / กำลังโทร / คุยอยู่) — ใช้ร่วมกันระหว่างแชทออเดอร์และการโทรสอบถามร้าน
 */

import React, { useEffect, useState } from 'react';
import { Modal, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { Button3D, Icon } from '@/components/ui';
import { palette, spacing, typography, useTheme, withAlpha } from '@/theme';
import type { CallState } from './useVoiceCall';

const clock = (seconds: number): string => {
  const s = Math.max(0, Math.round(seconds));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
};

interface Props {
  state: CallState;
  /** บรรทัดบนสุด เช่น "ออเดอร์ A-001" */
  about: string;
  /** เครื่องนี้รับสายได้ */
  usable: boolean;
  /** บอกเหตุผลเมื่อรับสายในแอปไม่ได้ */
  unusableText?: string;
  onAccept: () => void;
  onDecline: () => void;
  onHangup: () => void;
  onToggleMute: () => void;
  /** กดปุ่มย้อนกลับของเครื่องตอนสายเรียกเข้า (ไม่ส่ง = ปฏิเสธ) */
  onBackWhileRinging?: () => void;
}

export const CallPanel = ({
  state,
  about,
  usable,
  unusableText = 'แอปรุ่นนี้ยังรับสายในแอปไม่ได้ อัปเดตแอปเป็นรุ่นล่าสุด หรือรับสายบนเว็บ',
  onAccept,
  onDecline,
  onHangup,
  onToggleMute,
  onBackWhileRinging,
}: Props) => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const [now, setNow] = useState(Date.now());

  // นาฬิกาจับเวลาระหว่างคุย
  useEffect(() => {
    if (state.phase !== 'active') return undefined;
    setNow(Date.now());
    const t = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(t);
  }, [state.phase]);

  const peer = state.call?.peer ?? state.target;
  const status =
    state.phase === 'incoming' ? 'สายเรียกเข้า'
      : state.phase === 'preparing' ? 'กำลังเตรียมสาย…'
        : state.phase === 'outgoing' ? 'กำลังเรียกสาย…'
          : state.phase === 'connecting' ? 'กำลังเชื่อมต่อ…'
            : state.phase === 'active' ? clock(state.connectedAt ? (now - state.connectedAt) / 1000 : 0)
              : state.phase === 'ended' ? state.call?.status_text || 'วางสายแล้ว'
                : '';

  return (
    <Modal
      visible={state.phase !== 'idle'}
      transparent
      animationType="fade"
      onRequestClose={() => (state.phase === 'incoming' ? (onBackWhileRinging ?? onDecline)() : undefined)}
    >
      <View style={[styles.screen, { backgroundColor: colors.navyDeep, paddingTop: insets.top + spacing.xxxl, paddingBottom: insets.bottom + spacing.xxxl }]}>
        <Text style={[typography.caption, styles.center, { color: colors.onHeaderMuted }]}>โทรผ่านระบบ (ไม่เสียค่าโทร) · {about}</Text>
        <View style={[styles.avatar, { backgroundColor: withAlpha(palette.white, 0.12) }]}>
          <Icon name="phone" size={48} color={colors.goldLight} weight="fill" />
        </View>
        <Text style={[typography.serif, { color: colors.onHeader }]} numberOfLines={1}>{peer?.name ?? ''}</Text>
        <Text style={[typography.body, { color: colors.goldLight }]}>{peer?.role_label ?? ''}</Text>
        <Text accessibilityLiveRegion="polite" style={[typography.h2, styles.center, { color: colors.onHeader, marginTop: spacing.md }]}>{status}</Text>

        {state.phase === 'incoming' ? (
          <View style={styles.actions}>
            <Button3D title="ปฏิเสธ" variant="danger" icon="x" onPress={onDecline} style={styles.flex} />
            <Button3D title="รับสาย" variant="success" icon="phone" onPress={onAccept} disabled={!usable} style={styles.flex} />
          </View>
        ) : state.phase !== 'ended' ? (
          <View style={styles.actions}>
            <Button3D
              title={state.muted ? 'เปิดไมค์' : 'ปิดไมค์'}
              variant="secondary"
              icon="prohibit"
              onPress={onToggleMute}
              disabled={state.phase === 'preparing'}
              style={styles.flex}
            />
            <Button3D title="วางสาย" variant="danger" icon="x" onPress={onHangup} style={styles.flex} />
          </View>
        ) : null}
        {state.phase === 'incoming' && !usable && (
          <Text style={[typography.bodySm, styles.center, { color: colors.warning, marginTop: spacing.md }]}>{unusableText}</Text>
        )}
      </View>
    </Modal>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { textAlign: 'center' },
  screen: { flex: 1, alignItems: 'center', paddingHorizontal: spacing.xl, gap: spacing.xs },
  avatar: {
    width: 112,
    height: 112,
    borderRadius: 56,
    alignItems: 'center',
    justifyContent: 'center',
    marginVertical: spacing.xxl,
  },
  actions: { flexDirection: 'row', gap: spacing.md, marginTop: 'auto', alignSelf: 'stretch' },
});
