/**
 * Seller Store API — สมัครเปิดร้าน + ตั้งค่าร้านในแอป
 * (SellerApplicationApiController / SellerStoreApiController)
 *
 * - สมัครเปิดร้าน: ตรรกะเดียวกับเว็บ /user/seller-apply → คำขอไปรอแอดมินที่หน้าเดียวกัน
 *   state: can_apply | pending | rejected | approved | seller | role_not_eligible
 * - ตั้งค่าร้าน: PUT แก้เฉพาะช่องที่ส่งมา · โลโก้/แบนเนอร์อัปโหลดแยก
 * - ทุกฟังก์ชันคืน ApiResult (ไม่ throw) ข้อความภาษาไทยเสมอ
 */

import { apiGet, apiPost, apiPut, apiUpload, fileFromUri, num, type ApiResult } from './client';

// =====================================================
// สมัครเปิดร้าน
// =====================================================

export type SellerApplicationState =
  | 'can_apply'
  | 'pending'
  | 'rejected'
  | 'approved'
  | 'seller'
  | 'role_not_eligible';

export type SellerBusinessType = 'individual' | 'company';

export interface SellerApplicationRecord {
  id: number;
  status: string;
  store_name: string;
  business_type: SellerBusinessType;
  store_phone: string | null;
  store_description: string | null;
  store_address: string | null;
  store_city: string | null;
  store_state: string | null;
  store_postal_code: string | null;
  company_name: string | null;
  tax_id: string | null;
  submitted_at: string | null;
}

export interface SellerApplicationStatus {
  state: SellerApplicationState;
  can_submit: boolean;
  kyc_approved: boolean;
  rejection_reason: string | null;
  application: SellerApplicationRecord | null;
  contact_email: string | null;
}

export interface SellerApplicationInput {
  store_name: string;
  business_type: SellerBusinessType;
  store_phone: string;
  store_description: string | null;
  store_address: string;
  store_city: string;
  store_state: string;
  store_postal_code: string;
  company_name: string | null;
  tax_id: string | null;
  accept_terms: boolean;
}

const text = (value: unknown): string | null =>
  typeof value === 'string' && value.trim() !== '' ? value : null;

const STATES: SellerApplicationState[] = ['can_apply', 'pending', 'rejected', 'approved', 'seller', 'role_not_eligible'];

const normalizeApplication = (raw: any): SellerApplicationStatus => {
  const app = raw?.application;
  return {
    state: STATES.includes(raw?.state) ? raw.state : 'can_apply',
    can_submit: raw?.can_submit === true,
    kyc_approved: raw?.kyc_approved === true,
    rejection_reason: text(raw?.rejection_reason),
    contact_email: text(raw?.contact_email),
    application:
      app && typeof app === 'object'
        ? {
            id: num(app.id),
            status: typeof app.status === 'string' ? app.status : '',
            store_name: typeof app.store_name === 'string' ? app.store_name : '',
            business_type: app.business_type === 'company' ? 'company' : 'individual',
            store_phone: text(app.store_phone),
            store_description: text(app.store_description),
            store_address: text(app.store_address),
            store_city: text(app.store_city),
            store_state: text(app.store_state),
            store_postal_code: text(app.store_postal_code),
            company_name: text(app.company_name),
            tax_id: text(app.tax_id),
            submitted_at: text(app.submitted_at),
          }
        : null,
  };
};

