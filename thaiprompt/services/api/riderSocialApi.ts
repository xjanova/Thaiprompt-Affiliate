/**
 * Rider Social API — หัวใจ / ไรเดอร์คนโปรด / ไรเดอร์ใกล้ฉัน / ล็อกเรียก (ไรเดอร์รอบ 2)
 *
 *   GET  /riders/nearby?lat=&lng=     → { riders: NearbyRider[], radius_km, fuzz_m, lock_min_hearts }
 *   GET  /riders/favorites            → { riders: FavoriteRider[], lock_min_hearts }
 *   GET  /riders/{id}                 → { rider: PersonCard + {completed_jobs, joined_at} }
 *   POST /orders/{source}/{id}/heart  → { hearts_from_me, hearts_total, can_lock, already }  (409 HEART_NOT_ALLOWED)
 *
 * หลักการ
 *   - พิกัดไรเดอร์ที่ได้มาเป็นแบบ "คลาดเคลื่อนตั้งใจ" (~200 ม.) จาก server แล้ว แอปห้ามพยายามหาตำแหน่งจริง
 *   - สิทธิ์ล็อกเรียก (can_lock) ตัดสินที่ server — แอปแค่แสดง และส่ง preferred_rider_id ตอนสั่ง
 *   - พิกัดของผู้ซื้อส่งแค่ทศนิยม 4 ตำแหน่ง (~11 ม.) พอสำหรับหาไรเดอร์ใกล้ๆ
 */

import { apiGet, apiPost, num, type ApiResult } from './client';
import { normalizePersonCard, type HandoverSource, type PersonCard } from './handoverApi';

// =====================================================
// Types
// =====================================================

export interface NearbyRider extends PersonCard {
  approx_latitude: number;
  approx_longitude: number;
  /** ระยะโดยประมาณ (กม. ทศนิยม 1) */
  distance_km: number | null;
  status: 'available' | 'busy';
  is_favorite: boolean;
}

export interface FavoriteRider extends PersonCard {
  online: boolean;
  last_order_at: string | null;
}

export interface NearbyRidersResult {
  riders: NearbyRider[];
  radius_km: number;
  fuzz_m: number;
  lock_min_hearts: number;
}

export interface FavoriteRidersResult {
  riders: FavoriteRider[];
  lock_min_hearts: number;
}

export interface RiderProfile extends PersonCard {
  completed_jobs: number | null;
  joined_at: string | null;
}

export interface HeartResult {
  hearts_from_me: number;
  hearts_total: number;
  can_lock: boolean;
  /** ให้หัวใจออเดอร์นี้ไปแล้วก่อนหน้า (กดซ้ำ) */
  already: boolean;
}

/** ค่าเริ่มต้นของเกณฑ์หัวใจขั้นต่ำ (server ส่งค่าจริงมาทุกครั้ง) */
export const DEFAULT_LOCK_MIN_HEARTS = 11;

// =====================================================
// แปลงข้อมูล
// =====================================================

const str = (value: unknown): string | null => (typeof value === 'string' && value.length > 0 ? value : null);
const bool = (value: unknown): boolean => value === true || value === 1 || value === '1';

const validCoord = (lat: number, lng: number): boolean =>
  Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 && !(lat === 0 && lng === 0);

const normalizeNearby = (raw: any): NearbyRider | null => {
  const card = normalizePersonCard(raw, 'rider');
  if (!card) return null;
  const lat = Number(raw?.approx_latitude);
  const lng = Number(raw?.approx_longitude);
  if (!validCoord(lat, lng)) return null;
  const distance = raw?.distance_km === null || raw?.distance_km === undefined ? null : num(raw.distance_km, NaN);
  return {
    ...card,
    approx_latitude: lat,
    approx_longitude: lng,
    distance_km: distance !== null && Number.isFinite(distance) ? distance : null,
    status: raw?.status === 'busy' ? 'busy' : 'available',
    is_favorite: bool(raw?.is_favorite),
  };
};

const normalizeFavorite = (raw: any): FavoriteRider | null => {
  const card = normalizePersonCard(raw, 'rider');
  if (!card) return null;
  return { ...card, online: bool(raw?.online), last_order_at: str(raw?.last_order_at) };
};

const lockMin = (value: unknown): number => {
  const n = Math.round(num(value, DEFAULT_LOCK_MIN_HEARTS));
  return n > 0 ? n : DEFAULT_LOCK_MIN_HEARTS;
};

