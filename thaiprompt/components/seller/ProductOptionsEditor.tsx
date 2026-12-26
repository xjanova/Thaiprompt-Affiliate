/**
 * ตัวแก้ไขตัวเลือกสินค้า (สี / ขนาด) ในแอปร้านค้า — กติกาเดียวกับฟอร์มเว็บ (ProductVariantService)
 *
 * - ไม่เกิน 2 กลุ่ม · กลุ่มละไม่เกิน 20 ค่า · รวมไม่เกิน 100 แบบ
 * - แต่ละแบบมีราคา สต็อก SKU และเปิด/ปิดขายของตัวเอง
 * - ส่ง server เป็น variants_json (optionsToJson) · server ตรวจซ้ำทุกช่อง
 * - orig_stock = สต็อกตอนเปิดหน้า → server ไม่เขียนทับยอดที่ขายไประหว่างแก้ไข
 */

import React, { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Chip } from '@/components/ui';
import { Field } from '@/components/shop';
import { ToggleRow } from './SellerKit';
import { useTheme, spacing, typography } from '@/theme';
import {
  MAX_OPTION_GROUPS,
  MAX_OPTION_VALUES,
  rebuildRows,
  type OptionGroupState,
  type OptionRowState,
  type OptionsState,
} from './productOptions';

export interface ProductOptionsEditorProps {
  value: OptionsState;
  onChange: (next: OptionsState) => void;
  /** ราคาร้านของสินค้าหลัก (ใช้เป็นราคาเริ่มต้นของแบบใหม่) */
  defaultPrice: string;
  disabled?: boolean;
  error?: string | null;
}

