/**
 * คู่มือใช้งานทีละขั้นจากหน้าจอจริง (ห้องเรียน) — ตัวเดียวกับที่เว็บแสดงที่ /user/classroom/guides/{slug}
 *
 *   GET /classroom/guides          → สรุปคู่มือทั้งหมด (role · จำนวนบท/ขั้นตอน · ภาพปก · รายชื่อบท)
 *   GET /classroom/guides/{slug}   → คู่มือเต็ม: บท → ขั้นตอน → image_url + marks[].box (% ของภาพ) + open_url
 *
 * - อ่านอย่างเดียว ไม่ผูกกับการสอบ · ความคืบหน้า (บทที่อ่านจบ) เก็บในเครื่องด้วย AsyncStorage (เหมือน localStorage บนเว็บ)
 * - server รุ่นเก่าที่ยังไม่มีเส้นนี้ = 404 → หน้าจอซ่อนส่วนคู่มือเงียบๆ
 * - ทุกฟิลด์ผ่านตัวแปลง (normalize*) ก่อนถึงหน้าจอ: ค่าหาย/ชนิดแปลก = ค่าปลอดภัย ไม่ทำแอปล้ม
 * - รูปต้องเป็น https เท่านั้น (กันลิงก์แปลกจาก payload)
 */

import AsyncStorage from '@react-native-async-storage/async-storage';
import { apiGet, num, type ApiResult } from '@/services/api/client';

// =====================================================
// ชนิดข้อมูล
// =====================================================

export interface GuideMarkBox {
  /** ตำแหน่งเป็น % ของภาพ (0–100) */
  x: number;
  y: number;
  w: number;
  h: number;
}

export interface GuideMark {
  /** หมายเลขบนภาพ (เริ่ม 1) */
  n: number;
  text: string;
  /** null = ภาพยังไม่ได้ถ่าย/หาตำแหน่งไม่เจอ → แสดงแค่ข้อความ */
  box: GuideMarkBox | null;
}

export interface GuideStep {
  id: string;
  /** ลำดับขั้นตลอดทั้งเล่ม (ไม่รีเซ็ตทุกบท) */
  number: number;
  title: string;
  body: string;
  tip: string | null;
  warn: string | null;
  image_url: string | null;
  image_width: number;
  image_height: number;
  marks: GuideMark[];
  /** ลิงก์หน้าจริงบนเว็บ (null = ไม่มี) */
  open_url: string | null;
}

export interface GuideChapterSummary {
  slug: string;
  icon: string;
  title: string;
  step_count: number;
}

export interface GuideChapter {
  slug: string;
  icon: string;
  title: string;
  summary: string;
  steps: GuideStep[];
}

export interface GuideSummary {
  slug: string;
  /** seller | rider | buyer | (อื่นๆ) */
  role: string;
  /** ชื่อหมวดตามงานที่ทำ (ว่าง = เซิร์ฟเวอร์รุ่นเก่ายังไม่ส่งมา) */
  category_label: string;
  title: string;
  summary: string;
  chapter_count: number;
  step_count: number;
  cover_url: string | null;
  chapters: GuideChapterSummary[];
}

export interface GuideDetail {
  slug: string;
  role: string;
  title: string;
  summary: string;
  captured_note: string;
  chapters: GuideChapter[];
}

// =====================================================
// ตัวแปลงค่า (export ให้เทสต์)
// =====================================================

const str = (value: unknown): string => (typeof value === 'string' ? value.trim() : '');
const strOrNull = (value: unknown): string | null => {
  const s = str(value);
  return s.length > 0 ? s : null;
};

/** รูปที่แสดงได้: https เท่านั้น (http/ข้อมูลแปลก = ไม่แสดง) */
export const safeGuideImage = (value: unknown): string | null => {
  const s = strOrNull(value);
  return s && /^https:\/\//i.test(s) ? s : null;
};

const pct = (value: unknown): number => Math.min(100, Math.max(0, num(value, 0)));

export const normalizeGuideMark = (raw: any, index: number): GuideMark => {
  const box = raw?.box;
  const hasBox = !!box && typeof box === 'object';
  const parsed: GuideMarkBox | null = hasBox
    ? { x: pct(box.x), y: pct(box.y), w: pct(box.w), h: pct(box.h) }
    : null;
  // กรอบกว้าง/สูง 0 = วาดไม่ได้ → แสดงแค่ข้อความ
  const drawable = parsed !== null && parsed.w > 0 && parsed.h > 0 ? parsed : null;
  return {
    n: Math.max(1, Math.round(num(raw?.n, index + 1))),
    text: str(raw?.text),
    box: drawable,
  };
};

export const normalizeGuideStep = (raw: any, index: number): GuideStep => ({
  id: str(raw?.id) || `step-${index + 1}`,
  number: Math.max(1, Math.round(num(raw?.number, index + 1))),
  title: str(raw?.title),
  body: str(raw?.body),
  tip: strOrNull(raw?.tip),
  warn: strOrNull(raw?.warn),
  image_url: safeGuideImage(raw?.image_url),
  image_width: Math.max(0, Math.round(num(raw?.image_width, 0))),
  image_height: Math.max(0, Math.round(num(raw?.image_height, 0))),
  marks: Array.isArray(raw?.marks) ? raw.marks.map(normalizeGuideMark) : [],
  open_url: safeGuideImage(raw?.open_url),
});

