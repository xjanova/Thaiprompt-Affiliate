/**
 * Merchant API — ร้านค้าของฉัน (SellerOrderApiController, contract D-shop ส่วน merchant)
 *
 * - ไม่ใช่ร้าน = 403 NOT_A_SELLER · ร้านถูกระงับ/ปิด = 403 STORE_SUSPENDED (data.reason)
 * - ปุ่มที่แสดงได้ให้ดูจาก allowed_actions ของออเดอร์เสมอ
 * - ตั้งค่าไรเดอร์/หมุดจุดรับของของร้าน → เปิดเว็บ /seller/store/settings ผ่าน WebsiteButton
 */

import { apiGet, apiPost, type ApiResult } from './client';
import type { ShopPagination } from './shopApi';

export type SellerOrderFilter =
  | 'all'
  | 'to_confirm'
  | 'to_ship'
  | 'shipping'
  | 'delivered'
  | 'completed'
  | 'cancelled'
  | 'awaiting_payment'
  /** มีข้อความจากลูกค้าที่ร้านยังไม่อ่าน */
  | 'unread_chat';

/** boost_rider = เพิ่มโบนัส/เปลี่ยนขนาดของตอนยังรอไรเดอร์ · pickup_ready = แจ้งลูกค้าว่าพร้อมให้รับ · pickup_complete = ลูกค้ามารับแล้ว (ส่ง code) */
export type SellerOrderAction = 'confirm' | 'request_rider' | 'boost_rider' | 'ship' | 'deliver' | 'cancel' | 'pickup_ready' | 'pickup_complete';

export interface SellerSummary {
  /** null = บัญชีแอดมินที่ยังไม่มีร้าน */
  store: {
    id: number;
    name: string;
    slug: string | null;
    logo: string | null;
    is_verified: boolean;
    rider_delivery: boolean;
    status: string;
    is_active: boolean;
    has_pickup_location: boolean;
    rider_delivery_enabled: boolean;
  } | null;
  counts: {
    to_confirm: number;
    to_ship: number;
    shipping: number;
    awaiting_payment: number;
    rider_active: number;
  };
  sales: {
    today: number;
    month: number;
    month_net_earning: number;
    month_gp: number;
  };
}

/**
 * ยอดที่ร้านได้รับจริงจากออเดอร์ (ห้ามคำนวณเองในแอป — แสดงตามที่ server ส่ง)
 * net_payout = items_gross − platform_fee − vat_amount − referral_amount + shipping_income
 *              − store_discount_deduction − rider_cost_deduction
 */
export interface SellerOrderPayout {
  /** true = จ่ายแล้วตามนี้ · false = ประมาณการจากอัตราปัจจุบัน (ยังไม่แบ่งเงิน) */
  final: boolean;
  items_gross: number;
  platform_fee: number;
  vat_amount: number;
  referral_amount: number;
  /** ค่าส่งพัสดุที่ร้านได้รับ (ออเดอร์ไรเดอร์ = 0 ค่าส่งเป็นของไรเดอร์) */
  shipping_income: number;
  store_discount_deduction: number;
  /** โบนัสที่ร้านเติมให้ไรเดอร์ */
  rider_bonus: number;
  /** ค่าส่งที่ร้านออกแทนลูกค้า (ส่งฟรี) */
  delivery_subsidy: number;
  /** ส่วนลดค่าส่งจากคูปองของร้าน */
  store_shipping_discount: number;
  rider_cost_deduction: number;
  net_payout: number;
}

