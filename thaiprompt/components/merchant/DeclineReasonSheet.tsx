/**
 * DeclineReasonSheet — แผ่นเลือกเหตุผลที่ร้านยกเลิกหรือไม่รับออเดอร์
 *
 * ใช้ร่วมกัน 3 ที่: ออเดอร์ร้าน e-commerce · ออเดอร์ตลาดไทยพร้อม · ชี้แจงเหตุผลในหน้าเรื่องที่แอดมินตรวจ
 * - ตัวเลือกมาจาก server (จำไว้ตลอดที่เปิดแอป) · โหลดไม่ได้ = ใช้ตัวเลือกสำรองรหัสเดียวกัน
 * - เลือกได้ข้อเดียว · "เหตุผลอื่น" ต้องพิมพ์เอง · ข้ออื่นพิมพ์เพิ่มหรือไม่ก็ได้
 * - ส่งไม่สำเร็จ = แผ่นยังเปิดอยู่ ของที่กรอกไว้ไม่หาย และแสดงข้อความจาก server เหนือปุ่ม
 * - ล้างของที่กรอกเมื่อเปิดให้ออเดอร์อื่น (targetKey เปลี่ยน) หรือส่งสำเร็จ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { selectionHaptic, type Button3DVariant } from '@/components/ui';
import { Field, FormSheet, NoticeBanner, RadioMark } from '@/components/shop';
import { useTheme, spacing, typography } from '@/theme';
import {
  buildDeclinePayload,
  declineSelectionError,
  getDeclineCatalogue,
  peekDeclineCatalogue,
  reasonLength,
  type DeclineCatalogue,
  type DeclinePayload,
} from '@/services/api/orderCasesApi';

/** ผลการส่ง: null = สำเร็จ · ข้อความ = ส่งไม่สำเร็จ แสดงในแผ่น */
export type DeclineSubmitResult = string | null;

export interface DeclineReasonSheetProps {
  visible: boolean;
  /** ออเดอร์หรือเรื่องที่กำลังกรอก (เปลี่ยน = เริ่มกรอกใหม่) */
  targetKey: string | number | null;
  title: string;
  description?: string;
  icon?: string;
  submitLabel: string;
  submitVariant?: Button3DVariant;
  cancelLabel?: string;
  /** ลูกค้าจ่ายเงินแล้ว → เตือนว่าแอดมินจะตรวจเหตุผล */
  isPaid?: boolean;
  onSubmit: (payload: DeclinePayload) => Promise<DeclineSubmitResult>;
  onClose: () => void;
}

