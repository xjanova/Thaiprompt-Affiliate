/**
 * รายละเอียดการจองบริการ (ลูกค้า)
 *
 * - สถานะ + timeline · การ์ดช่าง (คะแนน) · แผนที่ติดตามช่างตอนเดินทาง/กำลังทำ (โพลทุก 20 วินาทีเฉพาะตอนเปิดหน้านี้)
 * - งานตามอาชีพ (booking.job): สรุปที่แจ้งไว้ · แชต/โทรในระบบ · ข้อตกลงราคาและเวลา · ค่าธรรมเนียมแยกจากค่างาน
 * - ยกเลิก: ดูค่ายกเลิกก่อน (GET cancellation-fee) → เลือกเหตุผล → ยืนยันอีกชั้น
 * - รีวิว 5 ดาวเมื่อ completed และยังไม่เคยให้คะแนน
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { IS_PLAY_BUILD } from '@/config/distribution';
import { Alert, StyleSheet, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import {
  Button3D,
  Card3D,
  Chip,
  EmptyState,
  Icon,
  LiveMap,
  PriceText,
  Screen,
  SectionHeader,
  formatBaht,
  resultHaptic,
  type LiveMapMarker,
} from '@/components/ui';
import {
  BookingStatusPill,
  BookingTimeline,
  FormField,
  InfoRow,
  NoticeBar,
  StarRow,
  firstImage,
} from '@/components/services/ServiceKit';
import { JobPaymentCard } from '@/components/services/JobPaymentCard';
import { AgreementCard, DestinationRow, TradeChecklist, TradeJobSummary } from '@/components/services/TradeJobKit';
import { OrderChatButton } from '@/components/order-chat/OrderChatButton';
import { useTheme, spacing, radii, typography } from '@/theme';
import {
  cancelServiceBooking,
  getBooking,
  getBookingLiveTracking,
  getCancellationFee,
  normalizeScope,
  confirmBookingJob,
  payBookingJob,
  proposeBookingAgreement,
  reportBookingJob,
  respondBookingAgreement,
  reviewServiceBooking,
  toLivePoint,
  type CancellationFee,
  type LiveTracking,
  type ServiceBooking,
} from '@/services/api/serviceBookingApi';
import {
  bookingStatusInfo,
  canReviewBooking,
  formatThaiDateTimeShort,
  isActiveBooking,
  isCancellableBooking,
  isTrackableBooking,
  toNum,
} from '@/utils/serviceBooking';
import { withProviderWord } from '@/utils/serviceTrades';
import { ScopeLines } from '@/components/services/ScopeLines';
import { callPhone } from '@/components/rider/riderHelpers';

const TRACK_POLL_MS = 20_000;
const ACTIVE_POLL_MS = 30_000;
const CANCEL_REASONS = ['เปลี่ยนแผน ไม่สะดวกแล้ว', 'เลือกวันหรือรายละเอียดผิด', 'รอนานเกินไป', 'ตกลงราคากันไม่ได้', 'หาคนอื่นได้แล้ว'];

export default function ServiceBookingDetailScreen() {
  const { colors } = useTheme();
  const params = useLocalSearchParams<{ id?: string }>();
  const bookingId = Number(params.id);

  const [booking, setBooking] = useState<ServiceBooking | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [tracking, setTracking] = useState<LiveTracking | null>(null);

  // ยกเลิก
  const [cancelOpen, setCancelOpen] = useState(false);
  const [fee, setFee] = useState<CancellationFee | null>(null);
  const [feeLoading, setFeeLoading] = useState(false);
  const [reason, setReason] = useState('');
  const [reasonOther, setReasonOther] = useState('');

  // รีวิว
  const [rating, setRating] = useState(0);
  const [review, setReview] = useState('');
  const [reviewed, setReviewed] = useState(false);

  const mountedRef = useRef(true);
  const loadedRef = useRef(false);
  const busyRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const validId = Number.isInteger(bookingId) && bookingId > 0;

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!validId) {
        setError('ไม่พบการจองนี้');
        setLoading(false);
        return;
      }
      if (mode === 'refresh') setRefreshing(true);
      const res = await getBooking(bookingId);
      if (!mountedRef.current) return;
      if (res.success && res.data) {
        setBooking(res.data);
        setError(null);
        loadedRef.current = true;
      } else if (!res.success && (mode !== 'silent' || !loadedRef.current)) {
        setError(res.message);
      }
      setLoading(false);
      setRefreshing(false);
    },
    [bookingId, validId]
  );

  useFocusEffect(
    useCallback(() => {
      load(loadedRef.current ? 'silent' : 'initial');
    }, [load])
  );

  const status = booking?.status;

  // ระหว่างยังไม่จบ → รีเฟรชสถานะเงียบๆ เป็นระยะ (เฉพาะตอนหน้านี้เปิดอยู่)
  useFocusEffect(
    useCallback(() => {
      if (!isActiveBooking(status)) return undefined;
      const t = setInterval(() => load('silent'), ACTIVE_POLL_MS);
      return () => clearInterval(t);
    }, [status, load])
  );

  // ติดตามตำแหน่งช่าง
  useFocusEffect(
    useCallback(() => {
      if (!validId || !isTrackableBooking(status)) {
        setTracking(null);
        return undefined;
      }
      let alive = true;
      const poll = async () => {
        const res = await getBookingLiveTracking(bookingId);
        if (alive && mountedRef.current && res.success) setTracking(res.data);
      };
      poll();
      const t = setInterval(poll, TRACK_POLL_MS);
      return () => {
        alive = false;
        clearInterval(t);
      };
    }, [bookingId, status, validId])
  );

  // ---------- ยกเลิก ----------
  const openCancel = async () => {
    if (busyRef.current) return;
    busyRef.current = true;
    setFeeLoading(true);
    try {
      const res = await getCancellationFee(bookingId);
      if (!mountedRef.current) return;
      if (res.success) {
        setFee(res.data);
        setCancelOpen(true);
      } else {
        Alert.alert('ยกเลิกไม่ได้ตอนนี้', res.message);
      }
    } finally {
      busyRef.current = false;
      if (mountedRef.current) setFeeLoading(false);
    }
  };

  const doCancel = async (finalReason: string) => {
    if (busyRef.current) return;
    busyRef.current = true;
    try {
      const res = await cancelServiceBooking(bookingId, finalReason);
      if (!mountedRef.current) return;
      if (res.success) {
        resultHaptic('success');
        setCancelOpen(false);
        Alert.alert('ยกเลิกการจองแล้ว', res.message || 'ถ้ามีการชำระเงินแล้ว ระบบจะคืนเงินตามเงื่อนไข');
        load('silent');
      } else {
        resultHaptic('error');
        Alert.alert('ยกเลิกไม่สำเร็จ', res.message);
      }
    } finally {
      busyRef.current = false;
    }
  };

  const confirmCancel = () => {
    const finalReason = reason === 'other' ? reasonOther.trim() : reason;
    if (!finalReason) {
      Alert.alert('เลือกเหตุผลก่อนนะ', 'บอกเหตุผลที่ยกเลิกเพื่อให้ทีมงานปรับปรุงบริการ');
      return;
    }
    const feeText = booking?.job
      ? booking.job.cancel_keeps_fee
        ? `ค่าธรรมเนียม ${formatBaht(booking.job.fee)} ไม่คืน เพราะมีคนรับงานแล้ว`
        : `คืนค่าธรรมเนียม ${formatBaht(booking.job.fee)} เต็มจำนวน`
      : fee && fee.fee > 0
        ? `มีค่ายกเลิก ฿${fee.fee.toLocaleString('th-TH', { maximumFractionDigits: 2 })}${fee.reason ? ` (${fee.reason})` : ''}`
        : 'ไม่มีค่ายกเลิก';
    return new Promise<void>((resolve) => {
      const jobText = booking?.job?.payment && ['held', 'disputed'].includes(booking.job.payment.state) ? `\nค่างาน ${formatBaht(booking.job.payment.amount)} ที่พักไว้คืนเต็มจำนวน` : '';
      Alert.alert('ยืนยันยกเลิกการจอง?', `${feeText}${jobText}\nเหตุผล: ${finalReason}`, [
        { text: 'ไม่ยกเลิก', style: 'cancel', onPress: () => resolve() },
        { text: 'ยกเลิกการจอง', style: 'destructive', onPress: () => doCancel(finalReason).finally(resolve) },
      ], { cancelable: true, onDismiss: () => resolve() });
    });
  };

  // ---------- รีวิว ----------
  const submitReview = async () => {
    if (busyRef.current) return;
    if (rating < 1) {
      Alert.alert('ให้คะแนนก่อนนะ', 'แตะดาว 1-5 ดวง');
      return;
    }
    busyRef.current = true;
    try {
      const res = await reviewServiceBooking(bookingId, rating, review);
      if (!mountedRef.current) return;
      if (res.success) {
        resultHaptic('success');
        setReviewed(true);
        Alert.alert('ขอบคุณสำหรับรีวิว', res.message || 'คะแนนของคุณช่วยให้ช่างพัฒนาบริการ');
        load('silent');
      } else {
        resultHaptic('error');
        Alert.alert('ส่งรีวิวไม่สำเร็จ', res.message);
      }
    } finally {
      busyRef.current = false;
    }
  };

  // =====================================================

  if (loading && !booking) {
    return (
      <Screen title="รายละเอียดการจอง">
        <EmptyState icon="receipt" title="กำลังโหลด..." message="รอสักครู่นะ" />
      </Screen>
    );
  }
  if (!booking) {
    return (
      <Screen title="รายละเอียดการจอง" onRefresh={() => load('refresh')} refreshing={refreshing}>
        <EmptyState variant="error" message={error || 'โหลดรายละเอียดการจองไม่สำเร็จ'} onAction={() => load('initial')} />
      </Screen>
    );
  }

  const info = bookingStatusInfo(booking.status);
  const job = booking.job ?? null;
  const word = job?.provider_word ?? null;
  const say = (text: string) => withProviderWord(text, word);
  const p = booking.provider;
  const providerName = p?.display_name || p?.name;
  const providerPhoto = firstImage(p?.profile_photo_url || p?.profile_photo);
  const providerRating = toNum(p?.rating);
  const location = (booking.locations || []).find((l) => l.type === 'service') || (booking.locations || [])[0] || null;
  const servicePoint = tracking?.service || toLivePoint(location);
  const markers: LiveMapMarker[] = [];
  if (servicePoint) markers.push({ id: 'home', kind: 'home', latitude: servicePoint.latitude, longitude: servicePoint.longitude, label: say('จุดให้บริการ') });
  if (tracking?.provider) {
    markers.push({
      id: 'provider',
      kind: 'rider',
      latitude: tracking.provider.latitude,
      longitude: tracking.provider.longitude,
      label: providerName || say('ช่าง'),
      photoUrl: providerPhoto,
    });
  }
  const showReview = canReviewBooking(booking) && !reviewed;
  const cancellable = booking.can_cancel ?? isCancellableBooking(booking.status);
  // ให้คะแนนไปแล้ว → ไม่ชวนให้คะแนนซ้ำ
  const scope = normalizeScope(booking.provider_scope);
  const hint = booking.status === 'completed' && !showReview ? 'ขอบคุณที่ใช้บริการ' : job?.can_chat && booking.status === 'provider_accepted' ? `โทรหรือแชตคุยราคาและเวลากับ${job.provider_word}ได้เลย` : say(info.hint);

  return (
    <Screen title="รายละเอียดการจอง" subtitle={booking.booking_number} onRefresh={() => load('refresh')} refreshing={refreshing}>
      {/* ---------- สถานะ ---------- */}
      <Card3D padding={spacing.lg} style={styles.block}>
        <View style={styles.row}>
          <View style={styles.flex}>
            <Text style={[typography.h2, { color: colors.textStrong }]}>{job?.headline || booking.service?.name || 'บริการ'}</Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>{job ? `${job.name} · ${job.when_text}` : formatThaiDateTimeShort(booking.scheduled_at)}</Text>
          </View>
          <BookingStatusPill status={booking.status} word={word} />
        </View>
        {!!booking.search_note && <NoticeBar tone="warning" icon="clock" text={booking.search_note} style={styles.gapTop} />}
        {!!hint && <NoticeBar tone={info.tone === 'danger' ? 'danger' : 'info'} icon="info" text={hint} style={styles.gapTop} />}
        {booking.status === 'cancelled' && !!booking.cancellation_reason && (
          <Text style={[typography.bodySm, styles.gapTop, { color: colors.textMuted }]}>เหตุผล: {booking.cancellation_reason}</Text>
        )}
        <View style={styles.gapTopLg}>
          <BookingTimeline status={booking.status} word={word} online={job?.online} />
        </View>
      </Card3D>

      {job?.safety && isActiveBooking(booking.status) && <NoticeBar tone="danger" icon="warning" text={job.safety} style={styles.block} />}

      {job?.order?.id && (
        <Button3D
          title={`ดูคำสั่งซื้อ ${job.order.order_number}`}
          icon="receipt"
          variant="secondary"
          size="md"
          fullWidth
          onPress={() => router.push(`/order/${job.order!.id}` as never)}
          style={styles.block}
        />
      )}

      {/* ---------- คุยและตกลงกัน ---------- */}
      {job && !!providerName && <OrderChatButton type="service" orderId={booking.id} />}
      {job && (
        <AgreementCard
          job={job}
          other={job.provider_word}
          propose={(input) => proposeBookingAgreement(booking.id, input)}
          respond={(accept, at) => respondBookingAgreement(booking.id, accept, at)}
          onChanged={() => load('silent')}
        />
      )}
      {job?.payment && (
        <JobPaymentCard
          payment={job.payment}
          other={job.provider_word}
          viewer="customer"
          pay={(amount) => payBookingJob(booking.id, amount)}
          confirm={() => confirmBookingJob(booking.id)}
          report={(type, description) => reportBookingJob(booking.id, type, description)}
          onTopUp={() => router.push('/wallet-topup' as never)}
          onChanged={() => load('silent')}
        />
      )}

      {/* ---------- แผนที่ติดตาม ---------- */}
      {!job?.online && isTrackableBooking(booking.status) && markers.length > 0 && (
        <View style={styles.block}>
          <SectionHeader title={say('ติดตามช่าง')} subtitle={tracking?.provider ? 'อัปเดตทุก 20 วินาที' : say('รอตำแหน่งจากช่าง')} />
          <LiveMap markers={markers} height={240} followId={tracking?.provider ? 'provider' : undefined} accessibilityLabel={say('แผนที่ตำแหน่งช่าง')} />
        </View>
      )}

      {/* ---------- ช่าง ---------- */}
      <SectionHeader title={word ?? 'ผู้ให้บริการ'} />
      <Card3D padding={spacing.lg} style={styles.block}>
        {p && providerName ? (
          <>
          <View style={styles.row}>
            {providerPhoto ? (
              <Image source={{ uri: providerPhoto }} style={styles.avatar} contentFit="cover" />
            ) : (
              <View style={[styles.avatar, styles.center, { backgroundColor: colors.navySoft }]}>
                <Icon name="user" size={26} color={colors.navy} />
              </View>
            )}
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{providerName}</Text>
              <View style={styles.ratingRow}>
                <Icon name="star" size={14} color={colors.gold} weight="fill" />
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  {providerRating > 0 ? `${providerRating.toFixed(1)} (${toNum(p.total_reviews)} รีวิว)` : 'ยังไม่มีรีวิว'}
                </Text>
              </View>
            </View>
            {!!(tracking?.provider?.phone || p.phone) && isActiveBooking(booking.status) && (
              <Button3D title="โทร" icon="phone" size="sm" variant="secondary" onPress={() => callPhone(tracking?.provider?.phone || p.phone)} />
            )}
          </View>
          {!!scope?.years && <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>{`ประสบการณ์ ${scope.years} ปี`}</Text>}
          {!!scope && <ScopeLines scope={scope} />}
          </>
        ) : (
          <View style={styles.row}>
            <Icon name="magnifying-glass" size={22} color={colors.textMuted} />
            <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>
              {booking.status === 'cancelled' ? 'ไม่มีผู้ให้บริการ' : booking.status === 'pending' ? say('ระบบจะเริ่มหาช่างหลังชำระเงินแล้ว') : say('ระบบกำลังหาช่างให้คุณ จะแจ้งเตือนทันทีเมื่อมีช่างรับงาน')}
            </Text>
          </View>
        )}
      </Card3D>

      {job && <TradeJobSummary job={job} title={`ที่แจ้ง${job.provider_word}ไว้`} />}
      {job && isActiveBooking(booking.status) && <TradeChecklist items={job.checklist} title="เตรียมไว้ก่อน" />}

      {/* ---------- รายละเอียด ---------- */}
      <SectionHeader title="รายละเอียด" />
      <Card3D padding={spacing.md} style={styles.block}>
        <InfoRow icon="calendar" label="วันเวลานัด" value={job?.when_text ?? formatThaiDateTimeShort(booking.scheduled_at)} />
        <InfoRow
          icon="map-pin"
          label="สถานที่"
          value={
            [location?.address, location?.building_name, location?.floor_number && `ชั้น ${location.floor_number}`, location?.room_number && `ห้อง ${location.room_number}`]
              .filter(Boolean)
              .join(' · ') || (job?.online ? 'ออนไลน์' : '-')
          }
        />
        {!!location?.landmark && <InfoRow icon="flag" label="จุดสังเกต" value={location.landmark} />}
        {job && <DestinationRow job={job} />}
        {!job && !!booking.customer_notes && <InfoRow icon="note-pencil" label="ฝากบอกช่าง" value={booking.customer_notes} />}
        <InfoRow
          icon="credit-card"
          label={job ? 'จ่ายค่าธรรมเนียมด้วย' : 'ชำระเงิน'}
          value={`${booking.payment_method === 'tpix' ? (IS_PLAY_BUILD ? 'ชำระทางเว็บไซต์' : 'เหรียญ TPIX') : booking.payment_method === 'promptpay' ? 'พร้อมเพย์' : booking.payment_method === 'wallet' ? 'กระเป๋าเงิน' : booking.payment_method || '-'}${
            job?.fee_state === 'held' ? ' · ล็อกไว้ ยังไม่ตัด' : booking.payment_status === 'paid' ? ' · ชำระแล้ว' : booking.payment_status === 'refunded' ? ' · คืนเงินแล้ว' : booking.status === 'pending' ? ' · ยังไม่ชำระ' : ''
          }`}
          last
        />
      </Card3D>

      <Card3D variant="inset" padding={spacing.lg} style={styles.block}>
        {job ? (
          <>
            <Line label="ค่าธรรมเนียมต่อบิล" amount={job.fee} strong />
            {job.agreed_price != null && <Line label="ค่างานที่ตกลงกัน" amount={job.agreed_price} />}
            <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>
              {job.payment && job.payment.state !== 'none' && job.payment.state !== 'refunded' ? 'ค่างานจ่ายผ่านแพลตฟอร์ม แยกจากค่าธรรมเนียม' : `ค่างานจ่ายกับ${job.provider_word}โดยตรง หรือผ่านแพลตฟอร์มก็ได้ ไม่รวมในยอดนี้`}
              {isActiveBooking(booking.status) ? (job.cancel_keeps_fee ? ' ถ้าคุณยกเลิกตอนนี้ ไม่คืนค่าธรรมเนียม' : ' ค่าธรรมเนียมล็อกไว้ก่อน ตัดเมื่อมีคนรับงาน ไม่มีคนรับหรือยกเลิกก่อนมีคนรับ คืนเต็มจำนวน') : ''}
            </Text>
          </>
        ) : (
          <>
            {toNum(booking.base_price) > 0 && <Line label="ค่าบริการ" amount={toNum(booking.base_price)} />}
            {toNum(booking.options_price) > 0 && <Line label="ตัวเลือกเพิ่มเติม" amount={toNum(booking.options_price)} />}
            {toNum(booking.distance_price) > 0 && <Line label="ค่าเดินทาง" amount={toNum(booking.distance_price)} />}
            {toNum(booking.tax_amount) > 0 && <Line label="ภาษี" amount={toNum(booking.tax_amount)} />}
            {toNum(booking.discount_amount) > 0 && <Line label="ส่วนลด" amount={-toNum(booking.discount_amount)} />}
            <View style={[styles.divider, { backgroundColor: colors.divider }]} />
            <Line label="ยอดรวม" amount={toNum(booking.total_amount)} strong />
          </>
        )}
      </Card3D>

      {/* ---------- รีวิว ---------- */}
      {showReview && (
        <>
          <SectionHeader title={say('ให้คะแนนช่าง')} />
          <Card3D padding={spacing.lg} style={styles.block}>
            <View style={styles.centerRow}>
              <StarRow value={rating} onChange={setRating} size={36} />
            </View>
            <FormField label="เล่าประสบการณ์ (ไม่บังคับ)" value={review} onChangeText={setReview} multiline maxLength={1000} placeholder="เช่น มาตรงเวลา งานเรียบร้อย" />
            <Button3D title="ส่งรีวิว" icon="paper-plane-tilt" fullWidth onPress={submitReview} loadingText="กำลังส่ง..." style={styles.gapTopLg} />
          </Card3D>
        </>
      )}
      {booking.status === 'completed' && !showReview && toNum(booking.rating) > 0 && (
        <Card3D padding={spacing.lg} style={styles.block}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รีวิวของคุณ</Text>
          <View style={styles.gapTop}>
            <StarRow value={toNum(booking.rating)} size={22} />
          </View>
          {!!booking.review && <Text style={[typography.bodySm, styles.gapTop, { color: colors.text }]}>{booking.review}</Text>}
        </Card3D>
      )}

      {/* ---------- ยกเลิก ---------- */}
      {cancellable && !cancelOpen && (
        <Button3D
          title="ยกเลิกการจอง"
          icon="x-circle"
          variant="secondary"
          fullWidth
          loading={feeLoading}
          loadingText="กำลังตรวจค่ายกเลิก..."
          onPress={openCancel}
          style={styles.block}
        />
      )}
      {cancellable && cancelOpen && (
        <Card3D padding={spacing.lg} style={styles.block}>
          <Text style={[typography.h3, { color: colors.textStrong }]}>ยกเลิกการจอง</Text>
          <NoticeBar
            tone={(job ? job.cancel_keeps_fee : fee && fee.fee > 0) ? 'warning' : 'success'}
            icon={(job ? job.cancel_keeps_fee : fee && fee.fee > 0) ? 'warning' : 'check-circle'}
            text={
              job
                ? job.cancel_keeps_fee
                  ? `มีคนรับงานแล้ว ถ้ายกเลิกจะไม่คืนค่าธรรมเนียม ${formatBaht(job.fee)}`
                  : `ยกเลิกตอนนี้ คืนค่าธรรมเนียม ${formatBaht(job.fee)} เต็มจำนวน`
                : fee && fee.fee > 0
                ? `มีค่ายกเลิก ฿${fee.fee.toLocaleString('th-TH', { maximumFractionDigits: 2 })}${fee.percentage ? ` (${fee.percentage}%)` : ''}${fee.reason ? ` — ${fee.reason}` : ''}`
                : 'ยกเลิกตอนนี้ไม่มีค่าใช้จ่าย'
            }
            style={styles.gapTop}
          />
          <Text style={[typography.bodySm, styles.gapTopLg, { color: colors.textStrong }]}>เหตุผลที่ยกเลิก</Text>
          <View style={[styles.chips, styles.gapTop]}>
            {CANCEL_REASONS.map((r) => (
              <Chip key={r} label={r} size="sm" selected={reason === r} onPress={() => setReason(r)} />
            ))}
            <Chip label="อื่นๆ" size="sm" selected={reason === 'other'} onPress={() => setReason('other')} />
          </View>
          {reason === 'other' && (
            <FormField label="ระบุเหตุผล" value={reasonOther} onChangeText={setReasonOther} maxLength={300} />
          )}
          <View style={[styles.row, styles.gapTopLg]}>
            <Button3D title="ไม่ยกเลิก" variant="secondary" onPress={() => setCancelOpen(false)} style={styles.flex} />
            <Button3D title="ยืนยันยกเลิก" variant="danger" onPress={confirmCancel} loadingText="กำลังยกเลิก..." style={styles.flex} />
          </View>
        </Card3D>
      )}

      <Button3D title="ติดต่อทีมงาน" icon="headset" variant="ghost" onPress={() => router.push('/support' as never)} />
    </Screen>
  );
}

const Line: React.FC<{ label: string; amount: number; strong?: boolean }> = ({ label, amount, strong }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.line}>
      <Text style={[strong ? typography.bodyStrong : typography.bodySm, { color: strong ? colors.textStrong : colors.textMuted }]}>{label}</Text>
      <PriceText amount={amount} size={strong ? 'lg' : 'sm'} tone={strong ? 'gold' : 'default'} bold={strong} />
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { alignItems: 'center', justifyContent: 'center' },
  block: { marginBottom: spacing.lg },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  centerRow: { alignItems: 'center' },
  gapTop: { marginTop: spacing.sm },
  gapTopLg: { marginTop: spacing.lg },
  avatar: { width: 54, height: 54, borderRadius: radii.md },
  ratingRow: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  line: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 3 },
  divider: { height: 1, marginVertical: spacing.sm },
});