export interface SellerOrderListItem {
  id: number;
  order_number: string;
  status: string;
  status_label: string;
  payment_status: string;
  payment_method: string;
  payment_method_label: string;
  delivery_method: 'parcel' | 'express' | 'rider' | 'pickup' | null;
  customer_name: string;
  /** ตรา "ผ่านการอบรม" ของผู้ซื้อ (ห้องเรียน) ค่าดิบ — คีย์แบนคู่กับ customer_name · server รุ่นเก่าไม่ส่ง */
  customer_training_badge?: unknown;
  items_count: number;
  first_item: { product_name: string; product_image: string | null } | null;
  seller_total: number;
  /** ค่าสินค้าหลังหัก GP — ยังไม่ใช่เงินที่เข้าร้าน (ไม่รวมค่าส่งพัสดุ ไม่หักต้นทุนไรเดอร์) */
  seller_earning: number;
  /** ยอดที่ร้านได้รับจริงหลังแบ่งเงิน · null = ยังไม่แบ่งเงิน · server รุ่นเก่าไม่ส่ง */
  net_payout?: number | null;
  is_multi_seller: boolean;
  /** ข้อความจากลูกค้าที่ร้านยังไม่อ่าน (แชทออเดอร์) */
  unread_messages?: number;
  last_message_at?: string | null;
  created_at: string;
}

export interface SellerOrderDetail {
  order: {
    id: number;
    order_number: string;
    status: string;
    status_label: string;
    payment_status: string;
    payment_method: string;
    payment_method_label?: string;
    payment_status_label?: string;
    delivery_method: 'parcel' | 'express' | 'rider' | 'pickup' | null;
    /** มีสินค้าหลายร้าน — แสดงเฉพาะของร้านนี้ */
    is_multi_seller?: boolean;
    note: string | null;
    created_at: string;
    paid_at?: string | null;
    shipped_at?: string | null;
    delivered_at?: string | null;
    cancellation_reason?: string | null;
    [key: string]: unknown;
  };
  /** training_badge = ตรา "ผ่านการอบรม" ของผู้ซื้อ (ห้องเรียน · role buyer) ค่าดิบ — server รุ่นเก่าไม่ส่ง */
  customer: { name: string; training_badge?: unknown };
  /** เบอร์ถูกซ่อนเมื่อออเดอร์จบเกิน 7 วัน */
  shipping: {
    name: string;
    phone: string | null;
    full_address: string;
    latitude?: number | null;
    longitude?: number | null;
    notes?: string | null;
    [key: string]: unknown;
  } | null;
  items: Array<{
    id: number;
    product_id: number;
    product_name: string;
    /** สี/ขนาดที่ลูกค้าเลือก (2026-12-23) — ไม่มีตัวเลือก/server รุ่นเก่า = null หรือไม่มีคีย์ */
    variant_label?: string | null;
    product_image: string | null;
    quantity: number;
    unit_price: number;
    total: number;
    gp_rate: number;
    gp_amount: number;
    seller_earning: number;
    [key: string]: unknown;
  }>;
  totals: {
    items_total: number;
    discount: number;
    gp_amount: number;
    seller_earning: number;
    /** null = ออเดอร์หลายร้าน (ไม่แสดงค่าส่ง/ยอดรวมทั้งออเดอร์) */
    shipping_fee: number | null;
    order_total: number | null;
    /** ยอดที่ร้านได้รับจริง (server คิดด้วยสูตรเดียวกับตอนแบ่งเงิน) · null/ไม่มี = ออเดอร์ยกเลิก หรือ server รุ่นเก่า */
    payout?: SellerOrderPayout | null;
  };
  tracking: {
    tracking_number: string | null;
    shipping_provider: string | null;
    tracking_url: string | null;
    estimated_delivery_at: string | null;
  };
  /** ยังไม่เรียกไรเดอร์ = { status: 'not_requested', status_label } */
  rider: {
    status: string;
    status_label: string;
    job_id?: number;
    job_number?: string | null;
    /** verified = ไรเดอร์ยืนยันตัวตนแล้ว (ป้ายทอง) */
    rider?: {
      name: string | null;
      vehicle_type: string | null;
      vehicle_plate: string | null;
      phone: string | null;
      verified?: boolean;
      /** ตรา "ผ่านการอบรม" ของไรเดอร์ (ห้องเรียน) ค่าดิบ — server รุ่นเก่าไม่ส่ง */
      training_badge?: unknown;
    } | null;
    tracking_url?: string | null;
    /** ⏱️ เวลาถึงโดยประมาณ (นาที) — บอกไม่ได้/server รุ่นเก่า = null หรือไม่มีคีย์ */
    eta_minutes?: number | null;
    eta_target?: 'pickup' | 'dropoff' | null;
    delivered_at?: string | null;
  } | null;
  /** ผลการเลือกไรเดอร์ (ค่าดิบ — parsePickOutcome) เฉพาะคำตอบของ request_rider · ไม่ได้เลือก/server รุ่นเก่า = null หรือไม่มีคีย์ */
  pick_outcome?: unknown;
  tracking_history: Array<{
    id: number;
    status: string;
    title: string;
    description: string | null;
    location: string | null;
    tracked_at: string;
  }>;
  /** รับที่ร้าน (ค่าดิบ — ใช้ normalizeSellerPickup ก่อน · ไม่มีรหัสลูกค้า) · null/ไม่มี = ไม่ใช่รับที่ร้าน */
  pickup?: unknown;
  /** 📦 ส่งของด่วน (ค่าดิบ — ใช้ normalizeSellerExpress ก่อน) · null/ไม่มี = วิธีส่งอื่น */
  express?: unknown;
  allowed_actions: SellerOrderAction[];
  /** ปุ่มเรียกไรเดอร์ถูกซ่อนเพราะตั้งค่าร้านไม่พร้อม (ปิดส่งด้วยไรเดอร์/ยังไม่ปักหมุด/ร้านถูกระงับ) · null/ไม่มี = ไม่ติด */
  rider_request_blocked_reason?: string | null;
  /** ขนาดของ + โบนัสไรเดอร์ (2026-12-16) — null = ไม่ได้ส่งด้วยไรเดอร์ · server รุ่นเก่าไม่ส่งมา */
  rider_boost?: RiderBoostOptions | null;
  /** 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด (ค่าดิบ — normalizeCustomerLock) · null = ไม่ได้ล็อก / server เก่า */
  customer_rider_lock?: unknown;
  /** แชทกับลูกค้า — unread = ข้อความลูกค้าที่ร้านยังไม่อ่าน · can_send=false เมื่อออเดอร์ยกเลิก/คืนเงิน */
  chat?: { unread: number; can_send: boolean; last_message_at: string | null };
}

