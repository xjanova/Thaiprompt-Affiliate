/**
 * ไลฟ์สดขายของ (ฝั่งผู้ขาย) — SellerLiveApiController · routes/api_v1/live.php (prefix /seller/live)
 *
 * ผู้ขายเริ่มไลฟ์จากแอปเท่านั้น (หน้าเว็บหลังร้านแค่เตรียมไลฟ์/ดูรายงาน)
 *
 * - GET    /seller/live                          → { enabled, allowed, max_duration_minutes, sessions[], restream }
 * - POST   /seller/live                          → สร้างไลฟ์ (สถานะ scheduled) พร้อมสินค้า — สินค้าตัวไหนไม่ผ่าน = ไม่สร้างเลย
 * - GET    /seller/live/{id}?after=               → หน้าควบคุม (ถามซ้ำทุก ~3 วินาที = สัญญาณชีพของผู้ไลฟ์ด้วย)
 * - PUT    /seller/live/{id}                     → แก้รายละเอียด (จบแล้วแก้ไม่ได้ · เตรียมช่องส่งภาพแล้วเปลี่ยนโหมดไม่ได้)
 * - POST   /seller/live/{id}/products            → เพิ่ม/แก้สินค้า (ราคาไลฟ์ต้องถูกกว่าราคาปกติ)
 * - DELETE /seller/live/{id}/products/{pid}      → นำสินค้าออก
 * - POST   /seller/live/{id}/pin                 → ปักหมุด (product_id ว่าง = เลิกปัก)
 * - POST   /seller/live/{id}/prepare             → ⚠️ ข้อมูลลับสำหรับส่งภาพ (RTMPS URL + คีย์ / ลิงก์หน้าส่งภาพ WebRTC อายุ 30 นาที)
 * - POST   /seller/live/{id}/start               → เปิดให้คนดูเห็น (+ ส่งต่อปลายทางที่เลือก เฉพาะโหมด RTMPS)
 * - POST   /seller/live/{id}/end                 → จบไลฟ์ (ยังไม่เริ่ม = ยกเลิก)
 * - POST   /seller/live/{id}/comments/{cid}/hide · POST /seller/live/{id}/bans · DELETE /seller/live/bans/{uid}
 * - GET    /seller/live/restream                 → ค่าบริการส่งต่อ + ปลายทางที่บันทึกไว้ (คีย์แสดงแค่ 4 ตัวท้าย)
 * - POST/PUT/DELETE /seller/live/restream/destinations[/{id}] · POST /seller/live/restream/pass
 * - POST   /seller/live/{id}/outputs · POST /seller/live/{id}/outputs/{oid}/stop  → ส่งต่อเพิ่ม/หยุดระหว่างไลฟ์
 *
 * ⚠️ ความลับ: stream key / whip URL / broadcast_url
 *    ห้าม log · ห้ามเก็บลงเครื่อง (AsyncStorage/SecureStore/ไฟล์) · ห้ามใส่ใน route param — เก็บใน state ของหน้าจอเท่านั้น
 *
 * ด่านผู้ขาย (SellerPanelGate) ตอบ 403 NOT_A_SELLER / STORE_PENDING / SELLER_KYC_REQUIRED / STORE_SUSPENDED / PACKAGE_REQUIRED
 * → หน้าจอแสดงด้วย <SellerGateNotice> · ทุกฟังก์ชันคืน ApiResult (ไม่ throw) ข้อความภาษาไทยเสมอ
 */

import { apiDelete, apiGet, apiPost, apiPut, isThaiText, num, type ApiFailure, type ApiResult } from './client';
import {
  normalizeLiveCard,
  normalizeLiveComment,
  type LiveCard,
  type LiveComment,
  type LivePlayback,
  type LiveProduct,
} from './liveApi';

// =====================================================
// ค่าคงที่ (ตรงกับ server)
// =====================================================

