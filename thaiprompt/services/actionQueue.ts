/**
 * คิวปุ่มสถานะตอนเน็ตหลุด (2026-12-25) — กดแล้วแอปจำไว้ ส่งให้เองเมื่อเน็ตกลับมา
 *
 * ใช้กับปุ่มที่ส่งซ้ำแล้วไม่เกิดผลสองครั้งเท่านั้น (server ตอบเหมือนเดิมเมื่อสถานะถึงแล้ว)
 *   - ร้านตลาดไทยพร้อม: รับออเดอร์ / เริ่มเตรียม / พร้อม / ส่งมอบ
 *   - ร้าน e-commerce: ยืนยันรับออเดอร์ / ของพร้อมให้มารับ
 *   - ไรเดอร์: กำลังไปร้าน / รับของแล้ว / กำลังไปส่ง
 * ห้ามใส่: รับงานไรเดอร์ (คนอื่นรับไปแล้วได้) · ยกเลิก (คืนเงิน ต้องเห็นผลทันที) · เพิ่มเวลา/โบนัส (ส่งซ้ำ = บวกสองรอบ)
 *
 * กติกา
 *   - เข้าคิวเฉพาะตอนส่งไม่ถึง server (status 0) — server ปฏิเสธ = แจ้งผู้ใช้ทันทีตามเดิม
 *   - ผูกกับบัญชีที่กด: เปลี่ยนบัญชี/ออกจากระบบ = ทิ้ง ไม่ส่งแทนกัน
 *   - ส่งเรียงตามที่กดของงานเดียวกัน · เก่าเกินกำหนด = ทิ้งแล้วบอกผู้ใช้
 *
 * ไฟล์นี้ไม่รู้จัก API/หน้าจอ — ตัวส่งจริงอยู่ที่ components/queue/ActionQueueHost.tsx
 */

import AsyncStorage from '@react-native-async-storage/async-storage';
import { useMemo, useSyncExternalStore } from 'react';

const STORAGE_KEY = '@thaiprompt:action_queue_v1';

export type QueuedKind = 'fm_order' | 'shop_order' | 'rider_status';

export interface QueuedPayload {
  prep_minutes?: number;
  rider?: { package_size?: string; rider_bonus?: number; package_weight_kg?: number; rider_pick?: 'nearby' | 'rider'; pick_rider_id?: number };
}

export interface QueuedAction {
  id: string;
  userId: number;
  kind: QueuedKind;
  /** ออเดอร์/งานที่กด */
  targetId: number;
  action: string;
  payload?: QueuedPayload;
  /** ข้อความไทยสั้นๆ ที่บอกผู้ใช้ว่ารอส่งอะไรอยู่ เช่น "#4821 รับออเดอร์ 15 นาที" */
  label: string;
  createdAt: number;
}

/** ผลการส่งหนึ่งรายการ (ชุดย่อยของ ApiResult) */
export type SendResult = { success: true } | { success: false; status: number; code: string; message: string };

export interface FlushDeps {
  userId: number | null;
  send: (item: QueuedAction, now: number) => Promise<SendResult>;
  /** ส่งไม่ได้ถาวร (server ปฏิเสธ / เก่าเกินไป) → บอกผู้ใช้ */
  onDropped: (item: QueuedAction, reason: { kind: 'expired' } | { kind: 'rejected'; code: string; message: string }) => void;
  onSent?: (item: QueuedAction) => void;
  now?: () => number;
}

/** รับออเดอร์ช้าเกินนี้ไม่มีประโยชน์แล้ว (ลูกค้าไม่รอ / ระบบยกเลิกให้แล้ว) */
export const ACCEPT_EXPIRE_MS = 15 * 60_000;
export const STATUS_EXPIRE_MS = 2 * 60 * 60_000;

export const expiresAfter = (item: Pick<QueuedAction, 'action'>): number =>
  item.action === 'accept' || item.action === 'confirm' ? ACCEPT_EXPIRE_MS : STATUS_EXPIRE_MS;

