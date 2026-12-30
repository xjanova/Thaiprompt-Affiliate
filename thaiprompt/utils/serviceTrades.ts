/**
 * เรียกบริการตามอาชีพ — ตัวช่วยแบบ pure ของฟอร์มและสรุปงาน
 *
 * คำถามของแต่ละอาชีพมาจาก server (GET /service-categories/{id}/form) เพิ่มอาชีพได้โดยไม่ต้องออกแอปรุ่นใหม่
 * ไม่ import react-native — ทดสอบด้วย jest ได้ตรงๆ (utils/__tests__/serviceTrades.test.ts)
 */

import { normalizeCourierOrder, type CourierOrder } from '@/utils/expressDelivery';

export type TradePlace = 'onsite' | 'roadside' | 'route' | 'flexible';
export type TradeQuestionType = 'choice' | 'multi' | 'number' | 'text';

export interface TradeOption {
  key: string;
  label: string;
}

export interface TradeTopic extends TradeOption {
  urgent: boolean;
  hint: string | null;
}

export interface TradeQuestion {
  key: string;
  label: string;
  type: TradeQuestionType;
  required: boolean;
  /** ผู้ให้บริการเห็นหลังรับงานเท่านั้น */
  private: boolean;
  /** ถามเฉพาะเมื่อเลือกเรื่องเหล่านี้ (ว่าง = ถามเสมอ) */
  for: string[];
  options: TradeOption[];
  min: number | null;
  max: number | null;
  unit: string | null;
  placeholder: string | null;
}

export interface TradeForm {
  slug: string;
  provider: string;
  call: string;
  place: TradePlace;
  now: boolean;
  topicLabel: string;
  topicMulti: boolean;
  topics: TradeTopic[];
  questions: TradeQuestion[];
  photo: string | null;
  maxPhotos: number;
  safety: string | null;
  routeLabels: [string, string];
  fee: number;
}

export type TradeAnswer = string | string[];

export interface CallPoint {
  latitude: number;
  longitude: number;
}

/** สิ่งที่ลูกค้ากรอกในฟอร์ม */
export interface CallDraft {
  topics: string[];
  answers: Record<string, TradeAnswer>;
  urgency: 'now' | 'schedule';
  scheduledAt: string | null;
  mode: 'onsite' | 'online';
  point: CallPoint | null;
  address: string;
  landmark: string;
  building: string;
  floor: string;
  room: string;
  toAddress: string;
  toPoint: CallPoint | null;
  contactName: string;
  contactPhone: string;
  notes: string;
  payment: 'wallet' | 'tpix';
}

const str = (v: unknown): string | null => (typeof v === 'string' && v.trim() ? v : null);
const list = (v: unknown): any[] => (Array.isArray(v) ? v : []);
const numOrNull = (v: unknown): number | null => {
  if (v === null || v === undefined || v === '') return null;
  const n = Number(v);
  return Number.isFinite(n) ? n : null;
};

const toOption = (o: any): TradeOption => ({ key: String(o?.key ?? ''), label: String(o?.label ?? '') });

/** แปลงคำตอบของ server ให้พร้อมใช้ (ชนิดคำถามที่แอปรุ่นนี้ไม่รู้จัก = ช่องพิมพ์) */
export const normalizeTradeForm = (raw: any): TradeForm | null => {
  if (!raw || typeof raw !== 'object' || !raw.topic) return null;
  const topics = list(raw.topic.options)
    .map((o): TradeTopic => ({ ...toOption(o), urgent: !!o?.urgent, hint: str(o?.hint) }))
    .filter((o) => o.key);
  if (topics.length === 0) return null;
  const places: TradePlace[] = ['onsite', 'roadside', 'route', 'flexible'];
  const types: TradeQuestionType[] = ['choice', 'multi', 'number', 'text'];
  const labels = list(raw.route_labels);
  return {
    slug: String(raw.slug ?? ''),
    provider: str(raw.provider) ?? 'ผู้ให้บริการ',
    call: str(raw.call) ?? 'เรียกบริการ',
    place: places.includes(raw.place) ? raw.place : 'onsite',
    now: !!raw.now,
    topicLabel: str(raw.topic.label) ?? 'ต้องการอะไร',
    topicMulti: !!raw.topic.multi,
    topics,
    questions: list(raw.questions)
      .map((q): TradeQuestion => ({
        key: String(q?.key ?? ''),
        label: String(q?.label ?? ''),
        type: types.includes(q?.type) ? q.type : 'text',
        required: !!q?.required,
        private: !!q?.private,
        for: list(q?.for).map(String),
        options: list(q?.options).map(toOption),
        min: numOrNull(q?.min),
        max: numOrNull(q?.max),
        unit: str(q?.unit),
        placeholder: str(q?.placeholder),
      }))
      .filter((q) => q.key),
    photo: str(raw.photo),
    maxPhotos: Math.max(0, numOrNull(raw.max_photos) ?? 0),
    safety: str(raw.safety),
    routeLabels: [str(labels[0]) ?? 'จุดรับ', str(labels[1]) ?? 'ปลายทาง'],
    fee: numOrNull(raw.fee) ?? 0,
  };
};