/** ชื่อไลฟ์ยาวสุด (SellerLiveApiController::sessionRules) */
export const LIVE_TITLE_MAX = 150;
/** รายละเอียดยาวสุด */
export const LIVE_DESCRIPTION_MAX = 1000;
/** สินค้าในไลฟ์สูงสุด (LiveSessionService::MAX_PRODUCTS) */
export const LIVE_MAX_PRODUCTS = 50;
/** ตั้งเวลาไลฟ์ล่วงหน้าได้ไม่เกินกี่วัน */
export const LIVE_SCHEDULE_MAX_DAYS = 60;
/** ลิงก์หน้าส่งภาพ (broadcast_url) หมดอายุใน 30 นาที */
export const BROADCAST_URL_TTL_MS = 30 * 60 * 1000;
/** หน้าควบคุมถามซ้ำทุก 3 วินาทีระหว่างไลฟ์ (server throttle 60 ครั้ง/นาที) */
export const SELLER_LIVE_POLL_MS = 3000;
/** ไลฟ์ยังไม่เริ่ม — ถามห่างขึ้น (แค่รอดูว่ามีเครื่องอื่นกดเริ่มไหม) */
export const SELLER_LIVE_IDLE_POLL_MS = 10000;
/** จำกัดต่อคนสูงสุด */
export const LIVE_PER_BUYER_MAX = 999;
/** จำนวนราคาไลฟ์สูงสุด */
export const LIVE_QUOTA_MAX = 1_000_000;

// =====================================================
// ชนิดข้อมูล
// =====================================================

export type LiveIngestMode = 'rtmps' | 'whip';
export type RestreamBillingMode = 'free' | 'per_minute' | 'pass';
export type RestreamPlatform = 'facebook' | 'youtube' | 'tiktok' | 'custom';

export const RESTREAM_PLATFORMS: RestreamPlatform[] = ['facebook', 'youtube', 'tiktok', 'custom'];

/** ค่าบริการส่งต่อของร้าน (LiveRestreamService::billingInfo) */
export interface RestreamBilling {
  enabled: boolean;
  mode: RestreamBillingMode;
  rate_per_minute: number;
  block_minutes: number;
  pass_price: number;
  pass_days: number;
  pass_expires_at: string | null;
  has_pass: boolean;
  max_targets: number;
  wallet_balance: number;
}

export interface SellerLiveList {
  /** แอดมินเปิดระบบไลฟ์แล้วหรือยัง */
  enabled: boolean;
  /** ร้านนี้ได้รับสิทธิ์ไลฟ์หรือไม่ (โหมดเฉพาะร้านที่ได้รับเชิญ) */
  allowed: boolean;
  max_duration_minutes: number;
  /** กำลังไลฟ์ → ตั้งเวลาไว้ → จบแล้ว (server เรียงให้) */
  sessions: LiveCard[];
  restream: RestreamBilling;
}

/** สินค้าในไลฟ์ฝั่งผู้ขาย — live_price = ราคาที่ร้านตั้งเสมอ + ธงว่าตอนนี้มีผลกับลูกค้าหรือไม่ */
export interface SellerLiveProduct extends LiveProduct {
  live_price_active: boolean;
}

export type LiveOutputStatus = 'pending' | 'active' | 'stopped' | 'failed' | string;

/** การส่งต่อไปแพลตฟอร์มอื่นของไลฟ์นี้ (LivePresenter::output) */
export interface LiveOutput {
  id: number;
  destination_id: number | null;
  platform: string;
  label: string;
  status: LiveOutputStatus;
  stop_reason: string | null;
  error: string | null;
  billing_mode: string;
  rate_per_minute: number;
  billed_minutes: number;
  fee_amount: number;
  started_at: string | null;
  stopped_at: string | null;
}

/** รายงานของไลฟ์ (LivePresenter::report) */
export interface LiveReport {
  orders_count: number;
  sales_amount: number;
  paid_sales_amount: number;
  units_sold: number;
  buyers_count: number;
  total_viewers: number;
  peak_viewers: number;
  likes_count: number;
  comments_count: number;
  /** ผู้ซื้อ ÷ คนดูทั้งหมด (%) */
  conversion_rate: number;
  duration_minutes: number;
  restream_fee: number;
}

