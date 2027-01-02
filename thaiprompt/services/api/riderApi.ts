/**
 * Rider API — /api/v1/rider/* (RiderApiController, contract B-rider-api + A-rider-core)
 *
 * - key ทุกตัวเป็น snake_case, ตัวเลขเป็น JSON number (60.0 มาเป็น 60 → ใช้ Number() ได้เลย)
 * - error: ApiFailure.code = JOB_TAKEN | HAS_ACTIVE_JOB | NOT_ELIGIBLE (data.block_code) | ...
 *   ข้อความไทยอยู่ใน result.message แล้ว — แสดงได้ทันที
 * - ค่าส่ง/รายได้: ใช้ตัวเลขจาก server (total_fee, rider_earnings, platform_fee, cod_amount) ห้ามคำนวณเองในแอป
 * - ไรเดอร์รอบ 2 (2026-10-04): งานใหม่ต้องส่งมอบด้วยการสแกน QR ใส่กัน (job.handover.required)
 *   + ทางสำรองรูป 2 รอบ → สถานะ awaiting_release (รอปลดเงิน) · โบนัสจากร้าน (earnings_breakdown.shop_bonus)
 *   key ใหม่ทุกตัวเป็น optional — server รุ่นเก่าไม่ส่งมา แอปต้องทำงานแบบเดิมได้
 */

import {
  apiDelete,
  apiGet,
  apiPost,
  apiPut,
  apiUpload,
  fileFromUri,
  type ApiResult,
  type Pagination,
} from './client';
import { normalizeRiderHandoverData, withHandoverClock, type RiderHandoverData } from './handoverApi';

// =====================================================
// Types
// =====================================================

export type RiderAccountStatus = 'pending' | 'approved' | 'rejected' | 'suspended' | 'inactive';
export type RiderAvailability = 'online' | 'offline' | 'busy';
export type RiderVehicleType = 'motorcycle' | 'car' | 'bicycle' | 'walk';
export type RiderDocumentType =
  | 'id_card'
  | 'driver_license'
  | 'vehicle_front'
  | 'vehicle_rear'
  | 'vehicle_registration'
  | 'vehicle_tax'
  | 'vehicle_insurance'
  | 'profile';

export type RiderJobStatus =
  | 'pending'
  | 'accepted'
  | 'picking_up'
  | 'picked_up'
  | 'delivering'
  | 'delivered'
  | 'completed'
  | 'cancelled'
  | 'failed'
  /** ส่งของแล้วด้วยทางสำรอง (รูปรอบ 2) — รอปลดเงินอัตโนมัติ 24 ชม. ไม่นับเป็นงานค้าง (รับงานใหม่ได้) */
  | 'awaiting_release';

/**
 * ปุ่มที่แอปแสดงได้ (ใช้ job.allowed_actions ตัดสินใจเสมอ)
 * งานที่ต้องส่งมอบด้วย QR: server ตัด deliver ออก แล้วเพิ่ม handover_scan / arrival_photo / waited_photo
 */
export type RiderJobAction =
  | 'accept'
  | 'release'
  | 'picking_up'
  | 'picked_up'
  | 'delivering'
  | 'deliver'
  | 'fail'
  | 'handover_scan'
  | 'arrival_photo'
  | 'waited_photo'
  /** สแกน QR/กรอกรหัสของร้านเพื่อรับของ (2026-12-17) — server ตัด picked_up ออกเมื่อบังคับสแกน */
  | 'pickup_scan';

export type RiderBlockCode =
  | 'SUSPENDED'
  | 'PENDING_REVIEW'
  | 'REJECTED'
  | 'NOT_APPROVED'
  | 'USER_BLOCKED'
  | 'DEPOSIT_REQUIRED'
  | 'CONSENT_REQUIRED'
  | 'HAS_ACTIVE_JOB'
  | 'OFFLINE'
  | 'LOCATION_STALE'
  | 'TOO_FAR'
  | 'DOCUMENTS_REVIEW_PENDING'
  | 'VEHICLE_DOCUMENTS_REQUIRED'
  | 'VEHICLE_MISMATCH_BLOCKED';

export interface RiderBlockReason {
  code: RiderBlockCode | string;
  message: string;
}

export interface RiderStatus {
  id: number;
  status: RiderAccountStatus;
  status_text: string;
  availability: RiderAvailability;
  availability_text: string;
  rejection_reason: string | null;
  suspension_reason: string | null;
  /** ปิดรับงานถึงเวลานี้ เพราะใช้รถไม่ตรงกับที่ลงทะเบียน (null = ไม่ถูกปิด) — server รุ่นเก่าไม่ส่งมา */
  work_blocked_until?: string | null;
  can_reapply: boolean;
  full_name: string;
  phone: string;
  id_card_number_masked: string | null;
  birth_date: string | null;
  address: string | null;
  province: string | null;
  district: string | null;
  vehicle_type: RiderVehicleType;
  vehicle_symbol?: string | null;
  vehicle_type_text: string;
  vehicle_plate: string | null;
  vehicle_brand: string | null;
  vehicle_color: string | null;
  /** ข้อมูลเครื่องยนต์ (2026-12-28) — server รุ่นเก่าไม่ส่งมา */
  vehicle_engine_type?: string | null;
  vehicle_engine_cc?: number | null;
  vehicle_motor_kw?: number | null;
  vehicle_fuel_type?: string | null;
  vehicle_engine_text?: string | null;
  vehicle_specs_complete?: boolean;
  /** คำขอเปลี่ยนรถที่รออนุมัติ หรือเพิ่งไม่ผ่าน (null = ไม่มี) */
  vehicle_request?: RiderVehicleRequest | null;
  /** ให้ลูกค้าเห็นบนแผนที่ "ไรเดอร์ใกล้ฉัน" (ตำแหน่งโดยประมาณ) — server รุ่นเก่าไม่ส่งมา */
  show_on_nearby?: boolean;
  /** หัวใจที่ได้จากลูกค้าทั้งหมด — server รุ่นเก่าไม่ส่งมา */
  hearts_count?: number;
  /** ความชอบงาน (ว่าง = รับทุกงาน) — ต้องส่งกลับครบทุกครั้งที่ PUT /rider/profile ไม่งั้นค่าจะถูกล้าง (server รุ่นเก่าไม่ส่งมา) */
  preferred_job_types?: RiderJobType[];
  preferred_radius_km?: number | null;
  preferred_min_fee?: number | null;
  rider_type: string | null;
  rating: number;
  rating_count: number;
  total_jobs: number;
  completed_jobs: number;
  cancelled_jobs: number;
  completion_rate: number;
  total_earnings: number;
  wallet_balance: number;
  cod_credit_available: number;
  documents: Record<RiderDocumentType, boolean>;
  documents_required: RiderDocumentType[];
  documents_missing: RiderDocumentType[];
  documents_complete: boolean;
  documents_pending_review: boolean;
  document_urls: Partial<Record<RiderDocumentType, string | null>>;
  permissions: {
    gps: boolean;
    camera: boolean;
    microphone?: boolean;
    notification: boolean;
    location_consent: boolean;
  };
  location_consent_at: string | null;
  last_location: { latitude: number; longitude: number; updated_at: string; is_fresh: boolean } | null;
  can_go_online: boolean;
  online_block_reason: RiderBlockReason | null;
  /** สิ่งที่ผู้สมัครต้องทำเองก่อนทีมงานอนุมัติได้ (เฉพาะสถานะ pending) — server รุ่นเก่าไม่ส่งมา */
  approval_blockers?: ('KYC_REQUIRED' | 'PDPA_REQUIRED')[];
  can_accept_jobs: boolean;
  block_reason: RiderBlockReason | null;
  active_job_id: number | null;
  deposit: RiderDeposit;
  kyc: { status: string | null; verified: boolean; required_for_withdrawal: boolean };
  approved_at: string | null;
  created_at: string;
}

