/**
 * useKeepScreenOn — กันจอดับระหว่างทำงานที่ต้องมองจอ (ไลฟ์ · หน้างานไรเดอร์ · หน้าออเดอร์ของร้าน)
 *
 * ใช้ native module "ExpoKeepAwake" ที่มากับแพ็กเกจ expo อยู่แล้ว (expo-keep-awake เป็น dependency ของ expo
 * แต่ไม่ได้ติดตั้งที่ระดับบนของโปรเจกต์ จึง import ตรงๆ ไม่ได้) — เรียกผ่าน requireOptionalNativeModule
 * build ที่ไม่มี native module นี้ = ไม่ทำอะไร (ห้ามล้มเด็ดขาด)
 *
 * เปิดเฉพาะตอน active = true และหน้าจออยู่ด้านหน้า (focus) · ออกจากหน้า/ปิด active = ปล่อยให้จอดับได้ตามปกติ
 * แต่ละหน้าจอได้ tag ไม่ซ้ำกัน — เปิดซ้อนหลายหน้า หน้าที่ปิดไปจะไม่ปลดล็อกของหน้าที่ยังเปิดอยู่
 *
 * @param key ชื่อหน้าจอ เช่น 'rider-job'
 * @param active ต้องกันจอดับตอนนี้ไหม (เช่น เฉพาะระหว่างมีงาน — งานจบแล้วปล่อยให้จอดับ ไม่เปลืองแบต)
 */

import { useCallback, useRef } from 'react';
import { requireOptionalNativeModule } from 'expo';
import { useFocusEffect } from 'expo-router';

type KeepAwakeModule = {
  activate?: (tag: string) => Promise<void>;
  deactivate?: (tag: string) => Promise<void>;
};

/** undefined = ยังไม่เคยโหลด · null = build นี้ไม่มี native module */
let keepAwake: KeepAwakeModule | null | undefined;

const loadKeepAwake = (): KeepAwakeModule | null => {
  if (keepAwake !== undefined) return keepAwake;
  try {
    const mod = requireOptionalNativeModule<KeepAwakeModule>('ExpoKeepAwake');
    keepAwake = mod && typeof mod.activate === 'function' && typeof mod.deactivate === 'function' ? mod : null;
  } catch {
    keepAwake = null;
  }
  return keepAwake;
};

/** เลขลำดับต่อหน้าจอ (ทำให้ tag ไม่ซ้ำแม้หน้าเดียวกันเปิดซ้อนกัน) */
let sequence = 0;

export const useKeepScreenOn = (key: string, active: boolean): void => {
  const tagRef = useRef<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      if (!active) return undefined;
      const mod = loadKeepAwake();
      if (!mod) return undefined;
      if (!tagRef.current) tagRef.current = `thaiprompt-${key}-${(sequence += 1)}`;
      const tag = tagRef.current;
      mod.activate?.(tag).catch(() => {});
      return () => {
        mod.deactivate?.(tag).catch(() => {});
      };
    }, [active, key])
  );
};
