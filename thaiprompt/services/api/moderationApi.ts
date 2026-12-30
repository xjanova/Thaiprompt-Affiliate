/**
 * Moderation API — บล็อก / รายงาน / คะแนนความน่าไว้ใจ ข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 *   GET    /moderation/categories/{role}            → { role, role_label, categories[] }
 *   GET    /moderation/reputation/{role}/{userId}   → Reputation
 *   GET    /moderation/parties/{source}/{id}        → { my_roles, parties[] }  (403 NOT_A_PARTY)
 *   POST   /moderation/reports                      → report (201) · 409 ALREADY_REPORTED · 429 RATE_LIMITED
 *   GET    /moderation/reports?scope=against_me     → { reports[], pagination }
 *   POST   /moderation/blocks                       → { blocked: true }
 *   POST   /moderation/blocks/remove                → { removed, blocked: false }  (DELETE ที่ส่ง body ได้ไม่ทุก client)
 *   GET    /moderation/blocks                       → { blocks[] }
 *   GET    /moderation/content-reports/reasons      → { reasons[] }
 *   POST   /moderation/content-reports              → { blocked, owner_user_id } (201) · แจ้งซ้ำใน 7 วัน = สำเร็จเหมือนเดิม
 *
 * หลักการ
 *   - สิทธิ์ทั้งหมดตัดสินที่ server (ต้องอยู่ในธุรกรรมเดียวกันจึงรายงานได้) แอปแค่แสดงผล
 *   - คะแนนไม่เปิดเผยผู้รายงาน — เห็นแค่ "โดนเรื่องอะไร กี่ครั้ง"
 */

import { apiGet, apiPost, num, type ApiResult } from './client';

// =====================================================
// Types
// =====================================================

export type PartyRole = 'buyer' | 'store' | 'rider' | 'provider';

/** ธุรกรรมที่รองรับ (ชื่อย่อเดียวกับ server) */
export type ModerationSource = 'shop' | 'fresh-market' | 'rider-job' | 'service';

export type ReputationLevel = 'good' | 'watch' | 'risk';

export type ReportStatus = 'open' | 'upheld' | 'dismissed' | 'voided';

export interface ReportCategory {
  key: string;
  label: string;
  points: number;
}

export interface Reputation {
  /** 0-100 (เริ่ม 100) */
  score: number;
  reports_total: number;
  /** ชื่อหมวดภาษาไทย → จำนวนครั้ง */
  by_category: Record<string, number>;
  level: ReputationLevel;
  label_th: string;
  banned: boolean;
}

export interface SourceParty {
  user_id: number;
  role: PartyRole;
  role_label: string;
  name: string;
  blocked_by_me: boolean;
  reported_by_me: boolean;
  my_report_status: ReportStatus | null;
  reputation: Reputation;
}

export interface SourcePartiesResult {
  my_roles: PartyRole[];
  parties: SourceParty[];
}

export interface BlockedParty {
  id: number;
  my_role: PartyRole;
  target_user_id: number;
  target_role: PartyRole;
  target_role_label: string;
  target_name: string;
  reason: string | null;
  created_at: string | null;
}

export interface MyReport {
  id: number;
  category: string;
  category_label: string;
  status: ReportStatus;
  status_label: string;
  penalty_points: number;
  created_at: string | null;
  my_role: PartyRole;
  target_role?: PartyRole;
  target_name?: string;
}

export interface SubmitReportInput {
  reporter_role?: PartyRole;
  target_user_id: number;
  target_role: PartyRole;
  category: string;
  detail?: string;
  source_type: ModerationSource;
  source_id: number;
  also_block?: boolean;
}

export interface BlockInput {
  actor_role?: PartyRole;
  target_user_id: number;
  target_role: PartyRole;
  reason?: string;
  source_type?: ModerationSource;
  source_id?: number;
}

// =====================================================
// แปลงข้อมูล
// =====================================================

const ROLES: PartyRole[] = ['buyer', 'store', 'rider', 'provider'];
const STATUSES: ReportStatus[] = ['open', 'upheld', 'dismissed', 'voided'];

const str = (value: unknown, fallback = ''): string => (typeof value === 'string' && value.length > 0 ? value : fallback);
const bool = (value: unknown): boolean => value === true || value === 1 || value === '1';
const role = (value: unknown): PartyRole => (ROLES.includes(value as PartyRole) ? (value as PartyRole) : 'buyer');
const status = (value: unknown): ReportStatus => (STATUSES.includes(value as ReportStatus) ? (value as ReportStatus) : 'open');

export const ROLE_LABELS: Record<PartyRole, string> = { buyer: 'ผู้ซื้อ', store: 'ร้านค้า', rider: 'ไรเดอร์', provider: 'ผู้ให้บริการ' };