/**
 * 🛡️ เงินประกันไรเดอร์ (2026-12-17) — server รุ่นเก่าส่งแค่ required/status/amount → ช่องอื่นเป็น optional
 * ไรเดอร์เลือกยอดหักต่อบิลเอง ระบบหักทุกบิลจนครบ · complete = ครบแล้ว (แสดงสีเขียว)
 * order_cap = รับงานบิลรวมได้ไม่เกินเท่านี้ (null = ไม่จำกัด) · บิลต่ำกว่า free_order_limit รับได้ทุกงาน
 */
export interface RiderDeposit {
  required: boolean;
  status: string | null;
  status_text?: string;
  amount: number;
  target?: number;
  collected?: number;
  remaining?: number;
  complete?: boolean;
  per_bill?: number | null;
  needs_plan?: boolean;
  installment?: { enabled: boolean; min_per_bill: number; max_per_bill: number };
  order_cap?: number | null;
  order_multiplier?: number;
  free_order_limit?: number;
}

export interface RiderStatusResponse {
  is_rider: boolean;
  rider: RiderStatus | null;
  /** 📦 งานส่งของด่วนของร้านค้า — server รุ่นเก่าไม่ส่ง = ไม่แสดงการ์ด */
  courier?: RiderCourier | null;
}

export interface RiderCourier {
  joined: boolean;
  open: boolean;
  can_join: boolean;
  /** เปิดไม่ได้เพราะอะไร (ภาษาไทย) */
  reason: string | null;
  title: string;
  text: string;
}

/** ตัวเลือกข้อมูลรถ (GET /rider/vehicle-options) — แหล่งเดียวกับเว็บ */
export interface RiderVehicleModel {
  name: string;
  engine_type: string;
  engine_cc: number;
  fuel_type: string;
}

export interface RiderVehicleTypeOptions {
  label: string;
  motor: boolean;
  engines: Array<{ value: string; label: string; fuels: Array<{ value: string; label: string }> }>;
  cc_range: [number, number] | null;
  kw_range: [number, number] | null;
  cc_choices: number[];
  models: RiderVehicleModel[];
}

export interface RiderVehicleOptions {
  types: Record<RiderVehicleType, RiderVehicleTypeOptions>;
  colors: string[];
}

/** ข้อมูลรถที่ส่งไปกับใบสมัคร/โปรไฟล์ · vehicle_specs = 1 → server บังคับข้อมูลเครื่องยนต์ให้ครบ */
export interface RiderVehicleSpecBody {
  vehicle_type: RiderVehicleType;
  /** บังคับเมื่อ motorcycle / car */
  vehicle_plate?: string;
  vehicle_brand?: string;
  vehicle_color?: string;
  vehicle_specs?: 1;
  vehicle_engine_type?: string;
  vehicle_engine_cc?: number;
  vehicle_motor_kw?: number;
  vehicle_fuel_type?: string;
}

/** คำขอเปลี่ยนรถ — แอดมินอนุมัติแล้วข้อมูลรถจึงเปลี่ยน ระหว่างรอใช้คันเดิมรับงานได้ */
export type RequestedVehicle = Pick<
  RiderStatus,
  | 'vehicle_type'
  | 'vehicle_plate'
  | 'vehicle_brand'
  | 'vehicle_color'
  | 'vehicle_engine_type'
  | 'vehicle_engine_cc'
  | 'vehicle_motor_kw'
  | 'vehicle_fuel_type'
>;

export interface RiderVehicleRequest {
  id: number;
  status: 'pending' | 'rejected';
  status_text: string;
  /** ข้อมูลรถที่ขอเปลี่ยน — ฟอร์มตั้งค่าแสดงค่านี้ระหว่างรออนุมัติ */
  requested?: RequestedVehicle | null;
  requested_text: string;
  comparison: Array<{ field: string; label: string; from: string | null; to: string | null; changed: boolean }>;
  documents_required: RiderDocumentType[];
  documents_missing: RiderDocumentType[];
  documents_missing_text: string | null;
  reject_reason: string | null;
  submitted_at: string | null;
}

/** ระยะจริงจาก GPS และต้นทุนเที่ยว — paid = false: แสดงให้เห็นเท่านั้น ยังไม่จ่ายจริง */
export interface RiderTripCost {
  paid: boolean;
  notice: string;
  quality: string;
  on_route: boolean;
  verdict_text: string;
  gps_km: number;
  planned_km: number;
  approach_km: number;
  duration_minutes: number;
  traffic_minutes: number;
  fuel_cost: number;
  distance_extra: number;
  fuel_extra: number;
  traffic_extra: number;
  extra_total: number;
  quoted_earnings: number;
  suggested_earnings: number;
  vehicle_text: string | null;
}

