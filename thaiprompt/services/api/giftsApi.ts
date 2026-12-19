/**
 * ทิป + สติ๊กเกอร์ของขวัญ — ให้ไรเดอร์ / ร้าน / คนไลฟ์ (Sanctum · /api/v1/gifts/*)
 *
 * - GET  /gifts/catalog                         → สติ๊กเกอร์ทั้งหมด + ขั้นต่ำทิป + เพดาน + ค่าธรรมเนียม + ยอดกระเป๋า
 * - GET  /gifts/targets?context_type=&context_id= → คนที่ผู้ใช้ให้ทิปได้ในออเดอร์/งาน/ไลฟ์นี้ (ว่าง = ไม่แสดงอะไร)
 * - POST /gifts/send                            → ตัดเงินกระเป๋า ส่งของขวัญ/ทิป (201) — ต้องส่ง idempotency_key
 * - GET  /gifts/received?page=                  → ของขวัญที่ได้รับ (amount = ยอดที่ได้จริงหลังหักค่าธรรมเนียม)
 * - GET  /gifts/sent?page=                      → ของขวัญที่ส่งไป (amount = ยอดที่จ่ายไป)
 *
 * error code: GIFTS_DISABLED, NOT_ELIGIBLE, INSUFFICIENT_BALANCE, LIMIT_EXCEEDED, VALIDATION_ERROR,
 *             TOO_FAST (429), WALLET_INACTIVE — ใช้ข้อความไทยจาก server เป็นหลัก (ข้อความสำรองอยู่ด้านล่าง)
 */

import { apiGet, apiPost, num, type ApiResult } from './client';

// =====================================================
// ชนิดข้อมูล
// =====================================================

export type GiftTier = 'small' | 'medium' | 'large' | 'legendary';

/** คีย์แอนิเมชันที่แอปรู้จัก (คีย์อื่น = ระเบิดกลางจอตามระดับ tier) */
export type GiftAnimationKey = 'heart' | 'flower' | 'coffee' | 'bouquet' | 'sports_car' | 'whale' | 'rocket' | 'tip';

export type GiftRecipientRole = 'rider' | 'store' | 'host';

export type GiftContextType = 'rider_job' | 'order' | 'fresh_market_order' | 'live_session';

/** ข้อมูลสติ๊กเกอร์ย่อที่ติดมากับรายการส่ง/คอมเมนต์ไลฟ์ */
export interface GiftRef {
  code: string;
  name_th: string;
  emoji: string;
  /** คีย์แอนิเมชัน (string เผื่อ server เพิ่มคีย์ใหม่ — ไม่รู้จัก = ระเบิดตาม tier) */
  animation: string;
  tier: GiftTier;
}

export interface GiftItem extends GiftRef {
  id: number;
  price_thb: number;
}

export interface GiftCatalog {
  items: GiftItem[];
  tip: { min: number; max_per_send: number };
  limits: { max_quantity: number; max_message_length: number };
  fee: { sticker_percent: number; tip_percent: number };
  /** null = server ไม่บอก (เช่น กระเป๋ายังไม่เปิด) */
  wallet_balance: number | null;
  enabled: boolean;
}

export interface GiftTarget {
  recipient_role: GiftRecipientRole;
  recipient_user_id: number;
  name: string;
  avatar_url: string | null;
}

export interface GiftSend {
  id: number;
  kind: 'gift' | 'tip';
  gift: GiftRef | null;
  quantity: number;
  amount_total: number;
  recipient_amount: number | null;
  platform_fee: number | null;
  message: string | null;
  sender_name: string;
  recipient_name: string;
  recipient_role: string;
  context_type: string;
  context_id: number;
  created_at: string | null;
}

export interface GiftHistory {
  items: GiftSend[];
  totals: { count: number; amount: number };
  meta: { current_page: number; last_page: number; total: number };
}

