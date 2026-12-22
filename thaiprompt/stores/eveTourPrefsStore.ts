/**
 * ค่าตั้งของโหมดสอน (น้อง Eve) — เจ้าของสั่ง 2026-12-22: "เลือกเปิดปิดมันได้" + "มีเสียงเหมือนเว็บ"
 *
 * - enabled: แสดงปุ่ม "สอน" ข้างจอ + ให้เริ่มสอนเองในหน้าที่ตั้งไว้ (เช่นหน้าสมัคร) · ปิด = ไม่มีทั้งสองอย่าง
 *   (ปุ่มเริ่มสอนที่ผู้ใช้กดเองในหน้าห้องเรียน/การ์ดคู่มือ ยังใช้ได้ — ผู้ใช้ขอเอง)
 * - sound: น้อง Eve อ่านคำอธิบายแต่ละขั้นออกเสียง (คีย์เดียวกับเว็บ eve-tour-sound: '0' = ปิด)
 *
 * เก็บในเครื่องด้วย AsyncStorage · ค่าเริ่มต้นเปิดทั้งคู่ (เหมือนเว็บ)
 */

import { create } from 'zustand';
import AsyncStorage from '@react-native-async-storage/async-storage';

export const EVE_TOUR_ENABLED_KEY = 'eve_tour_enabled';
export const EVE_TOUR_SOUND_KEY = 'eve-tour-sound';

interface EveTourPrefsState {
  enabled: boolean;
  sound: boolean;
  loaded: boolean;
  load: () => Promise<void>;
  setEnabled: (on: boolean) => void;
  setSound: (on: boolean) => void;
}

export const useEveTourPrefs = create<EveTourPrefsState>((set, get) => ({
  enabled: true,
  sound: true,
  loaded: false,

  // อ่านจากเครื่องครั้งเดียว — เรียกซ้ำจากหลายหน้าไม่ทับค่าที่ผู้ใช้เพิ่งกดเปลี่ยน (setItem ยังเขียนไม่เสร็จ)
  load: async () => {
    if (get().loaded) return;
    try {
      const [enabled, sound] = await Promise.all([
        AsyncStorage.getItem(EVE_TOUR_ENABLED_KEY),
        AsyncStorage.getItem(EVE_TOUR_SOUND_KEY),
      ]);
      if (get().loaded) return;   // ระหว่างรออ่าน ผู้ใช้กดเปลี่ยนไปแล้ว → ใช้ค่าที่กด
      set({ enabled: enabled !== '0', sound: sound !== '0', loaded: true });
    } catch {
      set({ loaded: true });   // อ่านไม่ได้ = ใช้ค่าเริ่มต้น (เปิด)
    }
  },

  setEnabled: (on) => {
    set({ enabled: on, loaded: true });
    AsyncStorage.setItem(EVE_TOUR_ENABLED_KEY, on ? '1' : '0').catch(() => undefined);
  },

  setSound: (on) => {
    set({ sound: on, loaded: true });
    AsyncStorage.setItem(EVE_TOUR_SOUND_KEY, on ? '1' : '0').catch(() => undefined);
  },
}));