export interface RiderRegisterBody extends RiderVehicleSpecBody {
  full_name: string;
  /** 0 + 8-9 หลัก (มีขีดได้) */
  phone: string;
  /** 13 หลัก checksum ถูกต้อง (มีขีดได้) */
  id_card_number: string;
  /** YYYY-MM-DD อายุ 18+ */
  birth_date: string;
  /** อย่างน้อย 10 ตัวอักษร */
  address: string;
  province?: string;
  district?: string;
  /** ติ๊กยินยอม PDPA แล้ว (2026-12-19) — server บันทึก riders.pdpa_consent_at · ส่ง false = 422 */
  pdpa_consent?: boolean;
}

export interface RiderRegisterResponse {
  outcome: 'created' | 'reapplied' | 'updated';
  rider: RiderStatus;
}

export interface RiderDocumentUploadResponse {
  type: RiderDocumentType;
  uploaded: boolean;
  url: string | null;
  documents: Record<RiderDocumentType, boolean>;
  documents_missing: RiderDocumentType[];
  documents_complete: boolean;
  documents_pending_review: boolean;
  /** อัปเอกสารรถระหว่างมีคำขอเปลี่ยนรถ → รูปเข้าคำขอ (server รุ่นเก่าไม่ส่ง) */
  vehicle_request?: RiderVehicleRequest | null;
}

export interface RiderDocumentsResponse {
  documents: Array<{ type: RiderDocumentType; label: string; uploaded: boolean; required: boolean; url: string | null; expires_at?: string | null }>;
  required: RiderDocumentType[];
  missing: RiderDocumentType[];
  complete: boolean;
  pending_review: boolean;
}

export interface RiderPermissionsBody {
  gps?: boolean;
  gps_background?: boolean;
  camera?: boolean;
  microphone?: boolean;
  notification?: boolean;
  /** ต้องเป็น true ครั้งหนึ่งก่อนรับงานแรก */
  location_consent?: boolean;
}

export interface RiderPermissionsResponse {
  permissions: RiderStatus['permissions'];
  location_consent_at: string | null;
  can_accept_jobs: boolean;
  block_reason: RiderBlockReason | null;
}

export interface RiderProfileBody extends RiderVehicleSpecBody {
  phone: string;
  /** null = ไม่กำหนด (ล้างค่าเดิม) */
  preferred_radius_km?: number | null;
  preferred_min_fee?: number | null;
  preferred_job_types?: RiderJobType[];
  /** ส่งเฉพาะเมื่อ server ส่งค่านี้มาใน GET /rider/status (server รุ่นเก่าไม่รู้จัก) */
  show_on_nearby?: boolean;
}

/** ประเภทงานที่ไรเดอร์เลือกรับได้ (ตรงกับ RiderAccountService::JOB_TYPE_OPTIONS) */
export type RiderJobType = 'delivery' | 'fresh_market' | 'shop_delivery' | 'food' | 'document' | 'brand_errand';

export interface RiderAvailabilityResponse {
  availability: RiderAvailability;
  availability_text: string;
  can_accept_jobs: boolean;
  block_reason: RiderBlockReason | null;
  active_job_id: number | null;
}

export interface RiderLocationBody {
  latitude: number;
  longitude: number;
  accuracy?: number | null;
  speed?: number | null;
  heading?: number | null;
  altitude?: number | null;
  /** 0-100, 0-1 หรือ -1 */
  battery_level?: number | null;
  is_charging?: boolean;
  activity_type?: string;
  job_id?: number | null;
  device_model?: string;
  os_version?: string;
}

export interface RiderLocationResponse {
  has_active_job: boolean;
  job_id: number | null;
  is_tracking: boolean;
  gps_resumed: boolean;
  /** true = server ไม่ใช้ตำแหน่งที่ส่งไป (server รุ่นเก่าไม่ส่งคีย์นี้ = ใช้ตามปกติ) */
  location_ignored?: boolean;
  /** low_accuracy = คลาดเกิน 1 กม. */
  ignored_reason?: string | null;
  availability: RiderAvailability;
  server_time: string;
}

export interface RiderJobPoint {
  name: string | null;
  address: string | null;
  area?: string | null;
  latitude: number;
  longitude: number;
  phone: string | null;
  notes?: string | null;
  /** true = พิกัดโดยประมาณ (ยังไม่รับงาน) */
  is_approximate?: boolean;
}

export interface RiderJobSummary {
  id: number;
  job_number: string;
  job_type: string;
  job_type_text: string;
  title: string;
  items_summary: string | null;
  status: RiderJobStatus;
  status_text: string;
  is_mine: boolean;
  dispatch_type: 'broadcast' | 'cascade' | 'manual_needed' | string;
  pickup: RiderJobPoint;
  dropoff: RiderJobPoint;
  distance_km: number;
  distance_to_pickup_km: number | null;
  estimated_duration_minutes: number;
  base_fee: number;
  distance_fee: number;
  extra_fee: number;
  total_fee: number;
  platform_fee: number;
  rider_earnings: number;
  cod_amount: number;
  is_cod: boolean;
  allowed_actions: RiderJobAction[];
  created_at: string | null;
  accepted_at: string | null;
  completed_at: string | null;

  // ---------- ไรเดอร์รอบ 2 (optional ทั้งหมด — server รุ่นเก่าไม่ส่งมา) ----------
  /** สรุปการส่งมอบ (null = งานแบบเดิม ส่งด้วยปุ่ม "ส่งสำเร็จ") */
  handover?: RiderJobHandoverSummary | null;
  /** ที่มาของรายได้: ค่าส่งส่วนของไรเดอร์ + โบนัสจากร้าน = rider_total (แสดงตามนี้ ห้ามบวกเอง) */
  earnings_breakdown?: RiderEarningsBreakdown | null;
  /** ระยะคิดจาก: valhalla/google = ตามถนนจริง · haversine = เส้นตรงโดยประมาณ */
  distance_source?: RiderDistanceSource | string | null;
  /** เส้นทางจุดรับ → จุดส่ง (encoded polyline ความละเอียด 6 ตำแหน่ง) */
  route_polyline?: string | null;
  /** ลูกค้าประจำล็อกเรียกไรเดอร์คนนี้โดยตรง (ได้ข้อเสนอก่อนคนอื่นช่วงสั้นๆ) */
  locked_by_buyer?: boolean;
  /** ร้านเลือกไรเดอร์คนนี้ให้รับก่อน (2026-12-19 · server รุ่นเก่าไม่ส่งมา) — ไม่ใช่ลูกค้าเรียก */
  locked_by_store?: boolean;
  // ---------- ขนาดของ + โบนัสร้าน (2026-12-16 · optional — server รุ่นเก่าไม่ส่งมา) ----------
  /** ขนาดของที่ร้านเลือก: small = ชิ้นเล็ก · medium = ขนาดกลาง · large = ชิ้นใหญ่/หนัก */
  package_size?: RiderPackageSize | string | null;
  /** ชื่อขนาดภาษาไทยจาก server (แสดงตามนี้) */
  package_size_text?: string | null;
  /** ร้านกดเพิ่มโบนัสระหว่างรอไรเดอร์ (โชว์ป้าย "ร้านเพิ่มโบนัส") */
  bonus_raised?: boolean;
  /** ของที่ต้องส่ง + น้ำหนัก (2026-12-20 · optional — server รุ่นเก่าไม่ส่งมา) — ไรเดอร์เห็นก่อนกดรับ */
  cargo?: RiderJobCargo | null;
  /** ข้อมูลผู้ซื้อ (เฉพาะไรเดอร์ที่ได้รับข้อเสนอ/รับงานแล้ว) */
  buyer?: RiderJobBuyer | null;
  /** ค่าวิ่งครึ่งหนึ่งที่เข้ากระเป๋าแล้วของงานที่ส่งไม่สำเร็จ (0 = ไม่ได้ · server รุ่นเก่าไม่ส่งมา) */
  failed_half_fee?: number;
}