/**
 * เวลาทำที่เหลือจริงตอนส่ง — ร้านบอก 15 นาทีตอน 12:00 แต่ส่งได้ตอน 12:04 = เหลือ 11 นาที
 * (ลูกค้าต้องเห็นเวลาเสร็จตามที่ร้านตั้งใจ ไม่ใช่เลื่อนไปตามเน็ต)
 */
export const remainingPrepMinutes = (item: Pick<QueuedAction, 'payload' | 'createdAt'>, now: number): number | undefined => {
  const minutes = item.payload?.prep_minutes;
  if (!minutes) return undefined;
  return Math.max(1, minutes - Math.floor(Math.max(0, now - item.createdAt) / 60_000));
};

let items: QueuedAction[] = [];
let hydration: Promise<void> | null = null;
let flushing = false;
let sequence = 0;
/** ลำดับการบันทึก — เขียนลงเครื่องทีละครั้ง ไม่ให้ของเก่าทับของใหม่ */
let writing: Promise<void> = Promise.resolve();
const listeners = new Set<() => void>();

const isQueuedAction = (value: unknown): value is QueuedAction => {
  const v = value as Partial<QueuedAction> | null;
  return (
    !!v &&
    typeof v === 'object' &&
    typeof v.id === 'string' &&
    typeof v.userId === 'number' &&
    (v.kind === 'fm_order' || v.kind === 'shop_order' || v.kind === 'rider_status') &&
    typeof v.targetId === 'number' &&
    typeof v.action === 'string' &&
    typeof v.label === 'string' &&
    typeof v.createdAt === 'number'
  );
};

