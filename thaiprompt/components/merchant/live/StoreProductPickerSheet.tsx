/**
 * แผ่นเลือกสินค้าของร้านเพื่อใส่ในไลฟ์ — GET /seller/products?filter=active (sellerProductApi ตัวเดิม)
 *
 * - ค้นหาชื่อ/SKU (หน่วงพิมพ์ 400ms) · โหลดทีละ 20 รายการ ("โหลดเพิ่ม")
 * - สินค้าที่อยู่ในไลฟ์แล้ว / ถูกระงับ / ทีมงานซ่อน → เลือกไม่ได้ พร้อมบอกเหตุผล
 * - คำตอบเก่าที่มาช้ากว่าคำค้นล่าสุด → ทิ้ง (requestId) และยกเลิกคำขอเดิมด้วย AbortController
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Icon, PriceText } from '@/components/ui';
import { FormSheet, SearchField, ThumbImage } from '@/components/shop';
import { getSellerProducts, type SellerProductListItem } from '@/services/api/sellerProductApi';
import { useTheme, spacing, typography } from '@/theme';

const SEARCH_DEBOUNCE_MS = 400;

export interface StoreProductPickerSheetProps {
  visible: boolean;
  /** สินค้าที่อยู่ในไลฟ์แล้ว (เลือกซ้ำไม่ได้) */
  excludeIds: number[];
  onPick: (product: SellerProductListItem) => void;
  onClose: () => void;
}

/** เหตุที่สินค้านี้ใส่ในไลฟ์ไม่ได้ (null = เลือกได้) */
const blockReason = (p: SellerProductListItem, excluded: boolean): string | null => {
  if (excluded) return 'อยู่ในไลฟ์นี้แล้ว';
  if (p.is_blocked) return 'สินค้าถูกระงับการขาย';
  if (p.is_hidden) return 'ทีมงานซ่อนสินค้านี้อยู่';
  if (!p.is_active) return 'สินค้าปิดการขายอยู่';
  return null;
};