export type RiderDistanceSource = 'valhalla' | 'google' | 'haversine';

/** ของ 1 บรรทัดในงานไรเดอร์ (2026-12-20) */
export interface RiderJobCargoItem {
  name: string;
  quantity: number;
  unit: string | null;
  /** https:// หรือ /storage/... (แสดงผ่าน fmImageUrl) */
  image_url: string | null;
  /** น้ำหนักรวมของบรรทัดนี้ (กก.) · null = ร้านไม่ได้กรอกน้ำหนักสินค้า */
  weight_kg: number | null;
}

/** ของที่ต้องส่ง + น้ำหนัก + ค่าของหนัก (RiderCargoService::riderPayload) — ตัวเลขทั้งหมดมาจาก server */
export interface RiderJobCargo {
  items: RiderJobCargoItem[];
  /** จำนวนบรรทัดทั้งหมด (items เก็บไม่เกิน 20) */
  item_count: number;
  /** น้ำหนักรวม (กก.) · null = ไม่ทราบ */
  weight_kg: number | null;
  /** น้ำหนักเชื่อได้ (สินค้าทุกชิ้นมีน้ำหนัก หรือร้านกรอกเอง) */
  weight_known: boolean;
  is_heavy: boolean;
  /** เกินที่มอเตอร์ไซค์รับได้ */
  is_overweight: boolean;
  /** ค่าของหนักที่ร้านจ่าย (รวมอยู่ในโบนัสร้านแล้ว — ห้ามบวกซ้ำ) */
  heavy_surcharge: number;
  max_kg: number | null;
  heavy_text: string | null;
}

/** ขนาดของที่ร้านเลือกตอนเรียกไรเดอร์ (2026-12-16) */
export type RiderPackageSize = 'small' | 'medium' | 'large';

export interface RiderJobHandoverSummary {
  required: boolean;
  status: string | null;
  method: string | null;
  wait_until: string | null;
  auto_release_at: string | null;
  rider_confirmed: boolean;
  buyer_confirmed: boolean;
}

export interface RiderEarningsBreakdown {
  delivery_fee: number;
  rider_earnings: number;
  shop_bonus: number;
  /** ค่าหิ้วสุทธิของงานฝากซื้อ (รวมใน rider_total แล้ว) · server รุ่นเก่าไม่ส่ง */
  carry_fee?: number;
  rider_total: number;
}

export interface RiderJobBuyer {
  display_name: string;
  photo_url: string | null;
  /** หัวใจที่ผู้ซื้อคนนี้ให้ไรเดอร์คนนี้ */
  hearts_given: number;
  /** ผู้ซื้อยืนยันตัวตนแล้ว (ป้ายทอง) — ค่าดิบจาก server ใช้ isVerifiedFlag() ก่อนแสดง */
  verified?: boolean | number | string | null;
  /** ตรา "ผ่านการอบรม" ของผู้ซื้อ (ห้องเรียน) ค่าดิบ — แปลงด้วย parseTrainingBadge ก่อนแสดง */
  training_badge?: unknown;
}

/** งานฝากซื้อจากสาขาแบรนด์ (2026-12-22): ไรเดอร์แจ้งราคา → ลูกค้ายืนยัน → ซื้อ → ถ่ายใบเสร็จ → ส่ง */
export interface RiderErrand {
  status: string;
  status_text: string;
  items: { name: string; qty: number; note?: string | null }[];
  buyer_note: string | null;
  budget: number;
  /** ราคาหน้าร้าน ไม่รวมค่าหิ้ว */
  item_price: number | null;
  /** ค่าหิ้วที่ไรเดอร์ตั้ง = ยอดที่ลูกค้าจ่าย · server รุ่นเก่าไม่ส่ง */
  service_fee?: number;
  /** ค่าหิ้วที่เข้ากระเป๋าไรเดอร์จริง (หลังหักส่วนของระบบ) */
  service_fee_net?: number;
  /** ไรเดอร์ได้กี่ % ของค่าหิ้ว (อัตราเดียวกับค่าส่ง) */
  service_fee_share_percent?: number;
  tip: number;
  can_set_price: boolean;
  can_report_unavailable: boolean;
  can_pick_up: boolean;
}

