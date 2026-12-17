/**
 * RiderBoostSheet — แผ่นเลือกขนาดของ + โบนัสไรเดอร์ (2026-12-16)
 *
 * เจ้าของ: "ถ้าเป็นของชิ้นใหญ่ ผู้ให้ส่งต้องกดเพิ่มโบนัสให้เอง ไม่งั้นอาจไม่มีไรเดอร์รับงาน"
 *
 * ใช้ 2 แบบ (ทั้งร้านค้าและร้านตลาดสด):
 *   - mode="request" ตอนเรียกไรเดอร์ / กดพร้อมส่ง → ส่ง package_size + rider_bonus ไปกับคำสั่งเดิม
 *   - mode="boost"   ระหว่างรอไรเดอร์ → คำสั่ง boost_rider (ระบบแจ้งไรเดอร์ใหม่ด้วยรายได้ใหม่)
 *
 * ตัวเลข (เพดาน/โบนัสปัจจุบัน/โบนัสแนะนำ) มาจาก server (rider_boost) ทั้งหมด — แอปไม่คำนวณเงินเอง
 * โบนัส = ยอดรวมที่ต้องการ ลดต่ำกว่าเดิมไม่ได้ · หักจากรายได้ร้านตอนแบ่งเงิน
 */

import React, { useEffect, useMemo, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Chip, formatBaht } from '@/components/ui';
import { Field, FormSheet } from '@/components/shop';
import type { RiderBoostOptions } from '@/services/api/merchantApi';
import { useTheme, spacing, typography } from '@/theme';

export interface RiderBoostChoice {
  package_size: string;
  /** ไม่ส่ง = ไม่เปลี่ยนโบนัส (ออเดอร์ที่เพิ่มโบนัสไม่ได้) */
  rider_bonus?: number;
}

export interface RiderBoostSheetProps {
  visible: boolean;
  mode: 'request' | 'boost';
  options: RiderBoostOptions | null | undefined;
  busy?: boolean;
  /** ชื่อปุ่ม/หัวข้อแบบกำหนดเอง (เช่น ตลาดสด "พร้อมส่ง + เรียกไรเดอร์") */
  title?: string;
  submitLabel?: string;
  onSubmit: (choice: RiderBoostChoice) => unknown;
  onClose: () => void;
}

const toAmount = (text: string): number | null => {
  const cleaned = text.replace(/[^0-9.]/g, '');
  if (!cleaned) return null;
  const value = Number(cleaned);
  return Number.isFinite(value) ? Math.round(value) : null;
};

export const RiderBoostSheet: React.FC<RiderBoostSheetProps> = ({
  visible,
  mode,
  options,
  busy = false,
  title,
  submitLabel,
  onSubmit,
  onClose,
}) => {
  const { colors } = useTheme();
  const current = Math.round(options?.current_bonus ?? 0);
  const max = Math.round(options?.max_bonus ?? current);
  const canBoost = !!options?.can_boost;

  const [size, setSize] = useState<string>('small');
  const [bonusText, setBonusText] = useState('');

  // เปิดแผ่นใหม่ทุกครั้ง = เริ่มจากค่าปัจจุบันของ server (ไม่ค้างค่าที่พิมพ์ไว้รอบก่อน)
  useEffect(() => {
    if (!visible) return;
    setSize(String(options?.package_size || 'small'));
    setBonusText(current > 0 ? String(current) : '');
  }, [visible, options?.package_size, current]);

  const sizes = options?.sizes ?? [];
  const bonus = toAmount(bonusText) ?? 0;

  const pickSize = (value: string) => {
    setSize(value);
    const hint = sizes.find((s) => s.value === value)?.suggested_bonus ?? 0;
    const suggested = Math.min(Math.round(hint), max);
    if (canBoost && suggested > bonus) setBonusText(String(suggested));
  };

  const error = useMemo(() => {
    if (!canBoost) return null;
    if (bonus < current) return `ลดโบนัสให้ต่ำกว่าเดิม (${formatBaht(current)}) ไม่ได้`;
    if (bonus > max) return `ตั้งได้สูงสุด ${formatBaht(max)}`;
    return null;
  }, [bonus, canBoost, current, max]);

  const sizeChanged = size !== String(options?.package_size || 'small');
  const nothingChanged = mode === 'boost' && !sizeChanged && bonus === current;

  const submit = () =>
    onSubmit({
      package_size: size,
      ...(canBoost ? { rider_bonus: bonus } : {}),
    });

  return (
    <FormSheet
      visible={visible}
      icon={mode === 'boost' ? 'coins' : 'moped'}
      title={title || (mode === 'boost' ? 'เพิ่มโบนัสไรเดอร์' : 'เรียกไรเดอร์')}
      description={
        mode === 'boost'
          ? 'ยังไม่มีไรเดอร์รับงาน? เพิ่มโบนัสแล้วระบบจะแจ้งไรเดอร์ใกล้ร้านอีกรอบด้วยรายได้ใหม่'
          : 'บอกขนาดของให้ไรเดอร์รู้ก่อนรับงาน ของชิ้นใหญ่/หนักควรเพิ่มโบนัส ไม่งั้นอาจไม่มีไรเดอร์รับ'
      }
      submitLabel={submitLabel || (mode === 'boost' ? 'เพิ่มโบนัส' : 'เรียกไรเดอร์')}
      submitDisabled={!!error || nothingChanged || (mode === 'boost' && !canBoost && !sizeChanged)}
      onSubmit={submit}
      busy={busy}
      cancelLabel="ปิด"
      onClose={onClose}
    >
      <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>ขนาดของ</Text>
      <View style={styles.chipWrap}>
        {sizes.map((s) => (
          <Chip
            key={String(s.value)}
            label={s.suggested_bonus > 0 ? `${s.label} · แนะนำ ${formatBaht(s.suggested_bonus)}` : s.label}
            size="sm"
            selected={size === s.value}
            onPress={() => pickSize(String(s.value))}
          />
        ))}
      </View>

      {canBoost ? (
        <Field
          label="โบนัสให้ไรเดอร์ (บาท)"
          value={bonusText}
          onChangeText={(t) => setBonusText(t.replace(/[^0-9]/g, '').slice(0, 5))}
          keyboardType="number-pad"
          placeholder="0"
          error={error}
          hint={`สูงสุด ${formatBaht(max)} · หักจากรายได้ร้านตอนแบ่งเงิน${current > 0 ? ` · ตอนนี้ ${formatBaht(current)}` : ''}`}
        />
      ) : (
        !!options?.boost_reason && (
          <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>{options.boost_reason}</Text>
        )
      )}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  gapTop: { marginTop: spacing.sm },
  chipWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginTop: spacing.xs },
});
