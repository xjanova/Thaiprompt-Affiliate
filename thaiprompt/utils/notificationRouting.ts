/**
 * แปลง data ของ push notification → path ในแอปที่จะเปิด
 *
 * รองรับ payload จาก wave 1:
 *   - rider_job_offer {job_id}                → /rider-job-detail?id= (เปิดงานใบนั้นตรงๆ · payload ไม่มี job_id → /rider-jobs)
 *   - rider_job_update {job_id, event}        → /rider-job-detail?id= (event pickup_moved → &moved=1)
 *   - rider_account {event}                   → /rider
 *   - delivery_update {source_type, source_id} → ออเดอร์ร้านค้า / ตลาดไทยพร้อม
 *       (ตลาดไทยพร้อมส่งหาทั้งผู้ซื้อและร้านโดยไม่มี role → /taladsod/order/{id} ซึ่งพาร้านไปหน้าออเดอร์ร้านเองตาม viewer_role)
 *   - shop_order {role, order_id}             → ผู้ซื้อ /order/{id} · ร้าน /merchant/order/{id}
 *   - fresh_market_order {role, order_id}     → ผู้ขาย /merchant/taladsod/orders?focus= · ผู้ซื้อ /taladsod/order/{id}
 *       event seller_account (อนุมัติ/ระงับร้าน ไม่มี role) → /merchant/taladsod · role อื่น (admin) → ไม่พาไปหน้าผู้ซื้อ
 *   - fresh_market_shop_open {shop_id}        → หน้าร้าน /taladsod/shop/{id} (ร้านที่ติดตามเปิดแล้ว)
 *   - fresh_market_shop {event: auto_closed}  → /merchant/taladsod (ร้านถูกปิดอัตโนมัติ)
 *   - order_message {role?, order_id}         → แชทฝั่งผู้ซื้อ /order/{id}?tab=chat (role อื่นที่ไม่ใช่ buyer → ไม่พาไปหน้าผู้ซื้อ)
 *   - seller_order_message {order_id}         → แชทฝั่งร้าน /merchant/order/{id}?tab=chat (OrderChatNotifier)
 *       type แยกจาก order_message เพราะแอปรุ่นเก่าพา order_message ไปหน้าผู้ซื้อเสมอ (ร้านเปิดแล้ว 404)
 *       — แอปรุ่นเก่าไม่รู้จัก type นี้ จึงตกไปหน้าแจ้งเตือนแทน
 *   - ticket {url: /user/tickets/{id}}         → ตั๋วบนเว็บ (App\Models\Ticket) ไม่มีหน้าในแอป → เปิดเว็บ (websitePathForNotification)
 *   - meeting_invite {url: /meeting/{code}}    → ห้องประชุมบนเว็บ (websitePathForNotification)
 *   - leadership_task / leadership_announcement → งาน/ประกาศของผู้จัดการเขตบนเว็บ (websitePathForNotification)
 *   - ticket (ไม่มีลิงก์ตั๋วบนเว็บ)            → /support (App\Models\SupportTicket ของแอป คนละตารางกัน)
 *   - kyc_result {decision?}                  → /ekyc/result (ผลยืนยันตัวตนด้วย AI / เจ้าหน้าที่ตรวจเสร็จ — หน้าผลโหลดสถานะล่าสุดเอง)
 *   - service_booking_provider_* {booking_id} → ช่าง /provider/job/{id} (ยกเว้น provider_on_way = ถึงลูกค้า)
 *   - service_booking_* {booking_id}          → ลูกค้า /services/bookings/{id}
 *   - service_provider_approved / _rejected {provider_id} → /provider
 *   - seller_application                      → /merchant
 *   - seller_gp_free_ending {shop_type}       → ตลาดไทยพร้อม (fresh) /merchant/taladsod/earnings · ร้าน e-commerce (store) /merchant/products
 *       (ใกล้หมดเดือนฟรีค่า GP — url จาก server เป็นหน้าเว็บ จึงเลือกหน้าในแอปเอง · แพ็กเกจแบบจ่ายเงินไม่มีขายในแอป)
 *   - shop_order_case {role, source, order_id, case_id} → เรื่องที่แอดมินตรวจของออเดอร์นั้น /merchant/order-cases (เฉพาะร้าน · role admin ไม่มีหน้าในแอปนี้)
 *   - 💬📞 order_chat_message / order_call_missed {order_type, order_id} → ห้องแชท /order-chat/{type}/{id}
 *   - 💬📞 order_call {event: ringing, call_id, order_type, order_id}   → ห้องแชท + จอรับสาย ?call={id}
 *   - 📞 order_type = inquiry (ลูกค้าโทรสอบถามร้าน): กำลังเรียก → /shop-call/incoming?call={id} · ไม่ได้รับ → /merchant/calls
 *
 * ไรเดอร์รอบ 2 (2026-10-04) — ผู้รับบอกด้วย data.role (หรือ recipient / audience) = buyer | rider | seller
 *   push ส่งมอบของ (handover_*) และสถานะไรเดอร์ (delivery_update) ตัดสินตามลำดับ (FIXES §A5 / L2):
 *     1) role ของผู้รับ  — rider → หน้างาน · seller → หน้าออเดอร์ของร้าน · buyer → หน้ารับของ/หน้าออเดอร์
 *        admin / บทบาทอื่น → ไม่พาไปหน้าของผู้ซื้อ (ใช้ data.url ถ้าปลอดภัย)
 *     2) data.screen — rider-job-detail · merchant-order · order · order-handover
 *     3) เดาจากข้อมูลแบบเดิม (payload รุ่นเก่าไม่มี role / screen)
 *   - rider_job_offer {job_id, locked:true}   → /rider-job-detail?id= (ไรเดอร์ที่ผู้ซื้อล็อกเรียก ได้สิทธิ์รับก่อน — ปลายทางเดียวกับงานทั่วไป)
 *   - delivery_update + role=seller           → หน้าออเดอร์ของร้าน (/merchant/order/{id} · ตลาดไทยพร้อม /merchant/taladsod/orders?focus=)
 *       แก้บั๊ก: เดิมพาร้านไปหน้าผู้ซื้อ → "ไม่พบคำสั่งซื้อนี้" · payload ไม่มี role → หน้าผู้ซื้อ ซึ่งพาร้านต่อไปหน้าร้านเอง
 *         (ร้านค้า: GET /orders/{id} 404 แล้วเปิดฝั่งร้านได้ · ตลาดไทยพร้อม: viewer_role = seller)
 *   - handover_arrived / handover_auto_release_scheduled {source, order_id} → หน้ารับของ /handover/{source}/{id}
 *   - handover_completed / handover_resolved  → ผู้ซื้อ: หน้าออเดอร์ · ไรเดอร์: หน้างาน · ร้าน: หน้าออเดอร์ของร้าน
 *   - handover_disputed (แอดมิน)              → ไม่มีหน้าในแอป (ใช้ data.url ถ้าปลอดภัย)
 *   - pos_payment_request {token}             → /pos-pay?token= (ร้านขอให้จ่ายจากเครื่อง POS · token ผิดรูปแบบ = ไม่พาไป)
 *   - 🔊 rider_nearby {role, source, order_id, job_id} → ไรเดอร์ใกล้/ถึง: ร้าน → ออเดอร์ร้าน · ผู้ซื้อ → หน้าออเดอร์ · ไรเดอร์ → หน้างาน
 *   - 🔊 handover_nearby (ผู้ซื้อ)             → ไรเดอร์ถึงแล้ว งานส่งมอบด้วยรหัส → หน้ารับของ /handover/{source}/{id}
 * แจ้งเตือนเรื่องเงิน / ร้าน / เขต (2026-12-24) — server แนบแค่ลิงก์หน้าเว็บ แอปจึงเลือกหน้าในแอปเอง
 *   - deposit · transfer · refund · debt · order_refunded · seller_earning_paid → /wallet-history
 *   - order_payment_refunded {order_id}       → หน้าออเดอร์ของผู้ซื้อ
 *   - seller_review {source, order_id?}       → ออเดอร์ที่ถูกรีวิวของร้าน
 *   - withdrawal · wallet_security · wallet ที่ชี้หน้าบัญชีรับเงิน → /wallet-withdraw
 *   - rider_earning → /rider-earnings · rider_deposit → /rider · seller_store_status → /merchant · zone_claim → /zone-map · kyc → /ekyc/result
 *   - 🛍️ brand_errand {errand_id} และ push ขั้นตอนไรเดอร์ของผู้ซื้อที่มี errand_id → /taladsod/errand/{id}
 * นอกนั้นใช้ data.url เฉพาะ path ภายในที่อยู่ใน allowlist (PLAY-23) ไม่งั้นไปหน้าแจ้งเตือน
 */

