/**
 * Shop API — สินค้า / ร้าน / ตะกร้า / ชำระเงิน / ที่อยู่ / คำสั่งซื้อของผู้ซื้อ (contract D-shop)
 *
 * - server cart เป็นข้อมูลหลัก: ทุกคำสั่งของตะกร้าคืนตะกร้าทั้งใบ → แอปแทน state ทั้งก้อน
 * - checkout: ส่ง Idempotency-Key ต่อการกดหนึ่งครั้ง (newIdempotencyKey())
 * - ไม่มี pv / commission ในข้อมูลสินค้าแล้ว (นโยบาย Google Play)
 */

import {
  apiDelete,
  apiGet,
  apiPost,
  apiPut,
  apiUpload,
  fileFromUri,
  newIdempotencyKey,
  type ApiResult,
  type Pagination,
} from './client';
import type { TpixPriceTag } from './tpixApi';
import type { CartExpressOption } from '@/utils/expressDelivery';

// =====================================================
// สินค้า / ร้าน
// =====================================================

export interface ProductStoreRef {
  id: number;
  name: string;
  slug: string | null;
  logo: string | null;
  is_verified: boolean;
  rider_delivery: boolean;
  /** 📦 ร้านส่งของด่วนได้ (server รุ่นเก่าไม่ส่ง) */
  express_delivery?: boolean;
}

export interface ShopProduct {
  id: number;
  name: string;
  slug: string | null;
  description: string | null;
  image: string | null;
  images: string[];
  price: number;
  /** true = ตัวเลือกราคาไม่เท่ากัน price คือราคาเริ่มต้น (server เก่าไม่ส่ง) */
  price_from?: boolean;
  original_price: number | null;
  discount_price: number | null;
  discount_percent: number | null;
  category: string | null;
  category_id: number | null;
  rating: number;
  review_count: number;
  sales_count: number;
  is_featured: boolean;
  stock_status: string | null;
  stock: number | null;
  in_stock: boolean;
  brand: string | null;
  is_virtual: boolean;
  /** true = ซื้อที่ร้านต้นทาง (affiliate_url) ไม่ใช่ใส่ตะกร้า */
  is_affiliate: boolean;
  affiliate_url: string | null;
  external_platform: string | null;
  can_add_to_cart: boolean;
  seller_id: number | null;
  store: ProductStoreRef | null;
  /** 🪙 ราคา TPIX ต่อชิ้นแบบตัวเลขล้วน เช่น "307.6924" (server เก่าไม่ส่ง · null = ซ่อน) */
  price_tpix?: string | null;
  /** 🪙 ป้ายราคา TPIX — แสดงด้วย <TpixPrice tpix={product.tpix} /> (null = ซ่อน) */
  tpix?: TpixPriceTag | null;
}

export interface ShopProductReview {
  id: number;
  rating: number;
  title: string | null;
  comment: string | null;
  reviewer: string;
  is_verified_purchase: boolean;
  seller_response: string | null;
  created_at: string;
}

export interface ShopProductDetail extends ShopProduct {
  description_full: string | null;
  attributes: Record<string, unknown> | unknown[] | null;
  weight: number | null;
  reviews: ShopProductReview[];
  store_detail: Record<string, unknown> | null;
  /** เหตุผลที่ซื้อไม่ได้ (null = ซื้อได้) */
  purchase_block_reason: string | null;
  /** ตัวเลือกสินค้า (สี/ขนาด) — null/ไม่มี = สินค้าไม่มีตัวเลือก */
  options?: ShopProductOptions | null;
  /** ตัวเลือกของสินค้าร้านต้นทาง (is_affiliate) — แต่ละแบบมีลิงก์ซื้อของตัวเองที่ variants[].url */
  outside_options?: ShopProductOptions | null;
}

export interface ShopProductOptionGroup {
  name: string;
  values: string[];
}

/** ตัวเลือกหนึ่งแบบ — ใส่ตะกร้าด้วย id นี้แทน id สินค้าหลัก */
export interface ShopProductVariant {
  id: number;
  values: string[];
  label: string;
  price: number;
  compare_at_price: number | null;
  sku: string | null;
  track_inventory: boolean;
  /** null = ไม่นับสต็อก */
  stock: number | null;
  buyable: boolean;
  reason: string | null;
  /** เฉพาะ outside_options: ลิงก์หน้าร้านต้นทางของแบบนี้ */
  url?: string | null;
}

export interface ShopProductOptions {
  groups: ShopProductOptionGroup[];
  variants: ShopProductVariant[];
  /** เหตุผลที่ซื้อไม่ได้ทั้งสินค้า (null = ดูที่แต่ละตัวเลือก) */
  block_reason: string | null;
}

export interface ShopCategory {
  id: number;
  name: string;
  slug: string;
  icon: string | null;
  image: string | null;
  /** ไอคอนทอง 3D ชุดเดียวกับเว็บหลัก */
  icon_key?: string;
  icon_image?: string | null;
  parent_id: number | null;
  products_count: number;
}

export interface ShopPagination extends Pagination {
  has_more: boolean;
}