/** ข้อมูลหน้าควบคุมไลฟ์ (LivePresenter::forSeller) — ไม่มีคีย์ส่งภาพ */
export interface SellerLiveSession extends LiveCard {
  ingest_mode: LiveIngestMode;
  /** เตรียมช่องส่งภาพกับผู้ให้บริการวิดีโอแล้ว (เปลี่ยนโหมดไม่ได้แล้ว) */
  is_prepared: boolean;
  supports_restream: boolean;
  pinned_product_id: number | null;
  ended_reason: string | null;
  playback: LivePlayback;
  products: SellerLiveProduct[];
  outputs: LiveOutput[];
  report: LiveReport;
}

export interface SellerLiveControl {
  session: SellerLiveSession;
  /** คอมเมนต์ใหม่กว่า after (after = 0 → 50 รายการล่าสุด เรียงเก่า → ใหม่) */
  comments: LiveComment[];
}

/**
 * ⚠️ ข้อมูลลับสำหรับส่งภาพ — เก็บใน state ของหน้าจอเท่านั้น ห้าม log/ห้ามเก็บลงเครื่อง
 */
export interface LiveIngest {
  mode: LiveIngestMode;
  rtmps_url: string | null;
  stream_key: string | null;
  whip_url: string | null;
}

export interface LivePrepared {
  session: SellerLiveSession;
  ingest: LiveIngest;
  /** หน้าส่งภาพจากกล้องใน WebView (โหมด whip เท่านั้น) — ลิงก์มีลายเซ็น หมดอายุใน 30 นาที ⚠️ ความลับ */
  broadcast_url: string | null;
}

export interface RestreamDestination {
  id: number;
  platform: RestreamPlatform;
  label: string;
  rtmp_url: string;
  /** server ส่งแค่ 4 ตัวท้าย (••••abcd) — คีย์จริงไม่กลับมาที่แอป */
  stream_key_masked: string;
  is_active: boolean;
}

export interface SellerRestreamInfo {
  billing: RestreamBilling;
  /** URL เซิร์ฟเวอร์เริ่มต้นของแต่ละแพลตฟอร์ม (TikTok/อื่นๆ ว่าง = ร้านต้องวางเอง) */
  platform_default_urls: Record<RestreamPlatform, string>;
  destinations: RestreamDestination[];
}

/** สินค้าที่จะใส่ในไลฟ์ (null = ไม่ตั้ง / ไม่จำกัด) */
export interface SellerLiveProductInput {
  product_id: number;
  live_price?: number | null;
  quota?: number | null;
  per_buyer_limit?: number | null;
  sort_order?: number;
}

/** ข้อมูลสร้าง/แก้ไลฟ์ — แก้: ส่งเฉพาะช่องที่เปลี่ยน */
export interface SellerLiveInput {
  title?: string;
  description?: string | null;
  /** เวลานัดไลฟ์ (ISO มี offset) · null = ไม่ตั้งเวลา */
  scheduled_at?: string | null;
  ingest_mode?: LiveIngestMode;
  comments_enabled?: boolean;
  /** ตอนสร้างเท่านั้น */
  products?: SellerLiveProductInput[];
}

export interface RestreamDestinationInput {
  platform?: RestreamPlatform;
  label?: string;
  rtmp_url?: string;
  /** ⚠️ ความลับ — ว่างตอนแก้ = ใช้คีย์เดิม */
  stream_key?: string;
  is_active?: boolean;
}

// =====================================================
// ข้อความผิดพลาดของระบบไลฟ์ (LiveException)
// =====================================================

/**
 * ข้อความสำรองตาม code — ปกติใช้ข้อความไทยจาก server
 * แต่ 5xx (LIVE_NOT_CONFIGURED 503 / LIVE_PROVIDER_ERROR 502) client กลางไม่เชื่อข้อความ server → ใช้ตารางนี้แทนข้อความกลาง
 */
