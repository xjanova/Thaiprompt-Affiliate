/**
 * ไลฟ์สดขายของ (ฝั่งคนดู) — LiveApiController · routes/api_v1/live.php
 *
 * - GET  /live                      → { live[], upcoming[], replays[] } (ระบบไลฟ์ปิด = ว่างทั้งหมด)
 * - GET  /live/{id}                 → { session, state, comments[], viewer }
 * - GET  /live/{id}/state?after=    → { state, comments[ใหม่กว่า after] } — ถามทุก ~3 วินาที (server แคช 2 วินาที)
 * - POST /live/{id}/comments        → คอมเมนต์ (server ตัดเหลือ 300 ตัวอักษร · COMMENT_TOO_FAST / COMMENT_BLOCKED)
 * - POST /live/{id}/like            → { likes_count } (count 1–20)
 * - POST /live/stores/{id}/notify   → เปิด/ปิดแจ้งเตือนเมื่อร้านไลฟ์ (เปิด = ติดตามร้านด้วย)
 *
 * ซื้อของในไลฟ์ใช้ตะกร้าเดิม (POST /cart/items) — server คิดราคาไลฟ์ให้เองระหว่างไลฟ์กำลังขาย
 * ราคาเปลี่ยนระหว่างชำระ (ของหมด/เกินสิทธิ์/ไลฟ์จบ) = 409 PRICE_CHANGED ที่หน้าชำระเงิน (จัดการอยู่แล้ว)
 */

import { apiGet, apiPost, num, type ApiResult } from './client';
import { normalizeLiveCommentGift, normalizeUserCosmetics, type LiveCommentGift, type UserCosmetics } from './giftsApi';

/** สถานะไลฟ์จาก server */
export type LiveStatus = 'scheduled' | 'live' | 'ended' | 'cancelled' | string;

/** ความยาวคอมเมนต์ที่ server เก็บจริง */
export const LIVE_COMMENT_MAX = 300;

/** ถามสถานะทุก 3 วินาที (เท่าหน้าเว็บ — server แคช 2 วินาที ถามถี่กว่านี้ไม่ได้อะไร) */
export const LIVE_POLL_MS = 3000;

export interface LiveStoreRef {
  id: number;
  name: string;
  slug: string;
  logo: string | null;
}

export interface LiveCard {
  id: number;
  title: string;
  description: string | null;
  status: LiveStatus;
  cover_image: string | null;
  scheduled_at: string | null;
  started_at: string | null;
  ended_at: string | null;
  viewer_count: number;
  likes_count: number;
  comments_enabled: boolean;
  store: LiveStoreRef | null;
  /** หน้าดูบนเว็บ */
  url: string | null;
}

export interface LivePlayback {
  mode: string;
  /** เครื่องเล่น Cloudflare (iframe) — null = ยังไม่มีวิดีโอ / ไฟล์อัดถูกลบแล้ว */
  player_url: string | null;
  hls_url: string | null;
  whep_url: string | null;
}

export interface LiveProduct {
  id: number;
  listing_id: number | null;
  name: string;
  image: string | null;
  price: number;
  /** ราคาไลฟ์ที่ใช้อยู่ตอนนี้ (null = ไลฟ์ยังไม่ขาย/จบแล้ว/สิทธิ์หมด) */
  live_price: number | null;
  /** ราคาไลฟ์ที่จะใช้เมื่อเริ่มไลฟ์ (เฉพาะไลฟ์ที่นัดไว้) */
  upcoming_live_price: number | null;
  discount_percent: number | null;
  quota: number | null;
  quota_remaining: number | null;
  sold_qty: number;
  per_buyer_limit: number | null;
  stock: number | null;
  is_buyable: boolean;
  is_pinned: boolean;
}

export interface LiveState {
  id: number;
  status: LiveStatus;
  title: string;
  viewer_count: number;
  likes_count: number;
  comments_enabled: boolean;
  pinned_product_id: number | null;
  playback: LivePlayback;
  products: LiveProduct[];
  server_time: string | null;
}

