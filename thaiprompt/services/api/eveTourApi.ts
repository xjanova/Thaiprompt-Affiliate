/**
 * บทสอนการใช้งานของน้อง Eve (สปอตไลต์ทีละขั้น) — ชุดเดียวกับหน้าเว็บ
 *
 * GET /api/v1/eve/tours?platform=app (public)
 *   แหล่งจริงอยู่ที่ server: resources/eve-tours/*.json (EveTourCatalog)
 *   ข้อความแต่ละขั้นใช้ร่วมกับเว็บ · target = ชื่อจุดชี้ในแอป (<TourTarget id="...">)
 *   pages = ชื่อจอของ expo-router แบบ segments เช่น "cart", "order/[id]", "merchant/orders"
 *
 * เก็บแคชไว้ใช้ตอนออฟไลน์ — บทสอนไม่ต้องเรียก AI และไม่ต้องรอเน็ตทุกครั้ง
 */

import { apiGet } from './client';
import { getCache, setCache } from '@/services/cache';
import { IS_PLAY_BUILD } from '@/config/distribution';

export type TourAction = 'info' | 'input' | 'select' | 'click';

export interface TourStep {
  id: string;
  title: string;
  body: string;
  /** null = การ์ดกลางจอ ไม่มีจุดชี้ */
  target: string | null;
  action: TourAction;
  require: boolean;
  navigates: boolean;
  optional: boolean;
}

export interface Tour {
  id: string;
  group: string;
  groupLabel: string;
  title: string;
  summary: string;
  /** ชื่อจอในแอปที่บทสอนนี้ใช้ได้ */
  pages: string[];
  steps: TourStep[];
  /** ไม่มีปุ่มยกเลิก ต้องแตะจุดที่ชี้ก่อน (เข้าห้องเรียนครั้งแรกเท่านั้น) */
  locked?: boolean;
}

// ติดตั้งทับข้ามช่องทาง (APK เว็บ ↔ Play) ต้องไม่ใช้แคชของอีกแบบ
const CACHE_KEY = IS_PLAY_BUILD ? 'eve_tours_play_v1' : 'eve_tours_v1';
const CACHE_MS = 6 * 60 * 60 * 1000; // 6 ชม. แล้วค่อยถามใหม่ (ออฟไลน์ยังใช้ของเก่าได้)
const ACTIONS: TourAction[] = ['info', 'input', 'select', 'click'];

const str = (v: unknown): string => (typeof v === 'string' ? v : '');

function normalizeStep(raw: unknown): TourStep | null {
  if (!raw || typeof raw !== 'object') return null;
  const s = raw as Record<string, unknown>;
  const id = str(s.id);
  const title = str(s.title);
  const body = str(s.body);
  if (!id || !title || !body) return null;
  const action = ACTIONS.includes(s.action as TourAction) ? (s.action as TourAction) : 'info';
  return {
    id,
    title,
    body,
    target: str(s.target) || null,
    action,
    require: s.require === true,
    navigates: s.navigates === true,
    optional: s.optional === true,
  };
}

function normalizeTour(raw: unknown): Tour | null {
  if (!raw || typeof raw !== 'object') return null;
  const t = raw as Record<string, unknown>;
  const id = str(t.id);
  const steps = (Array.isArray(t.steps) ? t.steps : []).map(normalizeStep).filter((x): x is TourStep => !!x);
  if (!id || !steps.length) return null;
  return {
    id,
    group: str(t.group),
    groupLabel: str(t.group_label),
    title: str(t.title) || id,
    summary: str(t.summary),
    pages: (Array.isArray(t.pages) ? t.pages : []).map(str).filter(Boolean),
    steps,
  };
}

/** บทสอนของหน้าที่ build Play ปิด */
const PLAY_HIDDEN_TOURS = ['member.wardrobe-app', 'network.member-tree-app', 'shop.live-restream-app'];

/**
 * บทสอนสำหรับ build Play: ตัดเรื่องของหน้าที่ปิด และบรรทัดที่พูดถึงการจ่าย/ราคาเป็นเหรียญ (แอปรุ่นนั้นไม่แสดง)
 * ทั้งขั้นมีแต่เรื่องเหรียญ = ตัดทั้งขั้น
 */
export function playSafeTours(tours: Tour[]): Tour[] {
  return tours
    .filter((t) => !PLAY_HIDDEN_TOURS.includes(t.id))
    .map((t) => ({
      ...t,
      steps: t.steps
        .map((s) => ({ ...s, body: s.body.split('\n').filter((line) => !/เหรียญ|TPIX/i.test(line)).join('\n') }))
        .filter((s) => s.body.trim() !== ''),
    }))
    .filter((t) => t.steps.length > 0);
}

/** อ่านจากแคชก่อน (เร็ว) — ไม่มีหรือหมดอายุค่อยดึงใหม่ · ดึงไม่ได้ใช้ของเก่าที่หมดอายุแล้วแทน */
export async function loadEveTours(force = false): Promise<Tour[]> {
  if (!force) {
    const cached = await getCache<Tour[]>(CACHE_KEY);
    if (cached && cached.length) return cached;
  }
  const res = await apiGet<{ tours?: unknown[] }>('/eve/tours', { platform: 'app' });
  if (res.success) {
    const all = (Array.isArray(res.data?.tours) ? res.data.tours : [])
      .map(normalizeTour)
      .filter((x): x is Tour => !!x);
    const tours = IS_PLAY_BUILD ? playSafeTours(all) : all;
    await setCache(CACHE_KEY, tours, CACHE_MS).catch(() => undefined);
    return tours;
  }
  return (await getCache<Tour[]>(CACHE_KEY, true)) ?? [];
}

/** จอนี้ (segments ของ expo-router ต่อด้วย "/") มีบทสอนเรื่องไหนบ้าง */
export function toursForScreen(tours: Tour[], screen: string): Tour[] {
  return tours.filter((t) => t.pages.includes(screen));
}
