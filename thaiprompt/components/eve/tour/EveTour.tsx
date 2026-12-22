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
 *     ยกเว้นจุดที่ไม่ได้แสดงบนจอจริงๆ (หาไม่เจอ) — ให้ไปต่อได้ ไม่งั้นค้างทั้งบท
 *   - มีเสียงเหมือนเว็บ: อ่านชื่อขั้น + คำอธิบายด้วยเสียงเดียวกับเว็บ (services/eveVoice → /eve/tts) · ปุ่ม เสียง เปิด/ปิด บนการ์ด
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
  Animated,
  BackHandler,
  Dimensions,
  Easing,
  Modal,
  Pressable,
  ScrollView,
  type ScrollViewProps,
  StyleSheet,
  Text,
  View,
  type ViewProps,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFocusEffect, useSegments } from 'expo-router';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { loadEveTours, toursForScreen, type Tour, type TourStep } from '@/services/api/eveTourApi';
import { minReadMs, speak, stopSpeaking } from '@/services/eveVoice';
import { useEveTourPrefs } from '@/stores/eveTourPrefsStore';

const IDLE_MS = 9000;
const PAD = 8;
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
type ScrollerApi = { reveal: (ref: React.RefObject<View | null>) => void };

interface Ctx {
  tours: Tour[];
  screen: string;
  active: { tour: Tour; index: number } | null;
  start: (tourId: string) => boolean;
  /** เริ่มสอนเองครั้งเดียว (เช่นหน้าสมัครจากลิงก์แนะนำ) — ผู้ใช้เคยยกเลิก/เรียนจบแล้วจะไม่เริ่มซ้ำ */
  autoStart: (tourId: string) => Promise<void>;
  stop: (finished?: boolean) => void;
  /** ไปขั้นที่กำหนดของบทสอนที่กำลังสอน (เกินขั้นสุดท้าย = จบ) */
  goTo: (index: number) => void;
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
  const [active, setActive] = useState<{ tour: Tour; index: number } | null>(null);
  const [version, setVersion] = useState(0);
  const targets = useRef(new Map<string, TargetEntry>());
  const activeRef = useRef(active);
  activeRef.current = active;

  useEffect(() => {
    let alive = true;
    loadEveTours()
      .then((t) => { if (alive) setTours(t); })
      .catch(() => undefined);
    useEveTourPrefs.getState().load().catch(() => undefined);
    return () => { alive = false; stopSpeaking(); };
  }, []);

  const seenKey = (id: string) => `eve_tour_seen:${id}`;

  const stop = useCallback((finished = false) => {
    const cur = activeRef.current;
    if (cur) AsyncStorage.setItem(seenKey(cur.tour.id), finished ? 'done' : 'cancel').catch(() => undefined);
    stopSpeaking();
    setActive(null);
  }, []);

  const start = useCallback((tourId: string) => {
    const tour = tours.find((t) => t.id === tourId);
    if (!tour) return false;
    setActive({ tour, index: 0 });
    return true;
  }, [tours]);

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

  const goTo = useCallback((index: number) => {
    setActive((cur) => {
      if (!cur || index < 0) return cur;
      if (index >= cur.tour.steps.length) {
        AsyncStorage.setItem(seenKey(cur.tour.id), 'done').catch(() => undefined);
        stopSpeaking();
        return null;
      }
      return { tour: cur.tour, index };
    });
  }, []);

  const next = useCallback(() => {
    const cur = activeRef.current;
    if (cur) goTo(cur.index + 1);
  }, [goTo]);

  const pressed = useCallback((id: string) => {
    const cur = activeRef.current;
    const step = cur?.tour.steps[cur.index];
    if (step && step.action === 'click' && step.target === id) setTimeout(next, 60);
  }, [next]);

  const value = useMemo<Ctx>(() => ({
    tours, screen, active, start, autoStart, stop, goTo, register, update, pressed, version, targets,
  }), [tours, screen, active, start, autoStart, stop, goTo, register, update, pressed, version]);

  return <TourCtx.Provider value={value}>{children}</TourCtx.Provider>;
}

/**
 * จุดที่น้อง Eve ชี้ได้ — ครอบส่วนของจอที่จะสอน
 * filled: ช่องกรอก/ตัวเลือกที่บังคับ ส่งค่าว่ากรอกแล้วหรือยัง (ปุ่ม ถัดไป จะกดได้เมื่อเป็น true)
 */
export function TourTarget({ id, filled, children, style, onTouchEnd, ...rest }: ViewProps & { id: string; filled?: boolean }) {
  const ctx = useContext(TourCtx);
  const scroller = useContext(ScrollerCtx);
  const ref = useRef<View | null>(null);
  const filledRef = useRef(filled);
  filledRef.current = filled;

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
      onTouchEnd={(e) => { ctx?.pressed(id); onTouchEnd?.(e); }}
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
      {ctx.active && <TourOverlay />}
    </>
  );
}

