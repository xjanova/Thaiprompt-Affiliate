/**
 * แผ่นเลือกอำเภอเอง — เลือกจังหวัดแล้วเลือกอำเภอ หรือพิมพ์ชื่อหาได้เลย
 * รายชื่อมาจากไฟล์แผนที่ (โหลดไม่สำเร็จ = มีปุ่มโหลดใหม่ในแผ่น)
 */

import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Icon } from '@/components/ui';
import { selectionHaptic } from '@/components/ui/haptics';
import { Field, FormSheet } from '@/components/shop/FormSheet';
import { useTheme, spacing, typography } from '@/theme';
import { searchPlaces, type ZoneMapModel } from '@/utils/zoneMapGeo';

export interface ZonePickerSheetProps {
  visible: boolean;
  model: ZoneMapModel | null;
  /** โหลดรายชื่อไม่สำเร็จ */
  failed: boolean;
  onRetry: () => void;
  onPick: (ampCode: string) => void;
  onClose: () => void;
}

type Row = { kind: 'province' | 'amphoe'; code: string; label: string; sub?: string };

const byName = (a: { name: string }, b: { name: string }) => a.name.localeCompare(b.name, 'th');

export const ZonePickerSheet: React.FC<ZonePickerSheetProps> = ({ visible, model, failed, onRetry, onPick, onClose }) => {
  const { colors } = useTheme();
  const [query, setQuery] = useState('');
  const [province, setProvince] = useState<string | null>(null);

  // เปิดใหม่ทุกครั้งเริ่มที่รายชื่อจังหวัด
  useEffect(() => {
    if (!visible) return;
    setQuery('');
    setProvince(null);
  }, [visible]);

  const provinces = useMemo<Row[]>(
    () => (model ? [...model.provinces].sort(byName).map((p) => ({ kind: 'province', code: p.code, label: p.name })) : []),
    [model]
  );
  const rows = useMemo<Row[]>(() => {
    if (!model) return [];
    if (query.trim()) return searchPlaces(model, query, 20);
    if (!province) return provinces;
    return model.amphoes
      .filter((a) => a.proCode === province)
      .sort(byName)
      .map((a) => ({ kind: 'amphoe', code: a.code, label: a.name }));
  }, [model, query, province, provinces]);

  const tap = useCallback(
    (r: Row) => {
      selectionHaptic();
      if (r.kind === 'amphoe') return onPick(r.code);
      setQuery('');
      setProvince(r.code);
    },
    [onPick]
  );

  const provinceName = province ? model?.proByCode[province]?.name : null;

  return (
    <FormSheet visible={visible} title="เลือกอำเภอเอง" description="เลือกจังหวัดแล้วเลือกอำเภอ หรือพิมพ์ชื่อหาได้เลย" onClose={onClose}>
      {model ? (
        <>
          <Field
            label="ค้นหาจังหวัดหรืออำเภอ"
            value={query}
            onChangeText={setQuery}
            placeholder="เช่น แม่ริม"
            maxLength={40}
            returnKeyType="search"
            autoCorrect={false}
          />
          {provinceName && !query.trim() ? (
            <View style={styles.back}>
              <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>จังหวัด{provinceName}</Text>
              <Button3D title="เปลี่ยนจังหวัด" size="sm" variant="ghost" onPress={() => setProvince(null)} />
            </View>
          ) : null}
          <View style={styles.list}>
            {rows.map((r) => (
              <Pressable
                key={r.kind + r.code}
                onPress={() => tap(r)}
                style={({ pressed }) => [styles.row, { borderBottomColor: colors.divider, opacity: pressed ? 0.6 : 1 }]}
                accessibilityRole="button"
                accessibilityLabel={r.sub ? `${r.label} ${r.sub}` : r.label}
              >
                <Icon name={r.kind === 'province' ? 'map-trifold' : 'map-pin'} size={18} color={colors.gold} />
                <Text style={[typography.body, styles.flex, { color: colors.textStrong }]}>{r.label}</Text>
                {r.sub ? <Text style={[typography.caption, { color: colors.textMuted }]}>{r.sub}</Text> : null}
                {r.kind === 'province' ? <Icon name="caret-right" size={14} color={colors.textFaint} /> : null}
              </Pressable>
            ))}
            {!rows.length ? (
              <Text style={[typography.body, styles.empty, { color: colors.textMuted }]}>
                ไม่พบชื่อนี้ ลองพิมพ์ชื่อจังหวัดหรืออำเภออีกครั้ง
              </Text>
            ) : null}
          </View>
        </>
      ) : (
        <View style={styles.waiting}>
          <Text style={[typography.body, { color: colors.textMuted, textAlign: 'center' }]}>
            {failed ? 'โหลดรายชื่ออำเภอไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่' : 'กำลังโหลดรายชื่ออำเภอ…'}
          </Text>
          {failed ? <Button3D title="ลองใหม่" size="sm" variant="secondary" onPress={onRetry} /> : null}
        </View>
      )}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  back: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginTop: spacing.md },
  list: { marginTop: spacing.sm },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 48,
    borderBottomWidth: StyleSheet.hairlineWidth,
  },
  empty: { paddingVertical: spacing.xl, textAlign: 'center' },
  waiting: { alignItems: 'center', gap: spacing.md, paddingVertical: spacing.xxl },
});
