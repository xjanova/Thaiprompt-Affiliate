/**
 * RiderBoostSheet — แผ่นเลือกขนาดของ + โบนัสไรเดอร์ (2026-12-16)
 *
 * เจ้าของ: "ถ้าเป็นของชิ้นใหญ่ ผู้ให้ส่งต้องกดเพิ่มโบนัสให้เอง ไม่งั้นอาจไม่มีไรเดอร์รับงาน"
 *
 * ใช้ 2 แบบ (ทั้งร้านค้าและร้านตลาดไทยพร้อม):
 *   - mode="request" ตอนเรียกไรเดอร์ / กดพร้อมส่ง → ส่ง package_size + rider_bonus ไปกับคำสั่งเดิม
 *   - mode="boost"   ระหว่างรอไรเดอร์ → คำสั่ง boost_rider (ระบบแจ้งไรเดอร์ใหม่ด้วยรายได้ใหม่)
 *
 * ตัวเลข (เพดาน/โบนัสปัจจุบัน/โบนัสแนะนำ) มาจาก server (rider_boost) ทั้งหมด — แอปไม่คำนวณเงินเอง
 * โบนัส = ยอดรวมที่ต้องการ ลดต่ำกว่าเดิมไม่ได้ · หักจากรายได้ร้านตอนแบ่งเงิน
 */

import React, { useEffect, useMemo, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Chip, formatBaht } from '@/components/ui';
import { Field, FormSheet } from '@/components/shop';
import type { RiderBoostOptions, StoreRiderCandidates } from '@/services/api/merchantApi';
import type { ApiResult } from '@/services/api/client';
import type { CustomerRiderLock } from '@/services/api/riderSocialApi';
import { useTheme, spacing, typography } from '@/theme';
import { RiderPickerSection, type RiderPickValue } from './RiderPickerSection';
import { RiderWeightSection, heavyBudgetBlocked, heavyRequiredBonus, parseKg } from './RiderWeightSection';

export interface RiderBoostChoice {
  package_size: string;
  /** ไม่ส่ง = ไม่เปลี่ยนโบนัส (ออเดอร์ที่เพิ่มโบนัสไม่ได้) */
  rider_bonus?: number;
  /** (2026-12-19) วิธีเรียก — ส่งเมื่อส่ง orderId มา (ร้านค้า + ตลาดไทยพร้อมตั้งแต่ 2026-12-20) */
  rider_pick?: 'nearby' | 'rider';
  pick_rider_id?: number;
  /** (2026-12-20) น้ำหนักรวมที่ร้านกรอก (กก.) — ส่งเฉพาะ mode request · ของหนักต้องตั้งโบนัส ≥ ค่าของหนัก */
  package_weight_kg?: number;
}

/** โบนัสที่ให้ต้องเริ่มที่ ฿10 (เจ้าของ 2026-12-19: เงินที่ตั้งเริ่มที่ 10 บาท) — 0 = ไม่ให้ */
const MIN_BONUS = 10;
const BONUS_CHIPS = [10, 20, 30, 50, 100];

