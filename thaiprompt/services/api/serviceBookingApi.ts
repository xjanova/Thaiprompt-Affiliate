/**
 * เรียกช่าง/บริการ (ฝั่งลูกค้า) — /api/v1/service-categories · /services · /bookings (ServiceBookingController)
 *
 * - ทุกฟังก์ชันคืน ApiResult<T> (ไม่ throw) ข้อความ error เป็นภาษาไทยแล้ว (client.ts)
 * - ตัวเลขเงินจาก Laravel decimal มาเป็น string → ใช้ toNum()/num() ก่อนแสดงเสมอ
 * - รูปแบบ response บางตัว (pricing / live-tracking / cancellation-fee) อ่านแบบ defensive ทุก key เป็น optional
 */

import { normalizeTradeForm, normalizeTradeJob, toFormEntries, type TradeForm, type TradeJob } from '@/utils/serviceTrades';
import { apiGet, apiPost, apiUpload, fileFromUri, type ApiResult } from './client';

// =====================================================
// Types
// =====================================================

export interface ServiceCategory {
  id: number;
  name: string;
  slug?: string | null;
  description?: string | null;
  icon?: string | null;
  image?: string | null;
  color?: string | null;
  active_services_count?: number | null;
  /** กลุ่มบนหน้าเลือกอาชีพ */
  group?: string | null;
  /** คำค้นของอาชีพ (อาการ/เรื่องที่เรียกได้) */
  keywords?: string | null;
  /** คำเรียกผู้ให้บริการของอาชีพนี้ */
  provider_word?: string | null;
}

export interface ServiceItem {
  id: number;
  name: string;
  short_description?: string | null;
  description?: string | null;
  /** array หรือ JSON string ของ url/path */
  images?: unknown;
  base_price?: number | string | null;
  duration_minutes?: number | string | null;
  options?: unknown;
  category_id?: number | null;
  category?: ServiceCategory | null;
  reviews_count?: number | null;
  pricing_rules?: unknown;
  pricingRules?: unknown;
}

/** ข้อความ "ยอดเงินในกระเป๋าไม่เพียงพอ" (server ตอบ 400 ไม่มี code) */
export const isInsufficientBalance = (res: { code?: string; message?: string }): boolean =>
  res.code === 'INSUFFICIENT_BALANCE' || /ไม่เพียงพอ|ไม่พอ/.test(res.message || '');

export interface BookingProvider {
  id: number;
  name?: string | null;
  display_name?: string | null;
  profile_photo?: string | null;
  profile_photo_url?: string | null;
  rating?: number | string | null;
  total_reviews?: number | null;
  phone?: string | null;
}

export interface BookingLocation {
  id?: number;
  type?: string | null;
  latitude?: number | string | null;
  longitude?: number | string | null;
  address?: string | null;
  building_name?: string | null;
  floor_number?: string | null;
  room_number?: string | null;
  landmark?: string | null;
}

export interface ServiceBooking {
  id: number;
  booking_number: string;
  status: string;
  status_label?: string | null;
  scheduled_at: string | null;
  service_duration_minutes?: number | null;
  base_price?: number | string | null;
  distance_km?: number | string | null;
  distance_price?: number | string | null;
  options_price?: number | string | null;
  subtotal?: number | string | null;
  tax_amount?: number | string | null;
  discount_amount?: number | string | null;
  total_amount?: number | string | null;
  payment_method?: string | null;
  payment_status?: string | null;
  customer_notes?: string | null;
  provider_notes?: string | null;
  cancellation_reason?: string | null;
  cancelled_at?: string | null;
  confirmed_at?: string | null;
  started_at?: string | null;
  completed_at?: string | null;
  provider_response_deadline?: string | null;
  rating?: number | string | null;
  review?: string | null;
  rated_at?: string | null;
  created_at?: string | null;
  service?: ServiceItem | null;
  category?: ServiceCategory | null;
  display_name?: string | null;
  status_text?: string | null;
  can_cancel?: boolean;
  /** กำลังหาคนแต่ทุกคนอยู่นอกเวลาทำงาน → ข้อความบอกเวลาถัดไป */
  search_note?: string | null;
  /** ขอบเขตงานของคนที่ได้งานนี้ */
  provider_scope?: unknown;
  /** สรุปงานตามอาชีพ (null = การจองรุ่นเก่า) */
  job?: TradeJob | null;
  provider?: BookingProvider | null;
  items?: Array<{ id?: number; name?: string; item_name?: string; quantity?: number | string; price?: number | string; total_price?: number | string }>;
  locations?: BookingLocation[];
  trackings?: Array<{ id?: number; status?: string; notes?: string | null; created_at?: string | null }>;
}

