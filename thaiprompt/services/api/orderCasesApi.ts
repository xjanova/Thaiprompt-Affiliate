/**
 * เหตุผลที่ร้านปฏิเสธออเดอร์ + เรื่องที่แอดมินตรวจ (ร้าน e-commerce และร้านตลาดไทยพร้อม)
 *
 * กติกา: ร้านที่ปฏิเสธ ยกเลิก หรือไม่กดรับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว ต้องบอกเหตุผล
 * แอดมินตรวจทุกเรื่อง เหตุผลที่ไม่สมควรอาจทำให้ดาวของร้านลดลง
 *
 *   GET  /seller/decline-reasons           ตัวเลือกเหตุผล
 *   GET  /seller/order-cases               รายการเรื่องของร้าน (กรองด้วยออเดอร์ได้)
 *   POST /seller/order-cases/{id}/reason   ส่งเหตุผล (ส่งได้ครั้งเดียว)
 *
 * server รุ่นเก่าไม่มี endpoint กลุ่มนี้ (404) → หน้าจอซ่อนเมนู และใช้ตัวเลือกสำรองในแอป
 */

import { apiGet, apiPost, isThaiText, num, type ApiFailure, type ApiResult, type Pagination } from './client';

// =====================================================
// ตัวเลือกเหตุผล
// =====================================================

export interface DeclineReason {
  code: string;
  label: string;
  /** ต้องพิมพ์เหตุผลเอง */
  needs_text: boolean;
}

export interface DeclineCatalogue {
  reasons: DeclineReason[];
  min_text: number;
  max_text: number;
  paid_warning: string;
  /** true = server ไม่มีระบบเหตุผล (รุ่นเก่า เก็บเฉพาะข้อความ ไม่เก็บรหัส) */
  legacy: boolean;
}

/** สิ่งที่ส่งให้ server — ส่งทั้งรหัสและข้อความเสมอ (server เก่าอ่านเฉพาะข้อความ) */
export interface DeclinePayload {
  reason_code: string;
  reason: string;
}

/** ตัวเลือกสำรอง: รหัสเดียวกับ server */
export const FALLBACK_DECLINE_CATALOGUE: DeclineCatalogue = {
  reasons: [
    { code: 'out_of_stock', label: 'สินค้าหมด', needs_text: false },
    { code: 'too_busy', label: 'ออเดอร์เยอะ ทำไม่ทัน', needs_text: false },
    { code: 'closing_soon', label: 'ร้านปิดหรือใกล้ปิดแล้ว', needs_text: false },
    { code: 'cannot_deliver', label: 'ส่งไม่ได้ในพื้นที่นี้', needs_text: false },
    { code: 'wrong_price', label: 'ราคาหรือข้อมูลสินค้าผิด', needs_text: false },
    { code: 'customer_asked', label: 'ลูกค้าขอยกเลิก', needs_text: false },
    { code: 'customer_unreachable', label: 'ติดต่อลูกค้าไม่ได้', needs_text: false },
    { code: 'technical', label: 'ระบบหรืออุปกรณ์ขัดข้อง', needs_text: false },
    { code: 'other', label: 'เหตุผลอื่น', needs_text: true },
  ],
  min_text: 5,
  max_text: 500,
  paid_warning: 'ออเดอร์นี้ลูกค้าจ่ายเงินแล้ว แอดมินจะตรวจเหตุผล ถ้าเหตุผลไม่สมควร ดาวของร้านอาจลดลง',
  legacy: false,
};

const isTrue = (value: unknown): boolean => value === true || value === 1 || value === '1' || value === 'true';

const isRecord = (value: unknown): value is Record<string, unknown> =>
  !!value && typeof value === 'object' && !Array.isArray(value);

/** จำนวนเต็มบวก — ค่าอื่นทั้งหมดใช้ค่าสำรอง */
const positiveInt = (value: unknown, fallback: number): number => {
  const n = Math.floor(num(value, 0));
  return n > 0 ? n : fallback;
};

