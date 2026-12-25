/**
 * เสียงเตือนวน "ออเดอร์ยังรอร้านกดรับ" ระหว่างเปิดแอปอยู่ (ส่วนตัดสินใจ ไม่แตะ native — ทดสอบได้)
 *
 * กติกา
 * - ออเดอร์ใหม่ดังครั้งแรกจาก push แล้ว → ดังซ้ำทุก ~20 วินาที นานสุด 10 นาทีต่อออเดอร์
 * - ก่อนดังทุกครั้งถาม server ก่อนว่าออเดอร์ยังรออยู่และร้านยังเปิด
 *   → กดรับ/ปฏิเสธจากเครื่องอื่นหรือจากเว็บ เสียงก็หยุดเอง ไม่ต้องพึ่งว่าหน้าไหนจำได้ว่าต้องสั่งหยุด
 * - เปิดดูออเดอร์นั้น / แตะแจ้งเตือน / ปิดร้าน / ออกจากระบบ = หยุดทันที และไม่กลับมาวนอีกสำหรับออเดอร์นั้น
 *   (ข้อความเตือนรอบถัดไปจากเซิร์ฟเวอร์ยังดังครั้งละหนึ่งหนตามปกติ)
 * - เน็ตหลุด ถามไม่ได้ = ยังดังต่อ (ร้านต้องรู้) จนครบเวลาสูงสุด
 * - รอหลายออเดอร์พร้อมกัน = ดังครั้งเดียวต่อรอบ ไม่ซ้อนเสียง
 */

export const REPEAT_MS = 20_000;
export const MAX_ALARM_MS = 10 * 60_000;
/** กลับเข้าแอป → รอสั้นๆ ก่อนดัง (แตะแจ้งเตือนเข้ามา หน้าออเดอร์กำลังเปิดอยู่) */
export const RESUME_MS = 5_000;
/** ถาม server เกินนี้ = ถือว่ายังไม่รู้คำตอบ */
export const CHECK_TIMEOUT_MS = 6_000;
/** ออเดอร์ค้างเยอะ → ถาม server รอบละไม่เกินนี้ (ใบล่าสุดก่อน) กันยิงถี่จนโดนจำกัด */
export const MAX_CHECKS_PER_TICK = 5;

export type OrderSource = 'shop' | 'fresh-market';
/** waiting = ยังรอกดรับ · done = ไม่ต้องรับแล้ว · closed = ร้านปิด · unknown = ถามไม่ได้ */
export type OrderWaitState = 'waiting' | 'done' | 'closed' | 'unknown';

export interface OrderAlarmRef {
  source: OrderSource;
  orderId: number;
}

export interface OrderAlarmEntry extends OrderAlarmRef {
  title: string;
  body: string;
  data: Record<string, unknown>;
  channelId: string | null;
  sound: string;
  /** รหัสในถาดแจ้งเตือนที่ต้องเก็บออกเมื่อออเดอร์นี้จบ */
  trayIds: string[];
  /** เวลาที่ออเดอร์นี้เริ่มเตือน (ms) */
  startedAt: number;
}

export interface OrderAlarmDeps {
  now: () => number;
  setTimer: (fn: () => void, ms: number) => unknown;
  clearTimer: (timer: unknown) => void;
  check: (ref: OrderAlarmRef) => Promise<OrderWaitState>;
  /** ดังหนึ่งครั้ง · others = จำนวนออเดอร์อื่นที่ยังรออยู่ด้วย */
  ring: (entry: OrderAlarmEntry, others: number) => Promise<unknown>;
  dismiss: (trayIds: string[]) => void;
}

export const orderAlarmKey = (ref: OrderAlarmRef): string => `${ref.source}:${ref.orderId}`;
/** รหัสในถาดของเสียงเตือนวน (หนึ่งออเดอร์ = หนึ่งรายการ) */
export const orderAlarmTrayId = (ref: OrderAlarmRef): string => `np-order-${ref.source}-${ref.orderId}`;

const WAITING_VOICES = ['seller_new_order', 'seller_order_reminder', 'seller_order_urgent'];

