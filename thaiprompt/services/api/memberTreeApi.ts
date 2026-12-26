/**
 * ผังสมาชิก (2026-12-18) — /mobile/member-tree/*
 *
 * ข้อมูลชุดเดียวกับหน้าเว็บ ผังผู้บริโภค 5 ชั้น / ผังผู้บริหาร 20 ชั้น / รายชื่อ / เส้นทางในผัง / อัปเกรดนักธุรกิจ
 * แต่มีแค่โครงสร้างผัง: ชื่อ รหัสสมาชิก ชั้น ประเภทสมาชิก วันที่ — ไม่มีตัวเลขเงิน อัตรา หรือคะแนน (นโยบาย Google Play)
 * ทุก endpoint อ่านเฉพาะผังของผู้ใช้ที่ล็อกอิน (เซิร์ฟเวอร์ตรวจให้)
 */

import { apiGet, apiPost, type ApiResult, type Pagination } from './client';

export type MemberType = 'consumer' | 'business';

/** สมาชิกในผังผู้บริโภค */
export interface TreeMember {
  code: string;
  name: string;
  /** ชั้นที่อยู่ใต้ฉัน (1 = แนะนำโดยตรง) */
  level: number;
  type: MemberType;
}

/** สมาชิกในรายการไล่ดูทีละชั้น */
export interface TreeChild extends TreeMember {
  /** จำนวนคนที่ต่อจากคนนี้โดยตรง */
  children: number;
  /** กดดูชั้นถัดไปได้ไหม (ลึกสุด 5 ชั้น) */
  expandable: boolean;
}

/** ผลค้นหาในผังผู้บริโภค */
export interface TreeSearchHit extends TreeMember {
  /** รหัสตั้งแต่ชั้น 1 ลงไปถึงคนนี้ */
  path: string[];
}

export interface LevelCount {
  level: number;
  count: number;
}

export interface TreeRing {
  level: number;
  /** จำนวนจริงในชั้นนี้ */
  count: number;
  /** ตัวอย่างไม่เกิน ring_sample คน */
  members: TreeMember[];
}

export interface MemberTreeData {
  is_member: true;
  me: { name: string; member_code: string | null; type: MemberType; business_since: string | null };
  /** แนะนำโดยตรง (ชั้น 1) */
  direct: { total: number; active: number; this_month: number };
  consumer: {
    max_levels: number;
    ring_sample: number;
    team_total: number;
    level_counts: LevelCount[];
    rings: TreeRing[];
  };
  business: {
    max_levels: number;
    is_business: boolean;
    levels: LevelCount[];
    total_downline: number;
    parent: { name: string | null; member_code: string | null } | null;
    /** รหัสนักธุรกิจที่แนะนำคุณ (เติมไว้ในฟอร์มอัปเกรด) */
    suggested_code: string | null;
  };
}

export type MemberTreeOverview = { is_member: false } | MemberTreeData;

/** GET /mobile/member-tree/overview — เรียกครั้งเดียวตอนเปิดหน้า */
export const getMemberTreeOverview = (): Promise<ApiResult<MemberTreeOverview>> =>
  apiGet<MemberTreeOverview>('/mobile/member-tree/overview', undefined, { fallbackMessage: 'โหลดผังสมาชิกไม่สำเร็จ' });

export interface TreeChildrenPage {
  owner: { code: string; name: string };
  /** ชั้นของรายชื่อชุดนี้ */
  level: number;
  /** จำนวนจริง (members ตัดที่ 200 คน) */
  total: number;
  members: TreeChild[];
}

/** GET /mobile/member-tree/children?code= — ไม่ส่ง code = ชั้น 1 ของฉัน */
export const getTreeChildren = (code?: string | null): Promise<ApiResult<TreeChildrenPage>> =>
  apiGet<TreeChildrenPage>('/mobile/member-tree/children', code ? { code } : undefined, {
    fallbackMessage: 'โหลดรายชื่อไม่สำเร็จ',
  });