export interface ProductListParams {
  category?: string | number;
  search?: string;
  store_id?: number;
  featured?: 1;
  sort?: 'created_at' | 'newest' | 'price' | 'name' | 'sales_count' | 'popular' | 'rating';
  order?: 'asc' | 'desc';
  per_page?: number;
  page?: number;
}

export interface StoreListItem {
  id: string;
  name: string;
  logo: string | null;
  rating: number;
  rating_count: number;
  isOfficial: boolean;
  isFeatured: boolean;
  productCount: number;
  rider_delivery: boolean;
  /** 📦 ร้านส่งของด่วนได้ (server รุ่นเก่าไม่ส่ง) */
  express_delivery?: boolean;
  /** ร้านเปิดรับออเดอร์อยู่ไหม (server รุ่นเก่าไม่ส่ง = ถือว่าเปิด) */
  is_open?: boolean;
}

/** เวลาเปิด-ปิดรายวัน (to < from = ข้ามเที่ยงคืน) · null = เปิด 24 ชม. */
export type StoreOpeningHours = Partial<Record<'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun', { open: boolean; from: string; to: string }>> | null;

export interface StoreDetail {
  id: number | string;
  store_id: number;
  name: string;
  slug: string | null;
  description: string | null;
  logo: string | null;
  banner: string | null;
  rating: number;
  rating_count: number;
  is_verified: boolean;
  isOfficial: boolean;
  isFeatured: boolean;
  product_count: number;
  follower_count: number;
  joinedAt: string | null;
  rider_delivery: boolean;
  /** 📦 ร้านส่งของด่วนได้ (server รุ่นเก่าไม่ส่ง) */
  express_delivery?: boolean;
  cod_available: boolean;
  /** เจ้าของร้านยืนยันตัวตนแล้ว (ป้ายทอง) — คนละเรื่องกับ is_verified ของร้าน */
  owner_verified?: boolean;
  /** ตรา "ผ่านการอบรม" ของร้าน (ห้องเรียน · role seller) ค่าดิบ — แปลงด้วย parseTrainingBadge ก่อนแสดง */
  training_badge?: unknown;
  /** ร้านเปิดรับออเดอร์อยู่ไหม (server รุ่นเก่าไม่ส่ง = ถือว่าเปิด) */
  is_open?: boolean;
  /** เหตุผลที่ร้านปิด (ข้อความไทยจาก server) */
  closed_reason?: string | null;
  opening_hours?: StoreOpeningHours;
  /** 🎨 หน้าร้านที่ผู้ขายจัดเอง (เทมเพลต 3 แบบ ชุดเดียวกับเว็บ) — server รุ่นเก่าไม่ส่ง/ส่ง null = ใช้หน้าร้านแบบเดิม */
  storefront?: StorefrontPayload | null;
  /** 🏅 ของแต่งเกียรติยศของเจ้าของร้าน (ค่าดิบ) — แปลงด้วย normalizeUserCosmetics (giftsApi) ก่อนแสดง */
  owner_cosmetics?: unknown;
}

/** เทมเพลตหน้าร้าน (ตรงกับ App\Support\Shop\StorefrontTemplates) */
export type StorefrontTemplateKey = 'royal_night' | 'fresh_cream' | 'gallery_minimal';

/** ส่วนของหน้าร้านที่แอปวาด (footer ไม่มาในแอป) */
export type StorefrontSectionKey =
  | 'header'
  | 'slider'
  | 'coupons'
  | 'categories'
  | 'featured_products'
  | 'promotion'
  | 'all_products'
  | 'reviews';

export interface StorefrontPalette {
  background: string;
  surface: string;
  card: string;
  border: string;
  text: string;
  text_muted: string;
  accent: string;
  accent_light: string;
  on_accent: string;
  success: string;
  sale: string;
}

export interface StorefrontCoupon {
  id: number;
  code: string;
  title: string;
  condition: string;
  type: string;
  expires_at?: string | null;
}

export interface StorefrontReview {
  id: number;
  name: string;
  rating: number;
  comment: string;
  verified: boolean;
  seller_response: string | null;
  created_at: string | null;
}

export interface StorefrontPayload {
  template: StorefrontTemplateKey | string;
  template_name: string;
  dark: boolean;
  palette: StorefrontPalette;
  colors: { primary: string; secondary: string; accent: string };
  sections: Array<{ key: StorefrontSectionKey | string; label: string }>;
  header: { cover: string | null; show_logo: boolean; show_name: boolean; show_description: boolean; show_stats: boolean };
  slides: Array<{ image: string; title: string | null; subtitle: string | null; link: string | null }>;
  promotion: { image: string | null; text: string | null; link: string | null } | null;
  coupons: StorefrontCoupon[];
  categories_title: string;
  categories: Array<{
    id: number;
    name: string;
    slug: string;
    icon: string | null;
    image: string | null;
    /** ไอคอนชุดของเทมเพลต (ภาพจาก ChatGPT) — ใช้ก่อน icon/image */
    icon_key?: string;
    icon_image?: string | null;
  }>;
  /** ไอคอนปุ่ม "ทั้งหมด" ของชุดเทมเพลต */
  categories_all_icon?: string | null;
  /** ไอคอนหัวข้อส่วน: coupons categories featured products reviews promotion follow chat verified shipping store flash */
  section_icons?: Partial<Record<string, string>>;
  featured_title: string;
  featured: ShopProduct[];
  reviews: {
    average: number;
    total: number;
    distribution_percent: Record<string, number> | number[];
    items: StorefrontReview[];
  } | null;
  is_following: boolean;
  /** ผู้ใช้คนนี้เป็นเจ้าของร้าน (ไม่แสดงปุ่มติดตาม) — server รุ่นแรกไม่ส่ง */
  is_owner?: boolean;
  contact: { href: string; label: string; icon: string } | null;
}

