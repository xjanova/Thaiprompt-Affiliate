/**
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (ผู้ซื้อ · ร้าน · ไรเดอร์) — /api/v1/order-chat/*
 * (OrderChatController ฝั่ง server · routes/order_chat_endpoints.php)
 *
 * - {type} = shop | fresh-market | service · ไม่ใช่ผู้ร่วมห้อง = 404 ORDER_CHAT_NOT_FOUND (ไม่บอกว่ามีออเดอร์)
 * - ห้องปิด (ออเดอร์จบเกิน N ชม.) = 409 ORDER_CHAT_READ_ONLY · ส่งถี่ = 429 RATE_LIMITED (data.retry_after)
 * - client_uuid กันส่งซ้ำ (ส่งรหัสเดิม = ได้ข้อความเดิม)
 * - ลิงก์รูป/เสียง (media.url) มีอายุสั้น — โหลดห้องใหม่เพื่อได้ลิงก์ใหม่ · ห้าม log/เก็บลิงก์
 * - สาย: ผู้โทร POST calls (offer) → ผู้รับ GET calls/{id} ได้ offer → accept (answer) → แลก candidate ผ่าน candidates/โพล
 */

import { apiGet, apiPost, apiUpload, type ApiResult } from './client';

export type OrderChatType = 'shop' | 'fresh-market' | 'service';
export type OrderChatRole = 'buyer' | 'store' | 'rider' | 'provider';
export type OrderChatMessageType = 'text' | 'quick' | 'image' | 'voice' | 'location' | 'call' | 'system';

export const isOrderChatType = (value: unknown): value is OrderChatType =>
  value === 'shop' || value === 'fresh-market' || value === 'service';

/** คำเรียกในห้อง: งานบริการไม่ใช่ "ออเดอร์" */
export const orderChatNoun = (type: OrderChatType | null | undefined): string => (type === 'service' ? 'งาน' : 'ออเดอร์');

export interface OrderChatParticipant {
  user_id: number;
  role: OrderChatRole;
  role_label: string;
  name: string;
  is_me: boolean;
  can_call: boolean;
}

export interface OrderChatMessage {
  id: number;
  type: OrderChatMessageType;
  body: string | null;
  is_mine: boolean;
  sender: { user_id: number | null; role: string; role_label: string; name: string; in_room: boolean };
  media: { url: string | null; mime: string | null; size: number | null; duration_ms: number | null; expired: boolean } | null;
  location: { latitude: number; longitude: number; maps_url: string } | null;
  call: { call_id: number; status: string; duration_seconds: number } | null;
  read: boolean | null;
  created_at: string | null;
}

export interface OrderChatRead {
  user_id: number;
  role: string;
  name: string;
  last_read_message_id: number;
}

export interface OrderCallCandidate {
  id: number;
  candidate: { candidate: string; sdpMid?: string | null; sdpMLineIndex?: number | null; usernameFragment?: string | null };
}

export type OrderCallStatus = 'ringing' | 'accepted' | 'ended' | 'declined' | 'missed' | 'cancelled' | 'failed';

export interface OrderCall {
  id: number;
  status: OrderCallStatus;
  status_text: string;
  is_caller: boolean;
  /** type 'inquiry' = ลูกค้าโทรสอบถามร้าน (ยังไม่มีออเดอร์ · number = ชื่อร้าน) */
  order: { type: OrderChatType | 'inquiry'; id: number; number: string };
  peer: { user_id: number; role: string; role_label: string; name: string };
  offer_sdp: string | null;
  answer_sdp: string | null;
  candidates: OrderCallCandidate[];
  ring_expires_at: string | null;
  accepted_at: string | null;
  ended_at: string | null;
  end_reason: string | null;
  duration_seconds: number;
  max_seconds: number;
  server_time: string;
  poll_ms: number;
}

export const ACTIVE_CALL_STATUSES: OrderCallStatus[] = ['ringing', 'accepted'];

export interface OrderChatRoom {
  conversation_id: number;
  order: { type: OrderChatType; id: number; number: string };
  me: { user_id: number; role: OrderChatRole; role_label: string };
  participants: OrderChatParticipant[];
  writable: boolean;
  closes_at: string | null;
  calls_enabled: boolean;
  max_call_minutes: number;
  quick_replies: string[];
  limits: { max_text_length: number; max_voice_seconds: number; max_image_kb: number };
  poll_ms: number;
  call_poll_ms: number;
  messages: OrderChatMessage[];
  has_more: boolean;
  reads: OrderChatRead[];
  unread: number;
  active_call: OrderCall | null;
}

export interface OrderChatPoll {
  messages: OrderChatMessage[];
  reads: OrderChatRead[];
  unread: number;
  writable: boolean;
  closes_at: string | null;
  calls_enabled: boolean;
  active_call: OrderCall | null;
}

