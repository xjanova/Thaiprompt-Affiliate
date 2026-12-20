/**
 * ทิป + สติ๊กเกอร์ของขวัญ — ให้ไรเดอร์ / ร้าน / คนไลฟ์ (Sanctum · /api/v1/gifts/*)
 *
 * - GET  /gifts/catalog                         → สติ๊กเกอร์ + 🏅 ของแต่ง + ขั้นต่ำทิป + เพดาน + ค่าธรรมเนียม + ยอดกระเป๋า + 🔐 สถานะ PIN
 * - GET  /gifts/targets?context_type=&context_id= → คนที่ผู้ใช้ให้ทิปได้ในออเดอร์/งาน/ไลฟ์นี้ (ว่าง = ไม่แสดงอะไร)
 * - POST /gifts/send                            → ตัดเงินกระเป๋า ส่งของขวัญ/ทิป/ของแต่ง (201) — ต้องส่ง idempotency_key (+ pin ถ้าต้องใส่)
 * - GET  /gifts/received?page=                  → ของขวัญที่ได้รับ (amount = ยอดที่ได้จริงหลังหักค่าธรรมเนียม)
 * - GET  /gifts/sent?page=                      → ของขวัญที่ส่งไป (amount = ยอดที่จ่ายไป)
 * - GET  /gifts/cosmetics                       → 🏅 ตู้ของแต่งของฉัน (ของที่คนอื่นมอบให้) + ที่สวมอยู่
 * - POST /gifts/cosmetics/{id}/equip|unequip    → สวม/ถอด (คืนตู้ทั้งหมดใหม่)
 *
 * error code: GIFTS_DISABLED, NOT_ELIGIBLE, INSUFFICIENT_BALANCE, LIMIT_EXCEEDED, VALIDATION_ERROR,
 *             TOO_FAST (429), WALLET_INACTIVE — ใช้ข้อความไทยจาก server เป็นหลัก (ข้อความสำรองอยู่ด้านล่าง)
 *             🏅 SELF_PURCHASE (ซื้อของแต่งให้ตัวเอง) · COSMETIC_EXPIRED · NOT_FOUND
 *             🔐 PIN_NOT_SET · PIN_REQUIRED · INVALID_PIN (data.attempts_remaining) · WALLET_LOCKED (data.locked_until)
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

// ---------- 🏅 ของแต่งเกียรติยศ ----------

export type CosmeticKind = 'name_color' | 'badge' | 'frame';

/** เอฟเฟกต์ที่แอปรู้จัก (ค่าอื่น = ไม่ขยับ) */
export type CosmeticEffect = 'shimmer' | 'glow' | 'pulse' | 'spin' | 'bounce' | 'none';

/** ของแต่ง 1 ชิ้นในแคตตาล็อก (ซื้อมอบให้คนอื่นเท่านั้น) */
export interface CosmeticCatalogItem {
  id: number;
  code: string;
  kind: CosmeticKind;
  kind_label: string;
  name_th: string;
  emoji: string;
  /** #RRGGBB 1–6 สี (สีเดียว = สีพื้น · หลายสี = ไล่สี) */
  colors: string[];
  effect: CosmeticEffect;
  /** null = ถาวร */
  duration_days: number | null;
  price_thb: number;
  tier: GiftTier;
}

/** ของแต่งที่สวมอยู่ (แสดงข้างชื่อ/รูปของคนอื่นได้) */
export interface CosmeticRef {
  id: number;
  code: string;
  kind: CosmeticKind;
  name_th: string;
  emoji: string;
  colors: string[];
  effect: CosmeticEffect;
  /** ชื่อสั้นของผู้มอบ */
  given_by: string;
  /** ISO · null = ถาวร */
  expires_at: string | null;
}

/** ของแต่งของผู้ใช้ 1 คนที่มากับคอมเมนต์ไลฟ์ / การ์ดไรเดอร์ / หัวร้าน (null = ไม่ได้สวมอะไร) */
export interface UserCosmetics {
  name_color: CosmeticRef | null;
  badges: CosmeticRef[];
  frame: CosmeticRef | null;
}

/** ของในตู้ของฉัน */
export interface OwnedCosmetic extends CosmeticRef {
  kind_label: string;
  given_at: string | null;
  permanent: boolean;
  expired: boolean;
  revoked: boolean;
  usable: boolean;
  equipped: boolean;
}

export interface CosmeticInventory {
  items: OwnedCosmetic[];
  equipped: UserCosmetics | null;
  limits: { max_badges: number };
}