function EveTourLauncher() {
  const ctx = useContext(TourCtx)!;
  const insets = useSafeAreaInsets();
  const [open, setOpen] = useState(false);
  const enabled = useEveTourPrefs((p) => p.enabled);
  const setEnabled = useEveTourPrefs((p) => p.setEnabled);
  // ผู้ใช้ปิดระบบสอนไว้ (ตั้งค่า > ระบบสอนน้อง Eve) = ไม่มีปุ่มข้างจอ
  if (!enabled) return null;
  if (HIDE_LAUNCHER_ON.some((s) => ctx.screen === s || ctx.screen.startsWith(s + '/'))) return null;
  if (!ctx.tours.length) return null;

  const here = toursForScreen(ctx.tours, ctx.screen);
  const top = Dimensions.get('window').height * 0.58;

  return (
    <>
      <Pressable
        onPress={() => setOpen(true)}
        accessibilityRole="button"
        accessibilityLabel="ให้น้อง Eve สอนการใช้งานหน้านี้"
        style={[s.launcher, { top, right: Math.max(0, insets.right) }]}
      >
        <Text style={s.launcherTxt}>สอน</Text>
      </Pressable>
      <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
        <Pressable style={s.sheetBackdrop} onPress={() => setOpen(false)}>
          <Pressable style={[s.sheet, { paddingBottom: 16 + insets.bottom }]} onPress={() => undefined}>
            <View style={s.sheetHead}>
              <View style={s.ava}><Text style={s.avaTxt}>Eve</Text></View>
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
                ไปที่หน้าสมัคร หน้าสินค้า ตะกร้า หน้าร้านค้า หรือหน้าไรเดอร์ แล้วกดปุ่ม สอน อีกครั้ง น้อง Eve จะพาทำทีละขั้นค่ะ
              </Text>
            )}
            <Pressable style={s.sheetClose} onPress={() => setOpen(false)}>
              <Text style={s.sheetCloseTxt}>ปิด</Text>
            </Pressable>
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

