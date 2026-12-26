/**
 * riderPresenceStore — ที่เก็บสถานะ "เปิดรับงานอยู่" ของบัญชีปัจจุบัน (หน่วยความจำ + AsyncStorage)
 *
 * ใครรู้สถานะจริงก็รายงานเข้ามาที่นี่ที่เดียว: หน้าไรเดอร์ · ปุ่มเริ่ม/หยุดรับงาน · ตัวส่งตำแหน่งกลาง (RiderPresenceKeeper)
 * เก็บเฉพาะเลขผู้ใช้ + ธงเปิด/ปิด ไม่เก็บพิกัด
 */

import { create } from 'zustand';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { EMPTY_PRESENCE, nextPresence, parsePresence, presenceFor, type RiderPresence, type RiderPresenceEvent } from './riderPresence';

const STORAGE_KEY = '@thaiprompt/rider_presence_v1';

interface RiderPresenceStore {
  presence: RiderPresence;
  /** อ่านค่าที่จำไว้ของบัญชีนี้ (เรียกตอนล็อกอิน/เปิดแอป) */
  hydrate: (userId: string) => Promise<void>;
  /** เวลาที่ผู้ใช้กดเริ่ม/หยุดรับงานล่าสุด (หน่วยความจำเท่านั้น) */
  userActionAt: number;
  /**
   * รายงานเหตุการณ์ของบัญชี userId
   * @param requestedAt เวลาที่เริ่มถาม server (เหตุการณ์ server) — คำตอบที่ถามไว้ก่อนผู้ใช้กดปุ่มถือว่าเก่า ไม่ใช้
   */
  report: (userId: string | number | null | undefined, event: RiderPresenceEvent, requestedAt?: number) => void;
}

const persist = (presence: RiderPresence) => {
  AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(presence)).catch(() => {
    // เขียนไม่ได้ก็ยังใช้ค่าในหน่วยความจำต่อได้
  });
};

export const useRiderPresenceStore = create<RiderPresenceStore>((set, get) => ({
  presence: EMPTY_PRESENCE,
  userActionAt: 0,

  hydrate: async (userId) => {
    if (get().presence.userId === userId) return;
    let raw: string | null = null;
    try {
      raw = await AsyncStorage.getItem(STORAGE_KEY);
    } catch {
      raw = null;
    }
    // ระหว่างอ่าน มีหน้าจออื่นรายงานสถานะจริงของบัญชีนี้มาแล้ว → ใช้ค่านั้น ไม่เขียนทับด้วยของเก่า
    if (get().presence.userId === userId) return;
    set({ presence: parsePresence(raw, userId) });
  },

  report: (userId, event, requestedAt) => {
    if (userId === null || userId === undefined) return;
    if (event.type === 'user_online' || event.type === 'user_offline') set({ userActionAt: Date.now() });
    else if (event.type === 'server' && requestedAt !== undefined && requestedAt < get().userActionAt) return;
    const id = String(userId);
    const base = presenceFor(get().presence, id);
    const next = nextPresence(base, event);
    if (next === get().presence) return;
    set({ presence: next });
    persist(next);
  },
}));