/** ร้านปิดอยู่จริงไหม (ไม่มีค่า = เปิด) */
export const isStoreClosed = (store: { is_open?: unknown } | null | undefined): boolean =>
  !!store && (store.is_open === false || store.is_open === 0 || store.is_open === '0');

/**
 * GET /mobile/stores?search=&page=&per_page= — ร้านที่เปิดอยู่และมีสินค้าทั้งหมด
 * data = StoreListItem[] · meta {current_page,last_page,total} (อาจอยู่ใน meta.meta หรือ meta.pagination)
 */
export const getStores = async (
  params: { search?: string; page?: number; per_page?: number } = {}
): Promise<ApiResult<{ stores: StoreListItem[]; page: number; lastPage: number; total: number }>> => {
  const clean: Record<string, unknown> = { page: params.page ?? 1, per_page: params.per_page ?? 20 };
  if (params.search?.trim()) clean.search = params.search.trim().slice(0, 100);
  const result = await apiGet<any>('/mobile/stores', clean, { fallbackMessage: 'โหลดรายชื่อร้านไม่สำเร็จ ลองใหม่นะ' });
  if (!result.success) return result;
  const list: StoreListItem[] = Array.isArray(result.data) ? result.data : Array.isArray(result.data?.data) ? result.data.data : [];
  const m: any = (result.meta as any)?.meta ?? (result.meta as any)?.pagination ?? result.meta ?? {};
  const page = Number(m.current_page) || clean.page as number;
  const lastPage = Number(m.last_page) || page;
  return { ...result, data: { stores: list, page, lastPage, total: Number(m.total) || list.length } };
};

/** รายการสินค้า — data = ShopProduct[], meta.pagination */
export const getProducts = async (
  params: ProductListParams = {}
): Promise<ApiResult<{ products: ShopProduct[]; pagination: ShopPagination | null }>> => {
  const result = await apiGet<ShopProduct[]>('/products', params as Record<string, unknown>);
  if (!result.success) return result;
  return {
    ...result,
    data: {
      products: Array.isArray(result.data) ? result.data : [],
      pagination: (result.meta?.pagination as ShopPagination) || null,
    },
  };
};

/** รายละเอียดสินค้า — 404 PRODUCT_NOT_FOUND */
export const getProduct = (id: number | string): Promise<ApiResult<ShopProductDetail>> =>
  apiGet<ShopProductDetail>(`/products/${id}`);

export const getProductCategories = (): Promise<ApiResult<ShopCategory[]>> =>
  apiGet<ShopCategory[]>('/products/categories');

export const getOfficialStores = (): Promise<ApiResult<StoreListItem[]>> =>
  apiGet<StoreListItem[]>('/mobile/stores/official');

export const getFeaturedStores = (): Promise<ApiResult<StoreListItem[]>> =>
  apiGet<StoreListItem[]>('/mobile/stores/featured');

/** 404 STORE_NOT_FOUND */
export const getStore = (storeId: number | string): Promise<ApiResult<StoreDetail>> =>
  apiGet<StoreDetail>(`/mobile/stores/${storeId}`);

/**
 * POST /mobile/stores/{id}/follow — ระบุสถานะที่ต้องการ (ไม่ใช่สลับ) กดซ้ำปลอดภัย
 * 422 CANNOT_FOLLOW_OWN_STORE = ร้านของตัวเอง
 */
export const setStoreFollow = (
  storeId: number | string,
  following: boolean
): Promise<ApiResult<{ following: boolean; follower_count: number }>> =>
  apiPost<{ following: boolean; follower_count: number }>(`/mobile/stores/${storeId}/follow`, { following }, {
    fallbackMessage: following ? 'ติดตามร้านไม่สำเร็จ ลองใหม่นะ' : 'เลิกติดตามไม่สำเร็จ ลองใหม่นะ',
  });

export const getStoreProducts = async (
  storeId: number | string,
  params: { page?: number; per_page?: number; search?: string; sort?: string; order?: 'asc' | 'desc'; category_id?: number } = {}
): Promise<ApiResult<{ products: ShopProduct[]; pagination: ShopPagination | null }>> => {
  const result = await apiGet<ShopProduct[]>(`/mobile/stores/${storeId}/products`, params);
  if (!result.success) return result;
  return {
    ...result,
    data: {
      products: Array.isArray(result.data) ? result.data : [],
      pagination: (result.meta?.pagination as ShopPagination) || null,
    },
  };
};

// =====================================================
// ตะกร้า
// =====================================================