function TourOverlay() {
  const ctx = useContext(TourCtx)!;
  const insets = useSafeAreaInsets();
  const { tour, index } = ctx.active!;
  const step: TourStep = tour.steps[index];
  const [rect, setRect] = useState<Rect | null>(null);
  const [missing, setMissing] = useState(false);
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
  // อ่าน/ฟังคำอธิบายขั้นนี้จบแล้วหรือยัง — ยังไม่จบ = กด ถัดไป ไม่ได้ (ห้ามข้ามขั้น)
  const [readDone, setReadDone] = useState(false);
  const speakingRef = useRef(false);
  const stepText = `${step.title}\n${step.body}`;

  const entry = step.target ? ctx.targets.current.get(step.target) : undefined;
  const filled = entry?.filled;
  const needsValue = step.require && (step.action === 'input' || step.action === 'select');
  const valueOk = !needsValue || missing || filled !== false;
  const canNext = valueOk && readDone;

  // เปลี่ยนขั้น: น้อง Eve อ่านออกเสียง (ถ้าเปิดเสียง) + นับเวลาอ่านขั้นต่ำ → ครบทั้งสองอย่างจึงปลดล็อก ถัดไป
  //   ปิดเสียงกลางคัน = เสียงหยุด แต่ยังต้องครบเวลาอ่านขั้นต่ำ · เสียงโหลดไม่ได้ = ไม่ค้าง (speak resolve เสมอ)
  useEffect(() => {
    let alive = true;
    let timerDone = false;
    let voiceDone = !useEveTourPrefs.getState().sound;
    setReadDone(false);
    const check = () => { if (alive && timerDone && voiceDone) setReadDone(true); };
    const timer = setTimeout(() => { timerDone = true; check(); }, minReadMs(stepText));
    if (!voiceDone) {
      speakingRef.current = true;
      speak(stepText).finally(() => {
        speakingRef.current = false;
        voiceDone = true;
        check();
      });
    } else {
      stopSpeaking();
    }
    return () => { alive = false; clearTimeout(timer); };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tour.id, index]);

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

  // เปลี่ยนขั้น: หาเป้า (รอโผล่สูงสุด ~4 วิ เผื่อเพิ่งเปลี่ยนจอ) แล้วเลื่อนให้เห็น
  useEffect(() => {
    let alive = true;
    setRect(null); setMissing(false); setOffscreen(false); setHint('');
    if (!step.target) { setMissing(false); return undefined; }
    let tries = 0;
    let revealed = false;
    const tick = async () => {
      if (!alive) return;
      const e = ctx.targets.current.get(step.target!);
      // ไม่มีเป้า หรือมีแต่ขนาดเป็นศูนย์ (ของข้างในไม่แสดง) = ยังหาไม่เจอ
      const r = e ? await measure(e.ref) : null;
      if (!alive) return;
      if (e && !revealed) { revealed = true; e.scroller?.reveal(e.ref); }
      if (r) {
        tries = 0;
        setRect(r);
        setMissing(false);
        setOffscreen(r.y + r.h < 0 || r.y > win.height);
      } else {
        // เป้าหายไป (เช่นเปลี่ยนจอ) — อย่าค้างกรอบเก่าไว้
        if (tries > 1) setRect(null);
        // optional ข้ามเร็ว (~1.4 วิ) · ขั้นปกติรอนานกว่าเผื่อจอเพิ่งเปิด (~3.4 วิ)
        if (++tries > (step.optional ? 5 : 12)) {
          if (step.optional) { skipRef.current(); return; }
          setMissing(true);
        }
      }
      setTimeout(tick, 280);
    };
    tick();
    return () => { alive = false; };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tour.id, index]);

  // ขั้นที่ไม่มีบนจอนี้ (optional) → ข้ามไปทางเดียวกับที่ผู้ใช้กำลังไป (กด ย้อนกลับ ก็ย้อนต่อ)
  const lastIndex = useRef(index);
  const dir = useRef(1);
  if (index !== lastIndex.current) {
    dir.current = index < lastIndex.current ? -1 : 1;
    lastIndex.current = index;
  }
  const skipRef = useRef<() => void>(() => undefined);
  skipRef.current = () => {
    if (dir.current < 0 && index > 0) ctx.goTo(index - 1);
    else advance(true);
  };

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

  // ปุ่มย้อนกลับของ Android = ออกจากโหมดสอน
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => { ctx.stop(false); return true; });
    return () => sub.remove();
  }, [ctx]);

  function advance(skipping = false) {
    if (!skipping && !readDone) {
      setHint(sound ? 'ฟังน้อง Eve อธิบายให้จบก่อนนะคะ แล้วค่อยกด ถัดไป' : 'อ่านคำอธิบายให้จบก่อนนะคะ แล้วค่อยกด ถัดไป');
      shake();
      return;
    }
    if (!skipping && needsValue && !valueOk) {
      setHint(step.action === 'input' ? 'กรอกข้อมูลในช่องที่ไฮไลต์ก่อนนะคะ แล้วค่อยกด ถัดไป' : 'เลือกตัวเลือกในกรอบที่ไฮไลต์ก่อนนะคะ');
      shake();
      return;
    }
    ctx.goTo(index + 1);
  }

  const outside = (insideInfo = false) => {
    setHint(insideInfo ? 'ขั้นนี้ให้ดูก่อนค่ะ อ่านแล้วกด ถัดไป'
      : step.action === 'click' ? 'ระหว่างสอนแตะได้เฉพาะในกรอบที่กระพริบค่ะ'
      : step.action === 'info' ? 'ระหว่างสอนแตะนอกกรอบไม่ได้ค่ะ กด ถัดไป เพื่อไปต่อ หรือ ยกเลิกการสอน'
      : 'ระหว่างสอนใช้ได้เฉพาะในกรอบที่ไฮไลต์ค่ะ');
    shake();
    armIdle();
  };

  // ── วาด ──
  const hole = rect && !missing && !offscreen
    ? {
      x: Math.max(0, rect.x - PAD), y: Math.max(0, rect.y - PAD),
      x2: Math.min(win.width, rect.x + rect.w + PAD), y2: Math.min(win.height, rect.y + rect.h + PAD),
    }
    : null;
  const cardAtTop = !!hole && (hole.y + hole.y2) / 2 > win.height * 0.55;
  const cardTop = cardAtTop ? insets.top + 56 : undefined;
  const cardBottom = cardAtTop ? undefined : 12 + insets.bottom;
  const n = tour.steps.length;
  // ห้ามข้ามขั้น (เจ้าของสั่ง 2026-12-22): ขั้นที่ต้องแตะไม่มีปุ่มไปต่อ — ต้องแตะจุดจริง
  //   ยกเว้นจุดนั้นไม่ได้แสดงบนจอ (หาไม่เจอ) ถึงให้กด ถัดไป ได้ ไม่งั้นค้างทั้งบท
  const showNext = step.action !== 'click' || missing;
  const nextLabel = index === n - 1 ? 'เสร็จสิ้น' : 'ถัดไป';

  return (
    <View style={StyleSheet.absoluteFill} pointerEvents="box-none">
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
        </>
      ) : offscreen ? (
        // ไม่บังการแตะ ให้เลื่อนจอได้ จนกว่าเป้าจะโผล่บนจอ
        <View pointerEvents="none" style={[s.pane, StyleSheet.absoluteFill, { opacity: 0.55 }]} />
      ) : (
        <Pressable style={[s.pane, StyleSheet.absoluteFill]} onPress={() => outside()} />
      )}

      <Pressable style={[s.exit, { top: insets.top + 8 }]} onPress={() => ctx.stop(false)} accessibilityRole="button">
        <Text style={s.exitTxt}>ยกเลิกการสอน</Text>
      </Pressable>

      <Animated.View
        onLayout={(e) => setCardH(e.nativeEvent.layout.height)}
        style={[s.card, {
          top: hole ? cardTop : offscreen ? (rect && rect.y < 0 ? undefined : insets.top + 56) : Math.max(insets.top + 56, (win.height - cardH) / 2),
          bottom: hole ? cardBottom : offscreen && rect && rect.y < 0 ? 12 + insets.bottom : undefined,
          transform: [{ translateX: shakeX }],
        }]}
      >
        <View style={s.cardHead}>
          <View style={s.ava}><Text style={s.avaTxt}>Eve</Text></View>
          <View style={{ flex: 1 }}>
            <Text style={s.tourName} numberOfLines={1}>{tour.title}</Text>
            <Text style={s.count}>{`ขั้นที่ ${index + 1} จาก ${n}`}</Text>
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
        <Text style={s.title}>{step.title}</Text>
        <Text style={s.body}>{step.body}</Text>
        {offscreen && !missing && (
          <Text style={s.hint}>{rect && rect.y < 0 ? 'เลื่อนหน้าจอขึ้นอีกนิด จุดที่จะสอนอยู่ด้านบนค่ะ' : 'เลื่อนหน้าจอลงอีกนิด จุดที่จะสอนอยู่ด้านล่างค่ะ'}</Text>
        )}
        {missing && <Text style={s.hint}>จุดนี้ไม่ได้แสดงอยู่บนหน้าจอตอนนี้ค่ะ อ่านคำอธิบายแล้วกด ถัดไป ได้เลย</Text>}
        {!!hint && <Text style={s.hint}>{hint}</Text>}
        <View style={s.foot}>
          <Pressable onPress={() => ctx.stop(false)} hitSlop={8}><Text style={s.cancel}>ยกเลิกการสอน</Text></Pressable>
          <View style={{ flex: 1 }} />
          {index > 0 && (
            <Pressable style={[s.btn, s.btnSoft]} onPress={() => ctx.goTo(index - 1)}>
              <Text style={s.btnSoftTxt}>ย้อนกลับ</Text>
            </Pressable>
          )}
          {showNext ? (
            <Pressable
              style={[s.btn, s.btnMain, !canNext && { opacity: 0.45 }]}
              onPress={() => advance()}
              accessibilityState={{ disabled: !canNext }}
            >
              <Text style={s.btnMainTxt}>{nextLabel}</Text>
            </Pressable>
          ) : (
            <Text style={s.tapNote}>แตะในกรอบที่กระพริบเพื่อไปต่อ</Text>
          )}
        </View>
      </Animated.View>
    </View>
  );
}