const positiveId = (value: unknown): number | null => {
  const n = typeof value === 'number' ? value : typeof value === 'string' && value.trim() !== '' ? Number(value) : NaN;
  return Number.isSafeInteger(n) && n > 0 ? n : null;
};

/** ข้อความนี้คือ "ออเดอร์รอร้านกดรับ" ไหม (null = ไม่ใช่) */
export const orderAlarmRefFrom = (raw: unknown): OrderAlarmRef | null => {
  if (raw === null || typeof raw !== 'object') return null;
  const data = raw as Record<string, unknown>;
  if (data.role !== 'seller' || !WAITING_VOICES.includes(String(data.voice))) return null;
  const orderId = positiveId(data.order_id);
  if (!orderId) return null;
  if (data.type === 'fresh_market_order') return { source: 'fresh-market', orderId };
  if (data.type === 'shop_order') return { source: 'shop', orderId };
  return null;
};

/** หน้าที่เปิดอยู่คือหน้าของออเดอร์ไหนฝั่งร้าน (null = ไม่ใช่หน้าออเดอร์ใดออเดอร์หนึ่ง) */
export const openedOrderFrom = (pathname: string, focus?: unknown): OrderAlarmRef | null => {
  const shop = /^\/merchant\/order\/(\d+)\/?$/.exec(pathname);
  if (shop) {
    const orderId = positiveId(shop[1]);
    return orderId ? { source: 'shop', orderId } : null;
  }
  const fresh = /^\/taladsod\/order\/(\d+)\/?$/.exec(pathname);
  if (fresh) {
    const orderId = positiveId(fresh[1]);
    return orderId ? { source: 'fresh-market', orderId } : null;
  }
  // หน้ารายการออเดอร์ตลาดไทยพร้อมเปิดค้างไว้เฉยๆ ยังต้องดัง — นับว่าเปิดดูเฉพาะตอนพามาที่ออเดอร์นั้น (focus)
  if (/^\/merchant\/taladsod\/orders\/?$/.test(pathname)) {
    const orderId = positiveId(Array.isArray(focus) ? focus[0] : focus);
    return orderId ? { source: 'fresh-market', orderId } : null;
  }
  return null;
};

export class OrderAlarm {
  private entries = new Map<string, OrderAlarmEntry>();
  /** ออเดอร์ที่ไม่ต้องวนอีก (เปิดดูแล้ว / รับแล้ว / ครบเวลา) */
  private finished = new Set<string>();
  private openedKey: string | null = null;
  private active = true;
  private timer: unknown = null;
  /** เปลี่ยนทุกครั้งที่หยุดทั้งหมด — ผลที่ค้างรอ server อยู่ก่อนหน้านั้นห้ามทำให้ดัง */
  private generation = 0;
  private ticking = false;

  constructor(private deps: OrderAlarmDeps) {}

  /** จำนวนออเดอร์ที่กำลังวนอยู่ */
  get size(): number {
    return this.entries.size;
  }

  /**
   * ออเดอร์เข้ามา/ถูกเตือนอีกรอบ (เสียงแรกดังไปแล้วจาก push)
   *
   * @param firstDelay เวลาก่อนดังครั้งถัดไป
   */
  add(entry: OrderAlarmEntry, firstDelay: number = REPEAT_MS): void {
    const key = orderAlarmKey(entry);
    if (this.finished.has(key) || this.openedKey === key) return;
    if (this.deps.now() - entry.startedAt >= MAX_ALARM_MS) return;

    const old = this.entries.get(key);
    this.entries.set(key, {
      ...entry,
      // เตือนซ้ำของออเดอร์เดิมไม่ต่อเวลาสูงสุดออกไป
      startedAt: old ? Math.min(old.startedAt, entry.startedAt) : entry.startedAt,
      trayIds: [...new Set([...(old?.trayIds ?? []), ...entry.trayIds])],
    });
    this.schedule(firstDelay);
  }

  /** หยุดเตือนออเดอร์นี้ และไม่วนอีก */
  stop(ref: OrderAlarmRef): void {
    this.finish(orderAlarmKey(ref));
  }

  /** บอกว่ากำลังเปิดหน้าออเดอร์ไหนอยู่ (null = ไม่ได้เปิด) */
  setOpened(ref: OrderAlarmRef | null): void {
    this.openedKey = ref ? orderAlarmKey(ref) : null;
    if (this.openedKey) this.finish(this.openedKey);
  }