export interface RiderBoostSheetProps {
  visible: boolean;
  mode: 'request' | 'boost';
  options: RiderBoostOptions | null | undefined;
  busy?: boolean;
  /** ชื่อปุ่ม/หัวข้อแบบกำหนดเอง (เช่น ตลาดไทยพร้อม "พร้อมส่ง + เรียกไรเดอร์") */
  title?: string;
  submitLabel?: string;
  /** ส่งมา (mode request) = แสดงส่วน "เลือกไรเดอร์" */
  orderId?: number;
  /** 💛 ลูกค้าล็อกไรเดอร์คนโปรดไว้ (จากรายละเอียดออเดอร์) */
  customerLock?: CustomerRiderLock | null;
  /** โหลดรายชื่อไรเดอร์ (ตลาดไทยพร้อมส่งเส้นของตัวเอง · ไม่ส่ง = ร้านค้า) */
  loadCandidates?: (orderId: number) => Promise<ApiResult<StoreRiderCandidates>>;
  /** เลือกแค่วิธีเรียกไรเดอร์ (ไม่ถามขนาดของ/โบนัส — เช่น ตลาดไทยพร้อม "เรียกไรเดอร์ใหม่") */
  pickOnly?: boolean;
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
  orderId,
  customerLock = null,
  loadCandidates,
  pickOnly = false,
  onSubmit,
  onClose,
}) => {
  const { colors } = useTheme();
  const current = Math.round(options?.current_bonus ?? 0);
  const max = Math.round(options?.max_bonus ?? current);
  // เลือกแค่วิธีเรียก = ไม่แตะโบนัส/ขนาดของ
  const canBoost = !pickOnly && !!options?.can_boost;

  const [size, setSize] = useState<string>('small');
  const [bonusText, setBonusText] = useState('');
  const [pick, setPick] = useState<RiderPickValue>({ rider_pick: 'nearby' });
  const [pickReady, setPickReady] = useState(true);
  const [weightText, setWeightText] = useState('');
  const weight = options?.weight ?? null;
  const showPicker = mode === 'request' && !!orderId;

  // เปิดแผ่นใหม่ทุกครั้ง = เริ่มจากค่าปัจจุบันของ server (ไม่ค้างค่าที่พิมพ์ไว้รอบก่อน)
  useEffect(() => {
    if (!visible) return;
    setSize(String(options?.package_size || 'small'));
    setBonusText(current > 0 ? String(current) : '');
    setWeightText(options?.weight?.entered_weight_kg ? String(options.weight.entered_weight_kg) : '');
  }, [visible, options?.package_size, current, options?.weight?.entered_weight_kg]);

  const sizes = options?.sizes ?? [];
  const bonus = toAmount(bonusText) ?? 0;
  // ⚖️ ค่าของหนัก (2026-12-20): บังคับเมื่อออเดอร์หักเงินร้านได้ (canBoost) — server ตรวจซ้ำ
  const enteredKg = mode === 'request' ? parseKg(weightText) : null;
  //   บังคับเฉพาะตอนเรียกไรเดอร์ (server บังคับที่จุดเดียวกัน) — ระหว่างรอไรเดอร์แสดงอย่างเดียว
  const heavyRequired = canBoost && mode === 'request' ? Math.ceil(heavyRequiredBonus(weight, enteredKg)) : 0;
  const minBonus = Math.max(current, heavyRequired);
  const maxBonus = Math.max(max, heavyRequired);
  // รายได้ร้านไม่พอจ่ายค่าของหนัก → server ปฏิเสธแน่นอน ปิดปุ่มไว้ (ข้อความอยู่ใน RiderWeightSection)
  const heavyBlocked = mode === 'request' && heavyBudgetBlocked(weight, enteredKg);

  // น้ำหนักเพิ่มจนต้องจ่ายค่าของหนัก → เติมโบนัสขั้นต่ำให้เลย (ร้านเพิ่มเองต่อได้)
  useEffect(() => {
    if (!visible || heavyRequired <= 0) return;
    setBonusText((prev) => ((toAmount(prev) ?? 0) < heavyRequired ? String(heavyRequired) : prev));
  }, [visible, heavyRequired]);

  const pickSize = (value: string) => {
    setSize(value);
    const hint = sizes.find((s) => s.value === value)?.suggested_bonus ?? 0;
    const suggested = Math.min(Math.round(hint), maxBonus);
    // โบนัสใหม่ต้องเริ่มที่ ฿10 — คำแนะนำที่ต่ำกว่านั้นไม่เติมให้ (ไม่งั้นปุ่มยืนยันติด error)
    if (canBoost && suggested >= MIN_BONUS && suggested > bonus) setBonusText(String(suggested));
  };

  const error = useMemo(() => {
    if (!canBoost) return null;
    if (bonus < current) return `ลดโบนัสให้ต่ำกว่าเดิม (${formatBaht(current)}) ไม่ได้`;
    if (heavyRequired > 0 && bonus < heavyRequired) return `ของหนักต้องให้โบนัสอย่างน้อย ${formatBaht(heavyRequired)}`;
    if (bonus !== current && bonus > 0 && bonus < MIN_BONUS) return `ให้โบนัสเริ่มที่ ${formatBaht(MIN_BONUS)} (ใส่ 0 ถ้าไม่ให้)`;
    if (bonus > maxBonus) return `ตั้งได้สูงสุด ${formatBaht(maxBonus)}`;
    return null;
  }, [bonus, canBoost, current, maxBonus, heavyRequired]);

  const sizeChanged = size !== String(options?.package_size || 'small');
  const nothingChanged = mode === 'boost' && !sizeChanged && bonus === current;

  const submit = () =>
    onSubmit({
      package_size: size,
      ...(canBoost ? { rider_bonus: bonus } : {}),
      ...(mode === 'request' && enteredKg !== null ? { package_weight_kg: enteredKg } : {}),
      ...(showPicker ? pick : {}),
    });

  return (
    <FormSheet
      visible={visible}
      icon={mode === 'boost' ? 'coins' : 'moped'}
      title={title || (mode === 'boost' ? 'เพิ่มโบนัสไรเดอร์' : 'เรียกไรเดอร์')}
      description={
        mode === 'boost'
          ? 'ยังไม่มีไรเดอร์รับงาน? เพิ่มโบนัสแล้วระบบจะแจ้งไรเดอร์ใกล้ร้านอีกรอบด้วยรายได้ใหม่'
          : pickOnly
            ? 'เลือกวิธีเรียกไรเดอร์: แจ้งทุกคนที่ว่างใกล้ร้าน หรือเลือกไรเดอร์เอง'
            : 'บอกขนาดของให้ไรเดอร์รู้ก่อนรับงาน ของชิ้นใหญ่/หนักควรเพิ่มโบนัส ไม่งั้นอาจไม่มีไรเดอร์รับ'
      }
      submitLabel={submitLabel || (mode === 'boost' ? 'เพิ่มโบนัส' : 'เรียกไรเดอร์')}
      submitDisabled={!!error || heavyBlocked || nothingChanged || (mode === 'boost' && !canBoost && !sizeChanged) || (showPicker && !pickReady)}
      onSubmit={submit}
      busy={busy}
      cancelLabel="ปิด"
      onClose={onClose}
    >
      {!pickOnly && <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>ขนาดของ</Text>}
      <View style={styles.chipWrap}>
        {!pickOnly && sizes.map((s) => (
          <Chip
            key={String(s.value)}
            label={s.suggested_bonus > 0 ? `${s.label} · แนะนำ ${formatBaht(s.suggested_bonus)}` : s.label}
            size="sm"
            selected={size === s.value}
            onPress={() => pickSize(String(s.value))}
          />
        ))}
      </View>

      {!!weight && (
        <RiderWeightSection
          weight={weight}
          editable={mode === 'request'}
          enforced={(canBoost || !!weight.enforceable) && mode === 'request'}
          weightText={weightText}
          onChangeWeight={setWeightText}
        />
      )}

      {canBoost ? (
        <Field
          label="โบนัสให้ไรเดอร์ (บาท)"
          value={bonusText}
          onChangeText={(t) => setBonusText(t.replace(/[^0-9]/g, '').slice(0, 5))}
          keyboardType="number-pad"
          placeholder="0"
          error={error}
          hint={`เริ่มที่ ${formatBaht(Math.max(MIN_BONUS, minBonus))} · สูงสุด ${formatBaht(maxBonus)} · หักจากรายได้ร้านตอนแบ่งเงิน${current > 0 ? ` · ตอนนี้ ${formatBaht(current)}` : ''}`}
        />
      ) : (
        !pickOnly &&
        !!options?.boost_reason && (
          <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>{options.boost_reason}</Text>
        )
      )}

      {canBoost && (
        <View style={styles.chipWrap}>
          {BONUS_CHIPS.filter((c) => c >= minBonus && c <= maxBonus).map((c) => (
            <Chip key={c} label={formatBaht(c)} size="sm" selected={bonus === c} onPress={() => setBonusText(String(c))} />
          ))}
        </View>
      )}

      {showPicker && (
        <RiderPickerSection
          orderId={orderId as number}
          visible={visible}
          customerLock={customerLock}
          loadCandidates={loadCandidates}
          onManageRiders={() => {
            if (busy) return;
            // แผ่นนี้เป็น Modal ทับหน้าจอ → ปิดก่อนแล้วค่อยเปิดหน้าไรเดอร์ของร้าน (iOS ต้องรอ Modal ปิดสนิท)
            onClose();
            setTimeout(() => router.push('/merchant/riders' as never), 350);
          }}
          onChange={(value, ready) => {
            setPick(value);
            setPickReady(ready);
          }}
        />
      )}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  gapTop: { marginTop: spacing.sm },
  chipWrap: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginTop: spacing.xs },
});