export const StoreProductPickerSheet: React.FC<StoreProductPickerSheetProps> = ({ visible, excludeIds, onPick, onClose }) => {
  const { colors } = useTheme();
  const [search, setSearch] = useState('');
  const [query, setQuery] = useState('');
  const [items, setItems] = useState<SellerProductListItem[]>([]);
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const abortRef = useRef<AbortController | null>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      abortRef.current?.abort();
    };
  }, []);

  // หน่วงคำค้น
  useEffect(() => {
    const t = setTimeout(() => setQuery(search.trim()), SEARCH_DEBOUNCE_MS);
    return () => clearTimeout(t);
  }, [search]);

  const load = useCallback(async (nextPage: number, q: string) => {
    abortRef.current?.abort();
    const controller = new AbortController();
    abortRef.current = controller;
    const requestId = ++requestIdRef.current;
    setLoading(true);
    setError(null);
    const res = await getSellerProducts({ filter: 'active', search: q, page: nextPage, per_page: 20 }, controller.signal);
    if (!mountedRef.current || requestId !== requestIdRef.current) return;
    setLoading(false);
    if (res.success) {
      setItems((prev) => (nextPage === 1 ? res.data.products : [...prev, ...res.data.products.filter((p) => !prev.some((x) => x.id === p.id))]));
      setPage(res.data.pagination.current_page);
      setHasMore(res.data.pagination.current_page < res.data.pagination.last_page);
    } else {
      // คำขอเก่าที่ถูกยกเลิก (abort) ไม่มาถึงตรงนี้ — requestId ไม่ตรงแล้ว
      setError(res.message);
    }
  }, []);

  // เปิดแผ่น / เปลี่ยนคำค้น → หน้าแรกใหม่
  useEffect(() => {
    if (!visible) return;
    load(1, query);
  }, [visible, query, load]);

  // ปิดแผ่น → ล้างคำค้น (เปิดครั้งหน้าเริ่มใหม่)
  useEffect(() => {
    if (visible) return;
    abortRef.current?.abort();
    setSearch('');
    setQuery('');
  }, [visible]);

  const excluded = new Set(excludeIds);

  return (
    <FormSheet
      visible={visible}
      title="เลือกสินค้าของร้าน"
      description="เลือกสินค้าที่จะขายในไลฟ์ แล้วตั้งราคาไลฟ์ในขั้นถัดไป"
      icon="package"
      onClose={onClose}
      cancelLabel="ปิด"
    >
      <SearchField
        value={search}
        onChangeText={setSearch}
        placeholder="ค้นหาชื่อสินค้าหรือรหัส SKU"
        returnKeyType="search"
        style={styles.search}
        accessibilityLabel="ค้นหาสินค้า"
      />

      {error && items.length === 0 ? (
        <View style={styles.center}>
          <Icon name="wifi-slash" size={26} color={colors.textFaint} />
          <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>{error}</Text>
          <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={() => load(1, query)} />
        </View>
      ) : !loading && items.length === 0 ? (
        <View style={styles.center}>
          <Icon name="package" size={26} color={colors.textFaint} />
          <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>
            {query ? 'ไม่พบสินค้าที่ค้นหา' : 'ร้านยังไม่มีสินค้าที่เปิดขาย'}
          </Text>
          {!query && (
            <Button3D
              title="เพิ่มสินค้าใหม่"
              icon="plus"
              size="sm"
              variant="secondary"
              onPress={() => {
                onClose();
                router.push('/merchant/products/new' as never);
              }}
            />
          )}
        </View>
      ) : (
        <View style={styles.list}>
          {items.map((p) => {
            const reason = blockReason(p, excluded.has(p.id));
            return (
              <Pressable
                key={p.id}
                disabled={!!reason}
                onPress={() => onPick(p)}
                accessibilityRole="button"
                accessibilityState={{ disabled: !!reason }}
                accessibilityLabel={reason ? `${p.name} เลือกไม่ได้ ${reason}` : `เลือก ${p.name}`}
                style={({ pressed }) => [
                  styles.row,
                  { borderBottomColor: colors.divider, opacity: reason ? 0.5 : pressed ? 0.7 : 1 },
                ]}
              >
                <ThumbImage uri={p.main_image} size={52} radius={14} />
                <View style={styles.flex}>
                  <Text numberOfLines={2} style={[typography.bodySm, styles.name, { color: colors.textStrong }]}>
                    {p.name}
                  </Text>
                  <View style={styles.metaRow}>
                    <PriceText amount={p.price} size="sm" tone="strong" />
                    {reason ? (
                      <Text style={[typography.micro, { color: colors.textMuted }]}>{reason}</Text>
                    ) : p.track_inventory ? (
                      <Text style={[typography.micro, { color: p.is_out_of_stock ? colors.danger : colors.textMuted }]}>
                        {p.is_out_of_stock ? 'สินค้าหมด' : `คงเหลือ ${p.stock_quantity}`}
                      </Text>
                    ) : null}
                  </View>
                </View>
                {!reason && <Icon name="plus" size={18} color={colors.goldDeep} />}
              </Pressable>
            );
          })}
          {loading && <ActivityIndicator color={colors.gold} style={styles.loader} />}
          {!loading && !!error && (
            <Text style={[typography.caption, styles.centerText, styles.more, { color: colors.danger }]}>{error}</Text>
          )}
          {!loading && hasMore && (
            <Button3D
              title="โหลดเพิ่ม"
              icon="caret-down"
              size="sm"
              variant="ghost"
              onPress={() => load(page + 1, query)}
              style={styles.more}
            />
          )}
        </View>
      )}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  search: {
    marginTop: spacing.lg,
  },
  list: {
    marginTop: spacing.sm,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.sm,
    borderBottomWidth: 1,
    minHeight: 64,
  },
  name: {
    fontWeight: '600',
  },
  metaRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: 2,
  },
  center: {
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: spacing.xl,
  },
  centerText: {
    textAlign: 'center',
  },
  loader: {
    marginVertical: spacing.md,
  },
  more: {
    marginTop: spacing.sm,
  },
});