/** คำถามที่ต้องแสดงตามเรื่องที่เลือก */
export const visibleQuestions = (form: TradeForm, topics: string[]): TradeQuestion[] =>
  form.questions.filter((q) => q.for.length === 0 || q.for.some((k) => topics.includes(k)));

/** คำแนะนำระหว่างรอของเรื่องที่เลือก */
export const topicHints = (form: TradeForm, topics: string[]): string[] =>
  form.topics.filter((t) => topics.includes(t.key) && t.hint).map((t) => t.hint as string);

/** แตะตัวเลือก: เลือกได้ข้อเดียว = แทนที่ · หลายข้อ = เปิด/ปิด */
export const toggleKey = (selected: string[], key: string, multi: boolean): string[] => {
  if (!multi) return [key];
  return selected.includes(key) ? selected.filter((k) => k !== key) : [...selected, key];
};

/** ปุ่ม − + ของช่องตัวเลข: ว่างอยู่ = เริ่มที่ค่าต่ำสุด และไม่ออกนอกช่วง */
export const stepNumber = (value: string, by: number, min?: number | null, max?: number | null): string => {
  const low = min ?? 0;
  const high = max ?? 999999;
  const next = value.trim() === '' ? low : (Number(value) || 0) + by;
  return String(Math.min(high, Math.max(low, next)));
};

const answered = (value: TradeAnswer | undefined): boolean =>
  Array.isArray(value) ? value.length > 0 : typeof value === 'string' && value.trim() !== '';

/**
 * ตรวจฟอร์มก่อนส่ง (server ตรวจซ้ำเสมอ) — คีย์ตรงกับ errors ของ server จึงใช้แสดงผลร่วมกันได้
 */
export const validateCall = (form: TradeForm, draft: CallDraft, nowMs: number = Date.now()): Record<string, string> => {
  const e: Record<string, string> = {};
  if (draft.topics.length === 0) e.topics = `เลือกก่อนนะ: ${form.topicLabel}`;
  for (const q of visibleQuestions(form, draft.topics)) {
    const value = draft.answers[q.key];
    if (!answered(value)) {
      if (q.required) e[`answers.${q.key}`] = `ตอบข้อนี้ก่อนนะ: ${q.label}`;
      continue;
    }
    if (q.type === 'number') {
      const n = Number(value);
      if (!Number.isInteger(n) || (q.min !== null && n < q.min) || (q.max !== null && n > q.max)) {
        e[`answers.${q.key}`] = `${q.label} ใส่ได้ ${q.min ?? 0} ถึง ${q.max ?? 999999}`;
      }
    }
  }
  if (draft.urgency !== 'now' || !form.now) {
    const at = draft.scheduledAt ? Date.parse(draft.scheduledAt) : NaN;
    if (!Number.isFinite(at)) e.scheduled_at = 'เลือกวันและเวลาก่อนนะ';
    else if (at <= nowMs) e.scheduled_at = 'เวลานี้ผ่านไปแล้ว เลือกใหม่นะ';
  }
  const online = form.place === 'flexible' && draft.mode === 'online';
  if (!online) {
    if (!draft.point) e.customer_latitude = 'ปักหมุดตำแหน่งก่อนนะ';
    if (form.place === 'roadside') {
      if (!draft.landmark.trim()) e.landmark = 'บอกจุดสังเกตใกล้รถ เช่น ปั๊มหรือหลัก กม.';
    } else if (!draft.address.trim()) {
      e.customer_address = 'ใส่ที่อยู่ก่อนนะ';
    }
    if (form.place === 'route' && !draft.toAddress.trim()) e['destination.address'] = `ใส่${form.routeLabels[1]}ก่อนนะ`;
  }
  return e;
};

