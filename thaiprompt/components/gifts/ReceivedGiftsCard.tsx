/**
 * ReceivedGiftsCard — การ์ด "ทิปและของขวัญที่ได้รับ" (GET /gifts/received)
 *
 * - ยอดรวม = เงินที่ได้จริงหลังหักค่าธรรมเนียม (server คิดให้แล้ว)
 * - แสดงรายการล่าสุดไม่เกิน `limit` รายการ · กด "ดูเพิ่ม" โหลดหน้าถัดไปต่อท้าย
 * - โหลดใหม่ทุกครั้งที่กลับมาหน้านี้ (useFocusEffect) และเมื่อ refreshKey เปลี่ยน (ดึงลงรีเฟรช)
 * - ยังไม่เคยได้รับ → ข้อความชวนสั้นๆ · โหลดพลาดครั้งแรก → ปุ่มลองใหม่ · พลาดตอนรีเฟรช → ข้อมูลเดิมค้างไว้
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Icon, PriceText, formatBaht } from '@/components/ui';
import { describeGiftSend, getReceivedGifts, type GiftHistory, type GiftSend } from '@/services/api/giftsApi';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, radii, spacing, typography } from '@/theme';

export interface ReceivedGiftsCardProps {
  title?: string;
  /** จำนวนรายการที่แสดงตอนแรก */
  limit?: number;
  /** เปลี่ยนค่า = โหลดใหม่ */
  refreshKey?: string | number;
  style?: StyleProp<ViewStyle>;
}