export interface Paginated<T> {
  data: T[];
  current_page?: number;
  last_page?: number;
  total?: number;
}

export interface LivePoint {
  latitude: number;
  longitude: number;
  updated_at?: string | null;
  name?: string | null;
  phone?: string | null;
  address?: string | null;
}

export interface LiveTracking {
  status: string | null;
  service: LivePoint | null;
  provider: LivePoint | null;
}

export interface CancellationFee {
  fee: number;
  percentage: number;
  reason: string | null;
  is_late: boolean;
  total_amount: number;
}

// =====================================================
// ตัวช่วยแปลง
// =====================================================

const n = (v: unknown): number => {
  const x = typeof v === 'number' ? v : Number(v);
  return Number.isFinite(x) ? x : NaN;
};

/** จุดพิกัดจาก object ใดๆ (ไม่มีพิกัดที่ใช้ได้ = null) */
export const toLivePoint = (raw: any): LivePoint | null => {
  if (!raw || typeof raw !== 'object') return null;
  const lat = n(raw.latitude ?? raw.lat);
  const lng = n(raw.longitude ?? raw.lng);
  if (!Number.isFinite(lat) || !Number.isFinite(lng) || (lat === 0 && lng === 0)) return null;
  return {
    latitude: lat,
    longitude: lng,
    updated_at: typeof raw.updated_at === 'string' ? raw.updated_at : null,
    name: typeof raw.name === 'string' ? raw.name : null,
    phone: typeof raw.phone === 'string' ? raw.phone : null,
    address: typeof raw.address === 'string' ? raw.address : null,
  };
};

/** data ของ GET /bookings อาจเป็น paginator ของ Laravel หรือ array ตรงๆ */
const toPaginated = <T>(raw: any): Paginated<T> => {
  if (Array.isArray(raw)) return { data: raw, current_page: 1, last_page: 1, total: raw.length };
  if (raw && Array.isArray(raw.data)) {
    return { data: raw.data, current_page: raw.current_page, last_page: raw.last_page, total: raw.total };
  }
  return { data: [], current_page: 1, last_page: 1, total: 0 };
};

const asArray = <T>(raw: any): T[] => (Array.isArray(raw) ? raw : Array.isArray(raw?.data) ? raw.data : []);

// =====================================================
// หมวด / บริการ
// =====================================================

/** GET /service-categories */
export const getServiceCategories = async (): Promise<ApiResult<ServiceCategory[]>> => {
  const res = await apiGet<any>('/service-categories', undefined, { fallbackMessage: 'โหลดหมวดบริการไม่สำเร็จ ลองใหม่นะ' });
  return res.success ? { ...res, data: asArray<ServiceCategory>(res.data) } : res;
};

/** GET /service-categories/{id}/services */
export const getCategoryServices = async (categoryId: number): Promise<ApiResult<ServiceItem[]>> => {
  const res = await apiGet<any>(`/service-categories/${categoryId}/services`, undefined, {
    fallbackMessage: 'โหลดรายการบริการไม่สำเร็จ ลองใหม่นะ',
  });
  return res.success ? { ...res, data: asArray<ServiceItem>(res.data) } : res;
};

/** GET /services/{id} */
export const getService = (serviceId: number): Promise<ApiResult<ServiceItem>> =>
  apiGet<ServiceItem>(`/services/${serviceId}`, undefined, { fallbackMessage: 'โหลดรายละเอียดบริการไม่สำเร็จ' });

/** GET /service-categories/{id}/form — คำถามของอาชีพ + ค่าธรรมเนียม */
export const getTradeForm = async (categoryId: number): Promise<ApiResult<{ form: TradeForm; category: ServiceCategory | null }>> => {
  const res = await apiGet<any>(`/service-categories/${categoryId}/form`, undefined, { fallbackMessage: 'โหลดแบบฟอร์มไม่สำเร็จ ลองใหม่นะ' });
  if (!res.success) return res;
  const form = normalizeTradeForm(res.data);
  if (!form) return { success: false, message: 'โหลดแบบฟอร์มไม่สำเร็จ ลองใหม่นะ' } as ApiResult<never>;
  return { ...res, data: { form, category: res.data?.category ?? null } };
};

/** ขอบเขตงานที่ผู้รับงานบอกไว้ */
export interface ProviderScope {
  skills: string[];
  does: string | null;
  not: string | null;
  years: number | null;
}

