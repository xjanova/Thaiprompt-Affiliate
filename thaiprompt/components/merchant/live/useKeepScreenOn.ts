/**
 * useKeepScreenOn — กันจอดับระหว่างส่งภาพไลฟ์จากกล้อง
 *
 * ใช้ native module "ExpoKeepAwake" ที่มากับแพ็กเกจ expo อยู่แล้ว (expo-keep-awake เป็น dependency ของ expo
 * แต่ไม่ได้ติดตั้งที่ระดับบนของโปรเจกต์ จึง import ตรงๆ ไม่ได้) — เรียกผ่าน requireOptionalNativeModule
 * build ที่ไม่มี native module นี้ = ไม่ทำอะไร (ห้ามล้มเด็ดขาด)
 *
 * เปิดเฉพาะตอน active = true และหน้าจออยู่ด้านหน้า (focus) · ออกจากหน้า/ปิด active = ปล่อยให้จอดับได้ตามปกติ
 */

import { useCallback } from 'react';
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

const TAG = 'thaiprompt-seller-live-broadcast';

export const useKeepScreenOn = (active: boolean): void => {
  useFocusEffect(
    useCallback(() => {
      if (!active) return undefined;
      const mod = loadKeepAwake();
      if (!mod) return undefined;
      mod.activate?.(TAG).catch(() => {});
      return () => {
        mod.deactivate?.(TAG).catch(() => {});
      };
    }, [active])
  );
};
