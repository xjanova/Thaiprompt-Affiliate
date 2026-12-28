/**
 * น้อง Eve — โหมดสอนการใช้งานในแอป (สปอตไลต์ทีละขั้น แบบจับมือทำ)
 *
 * บทสอนชุดเดียวกับหน้าเว็บ (ดึงจาก /api/v1/eve/tours?platform=app) — ไม่เรียก AI
 *
 * ใช้งาน
 *   1) <EveTourProvider> ครอบทั้งแอป (app/_layout.tsx) แล้ววาง <EveTourHost /> ไว้ท้ายสุด
 *   2) ในจอที่สอน ครอบจุดที่ชี้ด้วย <TourTarget id="order.cart.items"> ... </TourTarget>
 *      ช่องกรอกที่บังคับ ส่ง filled={!!value} ให้รู้ว่ากรอกแล้ว
 *   3) จอที่เลื่อนได้ ใช้ <TourScrollView> แทน ScrollView → เลื่อนไปหาจุดที่สอนให้เอง
 *
 * พฤติกรรม (ตรงกับเว็บ)
 *   - หรี่จอรอบจุดสปอตไลต์ แตะนอกกรอบไม่ได้ (แผ่นทึบรับแตะไว้ + เตือน)
 *   - info: อ่านแล้วกด ถัดไป · input/select: ใช้ในกรอบได้ · click: กรอบกระพริบ ต้องแตะตรงนั้นถึงไปต่อ
 *   - ไม่ทำตามสักพัก → น้อง Eve เตือน · มีปุ่ม ยกเลิกการสอน ตลอด (ปุ่มย้อนกลับของ Android ก็ออกได้)
 *   - ระหว่างสอน ปุ่มน้อง Eve ถูกซ่อน ไม่บังจุดที่สอน
 *
 * เจ้าของสั่ง 2026-12-22
 *   - เปิด/ปิดได้: ตั้งค่า > ระบบสอนน้อง Eve (ปิด = ไม่มีปุ่ม "สอน" และไม่เริ่มสอนเอง) — stores/eveTourPrefsStore
 *   - ห้ามข้ามขั้น: ไม่มีปุ่ม "ข้ามขั้นนี้" อีกแล้ว · ขั้นที่ต้องแตะ = ต้องแตะจุดจริงเท่านั้น
 *     ปุ่ม ถัดไป กดได้เมื่อน้อง Eve อ่านจบ (เปิดเสียง) หรือครบเวลาอ่านขั้นต่ำ (ปิดเสียง)
 *   - ขั้นต้องตรงกับหน้าจอเสมอ (กติกาอยู่ใน tourLogic.ts): ออกจากหน้าที่สอน / หาจุดที่ต้องสอนไม่เจอ / จุดหายไป
 *     = หยุดการสอนเอง แล้วน้อง Eve บอกเหตุผล · ขั้นที่ต้องแตะ แตะแล้วจอไม่เปลี่ยนจริง (ฟอร์มยังไม่ผ่าน) = อยู่ขั้นเดิม
 *   - ตัวน้อง Eve เป็นตัวเดียวกับบนเว็บ (components/eve/EveAvatar) — แสดงหรือซ่อนได้ในตั้งค่า
 *   - มีเสียงเหมือนเว็บ: อ่านชื่อขั้น + คำอธิบายด้วยเสียงเดียวกับเว็บ (services/eveVoice → /eve/tts) · ปุ่ม เสียง เปิด/ปิด บนการ์ด
 *
 * เจ้าของสั่ง 2026-12-24 (ปุ่มลอยบังเนื้อหา)
 *   - ปุ่มลอยมีปุ่มปิด (กากบาท) · ปิดแล้วน้อง Eve ไปอยู่เป็นไอคอนบนหัวหน้าจอ (<EveDockButton /> ใน ScreenHeader และหัวของหน้าหลัก)
 *   - ตั้งแต่ 2026-12-27 อยู่บนหัวหน้าจอเป็นค่าเริ่มต้น ลอยข้างจอเฉพาะเมื่อผู้ใช้เลือกเอง
 *   - จอที่ไม่มีหัว = เหลือแท็บเล็กชิดขอบจอ · กลับไปลอยได้จากแผ่นเลือกบทสอน หรือ ตั้งค่า > ระบบสอนน้อง Eve
 *
 * ⚠️ ห้ามมีอีโมจิในข้อความใดๆ ของโหมดนี้ (เจ้าของสั่ง)
 */

import React, {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
} from 'react';
import {
  AccessibilityInfo,
  Animated,
  AppState,
  BackHandler,
  Dimensions,
  Easing,
  type GestureResponderEvent,
  Keyboard,
  Modal,
  Platform,
  Pressable,
  ScrollView,
  type ScrollViewProps,
  type StyleProp,
  StyleSheet,
  Text,
  ToastAndroid,
  View,
  type ViewProps,
  type ViewStyle,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect, usePathname, useSegments } from 'expo-router';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { loadEveTours, toursForScreen, type Tour, type TourStep } from '@/services/api/eveTourApi';
import { minReadMs, onVoicePlaying, speak, stopSpeaking } from '@/services/eveVoice';
import { useEveTourPrefs } from '@/stores/eveTourPrefsStore';
import { EveAvatar } from '../EveAvatar';
import type { EveEmotion } from '../eveFace';
import {
  clickOutcome,
  type HasTarget,
  isTourScreen,
  nextIndex,
  prevIndex,
  restIsOptional,
  stopMessage,
  type StopReason,
  teachableTours,
} from './tourLogic';

const IDLE_MS = 9000;
const PAD = 8;
/** หาเป้าทุกกี่ ms */
const SEEK_MS = 280;
/** หาไม่เจอกี่รอบถึงตัดสิน: ขั้น optional ~1.4 วิ (เพิ่งแตะ/จอกำลังโหลด ~4.5 วิ) · ขั้นที่ต้องมี ~4 วิ · เคยเจอแล้วหาย ~6 วิ */
const SEEK_OPTIONAL = 5;
const SEEK_AFTER_CLICK = 16;
const SEEK_REQUIRED = 14;
const SEEK_LOST = 22;
/** แตะแล้วรอดูว่าจอเปลี่ยนจริงไหม (ครั้งละ 200 ms สูงสุด ~4 วิ) */
const VERIFY_MS = 200;
const VERIFY_TRIES = 20;
/** นิ้วขยับเกินนี้ = เลื่อนจอ ไม่ใช่แตะ */
const TAP_SLOP = 12;
const NOTICE_MS = 10000;
const C = {
  dim: 'rgba(10,8,24,0.74)',
  purple: '#7a5cff',
  purpleSoft: '#f1ecff',
  ink: '#2f2450',
  body: '#4a3f6b',
  muted: '#8a80a8',
  card: '#fffdf9',
  gold: '#ffc400',
  hintBg: '#fff4dc',
  hintInk: '#8a4b00',
};

// จอที่ไม่แสดงปุ่มน้อง Eve (เต็มจอ/กล้อง/วิดีโอ/เว็บวิว)
const HIDE_LAUNCHER_ON = ['intro-video', 'webview', 'live', 'ekyc', 'handover', 'app-update', 'tarot'];

type Rect = { x: number; y: number; w: number; h: number };
type TargetEntry = { ref: React.RefObject<View | null>; filled?: boolean; scroller?: ScrollerApi | null };
type Active = {
  tour: Tour;
  index: number;
  /** เส้นทางของจอตอนเริ่มสอน — เปลี่ยนไป = คนละหน้าแล้ว */
  path: string;
  /** ขั้นที่แล้วเป็นแบบแตะ → จอกำลังเปลี่ยน/โหลด ให้เวลาหาเป้านานขึ้น */
  afterClick: boolean;
};
type Notice = { reason: StopReason; stepTitle: string };
type ScrollerApi = { reveal: (ref: React.RefObject<View | null>) => void };

