/**
 * เลือกว่าบัญชีรับเงินนี้ใช้กับกระเป๋าใบไหน (กติกาเดียวกับหน้าเว็บ)
 *
 * value: null = ใช้บัญชีเดียวกันทั้งหมด · [] = ปิด "ทั้งหมด" แล้วแต่ยังไม่เลือกสักใบ (ห้ามส่ง เพราะ server นับว่าทุกใบ)
 */

import React from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Icon, selectionHaptic } from '@/components/ui';
import { OWN_WALLETS, OWN_WALLET_LABELS, type OwnWallet } from '@/services/api/accountApi';
import { useTheme, radii, spacing, typography } from '@/theme';

export const PICK_WALLET_ERROR = 'เลือกอย่างน้อย 1 กระเป๋า';

const CheckRow = ({ label, checked, onPress }: { label: string; checked: boolean; onPress: () => void }) => {
  const { colors } = useTheme();
  return (
    <Pressable
      onPress={() => {
        selectionHaptic();
        onPress();
      }}
      accessibilityRole="checkbox"
      accessibilityState={{ checked }}
      accessibilityLabel={label}
      style={({ pressed }) => [styles.row, pressed && styles.pressed]}
    >
      <View
        style={[
          styles.box,
          { borderColor: checked ? colors.gold : colors.border, backgroundColor: checked ? colors.gold : colors.card },
        ]}
      >
        {checked && <Icon name="check" size={13} color={colors.textOnGold} weight="bold" />}
      </View>
      <Text style={[typography.body, styles.label, { color: colors.textStrong }]}>{label}</Text>
    </Pressable>
  );
};

export const AccountWalletsPicker = ({
  value,
  current,
  onChange,
}: {
  value: OwnWallet[] | null;
  /** กระเป๋าที่เปิดอยู่ — ติ๊กไว้ให้ก่อนเมื่อเลิกใช้ "ทั้งหมด" */
  current: OwnWallet;
  onChange: (next: OwnWallet[] | null) => void;
}) => {
  const { colors } = useTheme();
  return (
    <View style={styles.wrap}>
      <Text style={[typography.caption, styles.title, { color: colors.textMuted }]}>รับเงินจากกระเป๋าไหน</Text>
      <View style={[styles.list, { backgroundColor: colors.inset, borderColor: colors.border }]}>
        <CheckRow label="ใช้บัญชีเดียวกันทั้งหมด" checked={value === null} onPress={() => onChange(value === null ? [current] : null)} />
        {value !== null &&
          OWN_WALLETS.map((type) => (
            <CheckRow
              key={type}
              label={OWN_WALLET_LABELS[type]}
              checked={value.includes(type)}
              onPress={() => onChange(value.includes(type) ? value.filter((t) => t !== type) : [...value, type])}
            />
          ))}
      </View>
      {value !== null && (
        <Text style={[typography.micro, { color: colors.textFaint }]}>บัญชีนี้จะใช้ถอนได้เฉพาะกระเป๋าที่ติ๊ก</Text>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  wrap: { marginTop: spacing.md, gap: spacing.xs },
  title: { fontWeight: '600' },
  list: { borderWidth: 1, borderRadius: radii.md, overflow: 'hidden' },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, minHeight: 46, paddingHorizontal: spacing.md },
  box: { width: 22, height: 22, borderRadius: 6, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
  label: { flex: 1 },
  pressed: { opacity: 0.7 },
});
