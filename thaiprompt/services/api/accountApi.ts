/**
 * Account API — ลบบัญชี · เปิดเว็บแบบล็อกอินให้ (web-session) · ถอด push token · ถอนเงิน + บัญชีรับเงิน + PIN
 * (contract F-platform + E2-money)
 */

import { apiDelete, apiGet, apiPost, apiUpload, fileFromUri, newIdempotencyKey, type ApiResult, type Pagination } from './client';
import type { ReferralCheck } from '@/utils/referralCode';
import { readMoney, toMoney } from '@/utils/walletMath';

// =====================================================
// ลบบัญชี (Google Play บังคับ)
// =====================================================

export type DeletionBlockerCode =
  | 'ADMIN_ACCOUNT'
  | 'WALLET_NOT_EMPTY'
  | 'WALLET_NEGATIVE'
  | 'PENDING_WITHDRAWAL'
  | 'PENDING_EARNINGS'
  | 'OUTSTANDING_DEBT'
  | 'ACTIVE_ORDERS'
  | 'ACTIVE_RIDER_JOBS'
  | 'ACTIVE_FRESH_MARKET_ORDERS'
  | 'UNSETTLED_COD';

export interface DeletionCheck {
  can_delete: boolean;
  blockers: Array<{ code: DeletionBlockerCode | string; message: string }>;
  /** true = บัญชีอีเมล ต้องกรอกรหัสผ่าน · LINE/Facebook ไม่ต้อง */
  requires_password: boolean;
  /** คำที่ต้องพิมพ์ยืนยัน ('ลบบัญชี') */
  confirm_text: string;
  /** หน้าอธิบายบนเว็บ (สำหรับ Play Console) */
  info_url: string;
}

/** GET /account/deletion-check */
export const getAccountDeletionCheck = (): Promise<ApiResult<DeletionCheck>> =>
  apiGet<DeletionCheck>('/account/deletion-check');

/**
 * DELETE /account — สำเร็จ = token ถูกเพิกถอนแล้ว ให้ล้าง auth ในเครื่องแล้วไปหน้า login
 * error: 422 CONFIRMATION_REQUIRED | PASSWORD_REQUIRED | PASSWORD_INCORRECT · 409 = blocker ตัวแรก (data.blockers)
 */
export const deleteAccount = (body: { confirm_text: string; password?: string }): Promise<ApiResult<{ reference: string }>> =>
  apiDelete<{ reference: string }>('/account', body);

// =====================================================
// เปิดเว็บไซต์แบบล็อกอินให้ (ใช้ผ่าน WebsiteButton / openWebsite)
// =====================================================

export interface WebSession {
  /** url มีแค่ ?token= ใช้ได้ครั้งเดียว อายุ 5 นาที — ห้ามเก็บ/ใช้ซ้ำ */
  url: string;
  expires_in: number;
  redirect_path: string;
}

/**
 * POST /web-session
 * redirect_path ต้องอยู่ใน WEB_SESSION_PREFIXES (utils/linking.ts) หรือเป็นหน้าแรก '/'
 * (นอกนั้น 422 INVALID_REDIRECT_PATH)
 */
export const createWebSession = (
  redirectPath: string,
  queryParams?: Record<string, string | number | boolean>
): Promise<ApiResult<WebSession>> =>
  apiPost<WebSession>('/web-session', {
    redirect_path: redirectPath,
    ...(queryParams && Object.keys(queryParams).length > 0 ? { query_params: queryParams } : {}),
  });

// =====================================================
// ชวนเพื่อน (ชั้นเดียว — รายละเอียดค่าแนะนำอยู่บนเว็บ)
// =====================================================

export interface ReferralInfo {
  referralCode: string | null;
  referralLink: string | null;
}

/** GET /profile/referral-code */
export const getReferralInfo = (): Promise<ApiResult<ReferralInfo>> => apiGet<ReferralInfo>('/profile/referral-code');

/**
 * POST /referral-codes/check (public) — ตรวจรหัสชวนเพื่อนก่อนสมัครด้วย LINE / Facebook / Google (2026-12-16)
 * กติกาเดียวกับฟอร์มสมัครด้วยอีเมล · ตอบแค่ใช้ได้หรือไม่ ไม่มีข้อมูลเจ้าของรหัส
 */