/** ขนาดของที่ร้านเลือกตอนเรียกไรเดอร์ (2026-12-16) */
export type RiderPackageSize = 'small' | 'medium' | 'large';

/**
 * ตัวเลือกขนาดของ + โบนัสไรเดอร์จาก server (ร้านค้า: rider_boost ในรายละเอียดออเดอร์ · ตลาดไทยพร้อม: rider_boost ในออเดอร์ฝั่งร้าน)
 * ตัวเลขเงินทั้งหมดมาจาก server — แอปไม่คำนวณเอง
 */
export interface RiderBoostOptions {
  package_size: RiderPackageSize | string;
  package_size_text: string;
  current_bonus: number;
  max_bonus: number;
  can_boost: boolean;
  boost_reason: string | null;
  /** มีงานรอไรเดอร์อยู่ → แสดงปุ่ม "เพิ่มโบนัส" */
  job_open: boolean;
  bonus_raise_count: number;
  sizes: Array<{ value: RiderPackageSize | string; label: string; suggested_bonus: number }>;
  /** ⚖️ น้ำหนักของ + ค่าของหนัก (2026-12-20 · server รุ่นเก่าไม่ส่งมา) */
  weight?: RiderWeightQuote | null;
}

/**
 * น้ำหนักของ + กติกาค่าของหนัก (RiderCargoService::shopQuote)
 * แอปใช้ free_kg/per_kg/min_bonus คำนวณตัวอย่างตอนร้านแก้น้ำหนัก — server ตรวจซ้ำตอนเรียกไรเดอร์ (HEAVY_SURCHARGE_REQUIRED)
 */