export interface SendGiftPayload {
  recipient_role: GiftRecipientRole;
  recipient_user_id?: number;
  context_type: GiftContextType;
  context_id: number;
  /** ไม่ส่ง = ทิปเงินเปล่า */
  gift_code?: string;
  quantity?: number;
  tip_amount?: number;
  message?: string;
  /** 8–64 ตัว [A-Za-z0-9_-] — สร้างครั้งเดียวต่อการกดยืนยัน แล้วใช้ซ้ำตอนลองใหม่รอบเดียวกัน */
  idempotency_key: string;
}

/** ของขวัญในคอมเมนต์ไลฟ์ (มากับ poll ของไลฟ์) */
export interface LiveCommentGift extends GiftRef {
  quantity: number;
  amount_total: number;
}

// =====================================================
// ข้อความสำรองภาษาไทย (server ส่งข้อความไทยมาเป็นหลัก)
// =====================================================

export const GIFT_ERROR_MESSAGES: Record<string, string> = {
  GIFTS_DISABLED: 'ระบบส่งของขวัญปิดอยู่ชั่วคราว ลองใหม่ภายหลังนะ',
  NOT_ELIGIBLE: 'ตอนนี้ยังส่งของขวัญให้คนนี้ไม่ได้',
  INSUFFICIENT_BALANCE: 'ยอดเงินในกระเป๋าไม่พอ เติมเงินก่อนนะ',
  LIMIT_EXCEEDED: 'ส่งเกินยอดที่กำหนดแล้ว ลองจำนวนน้อยลงนะ',
  TOO_FAST: 'ส่งถี่เกินไป รอสักครู่แล้วลองใหม่นะ',
  WALLET_INACTIVE: 'กระเป๋าเงินยังไม่พร้อมใช้งาน',
};

/**
 * ข้อความไทยพร้อมแสดง — client.ts เลือกข้อความไทยจาก server ให้แล้ว
 * ถ้า server ไม่ส่งข้อความไทยมา (ได้ข้อความกลาง) แต่เรารู้จัก code → ใช้ข้อความของฟีเจอร์นี้
 */
const thaiGiftMessage = (res: { code: string; message: string }, fallback: string): string => {
  const generic = !res.message || res.message === fallback || res.message.startsWith('เกิดข้อผิดพลาด');
  if (generic && GIFT_ERROR_MESSAGES[res.code]) return GIFT_ERROR_MESSAGES[res.code];
  return res.message || fallback;
};

// =====================================================
// แปลงข้อมูล (กันคีย์หาย/เป็นสตริง)
// =====================================================

const str = (v: unknown): string | null => (typeof v === 'string' && v !== '' ? v : null);
const numOrNull = (v: unknown): number | null => (v === null || v === undefined || v === '' ? null : num(v));
const arr = (v: unknown): any[] => (Array.isArray(v) ? v : []);
const TIERS: GiftTier[] = ['small', 'medium', 'large', 'legendary'];
const tierOf = (v: unknown): GiftTier => (TIERS.includes(v as GiftTier) ? (v as GiftTier) : 'small');
const ROLES: GiftRecipientRole[] = ['rider', 'store', 'host'];

const normalizeGiftRef = (raw: any): GiftRef => ({
  code: typeof raw?.code === 'string' ? raw.code : '',
  name_th: typeof raw?.name_th === 'string' && raw.name_th ? raw.name_th : 'ของขวัญ',
  emoji: typeof raw?.emoji === 'string' && raw.emoji ? raw.emoji : '🎁',
  animation: typeof raw?.animation === 'string' ? raw.animation : '',
  tier: tierOf(raw?.tier),
});

const normalizeGiftItem = (raw: any): GiftItem => ({
  ...normalizeGiftRef(raw),
  id: num(raw?.id),
  price_thb: num(raw?.price_thb),
});

export const normalizeGiftCatalog = (raw: any): GiftCatalog => ({
  items: arr(raw?.items)
    .map(normalizeGiftItem)
    .filter((g) => g.code !== '' && g.price_thb > 0),
  tip: {
    min: Math.max(1, num(raw?.tip?.min, 10)),
    max_per_send: Math.max(1, num(raw?.tip?.max_per_send, 5000)),
  },
  limits: {
    max_quantity: Math.max(1, Math.floor(num(raw?.limits?.max_quantity, 99))),
    max_message_length: Math.max(0, Math.min(140, Math.floor(num(raw?.limits?.max_message_length, 140)))),
  },
  fee: {
    sticker_percent: Math.max(0, num(raw?.fee?.sticker_percent)),
    tip_percent: Math.max(0, num(raw?.fee?.tip_percent)),
  },
  wallet_balance: numOrNull(raw?.wallet_balance),
  enabled: raw?.enabled !== false,
});

