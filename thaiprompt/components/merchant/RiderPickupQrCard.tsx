/**
 * RiderPickupQrCard — "ให้ไรเดอร์สแกนรับของ" บนหน้าออเดอร์ของร้าน (2026-12-17)
 *
 * - แสดงเฉพาะตอนไรเดอร์รับงานแล้วแต่ยังไม่ได้รับของ (งาน accepted / picking_up) และ server บอก show_qr
 * - QR หมุนเวียน (RotatingQr) + รหัส 6 หลักสำรอง (ไรเดอร์กล้องเสีย → ร้านอ่านรหัสให้)
 * - ดึงซ้ำทุก 4 วินาทีระหว่างหน้าจอเปิด (แบบเดียวกับหน้าส่งมอบของผู้ซื้อ) + ดึงใหม่ก่อน QR หมดอายุ
 * - ไรเดอร์สแกนสำเร็จ (picked_up) → ซ่อนการ์ด + เรียก onPickedUp ให้หน้าแม่โหลดออเดอร์ใหม่
 * - token/รหัสไม่เก็บลงเครื่อง ไม่พิมพ์ลง log · หน้าแม่ต้องกันแคปหน้าจอ (useSensitiveScreen)
 *
 * @example
 * <RiderPickupQrCard source="shop" orderId={order.id} jobStatus={rider?.status} onPickedUp={() => load('silent')} />
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon } from '@/components/ui';
import { RotatingQr } from '@/components/handover/RotatingQr';
import { useFocusedInterval, useMountedRef } from '@/components/taladsod/hooks';
import { getSellerRiderPickup, type SellerPickupData } from '@/services/api/pickupScanApi';
import type { HandoverSource } from '@/services/api/handoverApi';
import { useTheme, radii, spacing, typography } from '@/theme';
import { IconTile } from './MerchantUi';

export interface RiderPickupQrCardProps {
  source: HandoverSource;
  orderId: number;
  /** สถานะงานไรเดอร์ล่าสุดของออเดอร์ (จากข้อมูลออเดอร์) — accepted / picking_up เท่านั้นที่ดึง QR */
  jobStatus: string | null | undefined;
  /** ไรเดอร์สแกนรับของสำเร็จ → หน้าแม่โหลดออเดอร์ใหม่ */
  onPickedUp?: () => void;
  style?: object;
}

/** สถานะงานที่ร้านต้องแสดง QR ให้ไรเดอร์สแกนรับของ */
export const PICKUP_QR_JOB_STATUSES = ['accepted', 'picking_up'];

const POLL_MS = 4000;