export interface RiderWeightQuote {
  item_count: number;
  /** น้ำหนักรวมจากข้อมูลสินค้า (กก.) */
  computed_weight_kg: number;
  /** สินค้าทุกชิ้นมีน้ำหนัก */
  weight_known: boolean;
  /** จำนวนสินค้าที่ไม่ทราบน้ำหนัก (ให้ร้านกรอกน้ำหนักรวมเอง) */
  missing_weight_count: number;
  /** น้ำหนักที่ร้านกรอกไว้แล้ว */
  entered_weight_kg: number | null;
  weight_kg: number | null;
  free_kg: number;
  per_kg: number;
  max_kg: number;
  min_bonus: number;
  surcharge: number;
  required_bonus: number;
  is_heavy: boolean;
  is_overweight: boolean;
  /** บังคับค่าของหนัก (ออเดอร์เงินพัก) — false = เตือนอย่างเดียว */
  enforced: boolean;
  /** ออเดอร์หักเงินร้านได้ (เงินพัก) = บังคับค่าของหนักเมื่อของหนัก · server รุ่นเก่าไม่ส่งมา */
  enforceable?: boolean;
  /** งบโบนัสสูงสุดจากรายได้ร้าน (บาทเต็ม) · null = ไม่บังคับ */
  budget_max?: number | null;
  /** รายได้ร้านไม่พอจ่ายค่าของหนัก (ตามน้ำหนักปัจจุบัน) — ข้อความเตือน · null = ไม่ติด */
  blocked_text?: string | null;
  warning: string | null;
  max_input_kg: number;
}

export interface SellerOrderActionBody {
  action: SellerOrderAction;
  /** ship */
  tracking_number?: string;
  /** ship — เลือกจาก getShippingProviders() */
  shipping_provider_id?: number;
  /** ship — หรือพิมพ์ชื่อขนส่งเอง */
  provider?: string;
  estimated_delivery_at?: string;
  /** cancel (บังคับ) — ข้อความเหตุผล */
  reason?: string;
  /** cancel — รหัสเหตุผลจาก /seller/decline-reasons (server รุ่นเก่าไม่อ่าน ใช้ reason อย่างเดียว) */
  reason_code?: string;
  /** request_rider / boost_rider — ขนาดของ (small|medium|large) */
  package_size?: string;
  /** request_rider / boost_rider — โบนัสรวมที่ต้องการ (บาท · ลดจากเดิมไม่ได้) */
  rider_bonus?: number;
  /** request_rider (2026-12-20) — น้ำหนักรวมที่ร้านกรอก (กก.) · ของหนักต้องตั้งโบนัส ≥ ค่าของหนัก */
  package_weight_kg?: number;
  /** request_rider (2026-12-19) — nearby = ยิงหาไรเดอร์ว่างใกล้ร้านทุกคน · rider = ให้สิทธิ์ pick_rider_id รับก่อน */
  rider_pick?: 'nearby' | 'rider';
  pick_rider_id?: number;
  /**
   * pickup_complete (บังคับ) — ข้อความดิบจากการสแกน QR (tp-pickup:...) หรือรหัส 6 หลักที่พิมพ์
   * ผิด = 422 PICKUP_CODE_INVALID (data.attempts_left) · ผิดเกินกำหนด = 429 PICKUP_CODE_INVALID (ล็อก 10 นาที)
   */
  code?: string;
}

export interface ShippingProvider {
  id: number;
  name: string;
  code?: string | null;
  logo?: string | null;
  tracking_url_template?: string | null;
  [key: string]: unknown;
}