export interface RiderJobDetail extends RiderJobSummary {
  description: string | null;
  /** เฉพาะงานของฉันที่ส่งเสร็จและคำนวณแล้ว · server รุ่นเก่าไม่ส่ง */
  trip_cost?: RiderTripCost | null;
  /** มีเฉพาะงานฝากซื้อ · server รุ่นเก่าไม่ส่ง */
  errand?: RiderErrand | null;
  /**
   * สแกนรับของที่ร้าน (2026-12-17) — required = ต้องสแกน QR ของร้าน (ไม่มีปุ่ม "รับของแล้ว")
   * method = รับของด้วยวิธีไหน (qr | code | button | admin) · server รุ่นเก่าไม่ส่ง
   */
  pickup_scan?: { required: boolean; method: string | null; geofence_m: number | null };
  customer_live_location: { latitude: number; longitude: number; updated_at: string } | null;
  gps_active: boolean;
  release_count: number;
  cod: { amount: number; collected_at: string | null; settled_at: string | null };
  earnings_settled: boolean;
  timeline: {
    created_at: string | null;
    accepted_at: string | null;
    picked_up_at: string | null;
    delivered_at: string | null;
    completed_at: string | null;
    cancelled_at: string | null;
    failed_at: string | null;
  };
  photos: { pickup: string | null; delivery: string | null; failure: string | null };
  failure: { reason_code: string; reason_text: string; note: string | null } | null;
  cancellation: { by: string; reason: string | null } | null;
  rider: {
    id: number;
    full_name: string;
    phone: string | null;
    vehicle_type: RiderVehicleType;
    vehicle_type_text: string;
    vehicle_plate: string | null;
    rating: number;
    has_profile_image: boolean;
  } | null;
  tracking_url?: string | null;
  /** 💬📞 ห้องแชท/โทรของออเดอร์ต้นทาง (เฉพาะงานของฉัน · server รุ่นเก่า = ไม่มี) */
  order_chat?: { type: 'shop' | 'fresh-market'; order_id: number } | null;
  /** ⏱️ ของที่ร้านเสร็จหรือยัง (เฉพาะตลาดไทยพร้อมก่อนรับของ · ร้านไม่บอกเวลา/server รุ่นเก่า = ไม่มี) */
  shop_prep?: { ready: boolean; ready_at: string | null; due_at: string | null } | null;
}

export interface AvailableJobsResponse {
  jobs: RiderJobSummary[];
  count: number;
  /** null = ปกติ · offline/busy/no_location = แสดงการ์ดบอกเหตุผล (ไม่ใช่ error) */
  reason: null | 'offline' | 'busy' | 'no_location';
  active_job_id: number | null;
  can_accept_jobs: boolean;
  block_reason: RiderBlockReason | null;
  rider_location: { latitude: number; longitude: number } | null;
}

export interface CurrentJobResponse {
  has_job: boolean;
  job: RiderJobDetail | null;
  is_tracking: boolean;
}

export interface JobHistoryResponse {
  jobs: RiderJobSummary[];
  pagination: Pagination & { has_more: boolean };
}

export type RiderFailReason = 'customer_unreachable' | 'wrong_address' | 'customer_refused' | 'item_damaged' | 'other';

export interface DeliverJobInput {
  /** รูปยืนยันการส่ง (บังคับ) */
  photoUri: string;
  latitude?: number;
  longitude?: number;
  /** บังคับ true เมื่อ job.cod_amount > 0 */
  codCollected?: boolean;
  note?: string;
}

export interface DeliverJobResponse {
  job: RiderJobDetail;
  earnings: {
    /** ส่วนแบ่งจากค่าส่ง (ยังไม่รวมโบนัสร้าน) */
    rider_earnings: number;
    /** โบนัสที่ร้านเติม — server รุ่นเก่าไม่ส่งมา */
    shop_bonus?: number;
    /** ที่ไรเดอร์ได้จริงจากงานนี้ = rider_earnings + shop_bonus (ยอดเดียวกับที่เข้ากระเป๋า) — server รุ่นเก่าไม่ส่งมา */
    rider_total?: number;
    cod_amount: number;
    settled: boolean;
    wallet_balance: number;
  };
}

export interface FailJobInput {
  reasonCode: RiderFailReason;
  /** บังคับเมื่อ reasonCode = other */
  note?: string;
  photoUri?: string;
}

export type EarningsPeriod = 'today' | 'week' | 'month' | 'all';

export interface RiderEarningsResponse {
  period: EarningsPeriod;
  from: string | null;
  to: string | null;
  completed_jobs: number;
  /** ทุกบาทที่ได้ในช่วงนี้ = ส่วนแบ่งค่าส่ง + โบนัสจากร้าน + ค่าหิ้ว (ไม่รวมค่าสินค้าที่ได้คืน) */
  gross_earnings: number;
  /** แยกส่วน — server รุ่นเก่าไม่ส่งมา */
  delivery_earnings?: number;
  shop_bonus_earnings?: number;
  carry_fee_earnings?: number;
  cod_jobs: number;
  cod_collected: number;
  cod_remitted: number;
  unsettled_jobs: number;
  /** ค่าส่งที่รอปลดเงิน (ส่งด้วยทางสำรองรูป 2 รอบ รอลูกค้า 24 ชม.) — server รุ่นเก่าไม่ส่งมา */
  pending_release_amount?: number;
  pending_release_jobs?: number;
  /** ค่าวิ่งครึ่งหนึ่งจากงานที่ส่งไม่สำเร็จในช่วงนี้ — แยกบรรทัด ไม่รวมใน gross/total_earnings · server รุ่นเก่าไม่ส่งมา */
  failed_half_total?: number;
  wallet_balance: number;
  total_earnings_all_time: number;
  daily: Array<{ date: string; jobs: number; earnings: number }>;
  recent_jobs: Array<{
    id: number;
    job_number: string;
    job_type_text: string;
    completed_at: string | null;
    rider_earnings: number;
    /** โบนัสจากร้าน + ยอดที่ได้จริงของงาน — server รุ่นเก่าไม่ส่งมา */
    shop_bonus?: number;
    rider_total?: number;
    total_fee: number;
    cod_amount: number;
    settled: boolean;
  }>;
}

/**
 * GET /rider/jobs/{id}/handover (และผลของ scan / arrival-photo / waited-photo)
 * แปลงผ่าน normalizeRiderHandoverData เสมอ: รูปลูกค้าผ่าน allowlist (personPhotoUri — L5),
 * รหัส 6 หลักของไรเดอร์ (code — §A3), เวลา server (server_now → clock_offset_ms — §A2)
 */
export type RiderHandoverResponse = RiderHandoverData;

export interface RiderHandoverScanBody {
  /** ข้อความใน QR ของลูกค้า (สแกน) */
  token?: string;
  /** รหัส 6 หลักที่ลูกค้าอ่านให้ (เมื่อกล้องใช้ไม่ได้) */
  code?: string;
  latitude: number;
  longitude: number;
}

export interface RiderHandoverPhotoInput {
  photoUri: string;
  latitude: number;
  longitude: number;
}

export interface GpsLostResponse {
  warning_count: number;
  max_warnings: number;
  flow_stopped: boolean;
  message: string;
}

