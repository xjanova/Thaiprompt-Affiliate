/**
 * Pickup Scan API — สแกนรับของที่ร้าน (2026-12-17)
 *
 * ขั้นตอน: ร้านรับออเดอร์ → เตรียมของ → เรียกไรเดอร์ → ไรเดอร์รับงาน → ไรเดอร์ "สแกน QR ที่ร้าน" → งานเป็น รับของแล้ว
 *
 * ฝั่งร้าน:
 *   GET  /seller/rider-pickup/{source}/{id}   → { order, job, rider, pickup: { show_qr, token, code, expires_at, ... }, server_now }
 *        แสดง QR หมุนเวียน + รหัส 6 หลัก เฉพาะตอนไรเดอร์รับงานแล้วแต่ยังไม่ได้รับของ (pickup.show_qr)
 * ฝั่งไรเดอร์:
 *   POST /rider/jobs/{id}/pickup/scan {token?|code?, latitude, longitude} → { job, pickup }
 *
 * error (ข้อความไทยจาก server เสมอ):
 *   PICKUP_TOKEN_INVALID / PICKUP_TOKEN_EXPIRED 422 · PICKUP_CODE_INVALID 422 (data.attempts_left)
 *   PICKUP_CODE_LOCKED 429 (data.locked_until) · TOO_FAR_FROM_PICKUP 422 (data.distance_m, data.geofence_m)
 *   LOCATION_REQUIRED 422 · PICKUP_NOT_READY 409 · NOT_YOUR_JOB 403 · ORDER_NOT_FOUND 404
 *
 * หลักการ: token ของ QR อายุสั้น — แอปห้ามเก็บลงเครื่อง/ห้ามพิมพ์ลง log
 */

import { clockOffsetFrom, rememberClockOffset } from '@/utils/serverClock';
import { apiGet, apiPost, num, type ApiResult } from './client';
import type { HandoverSource } from './handoverApi';

/** ข้อมูล QR รับของฝั่งร้าน */
export interface SellerPickupInfo {
  /** แสดง QR/รหัสได้ (ไรเดอร์รับงานแล้ว ยังไม่ได้รับของ และเปิดบังคับสแกน) */
  show_qr: boolean;
  /** งานนี้บังคับสแกนรับของ */
  required: boolean;
  /** ไรเดอร์รับของไปแล้ว */
  picked_up: boolean;
  token: string | null;
  code: string | null;
  expires_at: string | null;
  ttl_seconds: number;
}

export interface SellerPickupData {
  job: {
    id: number;
    job_number: string | null;
    status: string;
    status_text: string | null;
    picked_up_at: string | null;
    pickup_method: string | null;
  };
  rider: { name: string; vehicle_type: string | null; vehicle_plate: string | null } | null;
  pickup: SellerPickupInfo;
  server_now: string | null;
  /** เวลา server − เวลาเครื่อง (มิลลิวินาที) · ไม่รู้ = null */
  clock_offset_ms: number | null;
}

/** ผลการสแกนฝั่งไรเดอร์ */
export interface RiderPickupScanData {
  job: {
    id: number;
    status: string;
    status_text: string | null;
    picked_up_at: string | null;
    pickup_method: string | null;
    allowed_actions: string[];
  };
  pickup: { picked_up: boolean; just_picked_up: boolean };
}

export interface RiderPickupScanBody {
  /** ข้อความใน QR ของร้าน (สแกน) */
  token?: string;
  /** รหัส 6 หลักที่ร้านอ่านให้ (กล้องใช้ไม่ได้) */
  code?: string;
  latitude: number;
  longitude: number;
}

/** error ที่ไรเดอร์แก้เองแล้วลองใหม่ได้ (สแกน/กรอกใหม่ เดินเข้าใกล้ร้าน เปิด GPS) */
export const PICKUP_RETRY_CODES: string[] = [
  'PICKUP_TOKEN_INVALID',
  'PICKUP_TOKEN_EXPIRED',
  'PICKUP_CODE_INVALID',
  'PICKUP_CODE_LOCKED',
  'TOO_FAR_FROM_PICKUP',
  'LOCATION_REQUIRED',
  'VALIDATION_ERROR',
  'NETWORK_ERROR',
  'TIMEOUT',
];

