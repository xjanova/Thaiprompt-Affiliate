/**
 * รายละเอียดงานของช่าง — GET /provider/bookings/{id}
 *
 * - งานตามอาชีพ (job.job): สรุปที่ลูกค้าแจ้ง · แชต/โทรในระบบ · ส่งสรุปราคาและเวลา · คืนงาน · คำบนปุ่มตามอาชีพ
 * - ปุ่มทั้งหมดขึ้นกับ job.actions เท่านั้น (can_accept / can_reject / can_start_journey / can_start_service / can_complete)
 * - งานใหม่: นับถอยหลังถึง response_deadline · รับงาน (ยืนยัน) · ปฏิเสธต้องใส่เหตุผล (ยืนยันอีกชั้น)
 * - ข้อมูลลูกค้า (เบอร์/ที่อยู่ละเอียด) มาหลังรับงานแล้ว — ไม่มีเบอร์ = ไม่แสดงปุ่มโทร
 * - นำทาง: iOS เปิด Apple Maps · Android เปิด Google Maps
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Linking, Platform, StyleSheet, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, EmptyState, Icon, Pill, PriceText, Screen, SectionHeader, resultHaptic } from '@/components/ui';
import { CategoryBadge, FormField, InfoRow, NoticeBar, StarRow } from '@/components/services/ServiceKit';
import { JobPaymentCard } from '@/components/services/JobPaymentCard';
import { AgreementCard, DestinationRow, TradeChecklist, TradeJobSummary } from '@/components/services/TradeJobKit';
import { CourierPickupCard } from '@/components/services/CourierPickupCard';
import { OrderChatButton } from '@/components/order-chat/OrderChatButton';
import { useCountdown } from '@/components/services/ProviderJobCard';
import { callPhone } from '@/components/rider/riderHelpers';
import { useTheme, spacing, typography } from '@/theme';
import {
  acceptProviderJob,
  advanceProviderJob,
  getProviderJob,
  proposeProviderAgreement,
  rejectProviderJob,
  respondProviderAgreement,
  returnJobPayment,
  withdrawProviderJob,
  type ProviderJob,
  type ProviderJobStep,
} from '@/services/api/providerApi';
import { formatDurationMinutes, formatThaiDateTimeShort, providerJobLabel, providerJobTone } from '@/utils/serviceBooking';

const WITHDRAW_REASONS = ['ป่วยหรือมีเหตุด่วน', 'รถหรืออุปกรณ์เสีย', 'ตกลงราคากันไม่ได้', 'งานไม่ตรงกับที่ทำได้'];
const REJECT_REASONS = ['ไม่สะดวกช่วงเวลานี้', 'อยู่ไกลเกินไป', 'ไม่มีอุปกรณ์สำหรับงานนี้', 'ติดงานอื่นอยู่'];

/** เปิดแผนที่นำทางไปพิกัด */
const openMaps = async (lat: number, lng: number, label: string) => {
  const dest = `${lat},${lng}`;
  const url =
    Platform.OS === 'ios'
      ? `http://maps.apple.com/?daddr=${encodeURIComponent(dest)}&q=${encodeURIComponent(label)}`
      : `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(dest)}&travelmode=driving`;
  try {
    await Linking.openURL(url);
  } catch {
    try {
      await Linking.openURL(`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(dest)}`);
    } catch {
      Alert.alert('เปิดแผนที่ไม่ได้', 'ติดตั้งหรือเปิดใช้แอปแผนที่แล้วลองใหม่นะ');
    }
  }
};

const STEP_COPY: Record<ProviderJobStep, { title: string; confirm?: string; done: string }> = {
  'start-journey': { title: 'เริ่มเดินทาง', done: 'แจ้งลูกค้าแล้วว่าคุณกำลังเดินทาง' },
  'start-service': { title: 'เริ่มให้บริการ', done: 'เริ่มให้บริการแล้ว' },
  complete: { title: 'งานเสร็จสิ้น', confirm: 'ยืนยันว่าทำงานเสร็จเรียบร้อยแล้ว? ลูกค้าจะได้รับแจ้งให้รีวิว', done: 'ปิดงานเรียบร้อย รายได้จะเข้ากระเป๋าตามรอบ' },
};