const normalizeTarget = (raw: any): GiftTarget | null => {
  const role = raw?.recipient_role;
  if (!ROLES.includes(role)) return null;
  return {
    recipient_role: role,
    recipient_user_id: num(raw?.recipient_user_id),
    name: typeof raw?.name === 'string' && raw.name ? raw.name : 'ผู้รับ',
    avatar_url: str(raw?.avatar_url),
  };
};

export const normalizeGiftSend = (raw: any): GiftSend => ({
  id: num(raw?.id),
  kind: raw?.kind === 'tip' ? 'tip' : 'gift',
  gift: raw?.gift && typeof raw.gift === 'object' ? normalizeGiftRef(raw.gift) : null,
  quantity: Math.max(1, Math.floor(num(raw?.quantity, 1))),
  amount_total: num(raw?.amount_total),
  recipient_amount: numOrNull(raw?.recipient_amount),
  platform_fee: numOrNull(raw?.platform_fee),
  message: str(raw?.message),
  sender_name: typeof raw?.sender_name === 'string' && raw.sender_name ? raw.sender_name : 'ผู้ใช้',
  recipient_name: typeof raw?.recipient_name === 'string' && raw.recipient_name ? raw.recipient_name : 'ผู้รับ',
  recipient_role: typeof raw?.recipient_role === 'string' ? raw.recipient_role : '',
  context_type: typeof raw?.context_type === 'string' ? raw.context_type : '',
  context_id: num(raw?.context_id),
  created_at: str(raw?.created_at),
});

/** ของขวัญในคอมเมนต์ไลฟ์ — null/ไม่ใช่ object = คอมเมนต์ธรรมดา */
export const normalizeLiveCommentGift = (raw: any): LiveCommentGift | null =>
  raw && typeof raw === 'object'
    ? {
        ...normalizeGiftRef(raw),
        quantity: Math.max(1, Math.floor(num(raw?.quantity, 1))),
        amount_total: num(raw?.amount_total),
      }
    : null;

const normalizeHistory = (raw: any): GiftHistory => ({
  items: arr(raw?.items).map(normalizeGiftSend),
  totals: { count: num(raw?.totals?.count), amount: num(raw?.totals?.amount) },
  meta: {
    current_page: Math.max(1, num(raw?.meta?.current_page, 1)),
    last_page: Math.max(1, num(raw?.meta?.last_page, 1)),
    total: num(raw?.meta?.total),
  },
});

const mapOk = <T, R>(res: ApiResult<T>, fallback: string, fn: (data: T) => R): ApiResult<R> =>
  res.success ? { ...res, data: fn(res.data) } : { ...res, message: thaiGiftMessage(res, fallback) };

// =====================================================
// ตัวช่วย
// =====================================================

/** ปัดเงินเป็น 2 ตำแหน่ง (กันทศนิยมลอยก่อนส่ง server) */
export const roundMoney = (n: number): number => Math.round(n * 100) / 100;

/** idempotency_key ตามรูปแบบที่ server รับ (8–64 ตัว [A-Za-z0-9_-]) */
export const newGiftIdempotencyKey = (): string => {
  const cryptoObj = (globalThis as any).crypto;
  if (cryptoObj && typeof cryptoObj.randomUUID === 'function') {
    return `g_${String(cryptoObj.randomUUID()).replace(/[^A-Za-z0-9_-]/g, '')}`.slice(0, 64);
  }
  let out = 'g_';
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
  for (let i = 0; i < 32; i += 1) out += chars[Math.floor(Math.random() * chars.length)];
  return out;
};