export interface LiveComment {
  id: number;
  user_id: number | null;
  name: string;
  body: string;
  is_seller: boolean;
  created_at: string | null;
  /** คอมเมนต์นี้คือการส่งของขวัญ (null = คอมเมนต์ธรรมดา) */
  gift: LiveCommentGift | null;
  /** 🏅 ของแต่งเกียรติยศที่ผู้คอมเมนต์สวมอยู่ (null = ไม่มี) */
  cosmetics: UserCosmetics | null;
}

export interface LiveDetail {
  session: LiveCard;
  state: LiveState;
  comments: LiveComment[];
  viewer: { is_host: boolean; notify_live: boolean };
  /** 🏅 ผู้ไลฟ์ + ของแต่งเกียรติยศ (server รุ่นเก่าไม่มี = null) */
  host: { user_id: number | null; cosmetics: UserCosmetics | null };
}

export interface LiveLists {
  live: LiveCard[];
  upcoming: LiveCard[];
  replays: LiveCard[];
}

// =====================================================
// แปลงข้อมูล (กันคีย์หาย/เป็นสตริง)
// =====================================================

const str = (v: unknown): string | null => (typeof v === 'string' && v !== '' ? v : null);
const numOrNull = (v: unknown): number | null => (v === null || v === undefined || v === '' ? null : num(v));
const arr = (v: unknown): any[] => (Array.isArray(v) ? v : []);

export const normalizeLiveCard = (raw: any): LiveCard => ({
  id: num(raw?.id),
  title: typeof raw?.title === 'string' ? raw.title : '',
  description: str(raw?.description),
  status: typeof raw?.status === 'string' ? raw.status : 'scheduled',
  cover_image: str(raw?.cover_image),
  scheduled_at: str(raw?.scheduled_at),
  started_at: str(raw?.started_at),
  ended_at: str(raw?.ended_at),
  viewer_count: num(raw?.viewer_count),
  likes_count: num(raw?.likes_count),
  comments_enabled: raw?.comments_enabled !== false,
  store:
    raw?.store && typeof raw.store === 'object'
      ? {
          id: num(raw.store.id),
          name: typeof raw.store.name === 'string' && raw.store.name ? raw.store.name : 'ร้านค้า',
          slug: typeof raw.store.slug === 'string' ? raw.store.slug : '',
          logo: str(raw.store.logo),
        }
      : null,
  url: str(raw?.url),
});

const normalizeProduct = (raw: any): LiveProduct => ({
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
});

export const normalizeLiveState = (raw: any): LiveState => ({
  id: num(raw?.id),
  status: typeof raw?.status === 'string' ? raw.status : 'scheduled',
  title: typeof raw?.title === 'string' ? raw.title : '',
  viewer_count: num(raw?.viewer_count),
  likes_count: num(raw?.likes_count),
  comments_enabled: raw?.comments_enabled !== false,
  pinned_product_id: numOrNull(raw?.pinned_product_id),
  playback: {
    mode: typeof raw?.playback?.mode === 'string' ? raw.playback.mode : 'rtmps',
    player_url: str(raw?.playback?.player_url),
    hls_url: str(raw?.playback?.hls_url),
    whep_url: str(raw?.playback?.whep_url),
  },
  products: arr(raw?.products).map(normalizeProduct),
  server_time: str(raw?.server_time),
});

export const normalizeLiveComment = (raw: any): LiveComment => ({
  id: num(raw?.id),
  user_id: numOrNull(raw?.user_id),
  name: typeof raw?.name === 'string' && raw.name ? raw.name : 'ผู้ชม',
  body: typeof raw?.body === 'string' ? raw.body : '',
  is_seller: raw?.is_seller === true,
  created_at: str(raw?.created_at),
  gift: normalizeLiveCommentGift(raw?.gift),
  cosmetics: normalizeUserCosmetics(raw?.cosmetics),
});

const mapOk = <T, R>(res: ApiResult<T>, fn: (data: T) => R): ApiResult<R> =>
  res.success ? { ...res, data: fn(res.data) } : res;