export const checkReferralCode = (code: string): Promise<ApiResult<ReferralCheck>> =>
  apiPost<ReferralCheck>('/referral-codes/check', { code }, { fallbackMessage: 'ตรวจรหัสชวนเพื่อนไม่ได้ตอนนี้' });

// =====================================================
// Push token
// =====================================================

/** POST /push/token/remove — ถอด token ของเครื่องนี้ (ส่งอย่างน้อยหนึ่งอย่าง) */
export const removePushTokenFromServer = (body: { token?: string | null; device_id?: string | null }): Promise<ApiResult<{ removed: number }>> =>
  apiPost<{ removed: number }>('/push/token/remove', {
    ...(body.token ? { token: body.token } : {}),
    ...(body.device_id ? { device_id: body.device_id } : {}),
  });

/**
 * POST /mobile/push-test — ให้เซิร์ฟเวอร์ยิงแจ้งเตือนทดสอบจริงไปทุกเครื่องของบัญชีนี้ (2026-10-13)
 * NO_PUSH_TOKEN = เครื่องยังไม่ได้ผูก token · PUSH_FAILED = ส่งไม่ถึง
 */
export const sendTestPush = (): Promise<ApiResult<{ sent: number }>> => apiPost<{ sent: number }>('/mobile/push-test', {});

// =====================================================
// ถอนเงิน + บัญชีรับเงิน + PIN (E2-money)
// ลำดับหน้าจอ: info → (has_pin=false: ตั้ง PIN) → (ไม่มีบัญชี: เพิ่มบัญชี) → preview → withdraw
// ห้ามฮาร์ดโค้ดค่าธรรมเนียม/ภาษี/ขั้นต่ำในแอป ใช้ค่าจาก info/preview เท่านั้น
//
// ภาษีหัก ณ ที่จ่าย (2026-12-23): หักทุกครั้งที่ถอน อัตราขึ้นกับ "ที่มาของเงิน" ในกระเป๋า
//   ไรเดอร์จ่ายครึ่งเดียว (แพลตฟอร์มออกให้อีกครึ่ง) · ยอดขายร้าน e-commerce ไม่หัก · ที่เหลืออัตราหลัก
//   ตัวเลขและเหตุผลทุกบรรทัดมาจาก server · server รุ่นเก่าไม่ส่ง = ได้รายการว่าง หน้าจอทำงานแบบเดิม
// =====================================================

/** ที่มาของเงิน: รายได้อื่น / ตลาดไทยพร้อม / เติมเองหรือได้คืน / ไรเดอร์ / ร้าน e-commerce (server เพิ่มแบบใหม่ได้) */
export type WithdrawTaxSource = 'general' | 'fresh' | 'own' | 'rider' | 'shop' | string;

/** ภาษีของยอดถอน 1 ส่วน (แยกตามที่มาของเงิน) */
export interface WithdrawTaxLine {
  source: WithdrawTaxSource;
  /** ชื่อที่มาภาษาไทย — ไม่ว่างเสมอ */
  label: string;
  /** ยอดถอนส่วนนี้ (บาท) */
  amount: number;
  /** อัตรา (%) · null = server ไม่บอก */
  rate: number | null;
  /** ภาษีที่หักจากส่วนนี้ (บาท) */
  tax: number;
  /** ภาษีที่แพลตฟอร์มออกให้ (บาท) — ไม่หักจากผู้ถอน */
  platform_share: number;
  /** เหตุผลของอัตรานี้ (ว่าง = server ไม่ส่ง) */
  reason: string;
}

/** กติกาภาษีของที่มา 1 แบบ — แสดงก่อนกรอกยอด */
export interface WithdrawTaxRule {
  source: WithdrawTaxSource;
  label: string;
  rate: number;
  /** อัตราที่แพลตฟอร์มออกให้ (%) */
  platform_rate: number;
  reason: string;
  /** true = มีเงินจากที่มานี้อยู่ในกระเป๋า */
  is_yours: boolean;
}