export const normalizeDeclineCatalogue = (raw: unknown): DeclineCatalogue => {
  const src = isRecord(raw) ? raw : {};
  const seen = new Set<string>();
  const reasons: DeclineReason[] = [];

  for (const item of Array.isArray(src.reasons) ? src.reasons : []) {
    if (!isRecord(item)) continue;
    const code = typeof item.code === 'string' ? item.code.trim() : '';
    if (!code || seen.has(code)) continue;
    const label = isThaiText(item.label)
      ? item.label.trim()
      : FALLBACK_DECLINE_CATALOGUE.reasons.find((r) => r.code === code)?.label;
    // รหัสใหม่ที่ไม่มีป้ายภาษาไทย = แสดงให้ร้านเลือกไม่ได้
    if (!label) continue;
    seen.add(code);
    reasons.push({ code, label, needs_text: isTrue(item.needs_text) || code === 'other' });
  }

  const min = positiveInt(src.min_text, FALLBACK_DECLINE_CATALOGUE.min_text);
  return {
    reasons: reasons.length > 0 ? reasons : FALLBACK_DECLINE_CATALOGUE.reasons,
    min_text: min,
    max_text: Math.max(min, positiveInt(src.max_text, FALLBACK_DECLINE_CATALOGUE.max_text)),
    paid_warning: isThaiText(src.paid_warning) ? src.paid_warning.trim() : FALLBACK_DECLINE_CATALOGUE.paid_warning,
    legacy: false,
  };
};

// ---------- จำไว้ตลอดที่เปิดแอป (จำเฉพาะตอนโหลดสำเร็จ) ----------

let cachedCatalogue: DeclineCatalogue | null = null;
let inflightCatalogue: Promise<DeclineCatalogue> | null = null;

/** ค่าที่มีอยู่แล้วตอนนี้ (ใช้เปิดแผ่นได้ทันทีโดยไม่ต้องรอเน็ต) */
export const peekDeclineCatalogue = (): DeclineCatalogue => cachedCatalogue ?? FALLBACK_DECLINE_CATALOGUE;

/** โหลดตัวเลือกเหตุผล — ไม่ล้มเหลว: โหลดไม่ได้จะคืนตัวเลือกสำรอง แล้วลองใหม่ครั้งถัดไป */
export const getDeclineCatalogue = (): Promise<DeclineCatalogue> => {
  if (cachedCatalogue) return Promise.resolve(cachedCatalogue);
  if (inflightCatalogue) return inflightCatalogue;

  inflightCatalogue = apiGet<unknown>('/seller/decline-reasons')
    .then((res) => {
      if (res.success) {
        cachedCatalogue = normalizeDeclineCatalogue(res.data);
        return cachedCatalogue;
      }
      return { ...FALLBACK_DECLINE_CATALOGUE, legacy: res.status === 404 };
    })
    .finally(() => {
      inflightCatalogue = null;
    });
  return inflightCatalogue;
};

/** ล้างค่าที่จำไว้ (ใช้ในเทส) */
export const resetDeclineCatalogue = (): void => {
  cachedCatalogue = null;
  inflightCatalogue = null;
};

// ---------- ตรวจและประกอบเหตุผลก่อนส่ง ----------

export interface DeclineSelection {
  code: string | null;
  text: string;
}

/** ตัดอักขระที่มองไม่เห็นและช่องว่างซ้ำ แบบเดียวกับ server */
export const cleanReasonText = (text: unknown): string =>
  typeof text === 'string'
    ? text
        .replace(/[\u200B-\u200D\u2060\uFEFF]/g, '')
        .replace(/\s+/g, ' ')
        .trim()
    : '';

/** นับตัวอักษรแบบเดียวกับ server (สระและวรรณยุกต์นับด้วย อีโมจินับเป็นหนึ่ง) */
export const reasonLength = (text: unknown): number => Array.from(cleanReasonText(text)).length;

/** พิมพ์แค่ชื่อตัวเลือก ไม่ถือว่าบอกเหตุผล */
const EMPTY_REASONS = ['เหตุผลอื่น', 'พิมพ์เหตุผลเอง', 'อื่นๆ', 'อื่น ๆ'];

/** ข้อความเตือนเมื่อยังส่งไม่ได้ — null = พร้อมส่ง */
export const declineSelectionError = (selection: DeclineSelection, catalogue: DeclineCatalogue): string | null => {
  const reason = catalogue.reasons.find((r) => r.code === selection.code);
  if (!reason) return 'กรุณาเลือกเหตุผล';
  const text = cleanReasonText(selection.text);
  const length = Array.from(text).length;
  if (length > catalogue.max_text) return `พิมพ์ได้ไม่เกิน ${catalogue.max_text} ตัวอักษร`;
  if (reason.needs_text) {
    if (length === 0) return 'กรุณาพิมพ์เหตุผล';
    if (length < catalogue.min_text) return `กรุณาพิมพ์เหตุผลอย่างน้อย ${catalogue.min_text} ตัวอักษร`;
    if (EMPTY_REASONS.includes(text)) return 'กรุณาพิมพ์เหตุผลจริงให้ลูกค้าและแอดมินเข้าใจ';
  }
  return null;
};