export default function ProviderJobDetailScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ id?: string }>();
  const jobId = Number(params.id);
  const validId = Number.isInteger(jobId) && jobId > 0;

  const [job, setJob] = useState<ProviderJob | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [rejectOpen, setRejectOpen] = useState(false);
  const [withdrawOpen, setWithdrawOpen] = useState(false);
  const [reason, setReason] = useState('');
  const [reasonOther, setReasonOther] = useState('');

  const mountedRef = useRef(true);
  const loadedRef = useRef(false);
  const busyRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!validId) {
        setError('ไม่พบงานนี้');
        setLoading(false);
        return;
      }
      if (mode === 'refresh') setRefreshing(true);
      const res = await getProviderJob(jobId);
      if (!mountedRef.current) return;
      if (res.success) {
        setJob(res.data);
        setError(null);
        loadedRef.current = true;
      } else if (mode !== 'silent' || !loadedRef.current) {
        setError(res.message);
      }
      setLoading(false);
      setRefreshing(false);
    },
    [jobId, validId]
  );

  useFocusEffect(
    useCallback(() => {
      load(loadedRef.current ? 'silent' : 'initial');
    }, [load])
  );

  const countdown = useCountdown(job?.actions.can_accept ? job.response_deadline : null);

  // ---------- การกระทำ (กันกดซ้ำด้วย busyRef + ปุ่มล็อกระหว่างรอ) ----------
  const run = async (fn: () => Promise<{ success: boolean; message: string }>, okTitle: string, okFallback: string) => {
    if (busyRef.current) return;
    busyRef.current = true;
    try {
      const res = await fn();
      if (!mountedRef.current) return;
      if (res.success) {
        resultHaptic('success');
        Alert.alert(okTitle, res.message || okFallback);
      } else {
        resultHaptic('error');
        Alert.alert('ทำรายการไม่สำเร็จ', res.message);
      }
      await load('silent');
    } finally {
      busyRef.current = false;
    }
  };

  const accept = () =>
    new Promise<void>((resolve) => {
      Alert.alert('รับงานนี้?', job?.job ? 'รับแล้วโทรหรือแชตคุยราคาและเวลากับลูกค้าได้ทันที' : 'เมื่อรับแล้ว ลูกค้าจะเห็นข้อมูลของคุณและรอคุณตามเวลานัด', [
        { text: 'ยังไม่รับ', style: 'cancel', onPress: () => resolve() },
        { text: 'รับงาน', onPress: () => run(() => acceptProviderJob(jobId), 'รับงานแล้ว', job?.job ? 'โทรหาลูกค้าเพื่อคุยราคาและเวลาได้เลย' : 'อย่าลืมไปตามเวลานัดนะ').finally(resolve) },
      ], { cancelable: true, onDismiss: () => resolve() });
    });

  const reject = () => {
    const finalReason = reason === 'other' ? reasonOther.trim() : reason;
    if (!finalReason) {
      Alert.alert('เลือกเหตุผลก่อนนะ', 'บอกเหตุผลที่ไม่รับงานนี้');
      return;
    }
    return new Promise<void>((resolve) => {
      Alert.alert('ปฏิเสธงานนี้?', `เหตุผล: ${finalReason}\nระบบจะส่งงานให้คนอื่น`, [
        { text: 'กลับไป', style: 'cancel', onPress: () => resolve() },
        {
          text: 'ปฏิเสธงาน',
          style: 'destructive',
          onPress: () =>
            run(() => rejectProviderJob(jobId, finalReason), 'ปฏิเสธงานแล้ว', 'ระบบจะส่งงานให้คนอื่น')
              .then(() => mountedRef.current && setRejectOpen(false))
              .finally(resolve),
        },
      ], { cancelable: true, onDismiss: () => resolve() });
    });
  };

  const withdraw = () => {
    const finalReason = reason === 'other' ? reasonOther.trim() : reason;
    if (!finalReason) {
      Alert.alert('เลือกเหตุผลก่อนนะ', 'ลูกค้าจะได้รู้ว่าทำไมต้องเปลี่ยนคน');
      return;
    }
    return new Promise<void>((resolve) => {
      Alert.alert('คืนงานนี้?', `เหตุผล: ${finalReason}\nระบบจะหาคนใหม่ให้ลูกค้า งานนี้จะไม่กลับมาที่คุณ`, [
        { text: 'กลับไป', style: 'cancel', onPress: () => resolve() },
        {
          text: 'คืนงาน',
          style: 'destructive',
          onPress: async () => {
            if (busyRef.current) return resolve();
            busyRef.current = true;
            const res = await withdrawProviderJob(jobId, finalReason);
            busyRef.current = false;
            resolve();
            if (!mountedRef.current) return;
            resultHaptic(res.success ? 'success' : 'error');
            Alert.alert(res.success ? 'คืนงานแล้ว' : 'คืนงานไม่สำเร็จ', res.message || 'ระบบกำลังหาคนใหม่ให้ลูกค้า');
            // คืนแล้วงานไม่ใช่ของคุณ เปิดหน้านี้ต่อไม่ได้
            if (res.success) router.replace('/provider' as never);
          },
        },
      ], { cancelable: true, onDismiss: () => resolve() });
    });
  };

  const advance = (step: ProviderJobStep) => {
    const copy = job?.job
      ? {
          'start-journey': { title: job.job.steps[0], done: 'แจ้งลูกค้าแล้ว', confirm: undefined },
          'start-service': { title: job.job.steps[1], done: 'แจ้งลูกค้าแล้ว', confirm: undefined },
          complete: { title: job.job.steps[2], done: 'ปิดงานแล้ว', confirm: job.job.payment?.state === 'held' ? 'ปิดงานเมื่อทำเสร็จแล้ว ลูกค้ายืนยันเมื่อไร ค่างานเข้ากระเป๋าคุณ' : 'ปิดงานเมื่อทำเสร็จและรับค่างานจากลูกค้าเรียบร้อยแล้ว' },
        }[step]
      : STEP_COPY[step];
    const go = () => run(() => advanceProviderJob(jobId, step), copy.title, copy.done);
    if (!copy.confirm) return go();
    return new Promise<void>((resolve) => {
      Alert.alert(`${copy.title}?`, copy.confirm, [
        { text: 'ยังไม่เสร็จ', style: 'cancel', onPress: () => resolve() },
        { text: 'ยืนยัน', onPress: () => go().finally(resolve) },
      ], { cancelable: true, onDismiss: () => resolve() });
    });
  };

  // =====================================================

  if (loading && !job) {
    return (
      <Screen title="รายละเอียดงาน">
        <EmptyState icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />
      </Screen>
    );
  }
  if (!job) {
    return (
      <Screen title="รายละเอียดงาน" onRefresh={() => load('refresh')} refreshing={refreshing}>
        <EmptyState variant="error" message={error || 'โหลดรายละเอียดงานไม่สำเร็จ'} onAction={() => load('initial')} secondaryActionLabel="กลับหน้าช่าง" onSecondaryAction={() => router.replace('/provider' as never)} />
      </Screen>
    );
  }

  const a = job.actions;
  const trade = job.job;
  const loc = job.location;
  const hasCoords = loc?.latitude != null && loc?.longitude != null && !(loc.latitude === 0 && loc.longitude === 0);
  const placeDetail = [loc?.building_name, loc?.floor_number && `ชั้น ${loc.floor_number}`, loc?.room_number && `ห้อง ${loc.room_number}`]
    .filter(Boolean)
    .join(' · ');
  const duration = formatDurationMinutes(job.duration_minutes);
  const phone = job.customer?.phone;
  const closed = ['completed', 'cancelled', 'provider_rejected'].includes(String(job.status));

  return (
    <Screen title="รายละเอียดงาน" subtitle={job.booking_number} onRefresh={() => load('refresh')} refreshing={refreshing}>
      {/* ---------- หัวงาน ---------- */}
      <Card3D padding={spacing.lg} style={styles.block}>
        <View style={styles.row}>
          <CategoryBadge name={job.service?.category?.name || job.service?.name || ''} icon={job.service?.category?.icon} color={job.service?.category?.color} size={52} />
          <View style={styles.flex}>
            <Text style={[typography.h2, { color: colors.textStrong }]}>{trade?.headline || job.service?.name || 'งานบริการ'}</Text>
            {!!(trade?.name || job.service?.category?.name) && (
              <Text style={[typography.caption, { color: colors.textMuted }]}>{trade?.name || job.service?.category?.name}</Text>
            )}
            <Pill label={providerJobLabel(job.status, job.status_text)} tone={providerJobTone(job.status)} style={styles.statusPill} />
          </View>
        </View>
        {trade ? (
          <View style={[styles.earnRow, { borderTopColor: colors.divider }]}>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{trade.agreed_price != null ? 'ค่างานที่ตกลงกัน' : 'ค่างานตกลงกับลูกค้า'}</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{trade.payment && trade.payment.state !== 'none' && trade.payment.state !== 'refunded' ? 'ลูกค้าจ่ายผ่านแพลตฟอร์ม ดูยอดหลังหัก GP ด้านล่าง' : 'ลูกค้าจ่ายให้คุณโดยตรงได้เต็มจำนวน หรือจ่ายผ่านแพลตฟอร์มโดยหัก GP'}</Text>
            </View>
            {trade.agreed_price != null && <PriceText amount={trade.agreed_price} size="xl" tone="gold" bold />}
          </View>
        ) : (
          <View style={[styles.earnRow, { borderTopColor: colors.divider }]}>
            <View>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{job.status === 'cancelled' || job.status === 'provider_rejected' ? 'รายได้ (งานไม่สำเร็จ)' : 'รายได้ของคุณ'}</Text>
              <PriceText amount={job.provider_earnings} size="xl" tone="gold" bold />
            </View>
            <View style={styles.alignEnd}>
              <Text style={[typography.caption, { color: colors.textMuted }]}>ลูกค้าจ่าย</Text>
              <PriceText amount={job.total_amount} size="md" />
            </View>
          </View>
        )}
        {!!countdown && <NoticeBar tone="warning" icon="timer" text={`ตอบรับภายใน ${countdown} ไม่งั้นงานจะส่งให้คนอื่น`} style={styles.gapTop} />}
        {a.can_accept && !countdown && !!job.response_deadline && (
          <NoticeBar tone="danger" icon="warning" text="เลยเวลาตอบรับแล้ว งานอาจถูกส่งให้คนอื่น" style={styles.gapTop} />
        )}
      </Card3D>

      {trade?.safety && !closed && <NoticeBar tone="danger" icon="warning" text={trade.safety} style={styles.block} />}

      {trade?.order?.courier && !closed && <CourierPickupCard order={trade.order.courier} style={styles.block} />}

      {/* ---------- คุยและตกลงกัน ---------- */}
      {trade?.can_chat && <OrderChatButton type="service" orderId={job.id} />}
      {trade && (
        <AgreementCard
          job={trade}
          other="ลูกค้า"
          propose={(input) => proposeProviderAgreement(job.id, input)}
          respond={(ok, at) => respondProviderAgreement(job.id, ok, at)}
          onChanged={() => load('silent')}
        />
      )}
      {trade?.payment && (
        <JobPaymentCard payment={trade.payment} other="ลูกค้า" viewer="provider" giveBack={() => returnJobPayment(job.id)} onChanged={() => load('silent')} />
      )}
      {trade && <TradeJobSummary job={trade} title="ลูกค้าแจ้งมาว่า" />}
      {trade && !closed && <TradeChecklist items={trade.checklist} title="ควรถามและเตรียม" />}

      {/* ---------- นัดหมาย / สถานที่ ---------- */}
      <SectionHeader title="นัดหมาย" />
      <Card3D padding={spacing.md} style={styles.block}>
        <InfoRow icon="calendar" label="วันเวลานัด" value={trade?.when_text ?? formatThaiDateTimeShort(job.scheduled_at)} />
        {!!duration && <InfoRow icon="clock" label="ใช้เวลาประมาณ" value={duration} />}
        <InfoRow
          icon="map-pin"
          label="สถานที่"
          value={
            <View>
              <Text style={[typography.body, { color: colors.textStrong }]}>{loc?.address || (trade?.online ? 'ออนไลน์' : 'จะแสดงที่อยู่เต็มหลังรับงาน')}</Text>
              {!!placeDetail && <Text style={[typography.caption, { color: colors.textMuted }]}>{placeDetail}</Text>}
              {job.distance_km != null && <Text style={[typography.caption, { color: colors.textMuted }]}>ห่างประมาณ {job.distance_km.toFixed(1)} กม.</Text>}
            </View>
          }
        />
        {trade && <DestinationRow job={trade} />}
        {!!loc?.landmark && <InfoRow icon="flag" label="จุดสังเกต" value={loc.landmark} />}
        <InfoRow
          icon="user"
          label="ลูกค้า"
          value={a.can_accept ? 'แสดงชื่อและเบอร์หลังรับงาน' : job.customer?.name || '-'}
          last={!!trade || !job.customer_notes}
        />
        {!trade && !!job.customer_notes && <InfoRow icon="note-pencil" label="ลูกค้าฝากบอก" value={job.customer_notes} last />}
        {/* ก่อนรับงาน/งานจบแล้ว ยังไม่ต้องนำทางหรือโทร */}
        {!a.can_accept && !closed && (hasCoords || !!phone) && (
          <View style={[styles.row, styles.gapTop]}>
            {hasCoords && (
              <Button3D
                title="นำทาง"
                icon="navigation-arrow"
                variant="navy"
                onPress={() => openMaps(loc!.latitude as number, loc!.longitude as number, job.service?.name || 'จุดนัดหมาย')}
                style={styles.flex}
              />
            )}
            {!!phone && <Button3D title="โทรหาลูกค้า" icon="phone" variant="secondary" onPress={() => callPhone(phone)} style={styles.flex} />}
          </View>
        )}
      </Card3D>

      {!!job.items?.length && (
        <>
          <SectionHeader title="รายการ" />
          <Card3D padding={spacing.md} style={styles.block}>
            {job.items.map((it, i) => (
              <View key={`${it.name}-${i}`} style={styles.itemRow}>
                <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
                  {it.name} × {it.quantity}
                </Text>
                <PriceText amount={it.price} size="sm" />
              </View>
            ))}
          </Card3D>
        </>
      )}

      {job.rating != null && job.rating > 0 && (
        <Card3D padding={spacing.lg} style={styles.block}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รีวิวจากลูกค้า</Text>
          <View style={styles.gapTop}>
            <StarRow value={job.rating} size={22} />
          </View>
          {!!job.review && <Text style={[typography.bodySm, styles.gapTop, { color: colors.text }]}>{job.review}</Text>}
        </Card3D>
      )}

      {/* ---------- ปุ่มตาม actions ---------- */}
      {a.can_accept && !rejectOpen && <Button3D title="รับงานนี้" icon="handshake" size="lg" fullWidth onPress={accept} loadingText="กำลังรับงาน..." style={styles.block} />}
      {a.can_start_journey && (
        <Button3D title={trade?.steps[0] ?? 'เริ่มเดินทาง'} icon="navigation-arrow" size="lg" fullWidth onPress={() => advance('start-journey')} loadingText="กำลังอัปเดต..." style={styles.block} />
      )}
      {a.can_start_service && (
        <Button3D title={trade?.steps[1] ?? 'ถึงแล้ว เริ่มให้บริการ'} icon="gear-six" size="lg" fullWidth onPress={() => advance('start-service')} loadingText="กำลังอัปเดต..." style={styles.block} />
      )}
      {a.can_complete && (
        <Button3D title={trade?.steps[2] ?? 'งานเสร็จสิ้น'} icon="check-circle" size="lg" fullWidth onPress={() => advance('complete')} loadingText="กำลังปิดงาน..." style={styles.block} />
      )}
      {a.can_reject && !rejectOpen && (
        <Button3D title="ไม่รับงานนี้" icon="x-circle" variant="secondary" fullWidth onPress={() => setRejectOpen(true)} style={styles.block} />
      )}
      {a.can_reject && rejectOpen && (
        <Card3D padding={spacing.lg} style={styles.block}>
          <Text style={[typography.h3, { color: colors.textStrong }]}>เหตุผลที่ไม่รับงาน</Text>
          <View style={[styles.chips, styles.gapTop]}>
            {REJECT_REASONS.map((r) => (
              <Chip key={r} label={r} size="sm" selected={reason === r} onPress={() => setReason(r)} />
            ))}
            <Chip label="อื่นๆ" size="sm" selected={reason === 'other'} onPress={() => setReason('other')} />
          </View>
          {reason === 'other' && <FormField label="ระบุเหตุผล" required value={reasonOther} onChangeText={setReasonOther} maxLength={300} />}
          <View style={[styles.row, styles.gapTopLg]}>
            <Button3D title="กลับไป" variant="secondary" onPress={() => setRejectOpen(false)} style={styles.flex} />
            <Button3D title="ยืนยันไม่รับ" variant="danger" onPress={reject} loadingText="กำลังส่ง..." style={styles.flex} />
          </View>
        </Card3D>
      )}

      {/* ---------- คืนงานที่รับไว้ ---------- */}
      {trade?.can_withdraw && !withdrawOpen && (
        <Button3D title="ไปไม่ได้แล้ว คืนงาน" icon="x-circle" variant="ghost" fullWidth onPress={() => setWithdrawOpen(true)} style={styles.block} />
      )}
      {trade?.can_withdraw && withdrawOpen && (
        <Card3D padding={spacing.lg} style={styles.block}>
          <Text style={[typography.h3, { color: colors.textStrong }]}>เหตุผลที่คืนงาน</Text>
          <View style={[styles.chips, styles.gapTop]}>
            {WITHDRAW_REASONS.map((r) => (
              <Chip key={r} label={r} size="sm" selected={reason === r} onPress={() => setReason(r)} />
            ))}
            <Chip label="อื่นๆ" size="sm" selected={reason === 'other'} onPress={() => setReason('other')} />
          </View>
          {reason === 'other' && <FormField label="ระบุเหตุผล" required value={reasonOther} onChangeText={setReasonOther} maxLength={300} />}
          <View style={[styles.row, styles.gapTopLg]}>
            <Button3D title="กลับไป" variant="secondary" onPress={() => setWithdrawOpen(false)} style={styles.flex} />
            <Button3D title="ยืนยันคืนงาน" variant="danger" onPress={withdraw} loadingText="กำลังคืนงาน..." style={styles.flex} />
          </View>
        </Card3D>
      )}

      {!a.can_accept && !a.can_start_journey && !a.can_start_service && !a.can_complete && !a.can_reject && (
        <View style={styles.doneRow}>
          <Icon name="info" size={16} color={colors.textMuted} />
          <Text style={[typography.caption, { color: colors.textMuted }]}>งานนี้ไม่มีขั้นตอนที่ต้องทำต่อ</Text>
        </View>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  statusPill: { marginTop: spacing.xs, alignSelf: 'flex-start' },
  block: { marginBottom: spacing.lg },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  gapTop: { marginTop: spacing.md },
  gapTopLg: { marginTop: spacing.lg },
  alignEnd: { alignItems: 'flex-end' },
  earnRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-end', marginTop: spacing.lg, paddingTop: spacing.md, borderTopWidth: StyleSheet.hairlineWidth },
  itemRow: { flexDirection: 'row', alignItems: 'center', paddingVertical: 4 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  doneRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.xs, marginTop: spacing.sm },
});