// =====================================================
// Account / สมัคร
// =====================================================

/** GET /rider/status */
export const getRiderStatus = (): Promise<ApiResult<RiderStatusResponse>> =>
  apiGet<RiderStatusResponse>('/rider/status');

/** POST /rider/courier — เปิด/เลิกรับงานส่งของด่วน (กดซ้ำได้ผลเดิม) */
export const setRiderCourier = (
  join: boolean,
  coords?: { latitude: number; longitude: number } | null
): Promise<ApiResult<{ courier: RiderCourier | null }>> =>
  apiPost('/rider/courier', { join, ...(join && coords ? { latitude: coords.latitude, longitude: coords.longitude } : {}) });

/** POST /rider/register (สมัครใหม่ / สมัครซ้ำหลังถูกปฏิเสธ) */
export const registerRider = (body: RiderRegisterBody): Promise<ApiResult<RiderRegisterResponse>> =>
  apiPost<RiderRegisterResponse>('/rider/register', body);

/** POST /rider/document (multipart: type + image) — อัปซ้ำ = แทนไฟล์เดิม */
export const uploadRiderDocument = (
  type: RiderDocumentType,
  imageUri: string,
  options: { expiresAt?: string; vehicleTarget?: 'current' | 'pending' } = {},
): Promise<ApiResult<RiderDocumentUploadResponse>> => {
  const form = new FormData();
  form.append('type', type);
  if (options.expiresAt) form.append('expires_at', options.expiresAt);
  if (options.vehicleTarget) form.append('vehicle_target', options.vehicleTarget);
  form.append('image', fileFromUri(imageUri, type) as unknown as Blob);
  return apiUpload<RiderDocumentUploadResponse>('/rider/document', form);
};

/** GET /rider/documents (url เป็น signed link อายุ 30 นาที — เรียกใหม่เมื่อหมดอายุ) */
export const getRiderDocuments = (): Promise<ApiResult<RiderDocumentsResponse>> =>
  apiGet<RiderDocumentsResponse>('/rider/documents');

/** POST /rider/permissions — ส่ง gps=true เมื่อได้สิทธิ์ตำแหน่งขณะใช้งาน */
export const updateRiderPermissions = (body: RiderPermissionsBody): Promise<ApiResult<RiderPermissionsResponse>> =>
  apiPost<RiderPermissionsResponse>('/rider/permissions', body);

export interface RiderConsentResponse {
  location_consent: boolean;
  location_consent_at: string | null;
  can_accept_jobs: boolean;
  block_reason: RiderBlockReason | null;
}

/**
 * POST /rider/consent {location_consent} — ยินยอมให้ลูกค้าเห็นตำแหน่งระหว่างส่งงาน (ครั้งเดียวก่อนรับงานแรก)
 * ลำดับ: รับงาน → 403 NOT_ELIGIBLE (data.block_code CONSENT_REQUIRED) → ConsentSheet → เรียกอันนี้ → รับงานอีกครั้ง
 * error: 409 HAS_ACTIVE_JOB (ถอนความยินยอมระหว่างมีงาน) · 403 NOT_RIDER
 */
export const setRiderConsent = (grant: boolean): Promise<ApiResult<RiderConsentResponse>> =>
  apiPost<RiderConsentResponse>('/rider/consent', { location_consent: grant });

/**
 * ยอมรับการแชร์ตำแหน่งกับลูกค้าระหว่างส่งงาน (ต้องทำก่อนรับงานแรก — block_code CONSENT_REQUIRED)
 * server รุ่นเก่าที่ยังไม่มี /rider/consent (404) → ใช้ /rider/permissions แทน
 */
export const grantLocationConsent = async (): Promise<ApiResult<RiderConsentResponse>> => {
  const result = await setRiderConsent(true);
  if (result.success || result.status !== 404 || result.code !== 'NOT_FOUND') return result;
  const legacy = await updateRiderPermissions({ location_consent: true });
  if (!legacy.success) return legacy;
  return {
    ...legacy,
    data: {
      location_consent: true,
      location_consent_at: legacy.data?.location_consent_at ?? null,
      can_accept_jobs: !!legacy.data?.can_accept_jobs,
      block_reason: legacy.data?.block_reason ?? null,
    },
  };
};

export interface RiderProfileResponse {
  vehicle_changed: boolean;
  /** ส่งเป็นคำขอให้แอดมินอนุมัติแล้ว (ข้อมูลรถยังเป็นคันเดิม) — server รุ่นเก่าไม่ส่ง */
  vehicle_requested?: boolean;
  rider: RiderStatus;
}

/** PUT /rider/profile — ไรเดอร์ที่อนุมัติแล้วเปลี่ยนข้อมูลรถ = ส่งคำขอให้แอดมินอนุมัติ */
export const updateRiderProfile = (body: RiderProfileBody): Promise<ApiResult<RiderProfileResponse>> =>
  apiPut<RiderProfileResponse>('/rider/profile', body);

/** GET /rider/vehicle-options — server รุ่นเก่า = 404 */
export const getRiderVehicleOptions = (): Promise<ApiResult<RiderVehicleOptions>> =>
  apiGet<RiderVehicleOptions>('/rider/vehicle-options');

/** DELETE /rider/vehicle-request — ยกเลิกคำขอเปลี่ยนรถที่รออยู่ */
export const cancelRiderVehicleRequest = (): Promise<ApiResult<{ rider: RiderStatus }>> =>
  apiDelete<{ rider: RiderStatus }>('/rider/vehicle-request');

/**
 * POST /rider/deposit-plan {per_bill} — 🛡️ เลือกยอดหักเงินประกันต่อบิล (เปลี่ยนได้ ยกเลิกไม่ได้)
 * error: 403 NOT_ELIGIBLE (data.block_code DEPOSIT_PLAN_INVALID / DEPOSIT_COMPLETE / DEPOSIT_INSTALLMENT_OFF)
 */
export const setRiderDepositPlan = (perBill: number): Promise<ApiResult<{ rider: RiderStatus }>> =>
  apiPost<{ rider: RiderStatus }>('/rider/deposit-plan', { per_bill: perBill });

/**
 * POST /rider/deposit-topup {amount} — 🛡️ เติมเงินประกันเองจากยอดในกระเป๋า (เติมเกินยอดรวมได้ เพิ่มวงเงินรับบิลใหญ่)
 * error: 403 NOT_ELIGIBLE (data.block_code DEPOSIT_TOPUP_INSUFFICIENT)
 */