/** GET /seller/summary — ใช้เช็คด้วยว่าเป็นร้านค้าหรือไม่ (403 NOT_A_SELLER) */
export const getSellerSummary = (): Promise<ApiResult<SellerSummary>> => apiGet<SellerSummary>('/seller/summary');

/** GET /seller/orders */
export const getSellerOrders = (
  params: { status?: SellerOrderFilter; page?: number; per_page?: number } = {}
): Promise<ApiResult<{ orders: SellerOrderListItem[]; pagination: ShopPagination; counts: Record<string, number> }>> =>
  apiGet('/seller/orders', params);

/** GET /seller/orders/{id} — ร้านอื่น = 404 ORDER_NOT_FOUND */
export const getSellerOrder = (orderId: number): Promise<ApiResult<SellerOrderDetail>> =>
  apiGet<SellerOrderDetail>(`/seller/orders/${orderId}`);

/**
 * POST /seller/orders/{id}/action → รายละเอียดออเดอร์ล่าสุด
 * 409 ACTION_NOT_ALLOWED (data.allowed_actions) · 422 ข้อความจากระบบไรเดอร์ (เช่น นอกพื้นที่)
 */
export const sellerOrderAction = (orderId: number, body: SellerOrderActionBody): Promise<ApiResult<SellerOrderDetail>> =>
  apiPost<SellerOrderDetail>(`/seller/orders/${orderId}/action`, body);

/** POST /seller/orders/{id}/tracking-history — อัปเดตสถานะพัสดุระหว่างทาง */
export const addSellerTrackingHistory = (
  orderId: number,
  body: { status: 'in_transit' | 'out_for_delivery'; description: string; location?: string }
): Promise<ApiResult<unknown>> => apiPost(`/seller/orders/${orderId}/tracking-history`, body);

// =====================================================
// 🛵 ไรเดอร์ของร้าน: เลือกไรเดอร์ตอนเรียก + คนโปรด + แบน (2026-12-19)
// =====================================================

/** คะแนนความน่าเชื่อถือจากระบบรายงานกลาง (null = ระบบยังไม่พร้อม) */
export interface PartyReputation {
  score: number;
  reports_total: number;
  by_category: Record<string, number>;
  level: 'good' | 'watch' | 'risk';
  label_th: string;
}

export type StoreRiderStatus = 'available' | 'busy' | 'far' | 'offline';

export interface StoreRiderCandidate {
  id: number;
  display_name: string;
  photo_url: string | null;
  verified: boolean;
  vehicle_label: string;
  vehicle_symbol?: string | null;
  plate_masked: string | null;
  hearts_total: number;
  rating: number | null;
  rating_count: number;
  completed_jobs: number;
  /** ระยะเส้นตรงจากร้าน (ปัด 0.1 กม.) */
  distance_km?: number | null;
  /** ⏱️ (2026-12-23) เวลาถึงร้านโดยประมาณ (นาที) — ไม่ว่าง/ไม่รู้/server รุ่นเก่า = null หรือไม่มีคีย์ */
  eta_to_pickup_minutes?: number | null;
  /** ตำแหน่งล่าสุดเก่ากี่นาที — 5 ขึ้นไปต้องเตือนร้าน */
  location_age_minutes?: number | null;
  /** คนที่ติดงาน น่าจะว่างในอีกกี่นาที */
  free_in_minutes?: number | null;
  /** คนว่างที่ใกล้ร้านที่สุด (มีได้คนเดียว) */
  is_nearest?: boolean;
  is_favorite: boolean;
  status?: StoreRiderStatus;
  status_label?: string;
  /** ว่างจริงตอนนี้ = เลือกได้ */
  selectable?: boolean;
  reputation: PartyReputation | null;
}

export interface StoreRiderCandidates {
  radius_km: number;
  /** ไรเดอร์ที่เลือกได้สิทธิ์รับก่อนกี่วินาที */
  lock_seconds: number;
  available_count: number;
  riders: StoreRiderCandidate[];
  /** 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรดไว้ (ค่าดิบ — แปลงด้วย normalizeCustomerLock) · null = ไม่ได้ล็อก */
  customer_lock?: unknown;
}