export interface OrderChatBadge {
  available: boolean;
  unread: number;
  writable: boolean;
  calls_enabled: boolean;
  incoming_call: OrderCall | null;
}

export interface IceServers {
  ice_servers: Array<{ urls: string | string[]; username?: string; credential?: string }>;
  turn: boolean;
}

const base = (type: OrderChatType, orderId: number) => `/order-chat/${type}/${orderId}`;

/** GET ห้อง + ข้อความล่าสุด (สร้างห้องให้ถ้ายังไม่มี) */
export const getOrderChatRoom = (type: OrderChatType, orderId: number): Promise<ApiResult<OrderChatRoom>> =>
  apiGet<OrderChatRoom>(base(type, orderId), undefined, { fallbackMessage: 'เปิดห้องแชทไม่สำเร็จ ลองใหม่อีกครั้งนะ' });

/** ป้ายบนหน้าออเดอร์ (ไม่สร้างห้อง · ไม่ใช่ผู้ร่วมห้อง = available false) */
export const getOrderChatBadge = (type: OrderChatType, orderId: number): Promise<ApiResult<OrderChatBadge>> =>
  apiGet<OrderChatBadge>(`${base(type, orderId)}/badge`);

/** ของใหม่หลัง after_id (โพลทุก ~3 วินาทีตอนเปิดหน้าแชท) */
export const pollOrderChat = (
  type: OrderChatType,
  orderId: number,
  afterId: number
): Promise<ApiResult<OrderChatPoll>> => apiGet<OrderChatPoll>(`${base(type, orderId)}/poll`, { after_id: afterId });

/** ข้อความเก่ากว่า before_id */
export const getOlderOrderChat = (
  type: OrderChatType,
  orderId: number,
  beforeId: number
): Promise<ApiResult<{ messages: OrderChatMessage[]; has_more: boolean }>> =>
  apiGet(`${base(type, orderId)}/messages`, { before_id: beforeId });

