/**
 * จองบริการ — เลือกวันเวลา · ที่อยู่ (สมุดที่อยู่ของแอป ต้องปักหมุด) · รายละเอียด · ราคาประเมิน · วิธีชำระ → ยืนยัน
 *
 * - ราคา: POST /services/calculate-price (distance_km = 0 → ราคาก่อนค่าเดินทาง ยอดจริงคำนวณตอนจองโดย server)
 * - POST /bookings → แสดง message จาก server (เจอช่างแล้ว / กำลังหา + คืนเงินอัตโนมัติ) แล้วไปหน้ารายละเอียดการจอง
 * - วิธีชำระ: กระเป๋าเงิน (server รองรับแค่นี้) + เหรียญ TPIX เมื่อ server เปิดรับ → data.tpix → /tpix-pay/{reference}
 * - แสดงยอดกระเป๋า · ไม่พอ → ชวนเติมเงิน (server ตอบ 400 "ยอดเงินในกระเป๋าไม่เพียงพอ ...")
 * - กันกดซ้ำ: submittingRef + ปุ่ม Button3D (usePressGuard) · ถอดหน้าระหว่างรอ → ไม่ setState
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, EmptyState, Icon, PriceText, Screen, SectionHeader, formatBaht, resultHaptic } from '@/components/ui';
import { FormField, NoticeBar } from '@/components/services/ServiceKit';
import { useAuthStore } from '@/stores/authStore';
import { useTheme, spacing, radii, typography } from '@/theme';
import { getAddresses, type Address } from '@/services/api/shopApi';
import { getWallet } from '@/services/api';
import { normalizeTpixPayment, rememberTpixPayment } from '@/services/api/tpixApi';
import { useTpixSpot } from '@/stores/tpixPriceStore';
import { IS_PLAY_BUILD } from '@/config/distribution';
import { newIdempotencyKey } from '@/services/api/client';
import {
  calculateServicePrice,
  createServiceBooking,
  getService,
  isInsufficientBalance,
  type ServiceItem,
  type ServicePaymentMethod,
  type ServicePricing,
} from '@/services/api/serviceBookingApi';
import { guardKycRequired } from '@/services/ekyc/kycGate';
import { buildDayOptions, buildTimeSlots, combineDayTime, formatThaiDateTimeShort, toNum } from '@/utils/serviceBooking';
import { isValidThaiMobile, onlyDigits } from '@/utils/thaiId';

const PAYMENT_LABEL: Record<ServicePaymentMethod, string> = {
  wallet: 'กระเป๋าเงิน',
  tpix: 'เหรียญ TPIX',
};

/** แถวยอดในกล่องราคา */
const PriceLine: React.FC<{ label: string; amount: number; strong?: boolean }> = ({ label, amount, strong }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.priceLine}>
      <Text style={[strong ? typography.bodyStrong : typography.bodySm, { color: strong ? colors.textStrong : colors.textMuted }]}>{label}</Text>
      <PriceText amount={amount} size={strong ? 'lg' : 'sm'} tone={strong ? 'gold' : 'default'} bold={strong} />
    </View>
  );
};