export interface PayoutAccount {
  id: number;
  type: 'bank_transfer' | 'promptpay' | string;
  name: string | null;
  bank_name: string | null;
  bank_code: string | null;
  account_name: string;
  account_number_masked: string;
  account_last4: string;
  is_default: boolean;
  is_verified: boolean;
  created_at: string;
  /**
   * (2026-12-21) สถานะยืนยันบัญชีโดยแอดมิน: verified · pending (ส่งรูปแล้ว รอตรวจ) · rejected · needs_proof (ยังไม่ส่งรูป)
   * server รุ่นเก่าไม่ส่ง = ดูจาก is_verified
   */
  verification_status?: 'verified' | 'pending' | 'rejected' | 'needs_proof' | string | null;
  verification_label?: string | null;
  rejection_reason?: string | null;
  has_proof?: boolean;
  /** (2026-12-25) true = ใช้บัญชีเดียวกันทุกกระเป๋า · server รุ่นเก่าไม่ส่ง */
  uses_all_wallets?: boolean;
  /** กระเป๋าที่ถอนเข้าบัญชีนี้ได้ */
  wallet_types?: string[];
}

/** กระเป๋าของตัวเอง: personal = ส่วนตัว · market = ร้านตลาดไทยพร้อม · shop = ร้าน e-commerce · rider = ไรเดอร์ — ย้ายเข้ากระเป๋าส่วนตัวได้ที่หน้าเว็บ (มีค่าธรรมเนียม) */
export type OwnWallet = 'personal' | 'market' | 'shop' | 'rider';

export const OWN_WALLET_LABELS: Record<OwnWallet, string> = {
  personal: 'กระเป๋าส่วนตัว',
  market: 'กระเป๋าร้านตลาดไทยพร้อม',
  shop: 'กระเป๋าร้าน e-commerce',
  rider: 'กระเป๋าไรเดอร์',
};

/** กระเป๋าทุกใบตามลำดับที่แสดง */
export const OWN_WALLETS = Object.keys(OWN_WALLET_LABELS) as OwnWallet[];

/** กระเป๋าที่ใช้บัญชีนี้ได้ (null = ทุกใบ หรือ server รุ่นเก่าที่ยังไม่แยก) */
export const accountWallets = (m: PayoutAccount): OwnWallet[] | null => {
  if (m.uses_all_wallets !== false || !Array.isArray(m.wallet_types)) return null;
  return OWN_WALLETS.filter((t) => m.wallet_types?.includes(t));
};

/** อ่านชนิดกระเป๋าจากพารามิเตอร์/API (ไม่รู้จัก = ส่วนตัว) */
export const toOwnWallet = (value: unknown): OwnWallet => (value === 'market' || value === 'shop' || value === 'rider' ? value : 'personal');

/** การ์ดกระเป๋า 1 ใบ */
export interface OwnWalletCard {
  type: OwnWallet;
  label: string;
  description: string;
  balance: number;
  pending: number;
}

/** server รุ่นเก่าไม่ส่ง wallets → [] (แสดงใบเดียวเหมือนเดิม) */
export const normalizeOwnWallets = (raw: unknown): OwnWalletCard[] =>
  (Array.isArray(raw) ? raw : [])
    .filter((w: any) => typeof w?.type === 'string' && w.type in OWN_WALLET_LABELS)
    .map((w: any) => ({
      type: toOwnWallet(w.type),
      label: String(w.label || OWN_WALLET_LABELS[toOwnWallet(w.type)]),
      description: String(w.description || ''),
      balance: toMoney(w.balance),
      pending: toMoney(w.pending),
    }));