export const ProductOptionsEditor: React.FC<ProductOptionsEditorProps> = ({ value, onChange, defaultPrice, disabled, error }) => {
  const { colors } = useTheme();
  const [drafts, setDrafts] = useState<string[]>([]);

  const update = (groups: OptionGroupState[], enabled = value.enabled) =>
    onChange({ enabled, groups, rows: rebuildRows(groups, value.rows, defaultPrice) });

  const toggle = (enabled: boolean) => {
    const groups = enabled && value.groups.length === 0 ? [{ name: '', values: [] }] : value.groups;
    update(groups, enabled);
  };

  const setGroupName = (gi: number, name: string) =>
    onChange({ ...value, groups: value.groups.map((g, i) => (i === gi ? { ...g, name: name.slice(0, 30) } : g)) });

  const addValue = (gi: number) => {
    const raw = (drafts[gi] ?? '').trim();
    if (!raw) return;
    const group = value.groups[gi];
    const values = [...group.values];
    raw
      .split(',')
      .map((v) => v.trim().slice(0, 40))
      .filter(Boolean)
      .forEach((v) => {
        if (values.length < MAX_OPTION_VALUES && !values.some((x) => x.toLowerCase() === v.toLowerCase())) values.push(v);
      });
    setDrafts((prev) => prev.map((d, i) => (i === gi ? '' : d)));
    update(value.groups.map((g, i) => (i === gi ? { ...g, values } : g)));
  };

  const removeValue = (gi: number, vi: number) =>
    update(value.groups.map((g, i) => (i === gi ? { ...g, values: g.values.filter((_, j) => j !== vi) } : g)));

  const addGroup = () => {
    if (value.groups.length >= MAX_OPTION_GROUPS) return;
    update([...value.groups, { name: '', values: [] }]);
  };

  const removeGroup = (gi: number) => {
    setDrafts((prev) => prev.filter((_, i) => i !== gi));
    update(value.groups.filter((_, i) => i !== gi));
  };

  const setRow = (key: string, patch: Partial<OptionRowState>) =>
    onChange({ ...value, rows: value.rows.map((r) => (r.key === key ? { ...r, ...patch } : r)) });

  const fillPrice = () => {
    if (!defaultPrice.trim()) return;
    onChange({ ...value, rows: value.rows.map((r) => ({ ...r, price: defaultPrice })) });
  };

  return (
    <View>
      <ToggleRow
        icon="list"
        title="ใช้ตัวเลือกสินค้า"
        description="เช่น สี หรือ ขนาด ลูกค้าเลือกก่อนกดซื้อ แต่ละแบบตั้งราคาและสต็อกแยกได้"
        value={value.enabled}
        disabled={disabled}
        onValueChange={toggle}
      />
      {!!error && (
        <Text style={[typography.bodySm, styles.gap, { color: colors.danger }]} accessibilityRole="alert">
          {error}
        </Text>
      )}

      {value.enabled && (
        <View style={styles.body}>
          {value.groups.map((group, gi) => (
            <View key={gi} style={[styles.group, { backgroundColor: colors.inset }]}>
              <Field
                label={`ชื่อกลุ่มที่ ${gi + 1}`}
                value={group.name}
                onChangeText={(v) => setGroupName(gi, v)}
                placeholder={gi === 0 ? 'เช่น สี' : 'เช่น ขนาด'}
                editable={!disabled}
                maxLength={30}
              />
              {group.values.length > 0 && (
                <View style={styles.chips}>
                  {group.values.map((v, vi) => (
                    <Chip
                      key={`${v}-${vi}`}
                      label={`${v}  ✕`}
                      size="sm"
                      disabled={disabled}
                      accessibilityLabel={`ลบตัวเลือก ${v}`}
                      onPress={() => removeValue(gi, vi)}
                    />
                  ))}
                </View>
              )}
              <View style={styles.addRow}>
                <View style={styles.flex}>
                  <Field
                    label="ตัวเลือกใหม่"
                    value={drafts[gi] ?? ''}
                    onChangeText={(v) => setDrafts((prev) => {
                      const next = [...prev];
                      next[gi] = v;
                      return next;
                    })}
                    onSubmitEditing={() => addValue(gi)}
                    placeholder="พิมพ์แล้วกดเพิ่ม เช่น แดง"
                    editable={!disabled}
                    returnKeyType="done"
                    maxLength={200}
                  />
                </View>
                <Button3D title="เพิ่ม" size="sm" variant="secondary" disabled={disabled} onPress={() => addValue(gi)} style={styles.addBtn} />
              </View>
              <Button3D title="ลบกลุ่มนี้" icon="trash" size="sm" variant="ghost" disabled={disabled} onPress={() => removeGroup(gi)} />
            </View>
          ))}

          {value.groups.length < MAX_OPTION_GROUPS && (
            <Button3D title="เพิ่มกลุ่มตัวเลือก" icon="plus" size="sm" variant="secondary" disabled={disabled} onPress={addGroup} />
          )}

          {value.rows.length > 0 && (
            <View style={styles.rows}>
              <View style={styles.rowsHead}>
                <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>
                  {`ราคาและสต็อกของแต่ละแบบ (${value.rows.length} แบบ)`}
                </Text>
                <Button3D title="ใช้ราคาร้านทุกแบบ" size="sm" variant="ghost" disabled={disabled || !defaultPrice.trim()} onPress={fillPrice} />
              </View>
              {value.rows.map((row) => (
                <View key={row.key} style={[styles.row, { borderColor: colors.border, opacity: row.active ? 1 : 0.6 }]}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{row.values.join(' / ')}</Text>
                  <View style={styles.rowFields}>
                    <View style={styles.flex}>
                      <Field
                        label="ราคาร้าน (บาท)"
                        value={row.price}
                        onChangeText={(v) => setRow(row.key, { price: v.replace(/[^0-9.]/g, '').slice(0, 12) })}
                        keyboardType="decimal-pad"
                        editable={!disabled}
                      />
                    </View>
                    <View style={styles.flex}>
                      <Field
                        label="สต็อก"
                        value={row.stock}
                        onChangeText={(v) => setRow(row.key, { stock: v.replace(/[^0-9]/g, '').slice(0, 7) })}
                        keyboardType="number-pad"
                        editable={!disabled}
                      />
                    </View>
                  </View>
                  <Field
                    label="SKU (ว่าง = สร้างให้)"
                    value={row.sku}
                    onChangeText={(v) => setRow(row.key, { sku: v.slice(0, 100) })}
                    autoCapitalize="characters"
                    editable={!disabled}
                  />
                  <ToggleRow
                    icon="storefront"
                    title="เปิดขายแบบนี้"
                    value={row.active}
                    disabled={disabled}
                    onValueChange={(v) => setRow(row.key, { active: v })}
                  />
                </View>
              ))}
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                สต็อกรวมของสินค้าคำนวณจากแบบที่เปิดขาย ราคาบนการ์ดสินค้าแสดงราคาต่ำสุด
              </Text>
            </View>
          )}
        </View>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  gap: { marginTop: spacing.sm },
  body: { marginTop: spacing.md, gap: spacing.md },
  group: { borderRadius: 16, padding: spacing.md, gap: spacing.sm },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs },
  addRow: { flexDirection: 'row', alignItems: 'flex-end', gap: spacing.sm },
  addBtn: { marginBottom: spacing.xs },
  rows: { gap: spacing.sm },
  rowsHead: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  row: { borderWidth: 1, borderRadius: 16, padding: spacing.md, gap: spacing.xs },
  rowFields: { flexDirection: 'row', gap: spacing.sm },
});