/** 🔐 ต้องใส่ PIN กระเป๋าเงินก่อนส่งไหม (server ตัดสินอีกชั้นเสมอ) */
export interface GiftPinStatus {
  required: boolean;
  /** ต้องใส่ PIN เมื่อยอด "เกิน" ค่านี้ (0 = ทุกการส่ง) */
  min_amount: number;
  has_pin: boolean;
  wallet_locked: boolean;
}

export interface GiftCatalog {
  items: GiftItem[];
  /** 🏅 ของแต่งเกียรติยศ (ว่าง = ไม่แสดงแท็บ) */
  cosmetics: CosmeticCatalogItem[];
  tip: { min: number; max_per_send: number };
  limits: { max_quantity: number; max_message_length: number };
  /** cosmetic_recipient_percent = % ที่ผู้รับได้จากราคาของแต่ง (ที่เหลือเป็นของแพลตฟอร์ม) */
  fee: { sticker_percent: number; tip_percent: number; cosmetic_recipient_percent: number };
  /** null = server ไม่บอก (เช่น กระเป๋ายังไม่เปิด) */
  wallet_balance: number | null;
  enabled: boolean;
  pin: GiftPinStatus;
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
  /** 🏅 ของแต่ง (null = สติ๊กเกอร์/ทิป) */
  cosmetic_kind: CosmeticKind | null;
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
  /** ไม่ส่ง = ทิปเงินเปล่า (ของแต่งใช้ gift_code เหมือนสติ๊กเกอร์ จำนวน 1 เสมอ) */
  gift_code?: string;
  quantity?: number;
  tip_amount?: number;
  message?: string;
  /** 8–64 ตัว [A-Za-z0-9_-] — สร้างครั้งเดียวต่อการกดยืนยัน แล้วใช้ซ้ำตอนลองใหม่รอบเดียวกัน */
  idempotency_key: string;
  /** 🔐 PIN กระเป๋าเงิน 6 หลัก (เมื่อ catalog.pin บอกว่าต้องใส่) — ห้ามเก็บไว้ในแอป */
  pin?: string;
}

