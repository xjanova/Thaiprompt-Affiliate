/**
 * Blocked Users Store — เลขผู้ใช้ที่ฉันบล็อก ไว้ซ่อนคอมเมนต์และรีวิวของคนนั้นในแอปทันที
 *
 * - อยู่ในหน่วยความจำเท่านั้นและผูกกับบัญชี (เปลี่ยนบัญชี = เริ่มใหม่) · ของจริงอยู่ที่ server เสมอ
 * - load() ดึงจาก GET /moderation/blocks · ผิดพลาด = ใช้ของเดิม ไม่เตือนผู้ใช้
 * - ปลดบล็อกที่หน้า "รายชื่อที่บล็อก & รายงาน" แล้วกลับมา → load() ครั้งถัดไปแทนที่รายการทั้งชุด
 */

import { create } from 'zustand';
import { getMyBlocks } from '@/services/api/moderationApi';

interface BlockedUsersState {
  userId: number | null;
  ids: readonly number[];
  load: (userId: number | null | undefined) => Promise<void>;
  add: (userId: number | null | undefined, blockedUserId: number) => void;
}

const NONE: readonly number[] = [];

export const useBlockedUsersStore = create<BlockedUsersState>((set, get) => ({
  userId: null,
  ids: NONE,
  load: async (userId) => {
    if (!userId) {
      set({ userId: null, ids: NONE });
      return;
    }
    if (get().userId !== userId) set({ userId, ids: NONE });
    const res = await getMyBlocks();
    // เปลี่ยนบัญชีระหว่างรอ → ทิ้งผลของบัญชีเก่า
    if (!res.success || get().userId !== userId) return;
    set({ ids: Array.from(new Set(res.data.map((b) => b.target_user_id))) });
  },
  add: (userId, blockedUserId) => {
    if (!userId || !(blockedUserId > 0)) return;
    const mine = get().userId === userId ? get().ids : NONE;
    if (get().userId === userId && mine.includes(blockedUserId)) return;
    set({ userId, ids: [...mine, blockedUserId] });
  },
}));

/** ตัดรายการของคนที่บล็อกออก (ไม่มีเลขผู้ใช้ = เก็บไว้) */
export const withoutBlocked = <T extends { user_id?: number | null }>(items: readonly T[], blockedIds: readonly number[]): T[] =>
  blockedIds.length === 0 ? [...items] : items.filter((i) => !i.user_id || !blockedIds.includes(i.user_id));
