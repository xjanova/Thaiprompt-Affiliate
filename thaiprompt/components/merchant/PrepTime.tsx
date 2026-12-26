/**
 * PrepTime — ชิ้นส่วน "เวลาทำ" ของออเดอร์ตลาดไทยพร้อมฝั่งร้าน (2026-12-25)
 *
 * - PrepTimePicker  "ใช้เวลาทำกี่นาที" ปุ่มใหญ่ 10 / 15 / 20 → กดครั้งเดียว = รับออเดอร์ + เริ่มทำ + ตั้งเวลาเรียกไรเดอร์
 *                   (เวลาอื่น 5 / 30 / 40 และ "รับโดยไม่บอกเวลา" ซ่อนไว้หลังปุ่มเล็ก)
 * - PrepStatus      เหลือกี่นาที + เวลาเสร็จ + ระบบจะเรียกไรเดอร์กี่โมง + ปุ่มขอเวลาเพิ่ม / เรียกไรเดอร์เลย
 * - QueuedNotice    ปุ่มที่กดตอนเน็ตหลุด รอส่งให้อัตโนมัติ
 */

import React, { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Icon } from '@/components/ui';
import type { QueuedAction } from '@/services/actionQueue';
import type { FmSellerOrder } from '@/services/api/taladsodSellerApi';
import { useTheme, radii, spacing, toneColors, typography } from '@/theme';
import { lastClockOffset } from '@/utils/serverClock';
import { clockTh, prepCountdown } from './fmHelpers';

const MAIN_MINUTES = [10, 15, 20];
const MORE_MINUTES = [5, 30, 40];
/** กดขอเวลาเพิ่มครั้งละกี่นาที (ตรงกับค่าเริ่มต้นของ server) */
export const PREP_EXTEND_MINUTES = 5;

export interface PrepTimePickerProps {
  /** ชื่อเหนือปุ่ม */
  title?: string;
  onPick: (minutes: number) => unknown;
  /** ไม่บอกเวลา (ไม่ส่งมา = ไม่แสดง) */
  onSkip?: () => unknown;
  skipLabel?: string;
}

const MinuteButton: React.FC<{ minutes: number; main?: boolean; onPick: (minutes: number) => unknown }> = ({
  minutes,
  main = false,
  onPick,
}) => (
  <Button3D
    title={String(minutes)}
    variant={main ? 'primary' : 'secondary'}
    size={main ? 'lg' : 'md'}
    onPress={() => onPick(minutes)}
    accessibilityLabel={`ใช้เวลาทำ ${minutes} นาที`}
    style={styles.flex}
    textStyle={main ? styles.minutesMain : styles.minutesMore}
  />
);

export const PrepTimePicker: React.FC<PrepTimePickerProps> = ({ title = 'รับเลย ใช้เวลาทำกี่นาที', onPick, onSkip, skipLabel = 'รับโดยไม่บอกเวลา' }) => {
  const { colors } = useTheme();
  const [more, setMore] = useState(false);

  return (
    <View style={styles.picker}>
      <Text style={[typography.bodyStrong, styles.center, { color: colors.textStrong }]}>{title}</Text>
      <View style={styles.row}>
        {MAIN_MINUTES.map((m) => (
          <MinuteButton key={m} minutes={m} main onPick={onPick} />
        ))}
      </View>
      {more ? (
        <>
          <View style={styles.row}>
            {MORE_MINUTES.map((m) => (
              <MinuteButton key={m} minutes={m} onPick={onPick} />
            ))}
          </View>
          {!!onSkip && <Button3D title={skipLabel} variant="ghost" size="sm" onPress={onSkip} style={styles.self} />}
        </>
      ) : (
        <Button3D title="เวลาอื่น" variant="ghost" size="sm" onPress={() => setMore(true)} style={styles.self} />
      )}
    </View>
  );
};

export interface PrepStatusProps {
  order: FmSellerOrder;
  now?: number;
  onExtend: () => unknown;
  onCallRider: () => unknown;
  style?: object;
}

/** ไม่ได้บอกเวลาไว้ / ทำเสร็จแล้ว = ไม่แสดง */
export const PrepStatus: React.FC<PrepStatusProps> = ({ order, now, onExtend, onCallRider, style }) => {
  const { colors } = useTheme();
  const cooking = order.order_status === 'accepted' || order.order_status === 'preparing';
  const countdown = cooking ? prepCountdown(order.prep_due_at, now, lastClockOffset()) : null;
  if (!countdown) return null;

  const t = toneColors(countdown.tone, colors);
  return (
    <View style={[styles.status, { backgroundColor: t.bg }, style]}>
      <View style={styles.statusHead}>
        <Icon name="clock" size={20} color={t.fg} weight="fill" />
        <Text style={[typography.h3, styles.flex, { color: t.fg }]}>{countdown.text}</Text>
        <Text style={[typography.bodySm, { color: colors.text }]}>เสร็จ {clockTh(order.prep_due_at)}</Text>
      </View>
      {!!order.rider_call_at && (
        <Text style={[typography.bodySm, { color: colors.text }]}>ระบบจะเรียกไรเดอร์ให้ตอน {clockTh(order.rider_call_at)}</Text>
      )}
      {(order.can_extend_prep || order.can_call_rider_early) && (
        <View style={styles.wrapRow}>
          {order.can_extend_prep && (
            <Button3D
              title={`ขอเพิ่ม ${PREP_EXTEND_MINUTES} นาที`}
              icon="plus"
              variant="secondary"
              size="sm"
              onPress={onExtend}
              style={styles.half}
            />
          )}
          {order.can_call_rider_early && (
            <Button3D
              title="เรียกไรเดอร์"
              icon="moped"
              variant="secondary"
              size="sm"
              onPress={onCallRider}
              style={styles.half}
              accessibilityLabel="เรียกไรเดอร์เลย ไม่ต้องรอของเสร็จ"
            />
          )}
        </View>
      )}
    </View>
  );
};

/** ปุ่มที่กดไว้ตอนเน็ตหลุด — บอกว่าแอปจะส่งให้เอง และให้ยกเลิกได้ก่อนส่ง */
export const QueuedNotice: React.FC<{ item: QueuedAction; onCancel: () => unknown; style?: object }> = ({ item, onCancel, style }) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.status, { backgroundColor: colors.warningSoft }, style]} accessibilityLiveRegion="polite">
      <View style={styles.statusHead}>
        <Icon name="wifi-slash" size={20} color={colors.warning} />
        <View style={styles.flex}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รอเน็ตกลับมา แล้วแอปส่งให้เอง</Text>
          <Text style={[typography.bodySm, { color: colors.text }]}>{item.label}</Text>
        </View>
      </View>
      <Button3D title="ไม่ส่งแล้ว" variant="ghost" size="sm" onPress={onCancel} style={styles.self} />
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  self: { alignSelf: 'center' },
  center: { textAlign: 'center' },
  picker: { gap: spacing.sm },
  minutesMain: { fontSize: 24, lineHeight: 32 },
  minutesMore: { fontSize: 19, lineHeight: 26 },
  row: { flexDirection: 'row', gap: spacing.sm },
  // จอแคบมาก = ปุ่มเรียงลงบรรทัดใหม่ ข้อความไม่โดนตัด
  wrapRow: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  half: { flexGrow: 1, flexBasis: 130 },
  status: { borderRadius: radii.lg, padding: spacing.md, gap: spacing.sm },
  statusHead: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
});