const mapResult = <A, B>(result: ApiResult<A>, fn: (data: A) => B): ApiResult<B> =>
  result.success ? { ...result, data: fn(result.data) } : result;

// =====================================================
// API
// =====================================================

/** GET /riders/nearby — พิกัดของผู้ซื้อปัดเหลือ 4 ตำแหน่ง */
export const getNearbyRiders = async (lat: number, lng: number): Promise<ApiResult<NearbyRidersResult>> =>
  mapResult(
    await apiGet<any>('/riders/nearby', { lat: Number(lat.toFixed(4)), lng: Number(lng.toFixed(4)) }),
    (raw) => ({
      riders: (Array.isArray(raw?.riders) ? raw.riders : [])
        .map(normalizeNearby)
        .filter((r: NearbyRider | null): r is NearbyRider => r !== null),
      radius_km: num(raw?.radius_km, 3),
      fuzz_m: num(raw?.fuzz_m, 200),
      lock_min_hearts: lockMin(raw?.lock_min_hearts),
    })
  );

/** GET /riders/favorites — ไรเดอร์ที่ฉันเคยให้หัวใจ (หัวใจมากสุดก่อน) */
export const getFavoriteRiders = async (): Promise<ApiResult<FavoriteRidersResult>> =>
  mapResult(await apiGet<any>('/riders/favorites'), (raw) => ({
    riders: (Array.isArray(raw?.riders) ? raw.riders : [])
      .map(normalizeFavorite)
      .filter((r: FavoriteRider | null): r is FavoriteRider => r !== null),
    lock_min_hearts: lockMin(raw?.lock_min_hearts),
  }));

/** GET /riders/{id} */
export const getRiderProfile = async (riderId: number): Promise<ApiResult<RiderProfile>> =>
  mapResult(await apiGet<any>(`/riders/${riderId}`), (raw) => {
    const card = normalizePersonCard(raw?.rider, 'rider');
    return {
      ...(card || {
        id: riderId,
        display_name: 'ไรเดอร์',
        photo_url: null,
        vehicle_type: null,
        vehicle_label: null,
        plate_masked: null,
        hearts_total: null,
        hearts_from_me: null,
        can_lock: false,
        verified: false,
      }),
      completed_jobs: raw?.rider?.completed_jobs === undefined ? null : num(raw.rider.completed_jobs),
      joined_at: str(raw?.rider?.joined_at),
    };
  });

/**
 * POST /orders/{source}/{id}/heart — ให้หัวใจไรเดอร์ของออเดอร์นี้ (1 ดวงต่อออเดอร์)
 * กดซ้ำ = already:true (ไม่นับเพิ่ม) · ไม่ใช่ผู้ซื้อ/งานยังไม่จบ = 409 HEART_NOT_ALLOWED
 */
export const giveRiderHeart = async (source: HandoverSource, orderId: number): Promise<ApiResult<HeartResult>> =>
  mapResult(await apiPost<any>(`/orders/${source}/${orderId}/heart`, {}), (raw) => ({
    hearts_from_me: num(raw?.hearts_from_me),
    hearts_total: num(raw?.hearts_total),
    can_lock: bool(raw?.can_lock),
    already: bool(raw?.already),
  }));

// =====================================================
// 💛 ไรเดอร์คนโปรดของลูกค้า + ล็อกไรเดอร์ตอนสั่ง (2026-12-20)
//   GET  /riders/my-favorites                       → { favorites[], recent[], lock_seconds }
//   POST /riders/{id}/favorite { favorite }         → { rider_id, is_favorite }   (409 FAVORITE_NOT_ALLOWED)
//   GET  /riders/lock-options?source=&store_id=     → { lock_seconds, store, riders[] (availability + eta) }
//   ล็อกได้เฉพาะคนที่ "ว่างตอนนี้" — server ตัดสิน · แอปแค่แสดง และ server ตรวจซ้ำตอนสั่ง (422 RIDER_LOCK_NOT_ALLOWED)
// =====================================================

export type RiderAvailabilityStatus = 'available' | 'busy' | 'offline' | 'far' | 'blocked' | 'unavailable';

export interface RiderBusyEta {
  minutes: number;
  free_at: string | null;
  /** HH:MM */
  free_at_time: string | null;
  /** "ว่างประมาณ HH:MM (อีก ~N นาที)" */
  label: string;
}

export interface RiderAvailability {
  status: RiderAvailabilityStatus;
  status_label: string;
  lockable: boolean;
  distance_km: number | null;
  eta: RiderBusyEta | null;
}