/** คนที่อาจได้รับงาน (ดูก่อนเรียก) */
export interface CallPerson extends ProviderScope {
  name: string;
  photo: string | null;
  rating: number;
  reviews: number;
  ready: boolean;
}

const text = (v: unknown): string | null => (typeof v === 'string' && v ? v : null);

/** null = ยังไม่ได้บอกอะไรไว้เลย หรือ server รุ่นเก่า */
export const normalizeScope = (raw: any): ProviderScope | null => {
  if (!raw || typeof raw !== 'object') return null;
  const scope: ProviderScope = {
    skills: Array.isArray(raw.skills) ? raw.skills.filter((s: unknown): s is string => typeof s === 'string') : [],
    does: text(raw.does),
    not: text(raw.not),
    years: Number(raw.years) > 0 ? Number(raw.years) : null,
  };
  return scope.skills.length > 0 || scope.does || scope.not || scope.years ? scope : null;
};

export interface CallHours {
  off_hours: boolean;
  people: CallPerson[];
  next_at: string | null;
  next_text: string | null;
  message: string | null;
}

/** GET /service-categories/{id}/hours — เวลาที่เลือกมีคนทำงานไหม + ใครอาจได้งานนี้ (ถามก่อนกดเรียก · ตอบไม่ได้ = ไม่แสดงอะไร) */
export const getCallHours = async (
  categoryId: number,
  ask: { urgency: 'now' | 'schedule'; at?: string | null; latitude?: number | null; longitude?: number | null; online?: boolean; topics?: string[] }
): Promise<CallHours | null> => {
  const params: Record<string, string | number> = { urgency: ask.urgency };
  if (ask.online) params.mode = 'online';
  // ระบุลำดับเอง ไม่พึ่งวิธีแปลงอาร์เรย์ของ client
  (ask.topics ?? []).forEach((t, i) => (params[`topics[${i}]`] = t));
  if (ask.at) params.at = ask.at;
  if (ask.latitude != null && ask.longitude != null) {
    params.latitude = ask.latitude;
    params.longitude = ask.longitude;
  }
  const res = await apiGet<any>(`/service-categories/${categoryId}/hours`, params);
  if (!res.success || !res.data) return null;
  const people: CallPerson[] = (Array.isArray(res.data.people) ? res.data.people : []).map((p: any) => ({
    name: String(p?.name ?? 'ผู้รับงาน'),
    photo: text(p?.photo),
    rating: Number(p?.rating) || 0,
    reviews: Number(p?.reviews) || 0,
    ready: p?.ready === true,
    ...(normalizeScope(p) ?? { skills: [], does: null, not: null, years: null }),
  }));
  return { people, off_hours: res.data.off_hours === true, next_at: text(res.data.next_at), next_text: text(res.data.next_text), message: text(res.data.message) };
};

// =====================================================
// การจอง
// =====================================================

/**
 * POST /bookings — เรียกบริการตามอาชีพ (body จาก buildCallBody) · มีรูป = multipart
 * คีย์เดิมต่อข้อมูลชุดเดิม → กดซ้ำหลังเน็ตหลุดได้รายการเดิม ไม่จ่ายค่าธรรมเนียมสองรอบ
 */
export const createServiceCall = async (
  body: Record<string, unknown>,
  photos: string[],
  idempotencyKey: string
): Promise<ApiResult<ServiceBooking>> => {
  const options = { fallbackMessage: 'เรียกบริการไม่สำเร็จ ลองใหม่อีกครั้งนะ', headers: { 'Idempotency-Key': idempotencyKey } };
  if (photos.length === 0) return apiPost<ServiceBooking>('/bookings', body, options);
  const form = new FormData();
  toFormEntries(body).forEach(([k, v]) => form.append(k, v));
  photos.forEach((uri, i) => form.append('photos[]', fileFromUri(uri, `photo${i + 1}`) as unknown as Blob));
  return apiUpload<ServiceBooking>('/bookings', form, options);
};

/** การจองพร้อมสรุปงานที่อ่านง่าย */
const withJob = (raw: any): ServiceBooking => ({ ...raw, job: normalizeTradeJob(raw?.job) });

export interface AgreementInput {
  price?: number | null;
  scheduled_at?: string | null;
  note?: string;
}

/** POST /bookings/{id}/agreement — ส่งสรุปราคา/เวลาให้อีกฝ่ายยืนยัน */
export const proposeBookingAgreement = (bookingId: number, input: AgreementInput): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(`/bookings/${bookingId}/agreement`, input, { fallbackMessage: 'ส่งสรุปไม่สำเร็จ ลองใหม่นะ' });