const s = StyleSheet.create({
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
  ava: { width: 40, height: 40, borderRadius: 20, backgroundColor: C.purple, alignItems: 'center', justifyContent: 'center' },
  avaTxt: { color: '#fff', fontWeight: '800', fontSize: 13 },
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
  launcher: {
    position: 'absolute', width: 46, height: 46, borderTopLeftRadius: 23, borderBottomLeftRadius: 23,
    backgroundColor: C.purple, alignItems: 'center', justifyContent: 'center', opacity: 0.92,
    shadowColor: '#140a3c', shadowOpacity: 0.3, shadowRadius: 8, shadowOffset: { width: 0, height: 4 }, elevation: 8,
  },
  launcherTxt: { color: '#fff', fontWeight: '800', fontSize: 13 },
  sheetBackdrop: { flex: 1, backgroundColor: 'rgba(10,8,24,0.5)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: C.card, borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 16, gap: 8 },
  sheetHead: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 4 },
  sheetTitle: { flex: 1, color: C.ink, fontWeight: '800', fontSize: 16 },
  sheetNote: { color: C.body, fontSize: 14, lineHeight: 21 },
  topic: { borderWidth: 1, borderColor: '#e2d7f7', borderRadius: 12, padding: 12, backgroundColor: '#fff' },
  topicTitle: { color: C.ink, fontWeight: '700', fontSize: 14 },
  topicSum: { color: C.muted, fontSize: 12.5, marginTop: 2 },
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