export const normalizeReputation = (raw: any): Reputation => {
  const byCategory: Record<string, number> = {};
  if (raw?.by_category && typeof raw.by_category === 'object') {
    Object.entries(raw.by_category).forEach(([label, count]) => {
      const n = Math.round(num(count));
      if (label && n > 0) byCategory[label] = n;
    });
  }
  const level: ReputationLevel = raw?.level === 'risk' || raw?.level === 'watch' ? raw.level : 'good';
  return {
    score: Math.max(0, Math.min(100, Math.round(num(raw?.score, 100)))),
    reports_total: Math.max(0, Math.round(num(raw?.reports_total))),
    by_category: byCategory,
    level,
    label_th: str(raw?.label_th, level === 'good' ? 'น่าไว้ใจ' : level === 'watch' ? 'ควรระวัง' : 'เสี่ยงสูง'),
    banned: bool(raw?.banned),
  };
};

const normalizeParty = (raw: any): SourceParty | null => {
  const userId = num(raw?.user_id);
  if (!(userId > 0)) return null;
  const r = role(raw?.role);
  return {
    user_id: userId,
    role: r,
    role_label: str(raw?.role_label, ROLE_LABELS[r]),
    name: str(raw?.name, ROLE_LABELS[r]),
    blocked_by_me: bool(raw?.blocked_by_me),
    reported_by_me: bool(raw?.reported_by_me),
    my_report_status: raw?.my_report_status ? status(raw.my_report_status) : null,
    reputation: normalizeReputation(raw?.reputation),
  };
};

const normalizeBlock = (raw: any): BlockedParty | null => {
  const id = num(raw?.id);
  const target = num(raw?.target_user_id);
  if (!(id > 0) || !(target > 0)) return null;
  const r = role(raw?.target_role);
  return {
    id,
    my_role: role(raw?.my_role),
    target_user_id: target,
    target_role: r,
    target_role_label: str(raw?.target_role_label, ROLE_LABELS[r]),
    target_name: str(raw?.target_name, ROLE_LABELS[r]),
    reason: str(raw?.reason) || null,
    created_at: str(raw?.created_at) || null,
  };
};

const normalizeReport = (raw: any): MyReport | null => {
  const id = num(raw?.id);
  if (!(id > 0)) return null;
  return {
    id,
    category: str(raw?.category),
    category_label: str(raw?.category_label, 'อื่นๆ'),
    status: status(raw?.status),
    status_label: str(raw?.status_label),
    penalty_points: Math.max(0, Math.round(num(raw?.penalty_points))),
    created_at: str(raw?.created_at) || null,
    my_role: role(raw?.my_role),
    target_role: raw?.target_role ? role(raw.target_role) : undefined,
    target_name: str(raw?.target_name) || undefined,
  };
};

const mapResult = <A, B>(result: ApiResult<A>, fn: (data: A) => B): ApiResult<B> =>
  result.success ? { ...result, data: fn(result.data) } : result;

// =====================================================
// API
// =====================================================

/** หมวดรายงานของบทบาทผู้ถูกรายงาน */
export const getReportCategories = async (targetRole: PartyRole): Promise<ApiResult<ReportCategory[]>> =>
  mapResult(await apiGet<any>(`/moderation/categories/${targetRole}`), (raw) =>
    (Array.isArray(raw?.categories) ? raw.categories : [])
      .map((c: any) => ({ key: str(c?.key), label: str(c?.label, 'อื่นๆ'), points: Math.round(num(c?.points)) }))
      .filter((c: ReportCategory) => c.key.length > 0)
  );

/** คะแนนความน่าไว้ใจของฝ่ายหนึ่ง */
export const getReputation = async (targetRole: PartyRole, userId: number): Promise<ApiResult<Reputation>> =>
  mapResult(await apiGet<any>(`/moderation/reputation/${targetRole}/${userId}`), normalizeReputation);

/** ฝ่ายอื่นในออเดอร์/งานนี้ + สถานะบล็อก/รายงานของฉัน */
export const getSourceParties = async (source: ModerationSource, id: number): Promise<ApiResult<SourcePartiesResult>> =>
  mapResult(await apiGet<any>(`/moderation/parties/${source}/${id}`), (raw) => ({
    my_roles: (Array.isArray(raw?.my_roles) ? raw.my_roles : []).map(role),
    parties: (Array.isArray(raw?.parties) ? raw.parties : [])
      .map(normalizeParty)
      .filter((p: SourceParty | null): p is SourceParty => p !== null),
  }));

/** ส่งรายงาน (409 ALREADY_REPORTED = รายงานไปแล้ว) */
export const submitReport = async (input: SubmitReportInput): Promise<ApiResult<MyReport | null>> =>
  mapResult(await apiPost<any>('/moderation/reports', input, { fallbackMessage: 'ส่งรายงานไม่สำเร็จ ลองใหม่อีกครั้งนะ' }), normalizeReport);

/** รายงานที่ฉันส่ง / รายงานที่ฉันโดน (againstMe) */
export const getMyReports = async (againstMe = false, page = 1): Promise<ApiResult<MyReport[]>> =>
  mapResult(await apiGet<any>('/moderation/reports', { scope: againstMe ? 'against_me' : 'mine', page }), (raw) =>
    (Array.isArray(raw?.reports) ? raw.reports : [])
      .map(normalizeReport)
      .filter((r: MyReport | null): r is MyReport => r !== null)
  );

