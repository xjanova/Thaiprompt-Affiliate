/**
 * ตั้งค่าร้าน — GET/PUT /seller/store · POST /seller/store/logo|banner
 * (กติกาเดียวกับหน้าเว็บ /seller/store/settings — server ตรวจซ้ำทุกช่อง)
 *
 * - สถานะร้าน: พักรับออเดอร์ (+ข้อความแจ้งลูกค้า) · เวลาเปิด-ปิดรายวัน (ปิดสวิตช์ = เปิด 24 ชม. → ส่ง null)
 * - โลโก้/แบนเนอร์: แตะเพื่อเปลี่ยน อัปโหลดทันที (โลโก้ ≤2MB · แบนเนอร์ ≤4MB) ออกจากหน้า = ยกเลิกการอัปโหลด
 * - ข้อมูลร้าน / ที่อยู่ / ธุรกิจและภาษี (VAT ต้องมีเลขผู้เสียภาษี 13 หลัก) / การจัดส่งและชำระเงิน / ช่องทางติดต่อ
 * - ส่งด้วยไรเดอร์: ต้องปักหมุดจุดรับของก่อน — แตะแผนที่/ลากหมุด หรือใช้ตำแหน่งปัจจุบัน (อธิบายเหตุผลก่อนขอสิทธิ์)
 * - บันทึกเฉพาะช่องที่เปลี่ยน · ออกจากหน้าโดยยังไม่บันทึก → ถามก่อน
 * - สี/เลย์เอาต์หน้าร้าน อยู่บนเว็บไซต์
 *
 * หน้าตา: การ์ดแบนเนอร์ + โลโก้ลอย (ชื่อร้านตัวมีเชิง) → การ์ดฟอร์มแต่ละส่วน → แผนที่จุดรับของ → ปุ่มทองในแถบลอยท้ายจอ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, KeyboardAvoidingView, Platform, Pressable, StyleSheet, Switch, View } from 'react-native';
import { Image } from 'expo-image';
import * as Location from 'expo-location';
import { FRESH_FIX_MAX_AGE_MS, getCurrentCoords, isCoarseFix } from '@/services/location';
import { router, useNavigation } from 'expo-router';
import { usePreventRemove } from 'expo-router/react-navigation';
import { Text } from '@/components/ui/Text';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { useAuthStore } from '@/stores/authStore';
import type { ApiFailure } from '@/services/api/client';
import {
  STORE_IMAGE_MAX_BYTES,
  getSellerStore,
  updateSellerStore,
  uploadSellerStoreImage,
  type SellerBusinessType,
  type SellerStorePatch,
  type SellerStoreSettings,
  STORE_DAYS,
  defaultOpeningHours,
  type StoreDayKey,
  type StoreWeekHours,
} from '@/services/api/sellerStoreApi';
import { applySameHoursToAll, crossesMidnight, firstOpenDay, formatTimeInput, openingHoursError } from '@/utils/storeHours';
import {
  BrandArt,
  Button3D,
  Card3D,
  Chip,
  ConsentSheet,
  EmptyState,
  Icon,
  LiveMap,
  Pill,
  Screen,
  WebsiteButton,
  resultHaptic,
} from '@/components/ui';
import { Field, StickyBar } from '@/components/shop';
import { IconTile, NoticeBanner } from '@/components/merchant';
import {
  ErrorNote,
  FormCard,
  FormSkeleton,
  SellerGateNotice,
  ToggleRow,
  choosePhotoSource,
  formatInputNumber,
  isGateFailure,
  parseMoney,
  pickImages,
} from '@/components/seller';
import { useTheme, radii, spacing, typography } from '@/theme';

// =====================================================
// ฟอร์ม
// =====================================================

type TextKey =
  | 'store_name'
  | 'store_description'
  | 'store_phone'
  | 'store_email'
  | 'store_address'
  | 'store_city'
  | 'store_state'
  | 'store_postal_code'
  | 'company_name'
  | 'tax_id'
  | 'shipping_fee'
  | 'free_shipping_threshold'
  | 'rider_max_distance_km'
  | 'minimum_order_amount'
  | 'pickup_address'
  | 'facebook_url'
  | 'line_oa_id'
  | 'instagram_url'
  | 'tiktok_url'
  | 'closed_message';

interface FormState extends Record<TextKey, string> {
  accepting_orders: boolean;
  /** false = เปิด 24 ชม. (ส่ง opening_hours: null) */
  hours_enabled: boolean;
  opening_hours: StoreWeekHours;
  business_type: SellerBusinessType;
  vat_registered: boolean;
  enable_cod: boolean;
  enable_reviews: boolean;
  rider_delivery_enabled: boolean;
  /** ลูกค้ามารับที่ร้านได้ (ต้องมีหมุดจุดรับของ) */
  store_pickup_enabled: boolean;
  pickup_latitude: number | null;
  pickup_longitude: number | null;
}

type Errors = Partial<Record<TextKey | 'pickup_latitude' | 'opening_hours', string>>;

const DAY_LABELS = Object.fromEntries(STORE_DAYS.map((d) => [d.key, d.label])) as Record<StoreDayKey, string>;

const THAI = /[฀-๿]/;
/** ค่าส่งที่ร้านตั้ง (ถ้าคิดเงิน) เริ่มที่ ฿10 — ตรงกับ ShippingService::MIN_CHARGE_FEE */
const MIN_CHARGE_FEE = 10;
const FEE_PRESETS = [10, 15, 20, 25, 30, 40, 50];
const KM_PRESETS = [3, 5, 8, 10, 15];
const LOCATION_TIMEOUT_MS = 15000;

const withTimeout = <T,>(promise: Promise<T>, ms: number): Promise<T | null> =>
  Promise.race([promise, new Promise<null>((resolve) => setTimeout(() => resolve(null), ms))]);

const formFromStore = (s: SellerStoreSettings): FormState => ({
  store_name: s.store_name,
  store_description: s.store_description ?? '',
  store_phone: s.store_phone ?? '',
  store_email: s.store_email ?? '',
  store_address: s.store_address ?? '',
  store_city: s.store_city ?? '',
  store_state: s.store_state ?? '',
  store_postal_code: s.store_postal_code ?? '',
  company_name: s.company_name ?? '',
  tax_id: s.tax_id ?? '',
  shipping_fee: formatInputNumber(s.shipping_fee),
  free_shipping_threshold: formatInputNumber(s.free_shipping_threshold),
  rider_max_distance_km: s.rider_max_distance_km != null && s.rider_max_distance_km > 0 ? formatInputNumber(s.rider_max_distance_km) : '',
  minimum_order_amount: formatInputNumber(s.minimum_order_amount),
  pickup_address: s.pickup_address ?? '',
  facebook_url: s.facebook_url ?? '',
  line_oa_id: s.line_oa_id ?? '',
  instagram_url: s.instagram_url ?? '',
  tiktok_url: s.tiktok_url ?? '',
  closed_message: s.closed_message ?? '',
  accepting_orders: s.accepting_orders,
  hours_enabled: s.opening_hours !== null,
  opening_hours: s.opening_hours ?? defaultOpeningHours(),
  business_type: s.business_type,
  vat_registered: s.vat_registered,
  enable_cod: s.enable_cod,
  enable_reviews: s.enable_reviews,
  rider_delivery_enabled: s.rider_delivery_enabled,
  store_pickup_enabled: s.store_pickup_enabled,
  pickup_latitude: s.pickup_latitude,
  pickup_longitude: s.pickup_longitude,
});