import { isAllowedInternalRoute } from './linking';
import { parsePosToken, posPayPath } from './posQr';

type PushData = Record<string, unknown>;

const toId = (value: unknown): number | null => {
  const n = typeof value === 'number' ? value : Number(value);
  return Number.isInteger(n) && n > 0 ? n : null;
};

type OrderSource = 'shop' | 'fresh-market';

/** แหล่งของออเดอร์จาก payload (source ใหม่ หรือ source_type ชื่อคลาสแบบเดิม) */
const sourceOf = (data: PushData): OrderSource | null => {
  const s = typeof data.source === 'string' ? data.source : '';
  if (s === 'shop' || s === 'fresh-market') return s;
  if (s === 'fresh_market') return 'fresh-market';
  const t = typeof data.source_type === 'string' ? data.source_type : '';
  if (t === 'Order') return 'shop';
  if (t === 'FreshMarketOrder') return 'fresh-market';
  return null;
};

/** หน้าออเดอร์ตามบทบาทของผู้รับ */
const orderPathFor = (source: OrderSource | null, orderId: number | null, recipient: string): string | null => {
  if (recipient === 'seller') {
    if (source === 'fresh-market') return orderId ? `/merchant/taladsod/orders?focus=${orderId}` : '/merchant/taladsod/orders';
    return orderId ? `/merchant/order/${orderId}` : '/merchant/orders';
  }
  if (source === 'fresh-market') return orderId ? `/taladsod/order/${orderId}` : '/taladsod/orders';
  if (source === 'shop') return orderId ? `/order/${orderId}` : '/orders';
  return orderId ? `/order/${orderId}` : '/orders';
};

