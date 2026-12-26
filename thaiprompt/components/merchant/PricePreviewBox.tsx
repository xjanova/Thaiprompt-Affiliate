/**
 * PricePreviewBox — กรอกราคาร้านแล้วเห็นราคาที่ลูกค้าจ่ายและเงินที่ร้านได้รับ (ฟอร์มสินค้าตลาดไทยพร้อม)
 *
 * - ตัวเลขทั้งหมดมาจาก GET /fresh-market/seller/price-preview ชุดเดียวกับตอนลูกค้าสั่งจริง แอปไม่คำนวณ GP เอง
 * - หน่วง 600ms หลังพิมพ์ · พิมพ์ต่อ/ออกจากหน้า = ยกเลิกคำขอเดิม (คำตอบเก่าไม่ทับราคาใหม่)
 * - โหลดไม่สำเร็จ = แตะเพื่อลองใหม่ ไม่ขวางการบันทึก · server รุ่นเก่าไม่มี endpoint นี้ (404) = ซ่อนทั้งกล่อง
 */

import React, { useEffect, useState } from 'react';
import { Pressable, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Icon, PriceText } from '@/components/ui';
import { getFmPricePreview, type FmPricePreview } from '@/services/api/taladsodSellerManageApi';
import { useTheme, radii, spacing, typography } from '@/theme';

const PREVIEW_DELAY_MS = 600;

export interface PricePreviewBoxProps {
  /** ราคาร้านที่กรอก (null = ยังไม่กรอก/ผิดรูปแบบ → ไม่แสดง) */
  price: number | null;
  /** หน่วยขาย เช่น จาน */
  unitLabel: string;
  style?: StyleProp<ViewStyle>;
}

type Answer = { price: number; data: FmPricePreview | null; failed: boolean };

export const PricePreviewBox: React.FC<PricePreviewBoxProps> = ({ price, unitLabel, style }) => {
  const { colors } = useTheme();
  const [answer, setAnswer] = useState<Answer | null>(null);
  const [unsupported, setUnsupported] = useState(false);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    if (price === null || unsupported) return undefined;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
      const res = await getFmPricePreview(price, controller.signal);
      // ราคาเปลี่ยนแล้วหรือออกจากหน้าแล้ว → ทิ้งคำตอบนี้
      if (controller.signal.aborted) return;
      if (!res.success && res.status === 404) {
        setUnsupported(true);
        return;
      }
      setAnswer({ price, data: res.success ? res.data : null, failed: !res.success });
    }, PREVIEW_DELAY_MS);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [price, unsupported, attempt]);

  if (price === null || unsupported) return null;

  const current = answer !== null && answer.price === price ? answer : null;
  // server ตอบมาแต่อ่านราคาไม่ได้ → ซ่อน ไม่เดาตัวเลขแทน
  if (current && !current.failed && !current.data) return null;

  if (current?.failed) {
    return (
      <Pressable
        onPress={() => {
          setAnswer(null);
          setAttempt((n) => n + 1);
        }}
        accessibilityRole="button"
        accessibilityLabel="โหลดราคาที่ลูกค้าเห็นไม่สำเร็จ แตะเพื่อลองใหม่"
        style={({ pressed }) => [
          styles.box,
          styles.retry,
          { borderColor: colors.border, backgroundColor: colors.inset, opacity: pressed ? 0.75 : 1 },
          style,
        ]}
      >
        <Icon name="arrow-clockwise" size={18} color={colors.textMuted} />
        <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
          โหลดราคาที่ลูกค้าเห็นไม่สำเร็จ แตะเพื่อลองใหม่ (ยังบันทึกสินค้าได้ตามปกติ)
        </Text>
      </Pressable>
    );
  }

  // ระหว่างรอราคาใหม่: คงตัวเลขเดิมแบบจาง กล่องไม่ยืดหดทุกครั้งที่พิมพ์
  const shown = current?.data ?? answer?.data ?? null;
  const loading = !current;
  const online = shown?.channels.find((c) => c.channel === 'online');
  const pickup = shown?.channels.find((c) => c.channel === 'pickup');

  return (
    <View style={[styles.box, { borderColor: colors.gold, backgroundColor: colors.goldSoft }, style]}>
      <View style={styles.line}>
        <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>ลูกค้าสั่งออนไลน์เห็นราคา</Text>
        {shown && <PriceText amount={shown.online_price} size="md" tone="gold" style={loading ? styles.dim : undefined} />}
      </View>
      {loading && (
        <Text accessibilityLiveRegion="polite" style={[typography.caption, { color: colors.textMuted }]}>
          กำลังคำนวณ…
        </Text>
      )}
      {!!shown && (
        <View style={loading ? styles.dim : undefined}>
          {!!pickup && (
            <View style={styles.line}>
              <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>ลูกค้ามารับที่ร้าน</Text>
              <PriceText amount={pickup.customer_pays} size="sm" />
            </View>
          )}
          <View style={styles.line}>
            <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>ร้านได้รับต่อ{unitLabel}</Text>
            <PriceText amount={online ? online.seller_net : shown.store_price} size="sm" tone="success" />
          </View>
        </View>
      )}
      <Text style={[typography.caption, { color: colors.textMuted }]}>
        ราคาตัวเลือก (+฿) บวกค่า GP แบบเดียวกัน · ค่าส่งคิดแยกจากราคาสินค้า
      </Text>
    </View>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  box: {
    gap: spacing.xs,
    borderRadius: radii.md,
    borderWidth: 1,
    padding: spacing.md,
  },
  retry: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 48,
  },
  line: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: 2,
  },
  dim: {
    opacity: 0.45,
  },
});

export default PricePreviewBox;