/** ตรวจก่อนส่ง — กฎเดียวกับ SellerStoreSettingsService */
const validate = (f: FormState, systemMaxKm: number): Errors => {
  const e: Errors = {};
  const url = (key: TextKey, label: string) => {
    const v = f[key].trim();
    if (v && !/^https?:\/\/[^\s]+\.[^\s]+/i.test(v)) e[key] = `ลิงก์ ${label} ต้องขึ้นต้นด้วย https://`;
  };
  const money = (key: TextKey, label: string) => {
    const v = parseMoney(f[key]);
    if (v !== null && (Number.isNaN(v) || v > 10_000_000)) e[key] = `${label}ต้องเป็นตัวเลข 0 – 10,000,000`;
  };

  if (!f.store_name.trim()) e.store_name = 'กรุณากรอกชื่อร้าน';
  if (f.store_email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.store_email.trim())) e.store_email = 'อีเมลร้านไม่ถูกต้อง';
  if (f.store_phone.trim().length > 20) e.store_phone = 'เบอร์โทรร้านต้องไม่เกิน 20 ตัวอักษร';
  if (f.store_postal_code.trim().length > 20) e.store_postal_code = 'รหัสไปรษณีย์ไม่ถูกต้อง';
  if (f.vat_registered && f.tax_id.replace(/\D/g, '').length !== 13) {
    e.tax_id = 'ร้านที่จดทะเบียน VAT ต้องกรอกเลขประจำตัวผู้เสียภาษี 13 หลัก';
  }
  money('shipping_fee', 'ค่าจัดส่ง');
  // ค่าส่งที่คิดเงินต้องเริ่มที่ ฿10 (เจ้าของ 2026-12-19) — 0/ว่าง = ใช้ค่ามาตรฐาน
  const fee = parseMoney(f.shipping_fee);
  if (!e.shipping_fee && fee !== null && !Number.isNaN(fee) && fee > 0 && fee < MIN_CHARGE_FEE) {
    e.shipping_fee = `ค่าจัดส่งต้องเริ่มที่ ฿${MIN_CHARGE_FEE} (ใส่ 0 ถ้าใช้ค่ามาตรฐาน)`;
  }
  const km = parseMoney(f.rider_max_distance_km);
  if (km !== null && (Number.isNaN(km) || (km > 0 && km < 1) || km > systemMaxKm)) {
    e.rider_max_distance_km = `ระยะส่งไกลสุดต้องอยู่ระหว่าง 1 – ${systemMaxKm} กม. (ว่าง = ${systemMaxKm} กม.)`;
  }
  money('free_shipping_threshold', 'ยอดส่งฟรี');
  money('minimum_order_amount', 'ยอดสั่งซื้อขั้นต่ำ');
  if (f.rider_delivery_enabled && (f.pickup_latitude === null || f.pickup_longitude === null)) {
    e.pickup_latitude = 'เปิดส่งด้วยไรเดอร์ต้องปักหมุดจุดรับของก่อน';
  } else if (f.store_pickup_enabled && (f.pickup_latitude === null || f.pickup_longitude === null)) {
    e.pickup_latitude = 'เปิดให้ลูกค้ามารับที่ร้านต้องปักหมุดจุดรับของก่อน';
  }
  url('facebook_url', 'Facebook');
  url('instagram_url', 'Instagram');
  url('tiktok_url', 'TikTok');
  if (f.closed_message.trim().length > 255) e.closed_message = 'ข้อความแจ้งลูกค้าต้องไม่เกิน 255 ตัวอักษร';
  if (f.hours_enabled) {
    const hoursError = openingHoursError(f.opening_hours, DAY_LABELS);
    if (hoursError) e.opening_hours = hoursError;
  }
  return e;
};

/** ส่งเฉพาะช่องที่เปลี่ยนจากค่าเดิม */
const buildPatch = (f: FormState, base: FormState): SellerStorePatch => {
  const patch: Record<string, unknown> = {};
  const textOrNull = (v: string) => (v.trim() === '' ? null : v.trim());
  const moneyOrNull = (v: string) => {
    const n = parseMoney(v);
    return n === null || Number.isNaN(n) ? null : n;
  };
  (Object.keys(f) as (keyof FormState)[]).forEach((key) => {
    if (key === 'hours_enabled' || key === 'opening_hours') return;
    if (f[key] === base[key]) return;
    const value = f[key];
    if (key === 'shipping_fee' || key === 'free_shipping_threshold' || key === 'minimum_order_amount' || key === 'rider_max_distance_km') {
      patch[key] = moneyOrNull(value as string);
    } else if (typeof value === 'string') {
      patch[key] = key === 'store_name' ? value.trim() : textOrNull(value);
    } else {
      patch[key] = value;
    }
  });
  // พิกัดส่งคู่กันเสมอ (server ไม่รับหมุดครึ่งๆ กลางๆ)
  if ('pickup_latitude' in patch || 'pickup_longitude' in patch) {
    patch.pickup_latitude = f.pickup_latitude;
    patch.pickup_longitude = f.pickup_longitude;
  }
  // เวลาเปิด-ปิด: ปิดสวิตช์ = null (เปิด 24 ชม.) · เทียบทั้งก้อนเพราะเป็น object
  const hoursNow = f.hours_enabled ? f.opening_hours : null;
  const hoursBase = base.hours_enabled ? base.opening_hours : null;
  if (JSON.stringify(hoursNow) !== JSON.stringify(hoursBase)) patch.opening_hours = hoursNow;
  // เปิด VAT หรือแก้เลขภาษี → ส่งทั้งคู่ให้ server ตรวจร่วมกัน
  if ('vat_registered' in patch || 'tax_id' in patch) {
    patch.vat_registered = f.vat_registered;
    patch.tax_id = textOrNull(f.tax_id);
  }
  return patch as SellerStorePatch;
};

