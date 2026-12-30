/**
 * ความถนัดของผู้รับงานต่อประเภทงาน — ตัวช่วยแบบ pure (ตัวเลือกมาจาก server: registration-options → skill_form)
 *
 * ไม่เลือกเลย = รับทุกแบบ · server ตัดตัวเลือกที่ไม่มีจริงทิ้งเอง
 */

import { toggleKey, type TradeOption } from './serviceTrades';

export interface SkillQuestion {
  key: string;
  label: string;
  options: TradeOption[];
}

export interface SkillForm {
  topic: { label: string; options: TradeOption[] };
  match: SkillQuestion[];
  asksGender: boolean;
}

export interface TradeSkills {
  topics: string[];
  match: Record<string, string[]>;
  /** ปีประสบการณ์แบบที่พิมพ์ ('' = ไม่กรอก) */
  years: string;
  /** ขอบเขตงานที่เขียนเอง ลูกค้าเห็นก่อนเรียก */
  does: string;
  not: string;
}

/** ความถนัดของทุกประเภทที่เลือก (key = id ประเภทงาน) */
export type SkillMap = Record<number, TradeSkills>;

export type Gender = 'female' | 'male';
export const GENDER_CHOICES: ReadonlyArray<{ key: Gender | null; label: string }> = [
  { key: 'female', label: 'หญิง' },
  { key: 'male', label: 'ชาย' },
  { key: null, label: 'ไม่ระบุ' },
];

/** เลือกประเภทงานได้มากสุด (ตรงกับ server) */
export const MAX_TRADES = 10;
export const MAX_YEARS = 60;

export const EMPTY_SKILLS: TradeSkills = { topics: [], match: {}, years: '', does: '', not: '' };

/** ขอบเขตงานยาวสุดต่อช่อง (ตรงกับ server) */
export const MAX_SCOPE = 300;

const list = (v: unknown): any[] => (Array.isArray(v) ? v : []);
const keys = (v: unknown): string[] => list(v).filter((x) => typeof x === 'string' || typeof x === 'number').map(String);
const options = (v: unknown): TradeOption[] =>
  list(v)
    .map((o) => ({ key: String(o?.key ?? ''), label: String(o?.label ?? '') }))
    .filter((o) => o.key && o.label);

const text = (v: unknown): string => (typeof v === 'string' ? v : '');

export const toGender = (v: unknown): Gender | null => (v === 'female' || v === 'male' ? v : null);

/** server รุ่นเก่าไม่ส่ง skill_form = null (ไม่แสดงส่วนความถนัด) */
export const normalizeSkillForm = (raw: any): SkillForm | null => {
  const topics = options(raw?.topic?.options);
  if (topics.length === 0) return null;
  return {
    topic: { label: String(raw.topic.label || 'งานที่ทำได้'), options: topics },
    match: list(raw.match)
      .map((q) => ({ key: String(q?.key ?? ''), label: String(q?.label ?? ''), options: options(q?.options) }))
      .filter((q) => q.key && q.options.length > 0),
    asksGender: raw.asks_gender === true,
  };
};

export const normalizeSkills = (raw: any): TradeSkills => {
  const match: Record<string, string[]> = {};
  // PHP ส่งออบเจกต์ว่างมาเป็น []
  if (raw?.match && typeof raw.match === 'object' && !Array.isArray(raw.match)) {
    for (const [k, v] of Object.entries(raw.match)) match[k] = keys(v);
  }
  const years = Number(raw?.years);
  return { topics: keys(raw?.topics), match, years: Number.isFinite(years) && years > 0 ? String(years) : '', does: text(raw?.does), not: text(raw?.not) };
};

export const toggleTopic = (s: TradeSkills, key: string): TradeSkills => ({ ...s, topics: toggleKey(s.topics, key, true) });

export const toggleMatch = (s: TradeSkills, question: string, key: string): TradeSkills => ({
  ...s,
  match: { ...s.match, [question]: toggleKey(s.match[question] ?? [], key, true) },
});

/** ช่องปี: ตัวเลขเท่านั้น ไม่เกิน 60 */
export const cleanYears = (text: string): string => {
  const n = Number(text.replace(/\D/g, '').slice(0, 2));
  return n > 0 ? String(Math.min(MAX_YEARS, n)) : '';
};

/** ข้อความสรุปใต้ชื่อประเภทงาน */
export const skillSummary = (s: TradeSkills | undefined): string => {
  const picked = s ? s.topics.length + Object.values(s.match).reduce((sum, v) => sum + v.length, 0) : 0;
  const base = picked > 0 ? `เลือกความถนัดไว้ ${picked} ข้อ` : 'รับทุกแบบ';
  return [base, s?.years ? `ประสบการณ์ ${s.years} ปี` : '', s?.does.trim() ? 'บอกขอบเขตงานแล้ว' : ''].filter(Boolean).join(' · ');
};

export interface SkillsBody {
  topics: string[];
  match: Record<string, string[]>;
  years: number | null;
  does: string;
  not: string;
}

/** ข้อมูลที่ส่ง server: เฉพาะประเภทที่เลือกอยู่ */
export const skillsBody = (categories: number[], skills: SkillMap): Record<string, SkillsBody> => {
  const out: Record<string, SkillsBody> = {};
  for (const id of categories) {
    const s = skills[id] ?? EMPTY_SKILLS;
    out[String(id)] = { topics: s.topics, match: s.match, years: s.years ? Number(s.years) : null, does: s.does.trim(), not: s.not.trim() };
  }
  return out;
};

/** แบบ multipart: skills[3][topics][] ... (years ส่งเสมอ เพื่อให้ server รู้ว่าล้างความถนัด) */
export const skillsFormEntries = (body: ReturnType<typeof skillsBody>): Array<[string, string]> => {
  const out: Array<[string, string]> = [];
  for (const [id, s] of Object.entries(body)) {
    out.push([`skills[${id}][years]`, s.years ? String(s.years) : '']);
    out.push([`skills[${id}][does]`, s.does], [`skills[${id}][not]`, s.not]);
    for (const t of s.topics) out.push([`skills[${id}][topics][]`, t]);
    for (const [q, values] of Object.entries(s.match)) for (const v of values) out.push([`skills[${id}][match][${q}][]`, v]);
  }
  return out;
};