/** ส่งข้อความตัวอักษร / ข้อความด่วน / ตำแหน่ง (JSON) */
export const sendOrderChatMessage = (
  type: OrderChatType,
  orderId: number,
  payload: { type: 'text' | 'quick' | 'location'; body?: string; latitude?: number; longitude?: number; client_uuid: string }
): Promise<ApiResult<OrderChatMessage>> =>
  apiPost<OrderChatMessage>(`${base(type, orderId)}/messages`, payload, {
    fallbackMessage: 'ส่งข้อความไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });

/**
 * ส่งรูป/ข้อความเสียง (multipart)
 * file = { uri, name, type } ของ React Native (รูปจาก image-picker · เสียงเป็นไฟล์ชั่วคราวจาก base64)
 */
export const sendOrderChatMedia = (
  type: OrderChatType,
  orderId: number,
  payload: { type: 'image' | 'voice'; client_uuid: string; body?: string; duration_ms?: number },
  file: { uri: string; name: string; type: string }
): Promise<ApiResult<OrderChatMessage>> => {
  const form = new FormData();
  form.append('type', payload.type);
  form.append('client_uuid', payload.client_uuid);
  if (payload.body) form.append('body', payload.body);
  if (payload.duration_ms) form.append('duration_ms', String(Math.round(payload.duration_ms)));
  form.append('file', file as unknown as Blob);
  return apiUpload<OrderChatMessage>(`${base(type, orderId)}/messages`, form, {
    fallbackMessage: payload.type === 'voice' ? 'ส่งข้อความเสียงไม่สำเร็จ ลองใหม่อีกครั้งนะ' : 'ส่งรูปไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });
};

/** ทำเครื่องหมายอ่านแล้วถึงข้อความนี้ */
export const markOrderChatRead = (
  type: OrderChatType,
  orderId: number,
  lastMessageId: number
): Promise<ApiResult<{ last_read_message_id: number; unread: number }>> =>
  apiPost(`${base(type, orderId)}/read`, { last_message_id: lastMessageId });

/** หมวดรายงานตามบทบาทของผู้ส่งข้อความ */
export const getOrderChatReportCategories = (
  role: string
): Promise<ApiResult<{ categories: Array<{ key: string; label: string }> | Record<string, string> }>> =>
  apiGet('/order-chat/report-categories', { role });

/** รายงานข้อความ → ระบบรายงานกลาง */
export const reportOrderChatMessage = (
  type: OrderChatType,
  orderId: number,
  messageId: number,
  payload: { category: string; detail?: string; also_block?: boolean }
): Promise<ApiResult<{ report_id: number; status: string }>> =>
  apiPost(`${base(type, orderId)}/messages/${messageId}/report`, payload, {
    fallbackMessage: 'ส่งรายงานไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });

// =====================================================
// โทร
// =====================================================

export const getOrderCallIceServers = (type: OrderChatType, orderId: number): Promise<ApiResult<IceServers>> =>
  apiGet<IceServers>(`${base(type, orderId)}/ice-servers`);

export const startOrderCall = (
  type: OrderChatType,
  orderId: number,
  calleeUserId: number,
  offerSdp: string
): Promise<ApiResult<OrderCall>> =>
  apiPost<OrderCall>(`${base(type, orderId)}/calls`, { callee_user_id: calleeUserId, offer_sdp: offerSdp }, {
    fallbackMessage: 'โทรไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });

/** สถานะสาย + SDP/candidate ของอีกฝั่ง (= heartbeat) */
export const getOrderCall = (callId: number, candidateAfter: number): Promise<ApiResult<OrderCall>> =>
  apiGet<OrderCall>(`/order-chat/calls/${callId}`, { candidate_after: candidateAfter });

/** เซิร์ฟเวอร์เชื่อมสายสำหรับคนที่อยู่ในสายนี้ (ฝั่งรับสาย) */
export const getCallIceServers = (callId: number): Promise<ApiResult<IceServers>> =>
  apiGet<IceServers>(`/order-chat/calls/${callId}/ice-servers`);

export const getIncomingOrderCall = (): Promise<ApiResult<OrderCall | null>> =>
  apiGet<OrderCall | null>('/order-chat/calls/incoming');

export const acceptOrderCall = (callId: number, answerSdp: string): Promise<ApiResult<OrderCall>> =>
  apiPost<OrderCall>(`/order-chat/calls/${callId}/accept`, { answer_sdp: answerSdp }, {
    fallbackMessage: 'รับสายไม่สำเร็จ',
  });

export const declineOrderCall = (callId: number): Promise<ApiResult<OrderCall>> =>
  apiPost<OrderCall>(`/order-chat/calls/${callId}/decline`);

export const hangupOrderCall = (callId: number, failed: boolean = false): Promise<ApiResult<OrderCall>> =>
  apiPost<OrderCall>(`/order-chat/calls/${callId}/hangup`, failed ? { reason: 'failed' } : {});

export const sendOrderCallCandidates = (
  callId: number,
  candidates: OrderCallCandidate['candidate'][]
): Promise<ApiResult<{ added: number }>> => apiPost(`/order-chat/calls/${callId}/candidates`, { candidates });

// =====================================================
// 📞 โทรสอบถามร้าน (ยังไม่มีออเดอร์ · โทรได้ตอนร้านเปิด — ShopCallController)
// =====================================================

export type ShopCallType = 'fresh-market' | 'store';

export const isShopCallType = (value: unknown): value is ShopCallType => value === 'fresh-market' || value === 'store';

export interface ShopCallStatus {
  /** false = ร้านนี้/ระบบไม่มีการโทรสอบถาม → ไม่ต้องแสดงปุ่ม */
  available: boolean;
  can_call: boolean;
  code: string | null;
  /** เหตุผลที่โทรไม่ได้ตอนนี้ (ร้านปิด + เวลาเปิดรอบหน้า / ยังไม่มีเครื่องรับสาย) */
  reason: string | null;
  shop: { type: ShopCallType; id: number; name: string } | null;
}

export interface ShopCallLog {
  id: number;
  caller_name: string;
  shop_name: string;
  status: OrderCallStatus;
  status_text: string;
  missed: boolean;
  blocked: boolean;
  called_at: string | null;
}

const shopCallBase = (type: ShopCallType, shopId: number): string => `/order-chat/shop-calls/${type}/${shopId}`;

export const getShopCallStatus = (type: ShopCallType, shopId: number): Promise<ApiResult<ShopCallStatus>> =>
  apiGet<ShopCallStatus>(shopCallBase(type, shopId));

export const getShopCallIceServers = (type: ShopCallType, shopId: number): Promise<ApiResult<IceServers>> =>
  apiGet<IceServers>(`${shopCallBase(type, shopId)}/ice-servers`);

export const startShopCall = (type: ShopCallType, shopId: number, offerSdp: string): Promise<ApiResult<OrderCall>> =>
  apiPost<OrderCall>(`${shopCallBase(type, shopId)}/calls`, { offer_sdp: offerSdp }, {
    fallbackMessage: 'โทรไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });

export const getRecentShopCalls = (): Promise<ApiResult<{ calls: ShopCallLog[] }>> =>
  apiGet<{ calls: ShopCallLog[] }>('/order-chat/shop-calls/recent');

export const blockShopCaller = (callId: number): Promise<ApiResult<null>> =>
  apiPost<null>(`/order-chat/shop-calls/calls/${callId}/block`, undefined, { fallbackMessage: 'บล็อกไม่สำเร็จ ลองใหม่อีกครั้งนะ' });