// =====================================================
// API
// =====================================================

/** GET /live — ไลฟ์ที่กำลังออนแอร์ / นัดไว้ / ดูย้อนหลัง */
export const getLiveLists = async (): Promise<ApiResult<LiveLists>> =>
  mapOk(await apiGet<any>('/live', undefined, { fallbackMessage: 'โหลดรายการไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }), (d) => ({
    live: arr(d?.live).map(normalizeLiveCard),
    upcoming: arr(d?.upcoming).map(normalizeLiveCard),
    replays: arr(d?.replays).map(normalizeLiveCard),
  }));

/** GET /live/{id} — เปิดหน้าดูครั้งแรก */
export const getLiveDetail = async (id: number): Promise<ApiResult<LiveDetail>> =>
  mapOk(await apiGet<any>(`/live/${id}`, undefined, { fallbackMessage: 'เปิดไลฟ์ไม่สำเร็จ ลองใหม่อีกครั้งนะ' }), (d) => ({
    session: normalizeLiveCard(d?.session),
    state: normalizeLiveState(d?.state),
    comments: arr(d?.comments).map(normalizeLiveComment),
    viewer: { is_host: d?.viewer?.is_host === true, notify_live: d?.viewer?.notify_live === true },
    host: { user_id: numOrNull(d?.host?.user_id), cosmetics: normalizeUserCosmetics(d?.host?.cosmetics) },
  }));

/** GET /live/{id}/state — ถามซ้ำระหว่างดู (after = id คอมเมนต์ล่าสุดที่มีแล้ว) */
export const getLiveState = async (
  id: number,
  after: number | null
): Promise<ApiResult<{ state: LiveState; comments: LiveComment[] }>> =>
  mapOk(
    await apiGet<any>(`/live/${id}/state`, after ? { after } : undefined, {
      fallbackMessage: 'เชื่อมต่อไลฟ์ไม่สำเร็จ',
    }),
    (d) => ({ state: normalizeLiveState(d?.state), comments: arr(d?.comments).map(normalizeLiveComment) })
  );

/** POST /live/{id}/comments */
export const postLiveComment = async (id: number, body: string): Promise<ApiResult<LiveComment>> =>
  mapOk(
    await apiPost<any>(`/live/${id}/comments`, { body: body.slice(0, LIVE_COMMENT_MAX) }, {
      fallbackMessage: 'ส่งคอมเมนต์ไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    normalizeLiveComment
  );

/** POST /live/{id}/like — รวมการกดหลายครั้งเป็นครั้งเดียว (count 1–20) */
export const likeLive = async (id: number, count: number = 1): Promise<ApiResult<{ likes_count: number }>> =>
  mapOk(
    await apiPost<any>(`/live/${id}/like`, { count: Math.max(1, Math.min(20, Math.round(count))) }, {
      fallbackMessage: 'กดถูกใจไม่สำเร็จ',
    }),
    (d) => ({ likes_count: num(d?.likes_count) })
  );

/** POST /live/stores/{storeId}/notify — เปิด = ติดตามร้าน + แจ้งเตือนเมื่อเริ่มไลฟ์ */
export const setLiveNotify = async (
  storeId: number,
  enabled: boolean
): Promise<ApiResult<{ notify_live: boolean; following: boolean }>> =>
  mapOk(
    await apiPost<any>(`/live/stores/${storeId}/notify`, { enabled }, {
      fallbackMessage: 'ตั้งค่าแจ้งเตือนไม่สำเร็จ ลองใหม่อีกครั้งนะ',
    }),
    (d) => ({ notify_live: d?.notify_live === true, following: d?.following === true })
  );

/** ราคาที่ผู้ซื้อจะจ่ายตอนนี้ (ราคาไลฟ์ถ้ามีผล ไม่งั้นราคาปกติ) */
export const effectiveLivePrice = (p: LiveProduct): number => (p.live_price !== null ? p.live_price : p.price);
