/**
 * riderPresence — กติกา "ไรเดอร์กำลังเปิดรับงานอยู่ไหม" ฝั่งแอป (logic ล้วน ไม่มี React / ไม่ยิง API)
 *
 * ทำไมต้องจำในเครื่อง: ตัวส่งตำแหน่งกลาง (RiderPresenceKeeper) อยู่ทุกหน้าของแอป ผู้ใช้ทั่วไปที่ไม่ใช่ไรเดอร์
 * ต้องไม่เสีย API สักครั้ง → จำผลล่าสุดของบัญชีนี้ไว้ แล้วทำงานเฉพาะตอนที่เคยเปิดรับงาน
 *
 * - online       = ล่าสุดบัญชีนี้เปิดรับงานอยู่ (ว่าง หรือกำลังส่งงาน)
 * - autoOffline  = เคยเปิดรับงานไว้ แต่ server บอกว่าปิดไปแล้ว (ไม่ได้กดปิดเองในเครื่องนี้) → ต้องบอกไรเดอร์ให้ชัด
 * - alerted      = เด้งบอกไปแล้วหนึ่งครั้ง (ไม่เด้งซ้ำทุกครั้งที่สลับกลับเข้าแอป)
 */

export interface RiderPresence {
  userId: string | null;
  online: boolean;
  autoOffline: boolean;
  alerted: boolean;
}

export type RiderPresenceEvent =
  /** กดเริ่มรับงานสำเร็จในเครื่องนี้ */
  | { type: 'user_online' }
  /** กดหยุดรับงานในเครื่องนี้ */
  | { type: 'user_offline' }
  /** สถานะที่ server ตอบมา · active = บัญชียังรับงานได้ (อนุมัติแล้ว ไม่ถูกระงับ) */
  | { type: 'server'; availability: string | null | undefined; active?: boolean }
  /** แสดงข้อความ "ระบบปิดรับงานให้" แล้ว */
  | { type: 'alerted' };

export const EMPTY_PRESENCE: RiderPresence = { userId: null, online: false, autoOffline: false, alerted: false };

/** ส่งตำแหน่งทุกกี่มิลลิวินาทีตอนเปิดรับงานและเปิดแอปอยู่ */
export const PRESENCE_PING_MS = 45_000;
/** มีจุดอื่นเพิ่งส่งตำแหน่งไปแล้ว (หน้างานใกล้ฉัน / ติดตามงาน) ภายในเท่านี้ → รอบนี้ไม่ต้องส่งซ้ำ */
export const PRESENCE_RECENT_MS = 30_000;
/** กลับเข้าแอปถี่ๆ → ถาม server ไม่เกินหนึ่งครั้งต่อช่วงนี้ */
export const PRESENCE_RECHECK_MS = 30_000;

export const presenceFor = (state: RiderPresence, userId: string | null): RiderPresence =>
  userId !== null && state.userId === userId ? state : { ...EMPTY_PRESENCE, userId };

/** คำนวณสถานะถัดไป — คืนตัวเดิมถ้าไม่มีอะไรเปลี่ยน (กัน re-render / เขียนเครื่องซ้ำ) */
export const nextPresence = (prev: RiderPresence, event: RiderPresenceEvent): RiderPresence => {
  const set = (patch: Partial<RiderPresence>): RiderPresence => {
    const next = { ...prev, ...patch };
    return next.online === prev.online && next.autoOffline === prev.autoOffline && next.alerted === prev.alerted ? prev : next;
  };

  switch (event.type) {
    case 'user_online':
      return set({ online: true, autoOffline: false, alerted: false });
    case 'user_offline':
      return set({ online: false, autoOffline: false, alerted: false });
    case 'alerted':
      return prev.autoOffline ? set({ alerted: true }) : prev;
    case 'server': {
      // บัญชีถูกระงับ/ยังไม่อนุมัติ → หยุดส่งตำแหน่ง และไม่ชวนให้กดเริ่มรับงาน (หน้าไรเดอร์บอกเหตุผลของบัญชีอยู่แล้ว)
      if (event.active === false) return set({ online: false, autoOffline: false, alerted: false });
      if (event.availability === 'online' || event.availability === 'busy') {
        return set({ online: true, autoOffline: false, alerted: false });
      }
      if (event.availability !== 'offline') return prev; // server ไม่ได้บอก (รุ่นเก่า/ข้อมูลไม่ครบ) → ไม่เดา
      return prev.online ? set({ online: false, autoOffline: true, alerted: false }) : prev;
    }
    default:
      return prev;
  }
};

/** อ่านค่าที่เก็บในเครื่อง (เสีย/คนละบัญชี = เริ่มใหม่) */
export const parsePresence = (raw: string | null, userId: string): RiderPresence => {
  const empty = { ...EMPTY_PRESENCE, userId };
  if (!raw) return empty;
  try {
    const value = JSON.parse(raw) as Partial<RiderPresence> | null;
    if (!value || String(value.userId) !== userId) return empty;
    return {
      userId,
      online: value.online === true,
      autoOffline: value.autoOffline === true && value.online !== true,
      alerted: value.alerted === true,
    };
  } catch {
    return empty;
  }
};

/** ถึงรอบส่งตำแหน่งหรือยัง — จุดอื่นเพิ่งส่งไป = ข้าม */
export const shouldPing = (presence: RiderPresence, lastSentAt: number, now: number): boolean =>
  presence.online && !(lastSentAt > 0 && now - lastSentAt < PRESENCE_RECENT_MS);