/** ข้อมูลที่ส่งไป POST /bookings (ตัดคำตอบของข้อที่ไม่ได้ถามแล้วทิ้ง) */
export const buildCallBody = (
  form: TradeForm,
  draft: CallDraft,
  target: { categoryId?: number | null; serviceId?: number | null; options?: string[] }
): Record<string, unknown> => {
  const online = form.place === 'flexible' && draft.mode === 'online';
  const now = form.now && draft.urgency === 'now';
  const answers: Record<string, TradeAnswer> = {};
  for (const q of visibleQuestions(form, draft.topics)) {
    const value = draft.answers[q.key];
    if (answered(value)) answers[q.key] = Array.isArray(value) ? value : (value as string).trim();
  }
  const optional: Record<string, string> = online
    ? {}
    : {
        customer_address: draft.address.trim(),
        landmark: draft.landmark.trim(),
        building_name: draft.building.trim(),
        floor_number: draft.floor.trim(),
        room_number: draft.room.trim(),
      };
  const body: Record<string, unknown> = {
    ...(target.serviceId ? { service_id: target.serviceId } : { category_id: target.categoryId }),
    topics: draft.topics,
    answers,
    urgency: now ? 'now' : 'schedule',
    ...(now ? {} : { scheduled_at: draft.scheduledAt }),
    ...(form.place === 'flexible' ? { mode: draft.mode } : {}),
    ...(!online && draft.point ? { customer_latitude: draft.point.latitude, customer_longitude: draft.point.longitude } : {}),
    contact_name: draft.contactName.trim(),
    contact_phone: draft.contactPhone.replace(/\D/g, ''),
    customer_notes: draft.notes.trim().slice(0, 1000),
    payment_method: draft.payment,
  };
  for (const [k, v] of Object.entries(optional)) if (v) body[k] = v;
  for (const k of ['contact_name', 'contact_phone', 'customer_notes']) if (!body[k]) delete body[k];
  if (form.place === 'route') {
    body.destination = {
      address: draft.toAddress.trim(),
      ...(draft.toPoint ? { latitude: draft.toPoint.latitude, longitude: draft.toPoint.longitude } : {}),
    };
  }
  if (target.options?.length) body.selected_options = target.options;
  return body;
};

/** แตกข้อมูลซ้อนชั้นเป็นช่องของ multipart (Laravel อ่าน a[b][] ได้) — ใช้ตอนแนบรูป */
export const toFormEntries = (value: unknown, prefix = ''): Array<[string, string]> => {
  if (value === null || value === undefined) return [];
  if (Array.isArray(value)) return value.flatMap((v) => toFormEntries(v, `${prefix}[]`));
  if (typeof value === 'object') {
    return Object.entries(value as Record<string, unknown>).flatMap(([k, v]) => toFormEntries(v, prefix ? `${prefix}[${k}]` : k));
  }
  return [[prefix, String(value)]];
};

// =====================================================
// สรุปงานหลังเรียก (BookingIntakePresenter ของ server)
// =====================================================

export interface JobAgreement {
  status: 'proposed' | 'accepted' | 'declined';
  mine: boolean;
  price: number | null;
  scheduled_at: string | null;
  note: string | null;
  proposed_at: string | null;
  can_respond: boolean;
}

export type JobPaymentState = 'none' | 'held' | 'disputed' | 'released' | 'refunded';

/** ค่างานที่จ่ายผ่านแพลตฟอร์ม — server คำนวณยอดและสิทธิ์ให้ครบ */
export interface JobPayment {
  state: JobPaymentState;
  amount: number;
  gp_percent: number;
  gp_amount: number;
  provider_amount: number;
  refunded_amount: number;
  release_hours: number;
  release_due_at: string | null;
  can_pay: boolean;
  wallet_available: number | null;
  can_confirm: boolean;
  can_report: boolean;
  can_return: boolean;
}