/**
 * pickup = ลูกค้ามารับที่ร้านเอง (ค่าส่ง 0 ไม่ต้องใช้ที่อยู่) — server รุ่นเก่าไม่รู้จัก
 * express = 📦 ส่งของด่วน ผู้ซื้อเรียกคนส่งของเองหลังร้านเตรียมเสร็จ (2026-12-30)
 * rider = เฉพาะออเดอร์จากเครื่อง POS และออเดอร์เก่า สั่งผ่านแอปไม่ได้แล้ว
 */
export type DeliveryMethod = 'parcel' | 'express' | 'rider' | 'pickup';

/** จุดรับของที่ร้าน */
export interface StorePickupPoint {
  store_name: string;
  address: string;
  latitude: number | null;
  longitude: number | null;
  phone: string | null;
}

/** ร้านนี้เปิดให้มารับเองได้ไหม — server รุ่นเก่าไม่ส่งคีย์ = { available: false } */
export interface CartPickupOption {
  available: boolean;
  reason: string | null;
  point: StorePickupPoint | null;
}

export type OrderPickupStatus = 'awaiting_payment' | 'preparing' | 'ready' | 'picked_up' | 'cancelled';

/** ข้อมูลรับที่ร้านของออเดอร์ฝั่งผู้ซื้อ (null = ไม่ใช่รับที่ร้าน) */
export interface OrderPickup {
  point: StorePickupPoint | null;
  status: OrderPickupStatus | string;
  status_label: string;
  ready_at: string | null;
  picked_up_at: string | null;
  /** รหัส 6 หลักให้ร้าน — null จนกว่าจะชำระเงิน/พร้อมรับ */
  code: string | null;
  /** ข้อความใน QR "tp-pickup:{order_id}:{code}" */
  qr_payload: string | null;
}
/** tpix = เหรียญ TPIX (เชน 4289) — เสนอเฉพาะเมื่อ server เปิดรับ (GET /payment/methods หรือ /tpix/price) */
export type CheckoutPaymentMethod = 'wallet' | 'promptpay' | 'cod' | 'tpix';

export interface CartItem {
  id: number;
  product_id: number;
  name: string;
  image: string | null;
  unit_price: number;
  original_price: number | null;
  quantity: number;
  line_total: number;
  attributes: Record<string, unknown> | null;
  stock: number | null;
  max_quantity: number;
  is_available: boolean;
  unavailable_reason: string | null;
  store: { id: number; name: string } | null;
  /** 🪙 ราคา TPIX ต่อชิ้น (server เก่าไม่ส่ง · null = ซ่อน) */
  price_tpix?: string | null;
  tpix?: TpixPriceTag | null;
}

export interface CartStoreGroup {
  key: string;
  store_id: number | null;
  store_name: string;
  items_count: number;
  subtotal: number;
  delivery_method: DeliveryMethod;
  shipping_fee: number;
  parcel_fee: number;
  discount: number;
  /** VAT ที่บวกเพิ่มตอนชำระ — server ปัจจุบันส่ง 0 เสมอ (ราคาร้านที่จด VAT รวม VAT แล้ว) */
  vat: number;
  /** VAT ที่รวมอยู่ในราคาและค่าส่งของร้านนี้แล้ว · ร้านไม่จด VAT หรือ server รุ่นเก่า = 0 */
  vat_included: number;
  total: number;
  rider: CartRiderQuote;
  /** รับที่ร้าน — server รุ่นเก่าไม่ส่ง = ใช้ไม่ได้ */
  pickup: CartPickupOption;
  /** 📦 ส่งของด่วน — server รุ่นเก่าไม่ส่ง = ใช้ไม่ได้ */
  express: CartExpressOption;
  cod: { available: boolean; reason: string | null; limit: number | null };
  /** ร้านนี้มีสินค้าที่ต้องจัดส่ง (ไม่ใช่ดิจิทัลล้วน) — server รุ่นเก่าไม่ส่ง */
  has_physical?: boolean;
}

/** ค่าส่งไรเดอร์ของร้านหนึ่ง (fee = ที่ผู้ซื้อจ่ายจริง) — key ใหม่ของไรเดอร์รอบ 2 เป็นค่าว่างได้ (server เก่า) */
export interface CartRiderQuote {
  available: boolean;
  reason: string | null;
  /** ค่าส่งที่ผู้ซื้อจ่าย (= buyer_fee) */
  fee: number | null;
  distance_km: number | null;
  estimated_minutes: number | null;
  /** ⏱️ ช่วงเวลาที่จะได้ของ (นาที) = เตรียมของ + ไรเดอร์ไปร้าน + วิ่งส่ง — server รุ่นเก่าไม่ส่ง */
  prep_minutes?: number | null;
  rider_to_shop_minutes?: number | null;
  eta_min_minutes?: number | null;
  eta_max_minutes?: number | null;
  /** ค่าส่งเต็ม (ก่อนร้านช่วยจ่าย) */
  fee_full: number | null;
  /** วิธีคิดระยะ: valhalla | google = ตามถนนจริง · haversine = เส้นตรง × ตัวคูณ */
  distance_source: string | null;
  /** เส้นทาง (encoded polyline ความละเอียด 6) */
  route_polyline: string | null;
  rider_earnings: number | null;
  /** โบนัสที่ร้านให้ไรเดอร์เพิ่ม (หักจากรายได้ร้าน) */
  shop_bonus: number | null;
  /** ส่วนที่ร้านช่วยจ่ายค่าส่งแทนผู้ซื้อ */
  shop_subsidy: number | null;
  /** ไรเดอร์ได้รับทั้งหมด = rider_earnings + shop_bonus */
  rider_total: number | null;
  /** ค่าบวกช่วงดึก/ช่วงเร่งด่วน */
  surcharge: number | null;
  /** ร้านออกค่าส่งให้ทั้งหมด (ผู้ซื้อจ่าย 0) */
  free_delivery: boolean;
  /** ร้านช่วยออกค่าส่งได้ไม่เต็มที่ตั้งไว้ (เกินรายได้ร้านจากออเดอร์นี้) → ผู้ซื้อจ่ายส่วนที่เหลือ (C1/B9) */
  subsidy_capped: boolean;
  /** โบนัสไรเดอร์ถูกลดลงด้วยเหตุผลเดียวกัน (ฝั่งร้านเท่านั้น ไม่ต้องแจ้งผู้ซื้อ) */
  bonus_capped: boolean;
}

