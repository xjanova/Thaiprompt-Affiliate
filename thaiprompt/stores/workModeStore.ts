/**
 * โหมดการใช้งาน — เปิดแอปมาแล้วเจอหน้าไหนก่อน และแถบเมนูล่างเป็นของโหมดไหน (2026-12-25)
 *
 * customer = ซื้อของ (แบบเดิม) · rider = หน้างานไรเดอร์ · shop = กระดานออเดอร์ของร้าน · provider = งานช่าง
 *
 * - จำแยกตามบัญชีในเครื่องนี้ (เครื่องเดียวสลับหลายบัญชีได้)
 * - ยังไม่มีค่าในเครื่อง (known = false) → เปิดแอปมาถามครั้งเดียวที่หน้า /mode
 * - ยังไม่ได้เลือกเอง: เข้าหน้างานไรเดอร์/ร้าน/ช่างเมื่อไร ครั้งหน้าเปิดแอปมาหน้านั้นเลย
 * - ตั้งเองแล้ว (chosen) = แอปไม่เปลี่ยนให้อีก
 */

import { create } from 'zustand';
import AsyncStorage from '@react-native-async-storage/async-storage';

export type WorkMode = 'customer' | 'rider' | 'shop' | 'provider';

const MODES: readonly WorkMode[] = ['customer', 'rider', 'shop', 'provider'];
export const workModeKey = (userId: string | number): string => `work_mode_${userId}`;

interface SavedMode {
  mode: WorkMode;
  /** ผู้ใช้เลือกเอง */
  chosen: boolean;
  /** โหมดที่บัญชีนี้ใช้งานได้จริงแล้ว (เป็นไรเดอร์ / มีร้าน / เป็นช่าง) */
  ready: WorkMode[];
}

interface WorkModeState extends SavedMode {
  /** เคยเลือก/เคยถูกถามแล้วในเครื่องนี้ */
  known: boolean;
  /** บัญชีที่ค่าปัจจุบันเป็นของใคร (null = ยังไม่ได้อ่าน) */
  userId: string | null;
  loadFor: (userId: string | number) => Promise<WorkMode>;
  /** เข้าหน้างานแล้ว (เป็นไรเดอร์/มีร้านจริง) → จำไว้เปิดครั้งหน้า */
  visited: (userId: string | number, mode: WorkMode) => Promise<void>;
  /** ผู้ใช้เลือกเอง */
  choose: (userId: string | number, mode: WorkMode) => void;
  /** ถามโหมดไปแล้วแต่ผู้ใช้ไม่เลือก → ไม่ถามซ้ำ */
  asked: (userId: string | number) => void;
}

const DEFAULTS: SavedMode = { mode: 'customer', chosen: false, ready: [] };

const parse = (raw: string | null): SavedMode & { known: boolean } => {
  try {
    const value = JSON.parse(raw ?? '') as Partial<SavedMode>;
    if (value && MODES.includes(value.mode as WorkMode)) {
      const ready = Array.isArray(value.ready) ? value.ready.filter((m) => MODES.includes(m)) : [];
      return { mode: value.mode as WorkMode, chosen: value.chosen === true, ready, known: true };
    }
  } catch {
    // ค่าเสีย/ยังไม่เคยตั้ง → หน้าลูกค้าเหมือนเดิม
  }
  return { ...DEFAULTS, known: false };
};

export const useWorkMode = create<WorkModeState>((set, get) => {
  const save = (userId: string, next: SavedMode) => {
    set({ userId, ...next, known: true });
    AsyncStorage.setItem(workModeKey(userId), JSON.stringify(next)).catch(() => undefined);
  };

  return {
    ...DEFAULTS,
    userId: null,
    known: false,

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
      if (state.userId !== String(rawId)) return;
      const ready = state.ready.includes(mode) ? state.ready : [...state.ready, mode];
      const next = state.chosen ? state.mode : mode;
      if (ready === state.ready && next === state.mode) return;
      save(String(rawId), { mode: next, chosen: state.chosen, ready });
    },

    choose: (rawId, mode) => {
      const state = get();
      const userId = String(rawId);
      save(userId, { mode, chosen: true, ready: state.userId === userId ? state.ready : [] });
    },

    asked: (rawId) => {
      const state = get();
      if (state.userId === String(rawId) && !state.known) save(state.userId, { mode: state.mode, chosen: false, ready: state.ready });
    },
  };
});