/** POST /bookings/{id}/agreement/respond */
export const respondBookingAgreement = (bookingId: number, accept: boolean, proposedAt: string | null): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(`/bookings/${bookingId}/agreement/respond`, { accept, proposed_at: proposedAt }, { fallbackMessage: 'ตอบไม่สำเร็จ ลองใหม่นะ' });

/** POST /bookings/{id}/payment — จ่ายค่างานผ่านแพลตฟอร์ม (amount = ราคาที่ลูกค้าเห็น) */
export const payBookingJob = (bookingId: number, amount: number): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(`/bookings/${bookingId}/payment`, { amount }, { fallbackMessage: 'จ่ายไม่สำเร็จ ลองใหม่นะ' });

/** POST /bookings/{id}/payment/confirm — ยืนยันว่างานเรียบร้อย จ่ายคนรับงาน */
export const confirmBookingJob = (bookingId: number): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(`/bookings/${bookingId}/payment/confirm`, {}, { fallbackMessage: 'ยืนยันไม่สำเร็จ ลองใหม่นะ' });

/** POST /bookings/{id}/payment/report — แจ้งปัญหา เงินพักต่อจนทีมงานตัดสิน */
export const reportBookingJob = (bookingId: number, type: string, description: string): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(`/bookings/${bookingId}/payment/report`, { type, description }, { fallbackMessage: 'ส่งไม่สำเร็จ ลองใหม่นะ' });

/** GET /bookings?status=&page= */
export const getMyBookings = async (
  params: { status?: string; page?: number } = {}
): Promise<ApiResult<Paginated<ServiceBooking>>> => {
  const res = await apiGet<any>('/bookings', params, { fallbackMessage: 'โหลดรายการจองไม่สำเร็จ' });
  if (!res.success) return res;
  const page = toPaginated<ServiceBooking>(res.data);
  return { ...res, data: { ...page, data: page.data.map(withJob) } };
};

/** GET /bookings/{id} */
export const getBooking = async (bookingId: number): Promise<ApiResult<ServiceBooking>> => {
  const res = await apiGet<any>(`/bookings/${bookingId}`, undefined, { fallbackMessage: 'โหลดรายละเอียดการจองไม่สำเร็จ' });
  return res.success ? { ...res, data: res.data ? withJob(res.data) : res.data } : res;
};

/** GET /bookings/{id}/live-tracking → ตำแหน่งที่ให้บริการ + ช่าง */
export const getBookingLiveTracking = async (bookingId: number): Promise<ApiResult<LiveTracking>> => {
  const res = await apiGet<any>(`/bookings/${bookingId}/live-tracking`);
  if (!res.success) return res;
  const d = res.data || {};
  return {
    ...res,
    data: {
      status: typeof d?.booking?.status === 'string' ? d.booking.status : null,
      service: toLivePoint(d.service_location),
      provider: toLivePoint(d.provider_location),
    },
  };
};

/** GET /bookings/{id}/cancellation-fee */
export const getCancellationFee = async (bookingId: number): Promise<ApiResult<CancellationFee>> => {
  const res = await apiGet<any>(`/bookings/${bookingId}/cancellation-fee`, undefined, {
    fallbackMessage: 'ตรวจค่ายกเลิกไม่สำเร็จ ลองใหม่นะ',
  });
  if (!res.success) return res;
  const d = res.data || {};
  const fee = n(d.fee);
  const pct = n(d.percentage);
  const total = n(d.total_amount);
  return {
    ...res,
    data: {
      fee: Number.isFinite(fee) ? fee : 0,
      percentage: Number.isFinite(pct) ? pct : 0,
      reason: typeof d.reason === 'string' && d.reason.trim() ? d.reason : null,
      is_late: !!d.is_late,
      total_amount: Number.isFinite(total) ? total : 0,
    },
  };
};

/** POST /bookings/{id}/cancel {reason} */
export const cancelServiceBooking = (bookingId: number, reason: string): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(`/bookings/${bookingId}/cancel`, { reason: reason.trim().slice(0, 500) }, {
    fallbackMessage: 'ยกเลิกการจองไม่สำเร็จ ลองใหม่นะ',
  });

/** POST /bookings/{id}/review {rating, review?} */
export const reviewServiceBooking = (bookingId: number, rating: number, review?: string): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(
    `/bookings/${bookingId}/review`,
    { rating: Math.min(5, Math.max(1, Math.round(rating))), ...(review?.trim() ? { review: review.trim().slice(0, 1000) } : {}) },
    { fallbackMessage: 'ส่งรีวิวไม่สำเร็จ ลองใหม่นะ' }
  );
