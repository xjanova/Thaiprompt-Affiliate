/**
 * ช่าง/ผู้ให้บริการ — /api/v1/provider/*
 *
 * - สมัคร (multipart) ผ่านด่าน eKYC: 422 KYC_REQUIRED → guardKycRequired(result, 'rider') เหมือนสมัครไรเดอร์ (ข้อความ "ก่อนเริ่มรับงาน" ใช้ได้กับช่าง)
 * - 409 ALREADY_REGISTERED · availability: 403 NOT_APPROVED · 422 HAS_ACTIVE_JOB
 * - ข้อมูลลูกค้า (เบอร์/ที่อยู่ละเอียด) มาหลังช่างกดรับงานแล้วเท่านั้น → ทุก key ฝั่งลูกค้า nullable
 * - ปุ่มในหน้างานตัดสินจาก job.actions เท่านั้น (ห้ามเดาจาก status เอง)
 */

import { normalizeTradeJob, type TradeJob } from '@/utils/serviceTrades';
import { normalizeSkillForm, normalizeSkills, skillsFormEntries, toGender, type Gender, type SkillForm, type TradeSkills, type skillsBody } from '@/utils/providerSkills';
import { normalizeWorkHours, type WorkHours, type WorkHoursBody } from '@/utils/workHours';
import { apiGet, apiPost, apiUpload, fileFromUri, type ApiResult } from './client';
import type { AgreementInput } from './serviceBookingApi';

// =====================================================
// Types
// =====================================================

export interface ProviderCategoryOption {
  id: number;
  name: string;
  slug?: string | null;
  description?: string | null;
  icon?: string | null;
  image?: string | null;
  color?: string | null;
  /** กลุ่มอาชีพ + คำค้น (server รุ่นเก่าไม่ส่ง) */
  group?: string | null;
  keywords?: string | null;
  /** ตัวเลือกความถนัด (null = server รุ่นเก่า ไม่แสดงส่วนนี้) */
  skill_form?: SkillForm | null;
}

export interface ProviderAreaOption {
  id: number;
  name: string;
  province?: string | null;
  district?: string | null;
}

export interface ProviderRegistrationOptions {
  categories: ProviderCategoryOption[];
  areas: ProviderAreaOption[];
  banks: string[];
}

export type ProviderAccountStatus = 'none' | 'pending' | 'approved' | 'rejected';
export type ProviderAvailability = 'available' | 'busy' | 'offline';

export interface ProviderProfile {
  id: number;
  display_name: string;
  description: string | null;
  phone: string | null;
  gender: Gender | null;
  profile_photo_url: string | null;
  verification_status: string | null;
  is_active: boolean;
  status: ProviderAvailability;
  rating: number;
  total_reviews: number;
  total_bookings: number;
  acceptance_rate: number;
  auto_accept: boolean;
  service_all_areas: boolean;
  max_distance_km: number | null;
  working_hours_start: string | null;
  working_hours_end: string | null;
  /** null = server รุ่นเก่า (ใช้เวลาเดียวทุกวัน) */
  work_hours: WorkHours | null;
  is_rider: boolean;
  categories: Array<{ id: number; name: string; icon?: string | null; color?: string | null; skills: TradeSkills }>;
  areas: Array<{ id: number; name: string; province?: string | null }>;
  bank: { name: string | null; account_name: string | null; account_masked: string | null } | null;
  rejection_reason?: string | null;
}

export interface ProviderMe {
  status: ProviderAccountStatus;
  provider: ProviderProfile | null;
  stats: { new: number; active: number; today_earnings: number };
}

export interface ProviderJobActions {
  can_accept: boolean;
  can_reject: boolean;
  can_start_journey: boolean;
  can_start_service: boolean;
  can_complete: boolean;
}