export const LIVE_ERROR_MESSAGES: Record<string, string> = {
  LIVE_DISABLED: 'ระบบไลฟ์สดยังไม่เปิดให้ใช้งาน',
  LIVE_NOT_ALLOWED: 'ร้านของคุณยังไม่ได้รับสิทธิ์ไลฟ์สด กรุณาติดต่อทีมงาน',
  LIVE_NOT_CONFIGURED: 'ระบบไลฟ์ยังไม่พร้อมใช้งาน กรุณาติดต่อทีมงาน',
  LIVE_NOT_FOUND: 'ไม่พบไลฟ์นี้',
  LIVE_INVALID_STATE: 'สถานะไลฟ์เปลี่ยนไปแล้ว รีเฟรชแล้วลองใหม่นะ',
  LIVE_ALREADY_RUNNING: 'ร้านของคุณมีไลฟ์ที่กำลังออกอากาศอยู่ กรุณาจบไลฟ์นั้นก่อน',
  LIVE_PROVIDER_ERROR: 'เชื่อมต่อระบบวิดีโอไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  PRODUCT_NOT_ALLOWED: 'สินค้านี้ใส่ในไลฟ์ไม่ได้',
  RESTREAM_DISABLED: 'ยังไม่เปิดให้ส่งต่อไลฟ์ไปแพลตฟอร์มอื่น',
  RESTREAM_NOT_SUPPORTED: 'ไลฟ์จากกล้องมือถือ (WebRTC) ส่งต่อไปแพลตฟอร์มอื่นไม่ได้',
  RESTREAM_LIMIT: 'ส่งต่อเกินจำนวนปลายทางที่กำหนด',
  RESTREAM_PASS_REQUIRED: 'ต้องมีแพ็กส่งต่อไลฟ์ที่ยังไม่หมดอายุก่อน',
  INSUFFICIENT_BALANCE: 'ยอดเงินในกระเป๋าไม่พอ',
};

const fixLiveFailure = (res: ApiFailure): ApiFailure => {
  const mapped = LIVE_ERROR_MESSAGES[res.code];
  if (mapped && (res.status >= 500 || !isThaiText(res.message))) {
    return { ...res, message: mapped };
  }
  return res;
};

// =====================================================
// แปลงข้อมูล (กันคีย์หาย/เป็นสตริง)
// =====================================================

const str = (v: unknown): string | null => (typeof v === 'string' && v !== '' ? v : null);
const numOrNull = (v: unknown): number | null => {
  if (v === null || v === undefined || v === '') return null;
  const n = Number(v);
  return Number.isFinite(n) ? n : null;
};
const arr = (v: unknown): any[] => (Array.isArray(v) ? v : []);

const BILLING_MODES: RestreamBillingMode[] = ['free', 'per_minute', 'pass'];

const DEFAULT_PLATFORM_URLS: Record<RestreamPlatform, string> = {
  facebook: 'rtmps://live-api-s.facebook.com:443/rtmp/',
  youtube: 'rtmp://a.rtmp.youtube.com/live2',
  tiktok: '',
  custom: '',
};

const normalizeBilling = (raw: any): RestreamBilling => ({
  enabled: raw?.enabled === true,
  mode: BILLING_MODES.includes(raw?.mode) ? raw.mode : 'free',
  rate_per_minute: num(raw?.rate_per_minute),
  block_minutes: num(raw?.block_minutes, 10),
  pass_price: num(raw?.pass_price),
  pass_days: num(raw?.pass_days, 30),
  pass_expires_at: str(raw?.pass_expires_at),
  has_pass: raw?.has_pass === true,
  max_targets: Math.max(1, num(raw?.max_targets, 1)),
  wallet_balance: num(raw?.wallet_balance),
});

const normalizeSellerProduct = (raw: any): SellerLiveProduct => ({
  id: num(raw?.id),
  listing_id: numOrNull(raw?.listing_id),
  name: typeof raw?.name === 'string' && raw.name ? raw.name : 'สินค้า',
  image: str(raw?.image),
  price: num(raw?.price),
  live_price: numOrNull(raw?.live_price),
  upcoming_live_price: numOrNull(raw?.upcoming_live_price),
  discount_percent: numOrNull(raw?.discount_percent),
  quota: numOrNull(raw?.quota),
  quota_remaining: numOrNull(raw?.quota_remaining),
  sold_qty: num(raw?.sold_qty),
  per_buyer_limit: numOrNull(raw?.per_buyer_limit),
  stock: numOrNull(raw?.stock),
  is_buyable: raw?.is_buyable === true,
  is_pinned: raw?.is_pinned === true,
  live_price_active: raw?.live_price_active === true,
});