/** GET /mobile/member-tree/search?q= (อย่างน้อย 2 ตัวอักษร · สูงสุด 20 คน) */
export const searchConsumerTree = (q: string): Promise<ApiResult<TreeSearchHit[]>> =>
  apiGet<TreeSearchHit[]>('/mobile/member-tree/search', { q }, { fallbackMessage: 'ค้นหาไม่สำเร็จ' });

export type MemberFilter = 'all' | MemberType;

export interface MemberListItem {
  code: string;
  name: string;
  type: MemberType;
  level: number | null;
  /** 'คุณ' / ชื่อผู้แนะนำ / null */
  referrer: string | null;
  joined_at: string | null;
}

export interface MemberListPage {
  items: MemberListItem[];
  type_counts: { all: number; consumer: number; business: number };
  pagination: Pagination;
}

/** GET /mobile/member-tree/members?type=&q=&page= */
export const getTreeMembers = (params: { type: MemberFilter; q: string; page: number }): Promise<ApiResult<MemberListPage>> =>
  apiGet<MemberListPage>(
    '/mobile/member-tree/members',
    {
      ...(params.type !== 'all' ? { type: params.type } : {}),
      ...(params.q.trim().length >= 2 ? { q: params.q.trim() } : {}),
      page: params.page,
    },
    { fallbackMessage: 'โหลดรายชื่อไม่สำเร็จ' }
  );

export interface PathNode {
  code: string;
  name: string;
  type: MemberType;
}

export interface MemberPath {
  target: PathNode;
  /** ฉัน → เป้าหมาย ในผังผู้บริโภค (level = ชั้นใต้ฉัน) */
  consumer: Array<PathNode & { level: number }>;
  management: {
    me_business: boolean;
    target_business: boolean;
    in_tree: boolean;
    /** เป้าหมายอยู่ชั้นที่เท่าไรในผังผู้บริหารของฉัน (null = ไม่อยู่) */
    level: number | null;
    /** skipped = ผู้บริโภคที่ไม่นับชั้น */
    nodes: Array<PathNode & { skipped: boolean; mgmt_level: number | null }>;
  };
}

/** GET /mobile/member-tree/path/{code} */
export const getMemberPath = (code: string): Promise<ApiResult<MemberPath>> =>
  apiGet<MemberPath>(`/mobile/member-tree/path/${encodeURIComponent(code)}`, undefined, {
    fallbackMessage: 'โหลดเส้นทางไม่สำเร็จ',
  });

export interface BusinessMember {
  name: string | null;
  member_code: string | null;
  business_since: string | null;
  status: string | null;
}

export interface BusinessLevelPage {
  level: number;
  page: number;
  per_page: number;
  total: number;
  last_page: number;
  data: BusinessMember[];
}

/** GET /mobile/member-tree/business/level?level=&page= */
export const getBusinessLevel = (level: number, page: number = 1): Promise<ApiResult<BusinessLevelPage>> =>
  apiGet<BusinessLevelPage>('/mobile/member-tree/business/level', { level, page }, { fallbackMessage: 'โหลดรายชื่อไม่สำเร็จ' });

/** GET /mobile/member-tree/business/search?q= */
export const searchBusinessTree = (q: string): Promise<ApiResult<Array<BusinessMember & { level: number }>>> =>
  apiGet<Array<BusinessMember & { level: number }>>('/mobile/member-tree/business/search', { q }, {
    fallbackMessage: 'ค้นหาไม่สำเร็จ',
  });

/** POST /mobile/member-tree/business/upgrade — status 'upgraded' | 'already_business' */
export const upgradeToBusiness = (referralCode: string): Promise<ApiResult<{ status: 'upgraded' | 'already_business' }>> =>
  apiPost<{ status: 'upgraded' | 'already_business' }>(
    '/mobile/member-tree/business/upgrade',
    referralCode.trim() ? { referral_code: referralCode.trim() } : {},
    { fallbackMessage: 'อัปเกรดไม่สำเร็จ ลองใหม่อีกครั้งนะ' }
  );
