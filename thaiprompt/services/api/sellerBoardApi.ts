/**
 * กระดานออเดอร์รวม (2026-12-25) — GET /seller/board
 *
 * ออเดอร์ที่ยังทำไม่เสร็จของร้าน e-commerce + ร้านตลาดไทยพร้อมในคำขอเดียว แบ่งเป็น 3 ช่อง (column มาจาก server)
 *   new = รอรับ · doing = กำลังทำ · ready = เสร็จแล้ว รอไรเดอร์/ลูกค้ามารับ
 */

import { apiGet, num, type ApiResult } from './client';
import type { SellerOrderAction, SellerOrderListItem } from './merchantApi';
import { normalizeOrder, toText, type FmSellerOrder } from './taladsodSellerApi';
import { clockOffsetFrom, rememberClockOffset } from '@/utils/serverClock';

export type BoardColumn = 'new' | 'doing' | 'ready';

export interface OnlineBoardOrder extends SellerOrderListItem {
  items: Array<{ name: string; quantity: number }>;
  note: string | null;
  rider: { job_id: number; status: string; status_label: string | null; rider_name: string | null; rider_phone: string | null; eta_minutes?: unknown; eta_target?: unknown } | null;
  allowed_actions: SellerOrderAction[];
}

export type BoardCard =
  | { source: 'fresh-market'; column: BoardColumn; order: FmSellerOrder }
  | { source: 'shop'; column: BoardColumn; order: OnlineBoardOrder };

export interface SellerBoard {
  cards: BoardCard[];
  hasOnlineShop: boolean;
  hasFreshShop: boolean;
  /** ร้านตลาดไทยพร้อมเปิดรับออเดอร์อยู่ไหม (null = ไม่มีร้าน / ไม่รู้) */
  freshShopOpen: boolean | null;
}

const COLUMNS: readonly BoardColumn[] = ['new', 'doing', 'ready'];
const columnOf = (raw: any): BoardColumn => (COLUMNS.includes(raw?.column) ? raw.column : 'doing');

const normalizeOnline = (raw: any): OnlineBoardOrder => ({
  ...(raw as SellerOrderListItem),
  id: num(raw?.id),
  order_number: toText(raw?.order_number) || `#${num(raw?.id)}`,
  status_label: toText(raw?.status_label) || '',
  customer_name: toText(raw?.customer_name) || 'ลูกค้า',
  seller_total: num(raw?.seller_total),
  items: (Array.isArray(raw?.items) ? raw.items : []).map((item: any) => ({
    name: toText(item?.name) || 'สินค้า',
    quantity: num(item?.quantity, 1),
  })),
  note: toText(raw?.note),
  rider: raw?.rider?.job_id
    ? {
        job_id: num(raw.rider.job_id),
        status: toText(raw.rider.status) || '',
        status_label: toText(raw.rider.status_label),
        rider_name: toText(raw.rider.rider?.name ?? raw.rider.rider_name),
        rider_phone: toText(raw.rider.rider?.phone ?? raw.rider.rider_phone),
        eta_minutes: raw.rider.eta_minutes,
        eta_target: raw.rider.eta_target,
      }
    : null,
  allowed_actions: Array.isArray(raw?.allowed_actions) ? raw.allowed_actions : [],
});

/** ทำตามคิว: กำลังทำ = ใบที่ใกล้เสร็จก่อน (ไม่ได้บอกเวลา = เวลาสั่ง) · ช่องอื่น = สั่งก่อนขึ้นก่อน */
export const boardSortKey = (card: BoardCard): number => {
  const due = card.source === 'fresh-market' && card.column === 'doing' ? card.order.prep_due_at : null;
  const time = Date.parse(due || card.order.created_at || '');
  return Number.isFinite(time) ? time : 0;
};

export const getSellerBoard = async (): Promise<ApiResult<SellerBoard>> => {
  const sentAt = Date.now();
  const result = await apiGet<any>('/seller/board');
  if (!result.success) return result;
  rememberClockOffset(clockOffsetFrom(result.data?.server_time, sentAt));

  const online = Array.isArray(result.data?.online) ? result.data.online : [];
  const fresh = Array.isArray(result.data?.fresh_market) ? result.data.fresh_market : [];
  const cards: BoardCard[] = [
    ...fresh.map((raw: any): BoardCard => ({ source: 'fresh-market', column: columnOf(raw), order: normalizeOrder(raw) })),
    ...online.map((raw: any): BoardCard => ({ source: 'shop', column: columnOf(raw), order: normalizeOnline(raw) })),
  ];

  return {
    ...result,
    data: {
      cards: cards.sort((a, b) => boardSortKey(a) - boardSortKey(b)),
      hasOnlineShop: Array.isArray(result.data?.online),
      hasFreshShop: Array.isArray(result.data?.fresh_market),
      freshShopOpen: typeof result.data?.fresh_market_open === 'boolean' ? result.data.fresh_market_open : null,
    },
  };
};