  /** แอปอยู่หน้าจอไหม — พับแอปแล้วไม่วน (เซิร์ฟเวอร์ส่งเตือนให้เองตอนอยู่เบื้องหลัง) */
  setActive(active: boolean): void {
    if (this.active === active) return;
    this.active = active;
    if (active) this.schedule(RESUME_MS);
    else this.clearTimer();
  }

  /** หยุดทั้งหมดและลืมทุกอย่าง (ออกจากระบบ / เปลี่ยนบัญชี) */
  stopAll(): void {
    this.generation += 1;
    const trayIds = [...this.entries.values()].flatMap((entry) => this.trayIdsOf(entry));
    this.entries.clear();
    this.finished.clear();
    this.openedKey = null;
    this.clearTimer();
    if (trayIds.length > 0) this.deps.dismiss(trayIds);
  }

  private trayIdsOf(entry: OrderAlarmEntry): string[] {
    return [...new Set([...entry.trayIds, orderAlarmTrayId(entry)])];
  }

  private finish(key: string, clearTray = true): void {
    const entry = this.entries.get(key);
    this.entries.delete(key);
    this.finished.add(key);
    if (entry && clearTray) this.deps.dismiss(this.trayIdsOf(entry));
    if (this.entries.size === 0) this.clearTimer();
  }

  private clearTimer(): void {
    if (this.timer !== null) this.deps.clearTimer(this.timer);
    this.timer = null;
  }

  private schedule(ms: number): void {
    this.clearTimer();
    if (!this.active || this.entries.size === 0) return;
    this.timer = this.deps.setTimer(() => {
      this.timer = null;
      this.tick().catch(() => {});
    }, ms);
  }

  private async checkSafely(ref: OrderAlarmRef): Promise<OrderWaitState> {
    let timer: unknown = null;
    try {
      return await Promise.race([
        this.deps.check(ref).catch((): OrderWaitState => 'unknown'),
        new Promise<OrderWaitState>((resolve) => {
          timer = this.deps.setTimer(() => resolve('unknown'), CHECK_TIMEOUT_MS);
        }),
      ]);
    } finally {
      if (timer !== null) this.deps.clearTimer(timer);
    }
  }

  private async tick(): Promise<void> {
    if (this.ticking || !this.active) return;
    this.ticking = true;
    const generation = this.generation;
    try {
      for (const [key, entry] of [...this.entries]) {
        // ครบเวลา = เลิกดัง แต่ยังทิ้งรายการไว้ในถาดให้เห็นว่ามีออเดอร์ค้าง
        if (this.deps.now() - entry.startedAt >= MAX_ALARM_MS) this.finish(key, false);
      }

      const refs = [...this.entries.values()].sort((a, b) => b.startedAt - a.startedAt).slice(0, MAX_CHECKS_PER_TICK);
      const results = await Promise.all(refs.map((entry) => this.checkSafely(entry)));
      // ระหว่างรอคำตอบ: ออกจากระบบไปแล้ว → ผลชุดนี้ใช้ไม่ได้
      if (generation !== this.generation) return;

      refs.forEach((entry, i) => {
        const key = orderAlarmKey(entry);
        if (!this.entries.has(key)) return;
        if (results[i] === 'done') this.finish(key);
        else if (results[i] === 'closed') this.finish(key, false);
      });

      if (!this.active || this.entries.size === 0) return;
      const waiting = [...this.entries.values()];
      // ดังของออเดอร์ที่เข้ามาล่าสุด แล้วบอกจำนวนที่เหลือในข้อความ
      const latest = waiting.reduce((a, b) => (b.startedAt > a.startedAt ? b : a));
      await this.deps.ring(latest, waiting.length - 1).catch(() => {});
    } finally {
      this.ticking = false;
      // schedule เองจะไม่ตั้งเวลาถ้าไม่มีออเดอร์เหลือหรือพับแอปอยู่ · มีตัวใหม่ตั้งเวลาไว้แล้วระหว่างรอ → ใช้ของใหม่
      if (this.timer === null) this.schedule(REPEAT_MS);
    }
  }
}