/** ป้ายบทบาทผู้รับภาษาไทย */
export const recipientRoleLabel = (role: string): string =>
  role === 'rider' ? 'ไรเดอร์' : role === 'store' ? 'ร้านค้า' : role === 'host' ? 'คนไลฟ์' : 'ผู้รับ';

/** ข้อความสั้นอธิบายรายการส่ง เช่น "🐋 ปลาวาฬ x2" / "💰 ทิป" */
export const describeGiftSend = (g: GiftSend): string =>
  g.kind === 'tip' || !g.gift ? '💰 ทิป' : `${g.gift.emoji} ${g.gift.name_th}${g.quantity > 1 ? ` x${g.quantity}` : ''}`;

// =====================================================
// API
// =====================================================

const CATALOG_FAIL = 'โหลดรายการของขวัญไม่สำเร็จ ลองใหม่อีกครั้งนะ';
const TARGETS_FAIL = 'โหลดข้อมูลผู้รับทิปไม่สำเร็จ';
const SEND_FAIL = 'ส่งของขวัญไม่สำเร็จ ลองใหม่อีกครั้งนะ';
const RECEIVED_FAIL = 'โหลดของขวัญที่ได้รับไม่สำเร็จ';
const SENT_FAIL = 'โหลดของขวัญที่ส่งไปไม่สำเร็จ';

/** GET /gifts/catalog */
export const getGiftCatalog = async (): Promise<ApiResult<GiftCatalog>> =>
  mapOk(await apiGet<any>('/gifts/catalog', undefined, { fallbackMessage: CATALOG_FAIL }), CATALOG_FAIL, normalizeGiftCatalog);

/** GET /gifts/targets — คนที่ให้ทิปได้ในบริบทนี้ (ว่าง = ไม่มีใครให้ทิปได้) */
export const getGiftTargets = async (
  contextType: GiftContextType,
  contextId: number
): Promise<ApiResult<GiftTarget[]>> =>
  mapOk(
    await apiGet<any>('/gifts/targets', { context_type: contextType, context_id: contextId }, { fallbackMessage: TARGETS_FAIL }),
    TARGETS_FAIL,
    (d) => arr(d?.targets).map(normalizeTarget).filter((t): t is GiftTarget => t !== null)
  );

/** POST /gifts/send — คืนรายการที่ส่ง + ยอดกระเป๋าใหม่ */
export const sendGift = async (
  payload: SendGiftPayload
): Promise<ApiResult<{ gift: GiftSend; wallet_balance: number | null }>> => {
  const body: Record<string, unknown> = {
    recipient_role: payload.recipient_role,
    context_type: payload.context_type,
    context_id: payload.context_id,
    idempotency_key: payload.idempotency_key,
  };
  if (payload.recipient_user_id) body.recipient_user_id = payload.recipient_user_id;
  if (payload.gift_code) {
    body.gift_code = payload.gift_code;
    body.quantity = Math.max(1, Math.floor(payload.quantity ?? 1));
  } else if (payload.tip_amount !== undefined) {
    body.tip_amount = roundMoney(payload.tip_amount);
  }
  const message = payload.message?.trim();
  if (message) body.message = message.slice(0, 140);

  return mapOk(
    await apiPost<any>('/gifts/send', body, { fallbackMessage: SEND_FAIL }),
    SEND_FAIL,
    (d) => ({ gift: normalizeGiftSend(d?.gift), wallet_balance: numOrNull(d?.wallet_balance) })
  );
};

/** GET /gifts/received — ของขวัญ/ทิปที่ได้รับ */
export const getReceivedGifts = async (page: number = 1): Promise<ApiResult<GiftHistory>> =>
  mapOk(await apiGet<any>('/gifts/received', { page }, { fallbackMessage: RECEIVED_FAIL }), RECEIVED_FAIL, normalizeHistory);

/** GET /gifts/sent — ของขวัญ/ทิปที่ส่งไป */
export const getSentGifts = async (page: number = 1): Promise<ApiResult<GiftHistory>> =>
  mapOk(await apiGet<any>('/gifts/sent', { page }, { fallbackMessage: SENT_FAIL }), SENT_FAIL, normalizeHistory);