/** หน้างานของไรเดอร์ */
const riderJobPath = (jobId: number | null): string => (jobId ? `/rider-job-detail?id=${jobId}` : '/rider-jobs');

/** หน้ารับของของผู้ซื้อ (ไม่มีข้อมูลพอ = หน้าออเดอร์) */
const handoverPath = (source: OrderSource | null, orderId: number | null): string =>
  source && orderId ? `/handover/${source}/${orderId}` : orderPathFor(source, orderId, 'buyer') || '/orders';

/** push ขั้นตอนไรเดอร์/ส่งมอบของ — ตัดสินปลายทางด้วย role → screen → เดา */
const RIDER_FLOW_TYPES = new Set([
  'delivery_update',
  'handover_arrived',
  'handover_auto_release_scheduled',
  'handover_completed',
  'handover_resolved',
  'handover_disputed',
  // 🔊 เสียงน้องพร้อม (OrderVoiceAlertService): ไรเดอร์ใกล้/ถึงร้านหรือผู้ซื้อ
  'rider_nearby',
  'handover_nearby',
]);

/** ชนิดที่ผู้ซื้อควรไปหน้ารับของ (ไม่ใช่หน้าออเดอร์) — handover_nearby = ไรเดอร์ถึงแล้ว ต้องสแกน QR / บอกรหัส */
const BUYER_HANDOVER_TYPES = new Set(['handover_arrived', 'handover_auto_release_scheduled', 'handover_nearby']);

/**
 * 1) ตาม role ของผู้รับ
 * @returns path · null = บทบาทนี้ไม่มีหน้าในแอป (เช่น admin) · undefined = ไม่มี role ให้ตัดสิน
 */
const pathForRole = (
  type: string,
  recipient: string,
  source: OrderSource | null,
  orderId: number | null,
  jobId: number | null
): string | null | undefined => {
  switch (recipient) {
    case '':
      return undefined;
    case 'rider':
      return riderJobPath(jobId);
    case 'seller':
      return orderPathFor(source, orderId, 'seller');
    case 'buyer':
      return BUYER_HANDOVER_TYPES.has(type) ? handoverPath(source, orderId) : orderPathFor(source, orderId, 'buyer');
    default:
      // admin / บทบาทอื่น → ห้ามพาไปหน้าของผู้ซื้อ
      return null;
  }
};

/**
 * 2) ตาม data.screen ที่ server บอก
 * @returns path · undefined = ไม่มี/ไม่รู้จัก screen นี้
 */
