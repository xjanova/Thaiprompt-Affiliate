/**
 * RiderPickupScanSheet — ไรเดอร์ "สแกน QR ที่ร้าน" เพื่อรับของ (2026-12-17)
 *
 * - ใช้ QrScannerSheet (กล้อง + ทางสำรองกรอกรหัส 6 หลักที่ร้านอ่านให้)
 * - ส่งพิกัดสดไปด้วยทุกครั้ง (server ตรวจว่าไรเดอร์อยู่ในรัศมีร้าน) — ไม่มีสิทธิ์/ปิด GPS → ขอเปิดก่อน
 * - ผิดพลาดที่แก้เองได้ (QR ผิด/หมดอายุ · รหัสผิด/ล็อก · ไกลร้าน · ไม่มี GPS) → แสดงข้อความไทยในแผ่นเลย
 *   (ไม่เปิด Alert ซ้อน Modal) แล้วให้สแกน/กรอกใหม่ได้ทันที
 * - สถานะงานเปลี่ยน (ถูกยกเลิก/ย้ายไรเดอร์/รับของไปแล้ว) → ปิดแผ่น + ให้หน้าแม่โหลดงานใหม่
 * - token ของ QR ไม่เก็บลงเครื่อง/ไม่พิมพ์ลง log
 *
 * @example
 * <RiderPickupScanSheet visible={open} jobId={job.id} ensureLocation={flow.ensureForeground}
 *   onClose={() => setOpen(false)} onPickedUp={() => load('refresh')} onJobChanged={(msg) => ...} />
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { QrScannerSheet } from '@/components/handover/QrScannerSheet';
import { resultHaptic } from '@/components/ui';
import { sanitizeScannedToken } from '@/services/api/handoverApi';
import { PICKUP_RETRY_CODES, riderPickupScan } from '@/services/api/pickupScanApi';
import { FRESH_FIX_MAX_AGE_MS, getCurrentCoords, type Coords } from '@/services/location';

export interface RiderPickupScanSheetProps {
  visible: boolean;
  jobId: number;
  /** ขอสิทธิ์/เปิด GPS (true = พร้อมใช้) */
  ensureLocation: () => Promise<boolean>;
  onClose: () => void;
  /** รับของสำเร็จ (หรือรับไปแล้วก่อนหน้า) — หน้าแม่ปิดแผ่น + โหลดงานใหม่ */
  onPickedUp: (message: string) => void;
  /** สถานะงานเปลี่ยนจนสแกนไม่ได้แล้ว — หน้าแม่แจ้ง + โหลดงานใหม่ */
  onJobChanged: (message: string) => void;
}

const DEFAULT_HINT = 'สแกน QR บนมือถือของร้าน (หน้าออเดอร์ › ให้ไรเดอร์สแกนรับของ)';
const LOCATION_TEXT = 'ไม่พบตำแหน่งปัจจุบัน กรุณาเปิด GPS แล้วลองใหม่';

export const RiderPickupScanSheet: React.FC<RiderPickupScanSheetProps> = ({
  visible,
  jobId,
  ensureLocation,
  onClose,
  onPickedUp,
  onJobChanged,
}) => {
  const [busy, setBusy] = useState(false);
  const [scanError, setScanError] = useState<string | null>(null);
  const [codeError, setCodeError] = useState<string | null>(null);
  const [scanResetKey, setScanResetKey] = useState(0);
  const busyRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // เปิดแผ่นใหม่ = ล้างข้อความผิดพลาดรอบก่อน
  useEffect(() => {
    if (!visible) return;
    setScanError(null);
    setCodeError(null);
  }, [visible]);

  /** พิกัดสด (ตำแหน่งเก่ากว่า 30 วิ ไม่ใช้ — ต้องเป็นตำแหน่งที่ร้านจริง) */
  const freshCoords = useCallback(async (): Promise<Coords | null> => {
    let coords = await getCurrentCoords({ accuracy: 'high', timeoutMs: 10_000, maxAgeMs: FRESH_FIX_MAX_AGE_MS });
    if (coords) return coords;
    if (!(await ensureLocation())) return null;
    coords = await getCurrentCoords({ accuracy: 'high', timeoutMs: 10_000, maxAgeMs: FRESH_FIX_MAX_AGE_MS });
    return coords;
  }, [ensureLocation]);

  const submit = useCallback(
    async (input: { token?: string; code?: string }, source: 'scanner' | 'code') => {
      if (busyRef.current) return;
      busyRef.current = true;
      setBusy(true);
      setScanError(null);
      setCodeError(null);
      try {
        const coords = await freshCoords();
        if (!mountedRef.current) return;
        if (!coords) {
          resultHaptic('error');
          if (source === 'code') setCodeError(LOCATION_TEXT);
          else setScanError(LOCATION_TEXT);
          setScanResetKey((k) => k + 1);
          return;
        }

        const result = await riderPickupScan(jobId, { ...input, latitude: coords.latitude, longitude: coords.longitude });
        if (!mountedRef.current) return;

        if (result.success) {
          resultHaptic('success');
          onPickedUp(result.message || 'รับของเรียบร้อย นำส่งผู้รับได้เลย');
          return;
        }

        resultHaptic('error');
        if (PICKUP_RETRY_CODES.includes(result.code) || result.status === 0) {
          // แก้เองแล้วลองใหม่ได้ — แสดงในแผ่นเลย
          if (source === 'code') setCodeError(result.message);
          else setScanError(result.message);
          setScanResetKey((k) => k + 1);
          return;
        }

        // สถานะงานเปลี่ยน (PICKUP_NOT_READY / INVALID_TRANSITION / NOT_YOUR_JOB / JOB_NOT_FOUND ฯลฯ)
        onJobChanged(result.message);
      } finally {
        busyRef.current = false;
        if (mountedRef.current) setBusy(false);
      }
    },
    [freshCoords, jobId, onJobChanged, onPickedUp]
  );

  const onScanned = useCallback(
    (raw: string) => {
      const token = sanitizeScannedToken(raw);
      if (!token) {
        setScanError('อ่าน QR ไม่ได้ ลองสแกน QR บนมือถือของร้านอีกครั้งนะ');
        setScanResetKey((k) => k + 1);
        return;
      }
      submit({ token }, 'scanner');
    },
    [submit]
  );

  return (
    <QrScannerSheet
      visible={visible}
      title="สแกน QR ที่ร้าน"
      onClose={() => {
        if (!busyRef.current) onClose();
      }}
      onScanned={onScanned}
      busy={busy}
      hint={scanError || DEFAULT_HINT}
      codeError={codeError}
      scanResetKey={scanResetKey}
      codeFallback={{
        length: 6,
        label: 'กล้องใช้ไม่ได้? กรอกรหัส 6 หลักของร้าน',
        hint: 'ให้ร้านเปิดหน้าออเดอร์ในแอป แล้วอ่านรหัสรับของ 6 หลักให้ฟัง',
        onSubmit: (value: string) => submit({ code: value }, 'code'),
      }}
    />
  );
};

export default RiderPickupScanSheet;
