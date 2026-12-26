/**
 * โมเดลข้อมูลของวิดเจ็ตหน้าจอหลัก (Android) — ฟังก์ชันล้วน ไม่แตะ native / เครือข่าย → เทสต์ได้
 *
 * วิดเจ็ตมี 2 ตัว:
 *   - "ออเดอร์"  (NpOrders): ร้านค้า = จำนวนออเดอร์รอยืนยัน/รอส่ง/กำลังส่ง + ยอดขายวันนี้
 *                            ผู้ซื้อ  = ออเดอร์ล่าสุดของฉัน + สถานะ
 *   - "ไรเดอร์"  (NpRider) : ออนไลน์/ออฟไลน์ · งานที่กำลังทำ · งานว่างใกล้ๆ · รายได้ค่าส่งวันนี้
 *
 * หลักการ
 *   - ค่าที่ server ไม่ส่ง/ชนิดแปลก = ค่าปลอดภัย (0 / ว่าง) ไม่ทำวิดเจ็ตล้ม
 *   - ตัวเลขเงินแสดงตามที่ server ส่ง (ห้ามคำนวณเอง) · hideAmounts = ซ่อนยอดเงินเป็น ฿ •••
 *   - ไม่เก็บข้อมูลส่วนตัวเกินจำเป็น: ไม่มีชื่อ/เบอร์/ที่อยู่ลูกค้าในโมเดล
 */

// =====================================================
// ชนิดข้อมูล
// =====================================================

export type OrderWidgetModel =
  | { kind: 'logged_out' }
  | { kind: 'error'; message: string }
  | {
      kind: 'seller';
      storeName: string;
      toConfirm: number;
      toShip: number;
      shipping: number;
      riderActive: number;
      todaySales: number;
      /** รอชำระเงิน */
      awaitingPayment: number;
    }
  | {
      kind: 'buyer';
      /** ออเดอร์ที่ยังไม่จบ (รอจ่าย/จัดเตรียม/กำลังส่ง) */
      activeCount: number;
      latest: { orderNumber: string; statusLabel: string; itemName: string; itemsCount: number; total: number; active: boolean } | null;
    };

export type RiderWidgetModel =
  | { kind: 'logged_out' }
  | { kind: 'error'; message: string }
  | { kind: 'not_rider' }
  | {
      kind: 'rider';
      /** รอตรวจ/ถูกระงับ ฯลฯ = ยังรับงานไม่ได้ (ข้อความไทยจาก server) */
      accountStatus: 'approved' | 'other';
      accountStatusText: string;
      availability: 'online' | 'offline' | 'busy';
      availabilityText: string;
      /** งานที่กำลังทำ (null = ไม่มี) */
      current: { title: string; statusText: string; fee: number } | null;
      /** งานว่างใกล้ๆ (null = ไม่ทราบ เช่น ออฟไลน์/ไม่มีตำแหน่ง) */
      availableJobs: number | null;
      todayEarnings: number;
      todayJobs: number;
    };

/** ข้อมูลที่เก็บแคช + เวลาที่ดึง (ใช้โชว์ "อัปเดต HH:MM") */
export interface Stamped<T> {
  model: T;
  /** epoch ms ที่ดึงสำเร็จครั้งล่าสุด */
  at: number;
}

// =====================================================
// ตัวช่วยอ่านค่า
// =====================================================

const isObj = (v: unknown): v is Record<string, any> => typeof v === 'object' && v !== null && !Array.isArray(v);

const int = (v: unknown): number => {
  const n = typeof v === 'string' ? Number(v) : typeof v === 'number' ? v : NaN;
  return Number.isFinite(n) ? Math.max(0, Math.round(n)) : 0;
};

const money = (v: unknown): number => {
  const n = typeof v === 'string' ? Number(v) : typeof v === 'number' ? v : NaN;
  return Number.isFinite(n) ? Math.max(0, n) : 0;
};

const text = (v: unknown, max = 60): string => {
  if (typeof v !== 'string') return '';
  const s = v.trim();
  return s.length > max ? `${s.slice(0, max - 1)}…` : s;
};

/** payload ของ server: { success, data } — ไม่ใช่ success = null */
export const unwrap = (json: unknown): Record<string, any> | null => {
  if (!isObj(json)) return null;
  if (json.success === false) return null;
  return isObj(json.data) ? json.data : null;
};

// =====================================================
// ตัวสร้างโมเดล
// =====================================================

/** GET /seller/summary → โมเดลร้านค้า (ไม่มีร้าน = null → ให้ใช้โหมดผู้ซื้อ) */
export const buildSellerModel = (data: Record<string, any> | null): OrderWidgetModel | null => {
  if (!data || !isObj(data.store)) return null;
  const counts = isObj(data.counts) ? data.counts : {};
  const sales = isObj(data.sales) ? data.sales : {};
  return {
    kind: 'seller',
    storeName: text(data.store.name, 28) || 'ร้านของฉัน',
    toConfirm: int(counts.to_confirm),
    toShip: int(counts.to_ship),
    shipping: int(counts.shipping),
    riderActive: int(counts.rider_active),
    awaitingPayment: int(counts.awaiting_payment),
    todaySales: money(sales.today),
  };
};