/** ประกอบข้อมูลที่จะส่ง — null = ยังกรอกไม่ครบ */
export const buildDeclinePayload = (
  selection: DeclineSelection,
  catalogue: DeclineCatalogue
): DeclinePayload | null => {
  if (declineSelectionError(selection, catalogue)) return null;
  const chosen = catalogue.reasons.find((r) => r.code === selection.code) as DeclineReason;
  const text = cleanReasonText(selection.text);
  if (!text) return { reason_code: chosen.code, reason: chosen.label };
  // server เก่าไม่รู้จักรหัส → ใส่ชื่อเหตุผลไว้หน้าข้อความ (server ใหม่ต่อให้เองแล้ว ห้ามใส่ซ้ำ)
  const reason = catalogue.legacy && !chosen.needs_text && text !== chosen.label ? `${chosen.label} - ${text}` : text;
  return { reason_code: chosen.code, reason: Array.from(reason).slice(0, catalogue.max_text).join('') };
};

// =====================================================
// เรื่องที่แอดมินตรวจ
// =====================================================

export type OrderCaseSource = 'shop' | 'fresh-market';
export type OrderCaseFilter = 'all' | 'needs_reason' | 'reviewing' | 'decided';
export type OrderCaseTone = 'neutral' | 'success' | 'warning' | 'danger' | 'info';

export interface OrderCase {
  id: number;
  source: OrderCaseSource | null;
  /** 0 = ไม่รู้เลขออเดอร์ (ไม่แสดงลิงก์ไปออเดอร์) */
  order_id: number;
  order_number: string;
  shop_name: string;
  kind: string;
  kind_label: string;
  status: string;
  status_label: string;
  message: string;
  amount: number | null;
  waited_minutes: number | null;
  reason_code: string | null;
  reason: string;
  can_give_reason: boolean;
  reason_deadline_at: string | null;
  /** เรื่องที่ตัดสินลดดาว = นับเป็นรีวิวกี่ดาวเพิ่ม 1 รายการ (ไม่ใช่จำนวนดาวที่หักออก) */
  penalty_stars: number | null;
  admin_note: string;
  resolved_at: string | null;
  created_at: string | null;
}

export interface OrderCaseList {
  cases: OrderCase[];
  needs_reason_count: number;
  pagination: Pagination;
}

const KIND_LABELS: Record<string, string> = {
  declined: 'ปฏิเสธออเดอร์',
  cancelled_after_accept: 'รับแล้วยกเลิก',
  not_accepted: 'ไม่กดรับออเดอร์',
};

const STATUS_LOOK: Record<string, { label: string; tone: OrderCaseTone }> = {
  waiting_reason: { label: 'รอร้านชี้แจง', tone: 'warning' },
  open: { label: 'รอแอดมินพิจารณา', tone: 'info' },
  accepted_reason: { label: 'เหตุผลสมควร', tone: 'success' },
  warned: { label: 'ตักเตือนแล้ว', tone: 'warning' },
  penalized: { label: 'ลดดาวแล้ว', tone: 'danger' },
  voided: { label: 'ยกเลิกผลพิจารณาแล้ว', tone: 'neutral' },
};

/** สีของป้ายสถานะ (สถานะใหม่ที่ไม่รู้จัก = สีกลาง) */
export const orderCaseTone = (status: string): OrderCaseTone => STATUS_LOOK[status]?.tone ?? 'neutral';

/** ข้อความธรรมดา — ไม่ใช่ข้อความ = ว่าง */
const plainText = (value: unknown, max: number = 1000): string =>
  typeof value === 'string' ? value.trim().slice(0, max) : typeof value === 'number' && Number.isFinite(value) ? String(value) : '';

const numberOrNull = (value: unknown): number | null => {
  if (value === null || value === undefined || value === '' || typeof value === 'boolean') return null;
  const n = Number(value);
  return Number.isFinite(n) ? n : null;
};

const dateOrNull = (value: unknown): string | null =>
  typeof value === 'string' && value !== '' && !Number.isNaN(new Date(value).getTime()) ? value : null;