interface Ctx {
  tours: Tour[];
  screen: string;
  active: Active | null;
  /** เหตุผลที่น้อง Eve หยุดสอนเองล่าสุด (null = ไม่มีอะไรต้องบอก) */
  notice: Notice | null;
  clearNotice: () => void;
  /** แผ่นเลือกบทสอนเปิดอยู่ไหม (เปิดได้จากปุ่มลอยและไอคอนบนหัวหน้าจอ) */
  sheetOpen: boolean;
  setSheetOpen: (open: boolean) => void;
  /** จำนวนไอคอนน้อง Eve บนหัวของจอที่อยู่หน้าสุด (0 = จอนี้ไม่มีหัว) */
  docks: number;
  registerDock: () => () => void;
  /** แตะตามที่สอนแล้วแต่จอยังไม่ไปต่อ (นับครั้ง) */
  blockedTaps: number;
  start: (tourId: string) => boolean;
  /** เริ่มบทที่สร้างในแอปเอง (เข้าห้องเรียนครั้งแรก) — ผู้ใช้ปิดระบบสอนไว้ = ไม่เริ่ม */
  startTour: (tour: Tour) => Promise<boolean>;
  /** เริ่มสอนเองครั้งเดียว (เช่นหน้าสมัครจากลิงก์แนะนำ) — ผู้ใช้เคยยกเลิก/เรียนจบแล้วจะไม่เริ่มซ้ำ */
  autoStart: (tourId: string) => Promise<void>;
  stop: (finished?: boolean) => void;
  /** หยุดสอนเองเพราะหน้าจอไม่ตรงกับขั้นที่สอน */
  autoStop: (reason: StopReason) => void;
  /** ไปขั้นถัดไป/ก่อนหน้าที่สอนได้จริงบนจอนี้ (เกินขั้นสุดท้าย = จบ) */
  move: (dir: 1 | -1, skipping?: boolean) => void;
  has: HasTarget;
  register: (id: string, entry: TargetEntry) => () => void;
  update: (id: string, patch: Partial<TargetEntry>) => void;
  pressed: (id: string) => void;
  version: number;
  targets: React.MutableRefObject<Map<string, TargetEntry>>;
}

const TourCtx = createContext<Ctx | null>(null);
const ScrollerCtx = createContext<ScrollerApi | null>(null);

export const useEveTour = (): Ctx | null => useContext(TourCtx);

/** segments ของ expo-router → ชื่อจอ (ตัดกลุ่มในวงเล็บออก) เช่น ['(tabs)','orders'] → 'orders' */
export function screenName(segments: string[]): string {
  return segments.filter((s) => !(s.startsWith('(') && s.endsWith(')'))).join('/') || 'index';
}

export function EveTourProvider({ children }: { children: React.ReactNode }) {
  const segments = useSegments() as string[];
  const screen = screenName(segments);
  const [tours, setTours] = useState<Tour[]>([]);
  const pathname = usePathname();
  const [active, setActive] = useState<Active | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [blockedTaps, setBlockedTaps] = useState(0);
  const [version, setVersion] = useState(0);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [docks, setDocks] = useState(0);
  const targets = useRef(new Map<string, TargetEntry>());
  const activeRef = useRef(active);
  activeRef.current = active;
  const screenRef = useRef(screen);
  screenRef.current = screen;
  const pathRef = useRef(pathname);
  pathRef.current = pathname;
  /** กำลังรอดูผลของการแตะ */
  const tapPending = useRef(false);
  const verifyTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const has = useCallback<HasTarget>((step) => {
    const e = step.target ? targets.current.get(step.target) : undefined;
    // ขั้นที่ต้องแตะ แต่ปุ่มยังกดไม่ได้ (filled = false เช่นสินค้าหมด) = สอนขั้นนี้ไม่ได้
    return !!e && !(step.action === 'click' && e.filled === false);
  }, []);

  const endTap = useCallback(() => {
    tapPending.current = false;
    if (verifyTimer.current) clearTimeout(verifyTimer.current);
    verifyTimer.current = null;
  }, []);

  useEffect(() => {
    let alive = true;
    loadEveTours()
      .then((t) => { if (alive) setTours(t); })
      .catch(() => undefined);
    useEveTourPrefs.getState().load().catch(() => undefined);
    return () => { alive = false; endTap(); stopSpeaking(); };
  }, [endTap]);

  const seenKey = (id: string) => `eve_tour_seen:${id}`;

  const stop = useCallback((finished = false) => {
    const cur = activeRef.current;
    if (cur) AsyncStorage.setItem(seenKey(cur.tour.id), finished ? 'done' : 'cancel').catch(() => undefined);
    endTap();
    stopSpeaking();
    setActive(null);
  }, [endTap]);

  // หยุดเอง = ไม่บันทึกว่าเรียนจบ/ยกเลิก (ผู้ใช้ไม่ได้เลือก) — เริ่มใหม่ได้เสมอ
  const autoStop = useCallback((reason: StopReason) => {
    const cur = activeRef.current;
    if (!cur) return;
    endTap();
    stopSpeaking();
    activeRef.current = null;
    setActive(null);
    // บทที่ล็อก: หาจุดชี้ไม่เจอก็ปล่อยให้ใช้แอปต่อเงียบๆ
    if (cur.tour.locked) return;
    const stepTitle = cur.tour.steps[cur.index]?.title ?? '';
    setNotice({ reason, stepTitle });
    if (useEveTourPrefs.getState().sound) {
      const msg = stopMessage(reason, stepTitle, false);
      speak(`${msg.title}\n${msg.body}`).catch(() => undefined);
    }
  }, [endTap]);

  const begin = useCallback((tour: Tour | undefined) => {
    // เปิดผิดจอ (เช่นกดแล้วจอเปลี่ยนก่อน) = ไม่เริ่ม
    if (!tour || !isTourScreen(tour, screenRef.current)) return false;
    const index = nextIndex(tour.steps, -1, has);
    if (index >= tour.steps.length) return false;
    endTap();
    setNotice(null);
    setSheetOpen(false);
    setBlockedTaps(0);
    setActive({ tour, index, path: pathRef.current, afterClick: false });
    return true;
  }, [has, endTap]);

  const start = useCallback((tourId: string) => begin(tours.find((t) => t.id === tourId)), [tours, begin]);

  const startTour = useCallback(async (tour: Tour) => {
    const prefs = useEveTourPrefs.getState();
    if (!prefs.loaded) await prefs.load().catch(() => undefined);
    if (!useEveTourPrefs.getState().enabled || activeRef.current) return false;
    return begin(tour);
  }, [begin]);

  const autoStart = useCallback(async (tourId: string) => {
    // ผู้ใช้ปิดระบบสอนไว้ = ไม่เริ่มสอนเอง (ค่าตั้งอาจยังโหลดไม่เสร็จตอนเปิดแอป → รอโหลดก่อน)
    const prefs = useEveTourPrefs.getState();
    if (!prefs.loaded) await prefs.load().catch(() => undefined);
    if (!useEveTourPrefs.getState().enabled) return;
    try {
      if (await AsyncStorage.getItem(seenKey(tourId))) return;
    } catch { /* อ่านไม่ได้ = ถือว่ายังไม่เคย */ }
    if (!activeRef.current) start(tourId);
  }, [start]);

  const registerDock = useCallback(() => {
    setDocks((n) => n + 1);
    return () => setDocks((n) => n - 1);
  }, []);

  const register = useCallback((id: string, entry: TargetEntry) => {
    targets.current.set(id, entry);
    setVersion((v) => v + 1);
    return () => {
      if (targets.current.get(id) === entry) targets.current.delete(id);
      setVersion((v) => v + 1);
    };
  }, []);

  const update = useCallback((id: string, patch: Partial<TargetEntry>) => {
    const cur = targets.current.get(id);
    if (!cur) return;
    Object.assign(cur, patch);
    setVersion((v) => v + 1);
  }, []);

  const move = useCallback((dir: 1 | -1, skipping = false) => {
    const cur = activeRef.current;
    if (!cur) return;
    const { steps } = cur.tour;
    const step = steps[cur.index];
    let to: number;
    if (dir < 0) {
      to = prevIndex(steps, cur.index, has);
      if (to < 0) { if (skipping) autoStop('target-missing'); return; }
    } else {
      // เพิ่งแตะ/กรอก = จออาจยังเปลี่ยนไม่เสร็จ → ไม่ตัดขั้น optional ทิ้งทันที ให้ตัวหาเป้ารอก่อน
      to = nextIndex(steps, cur.index, has, !skipping && step.action !== 'info');
      if (to >= steps.length) { stop(true); return; }
    }
    endTap();
    const nextActive = { ...cur, index: to, afterClick: dir > 0 && !skipping && step.action === 'click' };
    activeRef.current = nextActive;
    setBlockedTaps(0);
    setActive(nextActive);
  }, [has, stop, autoStop, endTap]);

  // แตะจุดที่สอน → ไปต่อเมื่อเห็นว่าจอเปลี่ยนตามจริงแล้วเท่านั้น
  const pressed = useCallback((id: string) => {
    const cur = activeRef.current;
    const step = cur?.tour.steps[cur.index];
    if (!cur || !step || step.action !== 'click' || step.target !== id) return;
    endTap();
    tapPending.current = true;
    let tries = 0;
    const check = () => {
      const now = activeRef.current;
      if (!now || now.tour !== cur.tour || now.index !== cur.index) { endTap(); return; }
      if (clickOutcome(now.tour.steps, now.index, has) === 'pass') { move(1); return; }
      tries += 1;
      if (tries < VERIFY_TRIES) { verifyTimer.current = setTimeout(check, VERIFY_MS); return; }
      endTap();
      if (restIsOptional(now.tour.steps, now.index)) autoStop('target-missing');
      else setBlockedTaps((n) => n + 1);
    };
    // รอบแรกเผื่อให้การเปลี่ยนจอเกิดก่อน (ตัวเฝ้าจอด้านล่างจะจัดการเอง)
    verifyTimer.current = setTimeout(check, 250);
  }, [has, move, autoStop, endTap]);

  // เฝ้าหน้าจอ: ออกจากหน้าที่สอน = หยุดเอง (แตะขั้นสุดท้ายแล้วเปิดหน้าใหม่ = เรียนจบตามปกติ)
  useEffect(() => {
    const cur = activeRef.current;
    if (!cur || (isTourScreen(cur.tour, screen) && pathname === cur.path)) return;
    if (tapPending.current && cur.index >= cur.tour.steps.length - 1) { stop(true); return; }
    autoStop(tapPending.current ? 'screen-opened' : 'screen-left');
  }, [screen, pathname, stop, autoStop]);

  // พับแอป/ล็อกจอ → น้อง Eve หยุดพูด
  useEffect(() => {
    const sub = AppState.addEventListener('change', (st) => { if (st === 'background') stopSpeaking(); });
    return () => sub.remove();
  }, []);

  const clearNotice = useCallback(() => { setNotice(null); if (!activeRef.current) stopSpeaking(); }, []);

  const value = useMemo<Ctx>(() => ({
    tours, screen, active, notice, clearNotice, blockedTaps, start, startTour, autoStart, stop, autoStop, move, has, register, update, pressed, version, targets,
    sheetOpen, setSheetOpen, docks, registerDock,
  }), [tours, screen, active, notice, clearNotice, blockedTaps, start, startTour, autoStart, stop, autoStop, move, has, register, update, pressed, version, sheetOpen, docks, registerDock]);

  return <TourCtx.Provider value={value}>{children}</TourCtx.Provider>;
}