export interface WithdrawInfo {
  /** กระเป๋าทุกใบที่มี · [] = server รุ่นเก่าที่ยังไม่แยกกระเป๋า */
  wallets: OwnWalletCard[];
  /** (2026-12-25) รอบโอนของกระเป๋าที่เปิดอยู่ ('' = server รุ่นเก่า) */
  payout_schedule: string;
  next_payout_date_text: string;
  balance: number;
  currency: string;
  has_pin: boolean;
  wallet_locked: boolean;
  /**
   * (2026-12-23) สาเหตุที่ล็อก: pin_locked = ใส่ PIN ผิด (ปลดเองตาม locked_until) · suspended = ทีมงานระงับ ต้องติดต่อ
   * server รุ่นเก่าไม่ส่ง
   */
  lock_reason?: 'pin_locked' | 'suspended' | string | null;
  lock_message?: string | null;
  locked_until?: string | null;
  /** (2026-12-23) ยอดค้างชำระที่ทำให้ยังถอนไม่ได้ (0 = ถอนได้) · server รุ่นเก่าไม่ส่ง */
  blocking_debt_amount?: number;
  blocking_debt_message?: string | null;
  /** (2026-12-23) ธนาคารที่เลือกได้ตอนเพิ่มบัญชี (ชุดเดียวกับเว็บ) · server รุ่นเก่าไม่ส่ง */
  banks?: Array<{ code: string; name: string }>;
  kyc_verified: boolean;
  /**
   * มีอีเมลจริงแล้ว (2026-12-18) — false = บัญชีสมัครด้วย LINE/Facebook/Google ยังมีแต่อีเมลแทน ต้องเพิ่มอีเมลจริงก่อนถอน
   * server รุ่นเก่าไม่ส่ง = ถือว่าผ่าน
   */
  email_ready?: boolean;
  /** (2026-12-21) true = ถอนได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว (ส่งรูปหน้าสมุดบัญชี) · server รุ่นเก่าไม่ส่ง = ไม่บังคับ */
  require_verified_bank?: boolean;
  limits: { min_amount: number; max_amount: number };
  fee: { type: 'percentage' | 'fixed'; amount: number; min: number | null; max: number | null };
  pending_withdrawal_amount: number;
  payment_methods: PayoutAccount[];
  /** (2026-12-23) กติกาภาษีตามที่มาของเงิน ของฉันขึ้นก่อน · [] = ไม่หักภาษี หรือ server รุ่นเก่า */
  tax_policy: WithdrawTaxRule[];
  /** ข้อความเมื่อเงินในกระเป๋ามาจากหลายทาง ('' = server รุ่นเก่า) */
  tax_mixed_note: string;
}

export interface WithdrawPreview {
  amount: number;
  fee: number;
  tax: number;
  net_amount: number;
  /** ภาษีที่แพลตฟอร์มออกให้รวม (0 = ไม่มี) */
  tax_platform_share: number;
  /** ภาษีแยกตามที่มาของเงิน · [] = ไม่หักภาษี หรือ server รุ่นเก่า */
  tax_breakdown: WithdrawTaxLine[];
  tax_note: string;
  /** ข้อความไทยว่าทำไมถอนไม่ได้ (ว่าง = ถอนได้) */
  errors: string[];
}

export type WithdrawalStatus = 'pending' | 'processing' | 'approved' | 'rejected' | 'cancelled' | 'completed';

export interface Withdrawal {
  id: number;
  request_id: string;
  amount: number;
  fee: number;
  tax: number;
  net_amount: number;
  /** ภาษีที่แพลตฟอร์มออกให้ (0 = ไม่มี/คำขอเก่า) */
  tax_platform_share: number;
  /** ภาษีแยกตามที่มาของเงิน ([] = คำขอเก่าที่ไม่มีรายละเอียด) */
  tax_breakdown: WithdrawTaxLine[];
  currency: string;
  status: WithdrawalStatus;
  status_label: string;
  can_cancel: boolean;
  payment_method: { type: string; bank_name: string | null; account_name: string; account_last4: string } | null;
  note: string | null;
  rejection_reason: string | null;
  created_at: string;
  approved_at: string | null;
  rejected_at: string | null;
  transfer_completed_at: string | null;
}

export interface WithdrawBody {
  /** ไม่ส่ง = กระเป๋าส่วนตัว */
  wallet?: OwnWallet;
  amount: number;
  /** 6 หลัก */
  pin: string;
  /** แนะนำให้ส่ง */
  payment_method_id?: number;
  /** ใช้เมื่อไม่ส่ง id — ระบบเลือกบัญชีหลักของประเภทนั้น */
  payment_method?: 'bank' | 'bank_transfer' | 'promptpay';
  note?: string;
  /** ยอดสุทธิที่ผู้ใช้เห็นตอนกดยืนยัน — ไม่ตรงกับที่ server คิดได้ตอนนี้ = 409 AMOUNTS_CHANGED (server รุ่นเก่าไม่ตรวจ) */
  expected_net_amount?: number;
}

export interface AddPayoutAccountBody {
  type: 'bank_transfer' | 'promptpay';
  account_name: string;
  /** ตัวเลขหรือขีด 9-30 ตัว */
  account_number: string;
  /** บังคับเมื่อ bank_transfer */
  bank_name?: string;
  bank_code?: string;
  name?: string;
  is_default?: boolean;
  /** ไม่ส่ง = ใช้บัญชีเดียวกันทุกกระเป๋า */
  wallet_types?: OwnWallet[];
  pin: string;
}

// ---------- แปลงข้อมูลจาก server (คีย์หาย / ตัวเลขเป็นข้อความ = หน้าจอไม่พัง) ----------