export const normalizeCaseSource = (value: unknown): OrderCaseSource | null => {
  if (value === 'shop' || value === 'order') return 'shop';
  if (value === 'fresh-market' || value === 'fresh_market' || value === 'taladsod') return 'fresh-market';
  return null;
};

export const normalizeOrderCase = (raw: unknown): OrderCase | null => {
  if (!isRecord(raw)) return null;
  const id = Math.floor(num(raw.id, 0));
  if (id <= 0) return null;

  const orderId = Math.max(0, Math.floor(num(raw.order_id, 0)));
  const kind = plainText(raw.kind, 60);
  const status = plainText(raw.status, 60);
  const amount = numberOrNull(raw.amount);
  const waited = numberOrNull(raw.waited_minutes);
  const stars = numberOrNull(raw.penalty_stars);

  return {
    id,
    source: normalizeCaseSource(raw.source),
    order_id: orderId,
    order_number: plainText(raw.order_number, 80) || (orderId > 0 ? `#${orderId}` : ''),
    shop_name: plainText(raw.shop_name, 200),
    kind,
    kind_label: isThaiText(raw.kind_label) ? raw.kind_label.trim() : KIND_LABELS[kind] ?? 'เรื่องของออเดอร์',
    status,
    status_label: isThaiText(raw.status_label) ? raw.status_label.trim() : STATUS_LOOK[status]?.label ?? 'กำลังดำเนินการ',
    message: isThaiText(raw.message) ? raw.message.trim() : '',
    amount: amount !== null && amount > 0 ? amount : null,
    waited_minutes: waited !== null && waited > 0 ? Math.round(waited) : null,
    reason_code: plainText(raw.reason_code, 60) || null,
    reason: plainText(raw.reason),
    can_give_reason: isTrue(raw.can_give_reason),
    reason_deadline_at: dateOrNull(raw.reason_deadline_at),
    penalty_stars: stars !== null && stars > 0 ? stars : null,
    admin_note: plainText(raw.admin_note),
    resolved_at: dateOrNull(raw.resolved_at),
    created_at: dateOrNull(raw.created_at),
  };
};

/** ข้อความบอกว่าตอนนี้ถึงไหนและมีผลอย่างไร — ใช้ข้อความของ server ก่อน */
export const orderCaseMessage = (item: OrderCase): string => {
  if (item.message) return item.message;
  switch (item.status) {
    case 'waiting_reason':
      return 'กรุณาแจ้งเหตุผล แล้วแอดมินจะพิจารณา';
    case 'open':
      return item.can_give_reason ? 'ยังแจ้งเหตุผลได้จนกว่าแอดมินจะพิจารณา' : 'แอดมินกำลังพิจารณาเหตุผลของร้าน';
    case 'accepted_reason':
      return 'เหตุผลสมควร ไม่มีผลต่อดาวของร้าน';
    case 'warned':
      return 'เหตุผลไม่สมควร ครั้งนี้ตักเตือน ยังไม่ลดดาว';
    case 'penalized':
      return item.penalty_stars !== null
        ? `เหตุผลไม่สมควร นับเป็นรีวิว ${item.penalty_stars} ดาว 1 รายการ คะแนนเฉลี่ยของร้านลดลง`
        : 'เหตุผลไม่สมควร คะแนนเฉลี่ยของร้านลดลง';
    case 'voided':
      return 'แอดมินยกเลิกผลพิจารณาแล้ว ไม่มีผลต่อดาวของร้าน';
    default:
      return '';
  }
};

/** ข้อความเวลาที่ลูกค้ารอ เช่น "1 ชม. 5 นาที" */
export const formatWaited = (minutes: number): string => {
  const total = Math.max(1, Math.round(minutes));
  const hours = Math.floor(total / 60);
  const rest = total % 60;
  if (hours === 0) return `${rest} นาที`;
  return rest === 0 ? `${hours} ชม.` : `${hours} ชม. ${rest} นาที`;
};

export const normalizeOrderCases = (raw: unknown, pagination?: unknown): OrderCaseList => {
  const src = isRecord(raw) ? raw : {};
  const rows = Array.isArray(src.cases) ? src.cases : [];
  const cases = rows.map(normalizeOrderCase).filter((c): c is OrderCase => c !== null);
  const page = isRecord(pagination) ? pagination : {};
  const current = positiveInt(page.current_page, 1);
  return {
    cases,
    needs_reason_count: Math.max(0, Math.floor(num(src.needs_reason_count, 0))),
    pagination: {
      current_page: current,
      last_page: Math.max(current, positiveInt(page.last_page, 1)),
      per_page: positiveInt(page.per_page, 20),
      total: Math.max(0, Math.floor(num(page.total, cases.length))),
    },
  };
};