export interface ProviderJob {
  id: number;
  booking_number: string;
  status: string;
  status_text: string | null;
  scheduled_at: string | null;
  response_deadline: string | null;
  duration_minutes: number | null;
  distance_km: number | null;
  total_amount: number;
  provider_earnings: number;
  payment_status: string | null;
  service: { id: number; name: string; category: { name: string; icon?: string | null; color?: string | null } | null } | null;
  location: {
    latitude: number | null;
    longitude: number | null;
    address: string | null;
    building_name: string | null;
    floor_number: string | null;
    room_number: string | null;
    landmark: string | null;
  } | null;
  actions: ProviderJobActions;
  /** สรุปงานตามอาชีพ (null = งานรุ่นเก่าที่จ่ายผ่านระบบ) */
  job: TradeJob | null;
  // ---- รายละเอียด (GET /provider/bookings/{id}) ----
  customer_notes?: string | null;
  provider_notes?: string | null;
  items?: Array<{ name: string; quantity: number; price: number }>;
  customer?: { name: string | null; phone: string | null } | null;
  rating?: number | null;
  review?: string | null;
}

export interface ProviderJobList {
  items: ProviderJob[];
  meta: { current_page: number; last_page: number; total: number };
  counts: { new: number; active: number };
}

export interface ProviderEarnings {
  days: number;
  total: number;
  jobs: number;
  today: number;
  /** ค่างานที่จบแล้วแต่ยังพักไว้ในระบบ (ก่อนหัก GP) */
  held: number;
  lifetime: number;
  daily: Array<{ date: string; total: number; jobs: number }>;
  recent: Array<{ id: number; booking_number: string; service_name: string | null; completed_at: string | null; earnings: number }>;
}

/** รูปที่เลือก/ถ่าย */
export interface PickedImage {
  uri: string;
}

export interface ProviderRegisterInput {
  display_name: string;
  description?: string;
  phone: string;
  id_card_number: string;
  id_card_photo: PickedImage;
  profile_photo?: PickedImage | null;
  categories: number[];
  gender?: Gender | null;
  skills?: ReturnType<typeof skillsBody>;
  service_areas: number[];
  service_all_areas: boolean;
  max_distance_km?: number | null;
  bank_name: string;
  bank_account_number: string;
  bank_account_name: string;
  working_hours_start?: string;
  working_hours_end?: string;
  /** วันและเวลาทำงาน (ส่งแทน working_hours_*) */
  work_schedule?: WorkHoursBody;
  auto_accept: boolean;
}

export interface ProviderProfileInput {
  display_name?: string;
  description?: string;
  phone?: string;
  profile_photo?: PickedImage | null;
  categories?: number[];
  gender?: Gender | null;
  skills?: ReturnType<typeof skillsBody>;
  service_areas?: number[];
  service_all_areas?: boolean;
  max_distance_km?: number | null;
  working_hours_start?: string;
  working_hours_end?: string;
  /** วันและเวลาทำงาน (ส่งแทน working_hours_*) */
  work_schedule?: WorkHoursBody;
  auto_accept?: boolean;
  bank_name?: string;
  bank_account_number?: string;
  bank_account_name?: string;
}

// =====================================================
// แปลงข้อมูลแบบ defensive
// =====================================================

const num = (v: unknown, fallback = 0): number => {
  const x = typeof v === 'number' ? v : Number(v);
  return Number.isFinite(x) ? x : fallback;
};
const numOrNull = (v: unknown): number | null => {
  if (v === null || v === undefined || v === '') return null;
  const x = typeof v === 'number' ? v : Number(v);
  return Number.isFinite(x) ? x : null;
};
const str = (v: unknown): string | null => (typeof v === 'string' && v.trim() ? v : null);
const bool = (v: unknown): boolean => v === true || v === 1 || v === '1' || v === 'true';

