/**
 * ดึงข้อมูลวิดเจ็ตเบื้องหลัง (headless JS) — ทำงานได้แม้แอปถูกปิด
 *
 * - ไม่ import services/api.ts (ลาก store/หน้าจอทั้งแอปเข้ามา) → ใช้ fetch ตรง + token จาก SecureStore
 * - ทุกคำขอมี timeout 8 วินาที · ล้มเหลว = ใช้ข้อมูลแคชครั้งล่าสุด (ติดป้ายเวลา) ไม่โชว์ error ดิบ
 * - ไม่มี token (ยังไม่ล็อกอิน/ออกจากระบบแล้ว) = ล้างแคชทั้งหมด + โชว์ "เข้าสู่ระบบ" (ไม่ค้างข้อมูลคนเก่า)
 * - 401 = token หมดอายุ → ล้างแคชเช่นกัน (ไม่ลบ token — ให้แอปจัดการเอง)
 * - แคชเก็บเฉพาะโมเดลสรุป (ตัวเลข/ชื่อร้าน/สถานะ) — ไม่มีชื่อ เบอร์ ที่อยู่ลูกค้า
 */

import * as SecureStore from 'expo-secure-store';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { API_BASE_URL, STORAGE_KEYS } from '@/constants';
import { APP_REQUEST_BUILD } from '@/config/appConfig';
import {
  buildBuyerModel,
  buildRiderModel,
  buildSellerModel,
  unwrap,
  type OrderWidgetModel,
  type RiderWidgetModel,
  type Stamped,
} from './widgetModel';

const FETCH_TIMEOUT_MS = 8000;
const CACHE_ORDER = 'np.widget.order.v1';
const CACHE_RIDER = 'np.widget.rider.v1';
/** ตั้งค่า: ซ่อนยอดเงินบนวิดเจ็ต (เปิดอยู่ = ซ่อน) — เก็บ '1' / ไม่มี */
export const PREF_HIDE_AMOUNTS = 'np.widget.hideAmounts';

// =====================================================
// เครือข่าย
// =====================================================

type FetchResult = { ok: true; data: Record<string, any> | null } | { ok: false; status: number };

