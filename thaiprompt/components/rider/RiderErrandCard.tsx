/**
 * การ์ดงานฝากซื้อจากสาขาแบรนด์ (RiderJobDetail.errand)
 *
 * ลำดับ: แจ้งราคา → ลูกค้ายืนยัน → ซื้อ → ถ่ายใบเสร็จตอนกดรับของ (ปุ่มรับของอยู่ที่แถบล่างของหน้างาน)
 * ราคาหน้าร้านกับค่าหิ้วกรอกแยกช่องเสมอ ลูกค้าเห็นทั้งสองยอดและเทียบกับใบเสร็จได้
 * ระบบหักค่าหิ้วอัตราเดียวกับค่าส่ง → ต้องโชว์ยอดที่ไรเดอร์ได้จริงก่อนกดแจ้งราคา · ค่าสินค้าได้คืนเต็มจำนวน
 * ห้ามซื้อก่อนลูกค้ายืนยัน เพราะเซิร์ฟเวอร์จะไม่ให้กดรับของและไม่จ่ายค่าสินค้า
 */

import React, { useEffect, useRef, useState } from 'react';
import { Alert, StyleSheet, Text, View } from 'react-native';
import { useTheme, spacing, typography } from '@/theme';
import { Button3D, Card3D, formatBaht, resultHaptic } from '@/components/ui';
import { FocusInput, NoticeCard, TextAction } from '@/components/rider/RiderVisuals';
import { carryFeeNet } from '@/components/rider/riderHelpers';
import { takePhoto } from '@/components/rider/photo';
import type { ApiResult } from '@/services/api/client';
import {
  reportErrandUnavailable,
  setErrandPrice,
  type RiderErrand,
  type RiderJobDetail,
} from '@/services/api/riderApi';

export interface RiderErrandCardProps {
  jobId: number;
  errand: RiderErrand;
  onJob: (job: RiderJobDetail) => void;
  onError: (result: Extract<ApiResult<{ job: RiderJobDetail }>, { success: false }>, title: string) => void;
}