export default function StoreSettingsScreen() {
  const { colors } = useTheme();
  const navigation = useNavigation();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const [store, setStore] = useState<SellerStoreSettings | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadError, setLoadError] = useState<ApiFailure | null>(null);

  const [form, setForm] = useState<FormState | null>(null);
  const [base, setBase] = useState<FormState | null>(null);
  const [errors, setErrors] = useState<Errors>({});
  const [saveError, setSaveError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState<'logo' | 'banner' | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [locating, setLocating] = useState(false);
  const [consentVisible, setConsentVisible] = useState(false);

  const mountedRef = useRef(true);
  const savingRef = useRef(false);
  const uploadAbortRef = useRef<AbortController | null>(null);
  const noticeTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      uploadAbortRef.current?.abort();
      if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
    };
  }, []);

  const flash = useCallback((text: string) => {
    if (!mountedRef.current) return;
    if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
    setNotice(text);
    noticeTimerRef.current = setTimeout(() => mountedRef.current && setNotice(null), 3500);
  }, []);

  const applyStore = (s: SellerStoreSettings) => {
    const next = formFromStore(s);
    setStore(s);
    setForm(next);
    setBase(next);
    setErrors({});
    setSaveError(null);
  };

  const load = useCallback(
    async (mode: 'initial' | 'refresh') => {
      if (!isAuthenticated) {
        setLoading(false);
        return;
      }
      if (mode === 'refresh') setRefreshing(true);
      const res = await getSellerStore();
      if (!mountedRef.current) return;
      setLoading(false);
      setRefreshing(false);
      if (res.success) {
        applyStore(res.data);
        setLoadError(null);
      } else if (mode === 'initial' || isGateFailure(res)) {
        setLoadError(res);
      } else {
        Alert.alert('รีเฟรชไม่สำเร็จ', res.message);
      }
    },
    [isAuthenticated]
  );

  useEffect(() => {
    load('initial');
  }, [load]);

  const dirty = !!form && !!base && JSON.stringify(form) !== JSON.stringify(base);

  // ---------- ออกจากหน้าโดยยังไม่บันทึก / ระหว่างอัปโหลด → ถามก่อน ----------
  usePreventRemove(dirty || saving || !!uploading, ({ data }) => {
    const busy = saving || !!uploading;
    Alert.alert(
      busy ? 'กำลังบันทึกอยู่' : 'ยังไม่ได้บันทึก',
      busy ? 'ออกจากหน้านี้ตอนนี้ การอัปโหลดจะถูกยกเลิก' : 'มีการแก้ไขที่ยังไม่บันทึก ออกจากหน้านี้แล้วการแก้ไขจะหายไป',
      [
        { text: 'อยู่ต่อ', style: 'cancel' },
        {
          text: busy ? 'ยกเลิกแล้วออก' : 'ทิ้งการแก้ไข',
          style: 'destructive',
          onPress: () => {
            uploadAbortRef.current?.abort();
            navigation.dispatch(data.action);
          },
        },
      ]
    );
  });

  const setText = (key: TextKey, value: string) => {
    setForm((prev) => (prev ? { ...prev, [key]: value } : prev));
    setErrors((prev) => (prev[key] ? { ...prev, [key]: undefined } : prev));
    setSaveError(null);
  };
  const setMoneyText = (key: TextKey) => (value: string) => setText(key, value.replace(/[^0-9.]/g, '').slice(0, 12));
  const setFlag = (
    key:
      | 'vat_registered'
      | 'enable_cod'
      | 'enable_reviews'
      | 'rider_delivery_enabled'
      | 'store_pickup_enabled'
      | 'accepting_orders'
      | 'hours_enabled',
    value: boolean
  ) => {
    setForm((prev) => (prev ? { ...prev, [key]: value } : prev));
    if (key === 'hours_enabled') setErrors((prev) => ({ ...prev, opening_hours: undefined }));
    if (key === 'vat_registered') setErrors((prev) => ({ ...prev, tax_id: undefined }));
    if (key === 'rider_delivery_enabled' || key === 'store_pickup_enabled') setErrors((prev) => ({ ...prev, pickup_latitude: undefined }));
    setSaveError(null);
  };
  /** แก้เวลาของวันเดียว */
  const setDay = (day: StoreDayKey, change: Partial<StoreWeekHours[StoreDayKey]>) => {
    setForm((prev) =>
      prev ? { ...prev, opening_hours: { ...prev.opening_hours, [day]: { ...prev.opening_hours[day], ...change } } } : prev
    );
    setErrors((prev) => (prev.opening_hours ? { ...prev, opening_hours: undefined } : prev));
    setSaveError(null);
  };
  /** ใช้เวลาของวันแรกที่เปิดกับทุกวัน */
  const copyHoursToAllDays = () => {
    if (!form) return;
    const source = firstOpenDay(form.opening_hours);
    if (!source) {
      Alert.alert('ยังไม่มีวันที่เปิด', 'เปิดอย่างน้อย 1 วันและกรอกเวลาก่อน แล้วค่อยกดใช้เวลาเดียวกันทุกวัน');
      return;
    }
    setForm((prev) => (prev ? { ...prev, opening_hours: applySameHoursToAll(prev.opening_hours, source) } : prev));
    setErrors((prev) => ({ ...prev, opening_hours: undefined }));
    flash(`ใช้เวลาของวัน${DAY_LABELS[source]}กับทุกวันแล้ว`);
  };
  const setPin = (coords: { latitude: number; longitude: number } | null) => {
    setForm((prev) =>
      prev
        ? {
            ...prev,
            pickup_latitude: coords ? Math.round(coords.latitude * 1e7) / 1e7 : null,
            pickup_longitude: coords ? Math.round(coords.longitude * 1e7) / 1e7 : null,
          }
        : prev
    );
    setErrors((prev) => ({ ...prev, pickup_latitude: undefined }));
  };

  // ---------- โลโก้ / แบนเนอร์ ----------
  const changeImage = async (kind: 'logo' | 'banner') => {
    if (uploading || saving) return;
    const source = await choosePhotoSource(kind === 'logo' ? 'เปลี่ยนโลโก้ร้าน' : 'เปลี่ยนแบนเนอร์ร้าน');
    if (!source || !mountedRef.current) return;
    const picked = await pickImages({
      source,
      max: 1,
      maxBytes: STORE_IMAGE_MAX_BYTES[kind],
      aspect: kind === 'logo' ? [1, 1] : [16, 5],
    });
    if (!picked?.uris[0] || !mountedRef.current) return;

    const controller = new AbortController();
    uploadAbortRef.current = controller;
    setUploading(kind);
    const res = await uploadSellerStoreImage(kind, picked.uris[0], controller.signal);
    uploadAbortRef.current = null;
    if (!mountedRef.current || controller.signal.aborted) return;
    setUploading(null);
    if (res.success) {
      resultHaptic('success');
      // อัปเดตเฉพาะรูป ไม่ทับฟอร์มที่กำลังแก้
      setStore((prev) => (prev ? { ...prev, logo_url: res.data.logo_url, banner_url: res.data.banner_url } : res.data));
      flash(kind === 'logo' ? 'เปลี่ยนโลโก้แล้ว' : 'เปลี่ยนแบนเนอร์แล้ว');
    } else {
      resultHaptic('error');
      Alert.alert('อัปโหลดไม่สำเร็จ', res.message);
    }
  };

  // ---------- ตำแหน่งปัจจุบัน ----------
  const locate = async () => {
    setLocating(true);
    try {
      const permission = await Location.requestForegroundPermissionsAsync();
      if (!mountedRef.current) return;
      if (permission.status !== 'granted') {
        Alert.alert('ยังไม่ได้อนุญาตตำแหน่ง', 'แตะบนแผนที่เพื่อปักหมุดเองได้เลย หรือเปิดสิทธิ์ตำแหน่งในการตั้งค่าเครื่องแล้วลองใหม่');
        return;
      }
      // หมุดร้าน = จุดตั้งต้นคิดค่าส่งของทุกออเดอร์ และจุดที่ไรเดอร์มารับของ → ต้องเป็นตำแหน่งตอนนี้จริง
      // (เดิมถอยไปใช้ตำแหน่งล่าสุดของเครื่องแบบไม่จำกัดอายุ)
      const position = await getCurrentCoords({
        accuracy: 'high',
        timeoutMs: LOCATION_TIMEOUT_MS,
        maxAgeMs: FRESH_FIX_MAX_AGE_MS,
      });
      if (!mountedRef.current) return;
      if (!position) {
        Alert.alert('ยังจับตำแหน่งตอนนี้ไม่ได้', 'ออกไปที่โล่งหรือเปิด GPS รอสักครู่แล้วลองใหม่ หรือแตะบนแผนที่เพื่อปักหมุดเอง');
        return;
      }
      setPin({ latitude: position.latitude, longitude: position.longitude });
      resultHaptic(isCoarseFix(position.accuracy) ? 'warning' : 'success');
      if (isCoarseFix(position.accuracy)) {
        Alert.alert(
          'สัญญาณ GPS ยังไม่แม่น',
          `ตำแหน่งที่ได้คลาดเคลื่อนได้ราว ${Math.round(position.accuracy ?? 0)} เมตร ค่าส่งของทุกออเดอร์และจุดที่ไรเดอร์มารับของจะอิงหมุดนี้ ซูมแผนที่แล้วแตะปักหมุดให้ตรงหน้าร้านก่อนบันทึกนะ`
        );
      }
    } catch {
      if (mountedRef.current) Alert.alert('หาตำแหน่งไม่สำเร็จ', 'เปิด GPS แล้วลองใหม่อีกครั้งนะ');
    } finally {
      if (mountedRef.current) setLocating(false);
    }
  };

  const onLocatePress = async () => {
    try {
      const current = await Location.getForegroundPermissionsAsync();
      if (current.status === 'granted') {
        await locate();
        return;
      }
    } catch {
      // อ่านสิทธิ์ไม่ได้ → อธิบายเหตุผลก่อน
    }
    setConsentVisible(true);
  };

  // ---------- บันทึก ----------
  const save = async () => {
    if (!form || !base || savingRef.current) return;
    const found = validate(form, store?.rider_max_distance_system_km ?? 15);
    if (Object.keys(found).length > 0) {
      setErrors(found);
      setSaveError('ตรวจข้อมูลที่ขึ้นสีแดงอีกครั้งนะ');
      resultHaptic('error');
      return;
    }
    const patch = buildPatch(form, base);
    if (Object.keys(patch).length === 0) return;

    savingRef.current = true;
    setSaving(true);
    setSaveError(null);
    const res = await updateSellerStore(patch);
    savingRef.current = false;
    if (!mountedRef.current) return;
    setSaving(false);

    if (res.success) {
      resultHaptic('success');
      applyStore(res.data);
      flash('บันทึกการตั้งค่าร้านแล้ว');
      return;
    }
    resultHaptic('error');
    if (isGateFailure(res)) {
      setLoadError(res);
      return;
    }
    if (res.errors) {
      const fieldErrors: Errors = {};
      Object.entries(res.errors).forEach(([key, list]) => {
        const msg = Array.isArray(list) ? list[0] : null;
        if (typeof msg !== 'string' || !THAI.test(msg)) return;
        (fieldErrors as Record<string, string>)[key === 'pickup_longitude' || key === 'store_pickup_enabled' ? 'pickup_latitude' : key.startsWith('opening_hours') ? 'opening_hours' : key] = msg;
      });
      setErrors(fieldErrors);
    }
    setSaveError(res.message);
  };

  // =====================================================
  // แสดงผล
  // =====================================================

  if (!isAuthenticated) {
    return (
      <Screen title="ตั้งค่าร้าน" scroll={false}>
        <EmptyState art="store" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  if (loading && !store) {
    return (
      <Screen title="ตั้งค่าร้าน">
        <FormSkeleton sections={4} />
      </Screen>
    );
  }

  if (loadError && (isGateFailure(loadError) || !store)) {
    return (
      <Screen title="ตั้งค่าร้าน" onRefresh={() => load('refresh')} refreshing={refreshing}>
        {isGateFailure(loadError) ? (
          <SellerGateNotice failure={loadError} />
        ) : (
          <EmptyState variant="error" message={loadError.message} onAction={() => load('initial')} secondaryActionLabel="กลับ" onSecondaryAction={() => router.back()} />
        )}
      </Screen>
    );
  }

  if (!store || !form) return null;

  const hasPin = form.pickup_latitude !== null && form.pickup_longitude !== null;
  const isCompany = form.business_type === 'company';

  return (
    <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <Screen
        title="ตั้งค่าร้าน"
        subtitle={store.store_name}
        refreshing={refreshing}
        onRefresh={dirty ? undefined : () => load('refresh')}
        right={dirty ? <Pill label="ยังไม่บันทึก" tone="warning" /> : undefined}
      >
        {!!notice && <NoticeBanner tone="success" text={notice} style={styles.block} />}

        {/* ---------- แบนเนอร์ + โลโก้ ---------- */}
        <TourTarget id="shop.store-app.images">
        <Card3D padding={0} radius={radii.xl} style={styles.block} contentStyle={styles.clip}>
          <Pressable
            onPress={() => changeImage('banner')}
            disabled={!!uploading}
            accessibilityRole="button"
            accessibilityLabel="เปลี่ยนแบนเนอร์ร้าน"
            style={[styles.banner, { backgroundColor: colors.navyFill }]}
          >
            {store.banner_url ? (
              <Image source={{ uri: store.banner_url }} style={StyleSheet.absoluteFill} contentFit="cover" transition={150} />
            ) : (
              <View style={styles.bannerEmpty}>
                <Icon name="image" size={26} color={colors.goldLight} />
                <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>แตะเพื่อเพิ่มแบนเนอร์ (แนะนำ 1920×600)</Text>
              </View>
            )}
            <View style={[styles.bannerBadge, { backgroundColor: colors.overlay }]}>
              {uploading === 'banner' ? <ActivityIndicator size="small" color={colors.textOnAccent} /> : <Icon name="camera" size={16} color={colors.textOnAccent} />}
            </View>
          </Pressable>
          <View style={styles.identity}>
            <Pressable
              onPress={() => changeImage('logo')}
              disabled={!!uploading}
              accessibilityRole="button"
              accessibilityLabel="เปลี่ยนโลโก้ร้าน"
              style={[styles.logo, { backgroundColor: colors.card, borderColor: colors.gold }]}
            >
              {store.logo_url ? (
                <Image source={{ uri: store.logo_url }} style={styles.logoImage} contentFit="cover" transition={150} />
              ) : (
                <BrandArt name="store" size={52} />
              )}
              <View style={[styles.logoBadge, { backgroundColor: colors.navyFill }]}>
                {uploading === 'logo' ? <ActivityIndicator size="small" color={colors.goldLight} /> : <Icon name="camera" size={13} color={colors.goldLight} />}
              </View>
            </Pressable>
            <View style={styles.flex}>
              <Text numberOfLines={1} style={[typography.serif, { color: colors.textStrong }]}>
                {store.store_name}
              </Text>
              <View style={styles.pills}>
                {store.is_verified && <Pill label="ร้านยืนยันแล้ว" tone="success" icon="seal-check" />}
                <Pill label={store.is_active ? 'เปิดร้านอยู่' : 'ปิดร้านอยู่'} tone={store.is_active ? 'gold' : 'danger'} />
              </View>
            </View>
          </View>
          <Text style={[typography.micro, styles.imageHint, { color: colors.textMuted }]}>
            โลโก้ไม่เกิน 2MB · แบนเนอร์ไม่เกิน 4MB · JPG PNG WebP
          </Text>
        </Card3D>
        </TourTarget>

        {/* ---------- สถานะร้าน & เวลาเปิด-ปิด ---------- */}
        <FormCard
          icon="clock"
          title="สถานะร้าน & เวลาเปิด-ปิด"
          tone={form.accepting_orders ? 'success' : 'danger'}
          subtitle="ลูกค้าสั่งได้เฉพาะตอนร้านเปิด · ตะกร้าที่ค้างจะสั่งไม่ผ่านตอนร้านปิด"
        >
          {!!store.order_block_reason && (
            <NoticeBanner tone="warning" text={`ตอนนี้ลูกค้ายังสั่งไม่ได้: ${store.order_block_reason}`} style={styles.gapSm} />
          )}
          <TourTarget id="shop.store-app.accepting">
          <ToggleRow
            icon={form.accepting_orders ? 'storefront' : 'pause'}
            title="เปิดรับออเดอร์"
            description={form.accepting_orders ? 'ลูกค้าสั่งซื้อได้ตามเวลาเปิดร้าน' : 'พักร้านอยู่ — ลูกค้าเห็นร้านแต่สั่งไม่ได้'}
            value={form.accepting_orders}
            onValueChange={(v) => setFlag('accepting_orders', v)}
            tone={form.accepting_orders ? 'success' : 'danger'}
          />
          {!form.accepting_orders && (
            <Field
              label="ข้อความแจ้งลูกค้า (ไม่บังคับ)"
              value={form.closed_message}
              onChangeText={(v) => setText('closed_message', v)}
              error={errors.closed_message}
              placeholder="เช่น ร้านหยุดปีใหม่ เปิดอีกครั้ง 3 ม.ค."
              maxLength={255}
              containerStyle={styles.gapSm}
            />
          )}
          </TourTarget>
          <TourTarget id="shop.store-app.hours">
          <ToggleRow
            icon="calendar"
            title="กำหนดเวลาเปิด-ปิด"
            description={form.hours_enabled ? 'รับออเดอร์เฉพาะช่วงเวลาที่ตั้งไว้' : 'ปิดอยู่ = รับออเดอร์ตลอด 24 ชม.'}
            value={form.hours_enabled}
            onValueChange={(v) => setFlag('hours_enabled', v)}
            tone={form.hours_enabled ? 'gold' : 'neutral'}
          />
          {form.hours_enabled && (
            <View style={styles.gapSm}>
              {STORE_DAYS.map(({ key, label }) => {
                const day = form.opening_hours[key];
                return (
                  <View key={key} style={[styles.dayRow, { borderTopColor: colors.divider }]}>
                    <View style={styles.dayHead}>
                      <Text style={[typography.bodyStrong, styles.dayLabel, { color: day.open ? colors.textStrong : colors.textMuted }]}>{label}</Text>
                      <Switch
                        value={day.open}
                        onValueChange={(v) => setDay(key, { open: v })}
                        trackColor={{ false: colors.border, true: colors.success }}
                        accessibilityLabel={`วัน${label} ${day.open ? 'เปิด' : 'ปิด'}`}
                      />
                    </View>
                    {day.open ? (
                      <View style={styles.dayTimes}>
                        <Field
                          label="เปิด"
                          value={day.from}
                          onChangeText={(v) => setDay(key, { from: formatTimeInput(v) })}
                          keyboardType="number-pad"
                          placeholder="09:00"
                          maxLength={5}
                          accessibilityLabel={`วัน${label} เวลาเปิด`}
                          containerStyle={styles.flex}
                        />
                        <Field
                          label={crossesMidnight(day) ? 'ปิด (วันถัดไป)' : 'ปิด'}
                          value={day.to}
                          onChangeText={(v) => setDay(key, { to: formatTimeInput(v) })}
                          keyboardType="number-pad"
                          placeholder="18:00"
                          maxLength={5}
                          accessibilityLabel={`วัน${label} เวลาปิด`}
                          containerStyle={styles.flex}
                        />
                      </View>
                    ) : (
                      <Text style={[typography.caption, { color: colors.textMuted }]}>ร้านหยุดวันนี้</Text>
                    )}
                  </View>
                );
              })}
              {!!errors.opening_hours && (
                <Text style={[typography.caption, styles.gapXs, { color: colors.danger }]} accessibilityRole="alert">
                  {errors.opening_hours}
                </Text>
              )}
              <Button3D title="ใช้เวลาเดียวกันทุกวัน" icon="copy" variant="secondary" size="sm" onPress={copyHoursToAllDays} style={styles.gapMd} />
              <Text style={[typography.micro, styles.gapXs, { color: colors.textMuted }]}>
                ใช้เวลาของวันแรกที่เปิดกับทุกวัน · เวลาปิดน้อยกว่าเวลาเปิด = ปิดหลังเที่ยงคืน
              </Text>
            </View>
          )}
          </TourTarget>
        </FormCard>

        {/* ---------- ข้อมูลร้าน ---------- */}
        <FormCard icon="storefront" title="ข้อมูลร้าน">
          <TourTarget id="shop.store-app.name" filled={!!form.store_name.trim()}>
          <Field label="ชื่อร้าน" required value={form.store_name} onChangeText={(v) => setText('store_name', v)} error={errors.store_name} maxLength={255} />
          </TourTarget>
          <TourTarget id="shop.store-app.description">
          <Field
            label="รายละเอียดร้าน"
            value={form.store_description}
            onChangeText={(v) => setText('store_description', v)}
            error={errors.store_description}
            placeholder="ขายอะไร จุดเด่นของร้าน"
            multiline
            maxLength={5000}
          />
          </TourTarget>
          <TourTarget id="shop.store-app.contact">
          <View style={styles.fieldRow}>
            <Field
              label="เบอร์โทรร้าน"
              value={form.store_phone}
              onChangeText={(v) => setText('store_phone', v.replace(/[^0-9+\-\s]/g, ''))}
              error={errors.store_phone}
              keyboardType="phone-pad"
              maxLength={20}
              containerStyle={styles.flex}
            />
            <Field
              label="อีเมลร้าน"
              value={form.store_email}
              onChangeText={(v) => setText('store_email', v.trim())}
              error={errors.store_email}
              keyboardType="email-address"
              autoCapitalize="none"
              autoCorrect={false}
              maxLength={255}
              containerStyle={styles.flex}
            />
          </View>
          </TourTarget>
        </FormCard>

        {/* ---------- ที่อยู่ ---------- */}
        <TourTarget id="shop.store-app.address">
        <FormCard icon="house" title="ที่อยู่ร้าน">
          <Field label="ที่อยู่" value={form.store_address} onChangeText={(v) => setText('store_address', v)} error={errors.store_address} multiline maxLength={1000} />
          <View style={styles.fieldRow}>
            <Field label="อำเภอ / เขต" value={form.store_city} onChangeText={(v) => setText('store_city', v)} error={errors.store_city} maxLength={100} containerStyle={styles.flex} />
            <Field label="จังหวัด" value={form.store_state} onChangeText={(v) => setText('store_state', v)} error={errors.store_state} maxLength={100} containerStyle={styles.flex} />
          </View>
          <Field
            label="รหัสไปรษณีย์"
            value={form.store_postal_code}
            onChangeText={(v) => setText('store_postal_code', v.replace(/[^0-9]/g, '').slice(0, 5))}
            error={errors.store_postal_code}
            keyboardType="number-pad"
            maxLength={5}
            containerStyle={styles.postal}
          />
        </FormCard>
        </TourTarget>

        {/* ---------- ธุรกิจและภาษี ---------- */}
        <TourTarget id="shop.store-app.business">
        <FormCard icon="identification-card" title="ธุรกิจและภาษี">
          <View style={styles.chipRow}>
            <Chip label="บุคคลธรรมดา" icon="user" selected={!isCompany} onPress={() => setForm((p) => (p ? { ...p, business_type: 'individual' } : p))} />
            <Chip label="นิติบุคคล" icon="buildings" selected={isCompany} onPress={() => setForm((p) => (p ? { ...p, business_type: 'company' } : p))} />
          </View>
          {isCompany && (
            <Field label="ชื่อบริษัท / หจก." value={form.company_name} onChangeText={(v) => setText('company_name', v)} error={errors.company_name} maxLength={255} />
          )}
          <Field
            label="เลขประจำตัวผู้เสียภาษี (13 หลัก)"
            value={form.tax_id}
            onChangeText={(v) => setText('tax_id', v.replace(/[^0-9]/g, '').slice(0, 13))}
            error={errors.tax_id}
            keyboardType="number-pad"
            maxLength={13}
          />
          <ToggleRow
            icon="receipt"
            title="ร้านจดทะเบียน VAT"
            description={
              store?.buyer_vat_enabled
                ? 'ตอนนี้ลูกค้าจ่าย VAT บวกเพิ่มตอนชำระ ระบบไม่หัก VAT จากเงินร้าน (ใช้ข้อมูลนี้ออกใบกำกับภาษี)'
                : 'ระบบถอด VAT 7/107 ออกจากยอดขายก่อนโอนเงินให้ร้าน'
            }
            value={form.vat_registered}
            onValueChange={(v) => setFlag('vat_registered', v)}
            tone={form.vat_registered ? 'gold' : 'neutral'}
          />
        </FormCard>
        </TourTarget>

        {/* ---------- การจัดส่งและชำระเงิน ---------- */}
        <FormCard icon="truck" title="การจัดส่งและชำระเงิน" subtitle="ใช้กับสินค้าที่ตั้ง 'ใช้ค่าเริ่มต้นของร้าน'">
          <TourTarget id="shop.store-app.shipping-fees">
          <View style={styles.fieldRow}>
            <Field
              label="ค่าจัดส่ง (บาท)"
              value={form.shipping_fee}
              onChangeText={setMoneyText('shipping_fee')}
              error={errors.shipping_fee}
              keyboardType="decimal-pad"
              placeholder="0"
              containerStyle={styles.flex}
            />
            <Field
              label="ส่งฟรีเมื่อซื้อครบ"
              value={form.free_shipping_threshold}
              onChangeText={setMoneyText('free_shipping_threshold')}
              error={errors.free_shipping_threshold}
              keyboardType="decimal-pad"
              placeholder="ว่าง = ไม่มี"
              containerStyle={styles.flex}
            />
          </View>
          <View style={styles.presetRow}>
            {FEE_PRESETS.map((fee) => (
              <Chip
                key={fee}
                label={`฿${fee}`}
                size="sm"
                selected={parseMoney(form.shipping_fee) === fee}
                onPress={() => setText('shipping_fee', String(fee))}
              />
            ))}
          </View>
          <Text style={[typography.caption, { color: colors.textMuted }]}>{`ค่าจัดส่งเริ่มที่ ฿${MIN_CHARGE_FEE} · 0/ว่าง = ใช้ค่ามาตรฐานของระบบ`}</Text>
          </TourTarget>
          <TourTarget id="shop.store-app.min-order">
          <Field
            label="ยอดสั่งซื้อขั้นต่ำ (บาท)"
            value={form.minimum_order_amount}
            onChangeText={setMoneyText('minimum_order_amount')}
            error={errors.minimum_order_amount}
            keyboardType="decimal-pad"
            placeholder="0 = ไม่มีขั้นต่ำ"
          />
          </TourTarget>
          <TourTarget id="shop.store-app.cod-reviews">
          <ToggleRow
            icon="hand-coins"
            title="รับเก็บเงินปลายทาง (COD)"
            description="ลูกค้าจ่ายเงินตอนรับของ"
            value={form.enable_cod}
            onValueChange={(v) => setFlag('enable_cod', v)}
          />
          <ToggleRow
            icon="star"
            title="เปิดรีวิวสินค้า"
            description="ลูกค้าให้คะแนนและเขียนรีวิวหลังได้รับของ"
            value={form.enable_reviews}
            onValueChange={(v) => setFlag('enable_reviews', v)}
          />
          </TourTarget>
        </FormCard>

        {/* ---------- ส่งด้วยไรเดอร์ + จุดรับของ ---------- */}
        <FormCard icon="moped" title="ส่งด้วยไรเดอร์" tone="gold" subtitle="ไรเดอร์ของแพลตฟอร์มมารับของที่ร้านไปส่งลูกค้าใกล้ๆ">
          <TourTarget id="shop.store-app.rider-switch">
          <ToggleRow
            icon="moped"
            title="เปิดส่งด้วยไรเดอร์"
            description={hasPin ? 'ปักหมุดจุดรับของแล้ว' : 'ต้องปักหมุดจุดรับของก่อน'}
            value={form.rider_delivery_enabled}
            onValueChange={(v) => setFlag('rider_delivery_enabled', v)}
          />
          </TourTarget>
          {/* รับที่ร้าน — server รุ่นเก่าไม่ส่ง store_pickup_enabled = ซ่อน (บันทึกไปก็ไม่มีผล) */}
          {!!store?.store_pickup_supported && (
            <TourTarget id="shop.store-app.pickup-switch">
            <ToggleRow
              icon="storefront"
              title="เปิดให้ลูกค้ามารับที่ร้าน"
              description={
                hasPin
                  ? 'ลูกค้าเลือก "รับที่ร้าน" ได้ ไม่มีค่าส่ง สแกน QR ของลูกค้าตอนส่งมอบ'
                  : 'ต้องปักหมุดจุดรับของก่อน'
              }
              value={form.store_pickup_enabled}
              onValueChange={(v) => setFlag('store_pickup_enabled', v)}
            />
            </TourTarget>
          )}
          <TourTarget id="shop.store-app.map">
          <Text style={[typography.bodyStrong, styles.pinTitle, { color: colors.textStrong }]}>จุดรับของ</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>แตะบนแผนที่หรือลากหมุดไปยังหน้าร้าน</Text>
          <LiveMap
            markers={
              hasPin
                ? [{ id: 'shop', kind: 'shop', latitude: form.pickup_latitude as number, longitude: form.pickup_longitude as number, label: form.store_name || 'ร้านของฉัน' }]
                : []
            }
            height={200}
            onPick={(coords) => setPin(coords)}
            draggableId="shop"
            openTargetId={hasPin ? 'shop' : null}
            accessibilityLabel="แผนที่ปักหมุดจุดรับของ"
            style={styles.map}
          />
          {hasPin ? (
            <View style={[styles.pinRow, { backgroundColor: colors.inset, borderColor: colors.border }]}>
              <Pill label="ปักหมุดแล้ว" tone="success" icon="check-circle" />
              <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
                {(form.pickup_latitude as number).toFixed(5)}, {(form.pickup_longitude as number).toFixed(5)}
              </Text>
            </View>
          ) : (
            <NoticeBanner tone="warning" text="ยังไม่ได้ปักหมุด ไรเดอร์จะยังรับงานของร้านไม่ได้" style={styles.gapSm} />
          )}
          {!!errors.pickup_latitude && <Text style={[typography.caption, styles.gapXs, { color: colors.danger }]}>{errors.pickup_latitude}</Text>}
          <View style={styles.fieldRow}>
            <Button3D
              title={hasPin ? 'ปักที่ตำแหน่งปัจจุบัน' : 'ใช้ตำแหน่งปัจจุบัน'}
              icon="crosshair"
              size="sm"
              loading={locating}
              loadingText="กำลังหาตำแหน่ง..."
              onPress={onLocatePress}
              style={[styles.flex, styles.gapMd]}
            />
            {hasPin && (
              <Button3D
                title="เอาหมุดออก"
                variant="ghost"
                size="sm"
                style={styles.gapMd}
                onPress={() => {
                  if (form.rider_delivery_enabled) {
                    Alert.alert('ยังเปิดส่งด้วยไรเดอร์อยู่', 'ปิด "เปิดส่งด้วยไรเดอร์" ก่อน แล้วค่อยเอาหมุดออก');
                    return;
                  }
                  if (form.store_pickup_enabled) {
                    Alert.alert('ยังเปิดให้ลูกค้ามารับที่ร้านอยู่', 'ปิด "เปิดให้ลูกค้ามารับที่ร้าน" ก่อน แล้วค่อยเอาหมุดออก');
                    return;
                  }
                  setPin(null);
                }}
              />
            )}
          </View>
          </TourTarget>
          <TourTarget id="shop.store-app.pickup-address">
          <Field
            label="รายละเอียดจุดรับของ"
            value={form.pickup_address}
            onChangeText={(v) => setText('pickup_address', v)}
            error={errors.pickup_address}
            placeholder="เช่น หน้าร้าน ตึกสีฟ้า ใกล้ 7-Eleven"
            multiline
            maxLength={500}
          />
          </TourTarget>
          {/* 🛵 (2026-12-19) ร้านกำหนดระยะส่งไกลสุดเอง */}
          <TourTarget id="shop.store-app.rider-distance">
          <Field
            label="ส่งได้ไกลสุด (กม.)"
            value={form.rider_max_distance_km}
            onChangeText={setMoneyText('rider_max_distance_km')}
            error={errors.rider_max_distance_km}
            keyboardType="decimal-pad"
            placeholder={`ว่าง = ${store?.rider_max_distance_system_km ?? 15} กม. (เพดานระบบ)`}
            hint="ลูกค้าที่อยู่ไกลกว่านี้เลือกส่งด้วยไรเดอร์ไม่ได้"
          />
          <View style={styles.presetRow}>
            {KM_PRESETS.filter((km) => km <= (store?.rider_max_distance_system_km ?? 15)).map((km) => (
              <Chip
                key={km}
                label={`${km} กม.`}
                size="sm"
                selected={parseMoney(form.rider_max_distance_km) === km}
                onPress={() => setText('rider_max_distance_km', String(km))}
              />
            ))}
          </View>
          </TourTarget>
          <TourTarget id="shop.store-app.riders-link">
          <Pressable
            onPress={() => router.push('/merchant/riders' as never)}
            accessibilityRole="button"
            accessibilityLabel="ไรเดอร์ของร้าน คนโปรดและที่แบน"
            style={({ pressed }) => [
              styles.riderPayRow,
              { backgroundColor: colors.inset, borderColor: colors.border, opacity: pressed ? 0.75 : 1 },
            ]}
          >
            <IconTile icon="moped" tone="gold" size={40} />
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ไรเดอร์ของร้าน</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>ไรเดอร์คนโปรด และไรเดอร์ที่แบน</Text>
            </View>
            <Icon name="caret-right" size={18} color={colors.textFaint} />
          </Pressable>
          </TourTarget>
          {/* ค่าตอบแทนไรเดอร์ (ไรเดอร์รอบ 2) — หน้าแยก บันทึกแยกจากฟอร์มนี้ */}
          <TourTarget id="shop.store-app.rider-pay-link">
          <Pressable
            onPress={() =>
              router.push(
                `/merchant/rider-pay?kind=shop${form.store_name ? `&name=${encodeURIComponent(form.store_name)}` : ''}` as never
              )
            }
            accessibilityRole="button"
            accessibilityLabel="ค่าตอบแทนไรเดอร์ ตั้งโบนัสไรเดอร์และส่งฟรี"
            style={({ pressed }) => [
              styles.riderPayRow,
              { backgroundColor: colors.inset, borderColor: colors.border, opacity: pressed ? 0.75 : 1 },
            ]}
          >
            <IconTile icon="coins" tone="gold" size={40} />
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ค่าตอบแทนไรเดอร์</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                เติมโบนัสให้ไรเดอร์รับงานไวขึ้น หรือเปิดส่งฟรี · มีผู้ช่วย AI แนะนำ
              </Text>
            </View>
            <Icon name="caret-right" size={18} color={colors.textFaint} />
          </Pressable>
          </TourTarget>
        </FormCard>

        {/* ---------- ช่องทางติดต่อ ---------- */}
        <TourTarget id="shop.store-app.social">
        <FormCard icon="chats" title="ช่องทางติดต่อ" subtitle="แสดงในหน้าร้านให้ลูกค้าติดต่อ">
          <Field label="Facebook" value={form.facebook_url} onChangeText={(v) => setText('facebook_url', v.trim())} error={errors.facebook_url} placeholder="https://facebook.com/..." keyboardType="url" autoCapitalize="none" autoCorrect={false} maxLength={255} />
          <Field label="LINE OA" value={form.line_oa_id} onChangeText={(v) => setText('line_oa_id', v.trim())} error={errors.line_oa_id} placeholder="@yourshop" autoCapitalize="none" autoCorrect={false} maxLength={255} />
          <Field label="Instagram" value={form.instagram_url} onChangeText={(v) => setText('instagram_url', v.trim())} error={errors.instagram_url} placeholder="https://instagram.com/..." keyboardType="url" autoCapitalize="none" autoCorrect={false} maxLength={255} />
          <Field label="TikTok" value={form.tiktok_url} onChangeText={(v) => setText('tiktok_url', v.trim())} error={errors.tiktok_url} placeholder="https://tiktok.com/@..." keyboardType="url" autoCapitalize="none" autoCorrect={false} maxLength={255} />
        </FormCard>
        </TourTarget>

        {/* ---------- เว็บ ---------- */}
        <TourTarget id="shop.store-app.web">
        <Card3D variant="flat" padding={spacing.lg} style={styles.block}>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>สีร้าน เลย์เอาต์หน้าร้าน และ SEO ปรับได้บนเว็บไซต์</Text>
          <WebsiteButton path="/seller/store/layout" label="ปรับหน้าร้านบนเว็บ" icon="globe" size="sm" style={styles.webButton} />
        </Card3D>
        </TourTarget>

        {!!saveError && <ErrorNote text={saveError} />}
        <View style={styles.bottomSpace} />
      </Screen>

      <StickyBar>
        <TourTarget id="shop.store-app.save">
        <Button3D
          title={dirty ? 'บันทึกการตั้งค่า' : 'บันทึกแล้ว'}
          icon={dirty ? 'check-circle' : 'seal-check'}
          variant={dirty ? 'primary' : 'secondary'}
          size="lg"
          fullWidth
          disabled={!dirty}
          loading={saving}
          loadingText="กำลังบันทึก..."
          onPress={save}
        />
        </TourTarget>
      </StickyBar>

      <ConsentSheet
        visible={consentVisible}
        icon="map-pin"
        title="ขอใช้ตำแหน่งเพื่อปักหมุดร้าน"
        description="แอปจะอ่านตำแหน่งครั้งเดียวตอนคุณกดปุ่มนี้ เพื่อปักหมุดจุดรับของของร้าน"
        reasons={[
          { icon: 'moped', text: 'ไรเดอร์ใช้หมุดนี้มารับของที่ร้าน และคำนวณค่าส่งตามระยะทางจริง' },
          { icon: 'lock', text: 'ไม่ติดตามตำแหน่งเบื้องหลัง อ่านครั้งเดียวตอนกดเท่านั้น' },
          { icon: 'hand-tap', text: 'ไม่อยากให้สิทธิ์ก็แตะบนแผนที่เพื่อปักหมุดเองได้' },
        ]}
        acceptLabel="อนุญาตและปักหมุด"
        declineLabel="ปักเองบนแผนที่"
        onAccept={async () => {
          setConsentVisible(false);
          await locate();
        }}
        onDecline={() => setConsentVisible(false)}
      />
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  presetRow: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginTop: spacing.xs, marginBottom: spacing.xs },
  flex: {
    flex: 1,
  },
  block: {
    marginBottom: spacing.lg,
  },
  clip: {
    overflow: 'hidden',
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapSm: {
    marginTop: spacing.sm,
  },
  gapMd: {
    marginTop: spacing.md,
  },
  banner: {
    height: 128,
    alignItems: 'center',
    justifyContent: 'center',
  },
  bannerEmpty: {
    alignItems: 'center',
    gap: 6,
  },
  bannerBadge: {
    position: 'absolute',
    right: 10,
    top: 10,
    width: 32,
    height: 32,
    borderRadius: 16,
    alignItems: 'center',
    justifyContent: 'center',
  },
  identity: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.md,
    paddingHorizontal: spacing.lg,
    marginTop: -34,
  },
  logo: {
    width: 76,
    height: 76,
    borderRadius: 22,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  logoImage: {
    width: '100%',
    height: '100%',
  },
  logoBadge: {
    position: 'absolute',
    right: 4,
    bottom: 4,
    width: 24,
    height: 24,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.xs,
  },
  imageHint: {
    paddingHorizontal: spacing.lg,
    paddingTop: spacing.sm,
    paddingBottom: spacing.md,
  },
  fieldRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  dayRow: {
    borderTopWidth: StyleSheet.hairlineWidth,
    paddingVertical: spacing.sm,
    gap: spacing.xs,
  },
  dayHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  dayLabel: {
    flex: 1,
  },
  dayTimes: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  postal: {
    width: 160,
  },
  chipRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  pinTitle: {
    marginTop: spacing.lg,
  },
  map: {
    marginTop: spacing.sm,
  },
  pinRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.sm,
    borderRadius: 14,
    borderWidth: 1,
    padding: spacing.sm,
  },
  riderPayRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.md,
    borderRadius: 14,
    borderWidth: 1,
    padding: spacing.md,
    minHeight: 56,
  },
  webButton: {
    marginTop: spacing.md,
    alignSelf: 'flex-start',
  },
  bottomSpace: {
    height: 90,
  },
});
