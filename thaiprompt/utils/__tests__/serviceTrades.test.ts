/**
 * ฟอร์มเรียกบริการตามอาชีพ — คำถามตามเรื่องที่เลือก · ตรวจก่อนส่ง · ข้อมูลที่ส่ง
 *
 * รัน: npx jest utils/__tests__/serviceTrades.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  agreementTitle,
  buildCallBody,
  groupCategories,
  jobPaymentTitle,
  normalizeJobPayment,
  normalizeTradeForm,
  normalizeTradeJob,
  parsePriceInput,
  toFormEntries,
  toggleKey,
  topicHints,
  validateCall,
  withProviderWord,
  visibleQuestions,
  type CallDraft,
  type TradeForm,
} from '../serviceTrades';

const RAW = {
  slug: 'roadside-assist',
  provider: 'ช่างช่วยเหลือฉุกเฉิน',
  call: 'เรียกช่างมาที่รถ',
  place: 'roadside',
  now: true,
  topic: { label: 'รถเป็นอะไร', multi: false, options: [{ key: 'tire', label: 'ยางแตก', urgent: true, hint: 'อย่าขับต่อ' }, { key: 'fuel', label: 'น้ำมันหมด' }] },
  questions: [
    { key: 'vehicle', label: 'ประเภทรถ', type: 'choice', required: true, options: [{ key: 'sedan', label: 'เก๋ง' }] },
    { key: 'spare', label: 'มียางอะไหล่ไหม', type: 'choice', required: true, for: ['tire'], options: [{ key: 'yes', label: 'มี' }] },
    { key: 'count', label: 'กี่คัน', type: 'number', min: 1, max: 5 },
  ],
  fee: 30,
  max_photos: 4,
};

const form = normalizeTradeForm(RAW) as TradeForm;

const draft = (patch: Partial<CallDraft> = {}): CallDraft => ({
  topics: ['tire'],
  answers: { vehicle: 'sedan', spare: 'yes' },
  urgency: 'now',
  scheduledAt: null,
  mode: 'onsite',
  point: { latitude: 17.4, longitude: 102.8 },
  address: '',
  landmark: 'หน้าปั๊ม',
  building: '',
  floor: '',
  room: '',
  toAddress: '',
  toPoint: null,
  contactName: 'สมชาย',
  contactPhone: '081-234-5678',
  notes: '',
  payment: 'wallet',
  ...patch,
});

describe('ฟอร์ม', () => {
  it('ถามเฉพาะข้อที่เกี่ยวกับเรื่องที่เลือก', () => {
    expect(visibleQuestions(form, ['tire']).map((q) => q.key)).toEqual(['vehicle', 'spare', 'count']);
    expect(visibleQuestions(form, ['fuel']).map((q) => q.key)).toEqual(['vehicle', 'count']);
    expect(topicHints(form, ['tire'])).toEqual(['อย่าขับต่อ']);
  });

  it('เลือกข้อเดียวแทนที่ หลายข้อเปิดปิดได้', () => {
    expect(toggleKey(['a'], 'b', false)).toEqual(['b']);
    expect(toggleKey(['a'], 'b', true)).toEqual(['a', 'b']);
    expect(toggleKey(['a', 'b'], 'a', true)).toEqual(['b']);
  });

  it('server ส่งรูปแบบที่ใช้ไม่ได้ = null', () => {
    expect(normalizeTradeForm(null)).toBeNull();
    expect(normalizeTradeForm({ topic: { options: [] } })).toBeNull();
  });
});

describe('ตรวจก่อนส่ง', () => {
  it('ครบแล้วไม่มีข้อผิด', () => {
    expect(validateCall(form, draft())).toEqual({});
  });

  it('รถเสียต้องมีหมุดและจุดสังเกต แต่ไม่ต้องมีบ้านเลขที่', () => {
    expect(Object.keys(validateCall(form, draft({ point: null, landmark: ' ' }))).sort()).toEqual(['customer_latitude', 'landmark']);
  });

  it('ข้อบังคับของเรื่องที่เลือกต้องตอบ และตัวเลขต้องอยู่ในช่วง', () => {
    const e = validateCall(form, draft({ answers: { vehicle: 'sedan', count: '9' } }));
    expect(Object.keys(e).sort()).toEqual(['answers.count', 'answers.spare']);
  });

  it('นัดเวลาต้องเป็นอนาคต', () => {
    const now = Date.parse('2026-12-27T10:00:00Z');
    expect(validateCall(form, draft({ urgency: 'schedule' }), now).scheduled_at).toBeTruthy();
    expect(validateCall(form, draft({ urgency: 'schedule', scheduledAt: '2026-12-27T09:00:00Z' }), now).scheduled_at).toBeTruthy();
    expect(validateCall(form, draft({ urgency: 'schedule', scheduledAt: '2026-12-28T09:00:00Z' }), now)).toEqual({});
  });

  it('เรียนออนไลน์ไม่ต้องมีที่อยู่ · งานมีปลายทางต้องบอกปลายทาง', () => {
    expect(validateCall({ ...form, place: 'flexible' }, draft({ mode: 'online', point: null }))).toEqual({});
    expect(Object.keys(validateCall({ ...form, place: 'route' }, draft({ address: 'บ้าน' })))).toEqual(['destination.address']);
  });
});

describe('ข้อมูลที่ส่ง', () => {
  it('ตัดคำตอบของข้อที่ไม่ได้ถามแล้ว และงานด่วนไม่ส่งเวลานัด', () => {
    const body = buildCallBody(form, draft({ topics: ['fuel'], scheduledAt: '2026-12-28T09:00:00Z' }), { categoryId: 7 });
    expect(body.answers).toEqual({ vehicle: 'sedan' });
    expect(body.scheduled_at).toBeUndefined();
    expect(body.category_id).toBe(7);
    expect(body.contact_phone).toBe('0812345678');
    expect(body.customer_notes).toBeUndefined();
  });

  it('แตกเป็นช่อง multipart ที่ Laravel อ่านได้', () => {
    expect(toFormEntries({ topics: ['a', 'b'], answers: { x: ['1'], y: 'z' }, n: 5, skip: null })).toEqual([
      ['topics[]', 'a'],
      ['topics[]', 'b'],
      ['answers[x][]', '1'],
      ['answers[y]', 'z'],
      ['n', '5'],
    ]);
  });
});

describe('สรุปงานและข้อตกลง', () => {
  it('การจองรุ่นเก่าไม่มีสรุป', () => {
    expect(normalizeTradeJob(null)).toBeNull();
    expect(normalizeTradeJob(undefined)).toBeNull();
  });

  it('รับเฉพาะรูป https และเติมคำบนปุ่มที่ขาด', () => {
    const job = normalizeTradeJob({ headline: 'ยางแตก', photos: ['https://a/b', 'http://x', 1], steps: ['ออกรถ'], hidden_answers: 1 });
    expect(job?.photos).toEqual(['https://a/b']);
    expect(job?.steps[0]).toBe('ออกรถ');
    expect(job?.steps[2]).toBe('งานเสร็จแล้ว');
    expect(job?.has_hidden).toBe(true);
  });

  it('หัวข้อบอกว่าใครต้องตอบ', () => {
    const base = { price: 500, scheduled_at: null, note: null, proposed_at: null, can_respond: false };
    expect(agreementTitle({ ...base, status: 'proposed', mine: true }, 'หมอนวด')).toBe('รอหมอนวดยืนยัน');
    expect(agreementTitle({ ...base, status: 'proposed', mine: false }, 'หมอนวด')).toBe('หมอนวดเสนอมา');
    expect(agreementTitle({ ...base, status: 'declined', mine: true }, 'หมอนวด')).toBe('หมอนวดขอคุยเพิ่ม');
  });

  it('ใช้คำเรียกของอาชีพแทนคำว่าช่าง', () => {
    expect(withProviderWord('รอช่างยืนยัน', 'หมอนวด')).toBe('รอหมอนวดยืนยัน');
    expect(withProviderWord('รอช่างยืนยัน', null)).toBe('รอช่างยืนยัน');
  });

  it('อ่านราคาที่พิมพ์', () => {
    expect(parsePriceInput('1,500')).toBe(1500);
    expect(parsePriceInput(' ')).toBeNull();
    expect(parsePriceInput('ห้าร้อย')).toBeNaN();
  });

  it('จัดกลุ่มหมวดตามลำดับ', () => {
    expect(groupCategories([{ group: 'รถ', id: 1 }, { group: 'บ้าน', id: 2 }, { group: 'รถ', id: 3 }]).map((g) => [g.title, g.items.length])).toEqual([['รถ', 2], ['บ้าน', 1]]);
  });
});

describe('ค่างานที่จ่ายผ่านแพลตฟอร์ม', () => {
  it('server รุ่นเก่าหรือยังไม่มีราคา = ไม่มีเรื่องเงินให้แสดง', () => {
    expect(normalizeJobPayment(undefined)).toBeNull();
    expect(normalizeJobPayment({ state: 'อะไรไม่รู้' })).toBeNull();
    expect(normalizeTradeJob({ headline: 'ยางแตก' })?.payment).toBeNull();
  });

  it('อ่านยอดและสิทธิ์ตามที่ server บอก ไม่เดาเอง', () => {
    const p = normalizeJobPayment({ state: 'none', amount: 1000, gp_percent: 10, gp_amount: 100, provider_amount: 900, can_pay: true, wallet_available: 0 });
    expect(p).toMatchObject({ amount: 1000, provider_amount: 900, can_pay: true, wallet_available: 0, can_confirm: false, release_hours: 24 });
  });

  it('สถานะเดียวกันพูดคนละมุม', () => {
    expect(jobPaymentTitle('released', 'customer')).toBe('จ่ายค่างานแล้ว');
    expect(jobPaymentTitle('released', 'provider')).toBe('เข้ากระเป๋าคุณแล้ว');
  });
});