export const normalizeProviderJob = (raw: any): ProviderJob => {
  const a = raw?.actions || {};
  const loc = raw?.location;
  const svc = raw?.service;
  return {
    id: num(raw?.id),
    booking_number: String(raw?.booking_number ?? ''),
    status: String(raw?.status ?? ''),
    status_text: str(raw?.status_text),
    scheduled_at: str(raw?.scheduled_at),
    response_deadline: str(raw?.response_deadline),
    duration_minutes: numOrNull(raw?.duration_minutes),
    distance_km: numOrNull(raw?.distance_km),
    total_amount: num(raw?.total_amount),
    provider_earnings: num(raw?.provider_earnings),
    payment_status: str(raw?.payment_status),
    service: svc
      ? {
          id: num(svc.id),
          name: String(svc.name ?? 'บริการ'),
          category: svc.category ? { name: String(svc.category.name ?? ''), icon: str(svc.category.icon), color: str(svc.category.color) } : null,
        }
      : null,
    location: loc
      ? {
          latitude: numOrNull(loc.latitude),
          longitude: numOrNull(loc.longitude),
          address: str(loc.address),
          building_name: str(loc.building_name),
          floor_number: loc.floor_number != null ? String(loc.floor_number) : null,
          room_number: loc.room_number != null ? String(loc.room_number) : null,
          landmark: str(loc.landmark),
        }
      : null,
    actions: {
      can_accept: bool(a.can_accept),
      can_reject: bool(a.can_reject),
      can_start_journey: bool(a.can_start_journey),
      can_start_service: bool(a.can_start_service),
      can_complete: bool(a.can_complete),
    },
    job: normalizeTradeJob(raw?.job),
    customer_notes: str(raw?.customer_notes),
    provider_notes: str(raw?.provider_notes),
    items: Array.isArray(raw?.items)
      ? raw.items.map((i: any) => ({ name: String(i?.name ?? i?.item_name ?? ''), quantity: num(i?.quantity, 1), price: num(i?.price ?? i?.total_price) }))
      : undefined,
    customer: raw?.customer ? { name: str(raw.customer.name), phone: str(raw.customer.phone) } : null,
    rating: numOrNull(raw?.rating),
    review: str(raw?.review),
  };
};

const normalizeMe = (raw: any): ProviderMe => {
  const p = raw?.provider;
  const statusRaw = String(raw?.status ?? (p ? 'pending' : 'none'));
  const status: ProviderAccountStatus = (['none', 'pending', 'approved', 'rejected'] as const).includes(statusRaw as never)
    ? (statusRaw as ProviderAccountStatus)
    : 'pending';
  return {
    status,
    provider: p
      ? {
          id: num(p.id),
          display_name: String(p.display_name ?? ''),
          description: str(p.description),
          phone: str(p.phone),
          gender: toGender(p.gender),
          profile_photo_url: str(p.profile_photo_url),
          verification_status: str(p.verification_status),
          is_active: bool(p.is_active),
          status: (['available', 'busy', 'offline'] as const).includes(p.status) ? p.status : 'offline',
          rating: num(p.rating),
          total_reviews: num(p.total_reviews),
          total_bookings: num(p.total_bookings),
          acceptance_rate: num(p.acceptance_rate),
          auto_accept: bool(p.auto_accept),
          service_all_areas: bool(p.service_all_areas),
          max_distance_km: numOrNull(p.max_distance_km),
          working_hours_start: str(p.working_hours_start),
          working_hours_end: str(p.working_hours_end),
          work_hours: normalizeWorkHours(p.work_hours),
          is_rider: bool(p.is_rider),
          categories: Array.isArray(p.categories) ? p.categories.map((c: any) => ({ id: num(c.id), name: String(c.name ?? ''), icon: str(c.icon), color: str(c.color), skills: normalizeSkills(c.skills) })) : [],
          areas: Array.isArray(p.areas) ? p.areas.map((x: any) => ({ id: num(x.id), name: String(x.name ?? ''), province: str(x.province) })) : [],
          bank: p.bank ? { name: str(p.bank.name), account_name: str(p.bank.account_name), account_masked: str(p.bank.account_masked) } : null,
          rejection_reason: str(p.rejection_reason ?? raw?.rejection_reason),
        }
      : null,
    stats: { new: num(raw?.stats?.new), active: num(raw?.stats?.active), today_earnings: num(raw?.stats?.today_earnings) },
  };
};