/** เรื่องที่ลูกค้าแจ้งได้ (คีย์ตรงกับ JobPayments::REPORT_TYPES ของ server) */
export const JOB_REPORT_TYPES = [
  { key: 'service_quality', label: 'งานไม่เรียบร้อย' },
  { key: 'no_show', label: 'ไม่มาทำงาน' },
  { key: 'overcharge', label: 'เรียกเงินเพิ่ม' },
  { key: 'property_damage', label: 'ของเสียหาย' },
  { key: 'other', label: 'เรื่องอื่น' },
] as const;

export const normalizeJobPayment = (raw: any): JobPayment | null => {
  if (!raw || typeof raw !== 'object' || !['none', 'held', 'disputed', 'released', 'refunded'].includes(raw.state)) return null;
  return {
    state: raw.state,
    amount: numOrNull(raw.amount) ?? 0,
    gp_percent: numOrNull(raw.gp_percent) ?? 0,
    gp_amount: numOrNull(raw.gp_amount) ?? 0,
    provider_amount: numOrNull(raw.provider_amount) ?? 0,
    refunded_amount: numOrNull(raw.refunded_amount) ?? 0,
    release_hours: numOrNull(raw.release_hours) ?? 24,
    release_due_at: str(raw.release_due_at),
    can_pay: !!raw.can_pay,
    wallet_available: numOrNull(raw.wallet_available),
    can_confirm: !!raw.can_confirm,
    can_report: !!raw.can_report,
    can_return: !!raw.can_return,
  };
};

export const jobPaymentTitle = (state: JobPaymentState, viewer: 'customer' | 'provider'): string =>
  ({
    none: '',
    held: viewer === 'customer' ? 'ระบบพักเงินไว้' : 'ลูกค้าจ่ายแล้ว ระบบพักเงินไว้',
    disputed: viewer === 'customer' ? 'ทีมงานกำลังตรวจ เงินยังพักอยู่' : 'ลูกค้าแจ้งปัญหา เงินพักไว้รอทีมงานตัดสิน',
    released: viewer === 'customer' ? 'จ่ายค่างานแล้ว' : 'เข้ากระเป๋าคุณแล้ว',
    refunded: viewer === 'customer' ? 'คืนค่างานให้คุณแล้ว' : 'คืนลูกค้าแล้ว',
  })[state];

export interface TradeJob {
  /** ชื่ออาชีพ/บริการ */
  name: string;
  provider_word: string;
  headline: string;
  urgent: boolean;
  when_text: string;
  online: boolean;
  topics: TradeOption[];
  answers: Array<{ key: string; label: string; text: string }>;
  has_hidden: boolean;
  notes: string | null;
  photos: string[];
  destination: { label: string; address: string | null; latitude: number | null; longitude: number | null } | null;
  reference_price: number | null;
  steps: [string, string, string];
  checklist: string[];
  safety: string | null;
  fee: number;
  /** held = ล็อกไว้รอคนรับงาน · taken = ตัดแล้ว · returned = คืนแล้ว */
  fee_state: 'held' | 'taken' | 'returned' | null;
  cancel_keeps_fee: boolean;
  agreement: JobAgreement | null;
  agreed_price: number | null;
  /** null = ยังไม่มีราคา หรือ server รุ่นเก่า */
  payment: JobPayment | null;
  can_propose: boolean;
  can_chat: boolean;
  can_withdraw: boolean;
  /** 📦 งานส่งของด่วนของร้านค้า: คนส่ง = ข้อมูลรับของ (normalizeCourierOrder) · ลูกค้า = ลิงก์กลับคำสั่งซื้อ */
  order: { courier: CourierOrder | null; id: number | null; order_number: string } | null;
}

/** คำสั่งซื้อที่ผูกกับงาน — server รุ่นเก่าหรืองานทั่วไป = null */
const linkedOrder = (raw: any): TradeJob['order'] => {
  const number = str(raw?.order_number);
  if (!number) return null;
  const id = Number(raw.id);
  return { courier: raw.store_name ? normalizeCourierOrder(raw) : null, id: Number.isInteger(id) && id > 0 ? id : null, order_number: number };
};

