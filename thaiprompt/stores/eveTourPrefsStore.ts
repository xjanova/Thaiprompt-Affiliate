/**
 * ค่าตั้งของโหมดสอน (น้อง Eve) — เจ้าของสั่ง 2026-12-22: "เลือกเปิดปิดมันได้" + "มีเสียงเหมือนเว็บ"
 *
 * - enabled: แสดงปุ่ม "สอน" ข้างจอ + ให้เริ่มสอนเองในหน้าที่ตั้งไว้ (เช่นหน้าสมัคร) · ปิด = ไม่มีทั้งสองอย่าง
 *   (ปุ่มเริ่มสอนที่ผู้ใช้กดเองในหน้าห้องเรียน/การ์ดคู่มือ ยังใช้ได้ — ผู้ใช้ขอเอง)
 * - sound: น้อง Eve อ่านคำอธิบายแต่ละขั้นออกเสียง (คีย์เดียวกับเว็บ eve-tour-sound: '0' = ปิด)
 *
 * - avatar: แสดงตัวน้อง Eve (ตัวเดียวกับเว็บ) บนปุ่ม สอน และการ์ดสอน · ปิด = เหลือแต่ข้อความ
 * - docked: น้อง Eve อยู่เป็นไอคอนบนหัวหน้าจอ ไม่ลอยข้างจอ (เจ้าของสั่ง 2026-12-24: ตัวลอยบังเนื้อหา)
 *   เป็นค่าเริ่มต้นตั้งแต่ 2026-12-27 เพราะปุ่มลอยบังปุ่มอื่น เช่น ส่งคำตอบ · ผู้ใช้ที่เลือกให้ลอยเอง (เก็บ '0') ยังได้แบบลอย
 *
 * เก็บในเครื่องด้วย AsyncStorage · ค่าเริ่มต้นเปิดทั้งหมด และอยู่บนหัวหน้าจอ
 */

import { create } from 'zustand';
import AsyncStorage from '@react-native-async-storage/async-storage';

export const EVE_TOUR_ENABLED_KEY = 'eve_tour_enabled';
export const EVE_TOUR_SOUND_KEY = 'eve-tour-sound';
export const EVE_TOUR_AVATAR_KEY = 'eve_tour_avatar';
export const EVE_TOUR_DOCKED_KEY = 'eve_tour_docked';

interface EveTourPrefsState {
  enabled: boolean;
  sound: boolean;
  avatar: boolean;
  docked: boolean;
  loaded: boolean;
  load: () => Promise<void>;
  setEnabled: (on: boolean) => void;
  setSound: (on: boolean) => void;
  setAvatar: (on: boolean) => void;
  setDocked: (on: boolean) => void;
}

export const useEveTourPrefs = create<EveTourPrefsState>((set, get) => ({
  enabled: true,
  sound: true,
  avatar: true,
  docked: true,
  loaded: false,

  // อ่านจากเครื่องครั้งเดียว — เรียกซ้ำจากหลายหน้าไม่ทับค่าที่ผู้ใช้เพิ่งกดเปลี่ยน (setItem ยังเขียนไม่เสร็จ)
  load: async () => {
    if (get().loaded) return;
    try {
      const [enabled, sound, avatar, docked] = await Promise.all([
        AsyncStorage.getItem(EVE_TOUR_ENABLED_KEY),
        AsyncStorage.getItem(EVE_TOUR_SOUND_KEY),
        AsyncStorage.getItem(EVE_TOUR_AVATAR_KEY),
        AsyncStorage.getItem(EVE_TOUR_DOCKED_KEY),
      ]);
      if (get().loaded) return;   // ระหว่างรออ่าน ผู้ใช้กดเปลี่ยนไปแล้ว → ใช้ค่าที่กด
      set({ enabled: enabled !== '0', sound: sound !== '0', avatar: avatar !== '0', docked: docked !== '0', loaded: true });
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

  setAvatar: (on) => {
    set({ avatar: on, loaded: true });
    AsyncStorage.setItem(EVE_TOUR_AVATAR_KEY, on ? '1' : '0').catch(() => undefined);
  },

  setDocked: (on) => {
    set({ docked: on, loaded: true });
    AsyncStorage.setItem(EVE_TOUR_DOCKED_KEY, on ? '1' : '0').catch(() => undefined);
  },
}));