const widgetGet = async (path: string, token: string): Promise<FetchResult> => {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), FETCH_TIMEOUT_MS);
  try {
    const res = await fetch(`${API_BASE_URL}${path}`, {
      method: 'GET',
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${token}`,
        'X-App-Build': String(APP_REQUEST_BUILD),
      },
      signal: controller.signal,
    });
    if (!res.ok) return { ok: false, status: res.status };
    const json = await res.json().catch(() => null);
    return { ok: true, data: unwrap(json) };
  } catch {
    // เน็ตหลุด/timeout
    return { ok: false, status: 0 };
  } finally {
    clearTimeout(timer);
  }
};

const readToken = async (): Promise<string | null> => {
  try {
    const token = await SecureStore.getItemAsync(STORAGE_KEYS.AUTH_TOKEN);
    return token && token.length > 0 ? token : null;
  } catch {
    return null;
  }
};

// =====================================================
// แคช + ตั้งค่า
// =====================================================

const readCache = async <T>(key: string): Promise<Stamped<T> | null> => {
  try {
    const raw = await AsyncStorage.getItem(key);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    if (parsed && typeof parsed === 'object' && typeof parsed.at === 'number' && parsed.model) return parsed as Stamped<T>;
    return null;
  } catch {
    return null;
  }
};

const writeCache = async <T>(key: string, value: Stamped<T>): Promise<void> => {
  try {
    await AsyncStorage.setItem(key, JSON.stringify(value));
  } catch {
    // เก็บแคชไม่ได้ก็ไม่เป็นไร
  }
};

/** ล้างแคชวิดเจ็ตทั้งหมด (ออกจากระบบ / สลับบัญชี) */
export const clearWidgetCache = async (): Promise<void> => {
  try {
    await AsyncStorage.multiRemove([CACHE_ORDER, CACHE_RIDER]);
  } catch {
    // ไม่เป็นไร
  }
};

export const readHideAmounts = async (): Promise<boolean> => {
  try {
    return (await AsyncStorage.getItem(PREF_HIDE_AMOUNTS)) === '1';
  } catch {
    return false;
  }
};

export const writeHideAmounts = async (hide: boolean): Promise<void> => {
  try {
    if (hide) await AsyncStorage.setItem(PREF_HIDE_AMOUNTS, '1');
    else await AsyncStorage.removeItem(PREF_HIDE_AMOUNTS);
  } catch {
    // ไม่เป็นไร
  }
};

// =====================================================
// โหลดโมเดล
// =====================================================

/** token ตอนนี้ยังเป็นตัวเดียวกับที่ใช้ยิงคำขอไหม (ออกจากระบบ/สลับบัญชีระหว่างรอ = ไม่ใช่) */
const isSameToken = async (token: string): Promise<boolean> => (await readToken()) === token;

/**
 * ผลของบัญชีเดิมมาถึงหลังเปลี่ยนบัญชี: ลองใหม่ 1 ครั้งด้วย token ปัจจุบัน (สลับบัญชี)
 * ไม่มี token แล้ว = loader รอบใหม่จะล้างแคชและคืน "เข้าสู่ระบบ" เอง
 */
const loggedOutOrRetry = async <T>(retry: boolean, again: (retry: boolean) => Promise<WidgetState<T>>): Promise<WidgetState<T>> => {
  if (retry) return again(false);
  await clearWidgetCache();
  return { model: { kind: 'logged_out' } as T, at: Date.now(), fromCache: false };
};

export interface WidgetState<T> {
  model: T;
  /** epoch ms ของข้อมูล (ไม่ใช่เวลาที่วาด) — logged_out = เวลาปัจจุบัน */
  at: number;
  /** true = ดึงใหม่ไม่ได้ ใช้แคชเก่า */
  fromCache: boolean;
}

/** ออเดอร์: ร้านค้า → สรุปร้าน · ไม่ใช่ร้าน → ออเดอร์ล่าสุดของผู้ซื้อ */
export const loadOrderWidget = async (retry = true): Promise<WidgetState<OrderWidgetModel>> => {
  const token = await readToken();
  if (!token) {
    await clearWidgetCache();
    return { model: { kind: 'logged_out' }, at: Date.now(), fromCache: false };
  }

  const seller = await widgetGet('/seller/summary', token);
  if (!seller.ok && seller.status === 401) {
    await clearWidgetCache();
    return { model: { kind: 'logged_out' }, at: Date.now(), fromCache: false };
  }

  let model: OrderWidgetModel | null = null;
  if (seller.ok) {
    model = buildSellerModel(seller.data);
  } else if (seller.status === 403 || seller.status === 404) {
    // ไม่ใช่ร้าน / ร้านถูกระงับ = ไม่แสดงโหมดร้าน
    model = null;
  } else {
    return fallbackOrder();
  }

  if (!model) {
    const buyer = await widgetGet('/orders?per_page=5', token);
    if (!buyer.ok) {
      if (buyer.status === 401) {
        await clearWidgetCache();
        return { model: { kind: 'logged_out' }, at: Date.now(), fromCache: false };
      }
      return fallbackOrder();
    }
    model = buildBuyerModel(buyer.data);
  }

  // ออกจากระบบ/สลับบัญชีระหว่างรอผล → ผลนี้เป็นของบัญชีเดิม ห้ามเก็บ/วาด
  if (!(await isSameToken(token))) return loggedOutOrRetry(retry, loadOrderWidget);

  const stamped: Stamped<OrderWidgetModel> = { model, at: Date.now() };
  await writeCache(CACHE_ORDER, stamped);
  return { ...stamped, fromCache: false };
};

const fallbackOrder = async (): Promise<WidgetState<OrderWidgetModel>> => {
  const cached = await readCache<OrderWidgetModel>(CACHE_ORDER);
  if (cached) return { ...cached, fromCache: true };
  return { model: { kind: 'error', message: 'เชื่อมต่อไม่ได้ แตะเพื่อลองใหม่' }, at: Date.now(), fromCache: false };
};

/** ไรเดอร์: 4 เส้นพร้อมกัน — เส้นสถานะล้มเหลว = ใช้แคช · เส้นอื่นล้มเหลว = ใช้ค่าปลอดภัย */
export const loadRiderWidget = async (retry = true): Promise<WidgetState<RiderWidgetModel>> => {
  const token = await readToken();
  if (!token) {
    await clearWidgetCache();
    return { model: { kind: 'logged_out' }, at: Date.now(), fromCache: false };
  }

  const status = await widgetGet('/rider/status', token);
  if (!status.ok) {
    if (status.status === 401) {
      await clearWidgetCache();
      return { model: { kind: 'logged_out' }, at: Date.now(), fromCache: false };
    }
    if (status.status === 404) return { model: { kind: 'not_rider' }, at: Date.now(), fromCache: false };
    const cached = await readCache<RiderWidgetModel>(CACHE_RIDER);
    if (cached) return { ...cached, fromCache: true };
    return { model: { kind: 'error', message: 'เชื่อมต่อไม่ได้ แตะเพื่อลองใหม่' }, at: Date.now(), fromCache: false };
  }

  const approved = status.data?.is_rider === true && status.data?.rider?.status === 'approved';
  // ยังไม่ใช่ไรเดอร์/ยังไม่อนุมัติ → ไม่ต้องยิงเส้นงาน/รายได้ (ประหยัดแบต)
  const [earnings, current, available] = approved
    ? await Promise.all([
        widgetGet('/rider/earnings?period=today', token),
        widgetGet('/rider/jobs/current', token),
        widgetGet('/rider/jobs/available', token),
      ])
    : [null, null, null];

  const model = buildRiderModel(
    status.data,
    earnings && earnings.ok ? earnings.data : null,
    current && current.ok ? current.data : null,
    available && available.ok ? available.data : null
  );
  if (!model) {
    const cached = await readCache<RiderWidgetModel>(CACHE_RIDER);
    if (cached) return { ...cached, fromCache: true };
    return { model: { kind: 'error', message: 'เชื่อมต่อไม่ได้ แตะเพื่อลองใหม่' }, at: Date.now(), fromCache: false };
  }

  if (!(await isSameToken(token))) return loggedOutOrRetry(retry, loadRiderWidget);

  const stamped: Stamped<RiderWidgetModel> = { model, at: Date.now() };
  await writeCache(CACHE_RIDER, stamped);
  return { ...stamped, fromCache: false };
};