export interface Cart {
  cart_id: number | null;
  items: CartItem[];
  stores: CartStoreGroup[];
  address: { id: number; recipient_name: string; full_address: string; has_location: boolean } | null;
  delivery_method: DeliveryMethod;
  coupon: { code: string; store_id: number | null; discount_type: string; discount: number } | null;
  coupon_error: { code: string; message: string } | null;
  summary: {
    items_count: number;
    available_items_count: number;
    unavailable_count: number;
    subtotal: number;
    shipping_fee: number;
    discount: number;
    /** อัตรา VAT (%) ของร้านที่จด VAT · 0 = ไม่มี VAT */
    vat_rate: number;
    /** VAT ที่บวกเพิ่มตอนชำระ — server ปัจจุบันส่ง 0 เสมอ */
    vat: number;
    /** VAT ที่รวมอยู่ในยอดชำระแล้ว (เฉพาะร้านที่จด VAT) */
    vat_included: number;
    grand_total: number;
    free_shipping_threshold: number | null;
    amount_to_free_shipping: number | null;
    rider_available: boolean;
    /** 📦 ทุกร้านที่มีของต้องส่งเลือกส่งของด่วนได้ */
    express_available: boolean;
    /** server รู้จัก "ส่งของด่วน" — false = server รุ่นเก่า ซ่อนตัวเลือก */
    express_supported: boolean;
    /** ค่าเรียกคนส่งของต่อหนึ่งร้าน (จ่ายตอนเรียก ไม่รวมในยอดนี้) */
    express_call_fee: number;
    /** ทุกร้านในตะกร้า (ที่มีของจริง) เปิดรับที่ร้าน — server รุ่นเก่าไม่ส่ง = false */
    pickup_available: boolean;
    /** server รู้จัก "รับที่ร้าน" (ส่งคีย์ pickup_available มา) — false = server รุ่นเก่า ซ่อนตัวเลือก */
    pickup_supported: boolean;
    cod_available: boolean;
    /** 🪙 false = ตะกร้านี้จ่ายด้วย TPIX ไม่ได้ (มีสินค้า Lazada) · undefined = server รุ่นเก่า */
    tpix_payable?: boolean;
  };
}

export interface CartQuery {
  address_id?: number;
  delivery_method?: DeliveryMethod;
  coupon_code?: string;
}

export const getCart = (query: CartQuery = {}): Promise<ApiResult<Cart>> =>
  apiGet<Cart>('/cart', query as Record<string, unknown>);

/** 409 PRODUCT_UNAVAILABLE / OUT_OF_STOCK (data.available), 422 AFFILIATE_PRODUCT */
export const addCartItem = (
  productId: number,
  quantity: number = 1,
  attributes?: Record<string, unknown>
): Promise<ApiResult<Cart>> =>
  apiPost<Cart>('/cart/items', { product_id: productId, quantity, ...(attributes ? { attributes } : {}) });

/** quantity 0 = ลบ */
export const updateCartItem = (itemId: number, quantity: number): Promise<ApiResult<Cart>> =>
  apiPut<Cart>(`/cart/items/${itemId}`, { quantity });

export const removeCartItem = (itemId: number): Promise<ApiResult<Cart>> =>
  apiDelete<Cart>(`/cart/items/${itemId}`);

export const clearCart = (): Promise<ApiResult<Cart>> => apiDelete<Cart>('/cart');

/** 422 COUPON_INVALID */
export const applyCartPromo = (
  code: string,
  options: { address_id?: number; delivery_method?: DeliveryMethod } = {}
): Promise<ApiResult<Cart>> => apiPost<Cart>('/cart/promo', { code, ...options });

// =====================================================
// Checkout + ชำระเงิน
// =====================================================

export interface CheckoutBody {
  payment_method: CheckoutPaymentMethod;
  /** ไม่ส่ง = ใช้ที่อยู่หลัก */
  address_id?: number;
  delivery_method?: DeliveryMethod;
  coupon_code?: string;
  note?: string;
  /** ยอดรวมที่ผู้ซื้อเห็นตอนกดยืนยัน — server คิดได้มากกว่านี้ = 409 PRICE_CHANGED (ไม่ตัดเงิน) */
  expected_total?: number;
}