export const RiderPickupQrCard: React.FC<RiderPickupQrCardProps> = ({ source, orderId, jobStatus, onPickedUp, style }) => {
  const { colors } = useTheme();
  const mountedRef = useMountedRef();
  const waiting = !!jobStatus && PICKUP_QR_JOB_STATUSES.includes(jobStatus);
  const [data, setData] = useState<SellerPickupData | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const loadingRef = useRef(false);
  const pickedNotifiedRef = useRef(false);
  const onPickedUpRef = useRef(onPickedUp);
  onPickedUpRef.current = onPickedUp;

  const load = useCallback(async () => {
    if (!orderId || loadingRef.current) return;
    loadingRef.current = true;
    try {
      const res = await getSellerRiderPickup(source, orderId);
      if (!mountedRef.current) return;
      if (res.success) {
        setData(res.data);
        setError(null);
        if (res.data.pickup.picked_up && !pickedNotifiedRef.current) {
          pickedNotifiedRef.current = true;
          onPickedUpRef.current?.();
        }
      } else if (res.code === 'ORDER_NOT_FOUND' || res.code === 'PICKUP_NOT_READY') {
        // ไม่ใช่ออเดอร์ของร้าน / ยังไม่มีไรเดอร์ → ไม่แสดงการ์ด
        setData(null);
        setError(null);
      } else {
        setError(res.message);
      }
    } finally {
      loadingRef.current = false;
      if (mountedRef.current) setLoading(false);
    }
  }, [mountedRef, orderId, source]);

  // เริ่มรอรับของ → ดึงทันที · ออกจากช่วงรอรับของ → ล้างข้อมูล (ไม่ถือ token ไว้)
  useEffect(() => {
    if (!waiting) {
      setData(null);
      setError(null);
      return;
    }
    pickedNotifiedRef.current = false;
    setLoading(true);
    load();
  }, [waiting, load]);

  useFocusedInterval(load, POLL_MS, waiting);

  if (!waiting) return null;

  const pickup = data?.pickup;
  // server ไม่บังคับสแกน (ปิดค่าตั้ง) / รับของไปแล้ว → ไม่แสดง
  if (data && (!pickup?.show_qr || pickup.picked_up)) return null;

  const code = pickup?.code ?? null;

  return (
    <Card3D padding={spacing.lg} radius={22} style={[styles.block, style]}>
      <View style={styles.headRow}>
        <IconTile icon="qr-code" tone="gold" />
        <View style={styles.flex}>
          <Text style={[typography.h3, { color: colors.textStrong }]}>ให้ไรเดอร์สแกนรับของ</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            {data?.rider
              ? `${data.rider.name}${data.rider.vehicle_plate ? ` · ทะเบียน ${data.rider.vehicle_plate}` : ''}`
              : 'ไรเดอร์มาถึงร้านแล้ว ยื่นหน้าจอนี้ให้สแกน'}
          </Text>
        </View>
      </View>

      {!data ? (
        <View style={styles.centerBox}>
          {loading ? (
            <ActivityIndicator color={colors.gold} />
          ) : (
            <Text style={[typography.bodySm, styles.centerText, { color: colors.danger }]}>{error || 'โหลด QR รับของไม่สำเร็จ'}</Text>
          )}
        </View>
      ) : (
        <>
          <RotatingQr
            token={pickup?.token ?? null}
            expiresAt={pickup?.expires_at ?? null}
            clockOffsetMs={data.clock_offset_ms}
            onExpire={load}
            caption="ยื่นหน้าจอนี้ให้ไรเดอร์สแกนที่ร้าน"
            size={196}
          />
          {!!code && (
            <>
              <View style={[styles.dashed, { borderColor: colors.border }]} />
              <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>
                กล้องไรเดอร์ใช้ไม่ได้? บอกรหัสรับของ 6 หลักนี้แทน
              </Text>
              <View style={styles.codeRow} accessible accessibilityLabel={`รหัสรับของ ${code.split('').join(' ')}`}>
                {code.split('').map((digit, i) => (
                  <View
                    key={i}
                    style={[styles.codeTile, { backgroundColor: colors.inset, borderColor: colors.border }, i === 2 && styles.codeGap]}
                  >
                    <Text style={[styles.codeDigit, { color: colors.textStrong }]}>{digit}</Text>
                  </View>
                ))}
              </View>
            </>
          )}
          {!!error && <Text style={[typography.caption, styles.centerText, styles.gapTop, { color: colors.danger }]}>{error}</Text>}
          <View style={[styles.note, { borderColor: colors.border }]}>
            <Icon name="info" size={18} color={colors.goldDeep} />
            <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
              ให้ไรเดอร์สแกนเมื่อส่งของให้ไรเดอร์แล้วเท่านั้น สแกนสำเร็จ = ไรเดอร์รับของออกไปส่งแล้ว ห้ามส่งรูป QR หรือรหัสให้คนอื่น
            </Text>
          </View>
        </>
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  block: {
    marginBottom: spacing.md,
  },
  headRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginBottom: spacing.md,
  },
  flex: {
    flex: 1,
  },
  centerBox: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: spacing.xl,
  },
  centerText: {
    textAlign: 'center',
  },
  gapTop: {
    marginTop: spacing.sm,
  },
  dashed: {
    borderTopWidth: 1,
    borderStyle: 'dashed',
    marginVertical: spacing.lg,
  },
  codeRow: {
    flexDirection: 'row',
    justifyContent: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  codeTile: {
    width: 44,
    height: 54,
    borderRadius: radii.md,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  codeGap: {
    marginRight: spacing.md,
  },
  codeDigit: {
    fontSize: 26,
    lineHeight: 34,
    fontWeight: '700',
    fontVariant: ['tabular-nums'],
  },
  note: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    marginTop: spacing.lg,
    paddingTop: spacing.md,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
});

export default RiderPickupQrCard;