export const DeclineReasonSheet: React.FC<DeclineReasonSheetProps> = ({
  visible,
  targetKey,
  title,
  description,
  icon = 'x-circle',
  submitLabel,
  submitVariant = 'danger',
  cancelLabel = 'ไม่ยกเลิก',
  isPaid = false,
  onSubmit,
  onClose,
}) => {
  const { colors } = useTheme();
  const [catalogue, setCatalogue] = useState<DeclineCatalogue>(peekDeclineCatalogue);
  const [code, setCode] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const busyRef = useRef(false);
  const mountedRef = useRef(true);
  const keyRef = useRef<string | number | null>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const reset = useCallback(() => {
    setCode(null);
    setText('');
    setError(null);
  }, []);

  // เปิดให้ออเดอร์อื่น = เริ่มใหม่ · เปิดใบเดิมซ้ำ = ของที่กรอกยังอยู่
  useEffect(() => {
    if (!visible || targetKey === null || keyRef.current === targetKey) return;
    keyRef.current = targetKey;
    reset();
  }, [visible, targetKey, reset]);

  // เปิดแผ่น → ขอตัวเลือกล่าสุด (ระหว่างรอใช้ตัวเลือกที่มีอยู่ก่อน ร้านไม่ต้องรอ)
  useEffect(() => {
    if (!visible) return undefined;
    let active = true;
    getDeclineCatalogue().then((next) => {
      if (!active) return;
      setCatalogue(next);
      // ตัวเลือกที่กดไว้หายไปจากรายการใหม่ → ให้เลือกใหม่
      setCode((prev) => (prev && next.reasons.some((r) => r.code === prev) ? prev : null));
    });
    return () => {
      active = false;
    };
  }, [visible]);

  const chosen = catalogue.reasons.find((r) => r.code === code) ?? null;
  const needsText = !!chosen?.needs_text;
  const problem = declineSelectionError({ code, text }, catalogue);
  const count = reasonLength(text);
  // เตือนเฉพาะตอนพิมพ์แล้วยังไม่ผ่าน (ช่องว่างใช้ข้อความแนะนำใต้ช่องแทน)
  const fieldError = chosen && count > 0 ? problem : null;

  const pick = (next: string) => {
    if (busyRef.current) return;
    selectionHaptic();
    setCode(next);
    setError(null);
  };

  const submit = async () => {
    if (busyRef.current) return;
    const payload = buildDeclinePayload({ code, text }, catalogue);
    if (!payload) {
      setError(problem);
      return;
    }
    busyRef.current = true;
    setBusy(true);
    setError(null);
    let failure: DeclineSubmitResult = 'ส่งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
    try {
      failure = await onSubmit(payload);
    } catch {
      // หน้าจอที่เรียกใช้พลาด → แสดงข้อความกลาง ของที่กรอกยังอยู่
    }
    busyRef.current = false;
    if (!mountedRef.current) return;
    setBusy(false);
    if (failure === null) {
      keyRef.current = null;
      reset();
    } else {
      setError(failure);
    }
  };

  return (
    <FormSheet
      visible={visible}
      icon={icon}
      title={title}
      description={description}
      submitLabel={submitLabel}
      submitVariant={submitVariant}
      submitDisabled={!!problem}
      onSubmit={submit}
      busy={busy}
      error={error}
      cancelLabel={cancelLabel}
      onClose={onClose}
    >
      {isPaid && <NoticeBanner tone="warning" text={catalogue.paid_warning} style={styles.warning} />}

      <View accessibilityRole="radiogroup" accessibilityLabel="เหตุผล" style={styles.options}>
        {catalogue.reasons.map((r) => {
          const selected = r.code === code;
          return (
            <Pressable
              key={r.code}
              onPress={() => pick(r.code)}
              disabled={busy}
              accessibilityRole="radio"
              accessibilityLabel={r.label}
              accessibilityState={{ checked: selected, disabled: busy }}
              style={({ pressed }) => [
                styles.option,
                {
                  backgroundColor: selected ? colors.goldSoft : colors.card,
                  borderColor: selected ? colors.gold : colors.border,
                  opacity: busy ? 0.6 : pressed ? 0.85 : 1,
                },
              ]}
            >
              <RadioMark selected={selected} />
              <Text style={[typography.bodySm, styles.optionText, { color: selected ? colors.textStrong : colors.text }]}>
                {r.label}
              </Text>
            </Pressable>
          );
        })}
      </View>

      {!!chosen && (
        <Field
          label={needsText ? 'บอกเหตุผล' : 'รายละเอียดเพิ่มเติม (ไม่บังคับ)'}
          required={needsText}
          value={text}
          onChangeText={(value) => {
            setText(value);
            setError(null);
          }}
          editable={!busy}
          multiline
          maxLength={catalogue.max_text}
          placeholder="เล่าสั้นๆ ให้ลูกค้าและแอดมินเข้าใจ"
          error={fieldError}
          hint={`${needsText ? `อย่างน้อย ${catalogue.min_text} ตัวอักษร · ` : ''}${count}/${catalogue.max_text}`}
        />
      )}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  warning: {
    marginTop: spacing.md,
  },
  options: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  option: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 44,
    maxWidth: '100%',
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  optionText: {
    flexShrink: 1,
    fontWeight: '600',
  },
});

export default DeclineReasonSheet;