const normalizeOutput = (raw: any): LiveOutput => ({
  id: num(raw?.id),
  destination_id: numOrNull(raw?.destination_id),
  platform: typeof raw?.platform === 'string' ? raw.platform : 'custom',
  label: typeof raw?.label === 'string' && raw.label ? raw.label : 'ปลายทาง',
  status: typeof raw?.status === 'string' ? raw.status : 'pending',
  stop_reason: str(raw?.stop_reason),
  error: str(raw?.error),
  billing_mode: typeof raw?.billing_mode === 'string' ? raw.billing_mode : 'free',
  rate_per_minute: num(raw?.rate_per_minute),
  billed_minutes: num(raw?.billed_minutes),
  fee_amount: num(raw?.fee_amount),
  started_at: str(raw?.started_at),
  stopped_at: str(raw?.stopped_at),
});

const normalizeReport = (raw: any): LiveReport => ({
  orders_count: num(raw?.orders_count),
  sales_amount: num(raw?.sales_amount),
  paid_sales_amount: num(raw?.paid_sales_amount),
  units_sold: num(raw?.units_sold),
  buyers_count: num(raw?.buyers_count),
  total_viewers: num(raw?.total_viewers),
  peak_viewers: num(raw?.peak_viewers),
  likes_count: num(raw?.likes_count),
  comments_count: num(raw?.comments_count),
  conversion_rate: num(raw?.conversion_rate),
  duration_minutes: num(raw?.duration_minutes),
  restream_fee: num(raw?.restream_fee),
});

export const normalizeSellerLiveSession = (raw: any): SellerLiveSession => {
  const ingestMode: LiveIngestMode = raw?.ingest_mode === 'whip' ? 'whip' : 'rtmps';
  return {
    ...normalizeLiveCard(raw),
    ingest_mode: ingestMode,
    is_prepared: raw?.is_prepared === true,
    supports_restream: typeof raw?.supports_restream === 'boolean' ? raw.supports_restream : ingestMode === 'rtmps',
    pinned_product_id: numOrNull(raw?.pinned_product_id),
    ended_reason: str(raw?.ended_reason),
    playback: {
      mode: typeof raw?.playback?.mode === 'string' ? raw.playback.mode : ingestMode,
      player_url: str(raw?.playback?.player_url),
      hls_url: str(raw?.playback?.hls_url),
      whep_url: str(raw?.playback?.whep_url),
    },
    products: arr(raw?.products).map(normalizeSellerProduct),
    outputs: arr(raw?.outputs).map(normalizeOutput),
    report: normalizeReport(raw?.report),
  };
};

const normalizeIngest = (raw: any, fallbackMode: LiveIngestMode): LiveIngest => ({
  mode: raw?.mode === 'whip' ? 'whip' : raw?.mode === 'rtmps' ? 'rtmps' : fallbackMode,
  rtmps_url: str(raw?.rtmps_url),
  stream_key: str(raw?.stream_key),
  whip_url: str(raw?.whip_url),
});

const normalizeDestination = (raw: any): RestreamDestination => ({
  id: num(raw?.id),
  platform: RESTREAM_PLATFORMS.includes(raw?.platform) ? raw.platform : 'custom',
  label: typeof raw?.label === 'string' && raw.label ? raw.label : 'ปลายทาง',
  rtmp_url: typeof raw?.rtmp_url === 'string' ? raw.rtmp_url : '',
  stream_key_masked: typeof raw?.stream_key_masked === 'string' && raw.stream_key_masked ? raw.stream_key_masked : '••••',
  is_active: raw?.is_active !== false,
});

const normalizePlatformUrls = (raw: any): Record<RestreamPlatform, string> => {
  const out = { ...DEFAULT_PLATFORM_URLS };
  for (const p of RESTREAM_PLATFORMS) {
    if (typeof raw?.[p] === 'string') out[p] = raw[p];
  }
  return out;
};

