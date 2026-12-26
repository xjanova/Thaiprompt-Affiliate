/**
 * ช่องแสดงค่าพร้อมปุ่มคัดลอก — ใช้กับที่อยู่ส่งภาพ RTMPS และคีย์สตรีม
 *
 * - secret = true → ซ่อนไว้ก่อน (แสดง 4 ตัวท้าย) กดรูปตาเพื่อดู · ปุ่มคัดลอกใช้ได้โดยไม่ต้องเปิดดู
 * - การเปิด/ปิดดูให้ผู้เรียกคุม (revealed) — ผู้เรียกกันแคปหน้าจอระหว่างเปิดดูได้
 * - ⚠️ ห้าม log ค่า · ค่าอยู่ใน props/state ของหน้าจอเท่านั้น
 */

import React, { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import * as Clipboard from 'expo-clipboard';
import { Text } from '@/components/ui/Text';
import { Icon, resultHaptic, type IconName } from '@/components/ui';
import { useTheme, radii, spacing, typography } from '@/theme';

const COPIED_MS = 2000;

const maskValue = (value: string): string => {
  const tail = value.length > 4 ? value.slice(-4) : '';
  return `••••••••••${tail}`;
};

export interface SecretFieldProps {
  label: string;
  value: string;
  secret?: boolean;
  revealed?: boolean;
  onToggleReveal?: () => void;
  /** ข้อความใต้ช่อง */
  hint?: string;
  style?: StyleProp<ViewStyle>;
}

export const SecretField: React.FC<SecretFieldProps> = ({ label, value, secret = false, revealed = false, onToggleReveal, hint, style }) => {
  const { colors } = useTheme();
  const [copied, setCopied] = useState(false);
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      if (timerRef.current) clearTimeout(timerRef.current);
    };
  }, []);

  const copy = async () => {
    try {
      await Clipboard.setStringAsync(value);
    } catch {
      return;
    }
    if (!mountedRef.current) return;
    resultHaptic('success');
    setCopied(true);
    if (timerRef.current) clearTimeout(timerRef.current);
    timerRef.current = setTimeout(() => {
      timerRef.current = null;
      if (mountedRef.current) setCopied(false);
    }, COPIED_MS);
  };

  const shown = secret && !revealed ? maskValue(value) : value;

  return (
    <View style={style}>
      <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>{label}</Text>
      <View style={[styles.box, { backgroundColor: colors.inset, borderColor: colors.border }]}>
        <Text
          selectable={!secret || revealed}
          numberOfLines={secret && !revealed ? 1 : 3}
          style={[typography.bodySm, styles.value, { color: colors.textStrong }]}
        >
          {shown}
        </Text>
        {secret && onToggleReveal && (
          <SmallButton
            icon={revealed ? 'eye-slash' : 'eye'}
            label={revealed ? `ซ่อน${label}` : `ดู${label}`}
            onPress={onToggleReveal}
          />
        )}
        <SmallButton icon={copied ? 'check' : 'copy'} label={`คัดลอก${label}`} onPress={copy} active={copied} />
      </View>
      {copied ? (
        <Text style={[typography.caption, styles.hint, { color: colors.success }]} accessibilityLiveRegion="polite">
          คัดลอกแล้ว
        </Text>
      ) : hint ? (
        <Text style={[typography.caption, styles.hint, { color: colors.textFaint }]}>{hint}</Text>
      ) : null}
    </View>
  );
};

const SmallButton: React.FC<{ icon: IconName; label: string; onPress: () => void; active?: boolean }> = ({
  icon,
  label,
  onPress,
  active = false,
}) => {
  const { colors } = useTheme();
  return (
    <Pressable
      onPress={onPress}
      accessibilityRole="button"
      accessibilityLabel={label}
      hitSlop={4}
      style={({ pressed }) => [
        styles.btn,
        { backgroundColor: active ? colors.successSoft : colors.card, borderColor: colors.border, opacity: pressed ? 0.6 : 1 },
      ]}
    >
      <Icon name={icon} size={18} color={active ? colors.success : colors.textStrong} />
    </Pressable>
  );
};

const styles = StyleSheet.create({
  label: {
    fontWeight: '600',
    marginBottom: spacing.xs,
  },
  box: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderWidth: 1,
    borderRadius: radii.md,
    paddingLeft: spacing.md,
    paddingRight: spacing.xs,
    paddingVertical: spacing.xs,
    minHeight: 52,
  },
  value: {
    flex: 1,
    fontVariant: ['tabular-nums'],
  },
  btn: {
    width: 44,
    height: 44,
    borderRadius: radii.sm,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  hint: {
    marginTop: spacing.xs,
  },
});