const cleanText = (value: unknown): string => (typeof value === 'string' ? value.trim() : '');

/** รายการจาก JSON — บางครั้ง PHP ส่งรายการเป็น object ที่คีย์เป็นเลข */
const rowsOf = (value: unknown): Record<string, unknown>[] => {
  const list = Array.isArray(value) ? value : value && typeof value === 'object' ? Object.values(value) : [];
  return list.filter((row): row is Record<string, unknown> => !!row && typeof row === 'object' && !Array.isArray(row));
};

const TAX_SOURCE_LABEL: Record<string, string> = {
  general: 'รายได้อื่นและเงินรับโอน',
  fresh: 'ยอดขายตลาดไทยพร้อม',
  own: 'เงินที่เติมเองหรือได้คืน',
  rider: 'รายได้ไรเดอร์',
  shop: 'ยอดขายร้าน e-commerce',
};

const taxSourceLabel = (label: unknown, source: string): string =>
  cleanText(label) || TAX_SOURCE_LABEL[source] || 'รายได้อื่น';

/** ภาษีแยกตามที่มาของเงิน (อ่านไม่ได้ = รายการว่าง) */
export const normalizeTaxBreakdown = (raw: unknown): WithdrawTaxLine[] =>
  rowsOf(raw)
    .map((row) => {
      const source = cleanText(row.source) || 'general';
      return {
        source,
        label: taxSourceLabel(row.label, source),
        amount: toMoney(row.amount),
        rate: readMoney(row.rate),
        tax: toMoney(row.tax),
        platform_share: Math.max(0, toMoney(row.platform_share)),
        reason: cleanText(row.reason),
      };
    })
    .filter((line) => line.amount > 0);

/** กติกาภาษีก่อนกรอกยอด (แถวที่ไม่มีอัตรา = ไม่แสดง) */
export const normalizeTaxPolicy = (raw: unknown): WithdrawTaxRule[] => {
  const rules: WithdrawTaxRule[] = [];
  for (const row of rowsOf(raw)) {
    const rate = readMoney(row.rate);
    if (rate === null || rate < 0) continue;
    const source = cleanText(row.source) || 'general';
    rules.push({
      source,
      label: taxSourceLabel(row.label, source),
      rate,
      platform_rate: Math.max(0, toMoney(row.platform_rate)),
      reason: cleanText(row.reason),
      is_yours: row.is_yours === true || row.is_yours === 1 || row.is_yours === '1',
    });
  }
  // ของฉันขึ้นก่อนเสมอ
  return [...rules.filter((r) => r.is_yours), ...rules.filter((r) => !r.is_yours)];
};

export const normalizeWithdrawInfo = (raw: any): WithdrawInfo => ({
  ...(raw && typeof raw === 'object' ? raw : {}),
  balance: toMoney(raw?.balance),
  wallets: normalizeOwnWallets(raw?.wallets),
  payout_schedule: cleanText(raw?.payout_schedule),
  next_payout_date_text: cleanText(raw?.next_payout_date_text),
  pending_withdrawal_amount: toMoney(raw?.pending_withdrawal_amount),
  blocking_debt_amount: toMoney(raw?.blocking_debt_amount),
  limits: {
    min_amount: toMoney(raw?.limits?.min_amount),
    max_amount: toMoney(raw?.limits?.max_amount),
  },
  payment_methods: Array.isArray(raw?.payment_methods) ? raw.payment_methods : [],
  tax_policy: normalizeTaxPolicy(raw?.tax_policy),
  tax_mixed_note: cleanText(raw?.tax_mixed_note),
});

/**
 * ยอดที่ server คิดให้ (preview และ data ของ 409 AMOUNTS_CHANGED ใช้คีย์ชุดเดียวกัน)
 *
 * @param amount ยอดที่ขอไป — ใช้เมื่อ server ไม่ส่ง amount กลับมา
 * @returns null = ไม่มียอดสุทธิให้เชื่อ (ห้ามคำนวณเองในแอป)
 */