export interface PaymentInstruction {
  transaction_id: string;
  order_id: number;
  status: 'pending' | 'processing' | 'completed' | 'failed' | 'cancelled' | 'error' | string;
  /** ยอดมีเศษสตางค์เฉพาะตัว — ต้องแสดงตรงทุกหลัก (PriceText decimals={2}) */
  amount: number;
  currency: string;
  payment_method: string;
  expired_at: string | null;
  /** data URI ของ QR */
  qr_code: string | null;
  qr_code_url: string | null;
  ref_no: string | null;
  promptpay: { account_name: string; promptpay_id: string } | null;
  message?: string;
  /** หน้าจ่ายบนเว็บ (TPIX = pay_url) */
  redirect_url?: string | null;
  /**
   * 🪙 ใบเสนอยอดเหรียญ TPIX (payment_method = 'tpix') — ข้อมูลดิบจาก server
   * ใช้ normalizeTpixPayment() จาก tpixApi ก่อนใช้เสมอ
   */
  tpix?: unknown;
}

export interface CheckoutResult {
  checkout_id: string;
  orders: ShopOrder[];
  order_ids: number[];
  total_amount: number;
  payment_method: CheckoutPaymentMethod;
  payment_status: 'paid' | 'cod' | 'pending';
  payments: PaymentInstruction[];
  wallet_balance?: number;
}

/**
 * POST /cart/checkout — 1 ร้าน = 1 ออเดอร์
 * idempotencyKey: สร้างครั้งเดียวต่อการกด (เก็บใน useRef) แล้วส่งซ้ำตอน retry
 */
export const checkout = (body: CheckoutBody, idempotencyKey: string = newIdempotencyKey()): Promise<ApiResult<CheckoutResult>> =>
  apiPost<CheckoutResult>('/cart/checkout', body, { headers: { 'Idempotency-Key': idempotencyKey } });

export interface PaymentStatus {
  status: 'pending' | 'processing' | 'completed' | 'failed' | 'cancelled' | 'expired' | string;
  status_label?: string;
  amount?: number;
  expired_at?: string | null;
  /** QR หมดอายุแล้ว (ขอ QR ใหม่ด้วย payOrder) */
  is_expired?: boolean;
  order?: { id: number; order_number: string; status: string; payment_status: string } | null;
  [key: string]: unknown;
}

/** poll สถานะการชำระเงิน */
export const getPaymentStatus = (transactionId: string): Promise<ApiResult<PaymentStatus>> =>
  apiGet<PaymentStatus>(`/payment/${encodeURIComponent(transactionId)}/status`);

/** วิธีชำระเงินที่ระบบเปิดใช้งาน (ใช้เช็คว่าพร้อมเพย์เปิดอยู่ไหม) */
export interface PaymentMethodInfo {
  id: string;
  name?: string;
  enabled?: boolean;
  [key: string]: unknown;
}

export const getPaymentMethods = (): Promise<ApiResult<{ methods: PaymentMethodInfo[] }>> =>
  apiGet<{ methods: PaymentMethodInfo[] }>('/payment/methods');

/**
 * ขอ QR ใหม่ / เปลี่ยนไปจ่ายด้วยกระเป๋าเงิน / ออกยอดเหรียญ TPIX — 409 ALREADY_PAID / COD_ORDER / ORDER_NOT_PAYABLE
 * tpix: data.tpix = ใบเสนอยอด (normalizeTpixPayment) · ใบเดิมยังไม่หมดเวลา = server คืนใบเดิม
 */
export const payOrder = (
  orderId: number,
  paymentMethod: 'promptpay' | 'wallet' | 'bank_transfer' | 'tpix'
): Promise<ApiResult<PaymentInstruction & { order: { id: number; status: string; payment_status: string } }>> =>
  apiPost('/payment/order', { order_id: orderId, payment_method: paymentMethod });

// =====================================================
// ที่อยู่
// =====================================================

export interface Address {
  id: number;
  recipient_name: string;
  phone_number: string;
  address_line_1: string;
  address_line_2: string | null;
  sub_district: string | null;
  district: string | null;
  province: string;
  postal_code: string;
  country: string | null;
  latitude: number | null;
  longitude: number | null;
  /** ส่งด้วยไรเดอร์ต้อง true */
  has_location: boolean;
  notes: string | null;
  is_default: boolean;
  full_address: string;
  updated_at: string;
}

export interface AddressInput {
  recipient_name: string;
  phone_number: string;
  address_line_1: string;
  /** ช่องไม่บังคับ: ตอนแก้ไขส่ง null = ลบค่าเดิม (ไม่ส่งคีย์ = คงค่าเดิมไว้) */
  address_line_2?: string | null;
  sub_district?: string | null;
  district?: string | null;
  province: string;
  /** 5 หลัก */
  postal_code: string;
  country?: string;
  /** ต้องส่งคู่กับ longitude · ตอนแก้ไขส่ง null ทั้งคู่ = ลบหมุดเดิม (ไม่ส่งคีย์ = คงหมุดเดิม) */
  latitude?: number | null;
  longitude?: number | null;
  notes?: string | null;
  is_default?: boolean;
}