/**
 * จุดที่น้อง Eve ชี้ได้ — ครอบส่วนของจอที่จะสอน
 * filled: ช่องกรอก/ตัวเลือกที่บังคับ ส่งค่าว่ากรอกแล้วหรือยัง (ปุ่ม ถัดไป จะกดได้เมื่อเป็น true)
 */
export function TourTarget({ id, filled, children, style, onTouchStart, onTouchEnd, ...rest }: ViewProps & { id: string; filled?: boolean }) {
  const ctx = useContext(TourCtx);
  const scroller = useContext(ScrollerCtx);
  const ref = useRef<View | null>(null);
  const filledRef = useRef(filled);
  filledRef.current = filled;
  const touch = useRef<{ x: number; y: number } | null>(null);

  // ลงทะเบียนเฉพาะตอนจอนี้อยู่หน้าสุด — จอที่ค้างอยู่ข้างหลัง (แท็บอื่น/จอก่อนหน้า) ต้องไม่ถูกชี้
  const register = ctx?.register;
  useFocusEffect(
    useCallback(() => {
      if (!register) return undefined;
      return register(id, { ref, filled: filledRef.current, scroller });
    }, [register, id, scroller]),
  );

  useEffect(() => {
    ctx?.update(id, { filled });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [filled]);

  return (
    <View
      ref={ref}
      collapsable={false}
      style={style}
      {...rest}
      onTouchStart={(e: GestureResponderEvent) => {
        touch.current = { x: e.nativeEvent.pageX, y: e.nativeEvent.pageY };
        onTouchStart?.(e);
      }}
      onTouchEnd={(e: GestureResponderEvent) => {
        const from = touch.current;
        touch.current = null;
        // ลากนิ้วเลื่อนจอผ่านจุดนี้ ไม่นับว่าแตะ
        const moved = from ? Math.hypot(e.nativeEvent.pageX - from.x, e.nativeEvent.pageY - from.y) : 0;
        if (moved <= TAP_SLOP) ctx?.pressed(id);
        onTouchEnd?.(e);
      }}
    >
      {children}
    </View>
  );
}

/** ScrollView ที่เลื่อนไปหาจุดที่สอนให้เอง — ใช้แทน ScrollView ในจอที่มีบทสอน */
export const TourScrollView = React.forwardRef<ScrollView, ScrollViewProps>(function TourScrollView(
  { children, onScroll, ...props },
  forwarded,
) {
  const sv = useRef<ScrollView>(null);
  const offset = useRef(0);

  // เลื่อนให้เป้าไปอยู่ราว 22% จากบนจอ — วัดตำแหน่งบนจอแล้วเลื่อนเท่าส่วนต่าง
  // (ไม่ห่อ children ด้วย View เพิ่ม เพื่อไม่ให้ gap/flex ของ contentContainerStyle เพี้ยน)
  const api = useMemo<ScrollerApi>(() => ({
    reveal: (target) => {
      const node = target.current;
      if (!node) return;
      try {
        node.measureInWindow((_x, y, _w, h) => {
          const winH = Dimensions.get('window').height;
          const want = winH * 0.22;
          if (h > 0 && y >= want * 0.5 && y + h <= winH * 0.6) return;   // เห็นอยู่แล้ว ไม่ต้องเลื่อน
          sv.current?.scrollTo({ y: Math.max(0, offset.current + (y - want)), animated: true });
        });
      } catch { /* วัดไม่ได้ — ไม่เลื่อน */ }
    },
  }), []);

  const setRef = (r: ScrollView | null) => {
    (sv as React.MutableRefObject<ScrollView | null>).current = r;
    if (typeof forwarded === 'function') forwarded(r);
    else if (forwarded) (forwarded as React.MutableRefObject<ScrollView | null>).current = r;
  };

  return (
    <ScrollerCtx.Provider value={api}>
      <ScrollView
        ref={setRef}
        scrollEventThrottle={16}
        onScroll={(e) => { offset.current = e.nativeEvent.contentOffset.y; onScroll?.(e); }}
        {...props}
      >
        {children}
      </ScrollView>
    </ScrollerCtx.Provider>
  );
});

// ─────────────────────────────────────────────────────────────
// ชั้นสปอตไลต์ + ปุ่มเรียกน้อง Eve (วางท้าย app/_layout.tsx)
// ─────────────────────────────────────────────────────────────

export function EveTourHost() {
  const ctx = useContext(TourCtx);
  if (!ctx) return null;
  return (
    <>
      {!ctx.active && <EveTourLauncher />}
      {!ctx.active && ctx.notice && <StopNotice notice={ctx.notice} />}
      {ctx.active && <TourOverlay />}
    </>
  );
}

// หน้าแชทกับน้อง Eve: ปุ่มลอยจะบังข้อความ → อยู่บนหัวหน้าจอเสมอ
const CHAT_SCREEN = 'eve';

const isLauncherHidden = (screen: string) => HIDE_LAUNCHER_ON.some((x) => screen === x || screen.startsWith(x + '/'));

/**
 * ไอคอนน้อง Eve บนหัวหน้าจอ — โผล่เฉพาะตอนผู้ใช้ปิดปุ่มลอยไว้ กดแล้วเปิดแผ่นเลือกบทสอนทันที
 * วางในหัวของจอไหนก็ได้ (ScreenHeader มีให้แล้ว) · นอก EveTourProvider ไม่แสดงอะไร
 */
export function EveDockButton(props: { size?: number; style?: StyleProp<ViewStyle> }) {
  const ctx = useContext(TourCtx);
  return ctx ? <DockButton ctx={ctx} {...props} /> : null;
}

function DockButton({ ctx, size = 40, style }: { ctx: Ctx; size?: number; style?: StyleProp<ViewStyle> }) {
  const shown = useEveTourPrefs((p) => p.loaded && p.enabled && (p.docked || ctx.screen === CHAT_SCREEN));
  const avatar = useEveTourPrefs((p) => p.avatar);
  const { registerDock } = ctx;
  // นับเฉพาะหัวของจอที่อยู่หน้าสุด — จอที่ค้างอยู่ข้างหลังไม่นับ
  useFocusEffect(useCallback(() => registerDock(), [registerDock]));
  if (!shown || ctx.active || !ctx.tours.length || isLauncherHidden(ctx.screen)) return null;
  return (
    <Pressable
      onPress={() => ctx.setSheetOpen(true)}
      hitSlop={6}
      accessibilityRole="button"
      accessibilityLabel="ให้น้อง Eve สอนการใช้งานหน้านี้"
      style={({ pressed }) => [s.dock, { width: size, height: size, borderRadius: size * 0.36, opacity: pressed ? 0.7 : 1 }, style]}
    >
      {avatar ? <EveAvatar size={size - 8} crop /> : <Text style={s.dockTxt}>สอน</Text>}
    </Pressable>
  );
}

function EveTourLauncher() {
  const ctx = useContext(TourCtx)!;
  const insets = useSafeAreaInsets();
  const { sheetOpen: open, setSheetOpen: setOpen } = ctx;
  const loaded = useEveTourPrefs((p) => p.loaded);
  const docked = useEveTourPrefs((p) => p.docked) || ctx.screen === CHAT_SCREEN;
  const setDocked = useEveTourPrefs((p) => p.setDocked);
  const enabled = useEveTourPrefs((p) => p.enabled);
  const setEnabled = useEveTourPrefs((p) => p.setEnabled);
  const avatar = useEveTourPrefs((p) => p.avatar);
  const setAvatar = useEveTourPrefs((p) => p.setAvatar);
  // ผู้ใช้ปิดระบบสอนไว้ (ตั้งค่า > ระบบสอนน้อง Eve) = ไม่มีปุ่มข้างจอ
  // ยังอ่านค่าไม่เสร็จ = ยังไม่แสดง (กันปุ่มลอยที่ปิดไว้โผล่แวบตอนเปิดแอป)
  if (!enabled || !loaded) return null;
  if (isLauncherHidden(ctx.screen)) return null;
  if (!ctx.tours.length) return null;

  // เฉพาะบทที่จุดชี้อยู่บนจอจริง (เช่นไรเดอร์ที่สมัครแล้วไม่เห็นบทสมัคร)
  const here = teachableTours(ctx.tours, ctx.screen, (id) => ctx.targets.current.has(id));
  const notReady = !here.length && toursForScreen(ctx.tours, ctx.screen).length > 0;
  const top = Dimensions.get('window').height * 0.58;
  const right = Math.max(0, insets.right);

  const dock = () => {
    setDocked(true);
    const msg = ctx.docks > 0
      ? 'น้อง Eve ย้ายไปอยู่บนหัวหน้าจอแล้วค่ะ กดเรียกได้ทุกเมื่อ'
      : 'น้อง Eve หลบไปอยู่ริมขอบจอแล้วค่ะ กดเรียกได้ทุกเมื่อ';
    if (Platform.OS === 'android') ToastAndroid.show(msg, ToastAndroid.LONG);
    else AccessibilityInfo.announceForAccessibility(msg);
  };

  return (
    <>
      {!docked && (
        <View style={[s.float, { top: top - 44, right }]} pointerEvents="box-none">
          <Pressable onPress={dock} accessibilityRole="button" accessibilityLabel="ปิดปุ่มลอยของน้อง Eve" style={s.floatX}>
            <View style={s.floatXDot}><Text style={s.floatXTxt}>×</Text></View>
          </Pressable>
          <Pressable
            onPress={() => setOpen(true)}
            accessibilityRole="button"
            accessibilityLabel="ให้น้อง Eve สอนการใช้งานหน้านี้"
            style={[s.launcher, avatar && s.launcherAva]}
          >
            {avatar && <EveAvatar size={42} crop />}
            <Text style={[s.launcherTxt, avatar && s.launcherTxtAva]}>สอน</Text>
          </Pressable>
        </View>
      )}
      {/* ปิดปุ่มลอยไว้ และจอนี้ไม่มีหัวให้วางไอคอน → แท็บเล็กชิดขอบ (พื้นที่กด 44) */}
      {docked && ctx.docks === 0 && (
        <Pressable
          onPress={() => setOpen(true)}
          accessibilityRole="button"
          accessibilityLabel="ให้น้อง Eve สอนการใช้งานหน้านี้"
          style={[s.edge, { top, right }]}
        >
          <View style={s.edgeTab}>{avatar ? <EveAvatar size={24} crop /> : <Text style={s.dockTxt}>สอน</Text>}</View>
        </Pressable>
      )}
      <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
        <Pressable style={s.sheetBackdrop} onPress={() => setOpen(false)}>
          <Pressable style={[s.sheet, { paddingBottom: 16 + insets.bottom }]} onPress={() => undefined}>
            <View style={s.sheetHead}>
              {avatar && <EveAvatar size={60} crop emotion={here.length ? 'happy' : 'idle'} />}
              <Text style={s.sheetTitle}>
                {here.length ? 'อยากให้น้อง Eve สอนเรื่องไหนคะ' : 'ตอนนี้หน้านี้ น้อง Eve ยังสอนไม่ได้ค่ะ'}
              </Text>
            </View>
            {here.length ? (
              here.map((t) => (
                <Pressable
                  key={t.id}
                  style={s.topic}
                  onPress={() => { setOpen(false); setTimeout(() => ctx.start(t.id), 250); }}
                >
                  <Text style={s.topicTitle}>{t.title}</Text>
                  {!!t.summary && <Text style={s.topicSum}>{t.summary}</Text>}
                </Pressable>
              ))
            ) : (
              <Text style={s.sheetNote}>
                {notReady
                  ? 'หน้านี้มีบทเรียน แต่ยังไม่มีข้อมูลบนจอให้สอนค่ะ รอให้หน้าโหลดเสร็จหรือเข้าสู่ระบบก่อน แล้วกดเรียกน้อง Eve อีกครั้ง'
                  : 'ไปที่หน้าสมัคร หน้าสินค้า ตะกร้า หน้าร้านค้า หรือหน้าไรเดอร์ แล้วกดเรียกน้อง Eve อีกครั้ง น้อง Eve จะพาทำทีละขั้นค่ะ'}
              </Text>
            )}
            {ctx.screen !== CHAT_SCREEN && (
              <Pressable
                style={s.chat}
                onPress={() => { setOpen(false); router.push('/eve' as never); }}
                accessibilityRole="button"
              >
                <Text style={s.chatTxt}>คุยกับน้อง Eve</Text>
                <Text style={s.chatSum}>พิมพ์ ส่งรูปหรือสลิป หรือพูดถามได้เลย</Text>
              </Pressable>
            )}
            <Pressable style={s.sheetClose} onPress={() => setOpen(false)}>
              <Text style={s.sheetCloseTxt}>ปิด</Text>
            </Pressable>
            <Pressable style={s.sheetOff} onPress={() => setAvatar(!avatar)} accessibilityRole="switch" accessibilityState={{ checked: avatar }}>
              <Text style={s.sheetOffTxt}>{avatar ? 'ซ่อนตัวน้อง Eve' : 'แสดงตัวน้อง Eve'}</Text>
            </Pressable>
            {docked && ctx.screen !== CHAT_SCREEN && (
              <Pressable style={s.sheetOff} onPress={() => { setOpen(false); setDocked(false); }} accessibilityRole="button">
                <Text style={s.sheetOffTxt}>ให้น้อง Eve ลอยข้างจอ</Text>
              </Pressable>
            )}
            <Pressable
              style={s.sheetOff}
              onPress={() => { setOpen(false); setEnabled(false); }}
              accessibilityRole="button"
            >
              <Text style={s.sheetOffTxt}>ซ่อนปุ่มสอน (เปิดคืนได้ที่ ตั้งค่า &gt; ระบบสอนน้อง Eve)</Text>
            </Pressable>
          </Pressable>
        </Pressable>
      </Modal>
    </>
  );
}

function measure(ref: React.RefObject<View | null>): Promise<Rect | null> {
  return new Promise((resolve) => {
    const node = ref.current;
    if (!node) { resolve(null); return; }
    try {
      node.measureInWindow((x, y, w, h) => resolve(w > 0 && h > 0 ? { x, y, w, h } : null));
    } catch { resolve(null); }
  });
}

/** น้อง Eve บอกว่าทำไมถึงหยุดสอน — ไม่บังการใช้งานจอ ปิดเองใน 10 วิ */
function StopNotice({ notice }: { notice: Notice }) {
  const ctx = useContext(TourCtx)!;
  const insets = useSafeAreaInsets();
  const avatar = useEveTourPrefs((p) => p.avatar);
  const enabled = useEveTourPrefs((p) => p.enabled);
  const talking = useVoicePlaying();
  const more = enabled && teachableTours(ctx.tours, ctx.screen, (id) => ctx.targets.current.has(id)).length > 0;
  const msg = stopMessage(notice.reason, notice.stepTitle, more);
  const { clearNotice } = ctx;

  useEffect(() => {
    const t = setTimeout(clearNotice, NOTICE_MS);
    return () => clearTimeout(t);
  }, [notice, clearNotice]);

  return (
    <View style={[s.notice, { bottom: insets.bottom + 84 }]} accessibilityLiveRegion="polite">
      {avatar && <EveAvatar size={56} crop emotion={talking ? 'talking' : 'idle'} />}
      <View style={{ flex: 1 }}>
        <Text style={s.title}>{msg.title}</Text>
        <Text style={s.noticeBody}>{msg.body}</Text>
      </View>
      <Pressable style={[s.btn, s.btnSoft]} onPress={clearNotice} accessibilityRole="button">
        <Text style={s.btnSoftTxt}>รับทราบ</Text>
      </Pressable>
    </View>
  );
}

/** เสียงน้อง Eve กำลังออกลำโพงอยู่ไหม (ไว้ขยับปาก) */
function useVoicePlaying(): boolean {
  const [on, setOn] = useState(false);
  useEffect(() => onVoicePlaying(setOn), []);
  return on;
}

/** ความสูงคีย์บอร์ดที่เปิดอยู่ (0 = ปิด) — การ์ดสอนต้องไม่จมอยู่ใต้คีย์บอร์ด */
function useKeyboardHeight(): number {
  const [h, setH] = useState(0);
  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', (e) => setH(e.endCoordinates?.height ?? 0));
    const hide = Keyboard.addListener('keyboardDidHide', () => setH(0));
    return () => { show.remove(); hide.remove(); };
  }, []);
  return h;
}