const str = (value: unknown): string | null => (typeof value === 'string' && value.length > 0 ? value : null);
const bool = (value: unknown): boolean => value === true || value === 1 || value === '1';
const sixDigits = (value: unknown): string | null => {
  const code = typeof value === 'number' ? String(value).padStart(6, '0') : str(value);
  return code && /^\d{6}$/.test(code) ? code : null;
};

export const normalizeSellerPickupData = (
  raw: any,
  timing?: { sentAt: number; receivedAt: number }
): SellerPickupData => {
  const serverNow = str(raw?.server_now) ?? str(raw?.pickup?.server_now);
  const offset = serverNow ? clockOffsetFrom(serverNow, timing?.sentAt ?? null, timing?.receivedAt ?? Date.now()) : null;
  const p = raw?.pickup ?? {};
  const showQr = bool(p.show_qr);
  return {
    job: {
      id: num(raw?.job?.id),
      job_number: str(raw?.job?.job_number),
      status: str(raw?.job?.status) || '',
      status_text: str(raw?.job?.status_text),
      picked_up_at: str(raw?.job?.picked_up_at),
      pickup_method: str(raw?.job?.pickup_method),
    },
    rider:
      raw?.rider && typeof raw.rider === 'object'
        ? {
            name: str(raw.rider.name) || 'ไรเดอร์',
            vehicle_type: str(raw.rider.vehicle_type),
            vehicle_plate: str(raw.rider.vehicle_plate),
          }
        : null,
    pickup: {
      show_qr: showQr,
      required: bool(p.required),
      picked_up: bool(p.picked_up),
      // ไม่ได้อยู่ในช่วงแสดง QR = ไม่เก็บ token/รหัสไว้ในหน่วยความจำเลย
      token: showQr ? str(p.token) : null,
      code: showQr ? sixDigits(p.code) : null,
      expires_at: showQr ? str(p.expires_at) : null,
      ttl_seconds: num(p.ttl_seconds, 60),
    },
    server_now: serverNow,
    clock_offset_ms: offset,
  };
};

/**
 * GET /seller/rider-pickup/{source}/{id} — QR/รหัสรับของของงานไรเดอร์ล่าสุดของออเดอร์ร้านนี้
 * 404 ORDER_NOT_FOUND (ไม่ใช่ออเดอร์ของร้าน) · 409 PICKUP_NOT_READY (ยังไม่มีไรเดอร์)
 */
export const getSellerRiderPickup = async (source: HandoverSource, orderId: number): Promise<ApiResult<SellerPickupData>> => {
  const sentAt = Date.now();
  const result = await apiGet<any>(`/seller/rider-pickup/${source}/${orderId}`, undefined, {
    fallbackMessage: 'โหลด QR รับของไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });
  const receivedAt = Date.now();
  if (!result.success) return result;
  const data = normalizeSellerPickupData(result.data, { sentAt, receivedAt });
  rememberClockOffset(data.clock_offset_ms);
  return { ...result, data };
};

/**
 * POST /rider/jobs/{id}/pickup/scan — ไรเดอร์สแกน QR ของร้าน หรือกรอกรหัส 6 หลักของร้าน (ต้องอยู่ใกล้ร้าน)
 */
export const riderPickupScan = (jobId: number, body: RiderPickupScanBody): Promise<ApiResult<RiderPickupScanData>> => {
  const payload: Record<string, unknown> = { latitude: body.latitude, longitude: body.longitude };
  if (body.token) payload.token = body.token.trim().slice(0, 200);
  if (body.code) payload.code = body.code.replace(/\D/g, '').slice(0, 6);
  return apiPost<RiderPickupScanData>(`/rider/jobs/${jobId}/pickup/scan`, payload, {
    fallbackMessage: 'ยืนยันรับของไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });
};
