/**
 * 🗺️ API แผนที่เขตผู้จัดการ (/api/v1/zone-map) — ทำงานตรงกับหน้าเว็บ /user/zone-map
 *
 * - ผู้จัดการเขต (บริษัทกำหนด): ลงชื่อ จอง/ยกเลิกอำเภอ ปักหมุดออฟฟิศ
 * - ทุกคน: ดูแผนที่ แชทหาผู้จัดการเขต
 * ข้อมูลจาก server ผ่านตัวแปลง (normalize) ทุกช่อง — ช่องหาย/ผิดชนิดไม่ทำให้หน้าจอล้ม
 */

import * as FileSystem from 'expo-file-system/legacy';
import { apiDelete, apiGet, apiPost, apiUpload, fileFromUri, type ApiResult } from './client';
import { APP_INFO } from '@/config/appConfig';
import type { Topology } from '@/utils/zoneMapGeo';

export interface ZoneOffice {
  name: string | null;
  address: string | null;
  hours: string | null;
  lat: number;
  lng: number;
}

export interface ZoneManager {
  id: number;
  name: string;
  photo: string;
  color: string;
  count: number;
  provinces: string[];
  office: ZoneOffice | null;
}

/** ส่วนแบ่งจากออเดอร์ในเขตของฉันเดือนนี้ (กองคีย์แมน ได้ตามออเดอร์ในเขต ไม่หารจำนวนคน) */
export interface ZoneIncome {
  orders: number;
  gp: number;
  /** เที่ยวส่งของไรเดอร์ + งานหิ้วในเขต (server รุ่นเก่าไม่ส่ง = 0) */
  jobs: number;
  /** ที่เข้ากระเป๋าแล้ว ยังไม่หักค่าถอนและภาษี */
  paid: number;
  percent: number;
  /** ได้กี่ % ของค่าเที่ยว/ค่าหิ้ว (0 = server รุ่นเก่ายังไม่แบ่งค่าเที่ยว) */
  feePercent: number;
  /** บริษัทอนุมัติเป็นคีย์แมน/ผู้จัดการเขตแล้ว (จองเขตอย่างเดียวยังไม่ได้ส่วนแบ่ง) */
  approved: boolean;
  rows: { ampCode: string | null; label: string; orders: number; gp: number; jobs: number; amount: number }[];
}

export interface ZoneMapData {
  me: {
    id: number;
    /** เป็นผู้จัดการเขต (จอง/ปักหมุดได้) */
    keyman: boolean;
    /** ลงชื่อผู้จัดการเขตแล้ว */
    hasProfile: boolean;
    suggestedName: string;
    suggestedPhoto: string;
    unread: number;
  };
  /** null = ไม่ใช่ผู้จัดการเขต หรือ server รุ่นเก่ายังไม่ส่งมา */
  income: ZoneIncome | null;
  managers: ZoneManager[];
  /** amp_code → user_id */
  claims: Record<string, number>;
  total: number;
  maxClaims: number;
  palette: string[];
  topoUrl: string;
  topoVersion: string;
}

export interface ZoneThread {
  userId: number;
  name: string;
  photo: string;
  color: string;
  manager: boolean;
  last: string;
  at: string | null;
  unread: number;
}

export interface ZoneMessage {
  id: number;
  mine: boolean;
  body: string;
  amp: string | null;
  at: string | null;
}

export interface ZonePeer {
  id: number;
  name: string;
  photo: string;
  color: string;
  canSend: boolean;
  denyReason: string | null;
}

export interface ZoneClaimResult {
  claimed: string[];
  taken: string[];
  limited: string[];
}

// ---------------------------------------------------------------------------
// ตัวแปลงข้อมูล
// ---------------------------------------------------------------------------