export const getAddresses = (): Promise<ApiResult<Address[]>> => apiGet<Address[]>('/addresses');

/** 422 ADDRESS_LIMIT (20) */
export const createAddress = (input: AddressInput): Promise<ApiResult<Address>> => apiPost<Address>('/addresses', input);

export const updateAddress = (id: number, input: Partial<AddressInput>): Promise<ApiResult<Address>> =>
  apiPut<Address>(`/addresses/${id}`, input);

export const deleteAddress = (id: number): Promise<ApiResult<unknown>> => apiDelete(`/addresses/${id}`);

export const setDefaultAddress = (id: number): Promise<ApiResult<Address>> => apiPost<Address>(`/addresses/${id}/default`, {});

// =====================================================
// คำสั่งซื้อของผู้ซื้อ
// =====================================================

export type ShopOrderStatus =
  | 'pending'
  | 'paid'
  | 'processing'
  | 'shipped'
  | 'delivered'
  | 'completed'
  | 'cancelled'
  | 'refunded';

export interface ShopOrderListItem {
  id: number;
  order_number: string;
  status: ShopOrderStatus;
  status_label: string;
  payment_status: string;
  payment_method: string;
  delivery_method: DeliveryMethod | null;
  total_amount: number;
  items_count: number;
  first_item: { product_name: string; product_image: string | null } | null;
  has_unread_messages: boolean;
  last_message_at: string | null;
  created_at: string;
}

export interface ShopOrderItem {
  id: number;
  product_id: number;
  product_name: string;
  product_image: string | null;
  attributes: Record<string, unknown> | null;
  quantity: number;
  price: number;
  unit_price: number;
  subtotal: number;
  discount: number;
  total: number;
  status: string;
  can_review: boolean;
}

/**
 * สรุปงานไรเดอร์ของออเดอร์
 * ยังไม่เรียกไรเดอร์ = { status: 'not_requested', status_label } (ไม่มีคีย์อื่น)
 */
export interface ShopOrderRider {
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
  /** หน้าติดตามสด /taladsod/track/{token} — มีเฉพาะระหว่างงานยังไม่จบ */
  tracking_url?: string | null;
  /** ⏱️ เวลาถึงโดยประมาณ (นาที) — บอกไม่ได้/server รุ่นเก่า = null หรือไม่มีคีย์ */
  eta_minutes?: number | null;
  eta_target?: 'pickup' | 'dropoff' | null;
  delivered_at?: string | null;
}

export interface ShopOrder {
  id: number;
  order_number: string;
  checkout_group: string | null;
  status: ShopOrderStatus;
  status_label: string;
  payment_status: string;
  payment_status_label: string;
  payment_method: string;
  payment_method_label: string;
  delivery_method: DeliveryMethod | null;
  store: { id: number; name: string; logo?: string | null } | null;
  subtotal: number;
  shipping_fee: number;
  discount: number;
  /** VAT ที่บวกเพิ่มตอนชำระ (เฉพาะออเดอร์เก่า) · server รุ่นเก่าไม่ส่ง */
  vat?: number;
  /** VAT ที่อยู่ในราคาและค่าส่งแล้ว (ร้านจด VAT) · server รุ่นเก่าไม่ส่ง */
  vat_included?: number;
  /** อัตรา VAT (%) ของออเดอร์นี้ */
  vat_rate?: number;
  total_amount: number;
  currency: string;
  shipping: {
    name: string;
    phone: string | null;
    address: string;
    address_line_2: string | null;
    subdistrict: string | null;
    district: string | null;
    province: string | null;
    postal_code: string | null;
    full_address: string;
    latitude: number | null;
    longitude: number | null;
    notes: string | null;
  } | null;
  items: ShopOrderItem[];
  note: string | null;
  tracking_number: string | null;
  shipping_provider: string | null;
  tracking_url: string | null;
  rider: ShopOrderRider | null;
  /** รับที่ร้าน (ค่าดิบ — ใช้ normalizeOrderPickup ก่อน) · null/ไม่มี = ไม่ใช่รับที่ร้าน หรือ server รุ่นเก่า */
  pickup?: unknown;
  /** 📦 ส่งของด่วน (ค่าดิบ — ใช้ normalizeOrderExpress ก่อน) · null/ไม่มี = ไม่ได้เลือกส่งของด่วน หรือ server รุ่นเก่า */
  express?: unknown;
  can_cancel: boolean;
  /** ร้านเตรียมของช้าเกิน 45 นาที / หาไรเดอร์ไม่ได้เกิน 30 นาที → ผู้ซื้อยกเลิกเองได้ (server เก่าไม่ส่ง) */
  buyer_can_cancel?: boolean;
  /** ข้อความไทยอธิบายเหตุผลที่ยกเลิกได้ */
  buyer_cancel_note?: string | null;
  can_pay: boolean;
  can_confirm_received: boolean;
  cancellation_reason: string | null;
  created_at: string;
  paid_at: string | null;
  shipped_at: string | null;
  delivered_at: string | null;
  cancelled_at: string | null;
  /** QR ที่ยังรอชำระ (เฉพาะ GET /orders/{id}) */
  payment?: PaymentInstruction | null;
  /** 💛 (2026-12-20) ไรเดอร์คนโปรดที่ล็อกไว้ตอนสั่ง (ค่าดิบ — normalizeCustomerLock) · null = ไม่ได้ล็อก / server เก่า */
  customer_rider_lock?: unknown;
  /** 💛 ไรเดอร์ที่ส่งถึงมือแล้ว → ปุ่มคนโปรด (ค่าดิบ — normalizeDeliveredFavorite) */
  favorite_rider?: unknown;
}