export const topUpRiderDeposit = (amount: number): Promise<ApiResult<{ rider: RiderStatus }>> =>
  apiPost<{ rider: RiderStatus }>('/rider/deposit-topup', { amount });

/** POST /rider/availability — error: HAS_ACTIVE_JOB 409, NOT_ELIGIBLE 403 (data.block_code), GPS_REQUIRED 403 */
export const setRiderAvailability = (
  availability: 'online' | 'offline',
  coords?: { latitude: number; longitude: number }
): Promise<ApiResult<RiderAvailabilityResponse>> =>
  apiPost<RiderAvailabilityResponse>('/rider/availability', { availability, ...(coords || {}) });

/** POST /rider/location — ส่งทุก ~30 วินาทีตอนออนไลน์ (throttle 40/นาที ห้ามถี่กว่า 10 วินาที) */
export const sendRiderLocation = (body: RiderLocationBody): Promise<ApiResult<RiderLocationResponse>> =>
  apiPost<RiderLocationResponse>('/rider/location', body);

// =====================================================
// งาน
// =====================================================

/** GET /rider/jobs/available — offline/busy = 200 พร้อม reason (แสดงการ์ด ไม่ใช่ error) */
export const getAvailableJobs = (coords?: { latitude: number; longitude: number }): Promise<ApiResult<AvailableJobsResponse>> =>
  apiGet<AvailableJobsResponse>('/rider/jobs/available', coords ? { ...coords } : undefined);

/** GET /rider/jobs/current */
export const getCurrentJob = (): Promise<ApiResult<CurrentJobResponse>> =>
  apiGet<CurrentJobResponse>('/rider/jobs/current');

/**
 * GET /rider/jobs/history
 * ไรเดอร์รอบ 2 §A7: งาน awaiting_release (วางของแล้ว รอปลดเงิน) อยู่ในประวัติด้วย พร้อม job.handover.status
 */
export const getJobHistory = (params: {
  page?: number;
  status?: 'completed' | 'cancelled' | 'failed' | 'awaiting_release';
  per_page?: number;
} = {}): Promise<ApiResult<JobHistoryResponse>> =>
  apiGet<JobHistoryResponse>('/rider/jobs/history', params);

/**
 * งานที่ "รอปลดเงิน" (awaiting_release) ของไรเดอร์ — §A7
 * ขอแบบกรองสถานะก่อน · server ที่ยังไม่รู้จักตัวกรองนี้ (422) → ดึงประวัติหน้าแรกแล้วกรองเอง
 */
export const getAwaitingReleaseJobs = async (): Promise<ApiResult<RiderJobSummary[]>> => {
  const filtered = await getJobHistory({ status: 'awaiting_release', per_page: 50 });
  if (filtered.success) {
    const jobs = Array.isArray(filtered.data?.jobs) ? filtered.data.jobs : [];
    return { ...filtered, data: jobs.filter((j) => j.status === 'awaiting_release') };
  }
  if (filtered.status !== 422) return filtered;
  const all = await getJobHistory({ per_page: 50 });
  if (!all.success) return all;
  const jobs = Array.isArray(all.data?.jobs) ? all.data.jobs : [];
  return { ...all, data: jobs.filter((j) => j.status === 'awaiting_release') };
};

/** GET /rider/jobs/{id} — 403 NOT_YOUR_JOB, 404 JOB_NOT_FOUND */
export const getRiderJob = (jobId: number): Promise<ApiResult<{ job: RiderJobDetail }>> =>
  apiGet<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}`);

/** POST /rider/jobs/{id}/accept — กดซ้ำโดยไรเดอร์คนเดิม = 200 */
export const acceptRiderJob = (
  jobId: number,
  coords?: { latitude: number; longitude: number }
): Promise<ApiResult<{ job: RiderJobDetail }>> =>
  apiPost<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}/accept`, coords || {});

/** POST /rider/jobs/{id}/reject — ซ่อนงานนี้จากไรเดอร์คนนี้ */
export const rejectRiderJob = (jobId: number): Promise<ApiResult<{ job_id: number }>> =>
  apiPost<{ job_id: number }>(`/rider/jobs/${jobId}/reject`, {});

/** POST /rider/jobs/{id}/release — คืนงาน (ก่อนรับของเท่านั้น) */
export const releaseRiderJob = (jobId: number, reason?: string): Promise<ApiResult<{ job_id: number; status: 'pending' }>> =>
  apiPost<{ job_id: number; status: 'pending' }>(`/rider/jobs/${jobId}/release`, reason ? { reason } : {});

/** POST /rider/jobs/{id}/status — picking_up | picked_up (แนบรูปได้) | delivering */
export const updateRiderJobStatus = (
  jobId: number,
  status: 'picking_up' | 'picked_up' | 'delivering',
  photoUri?: string
): Promise<ApiResult<{ job: RiderJobDetail }>> => {
  if (photoUri) {
    const form = new FormData();
    form.append('status', status);
    form.append('photo', fileFromUri(photoUri, `job-${jobId}-${status}`) as unknown as Blob);
    return apiUpload<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}/status`, form);
  }
  return apiPost<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}/status`, { status });
};

/** POST /rider/jobs/{id}/errand/price — แจ้งราคาหน้าร้าน + ค่าหิ้ว (รวมไม่เกินงบ) ให้ลูกค้ายืนยันก่อนซื้อ */
export const setErrandPrice = (
  jobId: number,
  price: number,
  serviceFee: number
): Promise<ApiResult<{ job: RiderJobDetail }>> =>
  apiPost<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}/errand/price`, { price, service_fee: serviceFee });

/** POST /rider/jobs/{id}/errand/unavailable (multipart) — ซื้อไม่ได้ ต้องอยู่ที่ร้านและแนบรูป → ปิดงาน คืนเงินลูกค้า */
export const reportErrandUnavailable = (jobId: number, photoUri: string): Promise<ApiResult<{ job: RiderJobDetail }>> => {
  const form = new FormData();
  form.append('photo', fileFromUri(photoUri, `job-${jobId}-unavailable`) as unknown as Blob);
  return apiUpload<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}/errand/unavailable`, form);
};