export const getSellerApplication = async (): Promise<ApiResult<SellerApplicationStatus>> => {
  const result = await apiGet<any>('/seller/application', undefined, {
    fallbackMessage: 'โหลดสถานะคำขอเปิดร้านไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });
  return result.success ? { ...result, data: normalizeApplication(result.data) } : result;
};

export const submitSellerApplication = async (input: SellerApplicationInput): Promise<ApiResult<SellerApplicationStatus>> => {
  const result = await apiPost<any>('/seller/application', input, {
    fallbackMessage: 'ส่งคำขอไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });
  if (result.success) return { ...result, data: normalizeApplication(result.data) };
  // 409 = สถานะเปลี่ยนไปแล้ว (เช่น ยื่นจากเว็บไปแล้ว) → แนบสถานะล่าสุดให้หน้าจออัปเดต
  if (result.data && typeof result.data === 'object' && 'state' in result.data) {
    return { ...result, data: normalizeApplication(result.data) };
  }
  return result;
};

// =====================================================
// ตั้งค่าร้าน
// =====================================================

export interface SellerStoreSettings {
  id: number;
  store_name: string;
  store_slug: string | null;
  store_description: string | null;
  store_email: string | null;
  store_phone: string | null;
  store_address: string | null;
  store_city: string | null;
  store_state: string | null;
  store_postal_code: string | null;
  business_type: SellerBusinessType;
  tax_id: string | null;
  company_name: string | null;
  facebook_url: string | null;
  line_oa_id: string | null;
  instagram_url: string | null;
  tiktok_url: string | null;
  minimum_order_amount: number;
  shipping_fee: number;
  free_shipping_threshold: number | null;
  enable_cod: boolean;
  enable_reviews: boolean;
  rider_delivery_enabled: boolean;
  /** (2026-12-19) ร้านส่งด้วยไรเดอร์ได้ไม่เกินกี่ กม. · null = ใช้เพดานระบบ */
  rider_max_distance_km: number | null;
  /** เพดานระยะส่งของระบบ (กม.) */
  rider_max_distance_system_km: number;
  pickup_address: string | null;
  pickup_latitude: number | null;
  pickup_longitude: number | null;
  has_pickup_location: boolean;
  /** เปิดให้ลูกค้ามารับที่ร้าน (ต้องปักหมุดจุดรับของก่อน ไม่งั้น 422) */
  store_pickup_enabled: boolean;
  /** server รู้จักการรับที่ร้าน (ส่งคีย์ store_pickup_enabled มา) — false = server รุ่นเก่า ซ่อนสวิตช์ */
  store_pickup_supported: boolean;
  vat_registered: boolean;
  /** คำขอยืนยัน VAT: approved | pending | rejected | none · server รุ่นเก่า = none */
  vat_status: string;
  vat_reject_reason: string | null;
  /** true = VAT ของร้านที่จดรวมอยู่ในราคาที่ลูกค้าจ่าย ไม่ถอดจากเงินร้าน · server รุ่นเก่าไม่ส่ง = false */
  buyer_vat_enabled: boolean;
  /** ข้อความใต้สวิตช์ VAT เมื่อเปิด/ปิด จาก server · server รุ่นเก่า = '' */
  vat_on_note: string;
  vat_off_note: string;
  logo_url: string | null;
  banner_url: string | null;
  status: string;
  is_active: boolean;
  is_verified: boolean;
  updated_at: string | null;
  /** เปิดรับออเดอร์ (false = พักร้าน) — server รุ่นเก่าไม่ส่ง = true */
  accepting_orders: boolean;
  /** ข้อความแจ้งลูกค้าตอนพักร้าน (≤255) */
  closed_message: string | null;
  /** null = เปิด 24 ชม. */
  opening_hours: StoreWeekHours | null;
  /** เหตุผลที่ตอนนี้รับออเดอร์ไม่ได้ (อ่านอย่างเดียว) */
  order_block_reason: string | null;
}

export type StoreDayKey = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun';
export interface StoreDayHours {
  open: boolean;
  /** HH:mm */
  from: string;
  /** HH:mm (น้อยกว่า from = ปิดหลังเที่ยงคืน) */
  to: string;
}
export type StoreWeekHours = Record<StoreDayKey, StoreDayHours>;

export const STORE_DAYS: Array<{ key: StoreDayKey; label: string }> = [
  { key: 'mon', label: 'จันทร์' },
  { key: 'tue', label: 'อังคาร' },
  { key: 'wed', label: 'พุธ' },
  { key: 'thu', label: 'พฤหัสบดี' },
  { key: 'fri', label: 'ศุกร์' },
  { key: 'sat', label: 'เสาร์' },
  { key: 'sun', label: 'อาทิตย์' },
];

const hhmm = (value: unknown, fallback: string): string => {
  const m = /^(\d{1,2}):(\d{2})/.exec(typeof value === 'string' ? value : '');
  if (!m) return fallback;
  const h = Number(m[1]);
  const mi = Number(m[2]);
  return h >= 0 && h <= 23 && mi >= 0 && mi <= 59 ? `${String(h).padStart(2, '0')}:${m[2]}` : fallback;
};

/** แปลงเวลาเปิด-ปิดจาก server (ไม่ใช่ object = null = เปิด 24 ชม.) */
export const normalizeOpeningHours = (raw: unknown): StoreWeekHours | null => {
  if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return null;
  const src = raw as Record<string, any>;
  const out = {} as StoreWeekHours;
  for (const { key } of STORE_DAYS) {
    const d = src[key];
    out[key] = {
      open: d ? d.open === true || d.open === 1 || d.open === '1' : false,
      from: hhmm(d?.from, '09:00'),
      to: hhmm(d?.to, '18:00'),
    };
  }
  return out;
};

/** ค่าเริ่มต้นเมื่อเปิดใช้ "กำหนดเวลาเปิด-ปิด" ครั้งแรก */
export const defaultOpeningHours = (): StoreWeekHours => {
  const out = {} as StoreWeekHours;
  for (const { key } of STORE_DAYS) out[key] = { open: true, from: '09:00', to: '18:00' };
  return out;
};

/** ช่องที่แก้ได้จากแอป (ส่งเฉพาะที่เปลี่ยน) */
export type SellerStorePatch = Partial<
  Pick<
    SellerStoreSettings,
    | 'store_name'
    | 'store_description'
    | 'store_email'
    | 'store_phone'
    | 'store_address'
    | 'store_city'
    | 'store_state'
    | 'store_postal_code'
    | 'business_type'
    | 'tax_id'
    | 'company_name'
    | 'facebook_url'
    | 'line_oa_id'
    | 'instagram_url'
    | 'tiktok_url'
    | 'free_shipping_threshold'
    | 'rider_max_distance_km'
    | 'enable_cod'
    | 'enable_reviews'
    | 'rider_delivery_enabled'
    | 'store_pickup_enabled'
    | 'pickup_address'
    | 'pickup_latitude'
    | 'pickup_longitude'
    | 'accepting_orders'
    | 'closed_message'
  >
> & {
  minimum_order_amount?: number | null;
  shipping_fee?: number | null;
  /** null = เปิด 24 ชม. */
  opening_hours?: StoreWeekHours | null;
};

const coord = (value: unknown, limit: number): number | null => {
  if (value === null || value === undefined || value === '') return null;
  const n = Number(value);
  return Number.isFinite(n) && Math.abs(n) <= limit ? n : null;
};

const httpUrl = (value: unknown): string | null =>
  typeof value === 'string' && /^https?:\/\//i.test(value.trim()) ? value.trim() : null;

export const normalizeStoreSettings = (raw: any): SellerStoreSettings => ({
  id: num(raw?.id),
  store_name: typeof raw?.store_name === 'string' ? raw.store_name : '',
  store_slug: text(raw?.store_slug),
  store_description: text(raw?.store_description),
  store_email: text(raw?.store_email),
  store_phone: text(raw?.store_phone),
  store_address: text(raw?.store_address),
  store_city: text(raw?.store_city),
  store_state: text(raw?.store_state),
  store_postal_code: text(raw?.store_postal_code),
  business_type: raw?.business_type === 'company' ? 'company' : 'individual',
  tax_id: text(raw?.tax_id),
  company_name: text(raw?.company_name),
  facebook_url: text(raw?.facebook_url),
  line_oa_id: text(raw?.line_oa_id),
  instagram_url: text(raw?.instagram_url),
  tiktok_url: text(raw?.tiktok_url),
  minimum_order_amount: num(raw?.minimum_order_amount),
  shipping_fee: num(raw?.shipping_fee),
  free_shipping_threshold:
    raw?.free_shipping_threshold === null || raw?.free_shipping_threshold === undefined ? null : num(raw.free_shipping_threshold),
  enable_cod: raw?.enable_cod === true,
  enable_reviews: raw?.enable_reviews === true,
  rider_delivery_enabled: raw?.rider_delivery_enabled === true,
  rider_max_distance_km:
    raw?.rider_max_distance_km === null || raw?.rider_max_distance_km === undefined ? null : num(raw.rider_max_distance_km),
  rider_max_distance_system_km: raw?.rider_max_distance_system_km != null ? num(raw.rider_max_distance_system_km) : 15,
  pickup_address: text(raw?.pickup_address),
  pickup_latitude: coord(raw?.pickup_latitude, 90),
  pickup_longitude: coord(raw?.pickup_longitude, 180),
  has_pickup_location: raw?.has_pickup_location === true,
  store_pickup_enabled: raw?.store_pickup_enabled === true || raw?.store_pickup_enabled === 1,
  store_pickup_supported: raw != null && typeof raw === 'object' && 'store_pickup_enabled' in raw,
  vat_registered: raw?.vat_registered === true,
  vat_status: text(raw?.vat_status) ?? 'none',
  vat_reject_reason: text(raw?.vat_reject_reason),
  buyer_vat_enabled: raw?.buyer_vat_enabled === true,
  vat_on_note: typeof raw?.vat_on_note === 'string' ? raw.vat_on_note : '',
  vat_off_note: typeof raw?.vat_off_note === 'string' ? raw.vat_off_note : '',
  logo_url: httpUrl(raw?.logo_url),
  banner_url: httpUrl(raw?.banner_url),
  status: typeof raw?.status === 'string' ? raw.status : '',
  is_active: raw?.is_active === true,
  is_verified: raw?.is_verified === true,
  updated_at: text(raw?.updated_at),
  accepting_orders: !(raw?.accepting_orders === false || raw?.accepting_orders === 0 || raw?.accepting_orders === '0'),
  closed_message: text(raw?.closed_message),
  opening_hours: normalizeOpeningHours(raw?.opening_hours),
  order_block_reason: text(raw?.order_block_reason),
});

const mapStore = (result: ApiResult<any>): ApiResult<SellerStoreSettings> =>
  result.success ? { ...result, data: normalizeStoreSettings(result.data) } : result;

export const getSellerStore = async (): Promise<ApiResult<SellerStoreSettings>> =>
  mapStore(await apiGet<any>('/seller/store', undefined, { fallbackMessage: 'โหลดข้อมูลร้านไม่สำเร็จ ลองใหม่อีกครั้งนะ' }));

export const updateSellerStore = async (patch: SellerStorePatch): Promise<ApiResult<SellerStoreSettings>> =>
  mapStore(await apiPut<any>('/seller/store', patch, { fallbackMessage: 'บันทึกการตั้งค่าร้านไม่สำเร็จ ลองใหม่อีกครั้งนะ' }));

/** อัปโหลดโลโก้ (≤2MB) / แบนเนอร์ (≤4MB) */
export const uploadSellerStoreImage = async (
  kind: 'logo' | 'banner',
  uri: string,
  signal?: AbortSignal
): Promise<ApiResult<SellerStoreSettings>> => {
  const form = new FormData();
  const field = kind === 'logo' ? 'store_logo' : 'store_banner';
  form.append(field, fileFromUri(uri, `store-${kind}-${Date.now()}`) as unknown as Blob);
  return mapStore(
    await apiUpload<any>(`/seller/store/${kind}`, form, { signal, fallbackMessage: 'อัปโหลดรูปไม่สำเร็จ ลองใหม่อีกครั้งนะ' })
  );
};

/** ขนาดไฟล์สูงสุด (ไบต์) ของรูปร้านแต่ละแบบ — ตรงกับ server */
export const STORE_IMAGE_MAX_BYTES = { logo: 2 * 1024 * 1024, banner: 4 * 1024 * 1024 } as const;

// =====================================================
// ค่าตอบแทนไรเดอร์ (ไรเดอร์รอบ 2) — GET|PUT /seller/rider-pay
// ร้านตลาดไทยพร้อมใช้ชนิดข้อมูล/ตัวแปลงชุดเดียวกันที่ /fresh-market/seller/rider-pay (taladsodSellerManageApi)
//
// - ตัวเลขเงินทั้งหมดมาจากสูตรของ server (ตรวจย้อนได้) — "AI" เขียนแค่ข้อความแนะนำ ไม่เคยตั้งราคาเอง
// - preview (bonus / bonus_peak / free_delivery) = คำนวณตารางใหม่โดยยังไม่บันทึก
// =====================================================

export interface RiderPaySettings {
  /** โบนัสที่ร้านเติมให้ไรเดอร์ต่อออเดอร์ (บาท 0–100) */
  rider_bonus: number;
  /** โบนัสช่วงเร่งด่วน (บาท 0–100) */
  rider_bonus_peak: number;
  /** ส่งฟรี: ลูกค้าไม่จ่ายค่าส่ง ร้านจ่ายค่าส่งเต็มแทน */
  rider_free_delivery: boolean;
}

export type RiderPayBandKey = '0-2' | '2-5' | '5-8' | '8+';

export interface RiderPayBand {
  key: RiderPayBandKey | string;
  label: string;
  from_km: number;
  to_km: number | null;
  fee_min: number;
  fee_max: number;
  rider_earn_min: number;
  rider_earn_max: number;
  /** โอกาสมีไรเดอร์รับใน 5 นาที (0–1) · null = ยังไม่มีข้อมูล */
  accept_rate_5min: number | null;
  /** โอกาสเมื่อเติมโบนัสตามที่ตั้ง/preview (0–1) */
  accept_rate_with_bonus: number | null;
  sample_size: number;
  /** data = จากข้อมูลจริง · estimate = ประมาณการ */
  basis: 'data' | 'estimate';
}

export interface RiderPayAdvice {
  headline: string;
  text: string;
  suggested_bonus: number;
  suggested_bonus_peak: number;
  suggest_free_delivery: boolean;
  /** ai = เขียนโดย AI จากข้อมูลร้าน · rules = คำแนะนำตามสูตร */
  source: 'ai' | 'rules';
  generated_at: string | null;
}

export interface RiderPay {
  settings: RiderPaySettings;
  base: {
    base_fee: number;
    per_km_fee: number;
    free_km: number;
    min_fee: number;
    rider_share_percent: number;
    max_distance_km: number;
    night_surcharge: number;
    peak_surcharge: number;
    /** ช่วงเร่งด่วน [[ชั่วโมงเริ่ม, ชั่วโมงจบ], ...] */
    peak_hours: Array<[number, number]>;
  };
  bands: RiderPayBand[];
  advice: RiderPayAdvice | null;
  customer_distance: { p50_km: number; p90_km: number; sample_size: number } | null;
}

/** query ของ preview (คำนวณใหม่โดยไม่บันทึก) */
export interface RiderPayPreview {
  bonus: number;
  bonus_peak: number;
  free_delivery: boolean;
}

/** เพดานโบนัสที่ server รับ (บาท) */
export const RIDER_BONUS_MAX = 100;

const rate = (value: unknown): number | null => {
  if (value === null || value === undefined || value === '') return null;
  const n = Number(value);
  if (!Number.isFinite(n)) return null;
  // รับได้ทั้ง 0–1 และ 0–100 (กันฝั่ง server ส่งเป็นเปอร์เซ็นต์)
  const r = n > 1 ? n / 100 : n;
  return Math.max(0, Math.min(1, r));
};

/**
 * โบนัสเป็นบาท ทศนิยม 2 ตำแหน่ง (0–100) — ห้ามปัดเป็นจำนวนเต็ม (FIXES M3)
 * เดิมปัด 12.50 → 13 ทำให้กดบันทึกค่าอื่นแล้วโบนัสเดิมถูกเขียนทับเงียบๆ
 */
export const bonusValue = (value: unknown): number =>
  Math.max(0, Math.min(RIDER_BONUS_MAX, Math.round(num(value) * 100) / 100));

/** แปลงข้อมูล rider-pay จาก server ให้ชนิดถูกต้องเสมอ (ค่าแปลก/หาย = ค่าปลอดภัย) */
export const normalizeRiderPay = (raw: any): RiderPay => {
  const settings = raw?.settings ?? {};
  const base = raw?.base ?? {};
  const advice = raw?.advice;
  const dist = raw?.customer_distance;
  return {
    settings: {
      rider_bonus: bonusValue(settings.rider_bonus),
      rider_bonus_peak: bonusValue(settings.rider_bonus_peak),
      rider_free_delivery: settings.rider_free_delivery === true || settings.rider_free_delivery === 1,
    },
    base: {
      base_fee: num(base.base_fee),
      per_km_fee: num(base.per_km_fee),
      free_km: num(base.free_km),
      min_fee: num(base.min_fee),
      rider_share_percent: num(base.rider_share_percent),
      max_distance_km: num(base.max_distance_km),
      night_surcharge: num(base.night_surcharge),
      peak_surcharge: num(base.peak_surcharge),
      peak_hours: (Array.isArray(base.peak_hours) ? base.peak_hours : [])
        .filter((p: unknown) => Array.isArray(p) && p.length >= 2)
        .map((p: unknown[]) => [num(p[0]), num(p[1])] as [number, number])
        .filter(([a, b]: [number, number]) => a >= 0 && b <= 24 && b > a),
    },
    bands: (Array.isArray(raw?.bands) ? raw.bands : []).map((b: any) => ({
      key: typeof b?.key === 'string' ? b.key : '',
      label: typeof b?.label === 'string' ? b.label : '',
      from_km: num(b?.from_km),
      to_km: b?.to_km === null || b?.to_km === undefined ? null : num(b.to_km),
      fee_min: num(b?.fee_min),
      fee_max: num(b?.fee_max),
      rider_earn_min: num(b?.rider_earn_min),
      rider_earn_max: num(b?.rider_earn_max),
      accept_rate_5min: rate(b?.accept_rate_5min),
      accept_rate_with_bonus: rate(b?.accept_rate_with_bonus),
      sample_size: Math.max(0, Math.round(num(b?.sample_size))),
      basis: b?.basis === 'data' ? 'data' : 'estimate',
    })),
    advice:
      advice && typeof advice === 'object' && (text(advice.headline) || text(advice.text))
        ? {
            headline: text(advice.headline) ?? '',
            text: text(advice.text) ?? '',
            suggested_bonus: bonusValue(advice.suggested_bonus),
            suggested_bonus_peak: bonusValue(advice.suggested_bonus_peak),
            suggest_free_delivery: advice.suggest_free_delivery === true,
            source: advice.source === 'ai' ? 'ai' : 'rules',
            generated_at: text(advice.generated_at),
          }
        : null,
    customer_distance:
      dist && typeof dist === 'object' && num(dist.sample_size) > 0
        ? { p50_km: num(dist.p50_km), p90_km: num(dist.p90_km), sample_size: Math.round(num(dist.sample_size)) }
        : null,
  };
};

/** query string ของ preview (free_delivery ส่งเป็น 1/0) */
export const riderPayPreviewParams = (preview?: RiderPayPreview | null): Record<string, unknown> | undefined =>
  preview
    ? {
        bonus: bonusValue(preview.bonus),
        bonus_peak: bonusValue(preview.bonus_peak),
        free_delivery: preview.free_delivery ? 1 : 0,
      }
    : undefined;

/** body ของ PUT (ตัดค่าให้อยู่ในช่วงที่ server รับ) */
export const riderPayBody = (settings: RiderPaySettings): RiderPaySettings => ({
  rider_bonus: bonusValue(settings.rider_bonus),
  rider_bonus_peak: bonusValue(settings.rider_bonus_peak),
  rider_free_delivery: !!settings.rider_free_delivery,
});

const mapRiderPay = (result: ApiResult<any>): ApiResult<RiderPay> =>
  result.success ? { ...result, data: normalizeRiderPay(result.data) } : result;

/** GET /seller/rider-pay (ส่ง preview = คำนวณตารางใหม่โดยยังไม่บันทึก) */
export const getSellerRiderPay = async (
  preview?: RiderPayPreview | null,
  signal?: AbortSignal
): Promise<ApiResult<RiderPay>> =>
  mapRiderPay(
    await apiGet<any>('/seller/rider-pay', riderPayPreviewParams(preview), {
      signal,
      fallbackMessage: 'โหลดค่าตอบแทนไรเดอร์ไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    })
  );

/** PUT /seller/rider-pay {rider_bonus, rider_bonus_peak, rider_free_delivery} */
export const updateSellerRiderPay = async (settings: RiderPaySettings): Promise<ApiResult<RiderPay>> =>
  mapRiderPay(
    await apiPut<any>('/seller/rider-pay', riderPayBody(settings), {
      fallbackMessage: 'บันทึกค่าตอบแทนไรเดอร์ไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    })
  );