const pathForScreen = (
  screen: string,
  source: OrderSource | null,
  orderId: number | null,
  jobId: number | null
): string | null | undefined => {
  switch (screen) {
    case 'rider-job-detail':
      return riderJobPath(jobId);
    case 'merchant-order':
      return orderPathFor(source, orderId, 'seller');
    case 'order':
      return orderPathFor(source, orderId, 'buyer');
    case 'order-handover':
      return handoverPath(source, orderId);
    default:
      return undefined;
  }
};

/** 3) เดาแบบเดิม (payload รุ่นเก่าที่ไม่มี role / screen) */
const legacyRiderFlowPath = (
  type: string,
  data: PushData,
  source: OrderSource | null,
  orderId: number | null,
  jobId: number | null
): string | null => {
  switch (type) {
    case 'delivery_update': {
      const sourceType = typeof data.source_type === 'string' ? data.source_type : '';
      if (sourceType === 'Order' && orderId) return `/order/${orderId}`;
      if (sourceType === 'FreshMarketOrder') return orderId ? `/taladsod/order/${orderId}` : '/taladsod/orders';
      if (source && orderId) return orderPathFor(source, orderId, 'buyer');
      return '/orders';
    }
    case 'handover_arrived':
    case 'handover_auto_release_scheduled':
      // ไรเดอร์ถึงหน้าบ้าน / วางของไว้ให้แล้ว (มีเวลาแจ้งปัญหา 24 ชม.) → หน้ารับของของผู้ซื้อ
      return source && orderId ? `/handover/${source}/${orderId}` : orderId ? `/order/${orderId}` : '/orders';
    case 'handover_completed':
    case 'handover_resolved':
      // มีแต่เลขงาน = ส่งถึงไรเดอร์
      if (jobId && !orderId) return riderJobPath(jobId);
      return orderPathFor(source, orderId, 'buyer');
    case 'handover_disputed':
    default:
      // แจ้งแอดมิน — ไม่มีหน้าตัดสินในแอป (ใช้ data.url ถ้าเป็น path ที่อนุญาต)
      return null;
  }
};

/**
 * ปลายทางของ push ขั้นตอนไรเดอร์/ส่งมอบ: role → screen → เดา
 * (export ไว้ทดสอบ)
 */
export const riderFlowPath = (type: string, data: PushData, recipient: string): string | null => {
  const source = sourceOf(data);
  // delivery_update รุ่นเก่าใช้ source_id เป็นเลขออเดอร์
  const orderId = toId(data.order_id ?? data.orderId ?? data.source_id);
  const jobId = toId(data.job_id ?? data.jobId);

  const byRole = pathForRole(type, recipient, source, orderId, jobId);
  if (byRole !== undefined) return byRole;

  const screen = typeof data.screen === 'string' ? data.screen : '';
  const byScreen = pathForScreen(screen, source, orderId, jobId);
  if (byScreen !== undefined) return byScreen;

  return legacyRiderFlowPath(type, data, source, orderId, jobId);
};

/**
 * ข้อมูลของรายการในกล่องแจ้งเตือน → รูปแบบเดียวกับ payload ของ push
 *
 * กล่องแจ้งเตือนเก็บ type แบบย่อ (order / wallet / rider / system ...) ส่วนชนิดจริงอยู่ใน data.source_type
 * (SendNotificationPush::mirrorToAppInbox) — ใช้ชนิดย่อตรงๆ จะพาร้านไปหน้าออเดอร์ของผู้ซื้อ เช่น "รายได้จากการขายเข้ากระเป๋าแล้ว"
 *
 * @example inboxNotificationData({ type: 'order', data: { source_notification_id: 5, source_type: 'seller_earning_paid' } }).type // 'seller_earning_paid'
 */
export const inboxNotificationData = (item: {
  type?: unknown;
  data?: unknown;
  actionUrl?: unknown;
}): PushData => {
  const data: PushData = { ...(item.data && typeof item.data === 'object' ? (item.data as PushData) : {}) };
  // source_type มีสองความหมาย: ชนิดแจ้งเตือน (แถวที่คัดลอกมาจากเว็บ) หรือชื่อคลาสออเดอร์ (payload ไรเดอร์รุ่นเก่า)
  const mirroredType = data.source_notification_id && typeof data.source_type === 'string' ? data.source_type : '';
  if (mirroredType) {
    // commission.type / kyc.type ฯลฯ เป็นข้อมูลของเรื่องนั้น ไม่ใช่ชนิดแจ้งเตือน → ยึดชนิดจริงเสมอ
    data.type = mirroredType;
  } else if (!data.type) {
    data.type = item.type;
  }
  if (!data.url && item.actionUrl) data.url = item.actionUrl;
  return data;
};