/** POST /rider/jobs/{id}/deliver (multipart) — ส่งซ้ำได้ปลอดภัย (ไม่จ่ายซ้ำ) */
export const deliverRiderJob = (jobId: number, input: DeliverJobInput): Promise<ApiResult<DeliverJobResponse>> => {
  const form = new FormData();
  form.append('photo', fileFromUri(input.photoUri, `job-${jobId}-delivered`) as unknown as Blob);
  if (typeof input.latitude === 'number' && typeof input.longitude === 'number') {
    form.append('latitude', String(input.latitude));
    form.append('longitude', String(input.longitude));
  }
  if (input.codCollected !== undefined) {
    form.append('cod_collected', input.codCollected ? '1' : '0');
  }
  if (input.note) {
    form.append('note', input.note.slice(0, 500));
  }
  return apiUpload<DeliverJobResponse>(`/rider/jobs/${jobId}/deliver`, form);
};

// =====================================================
// ส่งมอบของ (ไรเดอร์รอบ 2)
// error: HANDOVER_NOT_READY 409 · HANDOVER_FINAL 409 · HANDOVER_TOKEN_INVALID / HANDOVER_TOKEN_EXPIRED 422
//        HANDOVER_CODE_INVALID 422 · HANDOVER_CODE_LOCKED 429 · LOCATION_REQUIRED 422
//        TOO_FAR_FROM_DROPOFF 422 (data.distance_m) · WAIT_NOT_OVER 409 (data.wait_until)
// =====================================================

/** GET /rider/jobs/{id}/handover — QR ของไรเดอร์ (หมุนเวียน) + รหัส 6 หลัก + สถานะทางสำรอง */
export const getRiderHandover = (jobId: number): Promise<ApiResult<RiderHandoverResponse>> =>
  withHandoverClock(
    () =>
      apiGet<any>(`/rider/jobs/${jobId}/handover`, undefined, {
        fallbackMessage: 'โหลดข้อมูลการส่งมอบไม่สำเร็จ ลองใหม่อีกครั้งนะ',
      }),
    normalizeRiderHandoverData
  );

/** POST /rider/jobs/{id}/handover/scan — ไรเดอร์สแกน QR ของลูกค้า หรือกรอกรหัส 6 หลัก (ต้องอยู่ใกล้จุดส่ง) */
export const riderHandoverScan = (
  jobId: number,
  body: RiderHandoverScanBody
): Promise<ApiResult<RiderHandoverResponse>> => {
  const payload: Record<string, unknown> = { latitude: body.latitude, longitude: body.longitude };
  if (body.token) payload.token = body.token.trim().slice(0, 2048);
  if (body.code) payload.code = body.code.replace(/\D/g, '').slice(0, 6);
  return withHandoverClock(
    () =>
      apiPost<any>(`/rider/jobs/${jobId}/handover/scan`, payload, {
        fallbackMessage: 'ยืนยันการส่งมอบไม่สำเร็จ ลองใหม่อีกครั้งนะ',
      }),
    normalizeRiderHandoverData
  );
};

/** multipart ของรูปส่งมอบ (รูป + พิกัดตอนถ่าย) */
const handoverPhotoForm = (jobId: number, kind: 'arrival' | 'waited', input: RiderHandoverPhotoInput): FormData => {
  const form = new FormData();
  form.append('photo', fileFromUri(input.photoUri, `job-${jobId}-handover-${kind}`) as unknown as Blob);
  form.append('latitude', String(input.latitude));
  form.append('longitude', String(input.longitude));
  return form;
};

/** POST /rider/jobs/{id}/handover/arrival-photo (multipart) — รูปรอบ 1 ที่จุดส่ง เริ่มนับเวลารอลูกค้า */
export const riderArrivalPhoto = (
  jobId: number,
  input: RiderHandoverPhotoInput
): Promise<ApiResult<RiderHandoverResponse>> =>
  withHandoverClock(
    () =>
      apiUpload<any>(`/rider/jobs/${jobId}/handover/arrival-photo`, handoverPhotoForm(jobId, 'arrival', input), {
        fallbackMessage: 'ส่งรูปไม่สำเร็จ ลองใหม่อีกครั้งนะ',
      }),
    normalizeRiderHandoverData
  );

/** POST /rider/jobs/{id}/handover/waited-photo (multipart) — รูปรอบ 2 หลังรอครบ → งานเป็น awaiting_release */
export const riderWaitedPhoto = (
  jobId: number,
  input: RiderHandoverPhotoInput
): Promise<ApiResult<RiderHandoverResponse>> =>
  withHandoverClock(
    () =>
      apiUpload<any>(`/rider/jobs/${jobId}/handover/waited-photo`, handoverPhotoForm(jobId, 'waited', input), {
        fallbackMessage: 'ส่งรูปไม่สำเร็จ ลองใหม่อีกครั้งนะ',
      }),
    normalizeRiderHandoverData
  );

/** POST /rider/jobs/{id}/fail — หลังรับของแล้วเท่านั้น, other ต้องมี note */
export const failRiderJob = (jobId: number, input: FailJobInput): Promise<ApiResult<{ job: RiderJobDetail }>> => {
  if (input.photoUri) {
    const form = new FormData();
    form.append('reason_code', input.reasonCode);
    if (input.note) form.append('note', input.note);
    form.append('photo', fileFromUri(input.photoUri, `job-${jobId}-failed`) as unknown as Blob);
    return apiUpload<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}/fail`, form);
  }
  return apiPost<{ job: RiderJobDetail }>(`/rider/jobs/${jobId}/fail`, {
    reason_code: input.reasonCode,
    ...(input.note ? { note: input.note } : {}),
  });
};

/** POST /rider/jobs/{id}/gps-lost — แจ้งว่า GPS หาย (ระบบนับคำเตือน) */
export const reportRiderGpsLost = (jobId: number): Promise<ApiResult<GpsLostResponse>> =>
  apiPost<GpsLostResponse>(`/rider/jobs/${jobId}/gps-lost`, {});

/** POST /rider/jobs/{id}/gps-off — ยืนยันปิด GPS (กลับมาเองเมื่อส่ง /rider/location ใหม่) */
export const confirmRiderGpsOff = (jobId: number): Promise<ApiResult<{ message: string; gps_active: false }>> =>
  apiPost<{ message: string; gps_active: false }>(`/rider/jobs/${jobId}/gps-off`, {});

/** GET /rider/earnings?period= */
export const getRiderEarnings = (period: EarningsPeriod = 'today'): Promise<ApiResult<RiderEarningsResponse>> =>
  apiGet<RiderEarningsResponse>('/rider/earnings', { period });
