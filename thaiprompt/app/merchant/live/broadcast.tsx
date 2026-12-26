/**
 * ส่งภาพจากกล้องมือถือเข้าไลฟ์ (โหมด WebRTC / WHIP) — /merchant/live/broadcast?id={id}
 *
 * หน้าควบคุมไลฟ์กด "เปิดกล้องส่งภาพ" → prepare ได้ broadcast_url (ลิงก์มีลายเซ็น อายุ 30 นาที)
 * → วางไว้ใน broadcastHandoff (หน่วยความจำ) → เปิดหน้านี้ → หน้านี้ "หยิบ" ลิงก์ไปครั้งเดียว
 *
 * ⚠️ broadcast_url เป็นความลับ: อยู่ใน state ของหน้านี้เท่านั้น ห้าม log / ห้ามใส่ route param / ห้ามเก็บลงเครื่อง
 *
 * - ไม่มีลิงก์ (หมดอายุ / ไลฟ์อื่น / เปิดจากประวัติ) → บอกให้กลับไปกด "เตรียมกล้อง" ใหม่ที่หน้าควบคุม
 * - ขอสิทธิ์กล้อง + ไมโครโฟนก่อน (ปฏิเสธถาวร → ปุ่มเปิดการตั้งค่า · แอปรุ่นที่ไม่มีสิทธิ์ไมค์ → ให้อัปเดตแอป)
 * - WebView เปิดหน้า /live/broadcast/{id} (resources/views/live/broadcast.blade.php) — อยู่ในโดเมนของลิงก์เท่านั้น
 *   หน้านั้นแจ้งสถานะกลับด้วย postMessage {type, sessionId, reason?}: ready · publishing · stopped · error(unsupported|camera)
 *   ลิงก์ใช้ได้แค่ตอนเปิดหน้า — เปิดแล้วส่งภาพต่อได้เกิน 30 นาที · โหลดใหม่หลังหมดอายุ = server ตอบ 403 → ให้เตรียมใหม่
 * - กันจอดับระหว่างอยู่หน้านี้ · ถามสถานะไลฟ์ทุก ~10 วินาที (ไลฟ์จบ = หยุดกล้องเอง) + ปุ่ม "เริ่มไลฟ์" ตอนยังไม่เริ่ม
 * - ออกจากหน้า (ปุ่มย้อนกลับ / ปุ่ม back ของเครื่อง / ปัดกลับ) → ถาม "หยุดส่งภาพ?" — กล้องหยุด แต่ไลฟ์ยังไม่จบ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, AppState, Linking, StyleSheet, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams, useNavigation } from 'expo-router';
import { usePreventRemove } from 'expo-router/react-navigation';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { WebView as WebViewType, WebViewMessageEvent } from 'react-native-webview';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Screen, resultHaptic, type IconName } from '@/components/ui';
import {
  LiveStatusPill,
  alertLiveFailure,
  formatCount,
  formatMinutes,
  isBroadcastUrlFresh,
  isLiveFinished,
  minutesSince,
  takeBroadcastHandoff,
  clearBroadcastHandoff,
  useBroadcastPermissions,
  type BroadcastHandoff,
} from '@/components/merchant/live';
import { useKeepScreenOn } from '@/hooks/useKeepScreenOn';
import { useAuthStore } from '@/stores/authStore';
import {
  SELLER_LIVE_IDLE_POLL_MS,
  getSellerLive,
  startSellerLive,
  type SellerLiveSession,
} from '@/services/api/sellerLiveApi';
import { isTrustedWebUrl } from '@/utils/linking';
import { useTheme, palette, radii, spacing, toneColors, typography, type Tone } from '@/theme';

// react-native-webview เป็น native module → โหลดแบบ lazy (build ที่ไม่มี = ข้อความให้อัปเดตแอป ไม่ล้มทั้งแอป)
let webViewComponent: typeof WebViewType | null | undefined;
const loadWebView = (): typeof WebViewType | null => {
  if (webViewComponent !== undefined) return webViewComponent;
  try {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    webViewComponent = (require('react-native-webview') as { WebView: typeof WebViewType }).WebView ?? null;
  } catch {
    webViewComponent = null;
  }
  return webViewComponent;
};

/**
 * host ของลิงก์ https (ไม่พึ่ง URL polyfill) — ใช้เทียบโดเมนเท่านั้น ห้าม log ตัวลิงก์
 * หลัง host ต้องเป็น / ? # หรือจบลิงก์ — กัน https://เว็บเรา@เว็บอื่น/ (ส่วนหน้า @ คือ userinfo ไม่ใช่ host)
 */