/** ลิงก์ตั๋วฝั่งสมาชิก: /user/tickets หรือ /user/tickets/{id} (มีโดเมนนำหน้าก็ได้) */
const WEB_TICKET_URL = /^(?:https?:\/\/[^/?#]+)?\/user\/tickets(?:\/(\d+))?\/?(?:[?#]|$)/i;

/** ลิงก์เชิญประชุม: /meeting/{code} (มีโดเมนนำหน้าก็ได้) */
const WEB_MEETING_URL = /^(?:https?:\/\/[^/?#]+)?\/meeting\/([a-z0-9]{6,16})\/?(?:[?#]|$)/i;

/**
 * แจ้งเตือนที่ปลายทางมีเฉพาะบนเว็บ → path สำหรับ openWebsite()
 *
 * ตั๋วช่วยเหลือ/เรื่องร้องเรียนเป็น App\Models\Ticket แต่หน้า /support ของแอปอ่าน App\Models\SupportTicket
 * พาไป /support แล้วสมาชิกจะไม่เจอเรื่องของตัวเอง · server แนบเลขตั๋วมาในลิงก์เท่านั้น (NotificationService::notifyTicketReply)
 * หยิบแค่เลขตั๋วมาประกอบ path ใหม่ ไม่เปิด URL จาก payload ตรงๆ (PLAY-23)
 *
 * @returns path บนเว็บ · null = ไม่ใช่เรื่องที่ต้องเปิดเว็บ (ใช้ routeForNotification ตามปกติ)
 *
 * @example websitePathForNotification({ type: 'ticket', url: 'https://main.thaiprompt.online/user/tickets/42' }) // '/user/tickets/42'
 */
export const websitePathForNotification = (data: PushData | null | undefined): string | null => {
  if (!data || typeof data !== 'object') return null;

  // งาน/ประกาศจาก CEO ถึงผู้จัดการเขต — หน้าอยู่บนเว็บที่เดียว
  if (data.type === 'leadership_task') return '/user/zone-office/tasks';
  if (data.type === 'leadership_announcement') return '/user/zone-office/announcements';

  // คำเชิญประชุม — หยิบแค่รหัสห้อง ไม่มีรหัส = ปฏิทินห้องประชุม
  if (data.type === 'meeting_invite') {
    const code = typeof data.url === 'string' ? WEB_MEETING_URL.exec(data.url.trim())?.[1] : undefined;
    return code ? `/meeting/${code}` : '/meeting/calendar';
  }

  if (data.type !== 'ticket' || typeof data.url !== 'string') return null;
  const match = WEB_TICKET_URL.exec(data.url.trim());
  if (!match) return null;
  const ticketId = toId(match[1]);
  return ticketId ? `/user/tickets/${ticketId}` : '/user/tickets';
};

/**
 * @returns path ภายในแอป (ผ่าน allowlist แล้ว)
 */
export const routeForNotification = (data: PushData | null | undefined): string => {
  if (!data || typeof data !== 'object') return '/notifications';

  // แจ้งเตือนงานแอดมิน (เช่น มีคำขอถอนเงิน/ยืนยันตัวตนรอตรวจ) ใช้ชนิดเดียวกับของสมาชิก — ห้ามพาไปหน้าของตัวแอดมินเอง
  if (typeof data.url === 'string' && /^(https?:\/\/[^/]+)?\/admin([/?#]|$)/i.test(data.url)) return '/notifications';

  const type = typeof data.type === 'string' ? data.type : '';
  const role = typeof data.role === 'string' ? data.role : '';
  const orderId = toId(data.order_id ?? data.orderId);
  const jobId = toId(data.job_id ?? data.jobId);
  /** ผู้รับ push นี้ (buyer | rider | seller | admin) — payload ใหม่อาจใช้ชื่อ key ต่างกัน */
  const recipient =
    role ||
    (typeof data.recipient === 'string' ? data.recipient : '') ||
    (typeof data.audience === 'string' ? data.audience : '');

  let path: string | null = null;

  // เรียกช่าง/บริการ (ServiceBookingNotificationService::pushTo — data.booking_id)
  //   service_booking_provider_* → ช่าง: หน้างาน · service_booking_* → ลูกค้า: หน้าการจอง
  if (type.startsWith('service_booking_')) {
    const bookingId = toId(data.booking_id ?? data.bookingId);
    // ยกเว้น provider_on_way = "ช่างกำลังเดินทาง" ที่ส่งถึงลูกค้า (ชื่อ event ขึ้นต้นด้วย provider_ เหมือนกัน)
    const forProvider = type.startsWith('service_booking_provider_') && type !== 'service_booking_provider_on_way';
    path = forProvider
      ? bookingId ? `/provider/job/${bookingId}` : '/provider'
      : bookingId ? `/services/bookings/${bookingId}` : '/services/bookings';
    return isAllowedInternalRoute(path) ? path : '/notifications';
  }

  // ฝากซื้อ: ผู้ซื้อต้องยืนยันราคาภายในไม่กี่นาที → เปิดใบฝากซื้อตรงๆ (ไรเดอร์ไปหน้างานตามเดิม)
  const errandId = toId(data.errand_id);
  if (type === 'brand_errand' || (errandId && recipient === 'buyer' && RIDER_FLOW_TYPES.has(type))) {
    return errandId ? `/taladsod/errand/${errandId}` : '/notifications';
  }

  if (RIDER_FLOW_TYPES.has(type)) {
    path = riderFlowPath(type, data, recipient);
    if (path && isAllowedInternalRoute(path)) return path;
    if (isAllowedInternalRoute(data.url)) return data.url as string;
    return '/notifications';
  }

  switch (type) {
    case 'rider_job_offer':
      // เปิดงานใบนั้นตรงๆ ให้กดรับได้ทันที — มีคนรับไปแล้ว หน้างานเสนองานที่ใกล้ที่สุดแทนเอง (NearestJobOffer)
      path = jobId ? `/rider-job-detail?id=${jobId}` : '/rider-jobs';
      break;
    case 'rider_job_update':
      // pickup_moved = ร้านเคลื่อนที่ย้ายจุดรับของ → หน้างานแสดงป้ายเตือนให้เห็นชัด
      path = jobId
        ? `/rider-job-detail?id=${jobId}${data.event === 'pickup_moved' ? '&moved=1' : ''}`
        : '/rider-job-detail';
      break;
    case 'rider_account':
    case 'rider':
    case 'job':
      path = '/rider';
      break;
    case 'shop_order':
      // ร้าน → หน้าจัดการออเดอร์ของร้านในแอป · ผู้ซื้อ → รายละเอียดคำสั่งซื้อ
      path =
        role === 'seller'
          ? orderId ? `/merchant/order/${orderId}` : '/merchant/orders'
          : orderId ? `/order/${orderId}` : '/orders';
      break;
    case 'fresh_market_order':
      if (data.event === 'seller_account') {
        // แอดมินอนุมัติ/ระงับร้าน → หน้าจัดการร้านตลาดไทยพร้อม
        path = '/merchant/taladsod';
      } else if (role === 'seller') {
        // ร้าน → หน้าออเดอร์ตลาดไทยพร้อมของร้าน (ไฮไลต์ออเดอร์นั้น)
        path = orderId ? `/merchant/taladsod/orders?focus=${orderId}` : '/merchant/taladsod/orders';
      } else if (role === 'buyer') {
        path = orderId ? `/taladsod/order/${orderId}` : '/taladsod/orders';
      } else if (role === '' && orderId) {
        // payload เก่าที่ไม่มี role → หน้าออเดอร์พาร้านไปหน้าออเดอร์ร้านเองตาม viewer_role
        path = `/taladsod/order/${orderId}`;
      } else {
        // admin / ไม่รู้บทบาท → ไม่พาไปหน้าของผู้ซื้อ (ใช้ data.url ถ้าปลอดภัย ไม่งั้นหน้าแจ้งเตือน)
        path = null;
      }
      break;
    case 'fresh_market_shop_open': {
      // ร้านที่ผู้ซื้อติดตามเพิ่งเปิด → หน้าร้าน
      const shopId = toId(data.shop_id ?? data.seller_id);
      path = shopId ? `/taladsod/shop/${shopId}` : '/taladsod';
      break;
    }
    case 'fresh_market_shop':
      // แจ้งเจ้าของร้าน (เช่น ร้านปิดอัตโนมัติ) → หน้าจัดการร้านตลาดไทยพร้อม
      path = '/merchant/taladsod';
      break;
    case 'order_message':
      // แชทถึงผู้ซื้อ (payload เก่าไม่มี role = ผู้ซื้อ) · role=seller เผื่อ payload ช่วงสั้นๆ ก่อนแยก type
      if (role === 'seller') {
        path = orderId ? `/merchant/order/${orderId}?tab=chat` : '/merchant/orders?status=unread_chat';
      } else if (role === 'buyer' || role === '') {
        path = orderId ? `/order/${orderId}?tab=chat` : '/orders';
      } else {
        path = null;
      }
      break;
    case 'seller_order_message':
      // ลูกค้าทักร้าน → แท็บแชทของหน้าออเดอร์ร้าน (ไม่มีเลขออเดอร์ → แท็บข้อความใหม่)
      path = orderId ? `/merchant/order/${orderId}?tab=chat` : '/merchant/orders?status=unread_chat';
      break;
    case 'order':
      path = orderId ? `/order/${orderId}` : '/orders';
      break;
    case 'ticket':
      // ตั๋วบนเว็บไม่มีหน้าในแอป (openNotificationTarget เปิดเว็บให้) · ที่เหลือ = ตั๋วของแอป (SupportTicket)
      path = websitePathForNotification(data) ? '/notifications' : '/support';
      break;
    case 'pos_payment_request': {
      const token = parsePosToken(data.token);
      path = token ? posPayPath(token) : null;
      break;
    }
    case 'service_provider_approved':
    case 'service_provider_rejected':
      // ผลสมัครเป็นช่าง (data.provider_id) → หน้าหลักช่าง (โหลดสถานะล่าสุดเอง)
      path = '/provider';
      break;
    case 'live_started': {
      // ร้านที่ติดตามเริ่มไลฟ์ (NotifyLiveFollowers — data.live_session_id) → หน้าดูไลฟ์ในแอป
      const liveId = toId(data.live_session_id);
      path = liveId ? `/live/${liveId}` : '/live';
      break;
    }
    case 'deposit':
    case 'transfer':
    case 'refund':
    case 'debt':
    case 'order_refunded':
    case 'seller_earning_paid':
      // เงินเข้า/ออกกระเป๋า (รายได้ร้านก็เข้ากระเป๋าใบเดียวกัน) → ประวัติกระเป๋าเงิน
      path = '/wallet-history';
      break;
    case 'order_payment_refunded':
      // จ่ายเข้าบิลที่ปิดแล้ว ระบบคืนเข้ากระเป๋า → ออเดอร์ใบนั้น
      path = orderId ? `/order/${orderId}` : '/wallet-history';
      break;
    case 'withdrawal':
    case 'wallet_security':
      // สถานะคำขอถอนเงิน / เพิ่มบัญชีรับเงิน-ตั้ง PIN → หน้าถอนเงิน (มีคำขอล่าสุด + บัญชีรับเงิน)
      path = '/wallet-withdraw';
      break;
    case 'wallet':
      // ผลตรวจบัญชีรับเงิน → หน้าถอนเงิน (ส่งรูปสมุดบัญชีใหม่ได้) · เรื่องอื่น → ประวัติกระเป๋าเงิน
      path =
        typeof data.url === 'string' && data.url.includes('/wallet/payment-methods')
          ? '/wallet-withdraw'
          : '/wallet-history';
      break;
    case 'rider_earning':
      path = '/rider-earnings';
      break;
    case 'rider_deposit':
      path = '/rider';
      break;
    case 'seller_review':
      // ลูกค้าให้ดาว → ออเดอร์ที่ถูกรีวิว (รีวิวที่ไม่ผูกออเดอร์ → หน้าร้าน)
      if (!orderId) path = '/merchant';
      else path = data.source === 'fresh-market' ? `/merchant/taladsod/orders?focus=${orderId}` : `/merchant/order/${orderId}`;
      break;
    case 'seller_store_status':
      path = '/merchant';
      break;
    case 'zone_claim':
      path = '/zone-map';
      break;
    case 'mlm_commission_reversed':
      // คอมมิชชันถูกเรียกคืนเพราะออเดอร์ถูกคืนเงิน → ประวัติกระเป๋าเงิน (เว็บส่ง url=/user/wallet ซึ่งไม่ใช่หน้าในแอป)
      path = '/wallet-history';
      break;
    case 'seller_earning_reversed':
      // รายได้ร้านถูกยกเลิก/หักคืน → หน้าร้านของฉัน (เว็บส่ง url=/seller/dashboard)
      path = '/merchant';
      break;
    case 'shop_order_case':
      // ร้านต้องแจ้งเหตุผล / แอดมินพิจารณาแล้ว → เปิดตรงเรื่องนั้น · admin ใช้แอปคนละตัว
      if (recipient === 'seller' || recipient === '') {
        const caseSource = sourceOf(data);
        const caseId = toId(data.case_id);
        path =
          caseSource && orderId
            ? `/merchant/order-cases?source=${caseSource}&order_id=${orderId}${caseId ? `&case=${caseId}` : ''}`
            : '/merchant/order-cases';
      }
      break;
    case 'seller_application':
      // ผลคำขอเปิดร้าน → หน้าร้านของฉัน (หน้านี้พาไปสมัคร/ดูสถานะเอง)
      path = '/merchant';
      break;
    case 'seller_gp_free_ending':
      // ใกล้หมดช่วงฟรีค่า GP (NotifyGpFreeEnding) — ไม่บอกชนิดร้าน: มีแต่ seller_id = ร้านตลาดไทยพร้อม
      path =
        data.shop_type === 'fresh' || (data.shop_type !== 'store' && toId(data.seller_id) !== null && toId(data.store_id) === null)
          ? '/merchant/taladsod/earnings'
          : '/merchant/products';
      break;
    case 'gift_received': {
      // 🎁 ได้รับทิป/ของขวัญ (GiftService::afterSent — data.screen) · 🏅 ของแต่ง → ตู้ของแต่ง (เลือกสวม)
      const giftScreen = typeof data.screen === 'string' ? data.screen : '';
      path = giftScreen === 'gift-wardrobe' ? '/gift-wardrobe' : giftScreen === 'rider-earnings' ? '/rider-earnings' : '/wallet-history';
      break;
    }
    case 'order_chat_message':
    case 'order_call_missed':
    case 'order_call': {
      // 📞 ลูกค้าโทรสอบถามร้าน (ไม่มีออเดอร์/ห้องแชท): กำลังเรียก → จอรับสาย · ไม่ได้รับ/จบแล้ว → รายการสาย
      if (data.order_type === 'inquiry') {
        const inquiryCallId = toId(data.call_id);
        path = type === 'order_call' && data.event === 'ringing' && inquiryCallId ? `/shop-call/incoming?call=${inquiryCallId}` : '/merchant/calls';
        break;
      }
      // แชท/โทรระหว่างออเดอร์ (OrderChatNotifier) — ห้องเดียวสำหรับทุกบทบาท server ตัดสินสิทธิ์เอง
      const chatType = data.order_type === 'shop' || data.order_type === 'fresh-market' || data.order_type === 'service' ? data.order_type : null;
      const callId = toId(data.call_id);
      if (chatType && orderId) {
        path = `/order-chat/${chatType}/${orderId}`;
        if (type === 'order_call' && callId) path += `?call=${callId}`;
      } else {
        path = null;
      }
      break;
    }
    case 'kyc':
    case 'kyc_result':
      // ผลยืนยันตัวตน (อนุมัติ/ไม่ผ่าน/ให้ถ่ายใหม่) — หน้าผลดึง GET /ekyc/status เอง ไม่เชื่อค่าจาก payload
      path = '/ekyc/result';
      break;
    case 'zone_chat': {
      // 🗺️ ข้อความแชทผู้จัดการเขต (ZoneMapService::notifyNewMessage) → ห้องแชทกับผู้ส่งในแอป (ไม่มีผู้ส่ง = รายการแชท)
      const senderId = toId(data.sender_id);
      path = senderId ? `/zone-map/chat/${senderId}` : '/zone-map/chat';
      break;
    }
    default:
      path = null;
  }

  if (path && isAllowedInternalRoute(path)) return path;

  // payload ทั่วไปจาก NotificationService: data.url (action_url) — รับเฉพาะ path ภายในที่ปลอดภัย
  if (isAllowedInternalRoute(data.url)) return data.url as string;

  return '/notifications';
};