/** ของขวัญในคอมเมนต์ไลฟ์ (มากับ poll ของไลฟ์) */
export interface LiveCommentGift extends GiftRef {
  quantity: number;
  amount_total: number;
  /** 🏅 ของแต่งเกียรติยศ (null = สติ๊กเกอร์/ทิป) */
  cosmetic_kind: CosmeticKind | null;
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
  SELF_PURCHASE: 'ของแต่งเกียรติยศซื้อให้ตัวเองไม่ได้ ต้องให้คนอื่นมอบให้เท่านั้น',
  COSMETIC_EXPIRED: 'ของแต่งชิ้นนี้หมดอายุแล้ว',
  NOT_FOUND: 'ไม่พบของแต่งชิ้นนี้ในตู้ของคุณ',
  PIN_NOT_SET: 'ตั้ง PIN กระเป๋าเงินก่อนส่งของขวัญนะ',
  PIN_REQUIRED: 'ใส่ PIN กระเป๋าเงินเพื่อยืนยันการส่งนะ',
  INVALID_PIN: 'PIN ไม่ถูกต้อง',
  WALLET_LOCKED: 'กระเป๋าเงินถูกล็อกชั่วคราว ลองใหม่ภายหลังนะ',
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
const COSMETIC_KINDS: CosmeticKind[] = ['name_color', 'badge', 'frame'];
const EFFECTS: CosmeticEffect[] = ['shimmer', 'glow', 'pulse', 'spin', 'bounce', 'none'];
const kindOf = (v: unknown): CosmeticKind | null => (COSMETIC_KINDS.includes(v as CosmeticKind) ? (v as CosmeticKind) : null);
const effectOf = (v: unknown): CosmeticEffect => (EFFECTS.includes(v as CosmeticEffect) ? (v as CosmeticEffect) : 'none');
/** สีจาก server ผ่านการตรวจแล้ว — กรองซ้ำอีกชั้น รับเฉพาะ #RRGGBB (กันค่าแปลกเข้าสไตล์) */
const colorsOf = (v: unknown): string[] =>
  arr(v)
    .filter((c): c is string => typeof c === 'string' && /^#[0-9A-Fa-f]{6}$/.test(c))
    .slice(0, 6);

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

const normalizeCosmeticCatalogItem = (raw: any): CosmeticCatalogItem | null => {
  const kind = kindOf(raw?.kind);
  const code = typeof raw?.code === 'string' ? raw.code : '';
  if (!kind || !code) return null;
  return {
    id: num(raw?.id),
    code,
    kind,
    kind_label: typeof raw?.kind_label === 'string' && raw.kind_label ? raw.kind_label : 'ของแต่ง',
    name_th: typeof raw?.name_th === 'string' && raw.name_th ? raw.name_th : 'ของแต่ง',
    emoji: typeof raw?.emoji === 'string' && raw.emoji ? raw.emoji : '✨',
    colors: colorsOf(raw?.colors),
    effect: effectOf(raw?.effect),
    duration_days: raw?.duration_days === null || raw?.duration_days === undefined ? null : Math.max(1, Math.floor(num(raw.duration_days, 1))),
    price_thb: num(raw?.price_thb),
    tier: tierOf(raw?.tier),
  };
};

const normalizeCosmeticRef = (raw: any): CosmeticRef | null => {
  const kind = kindOf(raw?.kind);
  if (!raw || typeof raw !== 'object' || !kind) return null;
  return {
    id: num(raw?.id),
    code: typeof raw?.code === 'string' ? raw.code : '',
    kind,
    name_th: typeof raw?.name_th === 'string' && raw.name_th ? raw.name_th : 'ของแต่ง',
    emoji: typeof raw?.emoji === 'string' && raw.emoji ? raw.emoji : '✨',
    colors: colorsOf(raw?.colors),
    effect: effectOf(raw?.effect),
    given_by: typeof raw?.given_by === 'string' && raw.given_by ? raw.given_by : 'ผู้ใช้',
    expires_at: str(raw?.expires_at),
  };
};

/** ยังไม่หมดอายุ (เช็กฝั่งแอปอีกชั้น — payload ที่ค้างในจอนานๆ ไม่โชว์ของหมดอายุ) */
const alive = (c: CosmeticRef | null): c is CosmeticRef => {
  if (!c) return false;
  if (!c.expires_at) return true;
  const t = Date.parse(c.expires_at);
  return Number.isNaN(t) || t > Date.now();
};

/**
 * ของแต่งที่สวมอยู่ของผู้ใช้ 1 คน (คีย์ `cosmetics` ของ payload คอมเมนต์ไลฟ์ / การ์ดไรเดอร์ / หัวร้าน)
 * @returns null = ไม่ได้สวมอะไร (แสดงชื่อ/รูปแบบเดิม)
 */
export const normalizeUserCosmetics = (raw: any): UserCosmetics | null => {
  if (!raw || typeof raw !== 'object') return null;
  const nameColor = normalizeCosmeticRef(raw.name_color);
  const frame = normalizeCosmeticRef(raw.frame);
  const out: UserCosmetics = {
    name_color: nameColor?.kind === 'name_color' && alive(nameColor) ? nameColor : null,
    badges: arr(raw.badges)
      .map(normalizeCosmeticRef)
      .filter((b): b is CosmeticRef => b?.kind === 'badge' && alive(b))
      .slice(0, 5),
    frame: frame?.kind === 'frame' && alive(frame) ? frame : null,
  };
  return out.name_color || out.badges.length || out.frame ? out : null;
};

const normalizeOwnedCosmetic = (raw: any): OwnedCosmetic | null => {
  const base = normalizeCosmeticRef(raw);
  if (!base) return null;
  return {
    ...base,
    kind_label: typeof raw?.kind_label === 'string' && raw.kind_label ? raw.kind_label : 'ของแต่ง',
    given_at: str(raw?.given_at),
    permanent: raw?.permanent === true,
    expired: raw?.expired === true,
    revoked: raw?.revoked === true,
    usable: raw?.usable === true,
    equipped: raw?.equipped === true,
  };
};

const normalizeInventory = (raw: any): CosmeticInventory => ({
  items: arr(raw?.items)
    .map(normalizeOwnedCosmetic)
    .filter((c): c is OwnedCosmetic => c !== null),
  equipped: normalizeUserCosmetics(raw?.equipped),
  limits: { max_badges: Math.max(1, Math.floor(num(raw?.limits?.max_badges, 2))) },
});

const normalizePinStatus = (raw: any): GiftPinStatus => ({
  // server รุ่นเก่าไม่มีคีย์นี้ = ไม่ต้องใส่ PIN
  required: raw?.required === true,
  min_amount: Math.max(0, num(raw?.min_amount)),
  has_pin: raw?.has_pin === true,
  wallet_locked: raw?.wallet_locked === true,
});

export const normalizeGiftCatalog = (raw: any): GiftCatalog => ({
  items: arr(raw?.items)
    .map(normalizeGiftItem)
    .filter((g) => g.code !== '' && g.price_thb > 0),
  cosmetics: arr(raw?.cosmetics)
    .map(normalizeCosmeticCatalogItem)
    .filter((c): c is CosmeticCatalogItem => c !== null && c.price_thb > 0),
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
    cosmetic_recipient_percent: Math.max(0, Math.min(100, num(raw?.fee?.cosmetic_recipient_percent))),
  },
  wallet_balance: numOrNull(raw?.wallet_balance),
  enabled: raw?.enabled !== false,
  pin: normalizePinStatus(raw?.pin),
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
  cosmetic_kind: kindOf(raw?.cosmetic_kind ?? raw?.gift?.kind),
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
        cosmetic_kind: kindOf(raw?.cosmetic_kind),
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

/** ข้อความสั้นอธิบายรายการส่ง เช่น "🐋 ปลาวาฬ x2" / "💰 ทิป" / "👑 มงกุฎทอง" (ของแต่งไม่มีจำนวน) */
export const describeGiftSend = (g: GiftSend): string =>
  g.kind === 'tip' || !g.gift
    ? '💰 ทิป'
    : `${g.gift.emoji} ${g.gift.name_th}${!g.cosmetic_kind && g.quantity > 1 ? ` x${g.quantity}` : ''}`;

/** "ใช้ได้ 30 วัน" / "ถาวร" */
export const cosmeticDurationText = (days: number | null): string => (days ? `ใช้ได้ ${days} วัน` : 'ถาวร');

/** ป้ายชนิดของแต่งภาษาไทย */
export const cosmeticKindLabel = (kind: CosmeticKind): string =>
  kind === 'name_color' ? 'สีชื่อ' : kind === 'badge' ? 'ป้ายข้างชื่อ' : 'กรอบรูป';

/**
 * 🔐 ยอดนี้ต้องใส่ PIN ไหม (ตรงกับ GiftSettings::pinNeededFor — ยอด "เกิน" min_amount)
 * เทียบเป็นสตางค์ กันทศนิยมลอย
 */
export const giftPinNeeded = (pin: GiftPinStatus | null | undefined, total: number): boolean =>
  !!pin && pin.required && Math.round(total * 100) > Math.round(pin.min_amount * 100);

// =====================================================
// API
// =====================================================

const CATALOG_FAIL = 'โหลดรายการของขวัญไม่สำเร็จ ลองใหม่อีกครั้งนะ';
const TARGETS_FAIL = 'โหลดข้อมูลผู้รับทิปไม่สำเร็จ';
const SEND_FAIL = 'ส่งของขวัญไม่สำเร็จ ลองใหม่อีกครั้งนะ';
const RECEIVED_FAIL = 'โหลดของขวัญที่ได้รับไม่สำเร็จ';
const SENT_FAIL = 'โหลดของขวัญที่ส่งไปไม่สำเร็จ';
const WARDROBE_FAIL = 'โหลดตู้ของแต่งไม่สำเร็จ ลองใหม่อีกครั้งนะ';
const EQUIP_FAIL = 'เปลี่ยนของแต่งไม่สำเร็จ ลองใหม่อีกครั้งนะ';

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
  if (payload.pin) body.pin = payload.pin;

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

/** GET /gifts/cosmetics — 🏅 ตู้ของแต่งของฉัน */
export const getCosmeticInventory = async (): Promise<ApiResult<CosmeticInventory>> =>
  mapOk(await apiGet<any>('/gifts/cosmetics', undefined, { fallbackMessage: WARDROBE_FAIL }), WARDROBE_FAIL, normalizeInventory);

/** POST /gifts/cosmetics/{id}/equip — สวม (สีชื่อ/กรอบ = แทนชิ้นเดิม · ป้ายเต็มแล้ว = LIMIT_EXCEEDED) */
export const equipCosmetic = async (id: number): Promise<ApiResult<CosmeticInventory>> =>
  mapOk(await apiPost<any>(`/gifts/cosmetics/${Math.floor(id)}/equip`, {}, { fallbackMessage: EQUIP_FAIL }), EQUIP_FAIL, normalizeInventory);

/** POST /gifts/cosmetics/{id}/unequip — ถอด */
export const unequipCosmetic = async (id: number): Promise<ApiResult<CosmeticInventory>> =>
  mapOk(await apiPost<any>(`/gifts/cosmetics/${Math.floor(id)}/unequip`, {}, { fallbackMessage: EQUIP_FAIL }), EQUIP_FAIL, normalizeInventory);