const hostOf = (url: string | null | undefined): string | null => {
  if (typeof url !== 'string') return null;
  const m = /^https:\/\/([^/?#@\s]+)(?:[/?#]|$)/i.exec(url.trim());
  return m ? m[1].toLowerCase().replace(/:\d+$/, '') : null;
};

/** สั่งหน้าส่งภาพให้หยุด (หน้านั้นฟัง pagehide → ปิดการเชื่อมต่อ + แจ้ง Cloudflare เลิกส่ง) */
const STOP_PAGE_JS = "try{window.dispatchEvent(new Event('pagehide'))}catch(e){}true;";

/** รอให้คำสั่งหยุดไปถึงหน้าเว็บก่อนปิดหน้า */
const LEAVE_DELAY_MS = 150;

// =====================================================
// ข้อความจากหน้าส่งภาพ (postMessage)
// =====================================================

type PageMessageType = 'ready' | 'publishing' | 'stopped' | 'error';
const PAGE_MESSAGE_TYPES: PageMessageType[] = ['ready', 'publishing', 'stopped', 'error'];

/** แปลงข้อความจากหน้าเว็บแบบปลอดภัย — ไม่ใช่ JSON / ไลฟ์ไม่ตรง / type ไม่รู้จัก = ทิ้ง */
const parsePageMessage = (raw: unknown, sessionId: number): { type: PageMessageType; reason: string | null } | null => {
  if (typeof raw !== 'string' || raw.length === 0 || raw.length > 2000) return null;
  let data: unknown;
  try {
    data = JSON.parse(raw);
  } catch {
    return null;
  }
  if (!data || typeof data !== 'object' || Array.isArray(data)) return null;
  const d = data as Record<string, unknown>;
  if (d.sessionId !== sessionId) return null;
  if (typeof d.type !== 'string' || !PAGE_MESSAGE_TYPES.includes(d.type as PageMessageType)) return null;
  return { type: d.type as PageMessageType, reason: typeof d.reason === 'string' ? d.reason : null };
};

// =====================================================
// สถานะ
// =====================================================

type Phase =
  /** ไม่มีลิงก์ส่งภาพ (หมดอายุ / ไลฟ์อื่น / เปิดจากประวัติ) */
  | { kind: 'missing' }
  /** server บอกว่าลิงก์หมดอายุ (403) หรือจะโหลดใหม่แต่ลิงก์เก่าเกินไป */
  | { kind: 'expired' }
  /** ไลฟ์จบแล้ว */
  | { kind: 'ended' }
  /** เปิดหน้าส่งภาพไม่สำเร็จ */
  | { kind: 'failed'; message: string }
  | { kind: 'web' };

type CamStatus =
  | { kind: 'loading' }
  | { kind: 'opening' }
  | { kind: 'ready' }
  | { kind: 'sending' }
  | { kind: 'stopped' }
  | { kind: 'error'; reason: 'camera' | 'unsupported' | 'unknown' };

const CAM_LOOK: Record<CamStatus['kind'], { tone: Tone; icon: IconName }> = {
  loading: { tone: 'info', icon: 'globe' },
  opening: { tone: 'info', icon: 'camera' },
  ready: { tone: 'gold', icon: 'camera' },
  sending: { tone: 'danger', icon: 'broadcast' },
  stopped: { tone: 'warning', icon: 'pause' },
  error: { tone: 'danger', icon: 'warning-circle' },
};

const camText = (cam: CamStatus, session: SellerLiveSession | null): { title: string; hint: string | null } => {
  switch (cam.kind) {
    case 'loading':
      return { title: 'กำลังเปิดหน้าส่งภาพ…', hint: null };
    case 'opening':
      return { title: 'กำลังเปิดกล้องและไมโครโฟน…', hint: null };
    case 'ready':
      return { title: 'กล้องพร้อมแล้ว', hint: 'กด "เริ่มส่งภาพ" ด้านล่างเพื่อส่งภาพเข้าไลฟ์' };
    case 'sending':
      return {
        title: 'กำลังส่งภาพเข้าไลฟ์',
        hint:
          session?.status === 'scheduled'
            ? 'คนดูยังไม่เห็นภาพ จนกว่าจะกด "เริ่มไลฟ์" ด้านล่าง'
            : 'อย่าสลับไปแอปอื่นหรือล็อกจอ ภาพจะหยุด',
      };
    case 'stopped':
      return { title: 'หยุดส่งภาพแล้ว', hint: 'กด "เริ่มส่งภาพ" อีกครั้งเพื่อส่งภาพต่อ (สัญญาณหลุด ให้ตรวจสอบอินเทอร์เน็ตก่อน)' };
    case 'error':
      if (cam.reason === 'unsupported') {
        return {
          title: 'เครื่องนี้ส่งภาพจากกล้องในแอปไม่ได้',
          hint: 'อัปเดตแอปและระบบของเครื่องเป็นรุ่นล่าสุด หรือสร้างไลฟ์ใหม่แบบ OBS/Larix (RTMPS)',
        };
      }
      if (cam.reason === 'camera') {
        return {
          title: 'เปิดกล้องหรือไมโครโฟนไม่สำเร็จ',
          hint: 'ปิดแอปอื่นที่ใช้กล้องอยู่ หรือเปิดสิทธิ์กล้องและไมโครโฟนในการตั้งค่า แล้วกด "ลองใหม่"',
        };
      }
      return { title: 'หน้าส่งภาพขัดข้อง', hint: 'กด "ลองใหม่" หรือกลับไปหน้าควบคุมแล้วกดเตรียมกล้องใหม่' };
  }
};

export default function SellerLiveBroadcastScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const liveId = /^\d+$/.test(String(id ?? '')) ? Number(id) : 0;
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const navigation = useNavigation();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const WebView = loadWebView();

  // ---------- หยิบลิงก์ส่งภาพครั้งเดียวตอนเปิดหน้า (⚠️ ความลับ — อยู่ใน state ของหน้านี้เท่านั้น) ----------
  const [handoff] = useState<BroadcastHandoff | null>(() => {
    if (!liveId) {
      clearBroadcastHandoff();
      return null;
    }
    const item = takeBroadcastHandoff(liveId);
    // รับเฉพาะ https ของโดเมนเรา (กันค่าแปลกพาไปเว็บอื่น)
    return item && isTrustedWebUrl(item.url) ? item : null;
  });
  const allowedHost = hostOf(handoff?.url);

  const [session, setSession] = useState<SellerLiveSession | null>(() => handoff?.session ?? null);
  const [phase, setPhase] = useState<Phase>(() => {
    if (!handoff || !allowedHost) return { kind: 'missing' };
    if (handoff.session && isLiveFinished(handoff.session.status)) return { kind: 'ended' };
    return { kind: 'web' };
  });
  const [cam, setCam] = useState<CamStatus>({ kind: 'loading' });
  const [webKey, setWebKey] = useState(0);
  const [starting, setStarting] = useState(false);

  const mountedRef = useRef(true);
  const webRef = useRef<WebViewType>(null);
  const leaveTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const startBusyRef = useRef(false);
  const pollBusyRef = useRef(false);
  const statusRef = useRef<string>(handoff?.session?.status ?? 'scheduled');

  /** สั่งหน้าส่งภาพให้หยุด (ไม่สำเร็จก็ไม่เป็นไร — ปิด WebView แล้วกล้องก็หยุดเอง) */
  const stopPage = useCallback(() => {
    try {
      webRef.current?.injectJavaScript(STOP_PAGE_JS);
    } catch {
      // WebView ถูกถอดไปแล้ว
    }
  }, []);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      if (leaveTimerRef.current) clearTimeout(leaveTimerRef.current);
      stopPage();
    };
  }, [stopPage]);

  const isWeb = phase.kind === 'web';
  const perm = useBroadcastPermissions(isWeb && isAuthenticated);
  const webActive = isWeb && perm.state.kind === 'granted' && !!WebView;

  // กันจอดับตลอดที่อยู่หน้านี้และกล้องเปิดอยู่
  useKeepScreenOn('seller-live-broadcast', webActive);

  // ---------- ไลฟ์จบ → หยุดกล้อง ----------
  const markEnded = useCallback(() => {
    statusRef.current = 'ended';
    stopPage();
    setPhase({ kind: 'ended' });
  }, [stopPage]);

  // ---------- ถามสถานะไลฟ์ (ทุก ~10 วินาที เฉพาะตอนเปิดหน้านี้อยู่ + แอปอยู่หน้าจอ) ----------
  const poll = useCallback(async () => {
    if (!liveId || pollBusyRef.current || isLiveFinished(statusRef.current)) return;
    pollBusyRef.current = true;
    // after = ค่าสูงมาก → ไม่ต้องส่งคอมเมนต์กลับมา (หน้านี้ไม่แสดงคอมเมนต์)
    const res = await getSellerLive(liveId, Number.MAX_SAFE_INTEGER);
    pollBusyRef.current = false;
    if (!mountedRef.current) return;
    if (res.success) {
      statusRef.current = res.data.session.status;
      setSession(res.data.session);
      if (isLiveFinished(res.data.session.status)) markEnded();
    } else if (res.status === 404 || res.code === 'LIVE_NOT_FOUND') {
      markEnded();
    }
    // พลาดชั่วคราว (เน็ตสะดุด) → รอรอบหน้า ข้อมูลเดิมค้างไว้
  }, [liveId, markEnded]);

  useFocusEffect(
    useCallback(() => {
      if (!webActive) return undefined;
      let timer: ReturnType<typeof setInterval> | null = null;
      const start = () => {
        if (!timer) timer = setInterval(poll, SELLER_LIVE_IDLE_POLL_MS);
      };
      const stop = () => {
        if (timer) clearInterval(timer);
        timer = null;
      };
      if (AppState.currentState === 'active') start();
      const sub = AppState.addEventListener('change', (next) => {
        if (next === 'active') {
          poll();
          start();
        } else {
          stop();
        }
      });
      return () => {
        stop();
        sub.remove();
      };
    }, [webActive, poll])
  );

  // ---------- โหลดหน้าส่งภาพใหม่ (ลิงก์ยังไม่หมดอายุเท่านั้น) ----------
  const reload = useCallback(() => {
    if (!handoff || !isBroadcastUrlFresh(handoff.issuedAt)) {
      setPhase({ kind: 'expired' });
      return;
    }
    setCam({ kind: 'loading' });
    setPhase({ kind: 'web' });
    setWebKey((k) => k + 1);
  }, [handoff]);

  // ---------- เหตุการณ์ของ WebView ----------
  const onMessage = (e: WebViewMessageEvent) => {
    // รับเฉพาะข้อความจากหน้าของโดเมนลิงก์ส่งภาพ
    if (!allowedHost || hostOf(e.nativeEvent.url) !== allowedHost) return;
    const msg = parsePageMessage(e.nativeEvent.data, liveId);
    if (!msg) return;
    switch (msg.type) {
      case 'ready':
        // สลับกล้องระหว่างส่งภาพก็ส่ง ready มา — ยังส่งภาพอยู่ ไม่ลดสถานะ
        setCam((prev) => (prev.kind === 'sending' ? prev : { kind: 'ready' }));
        break;
      case 'publishing':
        resultHaptic('success');
        setCam({ kind: 'sending' });
        break;
      case 'stopped':
        resultHaptic('warning');
        setCam({ kind: 'stopped' });
        // อาจหยุดเพราะไลฟ์จบ (หน้าเว็บรู้จากสัญญาณชีพ) → เช็คสถานะทันที
        poll();
        break;
      case 'error':
        resultHaptic('error');
        setCam({
          kind: 'error',
          reason: msg.reason === 'unsupported' ? 'unsupported' : msg.reason === 'camera' ? 'camera' : 'unknown',
        });
        break;
    }
  };

  const onHttpError = (statusCode: number) => {
    if (statusCode === 403 || statusCode === 401) setPhase({ kind: 'expired' });
    else if (statusCode === 410) markEnded();
    else if (statusCode === 404) setPhase({ kind: 'failed', message: 'ไลฟ์นี้ส่งภาพจากกล้องมือถือไม่ได้แล้ว กลับไปหน้าควบคุมเพื่อดูวิธีส่งภาพ' });
    else if (statusCode === 429) setPhase({ kind: 'failed', message: 'เปิดหน้าส่งภาพถี่เกินไป รอสักครู่แล้วลองใหม่นะ' });
    else setPhase({ kind: 'failed', message: 'ระบบขัดข้องชั่วคราว ลองใหม่อีกครั้งนะ' });
  };

  // ---------- เริ่มไลฟ์ (เปิดให้คนดูเห็น) ----------
  const doStart = async () => {
    if (!liveId || startBusyRef.current) return;
    startBusyRef.current = true;
    setStarting(true);
    // โหมดกล้องมือถือส่งต่อไปแพลตฟอร์มอื่นไม่ได้ → ไม่มีปลายทาง
    const res = await startSellerLive(liveId, []);
    startBusyRef.current = false;
    if (!mountedRef.current) return;
    setStarting(false);
    if (res.success) {
      resultHaptic('success');
      statusRef.current = res.data.status;
      setSession(res.data);
    } else {
      resultHaptic('error');
      alertLiveFailure('เริ่มไลฟ์ไม่สำเร็จ', res, liveId);
    }
  };

  const onStart = () => {
    if (startBusyRef.current) return;
    Alert.alert(
      'เริ่มไลฟ์เลยไหม?',
      cam.kind === 'sending'
        ? 'ลูกค้าจะเห็นไลฟ์ทันที และผู้ติดตามร้านจะได้รับแจ้งเตือน'
        : 'ยังไม่ได้ส่งภาพเข้าไลฟ์ — ลูกค้าจะเห็นจอว่างจนกว่าคุณจะกด "เริ่มส่งภาพ" (ผู้ติดตามร้านจะได้รับแจ้งเตือนทันที)',
      [
        { text: 'ยังก่อน', style: 'cancel' },
        { text: 'เริ่มไลฟ์', onPress: () => void doStart() },
      ]
    );
  };

  // ---------- ออกจากหน้า → ถามก่อน (กล้องหยุด แต่ไลฟ์ยังไม่จบ) ----------
  usePreventRemove(webActive, ({ data }) => {
    const isLive = statusRef.current === 'live';
    Alert.alert(
      'หยุดส่งภาพ?',
      isLive
        ? 'ออกจากหน้านี้แล้วกล้องจะหยุดส่งภาพทันที แต่ไลฟ์ยังไม่จบ — คนดูจะไม่เห็นภาพจนกว่าคุณจะกลับมาเปิดกล้องใหม่\n\nจะจบไลฟ์ ให้กด "จบไลฟ์" ที่หน้าควบคุม'
        : 'ออกจากหน้านี้แล้วกล้องจะปิด ไลฟ์ยังไม่ได้เริ่มและยังไม่ถูกยกเลิก — กลับมาเปิดกล้องได้จากหน้าควบคุม',
      [
        { text: 'ส่งภาพต่อ', style: 'cancel' },
        {
          text: 'หยุดส่งภาพ',
          style: 'destructive',
          onPress: () => {
            stopPage();
            if (leaveTimerRef.current) clearTimeout(leaveTimerRef.current);
            leaveTimerRef.current = setTimeout(() => {
              leaveTimerRef.current = null;
              navigation.dispatch(data.action);
            }, LEAVE_DELAY_MS);
          },
        },
      ]
    );
  });

  /** กลับหน้าควบคุมไลฟ์ (เปิดมาจากหน้าควบคุม = ย้อนกลับ · ไม่งั้นเปิดหน้าควบคุมแทนหน้านี้) */
  const goConsole = () => {
    if (router.canGoBack()) router.back();
    else router.replace((liveId ? `/merchant/live/${liveId}` : '/merchant/live') as never);
  };

  // =====================================================
  // หน้าจอ
  // =====================================================

  const screenTitle = 'ส่งภาพจากกล้อง';
  const subtitle = session?.title || undefined;

  if (!isAuthenticated) {
    return (
      <Screen title={screenTitle} scroll={false}>
        <EmptyState icon="lock-key" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  if (phase.kind === 'missing' || phase.kind === 'expired') {
    return (
      <Screen title={screenTitle} subtitle={subtitle} scroll={false}>
        <EmptyState
          icon="link"
          title="ลิงก์ส่งภาพหมดอายุ/ไม่พบ"
          message='กลับไปหน้าควบคุมแล้วกด "เตรียมกล้อง" ใหม่ (ลิงก์ส่งภาพใช้เปิดได้ภายใน 30 นาทีหลังกดเตรียม)'
          actionLabel="กลับหน้าควบคุม"
          onAction={goConsole}
        />
      </Screen>
    );
  }

  if (phase.kind === 'ended') {
    return (
      <Screen title={screenTitle} subtitle={subtitle} scroll={false}>
        <EmptyState
          icon="broadcast"
          title="ไลฟ์นี้จบแล้ว"
          message="กล้องหยุดส่งภาพแล้ว ดูยอดขายและรายงานของไลฟ์นี้ได้ที่หน้าควบคุม"
          actionLabel="ไปหน้าควบคุม"
          onAction={goConsole}
        />
      </Screen>
    );
  }

  if (phase.kind === 'failed') {
    return (
      <Screen title={screenTitle} subtitle={subtitle} scroll={false}>
        <EmptyState
          variant="error"
          message={phase.message}
          actionLabel="ลองใหม่"
          onAction={reload}
          secondaryActionLabel="กลับหน้าควบคุม"
          onSecondaryAction={goConsole}
        />
      </Screen>
    );
  }

  if (!WebView) {
    return (
      <Screen title={screenTitle} subtitle={subtitle} scroll={false}>
        <EmptyState
          icon="warning-circle"
          title="แอปรุ่นนี้ยังส่งภาพจากกล้องไม่ได้"
          message="อัปเดตแอป Thaiprompt เป็นรุ่นล่าสุดแล้วลองใหม่นะ"
          actionLabel="กลับหน้าควบคุม"
          onAction={goConsole}
        />
      </Screen>
    );
  }

  // ---------- สิทธิ์กล้อง/ไมโครโฟน ----------
  if (perm.state.kind === 'checking') {
    return (
      <Screen title={screenTitle} subtitle={subtitle} scroll={false}>
        <View style={styles.center}>
          <ActivityIndicator size="large" color={colors.gold} />
          <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>
            กำลังขอสิทธิ์ใช้กล้องและไมโครโฟน…
          </Text>
        </View>
      </Screen>
    );
  }

  if (perm.state.kind === 'unsupported') {
    return (
      <Screen title={screenTitle} subtitle={subtitle} scroll={false}>
        <EmptyState
          icon="warning-circle"
          title="แอปรุ่นนี้ยังส่งภาพจากกล้องไม่ได้"
          message="ไลฟ์จากกล้องมือถือต้องใช้ทั้งกล้องและไมโครโฟน แต่แอปรุ่นนี้ยังไม่มีสิทธิ์ใช้ไมโครโฟน — อัปเดตแอป Thaiprompt เป็นรุ่นล่าสุด หรือสร้างไลฟ์ใหม่แบบ OBS/Larix (RTMPS)"
          actionLabel="กลับหน้าควบคุม"
          onAction={goConsole}
        />
      </Screen>
    );
  }

  if (perm.state.kind === 'denied') {
    const { blocked, camera, microphone } = perm.state;
    const missing = [!camera ? 'กล้อง' : null, !microphone ? 'ไมโครโฟน' : null].filter(Boolean).join(' และ ');
    return (
      <Screen title={screenTitle} subtitle={subtitle}>
        <Card3D padding={spacing.xl} radius={radii.xxl} contentStyle={styles.permCard}>
          <View style={[styles.permIcon, { backgroundColor: colors.goldSoft }]}>
            <Icon name="camera" size={30} color={colors.goldDeep} />
          </View>
          <Text style={[typography.h2, styles.centerText, { color: colors.textStrong }]}>
            {blocked ? `เปิดสิทธิ์${missing}ในการตั้งค่า` : `ขอใช้${missing}ก่อนนะ`}
          </Text>
          <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>
            ไลฟ์จากกล้องมือถือต้องใช้ทั้งกล้องและไมโครโฟน เพื่อส่งภาพและเสียงของคุณให้ลูกค้าที่ดูไลฟ์
          </Text>
          {blocked && (
            <Text style={[typography.caption, styles.centerText, { color: colors.textMuted }]}>
              ไปที่ การตั้งค่า › แอป › Thaiprompt › สิทธิ์ แล้วอนุญาต{missing} จากนั้นกลับมาที่หน้านี้
            </Text>
          )}
          <Button3D
            title={blocked ? 'เปิดการตั้งค่า' : `อนุญาต${missing}`}
            icon={blocked ? 'gear-six' : 'camera'}
            size="lg"
            fullWidth
            onPress={perm.request}
          />
          <Button3D title="กลับหน้าควบคุม" variant="ghost" fullWidth onPress={goConsole} />
        </Card3D>
      </Screen>
    );
  }

  // ---------- ส่งภาพ ----------
  const look = CAM_LOOK[cam.kind];
  const tone = toneColors(look.tone, colors);
  const text = camText(cam, session);
  const status = session?.status ?? 'scheduled';
  const canRetry = cam.kind === 'error' && cam.reason !== 'unsupported';

  return (
    <Screen title={screenTitle} subtitle={subtitle} scroll={false}>
      {/* แถบสถานะการส่งภาพ */}
      <View style={[styles.strip, { backgroundColor: tone.bg, borderColor: tone.border }]} accessibilityLiveRegion="polite">
        <Icon name={look.icon} size={20} color={tone.fg} weight="fill" />
        <View style={styles.flex}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{text.title}</Text>
          {!!text.hint && <Text style={[typography.caption, { color: colors.textMuted }]}>{text.hint}</Text>}
        </View>
        {(cam.kind === 'loading' || cam.kind === 'opening') && <ActivityIndicator size="small" color={tone.fg} />}
      </View>
      {canRetry && (
        <View style={styles.retryRow}>
          {cam.reason === 'camera' && (
            <Button3D
              title="เปิดการตั้งค่า"
              icon="gear-six"
              size="sm"
              variant="secondary"
              onPress={() => {
                Linking.openSettings().catch(() => {});
              }}
              style={styles.flex}
            />
          )}
          <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={reload} style={styles.flex} />
        </View>
      )}

      {/* หน้าส่งภาพ (กล้อง + ปุ่มเริ่ม/หยุดส่งภาพ สลับกล้อง ปิดไมค์ อยู่ในหน้าเว็บ) */}
      <View style={[styles.webFrame, { backgroundColor: palette.black }]}>
        <WebView
          key={webKey}
          ref={webRef}
          source={{ uri: handoff?.url ?? 'about:blank' }}
          originWhitelist={['https://*']}
          onShouldStartLoadWithRequest={(req) => req.url === 'about:blank' || (!!allowedHost && hostOf(req.url) === allowedHost)}
          onMessage={onMessage}
          onLoadEnd={() => setCam((prev) => (prev.kind === 'loading' ? { kind: 'opening' } : prev))}
          onHttpError={(e) => onHttpError(e.nativeEvent.statusCode)}
          onError={() => setPhase({ kind: 'failed', message: 'เปิดหน้าส่งภาพไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่นะ' })}
          onRenderProcessGone={reload}
          onContentProcessDidTerminate={reload}
          javaScriptEnabled
          domStorageEnabled
          allowsInlineMediaPlayback
          mediaPlaybackRequiresUserAction={false}
          mediaCapturePermissionGrantType="grantIfSameHostElseDeny"
          allowsFullscreenVideo={false}
          allowFileAccess={false}
          allowFileAccessFromFileURLs={false}
          allowUniversalAccessFromFileURLs={false}
          allowsLinkPreview={false}
          setSupportMultipleWindows={false}
          javaScriptCanOpenWindowsAutomatically={false}
          mixedContentMode="never"
          cacheEnabled={false}
          thirdPartyCookiesEnabled={false}
          geolocationEnabled={false}
          scrollEnabled={false}
          bounces={false}
          overScrollMode="never"
          style={styles.web}
          containerStyle={styles.web}
        />
      </View>

      {/* สถานะไลฟ์ + เปิดให้คนดูเห็น */}
      <Card3D
        padding={spacing.md}
        radius={radii.lg}
        shadow="sm"
        style={[styles.liveCard, { marginBottom: Math.max(insets.bottom, spacing.md) }]}
      >
        <View style={styles.liveRow}>
          <LiveStatusPill status={status} />
          <Text numberOfLines={2} style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
            {status === 'live'
              ? `ไลฟ์มาแล้ว ${formatMinutes(minutesSince(session?.started_at ?? null))} · คนดูตอนนี้ ${formatCount(session?.viewer_count ?? 0)}`
              : 'คนดูยังไม่เห็นไลฟ์ — ส่งภาพให้พร้อมแล้วกด "เริ่มไลฟ์"'}
          </Text>
        </View>
        {status === 'scheduled' && (
          <Button3D
            title="เริ่มไลฟ์ (เปิดให้คนดูเห็น)"
            icon="broadcast"
            fullWidth
            loading={starting}
            loadingText="กำลังเริ่มไลฟ์…"
            disabled={starting}
            onPress={onStart}
            style={styles.startBtn}
          />
        )}
      </Card3D>
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  center: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.md,
    padding: spacing.xl,
  },
  centerText: {
    textAlign: 'center',
  },
  permCard: {
    alignItems: 'center',
    gap: spacing.md,
  },
  permIcon: {
    width: 64,
    height: 64,
    borderRadius: 22,
    alignItems: 'center',
    justifyContent: 'center',
  },
  strip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginHorizontal: spacing.screen,
    marginTop: spacing.sm,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  retryRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginHorizontal: spacing.screen,
    marginTop: spacing.sm,
  },
  webFrame: {
    flex: 1,
    marginHorizontal: spacing.screen,
    marginTop: spacing.sm,
    borderRadius: radii.lg,
    overflow: 'hidden',
  },
  web: {
    flex: 1,
    backgroundColor: palette.black,
  },
  liveCard: {
    marginHorizontal: spacing.screen,
    marginTop: spacing.sm,
  },
  liveRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  startBtn: {
    marginTop: spacing.sm,
  },
});