const commit = (next: QueuedAction[]): Promise<void> => {
  items = next;
  listeners.forEach((listener) => listener());
  writing = writing.then(async () => {
    try {
      if (next.length === 0) await AsyncStorage.removeItem(STORAGE_KEY);
      else await AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch {
      // เก็บลงเครื่องไม่ได้ (พื้นที่เต็ม) → ยังอยู่ในหน่วยความจำ ส่งได้ตราบที่แอปยังเปิดอยู่
    }
  });
  return writing;
};

/** อ่านของที่ค้างไว้จากรอบก่อน (ครั้งเดียวต่อการเปิดแอป) */
export const hydrateActionQueue = (): Promise<void> => {
  if (!hydration) {
    hydration = (async () => {
      try {
        const raw = await AsyncStorage.getItem(STORAGE_KEY);
        const saved: unknown = raw ? JSON.parse(raw) : [];
        const restored = Array.isArray(saved) ? saved.filter(isQueuedAction) : [];
        if (restored.length === 0) return;
        const known = new Set(items.map((i) => i.id));
        items = [...restored.filter((i) => !known.has(i.id)), ...items];
        listeners.forEach((listener) => listener());
      } catch {
        // ข้อมูลเสีย → เริ่มคิวใหม่
      }
    })();
  }
  return hydration;
};

export const getQueuedActions = (): readonly QueuedAction[] => items;

/** เก็บปุ่มที่กดไว้ — ปุ่มเดิมของงานเดิมที่ยังรอส่งอยู่ = แทนที่ (กดซ้ำไม่งอก) */
export const enqueueAction = async (input: Omit<QueuedAction, 'id' | 'createdAt'>, now: number = Date.now()): Promise<QueuedAction> => {
  await hydrateActionQueue();
  const item: QueuedAction = { ...input, id: `${now}-${++sequence}`, createdAt: now };
  await commit([
    ...items.filter((i) => !(i.kind === item.kind && i.targetId === item.targetId && i.action === item.action)),
    item,
  ]);
  return item;
};

/** ยกเลิกปุ่มที่รอส่งของออเดอร์/งานนี้ (ผู้ใช้กดยกเลิก หรือ server บอกว่าสถานะผ่านไปแล้ว) */
export const dropQueued = async (kind: QueuedKind, targetId: number): Promise<void> => {
  await hydrateActionQueue();
  if (items.some((i) => i.kind === kind && i.targetId === targetId)) {
    await commit(items.filter((i) => !(i.kind === kind && i.targetId === targetId)));
  }
};

export const clearActionQueue = async (): Promise<void> => {
  await hydrateActionQueue();
  if (items.length > 0) await commit([]);
};

const removeById = (id: string): Promise<void> => commit(items.filter((i) => i.id !== id));

/**
 * ส่งของที่ค้างตามลำดับที่กด — เรียกซ้อนได้ (ทำทีละรอบ)
 *
 * - ยังไม่มีเน็ต (status 0) → หยุดทั้งรอบ รอรอบหน้า
 * - server ขัดข้อง/ถามถี่ไป/ยังไม่ล็อกอิน (5xx, 429, 401) → เก็บไว้ ข้ามปุ่มถัดไปของงานเดียวกัน
 * - server ปฏิเสธ (4xx อื่น) → ทิ้งปุ่มนี้และปุ่มที่ตามมาของงานเดียวกัน แล้วบอกผู้ใช้
 */
export const flushActionQueue = async ({ userId, send, onDropped, onSent, now = Date.now }: FlushDeps): Promise<void> => {
  await hydrateActionQueue();
  if (flushing || !userId || items.length === 0) return;
  flushing = true;
  try {
    // ของบัญชีอื่น = ทิ้งเงียบๆ (คนกดไม่ได้อยู่ตรงนี้แล้ว)
    if (items.some((i) => i.userId !== userId)) await commit(items.filter((i) => i.userId === userId));

    const held = new Set<string>();
    const tried = new Set<string>();
    // หยิบทีละรายการจากคิวจริง — กดปุ่มเพิ่มระหว่างกำลังส่ง ก็ส่งต่อให้ในรอบเดียวกัน
    for (let item = items[0]; item; item = items.find((i) => !tried.has(i.id)) as QueuedAction) {
      tried.add(item.id);
      const key = `${item.kind}:${item.targetId}`;
      // รายการก่อนหน้าของงานนี้ยังส่งไม่ได้ → ห้ามส่งแซง
      if (held.has(key)) continue;

      if (now() - item.createdAt > expiresAfter(item)) {
        await removeById(item.id);
        onDropped(item, { kind: 'expired' });
        continue;
      }

      const result = await send(item, now());
      if (result.success) {
        await removeById(item.id);
        onSent?.(item);
      } else if (result.status === 0) {
        return;
      } else if (result.status >= 500 || result.status === 429 || result.status === 401 || result.status === 408) {
        held.add(key);
      } else {
        await dropQueued(item.kind, item.targetId);
        onDropped(item, { kind: 'rejected', code: result.code, message: result.message });
      }
    }
  } finally {
    flushing = false;
  }
};

const subscribe = (listener: () => void): (() => void) => {
  listeners.add(listener);
  return () => listeners.delete(listener);
};

export const subscribeActionQueue = subscribe;

/** ปุ่มที่รอส่งทั้งหมด (อัปเดตเองเมื่อคิวเปลี่ยน) */
export const useActionQueue = (): readonly QueuedAction[] =>
  useSyncExternalStore(subscribe, getQueuedActions, getQueuedActions);

/** ปุ่มล่าสุดที่รอส่งของออเดอร์/งานนี้ (ไม่มี = null) */
export const useQueuedAction = (kind: QueuedKind, targetId: number | null | undefined): QueuedAction | null => {
  const all = useActionQueue();
  return useMemo(() => {
    if (!targetId) return null;
    const mine = all.filter((i) => i.kind === kind && i.targetId === targetId);
    return mine[mine.length - 1] ?? null;
  }, [all, kind, targetId]);
};

/** ล้างสถานะในหน่วยความจำ (ใช้ในเทสต์ — จำลองปิดแล้วเปิดแอปใหม่) */
export const resetActionQueueForTest = (): void => {
  items = [];
  hydration = null;
  flushing = false;
  writing = Promise.resolve();
};
