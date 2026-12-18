/**
 * แผ่นตั้งราคาไลฟ์ของสินค้า 1 ชิ้น — ราคาไลฟ์ / จำนวนราคาไลฟ์ (โควตา) / จำกัดต่อคน
 *
 * ใช้ทั้งหน้าสร้างไลฟ์ (เก็บในฟอร์มก่อนส่ง) และหน้าควบคุม (บันทึกทันทีผ่าน API)
 * กติกาเดียวกับ server (LiveSessionService::saveProduct):
 *   - ราคาไลฟ์ว่าง = ขายราคาปกติ · ต้องมากกว่า 0 และถูกกว่าราคาปกติ
 *   - โควตาว่าง = ไม่จำกัด · ต้องไม่น้อยกว่าที่ขายราคาไลฟ์ไปแล้ว
 *   - จำกัดต่อคน 1–999 (ว่าง = ไม่จำกัด)
 * onSubmit คืนข้อความผิดพลาด (แสดงใต้ฟอร์ม) หรือ null = สำเร็จ (ผู้เรียกปิดแผ่นเอง)
 */

import React, { useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { PriceText } from '@/components/ui';
import { Field, FormSheet, ThumbImage } from '@/components/shop';
import { ErrorNote, formatInputNumber, parseInteger, parseMoney } from '@/components/seller';
import { LIVE_PER_BUYER_MAX, LIVE_QUOTA_MAX } from '@/services/api/sellerLiveApi';
import { useTheme, spacing, typography } from '@/theme';
import { formatMoney } from './liveHelpers';

export interface LiveProductValues {
  live_price: number | null;
  quota: number | null;
  per_buyer_limit: number | null;
}

export interface LiveProductSheetTarget {
  id: number;
  name: string;
  image: string | null;
  price: number;
  /** ขายราคาไลฟ์ไปแล้วกี่ชิ้น (โควตาใหม่ต้องไม่น้อยกว่านี้) */
  sold_qty?: number;
}

export interface LiveProductSheetProps {
  visible: boolean;
  product: LiveProductSheetTarget | null;
  initial?: LiveProductValues | null;
  title?: string;
  submitLabel: string;
  onSubmit: (values: LiveProductValues) => Promise<string | null> | string | null;
  onClose: () => void;
}

const MAX_LIVE_PRICE = 9_999_999;

export const LiveProductSheet: React.FC<LiveProductSheetProps> = ({
  visible,
  product,
  initial,
  title = 'ตั้งราคาไลฟ์',
  submitLabel,
  onSubmit,
  onClose,
}) => {
  const { colors } = useTheme();
  const [priceText, setPriceText] = useState('');
  const [quotaText, setQuotaText] = useState('');
  const [limitText, setLimitText] = useState('');
  const [errors, setErrors] = useState<{ price?: string; quota?: string; limit?: string }>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // เปิดแผ่นใหม่ / เปลี่ยนสินค้า → เติมค่าเดิม
  const productId = product?.id ?? 0;
  useEffect(() => {
    if (!visible) return;
    setPriceText(formatInputNumber(initial?.live_price ?? null));
    setQuotaText(formatInputNumber(initial?.quota ?? null));
    setLimitText(formatInputNumber(initial?.per_buyer_limit ?? null));
    setErrors({});
    setFormError(null);
    setBusy(false);
    // ค่าเริ่มต้นอ่านตอนเปิดแผ่นเท่านั้น (ไม่ให้ข้อมูลที่ถามซ้ำทับสิ่งที่กำลังพิมพ์)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible, productId]);

  if (!product) return null;

  const sold = Math.max(0, product.sold_qty ?? 0);
  const livePrice = parseMoney(priceText);
  const discount =
    livePrice !== null && Number.isFinite(livePrice) && livePrice > 0 && livePrice < product.price && product.price > 0
      ? Math.round((1 - livePrice / product.price) * 100)
      : 0;

  const validate = (): LiveProductValues | null => {
    const next: { price?: string; quota?: string; limit?: string } = {};
    const price = parseMoney(priceText);
    const quota = parseInteger(quotaText);
    const limit = parseInteger(limitText);

    if (price !== null) {
      if (Number.isNaN(price)) next.price = 'กรอกราคาเป็นตัวเลข ทศนิยมไม่เกิน 2 ตำแหน่ง';
      else if (price <= 0) next.price = 'ราคาไลฟ์ต้องมากกว่า 0';
      else if (price >= product.price) next.price = `ราคาไลฟ์ต้องถูกกว่าราคาปกติ (${formatMoney(product.price)})`;
      else if (price > MAX_LIVE_PRICE) next.price = 'ราคาสูงเกินไป';
    }
    if (quota !== null) {
      if (Number.isNaN(quota)) next.quota = 'กรอกเป็นจำนวนเต็ม';
      else if (quota < 1) next.quota = 'จำนวนต้องอย่างน้อย 1';
      else if (quota > LIVE_QUOTA_MAX) next.quota = 'จำนวนมากเกินไป';
      else if (quota < sold) next.quota = `ต้องไม่น้อยกว่าที่ขายราคาไลฟ์ไปแล้ว (${sold} ชิ้น)`;
    }
    if (limit !== null) {
      if (Number.isNaN(limit)) next.limit = 'กรอกเป็นจำนวนเต็ม';
      else if (limit < 1) next.limit = 'จำกัดต่อคนต้องอย่างน้อย 1';
      else if (limit > LIVE_PER_BUYER_MAX) next.limit = `จำกัดต่อคนได้ไม่เกิน ${LIVE_PER_BUYER_MAX} ชิ้น`;
    }

    setErrors(next);
    if (next.price || next.quota || next.limit) return null;
    return { live_price: price, quota, per_buyer_limit: limit };
  };

  const submit = async () => {
    if (busy) return;
    setFormError(null);
    const values = validate();
    if (!values) return;
    setBusy(true);
    const err = await onSubmit(values);
    if (!mountedRef.current) return;
    setBusy(false);
    if (err) setFormError(err);
  };

  return (
    <FormSheet
      visible={visible}
      title={title}
      icon="tag"
      submitLabel={submitLabel}
      onSubmit={submit}
      onClose={onClose}
      busy={busy}
      cancelLabel="ยกเลิก"
    >
      <View style={[styles.productRow, { borderColor: colors.divider }]}>
        <ThumbImage uri={product.image} size={56} radius={14} />
        <View style={styles.flex}>
          <Text numberOfLines={2} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {product.name}
          </Text>
          <View style={styles.priceRow}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>ราคาปกติ</Text>
            <PriceText amount={product.price} size="sm" tone="strong" />
          </View>
        </View>
      </View>

      <Field
        label="ราคาไลฟ์ (บาท)"
        value={priceText}
        onChangeText={(v) => {
          setPriceText(v);
          if (errors.price) setErrors((e) => ({ ...e, price: undefined }));
        }}
        keyboardType="decimal-pad"
        placeholder="เว้นว่าง = ขายราคาปกติ"
        maxLength={12}
        error={errors.price}
        hint={
          discount > 0
            ? `ลด ${discount}% จากราคาปกติ · ราคานี้ใช้ได้เฉพาะตอนกำลังไลฟ์`
            : 'ราคานี้ใช้ได้เฉพาะตอนกำลังไลฟ์ และต้องถูกกว่าราคาปกติ'
        }
      />
      <Field
        label="จำนวนที่ขายราคาไลฟ์ (ชิ้น)"
        value={quotaText}
        onChangeText={(v) => {
          setQuotaText(v);
          if (errors.quota) setErrors((e) => ({ ...e, quota: undefined }));
        }}
        keyboardType="number-pad"
        placeholder="เว้นว่าง = ไม่จำกัด"
        maxLength={7}
        error={errors.quota}
        hint={
          sold > 0
            ? `ขายราคาไลฟ์ไปแล้ว ${sold} ชิ้น · ครบจำนวนแล้วกลับเป็นราคาปกติ`
            : 'ครบจำนวนแล้วกลับเป็นราคาปกติ'
        }
      />
      <Field
        label="จำกัดต่อคน (ชิ้น)"
        value={limitText}
        onChangeText={(v) => {
          setLimitText(v);
          if (errors.limit) setErrors((e) => ({ ...e, limit: undefined }));
        }}
        keyboardType="number-pad"
        placeholder="เว้นว่าง = ไม่จำกัด"
        maxLength={3}
        error={errors.limit}
      />
      {!!formError && <ErrorNote text={formError} />}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  productRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.lg,
    paddingBottom: spacing.md,
    borderBottomWidth: 1,
  },
  priceRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginTop: 2,
  },
});