export interface LockOptionRider extends PersonCard {
  rating: number | null;
  rating_count: number;
  completed_jobs: number;
  is_favorite: boolean;
  /** ไม่มี = ยังไม่รู้สถานะ (เช่น เลือกมาจากหน้าไรเดอร์ใกล้ฉัน) — server ตรวจตอนสั่ง */
  availability?: RiderAvailability;
}

export interface MyFavoriteRider extends LockOptionRider {
  trips: number;
  last_delivered_at: string | null;
}

export interface RiderLockOptions {
  lock_seconds: number;
  store: { id: number; name: string } | null;
  riders: LockOptionRider[];
}

export interface MyFavoriteRiders {
  favorites: MyFavoriteRider[];
  recent: MyFavoriteRider[];
  lock_seconds: number;
}

/** ข้อมูลล็อกของลูกค้าบนออเดอร์ (ผู้ซื้อ/ร้านเห็น) — null = ลูกค้าไม่ได้ล็อก */
export interface CustomerRiderLock {
  rider: LockOptionRider;
  status: string;
  status_label: string;
  /** ล็อกยังมีผล (รอร้านเรียก / ส่งข้อเสนอแล้วรอตอบ) */
  pending: boolean;
  available_now: boolean | null;
  availability: RiderAvailability | null;
  /** ร้านเลือกไรเดอร์คนอื่นไม่ได้ */
  pick_disabled: boolean;
  locked_at: string | null;
  status_at: string | null;
  lock_seconds: number;
}

/** ปุ่ม 💛 ของออเดอร์ที่ส่งถึงแล้ว (null = ยังไม่มีไรเดอร์ส่งสำเร็จ) */
export interface DeliveredFavoriteRider {
  rider: LockOptionRider;
  is_favorite: boolean;
}

const AVAILABILITY_STATUSES: RiderAvailabilityStatus[] = ['available', 'busy', 'offline', 'far', 'blocked', 'unavailable'];

export const normalizeAvailability = (raw: any): RiderAvailability | undefined => {
  if (!raw || typeof raw !== 'object') return undefined;
  const status = AVAILABILITY_STATUSES.includes(raw.status) ? (raw.status as RiderAvailabilityStatus) : 'unavailable';
  const distance = raw.distance_km === null || raw.distance_km === undefined ? null : num(raw.distance_km, NaN);
  const eta =
    raw.eta && typeof raw.eta === 'object' && str(raw.eta.label)
      ? {
          minutes: Math.max(0, Math.round(num(raw.eta.minutes))),
          free_at: str(raw.eta.free_at),
          free_at_time: str(raw.eta.free_at_time),
          label: str(raw.eta.label) as string,
        }
      : null;
  return {
    status,
    status_label: str(raw.status_label) || (status === 'available' ? 'ว่าง พร้อมรับงาน' : 'รับงานไม่ได้ในขณะนี้'),
    lockable: bool(raw.lockable) && status === 'available',
    distance_km: distance !== null && Number.isFinite(distance) ? distance : null,
    eta,
  };
};

const normalizeLockRider = (raw: any): LockOptionRider | null => {
  const card = normalizePersonCard(raw, 'rider');
  if (!card) return null;
  const rating = raw?.rating === null || raw?.rating === undefined ? null : num(raw.rating, NaN);
  return {
    ...card,
    rating: rating !== null && Number.isFinite(rating) ? rating : null,
    rating_count: Math.max(0, Math.round(num(raw?.rating_count))),
    completed_jobs: Math.max(0, Math.round(num(raw?.completed_jobs))),
    is_favorite: bool(raw?.is_favorite),
    availability: normalizeAvailability(raw?.availability),
  };
};

const normalizeMyFavorite = (raw: any): MyFavoriteRider | null => {
  const rider = normalizeLockRider(raw);
  if (!rider) return null;
  return { ...rider, trips: Math.max(0, Math.round(num(raw?.trips))), last_delivered_at: str(raw?.last_delivered_at) };
};

const lockSeconds = (value: unknown): number => {
  const n = Math.round(num(value, 60));
  return n > 0 ? n : 60;
};