export interface ShopOrderTracking {
  order_number: string;
  status: ShopOrderStatus;
  status_label: string;
  delivery_method: DeliveryMethod | null;
  tracking_number: string | null;
  tracking_url: string | null;
  shipping_provider: string | null;
  rider: ShopOrderRider | null;
  estimated_delivery_at: string | null;
  shipped_at: string | null;
  delivered_at: string | null;
  history: Array<{
    id: number;
    status: string;
    title: string;
    description: string | null;
    location: string | null;
    tracking_number: string | null;
    shipping_provider: string | null;
    tracked_at: string;
  }>;
}

export const getMyOrders = (
  params: { status?: ShopOrderStatus | 'all'; page?: number; per_page?: number } = {}
): Promise<ApiResult<{ orders: ShopOrderListItem[]; pagination: ShopPagination }>> =>
  apiGet<{ orders: ShopOrderListItem[]; pagination: ShopPagination }>('/orders', params);

export const getMyOrder = (orderId: number): Promise<ApiResult<ShopOrder>> => apiGet<ShopOrder>(`/orders/${orderId}`);

/**
 * 409 ACTION_NOT_ALLOWED / REFUND_FAILED
 * result.meta.refunded = true เมื่อคืนเงินเข้ากระเป๋าแล้ว (result.message บอกผู้ใช้ได้เลย)
 */
export const cancelMyOrder = (orderId: number, reason?: string): Promise<ApiResult<ShopOrder>> =>
  apiPost<ShopOrder>(`/orders/${orderId}/cancel`, reason ? { reason } : {});

/**
 * 📦 ส่งของด่วน: เรียกคนส่งของให้ออเดอร์นี้ — ล็อกค่าเรียกจากกระเป๋า เรียกซ้ำ = ได้งานเดิม ไม่ตัดเงินซ้ำ
 * 422 INSUFFICIENT_BALANCE (data.shortfall) · 409 ACTION_NOT_ALLOWED
 */
export const callOrderCourier = (
  orderId: number,
  input: { weight: string; vehicle: string; note?: string }
): Promise<ApiResult<ShopOrder>> => apiPost<ShopOrder>(`/orders/${orderId}/courier`, input);

/** delivered → completed */
export const confirmOrderReceived = (orderId: number): Promise<ApiResult<ShopOrder>> =>
  apiPost<ShopOrder>(`/orders/${orderId}/confirm-received`, {});

export const getOrderTracking = (orderId: number): Promise<ApiResult<ShopOrderTracking>> =>
  apiGet<ShopOrderTracking>(`/orders/${orderId}/tracking`);

// =====================================================
// แชทกับร้านในออเดอร์
// =====================================================

export interface ShopOrderMessage {
  id: number;
  sender_type: 'customer' | 'seller' | 'admin' | string;
  sender_name: string | null;
  sender_avatar: string | null;
  message: string | null;
  attachment: string | null;
  attachment_type: string | null;
  is_system_message: boolean;
  is_mine: boolean;
  created_at: string;
}

/** ข้อความล่าสุดก่อน (เรียงใหม่ → เก่า) */
export const getOrderMessages = (
  orderId: number,
  params: { page?: number; per_page?: number } = {}
): Promise<ApiResult<{ messages: ShopOrderMessage[]; pagination: Pagination }>> =>
  apiGet<{ messages: ShopOrderMessage[]; pagination: Pagination }>(`/orders/${orderId}/messages`, params);

/** clientMessageId = รหัสข้อความของแอป — ส่งใหม่หลังเน็ตหลุดด้วยรหัสเดิม server คืนข้อความเดิม ไม่สร้างซ้ำ */
export const sendOrderMessage = (
  orderId: number,
  message: string,
  clientMessageId?: string
): Promise<ApiResult<ShopOrderMessage>> => {
  const form = new FormData();
  form.append('message', message);
  if (clientMessageId) form.append('client_message_id', clientMessageId);
  return apiUpload<ShopOrderMessage>(`/orders/${orderId}/messages`, form);
};

/** รีวิวสินค้าในออเดอร์ (multipart) — 409 ALREADY_REVIEWED */
export const reviewOrderItem = (
  orderId: number,
  itemId: number,
  input: { rating: number; comment: string; title?: string; imageUris?: string[] }
): Promise<ApiResult<unknown>> => {
  const form = new FormData();
  form.append('rating', String(input.rating));
  form.append('comment', input.comment);
  if (input.title) form.append('title', input.title);
  (input.imageUris || []).slice(0, 5).forEach((uri, index) => {
    form.append('images[]', fileFromUri(uri, `review-${index + 1}`) as unknown as Blob);
  });
  return apiUpload(`/orders/${orderId}/items/${itemId}/review`, form);
};