/** บล็อก (บล็อกซ้ำได้ ผลเดิม) */
export const blockParty = async (input: BlockInput): Promise<ApiResult<{ blocked: boolean }>> =>
  mapResult(await apiPost<any>('/moderation/blocks', input, { fallbackMessage: 'บล็อกไม่สำเร็จ ลองใหม่อีกครั้งนะ' }), () => ({ blocked: true }));

/** ปลดบล็อก (ไม่ส่ง actor_role = ปลดทุกบทบาทของฉัน) */
export const unblockParty = async (
  input: Pick<BlockInput, 'actor_role' | 'target_user_id' | 'target_role'>
): Promise<ApiResult<{ removed: boolean }>> =>
  mapResult(await apiPost<any>('/moderation/blocks/remove', input, { fallbackMessage: 'ปลดบล็อกไม่สำเร็จ ลองใหม่อีกครั้งนะ' }), (raw) => ({
    removed: bool(raw?.removed),
  }));

/** รายชื่อที่ฉันบล็อก */
export const getMyBlocks = async (myRole?: PartyRole): Promise<ApiResult<BlockedParty[]>> =>
  mapResult(await apiGet<any>('/moderation/blocks', myRole ? { role: myRole } : undefined), (raw) =>
    (Array.isArray(raw?.blocks) ? raw.blocks : [])
      .map(normalizeBlock)
      .filter((b: BlockedParty | null): b is BlockedParty => b !== null)
  );

// =====================================================
// แจ้งเนื้อหา (ไลฟ์ · คอมเมนต์ · สินค้า · รีวิว · ร้าน · แชทเขต) — ไม่ต้องมีออเดอร์ร่วมกันก็แจ้งได้
// =====================================================

/** ชนิดเนื้อหา (ตรงกับ ContentReportService::TYPES ที่ server) · zone_chat ใช้ id ของคู่สนทนา */
export type ReportableContent =
  | 'live'
  | 'live_comment'
  | 'product'
  | 'product_review'
  | 'store'
  | 'market_shop'
  | 'market_listing'
  | 'zone_chat';

export interface ContentReportReason {
  code: string;
  label: string;
}

export interface ContentReportInput {
  content_type: ReportableContent;
  content_id: number;
  reason: string;
  detail?: string;
  also_block?: boolean;
}

export interface ContentReportResult {
  blocked: boolean;
  /** เจ้าของเนื้อหา (server ระบุเอง) — ใช้ซ่อนคอมเมนต์ของคนที่บล็อกทันที */
  owner_user_id: number | null;
}

/** ใช้เมื่อโหลดหัวข้อจาก server ไม่ได้ — ต้องแจ้งได้เสมอ (code ตรงกับ server) */
export const FALLBACK_CONTENT_REASONS: ContentReportReason[] = [
  { code: 'spam', label: 'สแปมหรือหลอกลวง' },
  { code: 'illegal', label: 'สินค้าหรือเนื้อหาผิดกฎหมาย' },
  { code: 'sexual', label: 'เนื้อหาทางเพศ' },
  { code: 'harassment', label: 'คุกคาม ดูหมิ่น หรือสร้างความเกลียดชัง' },
  { code: 'violence', label: 'รุนแรงหรืออันตราย' },
  { code: 'child_safety', label: 'เกี่ยวกับความปลอดภัยของเด็ก' },
  { code: 'copyright', label: 'ละเมิดลิขสิทธิ์หรือของปลอม' },
  { code: 'privacy', label: 'เปิดเผยข้อมูลส่วนตัว' },
  { code: 'other', label: 'เรื่องอื่น' },
];

/** หัวข้อการแจ้งเนื้อหา */
export const getContentReportReasons = async (): Promise<ApiResult<ContentReportReason[]>> =>
  mapResult(await apiGet<any>('/moderation/content-reports/reasons'), (raw) =>
    (Array.isArray(raw?.reasons) ? raw.reasons : [])
      .map((r: any) => ({ code: str(r?.code), label: str(r?.label) }))
      .filter((r: ContentReportReason) => r.code.length > 0 && r.label.length > 0)
  );

/** ส่งเรื่องแจ้งเนื้อหา (เลือกบล็อกเจ้าของเนื้อหาพร้อมกันได้) */
export const submitContentReport = async (input: ContentReportInput): Promise<ApiResult<ContentReportResult>> =>
  mapResult(
    await apiPost<any>('/moderation/content-reports', input, { fallbackMessage: 'ส่งเรื่องไม่สำเร็จ ลองใหม่อีกครั้งนะ' }),
    (raw) => {
      const owner = num(raw?.owner_user_id);
      return { blocked: bool(raw?.blocked), owner_user_id: owner > 0 ? owner : null };
    }
  );
