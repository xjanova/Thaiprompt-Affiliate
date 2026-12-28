/**
 * โหลดตัวเลือกข้อมูลรถ (GET /rider/vehicle-options)
 *
 * unsupported = server รุ่นเก่าไม่มี endpoint นี้ → ฟอร์มใช้ช่องแบบเดิม (ไม่มีเครื่องยนต์)
 */

import { useCallback, useEffect, useRef, useState } from 'react';
import { getRiderVehicleOptions, type RiderVehicleOptions } from '@/services/api/riderApi';

export type VehicleOptionsState = 'loading' | 'ready' | 'error' | 'unsupported';

export const useRiderVehicleOptions = (enabled = true) => {
  const [options, setOptions] = useState<RiderVehicleOptions | null>(null);
  const [state, setState] = useState<VehicleOptionsState>('loading');
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const reload = useCallback(async () => {
    setState('loading');
    const res = await getRiderVehicleOptions();
    if (!mountedRef.current) return;
    if (res.success && res.data?.types) {
      setOptions(res.data);
      setState('ready');
    } else {
      setState(!res.success && res.status !== 404 ? 'error' : 'unsupported');
    }
  }, []);

  useEffect(() => {
    if (enabled) reload();
  }, [enabled, reload]);

  return { options, state, reload };
};