export interface StoreBannedRider extends StoreRiderCandidate {
  rider_user_id: number;
  reason: string | null;
  banned_at: string | null;
}

/** GET /seller/orders/{id}/rider-candidates — ไรเดอร์ว่างใกล้ร้าน + คนโปรด (คนโปรดขึ้นก่อน) */
export const getRiderCandidates = (orderId: number): Promise<ApiResult<StoreRiderCandidates>> =>
  apiGet<StoreRiderCandidates>(`/seller/orders/${orderId}/rider-candidates`);

/** GET /fresh-market/seller/orders/{id}/rider-candidates — ร้านตลาดไทยพร้อมเลือกไรเดอร์ (2026-12-20 · รูปแบบเดียวกับร้านค้า) */
export const getFmRiderCandidates = (orderId: number): Promise<ApiResult<StoreRiderCandidates>> =>
  apiGet<StoreRiderCandidates>(`/fresh-market/seller/orders/${orderId}/rider-candidates`);

/** GET /seller/riders — คนโปรด + ที่แบน */
export const getStoreRiders = (): Promise<ApiResult<{ favorites: StoreRiderCandidate[]; banned: StoreBannedRider[] }>> =>
  apiGet('/seller/riders');

/** POST /seller/riders/{id}/favorite */
export const setFavoriteRider = (riderId: number, favorite: boolean): Promise<ApiResult<{ rider_id: number; is_favorite: boolean }>> =>
  apiPost(`/seller/riders/${riderId}/favorite`, { favorite });

/** POST /seller/riders/{id}/ban — แบนแล้วไรเดอร์คนนั้นไม่ได้รับงานของร้านอีก (แอดมินเห็น) */
export const setBannedRider = (
  riderId: number,
  banned: boolean,
  reason?: string
): Promise<ApiResult<{ rider_id: number; is_banned: boolean }>> => apiPost(`/seller/riders/${riderId}/ban`, { banned, reason: reason || null });

/** GET /seller/shipping-providers */
export const getShippingProviders = (): Promise<ApiResult<ShippingProvider[]>> =>
  apiGet<ShippingProvider[]>('/seller/shipping-providers');

// =====================================================
// เช็คว่าเป็นร้านค้าหรือไม่ (cache ต่อ session)
// =====================================================

let sellerCache: { userId: number; isSeller: boolean; at: number } | null = null;
const SELLER_CACHE_MS = 5 * 60 * 1000;

/**
 * ผู้ใช้คนนี้มีร้านค้าหรือไม่ (ใช้ซ่อน/แสดงเมนู "ร้านของฉัน")
 * - 403 NOT_A_SELLER → false · STORE_SUSPENDED → true (ยังเป็นร้าน แค่ถูกระงับ)
 * - เน็ตหลุด → false (ไม่แสดงเมนู) แต่ไม่ cache เพื่อเช็คใหม่รอบหน้า
 */
export const checkIsSeller = async (userId: number, force: boolean = false): Promise<boolean> => {
  if (!force && sellerCache && sellerCache.userId === userId && Date.now() - sellerCache.at < SELLER_CACHE_MS) {
    return sellerCache.isSeller;
  }
  const result = await getSellerSummary();
  if (result.success) {
    sellerCache = { userId, isSeller: true, at: Date.now() };
    return true;
  }
  if (result.code === 'STORE_SUSPENDED') {
    sellerCache = { userId, isSeller: true, at: Date.now() };
    return true;
  }
  if (result.code === 'NOT_A_SELLER' || result.status === 403) {
    sellerCache = { userId, isSeller: false, at: Date.now() };
  }
  return false;
};

/** ล้าง cache (เรียกตอน logout) */
export const resetSellerCache = (): void => {
  sellerCache = null;
};
