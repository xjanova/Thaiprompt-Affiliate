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

export const MAX_OPTION_GROUPS = 2;
export const MAX_OPTION_VALUES = 20;
export const MAX_OPTION_ROWS = 100;

export interface OptionGroupState {
  name: string;
  values: string[];
}

export interface OptionRowState {
  key: string;
  values: string[];
  price: string;
  stock: string;
  orig_stock: number | null;
  sku: string;
  active: boolean;
}

export interface OptionsState {
  enabled: boolean;
  groups: OptionGroupState[];
  rows: OptionRowState[];
}

/** รูปที่ server ส่งมา (SellerProductService::present → options) */
export interface ApiOptionsState {
  enabled: boolean;
  options: { name: string; values: string[] }[];
  rows: { values: string[]; price: string | number; stock: number; orig_stock?: number | null; sku?: string | null; active: boolean }[];
}

const keyOf = (values: string[]) => JSON.stringify(values.map((v) => String(v).trim().toLowerCase()));

export const emptyOptions = (): OptionsState => ({ enabled: false, groups: [], rows: [] });

export const optionsFromApi = (api: ApiOptionsState | null | undefined): OptionsState => {
  if (!api || !api.enabled) return emptyOptions();
  return {
    enabled: true,
    groups: (api.options ?? []).map((g) => ({ name: g.name ?? '', values: Array.isArray(g.values) ? [...g.values] : [] })),
    rows: (api.rows ?? []).map((r) => ({
      key: keyOf(r.values ?? []),
      values: [...(r.values ?? [])],
      price: String(r.price ?? ''),
      stock: String(r.stock ?? 0),
      orig_stock: typeof r.orig_stock === 'number' ? r.orig_stock : r.stock ?? null,
      sku: r.sku ?? '',
      active: !!r.active,
    })),
  };
};

/** สร้างตารางทุกแบบใหม่จากกลุ่ม คงค่าที่กรอกไว้ของแบบเดิม */
export const rebuildRows = (groups: OptionGroupState[], previous: OptionRowState[], defaultPrice: string): OptionRowState[] => {
  const known = new Map(previous.map((r) => [r.key, r]));
  const filled = groups.filter((g) => g.values.length > 0);
  let combos: string[][] = filled.length ? [[]] : [];
  filled.forEach((g) => {
    const next: string[][] = [];
    combos.forEach((prefix) => g.values.forEach((v) => next.push([...prefix, v])));
    combos = next;
  });
  return combos.slice(0, MAX_OPTION_ROWS).map((values) => {
    const key = keyOf(values);
    const old = known.get(key);
    return old
      ? { ...old, values }
      : { key, values, price: defaultPrice, stock: '0', orig_stock: null, sku: '', active: true };
  });
};

export const optionsTotalStock = (state: OptionsState): number =>
  state.rows.filter((r) => r.active).reduce((sum, r) => sum + Math.max(0, parseInt(r.stock, 10) || 0), 0);

export const optionsToJson = (state: OptionsState): string =>
  state.enabled
    ? JSON.stringify({
        enabled: true,
        options: state.groups.map((g) => ({ name: g.name.trim(), values: g.values })),
        rows: state.rows.map((r) => ({
          values: r.values,
          price: r.price.trim(),
          stock: r.stock.trim() === '' ? '0' : r.stock.trim(),
          orig_stock: r.orig_stock,
          sku: r.sku.trim(),
          active: r.active,
        })),
      })
    : JSON.stringify({ enabled: false });

/** ตรวจก่อนส่ง (ข้อความไทย) — null = ผ่าน */
export const validateOptions = (state: OptionsState, maxPrice: number): string | null => {
  if (!state.enabled) return null;
  const groups = state.groups.filter((g) => g.name.trim() !== '' || g.values.length > 0);
  if (groups.length === 0) return 'เพิ่มกลุ่มตัวเลือกอย่างน้อย 1 กลุ่ม หรือปิดการใช้ตัวเลือก';
  const names = new Set<string>();
  for (const g of groups) {
    const name = g.name.trim();
    if (!name) return 'ตั้งชื่อกลุ่มตัวเลือก เช่น สี หรือ ขนาด';
    if (names.has(name.toLowerCase())) return `ชื่อกลุ่ม "${name}" ซ้ำกัน`;
    names.add(name.toLowerCase());
    if (g.values.length === 0) return `กลุ่ม "${name}" ต้องมีตัวเลือกอย่างน้อย 1 ค่า`;
  }
  if (state.rows.length === 0) return 'เพิ่มตัวเลือกอย่างน้อย 1 แบบ';
  for (const r of state.rows) {
    const label = r.values.join(' / ');
    const price = Number(r.price);
    if (!r.price.trim() || !Number.isFinite(price) || price <= 0 || price > maxPrice) {
      return `ราคาของตัวเลือก "${label}" ต้องมากกว่า 0 และไม่เกิน ${maxPrice.toLocaleString('th-TH')} บาท`;
    }
    const stock = r.stock.trim() === '' ? 0 : Number(r.stock);
    if (!Number.isInteger(stock) || stock < 0 || stock > 1_000_000) return `สต็อกของตัวเลือก "${label}" ต้องเป็นจำนวนเต็ม 0 ถึง 1,000,000`;
    if (r.sku.length > 100) return `SKU ของตัวเลือก "${label}" ยาวเกิน 100 ตัวอักษร`;
  }
  if (!state.rows.some((r) => r.active)) return 'ต้องเปิดขายอย่างน้อย 1 ตัวเลือก';
  return null;
};

export interface ProductOptionsEditorProps {
  value: OptionsState;
  onChange: (next: OptionsState) => void;
  /** ราคาขายหลัก (ใช้เป็นราคาเริ่มต้นของแบบใหม่) */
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
                <Button3D title="ใช้ราคาขายทุกแบบ" size="sm" variant="ghost" disabled={disabled || !defaultPrice.trim()} onPress={fillPrice} />
              </View>
              {value.rows.map((row) => (
                <View key={row.key} style={[styles.row, { borderColor: colors.border, opacity: row.active ? 1 : 0.6 }]}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{row.values.join(' / ')}</Text>
                  <View style={styles.rowFields}>
                    <View style={styles.flex}>
                      <Field
                        label="ราคา (บาท)"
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