/** HH:mm (ตัดวินาทีจาก "08:00:00") */
export const toHHmm = (value: string | null | undefined): string => {
  const m = /^(\d{1,2}):(\d{2})/.exec(String(value || ''));
  return m ? `${m[1].padStart(2, '0')}:${m[2]}` : '';
};

// =====================================================
// บัญชีช่าง
// =====================================================

/** GET /provider/registration-options */
export const getProviderRegistrationOptions = async (): Promise<ApiResult<ProviderRegistrationOptions>> => {
  const res = await apiGet<any>('/provider/registration-options', undefined, { fallbackMessage: 'โหลดข้อมูลสมัครไม่สำเร็จ ลองใหม่นะ' });
  if (!res.success) return res;
  const d = res.data || {};
  return {
    ...res,
    data: {
      categories: Array.isArray(d.categories) ? d.categories.filter((c: any) => c && c.id).map((c: any) => ({ ...c, skill_form: normalizeSkillForm(c.skill_form) })) : [],
      areas: Array.isArray(d.areas) ? d.areas.filter((a: any) => a && a.id) : [],
      banks: Array.isArray(d.banks) ? d.banks.filter((b: unknown) => typeof b === 'string' && b.trim()) : [],
    },
  };
};

/** GET /provider/me */
export const getProviderMe = async (): Promise<ApiResult<ProviderMe>> => {
  const res = await apiGet<any>('/provider/me', undefined, { fallbackMessage: 'โหลดข้อมูลช่างไม่สำเร็จ ลองใหม่นะ' });
  return res.success ? { ...res, data: normalizeMe(res.data) } : res;
};

const appendCommon = (form: FormData, input: ProviderProfileInput) => {
  if (input.display_name !== undefined) form.append('display_name', input.display_name.trim());
  if (input.description !== undefined) form.append('description', input.description.trim());
  if (input.phone !== undefined) form.append('phone', input.phone.replace(/\D/g, ''));
  if (input.profile_photo?.uri) form.append('profile_photo', fileFromUri(input.profile_photo.uri, 'profile') as unknown as Blob);
  if (input.categories) input.categories.forEach((id) => form.append('categories[]', String(id)));
  if (input.skills) skillsFormEntries(input.skills).forEach(([k, v]) => form.append(k, v));
  // '' = ไม่ระบุ (server แปลงเป็น null)
  if (input.gender !== undefined) form.append('gender', input.gender ?? '');
  if (input.service_all_areas !== undefined) form.append('service_all_areas', input.service_all_areas ? '1' : '0');
  if (input.service_areas && !input.service_all_areas) {
    // รายการว่าง: ส่ง service_areas='' (server แปลงเป็น null → ล้างพื้นที่) ไม่งั้น multipart ไม่ส่ง key เลย = ไม่บันทึก
    if (input.service_areas.length === 0) form.append('service_areas', '');
    else input.service_areas.forEach((id) => form.append('service_areas[]', String(id)));
  }
  if (input.max_distance_km !== undefined && input.max_distance_km !== null) form.append('max_distance_km', String(input.max_distance_km));
  if (input.working_hours_start) form.append('working_hours_start', input.working_hours_start);
  if (input.working_hours_end) form.append('working_hours_end', input.working_hours_end);
  // multipart ส่งทั้งก้อนเป็น JSON (server อ่านได้ทั้งสองแบบ)
  if (input.work_schedule) form.append('work_schedule', JSON.stringify(input.work_schedule));
  if (input.auto_accept !== undefined) form.append('auto_accept', input.auto_accept ? '1' : '0');
  if (input.bank_name) form.append('bank_name', input.bank_name);
  if (input.bank_account_number) form.append('bank_account_number', input.bank_account_number.replace(/\D/g, ''));
  if (input.bank_account_name) form.append('bank_account_name', input.bank_account_name.trim());
};