export const normalizeGuideChapter = (raw: any, index: number): GuideChapter => ({
  slug: str(raw?.slug) || `chapter-${index + 1}`,
  icon: str(raw?.icon) || '📘',
  title: str(raw?.title),
  summary: str(raw?.summary),
  steps: Array.isArray(raw?.steps) ? raw.steps.map(normalizeGuideStep) : [],
});

export const normalizeGuideSummary = (raw: any): GuideSummary => ({
  slug: str(raw?.slug),
  role: str(raw?.role),
  category_label: str(raw?.category_label),
  title: str(raw?.title),
  summary: str(raw?.summary),
  chapter_count: Math.max(0, Math.round(num(raw?.chapter_count, 0))),
  step_count: Math.max(0, Math.round(num(raw?.step_count, 0))),
  cover_url: safeGuideImage(raw?.cover_url),
  chapters: Array.isArray(raw?.chapters)
    ? raw.chapters.map((c: any, i: number) => ({
        slug: str(c?.slug) || `chapter-${i + 1}`,
        icon: str(c?.icon) || '📘',
        title: str(c?.title),
        step_count: Math.max(0, Math.round(num(c?.step_count, 0))),
      }))
    : [],
});

export const normalizeGuideDetail = (raw: any): GuideDetail => ({
  slug: str(raw?.slug),
  role: str(raw?.role),
  title: str(raw?.title),
  summary: str(raw?.summary),
  captured_note: str(raw?.captured_note),
  chapters: Array.isArray(raw?.chapters) ? raw.chapters.map(normalizeGuideChapter) : [],
});

// =====================================================
// เรียก API
// =====================================================

/** คู่มือทั้งหมด (สรุป) — ตัวที่ slug ว่าง/ไม่มีบทถูกตัดทิ้ง */
export const getGuides = async (): Promise<ApiResult<GuideSummary[]>> => {
  const res = await apiGet<unknown>('/classroom/guides');
  if (!res.success) return res;
  const list = Array.isArray(res.data) ? res.data.map(normalizeGuideSummary) : [];
  return { ...res, data: list.filter((g) => g.slug.length > 0 && g.chapter_count > 0) };
};

/** คู่มือเต็ม 1 เล่ม — slug ต้องเป็น a-z 0-9 - เท่านั้น (ตรงกับ route ฝั่ง server) */
export const getGuide = async (slug: string): Promise<ApiResult<GuideDetail>> => {
  const clean = slug.trim().toLowerCase();
  if (!/^[a-z0-9][a-z0-9-]{1,40}$/.test(clean)) {
    return { success: false, code: 'NOT_FOUND', message: 'ไม่พบคู่มือนี้', status: 404 };
  }
  const res = await apiGet<unknown>(`/classroom/guides/${clean}`);
  if (!res.success) return res;
  return { ...res, data: normalizeGuideDetail(res.data) };
};

// =====================================================
// ความคืบหน้า (บทที่อ่านจบ) — เก็บในเครื่อง
// =====================================================

const progressKey = (slug: string): string => `tp.classroom.guide.${slug}`;

/** อ่านรายการ slug บทที่อ่านจบแล้ว — ข้อมูลเสีย/อ่านไม่ได้ = ว่าง */
export const loadGuideProgress = async (slug: string): Promise<string[]> => {
  try {
    const raw = await AsyncStorage.getItem(progressKey(slug));
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed.filter((v): v is string => typeof v === 'string') : [];
  } catch {
    return [];
  }
};

/** บันทึกรายการบทที่อ่านจบ (ล้มเหลว = ไม่เป็นไร แค่ไม่จำ) */
export const saveGuideProgress = async (slug: string, done: string[]): Promise<void> => {
  try {
    await AsyncStorage.setItem(progressKey(slug), JSON.stringify(Array.from(new Set(done))));
  } catch {
    // เก็บไม่ได้ก็ไม่กระทบการอ่าน
  }
};

/** ร้อยละบทที่อ่านจบ (นับเฉพาะบทที่ยังมีอยู่ในเล่ม) */
export const guideProgressPct = (chapterSlugs: string[], done: string[]): number => {
  if (chapterSlugs.length === 0) return 0;
  const set = new Set(done);
  const count = chapterSlugs.filter((s) => set.has(s)).length;
  return Math.round((count / chapterSlugs.length) * 100);
};

/** ชื่อกลุ่มผู้ใช้ภาษาไทยของคู่มือ */
export const GUIDE_ROLE_LABEL: Record<string, string> = {
  seller: 'ร้านค้า',
  rider: 'ไรเดอร์',
  buyer: 'ผู้ซื้อ',
};

/** path บนเว็บจาก open_url (ใช้กับ openWebsite) — โดเมนอื่นนอกจากเว็บหลัก = null */
export const guideWebPath = (openUrl: string | null, webHost: string): string | null => {
  if (!openUrl) return null;
  try {
    const url = new URL(openUrl);
    if (url.host !== webHost) return null;
    return `${url.pathname}${url.search}`;
  } catch {
    return null;
  }
};
