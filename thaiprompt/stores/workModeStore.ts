/**
 * โหมดทำงาน — เปิดแอปมาแล้วเจอหน้าไหนก่อน (2026-12-25)
 *
 * customer = หน้าลูกค้า (แบบเดิม) · rider = หน้างานไรเดอร์ · shop = กระดานออเดอร์ของร้าน
 *
 * - จำแยกตามบัญชีในเครื่องนี้ (เครื่องเดียวสลับหลายบัญชีได้)
 * - ไม่ต้องตั้งเอง: เข้าหน้างานไรเดอร์/ร้านเมื่อไร ครั้งหน้าเปิดแอปมาหน้านั้นเลย
 * - ตั้งเองแล้ว (chosen) = แอปไม่เปลี่ยนให้อีก
 */

import { create } from 'zustand';
import AsyncStorage from '@react-native-async-storage/async-storage';

export type WorkMode = 'customer' | 'rider' | 'shop';

const MODES: readonly WorkMode[] = ['customer', 'rider', 'shop'];
export const workModeKey = (userId: string | number): string => `work_mode_${userId}`;

interface SavedMode {
  mode: WorkMode;
  /** ผู้ใช้เลือกเอง */
  chosen: boolean;
}

interface WorkModeState extends SavedMode {
  /** บัญชีที่ค่าปัจจุบันเป็นของใคร (null = ยังไม่ได้อ่าน) */
  userId: string | null;
  loadFor: (userId: string | number) => Promise<WorkMode>;
  /** เข้าหน้างานแล้ว (เป็นไรเดอร์/มีร้านจริง) → จำไว้เปิดครั้งหน้า */
  visited: (userId: string | number, mode: 'rider' | 'shop') => Promise<void>;
  /** ผู้ใช้เลือกเอง */
  choose: (userId: string | number, mode: WorkMode) => void;
}

const DEFAULTS: SavedMode = { mode: 'customer', chosen: false };

const parse = (raw: string | null): SavedMode => {
  try {
    const value = JSON.parse(raw ?? '') as Partial<SavedMode>;
    if (value && MODES.includes(value.mode as WorkMode)) return { mode: value.mode as WorkMode, chosen: value.chosen === true };
  } catch {
    // ค่าเสีย/ยังไม่เคยตั้ง → หน้าลูกค้าเหมือนเดิม
  }
  return DEFAULTS;
};

export const useWorkMode = create<WorkModeState>((set, get) => {
  const save = (userId: string, next: SavedMode) => {
    set({ userId, ...next });
    AsyncStorage.setItem(workModeKey(userId), JSON.stringify(next)).catch(() => undefined);
  };

  return {
    ...DEFAULTS,
    userId: null,

    loadFor: async (rawId) => {
      const userId = String(rawId);
      if (get().userId === userId) return get().mode;
      const saved = parse(await AsyncStorage.getItem(workModeKey(userId)).catch(() => null));
      // ระหว่างรออ่าน ผู้ใช้กดเลือกไปแล้ว → ใช้ค่าที่กด
      if (get().userId !== userId) set({ userId, ...saved });
      return get().mode;
    },

    visited: async (rawId, mode) => {
      await get().loadFor(rawId);
      const state = get();
      if (state.userId !== String(rawId) || state.chosen || state.mode === mode) return;
      save(String(rawId), { mode, chosen: false });
    },

    choose: (rawId, mode) => save(String(rawId), { mode, chosen: true }),
  };
});