const mapOk = <T, R>(res: ApiResult<T>, fn: (data: T) => R): ApiResult<R> =>
  res.success ? { ...res, data: fn(res.data) } : fixLiveFailure(res);

/**
 * ⚠️ server เขียนทับราคาไลฟ์ / โควตา / จำกัดต่อคน ทุกครั้งที่บันทึก (LiveSessionService::saveProduct อ่าน `?? null`)
 *    ไม่ส่ง = null = ล้างค่า → ผู้เรียกต้องส่งครบทั้งสามช่องเสมอ (null = ไม่ตั้ง / ไม่จำกัด) · sort_order ไม่ส่ง = คงลำดับเดิม
 */
const productPayload = (p: SellerLiveProductInput): Record<string, unknown> => ({
  product_id: p.product_id,
  live_price: p.live_price ?? null,
  quota: p.quota ?? null,
  per_buyer_limit: p.per_buyer_limit ?? null,
  ...(p.sort_order !== undefined ? { sort_order: p.sort_order } : {}),
});

// =====================================================
// ไลฟ์
// =====================================================

/** GET /seller/live — รายการไลฟ์ของร้าน + ค่าตั้งระบบไลฟ์ */
export const getSellerLives = async (): Promise<ApiResult<SellerLiveList>> =>
  mapOk(await apiGet<any>('/seller/live', undefined, { fallbackMessage: 'โหลดรายการไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }), (d) => ({
    enabled: d?.enabled === true,
    allowed: d?.allowed === true,
    max_duration_minutes: num(d?.max_duration_minutes, 180),
    sessions: arr(d?.sessions).map(normalizeLiveCard),
    restream: normalizeBilling(d?.restream),
  }));