function TourOverlay() {
  const ctx = useContext(TourCtx)!;
  const insets = useSafeAreaInsets();
  const { tour, index, afterClick } = ctx.active!;
  const stepKey = `${tour.id}:${index}`;
  const step: TourStep = tour.steps[index];
  const [rect, setRect] = useState<Rect | null>(null);
  // เจอจุดที่จะสอนบนจอแล้ว (ของขั้นไหน) — ยังไม่เจอ = ยังไม่แสดง/ไม่อ่านคำอธิบาย กันสอนผิดหน้า
  const [locatedFor, setLocatedFor] = useState('');
  const located = !step.target || locatedFor === stepKey;
  // เป้าอยู่นอกจอ (จอที่เลื่อนเองไม่ได้ เช่นรายการยาว) → ปล่อยให้ผู้ใช้เลื่อนเอง แล้วค่อยสปอตไลต์
  const [offscreen, setOffscreen] = useState(false);
  const [hint, setHint] = useState('');
  const [cardH, setCardH] = useState(220);
  const blink = useRef(new Animated.Value(1)).current;
  const shakeX = useRef(new Animated.Value(0)).current;
  const idleTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const win = Dimensions.get('window');
  const sound = useEveTourPrefs((p) => p.sound);
  const setSound = useEveTourPrefs((p) => p.setSound);
  const avatar = useEveTourPrefs((p) => p.avatar);
  const talking = useVoicePlaying();
  const keyboard = useKeyboardHeight();
  // บางเครื่องย่อจอให้เองตอนคีย์บอร์ดเปิด → หักส่วนที่ย่อไปแล้ว ไม่งั้นการ์ดลอยสูงซ้ำสองเท่า
  const fullH = useRef(0);
  const [shrunk, setShrunk] = useState(0);
  const kb = Math.max(0, keyboard - shrunk);
  // อ่าน/ฟังคำอธิบายจบแล้วหรือยัง (ของขั้นไหน) — ยังไม่จบ = กด ถัดไป ไม่ได้ (ห้ามข้ามขั้น)
  const [readFor, setReadFor] = useState('');
  const readDone = readFor === stepKey;
  const speakingRef = useRef(false);
  const stepText = `${step.title}\n${step.body}`;

  const entry = step.target ? ctx.targets.current.get(step.target) : undefined;
  const filled = entry?.filled;
  // จอส่ง filled = false มา = ช่องนี้ยังไม่ผ่าน (บังคับแต่ยังว่าง หรือกรอกผิดรูปแบบ) → ยังไปต่อไม่ได้
  const valueOk = !(step.action === 'input' || step.action === 'select') || filled !== false;
  // จุดที่สอนต้องอยู่บนจอจริงตอนกดไปต่อ
  const onSpot = !step.target || !!rect;
  const canNext = valueOk && readDone && onSpot;

  // เปลี่ยนขั้น: น้อง Eve อ่านออกเสียง (ถ้าเปิดเสียง) + นับเวลาอ่านขั้นต่ำ → ครบทั้งสองอย่างจึงปลดล็อก ถัดไป
  //   ปิดเสียงกลางคัน = เสียงหยุด แต่ยังต้องครบเวลาอ่านขั้นต่ำ · เสียงโหลดไม่ได้ = ไม่ค้าง (speak resolve เสมอ)
  useEffect(() => {
    speakingRef.current = false;
    if (!located) { stopSpeaking(); return undefined; }
    let alive = true;
    let timerDone = false;
    let voiceDone = !useEveTourPrefs.getState().sound;
    const check = () => { if (alive && timerDone && voiceDone) setReadFor(stepKey); };
    const timer = setTimeout(() => { timerDone = true; check(); }, minReadMs(stepText));
    if (!voiceDone) {
      speakingRef.current = true;
      speak(stepText).finally(() => {
        if (alive) speakingRef.current = false;
        voiceDone = true;
        check();
      });
    } else {
      stopSpeaking();
    }
    return () => { alive = false; clearTimeout(timer); };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [stepKey, located]);

  const toggleSound = () => {
    const next = !sound;
    setSound(next);
    if (!next) { stopSpeaking(); return; }
    // เปิดเสียงกลางขั้น = อ่านขั้นนี้ให้ฟังใหม่ (ไม่ล็อกปุ่มซ้ำ)
    speakingRef.current = true;
    speak(stepText).finally(() => { speakingRef.current = false; });
  };

  const shake = useCallback(() => {
    shakeX.setValue(0);
    Animated.sequence([
      Animated.timing(shakeX, { toValue: -7, duration: 60, useNativeDriver: true }),
      Animated.timing(shakeX, { toValue: 7, duration: 80, useNativeDriver: true }),
      Animated.timing(shakeX, { toValue: -4, duration: 70, useNativeDriver: true }),
      Animated.timing(shakeX, { toValue: 0, duration: 60, useNativeDriver: true }),
    ]).start();
  }, [shakeX]);

  // ทิศที่ผู้ใช้กำลังไป — ขั้น optional ที่ไม่แสดงจริงให้เลยไปทางเดียวกัน
  const lastIndex = useRef(index);
  const dir = useRef<1 | -1>(1);
  if (index !== lastIndex.current) {
    dir.current = index < lastIndex.current ? -1 : 1;
    lastIndex.current = index;
  }

  // เปลี่ยนขั้น: หาเป้าบนจอแล้วเลื่อนให้เห็น · หาไม่เจอ/หายไป = หน้าจอไม่ตรงกับขั้น → หยุดสอนเอง
  const { move, autoStop } = ctx;
  useEffect(() => {
    let alive = true;
    let timer: ReturnType<typeof setTimeout> | null = null;
    setRect(null); setOffscreen(false); setHint('');
    if (!step.target) return undefined;
    let tries = 0;
    let found = false;
    const limit = step.optional ? (afterClick ? SEEK_AFTER_CLICK : SEEK_OPTIONAL) : SEEK_REQUIRED;
    const tick = async () => {
      if (!alive) return;
      const e = ctx.targets.current.get(step.target!);
      // ไม่มีเป้า หรือมีแต่ขนาดเป็นศูนย์ (ของข้างในไม่แสดง) = ยังหาไม่เจอ
      const r = e ? await measure(e.ref) : null;
      if (!alive) return;
      if (e && r) {
        if (!found) { found = true; e.scroller?.reveal(e.ref); setLocatedFor(stepKey); }
        tries = 0;
        setRect(r);
        setOffscreen(r.y + r.h < 0 || r.y > win.height);
      } else {
        tries += 1;
        if (tries > 1) setRect(null);   // เป้าหายไป — อย่าค้างกรอบเก่าไว้
        // แตะแล้วจอเพิ่งเปลี่ยนตามมาทีหลัง (เน็ตช้าเกินเวลารอ) = ทำถูกแล้ว ไปต่อ
        if (found && tries > 1 && step.action === 'click' && clickOutcome(tour.steps, index, ctx.has) === 'pass'
          && index < tour.steps.length - 1) { move(1); return; }
        if (found && tries > SEEK_LOST) { autoStop('target-lost'); return; }
        if (!found && tries > limit) {
          if (step.optional) move(dir.current, true);
          else autoStop('target-missing');
          return;
        }
      }
      timer = setTimeout(tick, SEEK_MS);
    };
    tick();
    return () => { alive = false; if (timer) clearTimeout(timer); };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [stepKey]);

  // แตะปุ่มแล้วแต่จอไม่ไปต่อ (ฟอร์มยังไม่ผ่าน) — อยู่ขั้นเดิม บอกวิธีแก้
  useEffect(() => {
    if (!ctx.blockedTaps) return;
    setHint(tour.locked ? 'หน้ายังไม่เปิดค่ะ ลองแตะตรงที่ลูกศรชี้อีกครั้งนะคะ'
      : prevIndex(tour.steps, index, ctx.has) >= 0
      ? 'หน้ายังไม่ไปต่อค่ะ ถ้ามีข้อความสีแดง กด ย้อนกลับ ในการ์ดนี้เพื่อกลับไปแก้ช่องนั้น แล้วแตะปุ่มนี้อีกครั้ง'
      : 'หน้ายังไม่ไปต่อค่ะ ลองแตะปุ่มที่ไฮไลต์อีกครั้ง หรือกด ยกเลิกการสอน เพื่อแก้ข้อมูลก่อน');
    shake();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ctx.blockedTaps, shake]);

  // กรอบกระพริบเมื่อต้องแตะ
  useEffect(() => {
    blink.setValue(1);
    if (step.action === 'info') return undefined;
    const loop = Animated.loop(Animated.sequence([
      Animated.timing(blink, { toValue: 0.25, duration: 560, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
      Animated.timing(blink, { toValue: 1, duration: 560, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
    ]));
    loop.start();
    return () => loop.stop();
  }, [blink, step.action, index]);

  // ไม่ทำตามสักพัก → เตือน
  const armIdle = useCallback(() => {
    if (idleTimer.current) clearTimeout(idleTimer.current);
    idleTimer.current = setTimeout(() => {
      const msg = step.action === 'click' ? 'ยังไม่ได้แตะเลยค่ะ ลองแตะตรงกรอบที่กระพริบอยู่ เพื่อไปขั้นต่อไป'
        : step.action === 'input' ? (filled ? 'กรอกครบแล้วกด ถัดไป ได้เลยค่ะ' : 'ลองพิมพ์ในช่องที่ไฮไลต์อยู่ แล้วกด ถัดไป ค่ะ')
        : step.action === 'select' ? (filled ? 'เลือกแล้วกด ถัดไป ได้เลยค่ะ' : 'ลองเลือกตัวเลือกในกรอบที่ไฮไลต์อยู่ค่ะ')
        : 'อ่านจบแล้วกด ถัดไป ได้เลยค่ะ หรือกด ยกเลิกการสอน เพื่อออก';
      setHint(msg);
      shake();
      // พูดเตือนด้วย — แต่ห้ามพูดทับคำอธิบายที่ยังอ่านไม่จบ (เหมือนเว็บ)
      if (useEveTourPrefs.getState().sound && !speakingRef.current) speak(msg).catch(() => undefined);
      armIdle();
    }, IDLE_MS);
  }, [step.action, filled, shake]);

  useEffect(() => {
    armIdle();
    return () => { if (idleTimer.current) clearTimeout(idleTimer.current); };
  }, [armIdle, index]);

  // ปุ่มย้อนกลับของ Android = ออกจากโหมดสอน (บทที่ล็อก = ย้อนกลับ/ออกจากแอปตามปกติ ไม่ปิดบท)
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      if (tour.locked) return false;
      ctx.stop(false);
      return true;
    });
    return () => sub.remove();
  }, [ctx, tour.locked]);

  function advance() {
    if (!onSpot) {
      setHint('รอสักครู่นะคะ น้อง Eve กำลังหาจุดที่สอนบนหน้าจอ');
      return;
    }
    if (!readDone) {
      setHint(sound ? 'ฟังน้อง Eve อธิบายให้จบก่อนนะคะ แล้วค่อยกด ถัดไป' : 'อ่านคำอธิบายให้จบก่อนนะคะ แล้วค่อยกด ถัดไป');
      shake();
      return;
    }
    if (!valueOk) {
      setHint(step.action === 'input' ? 'กรอกข้อมูลในช่องที่ไฮไลต์ก่อนนะคะ แล้วค่อยกด ถัดไป' : 'เลือกตัวเลือกในกรอบที่ไฮไลต์ก่อนนะคะ');
      shake();
      return;
    }
    Keyboard.dismiss();
    move(1);
  }

  const outside = (insideInfo = false) => {
    Keyboard.dismiss();
    setHint(insideInfo ? 'ขั้นนี้ให้ดูก่อนค่ะ อ่านแล้วกด ถัดไป'
      : step.action === 'click' ? 'ระหว่างสอนแตะได้เฉพาะในกรอบที่กระพริบค่ะ'
      : step.action === 'info' ? 'ระหว่างสอนแตะนอกกรอบไม่ได้ค่ะ กด ถัดไป เพื่อไปต่อ หรือ ยกเลิกการสอน'
      : 'ระหว่างสอนใช้ได้เฉพาะในกรอบที่ไฮไลต์ค่ะ');
    shake();
    armIdle();
  };

  // ── วาด ──
  const hole = rect && !offscreen
    ? {
      x: Math.max(0, rect.x - PAD), y: Math.max(0, rect.y - PAD),
      x2: Math.min(win.width, rect.x + rect.w + PAD), y2: Math.min(win.height, rect.y + rect.h + PAD),
    }
    : null;
  // การ์ดอยู่ล่าง ยกเว้นเป้าอยู่ครึ่งล่าง หรือคีย์บอร์ดเปิดแล้วการ์ดจะทับช่องที่กำลังพิมพ์
  const cardAtTop = !!hole && ((hole.y + hole.y2) / 2 > win.height * 0.55
    || (keyboard > 0 && hole.y2 > win.height - keyboard - cardH - 20));
  const cardTop = cardAtTop ? insets.top + 56 : undefined;
  const cardBottom = cardAtTop ? undefined : 12 + Math.max(insets.bottom, kb);
  const n = tour.steps.length;
  // ห้ามข้ามขั้น (เจ้าของสั่ง 2026-12-22): ขั้นที่ต้องแตะไม่มีปุ่มไปต่อ — ต้องแตะจุดจริง
  const showNext = step.action !== 'click';
  const canPrev = prevIndex(tour.steps, index, ctx.has) >= 0;
  const emotion: EveEmotion = talking ? 'talking' : !located ? 'thinking' : index === n - 1 && readDone ? 'happy' : 'idle';
  const nextLabel = index === n - 1 ? 'เสร็จสิ้น' : 'ถัดไป';

  return (
    <View
      style={StyleSheet.absoluteFill}
      pointerEvents="box-none"
      onLayout={(e) => {
        const h = e.nativeEvent.layout.height;
        fullH.current = Math.max(fullH.current, h);
        setShrunk(fullH.current - h);
      }}
    >
      {hole ? (
        <>
          <Pressable style={[s.pane, { left: 0, top: 0, width: win.width, height: hole.y }]} onPress={() => outside()} />
          <Pressable style={[s.pane, { left: 0, top: hole.y2, width: win.width, height: win.height - hole.y2 }]} onPress={() => outside()} />
          <Pressable style={[s.pane, { left: 0, top: hole.y, width: hole.x, height: hole.y2 - hole.y }]} onPress={() => outside()} />
          <Pressable style={[s.pane, { left: hole.x2, top: hole.y, width: win.width - hole.x2, height: hole.y2 - hole.y }]} onPress={() => outside()} />
          {step.action === 'info' && (
            <Pressable
              style={{ position: 'absolute', left: hole.x, top: hole.y, width: hole.x2 - hole.x, height: hole.y2 - hole.y }}
              onPress={() => outside(true)}
            />
          )}
          <Animated.View
            pointerEvents="none"
            style={[s.ring, {
              left: hole.x, top: hole.y, width: hole.x2 - hole.x, height: hole.y2 - hole.y,
              borderColor: step.action === 'info' ? C.purple : C.gold,
              opacity: blink,
            }]}
          />
          {tour.locked && <PointArrow x={(hole.x + hole.x2) / 2} y={cardAtTop ? hole.y - 62 : hole.y2 + 6} down={cardAtTop} />}
        </>
      ) : offscreen ? (
        // ไม่บังการแตะ ให้เลื่อนจอได้ จนกว่าเป้าจะโผล่บนจอ
        <View pointerEvents="none" style={[s.pane, StyleSheet.absoluteFill, { opacity: 0.55 }]} />
      ) : (
        <Pressable style={[s.pane, StyleSheet.absoluteFill]} onPress={() => outside()} />
      )}

      {!tour.locked && (
        <Pressable style={[s.exit, { top: insets.top + 8 }]} onPress={() => ctx.stop(false)} accessibilityRole="button">
          <Text style={s.exitTxt}>ยกเลิกการสอน</Text>
        </Pressable>
      )}

      <Animated.View
        onLayout={(e) => setCardH(e.nativeEvent.layout.height)}
        style={[s.card, {
          top: hole ? cardTop : offscreen ? (rect && rect.y < 0 ? undefined : insets.top + 56) : Math.max(insets.top + 56, (win.height - cardH) / 2),
          bottom: hole ? cardBottom : offscreen && rect && rect.y < 0 ? 12 + insets.bottom : undefined,
          transform: [{ translateX: shakeX }],
        }]}
      >
        <View style={s.cardHead}>
          {avatar && <EveAvatar size={60} crop emotion={emotion} />}
          <View style={{ flex: 1 }}>
            <Text style={s.tourName} numberOfLines={1}>{tour.title}</Text>
            {n > 1 && <Text style={s.count}>{`ขั้นที่ ${index + 1} จาก ${n}`}</Text>}
          </View>
          <Pressable
            style={s.sound}
            onPress={toggleSound}
            hitSlop={6}
            accessibilityRole="switch"
            accessibilityState={{ checked: sound }}
            accessibilityLabel="เสียงน้อง Eve"
          >
            <Text style={[s.soundTxt, !sound && s.soundOffTxt]}>{sound ? 'เสียง: เปิด' : 'เสียง: ปิด'}</Text>
          </Pressable>
        </View>
        <View style={s.bar}><View style={[s.barFill, { width: `${Math.round(((index + 1) / n) * 100)}%` }]} /></View>
        {located ? (
          <>
            <Text style={s.title}>{step.title}</Text>
            <Text style={s.body}>{step.body}</Text>
          </>
        ) : (
          <Text style={s.body}>น้อง Eve กำลังพาไปจุดถัดไปค่ะ</Text>
        )}
        {offscreen && (
          <Text style={s.hint}>{rect && rect.y < 0 ? 'เลื่อนหน้าจอขึ้นอีกนิด จุดที่จะสอนอยู่ด้านบนค่ะ' : 'เลื่อนหน้าจอลงอีกนิด จุดที่จะสอนอยู่ด้านล่างค่ะ'}</Text>
        )}
        {!!hint && <Text style={s.hint}>{hint}</Text>}
        <View style={s.foot}>
          {!tour.locked && <Pressable onPress={() => ctx.stop(false)} hitSlop={8}><Text style={s.cancel}>ยกเลิกการสอน</Text></Pressable>}
          <View style={{ flex: 1 }} />
          {canPrev && (
            <Pressable style={[s.btn, s.btnSoft]} onPress={() => { Keyboard.dismiss(); move(-1); }}>
              <Text style={s.btnSoftTxt}>ย้อนกลับ</Text>
            </Pressable>
          )}
          {showNext ? (
            <Pressable
              style={[s.btn, canNext ? s.btnMain : s.btnSoft, !canNext && { opacity: 0.75 }]}
              onPress={() => advance()}
              accessibilityState={{ disabled: !canNext }}
            >
              <Text style={canNext ? s.btnMainTxt : s.btnSoftTxt}>{nextLabel}</Text>
            </Pressable>
          ) : located && (
            <Text style={s.tapNote}>แตะในกรอบที่กระพริบเพื่อไปต่อ</Text>
          )}
        </View>
      </Animated.View>
    </View>
  );
}

/** ลูกศรขยับชี้จุดที่ต้องแตะ (บทที่ล็อก) — ปิดการเคลื่อนไหวในเครื่องไว้ = ลูกศรนิ่ง */
function PointArrow({ x, y, down }: { x: number; y: number; down: boolean }) {
  const hop = useRef(new Animated.Value(0)).current;
  useEffect(() => {
    let loop: Animated.CompositeAnimation | null = null;
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled().catch(() => false).then((still) => {
      if (!alive || still) return;
      loop = Animated.loop(Animated.sequence([
        Animated.timing(hop, { toValue: 1, duration: 420, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
        Animated.timing(hop, { toValue: 0, duration: 420, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
      ]));
      loop.start();
    });
    return () => { alive = false; loop?.stop(); };
  }, [hop]);
  return (
    <Animated.View
      pointerEvents="none"
      style={[s.arrow, { left: x - 28, top: y, transform: [{ translateY: hop.interpolate({ inputRange: [0, 1], outputRange: [0, down ? -12 : 12] }) }] }]}
    >
      <View style={{ alignItems: 'center', transform: [{ rotate: down ? '180deg' : '0deg' }] }}>
        <View style={s.arrowHead} />
        <View style={s.arrowStem} />
      </View>
    </Animated.View>
  );
}

const s = StyleSheet.create({
  arrow: {
    position: 'absolute', width: 56, height: 56, borderRadius: 28, backgroundColor: C.gold, borderWidth: 3, borderColor: '#fff',
    alignItems: 'center', justifyContent: 'center', elevation: 13,
  },
  arrowHead: {
    width: 0, height: 0, borderLeftWidth: 13, borderRightWidth: 13, borderBottomWidth: 15,
    borderLeftColor: 'transparent', borderRightColor: 'transparent', borderBottomColor: '#1b1503',
  },
  arrowStem: { width: 9, height: 12, backgroundColor: '#1b1503', borderBottomLeftRadius: 3, borderBottomRightRadius: 3 },
  pane: { position: 'absolute', backgroundColor: C.dim },
  ring: { position: 'absolute', borderWidth: 3, borderRadius: 12 },
  exit: {
    position: 'absolute', right: 12, backgroundColor: 'rgba(20,14,48,0.86)', borderRadius: 999,
    paddingHorizontal: 14, paddingVertical: 8, borderWidth: 1, borderColor: 'rgba(255,255,255,0.5)',
  },
  exitTxt: { color: '#fff', fontWeight: '700', fontSize: 13 },
  card: {
    position: 'absolute', left: 10, right: 10, backgroundColor: C.card, borderRadius: 18, padding: 14,
    shadowColor: '#140a3c', shadowOpacity: 0.35, shadowRadius: 18, shadowOffset: { width: 0, height: 10 }, elevation: 12,
  },
  cardHead: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  tourName: { color: C.purple, fontWeight: '700', fontSize: 12 },
  count: { color: C.muted, fontSize: 11 },
  bar: { height: 4, borderRadius: 4, backgroundColor: '#ece5fa', marginVertical: 10, overflow: 'hidden' },
  barFill: { height: 4, backgroundColor: C.purple, borderRadius: 4 },
  title: { color: C.ink, fontWeight: '800', fontSize: 15.5, marginBottom: 4 },
  body: { color: C.body, fontSize: 14, lineHeight: 21 },
  hint: {
    marginTop: 9, color: C.hintInk, backgroundColor: C.hintBg, borderRadius: 10, padding: 8,
    fontSize: 12.5, fontWeight: '600', overflow: 'hidden',
  },
  foot: { flexDirection: 'row', alignItems: 'center', marginTop: 12, gap: 6 },
  cancel: { color: C.muted, fontSize: 13, fontWeight: '700' },
  btn: { borderRadius: 10, paddingHorizontal: 14, paddingVertical: 9 },
  btnMain: { backgroundColor: C.purple },
  btnMainTxt: { color: '#fff', fontWeight: '700', fontSize: 13 },
  btnSoft: { backgroundColor: C.purpleSoft },
  btnSoftTxt: { color: '#5b4a8c', fontWeight: '700', fontSize: 13 },
  float: { position: 'absolute', alignItems: 'flex-end' },
  floatX: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  floatXDot: {
    width: 26, height: 26, borderRadius: 13, backgroundColor: C.ink, borderWidth: 1.5, borderColor: '#fff',
    alignItems: 'center', justifyContent: 'center',
  },
  floatXTxt: { color: '#fff', fontSize: 17, lineHeight: 20, fontWeight: '700', includeFontPadding: false },
  edge: { position: 'absolute', width: 44, height: 44, alignItems: 'flex-end', justifyContent: 'center' },
  edgeTab: {
    width: 30, height: 40, borderTopLeftRadius: 20, borderBottomLeftRadius: 20, backgroundColor: C.purple,
    alignItems: 'center', justifyContent: 'center',
  },
  dock: {
    alignItems: 'center', justifyContent: 'center', overflow: 'hidden', borderWidth: 1,
    backgroundColor: 'rgba(255,255,255,0.14)', borderColor: 'rgba(246,227,166,0.45)',
  },
  dockTxt: { color: '#fff', fontWeight: '800', fontSize: 11 },
  launcher: {
    width: 46, height: 46, borderTopLeftRadius: 23, borderBottomLeftRadius: 23,
    backgroundColor: C.purple, alignItems: 'center', justifyContent: 'center', opacity: 0.92,
    shadowColor: '#140a3c', shadowOpacity: 0.3, shadowRadius: 8, shadowOffset: { width: 0, height: 4 }, elevation: 8,
  },
  launcherTxt: { color: '#fff', fontWeight: '800', fontSize: 13 },
  launcherAva: { width: 52, height: 64, borderTopLeftRadius: 26, borderBottomLeftRadius: 26, opacity: 1 },
  launcherTxtAva: { fontSize: 11, lineHeight: 15 },
  notice: {
    position: 'absolute', left: 10, right: 10, flexDirection: 'row', alignItems: 'center', gap: 10,
    backgroundColor: C.card, borderRadius: 18, padding: 12,
    shadowColor: '#140a3c', shadowOpacity: 0.35, shadowRadius: 18, shadowOffset: { width: 0, height: 10 }, elevation: 12,
  },
  noticeBody: { color: C.body, fontSize: 13, lineHeight: 19 },
  sheetBackdrop: { flex: 1, backgroundColor: 'rgba(10,8,24,0.5)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: C.card, borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 16, gap: 8 },
  sheetHead: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 4 },
  sheetTitle: { flex: 1, color: C.ink, fontWeight: '800', fontSize: 16 },
  sheetNote: { color: C.body, fontSize: 14, lineHeight: 21 },
  topic: { borderWidth: 1, borderColor: '#e2d7f7', borderRadius: 12, padding: 12, backgroundColor: '#fff' },
  topicTitle: { color: C.ink, fontWeight: '700', fontSize: 14 },
  topicSum: { color: C.muted, fontSize: 12.5, marginTop: 2 },
  chat: { borderRadius: 12, padding: 12, backgroundColor: C.purple, alignItems: 'center' },
  chatTxt: { color: '#fff', fontWeight: '800', fontSize: 15 },
  chatSum: { color: '#fff', fontSize: 12.5, marginTop: 2 },
  sheetClose: { alignSelf: 'center', paddingVertical: 10, paddingHorizontal: 24 },
  sheetCloseTxt: { color: C.muted, fontWeight: '700' },
  tapNote: { color: C.hintInk, fontSize: 12, fontWeight: '700', maxWidth: 150, textAlign: 'right' },
  sheetOff: { alignSelf: 'center', paddingVertical: 6, paddingHorizontal: 12 },
  sheetOffTxt: { color: C.muted, fontSize: 12, textDecorationLine: 'underline', textAlign: 'center' },
  sound: {
    borderWidth: 1, borderColor: '#e2d7f7', backgroundColor: '#fff', borderRadius: 999,
    paddingHorizontal: 10, paddingVertical: 5,
  },
  soundTxt: { color: C.purple, fontSize: 11, fontWeight: '700' },
  soundOffTxt: { color: C.muted },
});