/** POST /provider/register (multipart) */
export const registerProvider = (input: ProviderRegisterInput): Promise<ApiResult<any>> => {
  const form = new FormData();
  appendCommon(form, input);
  form.append('id_card_number', input.id_card_number.replace(/\D/g, ''));
  form.append('id_card_photo', fileFromUri(input.id_card_photo.uri, 'id_card') as unknown as Blob);
  form.append('accept_terms', '1');
  return apiUpload<any>('/provider/register', form, { fallbackMessage: 'ส่งใบสมัครไม่สำเร็จ ลองใหม่อีกครั้งนะ' });
};

/** POST /provider/profile — มีรูป = multipart, ไม่มีรูป = JSON */
export const updateProviderProfile = (input: ProviderProfileInput): Promise<ApiResult<any>> => {
  if (input.profile_photo?.uri) {
    const form = new FormData();
    appendCommon(form, input);
    return apiUpload<any>('/provider/profile', form, { fallbackMessage: 'บันทึกข้อมูลไม่สำเร็จ ลองใหม่นะ' });
  }
  const body: Record<string, unknown> = { ...input };
  delete body.profile_photo;
  if (typeof body.phone === 'string') body.phone = (body.phone as string).replace(/\D/g, '');
  if (typeof body.bank_account_number === 'string') body.bank_account_number = (body.bank_account_number as string).replace(/\D/g, '');
  if (body.service_all_areas) delete body.service_areas;
  return apiPost<any>('/provider/profile', body, { fallbackMessage: 'บันทึกข้อมูลไม่สำเร็จ ลองใหม่นะ' });
};

/** POST /provider/availability {online, latitude?, longitude?} */
export const setProviderAvailability = (
  online: boolean,
  coords?: { latitude: number; longitude: number } | null
): Promise<ApiResult<any>> =>
  apiPost<any>('/provider/availability', { online, ...(coords || {}) }, { fallbackMessage: 'เปลี่ยนสถานะไม่สำเร็จ ลองใหม่นะ' });

/** POST /provider/location */
export const sendProviderLocation = (coords: { latitude: number; longitude: number }): Promise<ApiResult<any>> =>
  apiPost<any>('/provider/location', coords);

// =====================================================
// งาน
// =====================================================

/** GET /provider/bookings?tab=&page= */
export const getProviderJobs = async (tab: 'new' | 'active' | 'history', page: number = 1): Promise<ApiResult<ProviderJobList>> => {
  const res = await apiGet<any>('/provider/bookings', { tab, page }, { fallbackMessage: 'โหลดรายการงานไม่สำเร็จ' });
  if (!res.success) return res;
  const d = res.data || {};
  const rawItems = Array.isArray(d.items) ? d.items : Array.isArray(d) ? d : [];
  const meta = (d.meta || res.meta?.meta || {}) as any;
  const counts = (d.counts || res.meta?.counts || {}) as any;
  return {
    ...res,
    data: {
      items: rawItems.map(normalizeProviderJob),
      meta: { current_page: num(meta.current_page, 1), last_page: num(meta.last_page, 1), total: num(meta.total, rawItems.length) },
      counts: { new: num(counts.new), active: num(counts.active) },
    },
  };
};

/** GET /provider/bookings/{id} */
export const getProviderJob = async (id: number): Promise<ApiResult<ProviderJob>> => {
  const res = await apiGet<any>(`/provider/bookings/${id}`, undefined, { fallbackMessage: 'โหลดรายละเอียดงานไม่สำเร็จ' });
  return res.success ? { ...res, data: normalizeProviderJob(res.data?.job ?? res.data) } : res;
};