/** POST /seller/live — สร้างไลฟ์ (ยังไม่ออกอากาศ) */
export const createSellerLive = async (input: SellerLiveInput): Promise<ApiResult<SellerLiveSession>> =>
  mapOk(
    await apiPost<any>(
      '/seller/live',
      {
        title: input.title ?? '',
        description: input.description ?? null,
        scheduled_at: input.scheduled_at ?? null,
        ingest_mode: input.ingest_mode ?? 'rtmps',
        comments_enabled: input.comments_enabled ?? true,
        products: (input.products ?? []).map(productPayload),
      },
      { fallbackMessage: 'สร้างไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }
    ),
    normalizeSellerLiveSession
  );

/** GET /seller/live/{id} — หน้าควบคุม (after = id คอมเมนต์ล่าสุดที่มีแล้ว) */
export const getSellerLive = async (id: number, after: number | null = null): Promise<ApiResult<SellerLiveControl>> =>
  mapOk(
    await apiGet<any>(`/seller/live/${id}`, after ? { after } : undefined, {
      fallbackMessage: 'โหลดข้อมูลไลฟ์ไม่สำเร็จ',
    }),
    (d) => ({ session: normalizeSellerLiveSession(d), comments: arr(d?.comments).map(normalizeLiveComment) })
  );

/** PUT /seller/live/{id} — แก้รายละเอียด (ส่งเฉพาะช่องที่เปลี่ยน) */
export const updateSellerLive = async (id: number, input: SellerLiveInput): Promise<ApiResult<SellerLiveSession>> => {
  const body: Record<string, unknown> = {};
  if (input.title !== undefined) body.title = input.title;
  if (input.description !== undefined) body.description = input.description;
  if (input.scheduled_at !== undefined) body.scheduled_at = input.scheduled_at;
  if (input.ingest_mode !== undefined) body.ingest_mode = input.ingest_mode;
  if (input.comments_enabled !== undefined) body.comments_enabled = input.comments_enabled;
  return mapOk(
    await apiPut<any>(`/seller/live/${id}`, body, { fallbackMessage: 'บันทึกไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }),
    normalizeSellerLiveSession
  );
};

/** POST /seller/live/{id}/products — เพิ่มหรือแก้สินค้าในไลฟ์ → รายการสินค้าทั้งหมดของไลฟ์ */
export const saveSellerLiveProduct = async (
  id: number,
  product: SellerLiveProductInput
): Promise<ApiResult<SellerLiveProduct[]>> =>
  mapOk(
    await apiPost<any>(`/seller/live/${id}/products`, productPayload(product), {
      fallbackMessage: 'บันทึกสินค้าในไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    (d) => arr(d?.products).map(normalizeSellerProduct)
  );

/** DELETE /seller/live/{id}/products/{productId} */
export const removeSellerLiveProduct = async (id: number, productId: number): Promise<ApiResult<SellerLiveProduct[]>> =>
  mapOk(
    await apiDelete<any>(`/seller/live/${id}/products/${productId}`, undefined, {
      fallbackMessage: 'นำสินค้าออกไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    (d) => arr(d?.products).map(normalizeSellerProduct)
  );

/** POST /seller/live/{id}/pin — productId = null คือเลิกปัก */
export const pinSellerLiveProduct = async (
  id: number,
  productId: number | null
): Promise<ApiResult<{ pinned_product_id: number | null }>> =>
  mapOk(
    await apiPost<any>(`/seller/live/${id}/pin`, productId ? { product_id: productId } : {}, {
      fallbackMessage: 'ปักหมุดไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    (d) => ({ pinned_product_id: numOrNull(d?.pinned_product_id) })
  );

/**
 * POST /seller/live/{id}/prepare — ⚠️ คืนข้อมูลลับสำหรับส่งภาพ (เรียกซ้ำได้ ได้ช่องเดิม)
 * ห้าม log ผลลัพธ์ · ห้ามเก็บลงเครื่อง
 */
export const prepareSellerLive = async (id: number): Promise<ApiResult<LivePrepared>> =>
  mapOk(
    await apiPost<any>(`/seller/live/${id}/prepare`, {}, { fallbackMessage: 'เตรียมช่องส่งภาพไม่สำเร็จ ลองใหม่อีกครั้งนะ' }),
    (d) => {
      const session = normalizeSellerLiveSession(d?.session);
      const url = d?.broadcast_url;
      return {
        session,
        ingest: normalizeIngest(d?.ingest, session.ingest_mode),
        broadcast_url: typeof url === 'string' && /^https:\/\//i.test(url) ? url : null,
      };
    }
  );

/** POST /seller/live/{id}/start — เปิดให้คนดูเห็น (destinationIds = ปลายทางส่งต่อ เฉพาะโหมด RTMPS) */
export const startSellerLive = async (id: number, destinationIds: number[] = []): Promise<ApiResult<SellerLiveSession>> =>
  mapOk(
    await apiPost<any>(
      `/seller/live/${id}/start`,
      destinationIds.length > 0 ? { destination_ids: destinationIds.slice(0, 10) } : {},
      { fallbackMessage: 'เริ่มไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }
    ),
    normalizeSellerLiveSession
  );

/** POST /seller/live/{id}/end — จบไลฟ์ (ยังไม่เริ่ม = ยกเลิก) เรียกซ้ำได้ */
export const endSellerLive = async (id: number): Promise<ApiResult<SellerLiveSession>> =>
  mapOk(
    await apiPost<any>(`/seller/live/${id}/end`, {}, { fallbackMessage: 'จบไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }),
    normalizeSellerLiveSession
  );

// =====================================================
// คอมเมนต์
// =====================================================

/** POST /seller/live/{id}/comments/{commentId}/hide */
export const hideSellerLiveComment = async (id: number, commentId: number): Promise<ApiResult<{ id: number }>> =>
  mapOk(
    await apiPost<any>(`/seller/live/${id}/comments/${commentId}/hide`, {}, {
      fallbackMessage: 'ซ่อนคอมเมนต์ไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    (d) => ({ id: num(d?.id, commentId) })
  );

/** POST /seller/live/{id}/bans — ระงับผู้ใช้ไม่ให้คอมเมนต์ในทุกไลฟ์ของร้าน */
export const banSellerLiveUser = async (
  id: number,
  userId: number,
  reason?: string
): Promise<ApiResult<{ user_id: number }>> =>
  mapOk(
    await apiPost<any>(
      `/seller/live/${id}/bans`,
      { user_id: userId, ...(reason ? { reason: reason.slice(0, 255) } : {}) },
      { fallbackMessage: 'ระงับผู้ใช้ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }
    ),
    (d) => ({ user_id: num(d?.user_id, userId) })
  );

/** DELETE /seller/live/bans/{userId} — ยกเลิกการระงับ */
export const unbanSellerLiveUser = async (userId: number): Promise<ApiResult<{ user_id: number }>> =>
  mapOk(
    await apiDelete<any>(`/seller/live/bans/${userId}`, undefined, { fallbackMessage: 'ยกเลิกการระงับไม่สำเร็จ ลองใหม่อีกครั้งนะ' }),
    (d) => ({ user_id: num(d?.user_id, userId) })
  );

// =====================================================
// ส่งต่อไปแพลตฟอร์มอื่น
// =====================================================

/** GET /seller/live/restream */
export const getSellerRestream = async (): Promise<ApiResult<SellerRestreamInfo>> =>
  mapOk(
    await apiGet<any>('/seller/live/restream', undefined, { fallbackMessage: 'โหลดข้อมูลการส่งต่อไม่สำเร็จ ลองใหม่อีกครั้งนะ' }),
    (d) => ({
      billing: normalizeBilling(d?.billing),
      platform_default_urls: normalizePlatformUrls(d?.platform_default_urls),
      destinations: arr(d?.destinations).map(normalizeDestination),
    })
  );

/** POST (ใหม่) / PUT (แก้) /seller/live/restream/destinations — ⚠️ stream_key เป็นความลับ */
export const saveRestreamDestination = async (
  input: RestreamDestinationInput,
  destinationId?: number
): Promise<ApiResult<RestreamDestination>> => {
  const body: Record<string, unknown> = {};
  if (input.platform !== undefined) body.platform = input.platform;
  if (input.label !== undefined) body.label = input.label;
  if (input.rtmp_url !== undefined) body.rtmp_url = input.rtmp_url;
  if (input.stream_key) body.stream_key = input.stream_key;
  if (input.is_active !== undefined) body.is_active = input.is_active;
  const options = { fallbackMessage: 'บันทึกปลายทางไม่สำเร็จ ลองใหม่อีกครั้งนะ' };
  const res = destinationId
    ? await apiPut<any>(`/seller/live/restream/destinations/${destinationId}`, body, options)
    : await apiPost<any>('/seller/live/restream/destinations', body, options);
  return mapOk(res, normalizeDestination);
};

/** DELETE /seller/live/restream/destinations/{id} */
export const deleteRestreamDestination = async (destinationId: number): Promise<ApiResult<{ id: number }>> =>
  mapOk(
    await apiDelete<any>(`/seller/live/restream/destinations/${destinationId}`, undefined, {
      fallbackMessage: 'ลบปลายทางไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    (d) => ({ id: num(d?.id, destinationId) })
  );

/** POST /seller/live/restream/pass — ซื้อ/ต่ออายุแพ็กส่งต่อด้วยกระเป๋าเงิน */
export const buyRestreamPass = async (): Promise<ApiResult<RestreamBilling>> =>
  mapOk(
    await apiPost<any>('/seller/live/restream/pass', {}, { fallbackMessage: 'ซื้อแพ็กส่งต่อไม่สำเร็จ ลองใหม่อีกครั้งนะ' }),
    (d) => normalizeBilling(d?.billing)
  );

/** POST /seller/live/{id}/outputs — เริ่มส่งต่อเพิ่มระหว่างไลฟ์ */
export const addSellerLiveOutput = async (id: number, destinationId: number): Promise<ApiResult<LiveOutput>> =>
  mapOk(
    await apiPost<any>(`/seller/live/${id}/outputs`, { destination_id: destinationId }, {
      fallbackMessage: 'เริ่มส่งต่อไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    normalizeOutput
  );

/** POST /seller/live/{id}/outputs/{outputId}/stop */
export const stopSellerLiveOutput = async (id: number, outputId: number): Promise<ApiResult<LiveOutput>> =>
  mapOk(
    await apiPost<any>(`/seller/live/${id}/outputs/${outputId}/stop`, {}, {
      fallbackMessage: 'หยุดส่งต่อไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    normalizeOutput
  );