/** สถานะออเดอร์ผู้ซื้อที่ยังไม่จบ */
const ACTIVE_ORDER_STATUS = new Set(['pending', 'paid', 'processing', 'shipped']);

/** GET /orders?per_page=… → โมเดลผู้ซื้อ (ไม่เคยสั่ง = latest null) */
export const buildBuyerModel = (data: Record<string, any> | null): OrderWidgetModel => {
  const orders: any[] = data && Array.isArray(data.orders) ? data.orders : [];
  const activeCount = orders.filter((o) => isObj(o) && ACTIVE_ORDER_STATUS.has(String(o.status))).length;
  const first = orders.find((o) => isObj(o));
  if (!first) return { kind: 'buyer', activeCount: 0, latest: null };
  const item = isObj(first.first_item) ? first.first_item : null;
  return {
    kind: 'buyer',
    activeCount,
    latest: {
      orderNumber: text(first.order_number, 24),
      statusLabel: text(first.status_label, 24) || 'กำลังดำเนินการ',
      itemName: text(item?.product_name, 40) || 'ออเดอร์ของฉัน',
      itemsCount: Math.max(1, int(first.items_count)),
      total: money(first.total_amount),
      active: ACTIVE_ORDER_STATUS.has(String(first.status)),
    },
  };
};

/**
 * ประกอบโมเดลไรเดอร์จาก 4 เส้น (เส้นที่ล้มเหลว = ส่ง null มา → ใช้ค่าปลอดภัย)
 *   status = GET /rider/status · earnings = GET /rider/earnings?period=today
 *   current = GET /rider/jobs/current · available = GET /rider/jobs/available
 */
export const buildRiderModel = (
  status: Record<string, any> | null,
  earnings: Record<string, any> | null,
  current: Record<string, any> | null,
  available: Record<string, any> | null
): RiderWidgetModel | null => {
  if (!status) return null;
  if (status.is_rider !== true || !isObj(status.rider)) return { kind: 'not_rider' };
  const rider = status.rider;

  const availability: 'online' | 'offline' | 'busy' =
    rider.availability === 'online' ? 'online' : rider.availability === 'busy' ? 'busy' : 'offline';

  const job = current && current.has_job === true && isObj(current.job) ? current.job : null;
  const availableJobs =
    available && available.reason === null && Array.isArray(available.jobs) ? available.jobs.length : null;

  return {
    kind: 'rider',
    accountStatus: rider.status === 'approved' ? 'approved' : 'other',
    accountStatusText: text(rider.status_text, 30),
    availability,
    availabilityText: text(rider.availability_text, 20),
    current: job
      ? {
          title: text(job.title, 40) || text(job.job_type_text, 30) || 'งานที่กำลังส่ง',
          statusText: text(job.status_text, 30),
          // ยอดที่ไรเดอร์ได้จริง = ส่วนแบ่งค่าส่ง + โบนัสร้าน (rider_total) · server รุ่นเก่าไม่มี breakdown → ใช้ rider_earnings
          fee:
            isObj(job.earnings_breakdown) && job.earnings_breakdown.rider_total !== undefined && job.earnings_breakdown.rider_total !== null
              ? money(job.earnings_breakdown.rider_total)
              : money(job.rider_earnings),
        }
      : null,
    availableJobs,
    todayEarnings: money(earnings?.gross_earnings),
    todayJobs: int(earnings?.completed_jobs),
  };
};

// =====================================================
// ข้อความแสดงผล
// =====================================================

/** ฿1,234 (ปัดเป็นบาทเต็ม — วิดเจ็ตเล็ก) · hide = ฿ ••• */
export const formatMoney = (value: number, hide: boolean): string => {
  if (hide) return '฿ •••';
  const rounded = Math.round(value);
  return `฿${rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',')}`;
};

/** HH:MM ตามเวลาเครื่อง (ไม่ผูกกับ timezone ของ server) */
export const formatClock = (at: number): string => {
  const d = new Date(at);
  const hh = String(d.getHours()).padStart(2, '0');
  const mm = String(d.getMinutes()).padStart(2, '0');
  return `${hh}:${mm}`;
};

/** ข้อมูลเก่าเกินนี้ (นาที) = ติดป้าย "ข้อมูลเก่า" */
export const STALE_AFTER_MINUTES = 90;

export const isStale = (at: number, now: number = Date.now()): boolean => now - at > STALE_AFTER_MINUTES * 60_000;

/** deep link ที่วิดเจ็ตเปิด (ตรงกับ INTERNAL_ROUTE_PREFIXES ของแอป) */
export const WIDGET_LINKS = {
  merchantOrders: 'thaiprompt://merchant/orders',
  merchantToConfirm: 'thaiprompt://merchant/orders?status=to_confirm',
  merchantToShip: 'thaiprompt://merchant/orders?status=to_ship',
  merchantShipping: 'thaiprompt://merchant/orders?status=shipping',
  buyerOrders: 'thaiprompt://orders',
  riderHome: 'thaiprompt://rider',
  riderJobs: 'thaiprompt://rider-jobs',
  login: 'thaiprompt://login',
  classroom: 'thaiprompt://classroom',
} as const;