/** POST /provider/bookings/{id}/accept */
export const acceptProviderJob = (id: number, notes?: string): Promise<ApiResult<any>> =>
  apiPost<any>(`/provider/bookings/${id}/accept`, notes?.trim() ? { notes: notes.trim() } : {}, { fallbackMessage: 'รับงานไม่สำเร็จ ลองใหม่นะ' });

/** POST /provider/bookings/{id}/reject {reason} */
export const rejectProviderJob = (id: number, reason: string): Promise<ApiResult<any>> =>
  apiPost<any>(`/provider/bookings/${id}/reject`, { reason: reason.trim().slice(0, 500) }, { fallbackMessage: 'ปฏิเสธงานไม่สำเร็จ ลองใหม่นะ' });

/** POST /provider/bookings/{id}/withdraw {reason} — คืนงานที่รับไว้ ระบบหาคนใหม่ให้ลูกค้า */
export const withdrawProviderJob = (id: number, reason: string): Promise<ApiResult<any>> =>
  apiPost<any>(`/provider/bookings/${id}/withdraw`, { reason: reason.trim().slice(0, 500) }, { fallbackMessage: 'คืนงานไม่สำเร็จ ลองใหม่นะ' });

/** POST /provider/bookings/{id}/agreement */
export const proposeProviderAgreement = (id: number, input: AgreementInput): Promise<ApiResult<any>> =>
  apiPost<any>(`/provider/bookings/${id}/agreement`, input, { fallbackMessage: 'ส่งสรุปไม่สำเร็จ ลองใหม่นะ' });

/** POST /provider/bookings/{id}/agreement/respond */
export const respondProviderAgreement = (id: number, accept: boolean, proposedAt: string | null): Promise<ApiResult<any>> =>
  apiPost<any>(`/provider/bookings/${id}/agreement/respond`, { accept, proposed_at: proposedAt }, { fallbackMessage: 'ตอบไม่สำเร็จ ลองใหม่นะ' });

/** POST /provider/bookings/{id}/payment/return — คืนค่างานที่พักไว้ให้ลูกค้าเต็มจำนวน */
export const returnJobPayment = (id: number): Promise<ApiResult<any>> =>
  apiPost<any>(`/provider/bookings/${id}/payment/return`, {}, { fallbackMessage: 'คืนเงินไม่สำเร็จ ลองใหม่นะ' });

export type ProviderJobStep = 'start-journey' | 'start-service' | 'complete';

/** POST /provider/bookings/{id}/start-journey | start-service | complete */
export const advanceProviderJob = async (id: number, step: ProviderJobStep): Promise<ApiResult<ProviderJob | null>> => {
  const res = await apiPost<any>(`/provider/bookings/${id}/${step}`, {}, { fallbackMessage: 'อัปเดตสถานะงานไม่สำเร็จ ลองใหม่นะ' });
  if (!res.success) return res;
  return { ...res, data: res.data && typeof res.data === 'object' && res.data.id ? normalizeProviderJob(res.data) : null };
};

/** GET /provider/earnings?days= */
export const getProviderEarnings = async (days: number = 30): Promise<ApiResult<ProviderEarnings>> => {
  const res = await apiGet<any>('/provider/earnings', { days }, { fallbackMessage: 'โหลดรายได้ไม่สำเร็จ' });
  if (!res.success) return res;
  const d = res.data || {};
  return {
    ...res,
    data: {
      days: num(d.days, days),
      total: num(d.total),
      jobs: num(d.jobs),
      today: num(d.today),
      held: num(d.held),
      lifetime: num(d.lifetime),
      daily: Array.isArray(d.daily) ? d.daily.map((x: any) => ({ date: String(x?.date ?? ''), total: num(x?.total), jobs: num(x?.jobs) })) : [],
      recent: Array.isArray(d.recent)
        ? d.recent.map((x: any) => ({
            id: num(x?.id),
            booking_number: String(x?.booking_number ?? ''),
            service_name: str(x?.service_name),
            completed_at: str(x?.completed_at),
            earnings: num(x?.earnings),
          }))
        : [],
    },
  };
};