/** วันเวลาไทยแบบสั้น (พ.ศ.) */
const shortThaiDate = (iso: string | null): string => {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  try {
    return d.toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  } catch {
    return `${d.getDate()}/${d.getMonth() + 1} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
  }
};

export const ReceivedGiftsCard: React.FC<ReceivedGiftsCardProps> = ({
  title = 'ทิปและของขวัญที่ได้รับ',
  limit = 5,
  refreshKey,
  style,
}) => {
  const { colors } = useTheme();
  const [data, setData] = useState<GiftHistory | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [expanded, setExpanded] = useState(false);
  const mountedRef = useRef(true);
  const busyRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (busyRef.current) return;
    busyRef.current = true;
    setLoading(true);
    const res = await getReceivedGifts(1);
    busyRef.current = false;
    if (!mountedRef.current) return;
    setLoading(false);
    if (res.success) {
      setData(res.data);
      setError(null);
      setExpanded(false);
    } else {
      setError(res.message);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load])
  );

  useEffect(() => {
    if (refreshKey !== undefined) load();
  }, [refreshKey, load]);

  const loadMore = async () => {
    if (!data || busyRef.current) return;
    // ยังมีที่ซ่อนอยู่ในหน้าที่โหลดแล้ว → แค่ขยาย
    if (!expanded && data.items.length > limit) {
      setExpanded(true);
      return;
    }
    if (data.meta.current_page >= data.meta.last_page) return;
    busyRef.current = true;
    setLoadingMore(true);
    const res = await getReceivedGifts(data.meta.current_page + 1);
    busyRef.current = false;
    if (!mountedRef.current) return;
    setLoadingMore(false);
    if (res.success) {
      setExpanded(true);
      setData((prev) => {
        if (!prev) return res.data;
        const seen = new Set(prev.items.map((g) => g.id));
        return { ...res.data, totals: res.data.totals, items: [...prev.items, ...res.data.items.filter((g) => !seen.has(g.id))] };
      });
    }
  };

  const items: GiftSend[] = data ? (expanded ? data.items : data.items.slice(0, limit)) : [];
  const hasMore = !!data && ((!expanded && data.items.length > limit) || data.meta.current_page < data.meta.last_page);

  return (
    <Card3D padding={spacing.lg} radius={20} style={style}>
      <View style={styles.titleRow}>
        <View style={[styles.titleIcon, { backgroundColor: colors.goldSoft }]}>
          <Icon name="gift" size={20} color={colors.goldDeep} weight="fill" />
        </View>
        <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>{title}</Text>
        {loading && !!data && <ActivityIndicator size="small" color={colors.gold} />}
      </View>

      {!data ? (
        loading || !error ? (
          <ActivityIndicator color={colors.gold} style={styles.loader} />
        ) : (
          <View style={styles.errorBox}>
            <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>{error}</Text>
            <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={load} />
          </View>
        )
      ) : (
        <>
          {/* ยอดรวม */}
          <View style={[styles.totals, { backgroundColor: colors.inset, borderColor: colors.border }]}>
            <View style={styles.flex}>
              <Text style={[typography.caption, { color: colors.textMuted }]}>ได้รับทั้งหมด (หลังหักค่าธรรมเนียม)</Text>
              <PriceText amount={data.totals.amount} size="lg" tone="gold" />
            </View>
            <View style={styles.countBox}>
              <Text style={[typography.h2, { color: colors.textStrong }]}>{data.totals.count.toLocaleString('th-TH')}</Text>
              <Text style={[typography.micro, { color: colors.textMuted }]}>ครั้ง</Text>
            </View>
          </View>

          {items.length === 0 ? (
            <Text style={[typography.bodySm, styles.empty, { color: colors.textMuted }]}>
              ยังไม่มีใครส่งทิปหรือของขวัญมา บริการดีๆ แล้วลูกค้าจะส่งกำลังใจมาเองนะ
            </Text>
          ) : (
            items.map((g, i) => (
              <View key={g.id} style={[styles.row, i > 0 && { borderTopColor: colors.divider, borderTopWidth: 1 }]}>
                <Text allowFontScaling={false} style={styles.rowEmoji}>
                  {g.kind === 'gift' && g.gift ? g.gift.emoji : '💰'}
                </Text>
                <View style={styles.flex}>
                  <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                    {describeGiftSend(g).replace(/^\S+\s/, '')} จาก {g.sender_name}
                  </Text>
                  {!!g.message && (
                    <Text numberOfLines={2} style={[typography.caption, { color: colors.text }]}>
                      “{g.message}”
                    </Text>
                  )}
                  <Text style={[typography.micro, { color: colors.textFaint }]}>{shortThaiDate(g.created_at)}</Text>
                </View>
                {g.cosmetic_kind && !(g.recipient_amount ?? 0) ? (
                  // 🏅 ของแต่งที่ไม่ได้เป็นเงิน — ได้ "เกียรติ" ไปสวม
                  <Text style={[typography.caption, { color: colors.goldDeep }]}>🏅 ของแต่ง</Text>
                ) : (
                  <Text style={[typography.bodyStrong, { color: colors.success }]}>
                    +{formatBaht(g.recipient_amount ?? g.amount_total)}
                  </Text>
                )}
              </View>
            ))
          )}

          {/* 🏅 ของแต่งเกียรติยศที่ได้รับ → เลือกสวมที่ตู้ของแต่ง */}
          {isFeatureEnabled('DIGITAL_GIFTS_ENABLED') && (
            <Button3D
              title="ตู้ของขวัญ / ของแต่ง"
              icon="medal"
              variant="ghost"
              size="sm"
              onPress={() => router.push('/gift-wardrobe' as never)}
              style={styles.more}
            />
          )}

          {hasMore && (
            <Button3D
              title="ดูเพิ่ม"
              variant="ghost"
              size="sm"
              iconRight="caret-down"
              loading={loadingMore}
              onPress={loadMore}
              style={styles.more}
            />
          )}
        </>
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  titleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  titleIcon: {
    width: 40,
    height: 40,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
  },
  loader: {
    marginVertical: spacing.lg,
  },
  errorBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  totals: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  countBox: {
    alignItems: 'center',
  },
  empty: {
    marginTop: spacing.md,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: spacing.sm,
    marginTop: spacing.xs,
  },
  rowEmoji: {
    fontSize: 26,
    lineHeight: 34,
    width: 36,
    textAlign: 'center',
  },
  more: {
    alignSelf: 'center',
    marginTop: spacing.xs,
  },
});

export default ReceivedGiftsCard;