export default function BookServiceScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const user = useAuthStore((s) => s.user);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const { paymentsEnabled: tpixPaymentsEnabled } = useTpixSpot(isAuthenticated);
  // build Google Play: ซ่อนการชำระ/แสดงเหรียญ TPIX ทั้งหมด (ยื่นนโยบายคริปโตกับ Play ทีหลัง) — config/distribution.ts
  const tpixAvailable = !IS_PLAY_BUILD && tpixPaymentsEnabled === true;
  const [walletBalance, setWalletBalance] = useState<number | null>(null);
  const params = useLocalSearchParams<{ id?: string }>();
  const serviceId = Number(params.id);

  const [service, setService] = useState<ServiceItem | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);

  const days = useMemo(() => buildDayOptions(7), []);
  const [dayKey, setDayKey] = useState(days[0]?.key ?? '');
  const [time, setTime] = useState<string | null>(null);

  const [addresses, setAddresses] = useState<Address[]>([]);
  const [addressesLoaded, setAddressesLoaded] = useState(false);
  const [addressId, setAddressId] = useState<number | null>(null);

  const [building, setBuilding] = useState('');
  const [floor, setFloor] = useState('');
  const [room, setRoom] = useState('');
  const [landmark, setLandmark] = useState('');
  const [contactName, setContactName] = useState(user?.name || '');
  const [contactPhone, setContactPhone] = useState(user?.phone || '');
  const [notes, setNotes] = useState('');
  const [payment, setPayment] = useState<ServicePaymentMethod>('wallet');

  const [pricing, setPricing] = useState<ServicePricing | null>(null);
  const [pricingError, setPricingError] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const mountedRef = useRef(true);
  const submittingRef = useRef(false);
  const idemRef = useRef<{ sig: string; key: string } | null>(null);
  const contactTouchedRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // ---------- โหลดบริการ + ราคา ----------
  const loadService = useCallback(async () => {
    if (!Number.isInteger(serviceId) || serviceId <= 0) {
      setLoadError('ไม่พบบริการนี้');
      setLoading(false);
      return;
    }
    setLoading(true);
    const [svc, price] = await Promise.all([getService(serviceId), calculateServicePrice(serviceId, 0)]);
    if (!mountedRef.current) return;
    if (svc.success && svc.data) {
      setService(svc.data);
      setLoadError(null);
    } else if (!svc.success) {
      setLoadError(svc.message);
    }
    if (price.success) {
      setPricing(price.data || null);
      setPricingError(null);
    } else {
      setPricingError(price.message);
    }
    setLoading(false);
  }, [serviceId]);

  useEffect(() => {
    loadService();
  }, [loadService]);

  // ---------- ที่อยู่ (โหลดใหม่ทุกครั้งที่กลับมาหน้านี้ — ผู้ใช้อาจไปเพิ่ม/ปักหมุดมา) ----------
  const loadAddresses = useCallback(async () => {
    const res = await getAddresses();
    if (!mountedRef.current) return;
    if (res.success) {
      const list = Array.isArray(res.data) ? res.data : [];
      setAddresses(list);
      setAddressId((prev) => {
        if (prev && list.some((a) => a.id === prev)) return prev;
        const pick = list.find((a) => a.is_default && a.has_location) || list.find((a) => a.has_location) || list[0];
        return pick ? pick.id : null;
      });
    }
    setAddressesLoaded(true);
  }, []);

  // ยอดกระเป๋า (กลับจากหน้าเติมเงิน → โหลดใหม่)
  const loadWallet = useCallback(async () => {
    const res = await getWallet();
    if (!mountedRef.current) return;
    const balance = Number(res?.data?.balance);
    if (res?.success && Number.isFinite(balance)) setWalletBalance(balance);
  }, []);

  useFocusEffect(
    useCallback(() => {
      loadAddresses();
      loadWallet();
    }, [loadAddresses, loadWallet])
  );

  // server ปิดรับ TPIX ระหว่างอยู่หน้านี้ → กลับไปกระเป๋าเงิน
  useEffect(() => {
    if (payment === 'tpix' && !tpixAvailable) setPayment('wallet');
  }, [payment, tpixAvailable]);

  const selectedAddress = addresses.find((a) => a.id === addressId) || null;

  // เลือกที่อยู่ → เติมชื่อ/เบอร์ผู้ติดต่อ (ถ้าผู้ใช้ยังไม่แก้เอง)
  useEffect(() => {
    if (!selectedAddress || contactTouchedRef.current) return;
    if (selectedAddress.recipient_name) setContactName(selectedAddress.recipient_name);
    if (selectedAddress.phone_number) setContactPhone(selectedAddress.phone_number);
  }, [selectedAddress]);

  const day = days.find((d) => d.key === dayKey) || days[0];
  const slots = useMemo(() => (day ? buildTimeSlots(day.date) : []), [day]);

  // วันที่เลือกไม่มีเวลาที่ใช้ได้แล้ว (เช่น ดึกแล้ว) → ล้างเวลาที่เลือก
  useEffect(() => {
    if (time && !slots.includes(time)) setTime(null);
  }, [slots, time]);

  const total = toNum(pricing?.total_amount, toNum(service?.base_price));
  const walletShort = payment === 'wallet' && walletBalance !== null && walletBalance < total;

  const promptTopUp = (message?: string) =>
    Alert.alert(
      'ยอดเงินในกระเป๋าไม่พอ',
      message || `ต้องจ่ายประมาณ ${formatBaht(total, { decimals: 2 })} แต่มี ${formatBaht(walletBalance ?? 0, { decimals: 2 })}`,
      [
        { text: 'ไว้ก่อน', style: 'cancel' },
        ...(tpixAvailable ? [{ text: 'จ่ายด้วย TPIX', onPress: () => setPayment('tpix') }] : []),
        { text: 'เติมเงิน', onPress: () => router.push('/wallet-topup' as never) },
      ]
    );

  // ---------- ตรวจ + ส่ง ----------
  const validate = (): Record<string, string> => {
    const e: Record<string, string> = {};
    if (!time) e.time = 'เลือกเวลาที่สะดวกก่อนนะ';
    if (!selectedAddress) e.address = 'เลือกที่อยู่ที่ให้ช่างไปก่อนนะ';
    else if (!selectedAddress.has_location || selectedAddress.latitude == null || selectedAddress.longitude == null) {
      e.address = 'ที่อยู่นี้ยังไม่ได้ปักหมุด ปักหมุดก่อน ช่างจะได้ไปถูกที่';
    }
    if (!contactName.trim()) e.contact_name = 'กรอกชื่อผู้ติดต่อ';
    if (!isValidThaiMobile(contactPhone)) e.contact_phone = 'เบอร์มือถือต้องขึ้นต้นด้วย 0 และมี 10 หลัก';
    return e;
  };

  const doSubmit = async (scheduledIso: string) => {
    if (submittingRef.current || !service || !selectedAddress) return;
    submittingRef.current = true;
    try {
      const body = {
        service_id: service.id,
        scheduled_at: scheduledIso,
        customer_latitude: Number(selectedAddress.latitude),
        customer_longitude: Number(selectedAddress.longitude),
        customer_address: selectedAddress.full_address || selectedAddress.address_line_1,
        ...(building.trim() ? { building_name: building.trim() } : {}),
        ...(floor.trim() ? { floor_number: floor.trim() } : {}),
        ...(room.trim() ? { room_number: room.trim() } : {}),
        ...(landmark.trim() ? { landmark: landmark.trim() } : {}),
        contact_name: contactName.trim(),
        contact_phone: onlyDigits(contactPhone),
        ...(notes.trim() ? { customer_notes: notes.trim().slice(0, 1000) } : {}),
        payment_method: payment,
      };
      // คีย์เดิมต่อข้อมูลชุดเดิม → กดซ้ำหลังเน็ตหลุด server ตอบการจองเดิม ไม่ตัดเงินสองรอบ
      const sig = JSON.stringify(body);
      if (!idemRef.current || idemRef.current.sig !== sig) {
        idemRef.current = { sig, key: newIdempotencyKey() };
      }
      const res = await createServiceBooking(body, idemRef.current.key);
      if (!mountedRef.current) return;
      if (res.success) {
        idemRef.current = null;
        resultHaptic('success');
        const bookingId = res.data?.id;
        if (payment === 'tpix') {
          const tpix = normalizeTpixPayment((res.data as unknown as Record<string, unknown> | undefined)?.tpix);
          if (tpix?.reference) {
            rememberTpixPayment(tpix);
            router.replace(`/tpix-pay/${tpix.reference}?from=booking` as never);
            return;
          }
          Alert.alert('สร้างการจองแล้ว', 'แต่ยังออกยอดเหรียญ TPIX ไม่ได้ ดูสถานะได้ที่หน้าการจอง', [
            { text: 'ดูการจอง', onPress: () => router.replace((bookingId ? `/services/bookings/${bookingId}` : '/services/bookings') as never) },
          ]);
          return;
        }
        Alert.alert('จองบริการแล้ว', res.message || 'ระบบกำลังหาช่างให้คุณ ถ้าไม่มีผู้รับงาน ระบบคืนเงินให้อัตโนมัติ', [
          {
            text: 'ดูการจอง',
            onPress: () =>
              router.replace((bookingId ? `/services/bookings/${bookingId}` : '/services/bookings') as never),
          },
        ]);
        return;
      }
      resultHaptic('error');
      if (guardKycRequired(res, 'checkout')) return;
      if (res.code === 'VALIDATION_ERROR' && res.errors) {
        const mapped: Record<string, string> = {};
        for (const [k, v] of Object.entries(res.errors)) if (Array.isArray(v) && v[0]) mapped[k] = String(v[0]);
        setErrors(mapped);
      }
      if (payment === 'wallet' && isInsufficientBalance(res)) {
        loadWallet();
        promptTopUp(res.message);
        return;
      }
      // ออกยอด TPIX ไม่สำเร็จ → server ปิดการจองนั้นให้แล้ว (ยังไม่ตัดเงิน) ลองใหม่หรือเปลี่ยนวิธีจ่ายได้
      Alert.alert(payment === 'tpix' ? 'ออกยอด TPIX ไม่สำเร็จ' : 'จองไม่สำเร็จ', res.message);
    } finally {
      submittingRef.current = false;
    }
  };

  const onConfirm = () => {
    if (submittingRef.current) return;
    const e = validate();
    setErrors(e);
    if (Object.keys(e).length > 0 || !day || !time || !service || !selectedAddress) {
      resultHaptic('warning');
      return;
    }
    if (walletShort) {
      resultHaptic('warning');
      promptTopUp();
      return;
    }
    const iso = combineDayTime(day.date, time);
    if (!iso || Date.parse(iso) <= Date.now()) {
      setErrors({ time: 'เวลานี้ผ่านไปแล้ว เลือกเวลาใหม่นะ' });
      return;
    }
    const summary = [
      `บริการ: ${service.name}`,
      `วันเวลา: ${formatThaiDateTimeShort(iso)}`,
      `ที่อยู่: ${selectedAddress.full_address || selectedAddress.address_line_1}`,
      `ชำระด้วย: ${PAYMENT_LABEL[payment]}`,
      `ยอดประเมิน: ฿${total.toLocaleString('th-TH', { maximumFractionDigits: 2 })}`,
    ].join('\n');
    // คืน Promise ให้ปุ่มล็อกจนกว่าผู้ใช้ตอบ/ส่งเสร็จ
    return new Promise<void>((resolve) => {
      Alert.alert('ยืนยันการจอง', summary, [
        { text: 'แก้ไข', style: 'cancel', onPress: () => resolve() },
        { text: 'ยืนยันจอง', onPress: () => doSubmit(iso).finally(resolve) },
      ], { cancelable: true, onDismiss: () => resolve() });
    });
  };

  // =====================================================

  if (loading && !service) {
    return (
      <Screen title="จองบริการ">
        <EmptyState icon="calendar" title="กำลังโหลด..." message="รอสักครู่นะ" />
      </Screen>
    );
  }
  if (!service) {
    return (
      <Screen title="จองบริการ">
        <EmptyState variant="error" message={loadError || 'โหลดข้อมูลบริการไม่สำเร็จ'} onAction={loadService} />
      </Screen>
    );
  }

  const paymentOptions: Array<{ value: ServicePaymentMethod; label: string; icon: 'wallet' | 'coins'; caption: string; warn?: boolean }> = [
    {
      value: 'wallet',
      label: PAYMENT_LABEL.wallet,
      icon: 'wallet',
      caption:
        walletBalance !== null
          ? `ยอดคงเหลือ ${formatBaht(walletBalance, { decimals: 2 })}${walletShort ? ' · ไม่พอ' : ''}`
          : 'ตัดยอดทันที คืนเงินอัตโนมัติถ้าไม่มีผู้รับงาน',
      warn: walletShort,
    },
    ...(tpixAvailable
      ? [{ value: 'tpix' as const, label: PAYMENT_LABEL.tpix, icon: 'coins' as const, caption: 'โอนเหรียญหลังกดจอง ระบบยืนยันการจองเมื่อได้รับเหรียญ' }]
      : []),
  ];

  return (
    <View style={styles.root}>
      <Screen title="จองบริการ" subtitle={service.name}>
        {/* ---------- วันเวลา ---------- */}
        <SectionHeader title="วันและเวลาที่สะดวก" />
        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.bleed} contentContainerStyle={styles.hList}>
          {days.map((d) => {
            const active = d.key === dayKey;
            return (
              <Pressable
                key={d.key}
                onPress={() => setDayKey(d.key)}
                accessibilityRole="button"
                accessibilityState={{ selected: active }}
                accessibilityLabel={`${d.label} ${d.sub}`}
                style={[
                  styles.dayChip,
                  { backgroundColor: active ? colors.navyFill : colors.card, borderColor: active ? colors.gold : colors.border },
                ]}
              >
                <Text style={[typography.bodyStrong, { color: active ? colors.goldLight : colors.textStrong }]}>{d.label}</Text>
                <Text style={[typography.caption, { color: active ? colors.onHeaderMuted : colors.textMuted }]}>{d.sub}</Text>
              </Pressable>
            );
          })}
        </ScrollView>
        {slots.length === 0 ? (
          <NoticeBar tone="warning" icon="clock" text="วันนี้เลยเวลาจองแล้ว เลือกวันถัดไปนะ" style={styles.block} />
        ) : (
          <View style={[styles.chips, styles.block]}>
            {slots.map((s) => (
              <Chip key={s} label={s} size="sm" selected={time === s} onPress={() => setTime(s)} />
            ))}
          </View>
        )}
        {!!errors.time && <Text style={[typography.caption, styles.err, { color: colors.danger }]}>{errors.time}</Text>}
        {!!errors.scheduled_at && <Text style={[typography.caption, styles.err, { color: colors.danger }]}>{errors.scheduled_at}</Text>}

        {/* ---------- ที่อยู่ ---------- */}
        <SectionHeader
          title="ที่อยู่ที่ให้ช่างไป"
          actionLabel="จัดการที่อยู่"
          onAction={() => router.push('/addresses' as never)}
        />
        {!addressesLoaded ? (
          <Text style={[typography.bodySm, styles.block, { color: colors.textMuted }]}>กำลังโหลดที่อยู่...</Text>
        ) : addresses.length === 0 ? (
          <Card3D padding={spacing.lg} style={styles.block}>
            <Text style={[typography.bodySm, { color: colors.textMuted }]}>ยังไม่มีที่อยู่ เพิ่มที่อยู่และปักหมุดให้ช่างไปถูกที่</Text>
            <Button3D title="เพิ่มที่อยู่" icon="plus" variant="secondary" onPress={() => router.push('/addresses/edit' as never)} style={styles.gapTop} />
          </Card3D>
        ) : (
          <Card3D padding={0} style={styles.block}>
            {addresses.map((a, i) => {
              const active = a.id === addressId;
              return (
                <Pressable
                  key={a.id}
                  onPress={() => setAddressId(a.id)}
                  accessibilityRole="radio"
                  accessibilityState={{ selected: active }}
                  accessibilityLabel={a.full_address}
                  style={[styles.addrRow, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}
                >
                  <Icon name={active ? 'check-circle' : 'map-pin'} size={22} color={active ? colors.goldDeep : colors.textFaint} weight={active ? 'fill' : 'regular'} />
                  <View style={styles.flex}>
                    <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                      {a.recipient_name}
                      {a.is_default ? '  · ค่าเริ่มต้น' : ''}
                    </Text>
                    <Text numberOfLines={2} style={[typography.caption, { color: colors.textMuted }]}>{a.full_address}</Text>
                    {!a.has_location && (
                      <Text
                        onPress={() => router.push(`/addresses/edit?id=${a.id}` as never)}
                        style={[typography.caption, styles.link, { color: colors.danger }]}
                        suppressHighlighting
                      >
                        ยังไม่ได้ปักหมุด — แตะเพื่อปักหมุด
                      </Text>
                    )}
                  </View>
                </Pressable>
              );
            })}
          </Card3D>
        )}
        {!!errors.address && <Text style={[typography.caption, styles.err, { color: colors.danger }]}>{errors.address}</Text>}

        {/* ---------- รายละเอียดสถานที่ ---------- */}
        <SectionHeader title="รายละเอียดเพิ่มเติม" subtitle="ช่วยให้ช่างหาเจอง่ายขึ้น (ไม่บังคับ)" />
        <Card3D padding={spacing.lg} style={styles.block}>
          <FormField label="อาคาร / หมู่บ้าน" value={building} onChangeText={setBuilding} placeholder="เช่น คอนโด ABC" maxLength={120} />
          <View style={styles.row}>
            <View style={styles.flex}>
              <FormField label="ชั้น" value={floor} onChangeText={setFloor} placeholder="เช่น 5" maxLength={10} />
            </View>
            <View style={styles.flex}>
              <FormField label="ห้อง" value={room} onChangeText={setRoom} placeholder="เช่น 512" maxLength={20} />
            </View>
          </View>
          <FormField label="จุดสังเกต" value={landmark} onChangeText={setLandmark} placeholder="เช่น ตรงข้ามเซเว่น" maxLength={200} />
          <FormField
            label="ชื่อผู้ติดต่อ"
            required
            value={contactName}
            onChangeText={(t) => {
              contactTouchedRef.current = true;
              setContactName(t);
            }}
            maxLength={100}
            error={errors.contact_name}
          />
          <FormField
            label="เบอร์ผู้ติดต่อ"
            required
            value={contactPhone}
            onChangeText={(t) => {
              contactTouchedRef.current = true;
              setContactPhone(t.replace(/[^\d-]/g, '').slice(0, 12));
            }}
            keyboardType="phone-pad"
            error={errors.contact_phone}
          />
          <FormField
            label="ฝากบอกช่าง"
            value={notes}
            onChangeText={setNotes}
            placeholder="เช่น แอร์ 2 เครื่อง มีน้ำหยด"
            multiline
            maxLength={1000}
            error={errors.customer_notes}
          />
        </Card3D>

        {/* ---------- ราคา ---------- */}
        <SectionHeader title="ราคาประเมิน" />
        <Card3D variant="inset" padding={spacing.lg} style={styles.block}>
          {pricing ? (
            <>
              <PriceLine label="ค่าบริการ" amount={toNum(pricing.base_price, toNum(service.base_price))} />
              {toNum(pricing.options_price) > 0 && <PriceLine label="ตัวเลือกเพิ่มเติม" amount={toNum(pricing.options_price)} />}
              {toNum(pricing.distance_price) > 0 && <PriceLine label="ค่าเดินทาง" amount={toNum(pricing.distance_price)} />}
              {toNum(pricing.tax_amount) > 0 && <PriceLine label="ภาษี" amount={toNum(pricing.tax_amount)} />}
              {toNum(pricing.discount_amount) > 0 && <PriceLine label="ส่วนลด" amount={-toNum(pricing.discount_amount)} />}
              <View style={[styles.divider, { backgroundColor: colors.divider }]} />
              <PriceLine label="รวมประเมิน" amount={total} strong />
            </>
          ) : (
            <PriceLine label="ราคาเริ่มต้น" amount={toNum(service.base_price)} strong />
          )}
          <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>
            {pricingError
              ? 'คำนวณราคาละเอียดไม่สำเร็จ ยอดจริงจะแสดงตอนยืนยันการจอง'
              : 'ยอดจริงอาจเพิ่มค่าเดินทางตามระยะทางของช่างที่รับงาน ระบบจะแจ้งก่อนตัดเงิน'}
          </Text>
        </Card3D>

        {/* ---------- ชำระเงิน ---------- */}
        <SectionHeader title="วิธีชำระเงิน" />
        <Card3D padding={0} style={styles.block}>
          {paymentOptions.map((p, i) => {
            const active = p.value === payment;
            return (
              <Pressable
                key={p.value}
                onPress={() => setPayment(p.value)}
                accessibilityRole="radio"
                accessibilityState={{ selected: active }}
                accessibilityLabel={p.label}
                style={[styles.addrRow, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}
              >
                <View style={[styles.payIcon, { backgroundColor: active ? colors.goldSoft : colors.navySoft }]}>
                  <Icon name={p.icon} size={20} color={active ? colors.goldDeep : colors.navy} />
                </View>
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{p.label}</Text>
                  <Text style={[typography.caption, { color: p.warn ? colors.danger : colors.textMuted }]}>{p.caption}</Text>
                </View>
                <Icon name={active ? 'check-circle' : 'x'} size={20} color={active ? colors.goldDeep : 'transparent'} weight="fill" />
              </Pressable>
            );
          })}
        </Card3D>
        {walletShort && (
          <Card3D padding={spacing.md} style={styles.block}>
            <Text style={[typography.bodySm, { color: colors.danger }]}>
              ยอดในกระเป๋าไม่พอ ขาดอีก {formatBaht(total - (walletBalance ?? 0), { decimals: 2 })}
            </Text>
            <Button3D title="เติมเงิน" icon="plus" variant="secondary" size="sm" onPress={() => router.push('/wallet-topup' as never)} style={styles.gapTop} />
          </Card3D>
        )}
      </Screen>

      <View style={[styles.footer, { backgroundColor: colors.card, borderTopColor: colors.divider, paddingBottom: insets.bottom + spacing.md }]}>
        <View style={styles.footerTotal}>
          <Text style={[typography.caption, { color: colors.textMuted }]}>ยอดประเมิน</Text>
          <PriceText amount={total} size="lg" tone="gold" bold />
        </View>
        <Button3D title="ตรวจสอบและยืนยัน" icon="check" size="lg" onPress={onConfirm} loadingText="กำลังจอง..." style={styles.flex} />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  gapTop: { marginTop: spacing.sm },
  bleed: { marginHorizontal: -spacing.screen, marginBottom: spacing.md },
  hList: { paddingHorizontal: spacing.screen, gap: spacing.sm },
  dayChip: { minWidth: 76, paddingVertical: spacing.sm, paddingHorizontal: spacing.md, borderRadius: radii.md, borderWidth: 1, alignItems: 'center' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  err: { marginTop: -spacing.sm, marginBottom: spacing.md },
  addrRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md + 2 },
  link: { textDecorationLine: 'underline', marginTop: 2 },
  row: { flexDirection: 'row', gap: spacing.md },
  priceLine: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 3 },
  divider: { height: 1, marginVertical: spacing.sm },
  payIcon: { width: 40, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  footer: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  footerTotal: { minWidth: 96 },
});