export const RiderErrandCard: React.FC<RiderErrandCardProps> = ({ jobId, errand, onJob, onError }) => {
  const { colors } = useTheme();
  const [price, setPrice] = useState(errand.item_price ? String(errand.item_price) : '');
  const [fee, setFee] = useState(errand.service_fee ? String(errand.service_fee) : '');
  const [busy, setBusy] = useState(false);
  const busyRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const run = async (request: () => Promise<ApiResult<{ job: RiderJobDetail }>>, title: string) => {
    if (busyRef.current) return;
    busyRef.current = true;
    setBusy(true);
    try {
      const result = await request();
      if (!mountedRef.current) return;
      if (result.success) {
        resultHaptic('success');
        onJob(result.data.job);
      } else {
        onError(result, title);
      }
    } finally {
      busyRef.current = false;
      if (mountedRef.current) setBusy(false);
    }
  };

  const sharePercent = errand.service_fee_share_percent ?? 80;
  const typedFee = Number(fee.replace(/,/g, '').trim() || '0');
  const previewNet = Number.isFinite(typedFee) ? carryFeeNet(typedFee, sharePercent) : 0;

  const submitPrice = () => {
    const value = Number(price.replace(/,/g, '').trim());
    const serviceFee = Number(fee.replace(/,/g, '').trim() || '0');
    if (!Number.isFinite(value) || value < 1) {
      Alert.alert('ใส่ราคาก่อนนะ', 'กรอกราคาหน้าร้านของทุกรายการรวมกันเป็นตัวเลข');
      return;
    }
    if (!Number.isFinite(serviceFee) || serviceFee < 0) {
      Alert.alert('ค่าหิ้วไม่ถูกต้อง', 'กรอกค่าหิ้วเป็นตัวเลข ถ้าไม่คิดให้เว้นว่าง');
      return;
    }
    if (value + serviceFee > errand.budget) {
      Alert.alert('เกินงบ', `ลูกค้าตั้งงบไว้ ${formatBaht(errand.budget)} ค่าสินค้ารวมค่าหิ้วเกินนี้ไม่ได้`);
      return;
    }
    run(() => setErrandPrice(jobId, value, serviceFee), 'แจ้งราคาไม่สำเร็จ');
  };

  const reportUnavailable = () => {
    if (busyRef.current) return;
    Alert.alert('ซื้อไม่ได้ใช่ไหม?', 'ต้องอยู่ที่ร้านและถ่ายรูปหน้าร้านหรือชั้นวาง ระบบจะปิดงานและคืนเงินลูกค้า', [
      { text: 'ยังก่อน', style: 'cancel' },
      {
        text: 'ถ่ายรูปและปิดงาน',
        style: 'destructive',
        onPress: async () => {
          const uri = await takePhoto();
          if (uri && mountedRef.current) {
            run(() => reportErrandUnavailable(jobId, uri), 'แจ้งซื้อไม่ได้ไม่สำเร็จ');
          }
        },
      },
    ]);
  };

  return (
    <Card3D style={styles.card} padding={spacing.lg}>
      <Text style={[typography.h3, { color: colors.text }]}>ฝากซื้อ</Text>
      <Text style={[typography.caption, { color: colors.textMuted }]}>{errand.status_text}</Text>

      {errand.items.map((item, index) => (
        <View key={`${index}-${item.name}`} style={styles.row}>
          <Text style={[typography.body, styles.flex, { color: colors.text }]}>
            {item.name}
            {item.note ? ` (${item.note})` : ''}
          </Text>
          <Text style={[typography.bodyStrong, { color: colors.text }]}>x{item.qty}</Text>
        </View>
      ))}
      {!!errand.buyer_note && (
        <Text style={[typography.caption, { color: colors.textMuted }]}>โน้ต: {errand.buyer_note}</Text>
      )}

      <View style={styles.row}>
        <Text style={[typography.body, styles.flex, { color: colors.text }]}>งบสูงสุด (ค่าสินค้า + ค่าหิ้ว)</Text>
        <Text style={[typography.bodyStrong, { color: colors.text }]}>{formatBaht(errand.budget)}</Text>
      </View>
      {errand.item_price !== null && (
        <>
          <View style={styles.row}>
            <Text style={[typography.body, styles.flex, { color: colors.text }]}>ราคาหน้าร้านที่แจ้งไว้</Text>
            <Text style={[typography.bodyStrong, { color: colors.text }]}>{formatBaht(errand.item_price)}</Text>
          </View>
          <View style={styles.row}>
            <Text style={[typography.body, styles.flex, { color: colors.text }]}>ค่าหิ้วที่ลูกค้าจ่าย</Text>
            <Text style={[typography.bodyStrong, { color: colors.text }]}>{formatBaht(errand.service_fee ?? 0)}</Text>
          </View>
          {(errand.service_fee_net ?? 0) > 0 && (
            <View style={styles.row}>
              <Text style={[typography.body, styles.flex, { color: colors.text }]}>ค่าหิ้วที่คุณได้</Text>
              <Text style={[typography.bodyStrong, { color: colors.success }]}>{formatBaht(errand.service_fee_net ?? 0)}</Text>
            </View>
          )}
        </>
      )}

      {errand.can_set_price && (
        <View style={styles.block}>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            ใส่ราคาหน้าร้านตามจริง ลูกค้าเทียบกับใบเสร็จได้ ส่วนค่าหิ้วใส่แยกอีกช่อง อย่าเพิ่งซื้อจนกว่าลูกค้าจะยืนยัน
          </Text>
          <FocusInput
            value={price}
            onChangeText={setPrice}
            placeholder="ราคาหน้าร้านรวมทุกรายการ (บาท)"
            keyboardType="decimal-pad"
            maxLength={9}
            accessibilityLabel="ราคาหน้าร้านรวมทุกรายการ"
          />
          <FocusInput
            value={fee}
            onChangeText={setFee}
            placeholder="ค่าหิ้ว (บาท) ไม่คิดก็เว้นว่าง"
            keyboardType="decimal-pad"
            maxLength={9}
            accessibilityLabel="ค่าหิ้ว"
          />
          <Text style={[typography.caption, { color: previewNet > 0 ? colors.success : colors.textMuted }]}>
            {previewNet > 0
              ? `คุณได้ค่าหิ้ว ${formatBaht(previewNet)} หลังระบบหัก ${100 - sharePercent}% และได้ค่าสินค้าคืนเต็มจำนวน`
              : `ระบบหัก ${100 - sharePercent}% ของค่าหิ้ว ค่าสินค้าได้คืนเต็มจำนวน`}
          </Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            คุณซื้อแทนลูกค้า ไม่ใช่พนักงานหรือตัวแทนของร้าน ห้ามซื้อเหล้า เบียร์ บุหรี่ และยาให้ลูกค้า ถ้าลูกค้าขอเพิ่มทางแชทหรือโทรศัพท์ให้ปฏิเสธ
          </Text>
          <Button3D
            title={errand.item_price === null ? 'แจ้งราคาให้ลูกค้า' : 'แก้ราคา'}
            icon="hand-tap"
            fullWidth
            disabled={busy}
            onPress={submitPrice}
          />
        </View>
      )}
      {errand.can_pick_up && (
        <NoticeCard
          tone="success"
          icon="check-circle"
          title="ลูกค้ายืนยันราคาแล้ว ซื้อได้เลย"
          message="เก็บใบเสร็จไว้ ต้องถ่ายรูปตอนกดรับของ"
        />
      )}
      {errand.can_report_unavailable && (
        <TextAction icon="warning" title="ซื้อไม่ได้ / ของหมด" onPress={reportUnavailable} color={colors.danger} />
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  card: { marginBottom: spacing.lg },
  flex: { flex: 1 },
  row: { flexDirection: 'row', gap: spacing.sm, marginTop: spacing.sm },
  block: { gap: spacing.sm, marginTop: spacing.md, marginBottom: spacing.sm },
});

export default RiderErrandCard;