export const normalizeWithdrawPreview = (raw: any, amount: number): WithdrawPreview | null => {
  const errors: string[] = Array.isArray(raw?.errors) ? raw.errors.map(cleanText).filter((e: string) => e !== '') : [];
  // ถอนไม่ได้อยู่แล้ว (มีเหตุผลจาก server) = ไม่ต้องมียอดสุทธิก็แสดงเหตุผลได้
  const net = readMoney(raw?.net_amount) ?? (errors.length > 0 ? 0 : null);
  if (net === null) return null;
  return {
    amount: readMoney(raw?.amount) ?? amount,
    fee: toMoney(raw?.fee),
    tax: toMoney(raw?.tax),
    net_amount: net,
    tax_platform_share: Math.max(0, toMoney(raw?.tax_platform_share)),
    tax_breakdown: normalizeTaxBreakdown(raw?.tax_breakdown),
    tax_note: cleanText(raw?.tax_note),
    errors,
  };
};

const WITHDRAWAL_STATUS_LABEL: Record<string, string> = {
  pending: 'รอตรวจสอบ',
  processing: 'กำลังดำเนินการ',
  approved: 'อนุมัติแล้ว รอโอนเงิน',
  rejected: 'ถูกปฏิเสธ',
  cancelled: 'ยกเลิกแล้ว',
  completed: 'โอนเงินแล้ว',
};

export const normalizeWithdrawal = (raw: any): Withdrawal => {
  const status = (cleanText(raw?.status) || 'pending') as WithdrawalStatus;
  return {
    ...(raw && typeof raw === 'object' ? raw : {}),
    id: toMoney(raw?.id),
    amount: toMoney(raw?.amount),
    fee: toMoney(raw?.fee),
    tax: toMoney(raw?.tax),
    net_amount: toMoney(raw?.net_amount),
    tax_platform_share: Math.max(0, toMoney(raw?.tax_platform_share)),
    tax_breakdown: normalizeTaxBreakdown(raw?.tax_breakdown),
    status,
    status_label: cleanText(raw?.status_label) || WITHDRAWAL_STATUS_LABEL[status] || 'กำลังดำเนินการ',
    can_cancel: raw?.can_cancel === true,
  };
};

const mapData = <A, B>(result: ApiResult<A>, map: (data: A) => B): ApiResult<B> =>
  result.success ? { ...result, data: map(result.data) } : result;

/** GET /wallet/withdraw/info */
export const getWithdrawInfo = async (wallet: OwnWallet = 'personal'): Promise<ApiResult<WithdrawInfo>> =>
  mapData(await apiGet<unknown>('/wallet/withdraw/info', wallet !== 'personal' ? { wallet } : undefined), normalizeWithdrawInfo);

/** GET /wallet/withdraw/preview?amount= (throttle 30/นาที — debounce ตอนพิมพ์) */
export const previewWithdraw = async (amount: number, wallet: OwnWallet = 'personal'): Promise<ApiResult<WithdrawPreview>> => {
  const result = await apiGet<unknown>('/wallet/withdraw/preview', wallet !== 'personal' ? { amount, wallet } : { amount });
  if (!result.success) return result;
  const data = normalizeWithdrawPreview(result.data, amount);
  // ไม่มียอดสุทธิ = ยังไม่รู้ว่าจะได้รับเท่าไร → ให้ลองใหม่ ไม่เดาตัวเลขเอง
  return data
    ? { ...result, data }
    : { success: false, code: 'SERVER_ERROR', status: result.status, message: 'คำนวณยอดที่จะได้รับไม่สำเร็จ ลองใหม่อีกครั้งนะ' };
};

/**
 * POST /wallet/withdraw → 201 Withdrawal
 * error: KYC_REQUIRED · PIN_NOT_SET (ไปหน้าตั้ง PIN) · WALLET_LOCKED (data.locked_until) · PAYMENT_METHOD_REQUIRED
 *        AMOUNT_OUT_OF_RANGE · INSUFFICIENT_BALANCE · INVALID_PIN (data.attempts_remaining) · REQUEST_IN_PROGRESS
 *        OUTSTANDING_DEBT (data.blocking_debt_amount) · DUPLICATE_REQUEST (คำขอเดิมยังทำงานอยู่ — ไม่ใช่ว่าถอนไม่สำเร็จ)
 *        AMOUNTS_CHANGED (409 · ยอดสุทธิไม่ตรงกับ expected_net_amount · data = ยอดใหม่ · ยังไม่กันเงิน → ถามผู้ใช้ใหม่ด้วยคีย์ใหม่)
 *
 * @param idempotencyKey ใช้คีย์เดิมเมื่อกดซ้ำด้วยยอด/บัญชีเดิม (เช่น หลังเน็ตหลุด) — server ที่รองรับจะไม่สร้างคำขอซ้ำ
 */