const str = (v: unknown): string => (typeof v === 'string' ? v : v == null ? '' : String(v));
const strOrNull = (v: unknown): string | null => {
  const s = str(v).trim();
  return s === '' ? null : s;
};
const int = (v: unknown, fallback = 0): number => {
  const n = typeof v === 'number' ? v : parseInt(str(v), 10);
  return Number.isFinite(n) ? Math.trunc(n) : fallback;
};
const float = (v: unknown): number | null => {
  const n = typeof v === 'number' ? v : parseFloat(str(v));
  return Number.isFinite(n) ? n : null;
};
const HEX = /^#[0-9a-f]{6}$/i;
const color = (v: unknown, fallback = '#94a3b8'): string => (HEX.test(str(v)) ? str(v) : fallback);
/** รูปจาก server — รับเฉพาะ https (กันลิงก์แปลก) */
const photo = (v: unknown): string => (/^https:\/\//i.test(str(v)) ? str(v) : '');

export const normalizeOffice = (raw: any): ZoneOffice | null => {
  if (!raw || typeof raw !== 'object') return null;
  const lat = float(raw.lat);
  const lng = float(raw.lng);
  if (lat == null || lng == null) return null;
  return { name: strOrNull(raw.name), address: strOrNull(raw.address), hours: strOrNull(raw.hours), lat, lng };
};

export const normalizeManager = (raw: any): ZoneManager | null => {
  if (!raw || typeof raw !== 'object') return null;
  const id = int(raw.id);
  if (id <= 0) return null;
  return {
    id,
    name: str(raw.name).trim() || 'ผู้จัดการเขต',
    photo: photo(raw.photo),
    color: color(raw.color),
    count: Math.max(0, int(raw.count)),
    provinces: Array.isArray(raw.provinces) ? raw.provinces.map(str).filter(Boolean).slice(0, 3) : [],
    office: normalizeOffice(raw.office),
  };
};

export const normalizeZoneIncome = (raw: any): ZoneIncome | null => {
  if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return null;
  const money = (v: unknown): number => Math.max(0, float(v) ?? 0);
  return {
    orders: Math.max(0, int(raw.orders)),
    gp: money(raw.gp),
    jobs: Math.max(0, int(raw.jobs)),
    paid: money(raw.paid),
    percent: money(raw.percent),
    feePercent: money(raw.fee_percent),
    approved: raw.approved === true,
    rows: (Array.isArray(raw.rows) ? raw.rows : [])
      .filter((r: any) => r && typeof r === 'object')
      .map((r: any) => ({
        ampCode: strOrNull(r.amp_code),
        label: str(r.label).trim() || 'เขตของคุณ',
        orders: Math.max(0, int(r.orders)),
        gp: money(r.gp),
        jobs: Math.max(0, int(r.jobs)),
        amount: money(r.amount),
      })),
  };
};

export const normalizeZoneMapData = (raw: any): ZoneMapData => {
  const me = raw?.me || {};
  const claims: Record<string, number> = {};
  if (raw?.claims && typeof raw.claims === 'object' && !Array.isArray(raw.claims)) {
    for (const [code, uid] of Object.entries(raw.claims)) {
      const id = int(uid);
      if (/^\d{3,6}$/.test(code) && id > 0) claims[code] = id;
    }
  }
  const palette = Array.isArray(raw?.palette) ? raw.palette.map(str).filter((c: string) => HEX.test(c)) : [];
  return {
    me: {
      id: int(me.id),
      keyman: me.keyman === true,
      hasProfile: me.profile === true,
      suggestedName: str(me.suggested_name),
      suggestedPhoto: photo(me.suggested_photo),
      unread: Math.max(0, int(me.unread)),
    },
    income: normalizeZoneIncome(raw?.income),
    managers: (Array.isArray(raw?.managers) ? raw.managers : []).map(normalizeManager).filter(Boolean) as ZoneManager[],
    claims,
    total: Math.max(0, int(raw?.total)),
    maxClaims: Math.max(1, int(raw?.max_claims, 150)),
    palette,
    topoUrl: /^https:\/\//i.test(str(raw?.topo_url)) ? str(raw.topo_url) : `${APP_INFO.WEBSITE}/data/thailand-zones.topo.json`,
    topoVersion: str(raw?.topo_version).replace(/[^0-9a-z]/gi, '').slice(0, 20) || '1',
  };
};

export const normalizeThread = (raw: any): ZoneThread | null => {
  const userId = int(raw?.user_id);
  if (userId <= 0) return null;
  return {
    userId,
    name: str(raw.name).trim() || 'สมาชิก',
    photo: photo(raw.photo),
    color: color(raw.color),
    manager: raw.manager === true,
    last: str(raw.last),
    at: strOrNull(raw.at),
    unread: Math.max(0, int(raw.unread)),
  };
};

export const normalizeMessage = (raw: any): ZoneMessage | null => {
  const id = int(raw?.id);
  if (id <= 0) return null;
  return { id, mine: raw.mine === true, body: str(raw.body), amp: strOrNull(raw.amp), at: strOrNull(raw.at) };
};

const mapResult = <A, B>(res: ApiResult<A>, fn: (a: A) => B): ApiResult<B> =>
  res.success ? { ...res, data: fn(res.data) } : res;

// ---------------------------------------------------------------------------
// เรียก API
// ---------------------------------------------------------------------------

export const getZoneMap = async (): Promise<ApiResult<ZoneMapData>> =>
  mapResult(await apiGet<any>('/zone-map'), normalizeZoneMapData);

export const saveZoneProfile = async (input: {
  displayName: string;
  color?: string | null;
  photoUri?: string | null;
}): Promise<ApiResult<ZoneManager | null>> => {
  const form = new FormData();
  form.append('display_name', input.displayName);
  if (input.color) form.append('color', input.color);
  if (input.photoUri) form.append('photo', fileFromUri(input.photoUri, 'zone-manager') as any);
  return mapResult(await apiUpload<any>('/zone-map/profile', form), normalizeManager);
};

export const claimAmphoes = async (codes: string[]): Promise<ApiResult<ZoneClaimResult>> =>
  mapResult(await apiPost<any>('/zone-map/claims', { codes }), (d) => ({
    claimed: Array.isArray(d?.claimed) ? d.claimed.map(str) : [],
    taken: Array.isArray(d?.taken) ? d.taken.map(str) : [],
    limited: Array.isArray(d?.limited) ? d.limited.map(str) : [],
  }));

export const releaseAmphoes = async (codes: string[]): Promise<ApiResult<string[]>> =>
  mapResult(await apiDelete<any>('/zone-map/claims', { codes }), (d) =>
    Array.isArray(d?.released) ? d.released.map(str) : []
  );

export const saveZoneOffice = async (input: {
  lat: number;
  lng: number;
  name?: string;
  address?: string;
  hours?: string;
}): Promise<ApiResult<ZoneManager | null>> =>
  mapResult(
    await apiPost<any>('/zone-map/office', {
      lat: Math.round(input.lat * 1e7) / 1e7,
      lng: Math.round(input.lng * 1e7) / 1e7,
      name: input.name?.trim() || null,
      address: input.address?.trim() || null,
      hours: input.hours?.trim() || null,
    }),
    normalizeManager
  );

export const removeZoneOffice = (): Promise<ApiResult<unknown>> => apiDelete<unknown>('/zone-map/office');

export const getZoneThreads = async (): Promise<ApiResult<{ threads: ZoneThread[]; unread: number }>> =>
  mapResult(await apiGet<any>('/zone-map/chat'), (d) => ({
    threads: (Array.isArray(d?.threads) ? d.threads : []).map(normalizeThread).filter(Boolean) as ZoneThread[],
    unread: Math.max(0, int(d?.unread)),
  }));

export const getZoneMessages = async (
  userId: number,
  after: number = 0
): Promise<ApiResult<{ peer: ZonePeer; messages: ZoneMessage[] }>> =>
  mapResult(await apiGet<any>(`/zone-map/chat/${userId}`, after > 0 ? { after } : undefined), (d) => ({
    peer: {
      id: int(d?.peer?.id, userId),
      name: str(d?.peer?.name).trim() || 'สมาชิก',
      photo: photo(d?.peer?.photo),
      color: color(d?.peer?.color),
      canSend: d?.peer?.can_send === true,
      denyReason: strOrNull(d?.peer?.deny_reason),
    },
    messages: (Array.isArray(d?.messages) ? d.messages : []).map(normalizeMessage).filter(Boolean) as ZoneMessage[],
  }));

export const sendZoneMessage = (userId: number, body: string, ampCode?: string | null): Promise<ApiResult<unknown>> =>
  apiPost<unknown>(`/zone-map/chat/${userId}`, { body, amp_code: ampCode || null });

// ---------------------------------------------------------------------------
// ไฟล์แผนที่ (388 KB) — เก็บในแคชของเครื่องตามเวอร์ชัน ไม่โหลดใหม่ทุกครั้งที่เปิดหน้า
// ---------------------------------------------------------------------------

let memoTopo: { version: string; topo: Topology } | null = null;

const parseTopo = (text: string): Topology => {
  const t = JSON.parse(text);
  if (!t || t.type !== 'Topology') throw new Error('invalid topology');
  return t as Topology;
};

export const loadZoneTopology = async (url: string, version: string): Promise<Topology> => {
  if (memoTopo && memoTopo.version === version) return memoTopo.topo;

  const dir = FileSystem.cacheDirectory;
  const file = dir ? `${dir}zone-map-topo-${version}.json` : null;

  if (file) {
    try {
      const info = await FileSystem.getInfoAsync(file);
      if (info.exists) {
        const topo = parseTopo(await FileSystem.readAsStringAsync(file));
        memoTopo = { version, topo };
        return topo;
      }
    } catch {
      // ไฟล์แคชเสีย → โหลดใหม่ด้านล่าง
      await FileSystem.deleteAsync(file, { idempotent: true }).catch(() => {});
    }
  }

  const res = await fetch(url);
  if (!res.ok) throw new Error(`topo ${res.status}`);
  const text = await res.text();
  const topo = parseTopo(text);
  memoTopo = { version, topo };

  if (file) {
    FileSystem.writeAsStringAsync(file, text).catch(() => {});
  }
  return topo;
};