/** แปลง customer_rider_lock จาก API ออเดอร์ (server เก่าไม่ส่ง = null) */
export const normalizeCustomerLock = (raw: any): CustomerRiderLock | null => {
  if (!raw || typeof raw !== 'object') return null;
  const rider = normalizeLockRider(raw.rider);
  if (!rider) return null;
  return {
    rider,
    status: str(raw.status) || 'locked',
    status_label: str(raw.status_label) || 'ลูกค้าเลือกไรเดอร์ไว้',
    pending: bool(raw.pending),
    available_now: raw.available_now === null || raw.available_now === undefined ? null : bool(raw.available_now),
    availability: normalizeAvailability(raw.availability) ?? null,
    pick_disabled: bool(raw.pick_disabled),
    locked_at: str(raw.locked_at),
    status_at: str(raw.status_at),
    lock_seconds: lockSeconds(raw.lock_seconds),
  };
};

/** แปลง favorite_rider จาก API ออเดอร์ของผู้ซื้อ */
export const normalizeDeliveredFavorite = (raw: any): DeliveredFavoriteRider | null => {
  if (!raw || typeof raw !== 'object') return null;
  const rider = normalizeLockRider(raw.rider);
  return rider ? { rider, is_favorite: bool(raw.is_favorite) } : null;
};

const listOf = <T>(value: unknown, fn: (raw: any) => T | null): T[] =>
  (Array.isArray(value) ? value : []).map(fn).filter((r): r is T => r !== null);

/** GET /riders/my-favorites — คนโปรด + ไรเดอร์ที่เคยส่งให้ (ยังไม่เป็นคนโปรด) */
export const getMyFavoriteRiders = async (): Promise<ApiResult<MyFavoriteRiders>> =>
  mapResult(await apiGet<any>('/riders/my-favorites'), (raw) => ({
    favorites: listOf(raw?.favorites, normalizeMyFavorite),
    recent: listOf(raw?.recent, normalizeMyFavorite),
    lock_seconds: lockSeconds(raw?.lock_seconds),
  }));

/** POST /riders/{id}/favorite — เพิ่มได้เฉพาะไรเดอร์ที่เคยส่งของถึงมือ (409 FAVORITE_NOT_ALLOWED) */
export const setMyFavoriteRider = async (
  riderId: number,
  favorite: boolean
): Promise<ApiResult<{ rider_id: number; is_favorite: boolean }>> =>
  mapResult(await apiPost<any>(`/riders/${riderId}/favorite`, { favorite }), (raw) => ({
    rider_id: num(raw?.rider_id, riderId),
    is_favorite: bool(raw?.is_favorite),
  }));

/** GET /riders/lock-options — คนโปรดที่ล็อกกับร้านนี้ได้ + ว่างตอนนี้ไหม / ว่างประมาณกี่โมง */
export const getRiderLockOptions = async (source: HandoverSource, storeId: number): Promise<ApiResult<RiderLockOptions>> =>
  mapResult(await apiGet<any>('/riders/lock-options', { source, store_id: storeId }), (raw) => ({
    lock_seconds: lockSeconds(raw?.lock_seconds),
    store: raw?.store && num(raw.store.id) > 0 ? { id: num(raw.store.id), name: str(raw.store.name) || '' } : null,
    riders: listOf(raw?.riders, normalizeLockRider),
  }));

/** ข้อความสถานะสั้นๆ ของไรเดอร์ที่ล็อกไม่ได้ (ติดงาน = เวลาที่น่าจะว่าง) */
export const availabilityText = (a: RiderAvailability | undefined | null): string | null => {
  if (!a) return null;
  if (a.status === 'busy') return a.eta ? `กำลังส่งงานอื่น · ${a.eta.label}` : 'กำลังส่งงานอื่น';
  return a.status_label;
};

// =====================================================
// ตัวช่วยแสดงผล
// =====================================================

/** ต้องให้หัวใจอีกกี่ดวงถึงล็อกเรียกได้ (0 = ล็อกได้แล้ว) */
export const heartsToLock = (heartsFromMe: number | null | undefined, minHearts: number): number =>
  Math.max(0, minHearts - Math.max(0, Math.round(heartsFromMe ?? 0)));

/** ชื่อรถสั้นๆ ของไรเดอร์ */
export const vehicleText = (rider: Pick<PersonCard, 'vehicle_label' | 'vehicle_type' | 'vehicle_symbol'>): string | null => {
  if (rider.vehicle_label) return [rider.vehicle_symbol, rider.vehicle_label].filter(Boolean).join(' ');
  switch (rider.vehicle_type) {
    case 'motorcycle':
      return 'มอเตอร์ไซค์';
    case 'car':
      return 'รถยนต์';
    case 'bicycle':
      return 'จักรยาน';
    case 'walk':
      return 'เดินส่ง';
    default:
      return null;
  }
};