export const withdraw = async (body: WithdrawBody, idempotencyKey: string = newIdempotencyKey()): Promise<ApiResult<Withdrawal>> =>
  mapData(await apiPost<unknown>('/wallet/withdraw', body, { headers: { 'Idempotency-Key': idempotencyKey } }), normalizeWithdrawal);

/** GET /wallet/withdrawals?page= */
export const getWithdrawals = async (page: number = 1): Promise<ApiResult<{ items: Withdrawal[]; pagination: Pagination }>> =>
  mapData(await apiGet<any>('/wallet/withdrawals', { page }), (data) => ({
    ...(data && typeof data === 'object' ? data : {}),
    items: rowsOf(data?.items)
      .map(normalizeWithdrawal)
      .filter((w) => w.id > 0),
  }));

/** POST /wallet/withdrawals/{id}/cancel — NOT_FOUND / NOT_CANCELLABLE */
export const cancelWithdrawal = async (id: number): Promise<ApiResult<Withdrawal>> =>
  mapData(await apiPost<unknown>(`/wallet/withdrawals/${id}/cancel`, {}), normalizeWithdrawal);

/** GET /wallet/bank-accounts */
export const getPayoutAccounts = (): Promise<ApiResult<{ items: PayoutAccount[]; max_accounts: number }>> =>
  apiGet<{ items: PayoutAccount[]; max_accounts: number }>('/wallet/bank-accounts');

/** POST /wallet/bank-accounts — PIN_NOT_SET, INVALID_PIN, LIMIT_REACHED, DUPLICATE_ACCOUNT */
export const addPayoutAccount = (body: AddPayoutAccountBody): Promise<ApiResult<PayoutAccount>> =>
  apiPost<PayoutAccount>('/wallet/bank-accounts', body);

/** POST /wallet/bank-accounts/{id}/delete {pin} — IN_USE เมื่อมีคำขอถอนค้าง */
export const deletePayoutAccount = (id: number, pin: string): Promise<ApiResult<{ id: number }>> =>
  apiPost<{ id: number }>(`/wallet/bank-accounts/${id}/delete`, { pin });

/**
 * POST /wallet/bank-accounts/{id}/proof (multipart verification_proof) — ส่งรูปหน้าสมุดบัญชีให้แอดมินยืนยัน
 * jpeg/png/webp ไม่เกิน 5MB · error: NOT_FOUND · ALREADY_VERIFIED · UPLOAD_FAILED · VALIDATION_ERROR
 */
export const uploadPayoutAccountProof = (id: number, uri: string): Promise<ApiResult<PayoutAccount>> => {
  const form = new FormData();
  form.append('verification_proof', fileFromUri(uri, `bank-proof-${id}`) as unknown as Blob);
  return apiUpload<PayoutAccount>(`/wallet/bank-accounts/${id}/proof`, form, {
    fallbackMessage: 'ส่งรูปหน้าสมุดบัญชีไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });
};

/** POST /wallet/bank-accounts/{id}/default */
export const setDefaultPayoutAccount = (id: number): Promise<ApiResult<PayoutAccount>> =>
  apiPost<PayoutAccount>(`/wallet/bank-accounts/${id}/default`, {});

/** POST /wallet/bank-accounts/{id}/wallets {wallet_types, pin} — [] = ใช้บัญชีเดียวกันทุกกระเป๋า */
export const setPayoutAccountWallets = (id: number, walletTypes: OwnWallet[], pin: string): Promise<ApiResult<PayoutAccount>> =>
  apiPost<PayoutAccount>(`/wallet/bank-accounts/${id}/wallets`, { wallet_types: walletTypes, pin });

export interface WalletPinSaved {
  has_pin: true;
  /** มีค่า = PIN นี้ต้องรอก่อนโอนเงินหรือส่งของขวัญ (ข้อความพร้อมแสดง) */
  wait_note?: string;
}

/** POST /wallet/pin — PIN_TOO_WEAK, CURRENT_PIN_REQUIRED, INVALID_PIN */
export const setWalletPin = (body: { pin: string; pin_confirmation: string; current_pin?: string }): Promise<ApiResult<WalletPinSaved>> =>
  apiPost<WalletPinSaved>('/wallet/pin', body);