export interface OrderCaseQuery {
  filter?: OrderCaseFilter;
  source?: OrderCaseSource;
  /** ต้องส่ง source คู่กัน */
  order_id?: number;
  page?: number;
  per_page?: number;
}

export const getOrderCases = async (query: OrderCaseQuery = {}): Promise<ApiResult<OrderCaseList>> => {
  const params: Record<string, unknown> = {};
  if (query.filter && query.filter !== 'all') params.filter = query.filter;
  if (query.source) params.source = query.source;
  if (query.source && query.order_id) params.order_id = query.order_id;
  if (query.page && query.page > 1) params.page = query.page;
  if (query.per_page) params.per_page = query.per_page;

  const res = await apiGet<unknown>('/seller/order-cases', params);
  if (!res.success) return res;
  return { ...res, data: normalizeOrderCases(res.data, res.meta?.pagination) };
};

/** ส่งเหตุผลของเรื่อง (ส่งได้ครั้งเดียว แก้ไม่ได้) — data = เรื่องที่อัปเดตแล้ว หรือ null ถ้า server ไม่ส่งกลับ */
export const giveOrderCaseReason = async (
  caseId: number,
  payload: DeclinePayload
): Promise<ApiResult<OrderCase | null>> => {
  const res = await apiPost<unknown>(`/seller/order-cases/${caseId}/reason`, payload);
  if (!res.success) return res;
  return { ...res, data: normalizeOrderCase(res.data) };
};

/** server รุ่นเก่ายังไม่มีระบบนี้ → ซ่อนเมนู ไม่ใช่แสดงข้อผิดพลาด */
export const isOrderCasesUnsupported = (failure: ApiFailure): boolean =>
  failure.status === 404 && failure.code !== 'CASE_NOT_FOUND';

/** เรื่องเปลี่ยนไปแล้วระหว่างที่ร้านกรอก (ส่งไปแล้ว / ปิดแล้ว / ไม่พบ) → ปิดฟอร์มและโหลดใหม่ */
export const isStaleOrderCase = (failure: ApiFailure): boolean =>
  ['REASON_ALREADY_GIVEN', 'CASE_CLOSED', 'CASE_NOT_FOUND'].includes(failure.code);

/**
 * เลือกเรื่องที่จะแสดงของแต่ละออเดอร์ (ออเดอร์เดียวมีได้หลายเรื่อง เช่น ไม่กดรับ แล้วค่อยปฏิเสธ)
 * เรื่องที่รอเหตุผลจากร้านมาก่อน ถ้าไม่มีใช้เรื่องล่าสุด
 */
export const indexCasesByOrder = (cases: OrderCase[], source: OrderCaseSource): Record<number, OrderCase> => {
  const map: Record<number, OrderCase> = {};
  for (const item of cases) {
    if (item.source !== source || item.order_id <= 0) continue;
    const current = map[item.order_id];
    const better =
      !current ||
      (item.can_give_reason && !current.can_give_reason) ||
      (item.can_give_reason === current.can_give_reason && item.id > current.id);
    if (better) map[item.order_id] = item;
  }
  return map;
};

/** path ของหน้าเรื่องที่แอดมินตรวจ (ส่งออเดอร์มา = เปิดตรงเรื่องของออเดอร์นั้น) */
export const orderCasesPath = (
  target?: { source: OrderCaseSource | null; order_id: number; id?: number } | null
): string => {
  if (!target?.source || !(target.order_id > 0)) return '/merchant/order-cases';
  const focus = target.id && target.id > 0 ? `&case=${target.id}` : '';
  return `/merchant/order-cases?source=${target.source}&order_id=${target.order_id}${focus}`;
};

/** path ของออเดอร์ที่เรื่องนี้พูดถึง */
export const orderPathOfCase = (item: Pick<OrderCase, 'source' | 'order_id'>): string | null => {
  if (!item.source || item.order_id <= 0) return null;
  return item.source === 'shop' ? `/merchant/order/${item.order_id}` : `/merchant/taladsod/orders?focus=${item.order_id}`;
};