/** null = การจองรุ่นเก่า (จ่ายค่างานผ่านระบบ) → หน้าจอใช้แบบเดิม */
export const normalizeTradeJob = (raw: any): TradeJob | null => {
  if (!raw || typeof raw !== 'object') return null;
  const a = raw.agreement;
  const d = raw.destination;
  const steps = list(raw.steps);
  return {
    name: str(raw.name) ?? 'งานบริการ',
    provider_word: str(raw.provider_word) ?? 'ผู้ให้บริการ',
    headline: str(raw.headline) ?? 'งานบริการ',
    urgent: !!raw.urgent,
    when_text: str(raw.when_text) ?? '-',
    online: !!raw.online,
    topics: list(raw.topics).map(toOption),
    answers: list(raw.answers).map((x) => ({ key: String(x?.key ?? ''), label: String(x?.label ?? ''), text: String(x?.text ?? '') })),
    has_hidden: Number(raw.hidden_answers) > 0 || !!raw.has_hidden_notes,
    notes: str(raw.notes),
    photos: list(raw.photos).filter((u) => typeof u === 'string' && /^https:\/\//i.test(u)),
    destination: d
      ? { label: str(d.label) ?? 'ปลายทาง', address: str(d.address), latitude: numOrNull(d.latitude), longitude: numOrNull(d.longitude) }
      : null,
    reference_price: numOrNull(raw.reference_price),
    steps: [str(steps[0]) ?? 'เริ่มเดินทาง', str(steps[1]) ?? 'ถึงแล้ว เริ่มงาน', str(steps[2]) ?? 'งานเสร็จแล้ว'],
    checklist: list(raw.checklist).filter((x) => typeof x === 'string'),
    safety: str(raw.safety),
    fee: numOrNull(raw.fee) ?? 0,
    fee_state: raw.fee_state === 'held' || raw.fee_state === 'taken' || raw.fee_state === 'returned' ? raw.fee_state : null,
    cancel_keeps_fee: !!raw.cancel_keeps_fee,
    agreement:
      a && ['proposed', 'accepted', 'declined'].includes(a.status)
        ? {
            status: a.status,
            mine: !!a.mine,
            price: numOrNull(a.price),
            scheduled_at: str(a.scheduled_at),
            note: str(a.note),
            proposed_at: str(a.proposed_at),
            can_respond: !!a.can_respond,
          }
        : null,
    agreed_price: numOrNull(raw.agreed_price),
    payment: normalizeJobPayment(raw.payment),
    can_propose: !!raw.can_propose,
    can_chat: !!raw.can_chat,
    can_withdraw: !!raw.can_withdraw,
    order: linkedOrder(raw.order),
  };
};

/** ข้อความกลางที่เขียนว่า "ช่าง" → คำเรียกของอาชีพนั้น (หมอนวด ครูสอนพิเศษ ...) */
export const withProviderWord = (text: string, word: string | null | undefined): string => (word ? text.replace(/ช่าง/g, word) : text);

/** หัวข้อการ์ดข้อตกลง (other = คำเรียกอีกฝ่าย) */
export const agreementTitle = (a: JobAgreement, other: string): string => {
  if (a.status === 'accepted') return 'ตกลงกันแล้ว';
  if (a.status === 'declined') return a.mine ? `${other}ขอคุยเพิ่ม` : 'คุณขอคุยเพิ่ม';
  return a.mine ? `รอ${other}ยืนยัน` : `${other}เสนอมา`;
};

/** ราคาที่พิมพ์ → ตัวเลข (ว่าง = ไม่ระบุ · ผิดรูปแบบ = NaN) */
export const parsePriceInput = (text: string): number | null => {
  const t = text.replace(/[,\s]/g, '');
  if (!t) return null;
  return /^\d{1,7}(\.\d{1,2})?$/.test(t) ? Number(t) : NaN;
};

/** จัดหมวดเป็นกลุ่มตามที่ server บอก (คงลำดับที่ส่งมา · server รุ่นเก่าไม่มีกลุ่ม = กลุ่มเดียวไม่มีชื่อ) */
export const groupCategories = <T extends { group?: string | null }>(items: T[]): Array<{ title: string; items: T[] }> => {
  const out: Array<{ title: string; items: T[] }> = [];
  for (const item of items) {
    const title = (item.group || '').trim();
    const found = out.find((g) => g.title === title);
    if (found) found.items.push(item);
    else out.push({ title, items: [item] });
  }
  return out;
};
