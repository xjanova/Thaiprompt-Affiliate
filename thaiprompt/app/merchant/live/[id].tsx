/**
 * หน้าควบคุมไลฟ์ (ฝั่งผู้ขาย) — /merchant/live/{id} · GET /seller/live/{id}?after=
 *
 * ถามซ้ำ: กำลังไลฟ์ทุก 3 วินาที (= สัญญาณชีพของผู้ไลฟ์ด้วย) · ยังไม่เริ่มทุก 10 วินาที · จบแล้วหยุด
 *        ออกจากหน้า / แอปไปเบื้องหลัง = หยุดถาม กลับมา = ถามทันที · ถามพลาด = ข้อมูลเดิมค้างไว้ (ไม่ล้างจอ)
 *        คอมเมนต์ใหม่ต่อท้ายด้วย after = id คอมเมนต์ล่าสุด (เก็บในเครื่องไม่เกิน 200 รายการ)
 *
 * - หัว: ชื่อ · ป้ายสถานะ · วิธีส่งภาพ · คนดู/ถูกใจ · เวลานัด / เวลาที่ไลฟ์มาแล้ว / เวลาจบ
 * - ส่งภาพ: "เตรียมช่องส่งภาพ" (POST prepare) ได้ข้อมูลลับ
 *     RTMPS → ที่อยู่เซิร์ฟเวอร์ + คีย์สตรีม (คัดลอกได้ ซ่อนไว้ก่อน) + วิธีใช้ OBS/Larix
 *     WHIP  → ฝากลิงก์ไว้ใน broadcastHandoff แล้วเปิด /merchant/live/broadcast?id= (ลิงก์ไม่อยู่ใน route param)
 *     ⚠️ ข้อมูลลับอยู่ใน state ของหน้านี้เท่านั้น — ห้าม log/ห้ามเก็บลงเครื่อง · ไลฟ์จบ/กดซ่อน = ล้างทิ้ง
 * - เริ่มไลฟ์ (ถามก่อน) — โหมด RTMPS เลือกปลายทางส่งต่อที่บันทึกไว้ได้ (GET /seller/live/restream)
 * - จบไลฟ์ / ยกเลิกไลฟ์ที่ยังไม่เริ่ม (ถามก่อน)
 * - สินค้า: ราคาปกติ/ราคาไลฟ์ (มีผลอยู่ไหม) · ขายแล้ว/โควตา · จำกัดต่อคน · ปักหมุด · แก้ · เพิ่ม · นำออก (ถามก่อน)
 * - คอมเมนต์: ซ่อน · แบนผู้ใช้ (ถามก่อน)
 * - ส่งต่อไปแพลตฟอร์มอื่น: สถานะ/ข้อผิดพลาด/ค่าบริการ · เพิ่มระหว่างไลฟ์ · หยุด (ถามก่อน)
 * - จบแล้ว: รายงาน (ยอดขาย ออเดอร์ คนดู อัตราซื้อ ระยะเวลา ค่าส่งต่อ) + เหตุที่จบ · แก้อะไรไม่ได้แล้ว
 * - id ไม่ใช่ตัวเลข / 404 → EmptyState · ยังไม่ผ่านด่านผู้ขาย → SellerGateNotice · ทุกคำสั่งที่พลาด → alertLiveFailure
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, AppState, Pressable, StyleSheet, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { TourTarget } from '@/components/eve/tour/EveTour';
import {
  Button3D,
  Card3D,
  Chip,
  EmptyState,
  Icon,
  Pill,
  PriceText,
  Screen,
  SectionHeader,
  StatTile,
  resultHaptic,
  type IconName,
} from '@/components/ui';
import { ThumbImage, formatThaiDateTime } from '@/components/shop';
import { IconTile, NoticeBanner } from '@/components/merchant';
import { FormSkeleton, SellerGateNotice, isGateFailure } from '@/components/seller';
import {
  LiveProductSheet,
  LiveStatusPill,
  OUTPUT_STATUS_LABEL,
  OUTPUT_STATUS_TONE,
  SecretField,
  StoreProductPickerSheet,
  alertLiveFailure,
  billingDescription,
  clearBroadcastHandoff,
  endedReasonLabel,
  formatClock,
  formatCount,
  formatMinutes,
  formatMoney,
  ingestModeShortLabel,
  isLiveFinished,
  isOutputRunning,
  mergeComments,
  outputNote,
  platformLabel,
  putBroadcastHandoff,
  type LiveProductSheetTarget,
  type LiveProductValues,
} from '@/components/merchant/live';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { useAuthStore } from '@/stores/authStore';
import type { ApiFailure } from '@/services/api/client';
import type { LiveComment } from '@/services/api/liveApi';
import { DecoratedName } from '@/components/gifts';
import type { SellerProductListItem } from '@/services/api/sellerProductApi';
import {
  LIVE_MAX_PRODUCTS,
  SELLER_LIVE_IDLE_POLL_MS,
  SELLER_LIVE_POLL_MS,
  addSellerLiveOutput,
  banSellerLiveUser,
  endSellerLive,
  getSellerLive,
  getSellerRestream,
  hideSellerLiveComment,
  pinSellerLiveProduct,
  prepareSellerLive,
  removeSellerLiveProduct,
  saveSellerLiveProduct,
  startSellerLive,
  stopSellerLiveOutput,
  type LiveIngest,
  type LiveOutput,
  type RestreamDestination,
  type SellerLiveProduct,
  type SellerLiveSession,
  type SellerRestreamInfo,
} from '@/services/api/sellerLiveApi';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, radii, spacing, typography, type Tone } from '@/theme';

/** รอแผ่นเลือกสินค้าปิดให้สุดก่อนเปิดแผ่นตั้งราคา (iOS เปิด Modal ซ้อนระหว่างอีกอันกำลังปิดไม่ได้) */
const SHEET_SWAP_MS = 380;
/** คอมเมนต์ที่แสดงก่อนกด "ดูทั้งหมด" */
const COMMENTS_PREVIEW = 30;
/** เพิ่งโหลดไปไม่ถึงเท่านี้ → กลับมาที่หน้าไม่ต้องถามซ้ำทันที */
const REFETCH_GAP_MS = 1500;

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready' }
  | { kind: 'not_found' }
  | { kind: 'gate'; failure: ApiFailure }
  | { kind: 'error'; message: string };

const pad2 = (n: number): string => (n < 10 ? `0${n}` : String(n));

/** ms → "01:23:45" */
const formatElapsed = (ms: number): string => {
  const total = Math.max(0, Math.floor(ms / 1000));
  return `${pad2(Math.floor(total / 3600))}:${pad2(Math.floor((total % 3600) / 60))}:${pad2(total % 60)}`;
};

/** ที่อยู่เซิร์ฟเวอร์ + คีย์ ต่อกันเป็นลิงก์เดียว (Larix ใส่ช่องเดียว) */
const joinIngestUrl = (url: string, key: string): string => (url.endsWith('/') ? `${url}${key}` : `${url}/${key}`);

/** ส่งต่อไลฟ์เป็นบริการดิจิทัลที่คิดเงิน — build Play ไม่แสดง */
const restreamOn = isFeatureEnabled('LIVE_RESTREAM_ENABLED');

export default function SellerLiveControlScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const liveId = /^\d+$/.test(String(id ?? '')) && Number(id) > 0 ? Number(id) : 0;
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const [load, setLoad] = useState<LoadState>(liveId ? { kind: 'loading' } : { kind: 'not_found' });
  const [session, setSession] = useState<SellerLiveSession | null>(null);
  const [comments, setComments] = useState<LiveComment[]>([]);
  const [refreshing, setRefreshing] = useState(false);
  const [pollFailed, setPollFailed] = useState(false);
  /** ⚠️ ข้อมูลลับสำหรับส่งภาพ (RTMPS) — อยู่ใน state ของหน้านี้เท่านั้น */
  const [ingest, setIngest] = useState<LiveIngest | null>(null);
  const [revealKey, setRevealKey] = useState(false);
  /** คำสั่งที่กำลังทำอยู่ (กันกดซ้ำ + บอกปุ่มไหนหมุน) */
  const [pending, setPending] = useState<string | null>(null);
  const [restream, setRestream] = useState<SellerRestreamInfo | null>(null);
  const [restreamError, setRestreamError] = useState<string | null>(null);
  const [selectedDest, setSelectedDest] = useState<number[]>([]);
  const [pickerOpen, setPickerOpen] = useState(false);
  const [editing, setEditing] = useState<{ target: LiveProductSheetTarget; initial: LiveProductValues | null } | null>(null);
  const [showAllComments, setShowAllComments] = useState(false);
  const [banNote, setBanNote] = useState<string | null>(null);

  const mountedRef = useRef(true);
  const lastIdRef = useRef(0);
  const pollBusyRef = useRef(false);
  const lastFetchRef = useRef(0);
  const statusRef = useRef<string>('scheduled');
  const actionBusyRef = useRef(false);
  const restreamBusyRef = useRef(false);
  /** นับคำสั่งแก้ไขที่สำเร็จ — ผลถามซ้ำที่ออกไปก่อนแก้ ห้ามทับข้อมูลใหม่ */
  const mutationSeqRef = useRef(0);
  const swapTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      if (swapTimerRef.current) clearTimeout(swapTimerRef.current);
    };
  }, []);

  // เปิดดูคีย์สตรีมอยู่ → กันแคป/อัดหน้าจอ
  useSensitiveScreen('seller-live-ingest', !!ingest && revealKey);

  // ---------- รับข้อมูลจาก server ----------
  const applySession = useCallback((s: SellerLiveSession) => {
    statusRef.current = s.status;
    setSession(s);
    if (isLiveFinished(s.status)) {
      // จบแล้ว → ทิ้งข้อมูลลับ (ใช้ส่งภาพไม่ได้แล้ว)
      setIngest(null);
      setRevealKey(false);
    }
  }, []);

  const applyComments = useCallback((incoming: LiveComment[]) => {
    if (incoming.length === 0) return;
    for (const c of incoming) if (c.id > lastIdRef.current) lastIdRef.current = c.id;
    setComments((prev) => mergeComments(prev, incoming));
  }, []);

  // ---------- โหลดครั้งแรก ----------
  const loadInitial = useCallback(async () => {
    if (!liveId) {
      setLoad({ kind: 'not_found' });
      return;
    }
    setLoad({ kind: 'loading' });
    pollBusyRef.current = true;
    const res = await getSellerLive(liveId, null);
    pollBusyRef.current = false;
    lastFetchRef.current = Date.now();
    if (!mountedRef.current) return;
    if (res.success) {
      lastIdRef.current = 0;
      setComments([]);
      applySession(res.data.session);
      applyComments(res.data.comments);
      setPollFailed(false);
      setLoad({ kind: 'ready' });
    } else if (isGateFailure(res)) {
      setLoad({ kind: 'gate', failure: res });
    } else if (res.status === 404 || res.code === 'LIVE_NOT_FOUND') {
      setLoad({ kind: 'not_found' });
    } else {
      setLoad({ kind: 'error', message: res.message });
    }
  }, [liveId, applySession, applyComments]);

  useEffect(() => {
    if (isAuthenticated) loadInitial();
  }, [isAuthenticated, loadInitial]);

  // ---------- ถามซ้ำ ----------
  const poll = useCallback(
    async (mode: 'silent' | 'refresh' = 'silent') => {
      if (!liveId || pollBusyRef.current) return;
      pollBusyRef.current = true;
      if (mode === 'refresh') setRefreshing(true);
      const seq = mutationSeqRef.current;
      const res = await getSellerLive(liveId, lastIdRef.current || null);
      pollBusyRef.current = false;
      lastFetchRef.current = Date.now();
      if (!mountedRef.current) return;
      if (mode === 'refresh') setRefreshing(false);
      if (res.success) {
        setPollFailed(false);
        // มีคำสั่งแก้ไขสำเร็จระหว่างรอ → ข้อมูลรอบนี้อาจเก่ากว่าบนจอ ข้ามไป (รอบหน้าได้ของใหม่)
        if (seq === mutationSeqRef.current) applySession(res.data.session);
        applyComments(res.data.comments);
      } else if (isGateFailure(res)) {
        setLoad({ kind: 'gate', failure: res });
      } else if (res.status === 404 || res.code === 'LIVE_NOT_FOUND') {
        statusRef.current = 'cancelled';
        setLoad({ kind: 'not_found' });
      } else {
        // เน็ตสะดุด → ข้อมูลเดิมค้างไว้ บอกเบาๆ · ดึงลงเองแล้วพลาด = บอกเหตุผล
        setPollFailed(true);
        if (mode === 'refresh') Alert.alert('รีเฟรชไม่สำเร็จ', res.message);
      }
    },
    [liveId, applySession, applyComments]
  );

  // ออกจากระบบระหว่างอยู่หน้านี้ → หยุดถาม
  const isReady = load.kind === 'ready' && isAuthenticated;
  useFocusEffect(
    useCallback(() => {
      if (!isReady) return undefined;
      let timer: ReturnType<typeof setTimeout> | null = null;
      let stopped = false;
      const clear = () => {
        if (timer) clearTimeout(timer);
        timer = null;
      };
      const schedule = () => {
        clear();
        if (stopped || AppState.currentState !== 'active') return;
        const status = statusRef.current;
        if (isLiveFinished(status)) return;
        timer = setTimeout(tick, status === 'live' ? SELLER_LIVE_POLL_MS : SELLER_LIVE_IDLE_POLL_MS);
      };
      const tick = async () => {
        timer = null;
        await poll();
        schedule();
      };
      // กลับมาที่หน้านี้ (จากหน้ากล้อง/แก้รายละเอียด) → ถามทันที · เพิ่งโหลดเสร็จ → รอรอบปกติ
      if (Date.now() - lastFetchRef.current > REFETCH_GAP_MS) tick();
      else schedule();
      const sub = AppState.addEventListener('change', (next) => {
        if (next === 'active') tick();
        else clear();
      });
      return () => {
        stopped = true;
        clear();
        sub.remove();
      };
    }, [isReady, poll])
  );

  // ---------- ปลายทางส่งต่อ (เฉพาะไลฟ์โหมด RTMPS ที่ยังไม่จบ) ----------
  const needRestream =
    restreamOn && !!session && session.supports_restream && !isLiveFinished(session.status);
  const loadRestream = useCallback(async () => {
    if (restreamBusyRef.current) return;
    restreamBusyRef.current = true;
    const res = await getSellerRestream();
    restreamBusyRef.current = false;
    if (!mountedRef.current) return;
    if (res.success) {
      setRestream(res.data);
      setRestreamError(null);
      // ปลายทางที่ถูกลบ/ปิดไประหว่างไปหน้าตั้งค่า → ตัดออกจากที่เลือกไว้
      setSelectedDest((prev) => prev.filter((did) => res.data.destinations.some((d) => d.id === did && d.is_active)));
    } else {
      setRestreamError(res.message);
    }
  }, []);

  // เข้าหน้า / กลับมาจากหน้าตั้งค่าปลายทาง → โหลดใหม่
  useFocusEffect(
    useCallback(() => {
      if (needRestream) loadRestream();
    }, [needRestream, loadRestream])
  );

  // ---------- ตัวช่วยกันกดซ้ำ ----------
  const begin = (key: string): boolean => {
    if (actionBusyRef.current) return false;
    actionBusyRef.current = true;
    setPending(key);
    setBanNote(null);
    return true;
  };
  const finish = () => {
    actionBusyRef.current = false;
    if (mountedRef.current) setPending(null);
  };
  const markMutated = () => {
    mutationSeqRef.current += 1;
  };

  // ---------- เตรียมช่องส่งภาพ ----------
  const onPrepare = async () => {
    if (!liveId || !session || !begin('prepare')) return;
    const res = await prepareSellerLive(liveId);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      if (isGateFailure(res)) setLoad({ kind: 'gate', failure: res });
      else alertLiveFailure('เตรียมช่องส่งภาพไม่สำเร็จ', res, liveId);
      return;
    }
    markMutated();
    applySession(res.data.session);
    if (res.data.ingest.mode === 'whip') {
      if (!res.data.broadcast_url) {
        Alert.alert('เปิดกล้องไม่สำเร็จ', 'ระบบยังไม่พร้อมให้ส่งภาพจากกล้องมือถือ ลองใหม่อีกครั้งนะ');
        return;
      }
      // ⚠️ ลิงก์ลับ: ฝากไว้ในหน่วยความจำ หน้ากล้องหยิบไปครั้งเดียว (ไม่ใส่ใน route param)
      putBroadcastHandoff({ sessionId: liveId, url: res.data.broadcast_url, issuedAt: Date.now(), session: res.data.session });
      router.push(`/merchant/live/broadcast?id=${liveId}` as never);
      return;
    }
    if (!res.data.ingest.rtmps_url || !res.data.ingest.stream_key) {
      Alert.alert('เตรียมช่องส่งภาพไม่สำเร็จ', 'ระบบยังไม่ส่งที่อยู่และคีย์สำหรับส่งภาพมา ลองใหม่อีกครั้งนะ');
      return;
    }
    resultHaptic('success');
    setIngest(res.data.ingest);
    setRevealKey(false);
  };

  const hideIngest = () => {
    setIngest(null);
    setRevealKey(false);
  };

  // ---------- เริ่มไลฟ์ ----------
  const activeDestinations = useMemo(
    () => (restream?.billing.enabled ? restream.destinations.filter((d) => d.is_active) : []),
    [restream]
  );
  const canPickDestinations = restreamOn && !!session && session.supports_restream && session.status === 'scheduled' && activeDestinations.length > 0;

  const toggleDestination = (d: RestreamDestination) => {
    setSelectedDest((prev) => {
      if (prev.includes(d.id)) return prev.filter((x) => x !== d.id);
      const max = restream?.billing.max_targets ?? 1;
      if (prev.length >= max) {
        Alert.alert('เลือกปลายทางเกินกำหนด', `ส่งต่อได้พร้อมกันสูงสุด ${max} ปลายทาง`);
        return prev;
      }
      return [...prev, d.id];
    });
  };

  const doStart = async (destinationIds: number[]) => {
    if (!liveId || !begin('start')) return;
    const res = await startSellerLive(liveId, destinationIds);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      if (isGateFailure(res)) setLoad({ kind: 'gate', failure: res });
      else alertLiveFailure('เริ่มไลฟ์ไม่สำเร็จ', res, liveId);
      return;
    }
    markMutated();
    resultHaptic('success');
    applySession(res.data);
    setSelectedDest([]);
    // server เริ่มไลฟ์หลักก่อน ส่งต่อพลาดไม่ย้อนกลับ → บอกให้เริ่มส่งต่อใหม่เอง
    const running = res.data.outputs.filter(isOutputRunning).length;
    if (destinationIds.length > 0 && running < destinationIds.length) {
      Alert.alert(
        'ไลฟ์เริ่มแล้ว',
        'แต่ส่งต่อไปแพลตฟอร์มอื่นได้ไม่ครบทุกปลายทาง — เริ่มส่งต่อใหม่ได้ที่หัวข้อ "ส่งต่อไปแพลตฟอร์มอื่น"'
      );
    }
  };

  const onStart = () => {
    if (!session || actionBusyRef.current) return;
    const destinationIds = canPickDestinations ? selectedDest : [];
    const lines = ['ลูกค้าจะเห็นไลฟ์ทันที และผู้ติดตามร้านจะได้รับแจ้งเตือน'];
    if (!session.is_prepared) {
      lines.push('ยังไม่ได้เตรียมช่องส่งภาพ — ลูกค้าจะเห็นจอว่างจนกว่าคุณจะส่งภาพเข้ามา');
    } else if (session.ingest_mode === 'rtmps') {
      lines.push('ตรวจให้แน่ใจว่าโปรแกรม OBS/Larix เริ่มส่งภาพแล้ว');
    } else {
      lines.push('ไลฟ์จากกล้องมือถือ: ต้องเปิดหน้ากล้องและกด "เริ่มส่งภาพ" ด้วย ลูกค้าถึงจะเห็นภาพ');
    }
    if (destinationIds.length > 0 && restream) {
      lines.push(`ส่งต่อไป ${destinationIds.length} ปลายทาง · ${billingDescription(restream.billing)}`);
    }
    Alert.alert('เริ่มไลฟ์เลยไหม?', lines.join('\n\n'), [
      { text: 'ยังก่อน', style: 'cancel' },
      { text: 'เริ่มไลฟ์', onPress: () => void doStart(destinationIds) },
    ]);
  };

  // ---------- จบไลฟ์ / ยกเลิก ----------
  const doEnd = async () => {
    if (!liveId || !begin('end')) return;
    const res = await endSellerLive(liveId);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      if (isGateFailure(res)) setLoad({ kind: 'gate', failure: res });
      else alertLiveFailure('จบไลฟ์ไม่สำเร็จ', res, liveId);
      return;
    }
    markMutated();
    resultHaptic('success');
    clearBroadcastHandoff();
    applySession(res.data);
  };

  const onEnd = () => {
    if (!session || actionBusyRef.current) return;
    const live = session.status === 'live';
    Alert.alert(
      live ? 'จบไลฟ์เลยไหม?' : 'ยกเลิกไลฟ์นี้?',
      live
        ? 'คนดูจะหลุดออกจากไลฟ์ทันที ราคาไลฟ์สิ้นสุด และการส่งต่อทุกปลายทางจะหยุด — จบแล้วเปิดต่อไม่ได้'
        : 'ไลฟ์นี้ยังไม่ได้เริ่ม กดยืนยันแล้วไลฟ์จะถูก "ยกเลิก" ถาวร เปิดกลับไม่ได้ ต้องสร้างไลฟ์ใหม่',
      [
        { text: live ? 'ไลฟ์ต่อ' : 'ไม่ยกเลิก', style: 'cancel' },
        { text: live ? 'จบไลฟ์' : 'ยกเลิกไลฟ์', style: 'destructive', onPress: () => void doEnd() },
      ]
    );
  };

  // ---------- สินค้า ----------
  const onTogglePin = async (p: SellerLiveProduct) => {
    if (!liveId || !session) return;
    const next = session.pinned_product_id === p.id ? null : p.id;
    if (!begin(`pin:${p.id}`)) return;
    const res = await pinSellerLiveProduct(liveId, next);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      alertLiveFailure(next ? 'ปักหมุดไม่สำเร็จ' : 'เลิกปักหมุดไม่สำเร็จ', res, liveId);
      return;
    }
    markMutated();
    resultHaptic('success');
    const pinned = res.data.pinned_product_id;
    setSession((prev) =>
      prev ? { ...prev, pinned_product_id: pinned, products: prev.products.map((x) => ({ ...x, is_pinned: x.id === pinned })) } : prev
    );
  };

  const doRemove = async (p: SellerLiveProduct) => {
    if (!liveId || !begin(`remove:${p.id}`)) return;
    const res = await removeSellerLiveProduct(liveId, p.id);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      alertLiveFailure('นำสินค้าออกไม่สำเร็จ', res, liveId);
      return;
    }
    markMutated();
    resultHaptic('success');
    setSession((prev) =>
      prev
        ? {
            ...prev,
            products: res.data,
            pinned_product_id: res.data.find((x) => x.is_pinned)?.id ?? (prev.pinned_product_id === p.id ? null : prev.pinned_product_id),
          }
        : prev
    );
  };

  const onRemove = (p: SellerLiveProduct) => {
    if (actionBusyRef.current) return;
    Alert.alert(
      'นำสินค้าออกจากไลฟ์?',
      session?.status === 'live'
        ? `นำ "${p.name}" ออกจากไลฟ์ — ลูกค้าจะไม่เห็นสินค้านี้ในไลฟ์และซื้อราคาไลฟ์ไม่ได้แล้ว`
        : `นำ "${p.name}" ออกจากไลฟ์นี้ใช่ไหม?`,
      [
        { text: 'ไม่นำออก', style: 'cancel' },
        { text: 'นำออก', style: 'destructive', onPress: () => void doRemove(p) },
      ]
    );
  };

  const onEditProduct = (p: SellerLiveProduct) => {
    setEditing({
      target: { id: p.id, name: p.name, image: p.image, price: p.price, sold_qty: p.sold_qty },
      initial: { live_price: p.live_price, quota: p.quota, per_buyer_limit: p.per_buyer_limit },
    });
  };

  const onPick = (p: SellerProductListItem) => {
    setPickerOpen(false);
    const target: LiveProductSheetTarget = { id: p.id, name: p.name, image: p.main_image, price: p.price, sold_qty: 0 };
    if (swapTimerRef.current) clearTimeout(swapTimerRef.current);
    swapTimerRef.current = setTimeout(() => {
      swapTimerRef.current = null;
      if (mountedRef.current) setEditing({ target, initial: null });
    }, SHEET_SWAP_MS);
  };

  /** บันทึกจากแผ่นตั้งราคา — คืนข้อความผิดพลาดให้แผ่นแสดง (แผ่นเปิดค้างให้แก้ต่อ) หรือ null = สำเร็จ */
  const saveProduct = async (values: LiveProductValues): Promise<string | null> => {
    if (!editing || !liveId) return null;
    const res = await saveSellerLiveProduct(liveId, { product_id: editing.target.id, ...values });
    if (!mountedRef.current) return null;
    if (!res.success) {
      resultHaptic('error');
      if (isGateFailure(res)) {
        setEditing(null);
        setLoad({ kind: 'gate', failure: res });
        return null;
      }
      return res.message;
    }
    markMutated();
    resultHaptic('success');
    setSession((prev) => (prev ? { ...prev, products: res.data } : prev));
    setEditing(null);
    return null;
  };

  // ---------- คอมเมนต์ ----------
  const onHide = async (c: LiveComment) => {
    if (!liveId || !begin(`hide:${c.id}`)) return;
    const res = await hideSellerLiveComment(liveId, c.id);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      alertLiveFailure('ซ่อนคอมเมนต์ไม่สำเร็จ', res, liveId);
      return;
    }
    resultHaptic('success');
    setComments((prev) => prev.filter((x) => x.id !== c.id));
  };

  const doBan = async (c: LiveComment, userId: number) => {
    if (!liveId || !begin(`ban:${c.id}`)) return;
    const res = await banSellerLiveUser(liveId, userId);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      alertLiveFailure('แบนผู้ใช้ไม่สำเร็จ', res, liveId);
      return;
    }
    resultHaptic('success');
    // server ซ่อนคอมเมนต์ของคนนี้ในไลฟ์นี้ให้แล้ว → เอาออกจากจอด้วย
    setComments((prev) => prev.filter((x) => x.user_id !== userId));
    setBanNote(`แบน ${c.name} แล้ว — คอมเมนต์ในไลฟ์ของร้านไม่ได้อีก และคอมเมนต์เดิมในไลฟ์นี้ถูกซ่อนแล้ว`);
  };

  const onBan = (c: LiveComment) => {
    const userId = c.user_id;
    if (!userId || c.is_seller || actionBusyRef.current) return;
    Alert.alert(
      'แบนผู้ใช้นี้?',
      `${c.name} จะคอมเมนต์ในทุกไลฟ์ของร้านไม่ได้ และคอมเมนต์ของเขาในไลฟ์นี้จะถูกซ่อนทั้งหมด`,
      [
        { text: 'ไม่แบน', style: 'cancel' },
        { text: 'แบนผู้ใช้', style: 'destructive', onPress: () => void doBan(c, userId) },
      ]
    );
  };

  // ---------- ส่งต่อระหว่างไลฟ์ ----------
  const upsertOutput = (o: LiveOutput) => {
    setSession((prev) => {
      if (!prev) return prev;
      const exists = prev.outputs.some((x) => x.id === o.id);
      return { ...prev, outputs: exists ? prev.outputs.map((x) => (x.id === o.id ? o : x)) : [...prev.outputs, o] };
    });
  };

  const doAddOutput = async (d: RestreamDestination) => {
    if (!liveId || !begin(`output:add:${d.id}`)) return;
    const res = await addSellerLiveOutput(liveId, d.id);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      alertLiveFailure('เริ่มส่งต่อไม่สำเร็จ', res, liveId);
      return;
    }
    markMutated();
    resultHaptic('success');
    upsertOutput(res.data);
  };

  const onAddOutput = (d: RestreamDestination) => {
    if (actionBusyRef.current) return;
    Alert.alert(
      `ส่งต่อไป ${d.label}?`,
      restream ? `${platformLabel(d.platform)}\n\n${billingDescription(restream.billing)}` : platformLabel(d.platform),
      [
        { text: 'ยังก่อน', style: 'cancel' },
        { text: 'เริ่มส่งต่อ', onPress: () => void doAddOutput(d) },
      ]
    );
  };

  const doStopOutput = async (o: LiveOutput) => {
    if (!liveId || !begin(`output:stop:${o.id}`)) return;
    const res = await stopSellerLiveOutput(liveId, o.id);
    finish();
    if (!mountedRef.current) return;
    if (!res.success) {
      resultHaptic('error');
      alertLiveFailure('หยุดส่งต่อไม่สำเร็จ', res, liveId);
      return;
    }
    markMutated();
    resultHaptic('success');
    upsertOutput(res.data);
  };

  const onStopOutput = (o: LiveOutput) => {
    if (actionBusyRef.current) return;
    Alert.alert(
      `หยุดส่งต่อไป ${o.label}?`,
      `คนดูทาง ${platformLabel(o.platform)} จะไม่เห็นไลฟ์ต่อ (ไลฟ์ในแอปยังอยู่) — หยุดแล้วเริ่มส่งต่อใหม่ได้ระหว่างไลฟ์`,
      [
        { text: 'ส่งต่อไว้', style: 'cancel' },
        { text: 'หยุดส่งต่อ', style: 'destructive', onPress: () => void doStopOutput(o) },
      ]
    );
  };

  // =====================================================
  // หน้าจอ
  // =====================================================

  const screenTitle = 'ควบคุมไลฟ์';

  if (!isAuthenticated) {
    return (
      <Screen title={screenTitle} scroll={false}>
        <EmptyState
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบด้วยบัญชีร้านค้าเพื่อจัดการไลฟ์สด"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  if (load.kind === 'loading') {
    return (
      <Screen title={screenTitle} subtitle="ไลฟ์สดขายของ">
        <FormSkeleton sections={3} />
      </Screen>
    );
  }

  if (load.kind === 'gate') {
    return (
      <Screen title={screenTitle} subtitle="ไลฟ์สดขายของ">
        <SellerGateNotice failure={load.failure} />
      </Screen>
    );
  }

  if (load.kind === 'not_found' || !session) {
    const isError = load.kind === 'error';
    return (
      <Screen title={screenTitle} scroll={false}>
        <EmptyState
          variant={isError ? 'error' : 'empty'}
          icon={isError ? undefined : 'broadcast'}
          title={isError ? undefined : 'ไม่พบไลฟ์นี้'}
          message={isError ? load.message : 'ไลฟ์อาจถูกลบไปแล้ว หรือไม่ใช่ไลฟ์ของร้านคุณ'}
          actionLabel={isError ? 'ลองใหม่' : 'ไปหน้ารายการไลฟ์'}
          onAction={isError ? loadInitial : () => router.replace('/merchant/live' as never)}
          secondaryActionLabel={isError ? 'กลับ' : undefined}
          onSecondaryAction={isError ? () => (router.canGoBack() ? router.back() : router.replace('/merchant/live' as never)) : undefined}
        />
      </Screen>
    );
  }

  const status = session.status;
  const finished = isLiveFinished(status);
  const isLive = status === 'live';
  const locked = pending !== null;
  const products = session.products;
  const productIds = products.map((p) => p.id);
  const endedNote = !finished
    ? null
    : status === 'cancelled' && session.ended_reason === 'host'
      ? 'ร้านยกเลิกไลฟ์นี้ก่อนเริ่มออกอากาศ'
      : endedReasonLabel(session.ended_reason);
  const runningOutputs = session.outputs.filter(isOutputRunning);
  const maxTargets = restream?.billing.max_targets ?? 1;
  const addableDestinations = activeDestinations.filter(
    (d) => !runningOutputs.some((o) => o.destination_id === d.id)
  );
  const showOutputs =
    session.outputs.length > 0 || (restreamOn && isLive && session.supports_restream && !!restream?.billing.enabled);
  const shownComments = [...comments].reverse();
  const visibleComments = showAllComments ? shownComments : shownComments.slice(0, COMMENTS_PREVIEW);

  // บรรทัดเวลา
  const timeLine = isLive
    ? `เริ่มไลฟ์ ${formatClock(session.started_at)} น.`
    : status === 'scheduled'
      ? session.scheduled_at
        ? `นัดไลฟ์ ${formatThaiDateTime(session.scheduled_at)}`
        : 'ยังไม่ได้ตั้งเวลา — เริ่มได้ทุกเมื่อ'
      : session.ended_at
        ? `${status === 'cancelled' ? 'ยกเลิกเมื่อ' : 'จบเมื่อ'} ${formatThaiDateTime(session.ended_at)}`
        : '';

  // ---------- ส่วนย่อยที่ใช้ซ้ำตามสถานะ ----------
  const reportSection = (
    <TourTarget id="shop.live-ctl-app.report">
      <SectionHeader
        title={finished ? 'รายงานไลฟ์' : 'ยอดระหว่างไลฟ์'}
        subtitle={finished ? undefined : 'อัปเดตเองระหว่างไลฟ์'}
        icon="chart-bar"
        style={styles.section}
      />
      <ReportGrid session={session} />
    </TourTarget>
  );

  const outputsSection = showOutputs ? (
    <TourTarget id="shop.live-ctl-app.outputs">
      <SectionHeader
        title="ส่งต่อไปแพลตฟอร์มอื่น"
        icon="share-network"
        actionLabel={!finished ? 'จัดการปลายทาง' : undefined}
        onAction={!finished ? () => router.push('/merchant/live/restream' as never) : undefined}
        style={styles.section}
      />
      <Card3D padding={spacing.md} radius={radii.lg}>
        {session.outputs.length === 0 ? (
          <Text style={[typography.caption, { color: colors.textMuted }]}>ยังไม่ได้ส่งต่อไปที่ไหน</Text>
        ) : (
          session.outputs.map((o, i) => (
            <OutputRow
              key={o.id}
              output={o}
              first={i === 0}
              canStop={isLive && isOutputRunning(o)}
              busy={pending === `output:stop:${o.id}`}
              locked={locked}
              onStop={() => onStopOutput(o)}
            />
          ))
        )}
        {restreamOn && isLive && session.supports_restream && !!restream?.billing.enabled && (
          <View style={[styles.addOutputs, { borderTopColor: colors.divider }]}>
            {runningOutputs.length >= maxTargets ? (
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                ส่งต่อครบ {maxTargets} ปลายทางแล้ว (หยุดปลายทางเดิมก่อนถึงจะเพิ่มได้)
              </Text>
            ) : addableDestinations.length === 0 ? (
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                ไม่มีปลายทางอื่นที่เปิดใช้งานอยู่ — เพิ่มได้ที่ &quot;จัดการปลายทาง&quot;
              </Text>
            ) : (
              <>
                <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
                  เพิ่มปลายทางระหว่างไลฟ์ · {billingDescription(restream.billing)}
                </Text>
                {addableDestinations.map((d) => (
                  <View key={d.id} style={styles.destRow}>
                    <View style={styles.flex}>
                      <Text numberOfLines={1} style={[typography.bodySm, styles.bold, { color: colors.textStrong }]}>
                        {d.label}
                      </Text>
                      <Text style={[typography.micro, { color: colors.textMuted }]}>{platformLabel(d.platform)}</Text>
                    </View>
                    <Button3D
                      title="เริ่มส่งต่อ"
                      icon="share-network"
                      size="sm"
                      variant="secondary"
                      loading={pending === `output:add:${d.id}`}
                      disabled={locked}
                      onPress={() => onAddOutput(d)}
                    />
                  </View>
                ))}
              </>
            )}
          </View>
        )}
      </Card3D>
    </TourTarget>
  ) : null;

  const productsSection = (
    <TourTarget id="shop.live-ctl-app.products">
      <SectionHeader
        title={`สินค้าในไลฟ์ (${products.length}/${LIVE_MAX_PRODUCTS})`}
        subtitle={finished ? undefined : 'ราคาไลฟ์ใช้ได้เฉพาะตอนกำลังไลฟ์ และต้องถูกกว่าราคาปกติ'}
        icon="shopping-bag"
        style={styles.section}
      />
      <Card3D padding={spacing.md} radius={radii.lg}>
        {products.length === 0 ? (
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            {finished ? 'ไลฟ์นี้ไม่มีสินค้า' : 'ยังไม่มีสินค้าในไลฟ์ — เพิ่มสินค้าที่จะขาย ลูกค้ากดใส่ตะกร้าได้จากหน้าไลฟ์ทันที'}
          </Text>
        ) : (
          products.map((p, i) => (
            <ProductRow
              key={p.id}
              product={p}
              first={i === 0}
              status={status}
              pinned={session.pinned_product_id === p.id || p.is_pinned}
              editable={!finished}
              locked={locked}
              pending={pending}
              onPin={() => onTogglePin(p)}
              onEdit={() => onEditProduct(p)}
              onRemove={() => onRemove(p)}
            />
          ))
        )}
        {!finished &&
          (products.length < LIVE_MAX_PRODUCTS ? (
            <Button3D
              title="เพิ่มสินค้าในไลฟ์"
              icon="plus"
              variant="secondary"
              fullWidth
              disabled={locked}
              onPress={() => setPickerOpen(true)}
              style={styles.gapMd}
            />
          ) : (
            <Text style={[typography.caption, styles.gapMd, { color: colors.textMuted }]}>
              ใส่สินค้าครบ {LIVE_MAX_PRODUCTS} รายการแล้ว
            </Text>
          ))}
      </Card3D>
    </TourTarget>
  );

  const commentsSection = (
    <TourTarget id="shop.live-ctl-app.comments">
      <SectionHeader
        title="คอมเมนต์"
        subtitle={comments.length > 0 ? `ล่าสุดอยู่บนสุด · เก็บไว้ ${formatCount(comments.length)} รายการ` : undefined}
        icon="chat-circle-dots"
        style={styles.section}
      />
      {!session.comments_enabled && !finished && (
        <NoticeBanner tone="info" text='ปิดคอมเมนต์อยู่ — เปิดได้ที่ "แก้รายละเอียด"' style={styles.banner} />
      )}
      {!!banNote && <NoticeBanner tone="success" text={banNote} style={styles.banner} />}
      <Card3D padding={spacing.md} radius={radii.lg}>
        {visibleComments.length === 0 ? (
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            {isLive ? 'ยังไม่มีคอมเมนต์ — คอมเมนต์ใหม่จะขึ้นที่นี่เอง' : 'ยังไม่มีคอมเมนต์'}
          </Text>
        ) : (
          visibleComments.map((c, i) => (
            <CommentRow
              key={c.id}
              comment={c}
              first={i === 0}
              locked={locked}
              hiding={pending === `hide:${c.id}`}
              banning={pending === `ban:${c.id}`}
              onHide={() => onHide(c)}
              onBan={() => onBan(c)}
            />
          ))
        )}
        {shownComments.length > COMMENTS_PREVIEW && (
          <Button3D
            title={showAllComments ? 'แสดงน้อยลง' : `ดูทั้งหมด (${formatCount(shownComments.length)})`}
            icon={showAllComments ? 'caret-up' : 'caret-down'}
            size="sm"
            variant="ghost"
            onPress={() => setShowAllComments((v) => !v)}
            style={styles.gapSm}
          />
        )}
      </Card3D>
    </TourTarget>
  );

  return (
    <Screen title={screenTitle} subtitle={session.title || 'ไลฟ์สด'} refreshing={refreshing} onRefresh={() => poll('refresh')}>
      {/* หัว: ชื่อ สถานะ ตัวเลข เวลา */}
      <TourTarget id="shop.live-ctl-app.head">
      <Card3D padding={spacing.lg} radius={radii.xl} gradientBorder={isLive} style={styles.block}>
        <View style={styles.rowTop}>
          <ThumbImage uri={session.cover_image} size={64} radius={16} />
          <View style={styles.flex}>
            <Text numberOfLines={3} style={[typography.h3, { color: colors.textStrong }]}>
              {session.title || 'ไลฟ์สด'}
            </Text>
            <View style={styles.pillRow}>
              <LiveStatusPill status={status} />
              <Pill
                label={ingestModeShortLabel(session.ingest_mode)}
                tone="neutral"
                icon={session.ingest_mode === 'whip' ? 'device-mobile' : 'broadcast'}
              />
            </View>
          </View>
        </View>
        <View style={styles.statsRow}>
          {isLive && <HeadStat icon="eye" text={`คนดูตอนนี้ ${formatCount(session.viewer_count)}`} />}
          <HeadStat icon="heart" text={`ถูกใจ ${formatCount(session.likes_count)}`} />
          {!session.comments_enabled && <HeadStat icon="chat-circle-dots" text="ปิดคอมเมนต์" />}
        </View>
        {!!timeLine && <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>{timeLine}</Text>}
        {isLive && <ElapsedClock startedAt={session.started_at} />}
        <TourTarget id="shop.live-ctl-app.head-actions">
        <View style={styles.headActions}>
          {!finished && (
            <Button3D
              title="แก้รายละเอียด"
              icon="pencil-simple"
              size="sm"
              variant="secondary"
              disabled={locked}
              onPress={() => router.push(`/merchant/live/form?id=${liveId}` as never)}
            />
          )}
          <Button3D
            title="ดูหน้าลูกค้า"
            icon="eye"
            size="sm"
            variant="ghost"
            onPress={() => router.push(`/live/${liveId}` as never)}
          />
        </View>
        </TourTarget>
      </Card3D>
      </TourTarget>

      {pollFailed && !finished && (
        <NoticeBanner tone="warning" text="การเชื่อมต่อสะดุด — ตัวเลขบนจออาจยังไม่อัปเดต กำลังลองใหม่…" style={styles.banner} />
      )}

      {finished ? (
        <>
          {!!endedNote && <NoticeBanner tone="info" text={endedNote} style={styles.banner} />}
          {reportSection}
          {outputsSection}
          {productsSection}
          {commentsSection}
        </>
      ) : (
        <>
          {/* 1. ส่งภาพ */}
          <TourTarget id="shop.live-ctl-app.ingest">
          <SectionHeader title="ส่งภาพเข้าไลฟ์" icon={session.ingest_mode === 'whip' ? 'camera' : 'broadcast'} style={styles.section} />
          <Card3D padding={spacing.lg} radius={radii.lg} style={styles.block}>
            {session.ingest_mode === 'whip' ? (
              <>
                <View style={styles.rowTop}>
                  <IconTile icon="device-mobile" tone="info" />
                  <View style={styles.flex}>
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ไลฟ์จากกล้องมือถือ</Text>
                    <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
                      กด &quot;เตรียมกล้อง&quot; แล้วกด &quot;เริ่มส่งภาพ&quot; ในหน้ากล้อง — ต้องเปิดหน้ากล้องค้างไว้ตลอดไลฟ์
                      (สลับแอปหรือล็อกจอ ภาพจะหยุด) · ไลฟ์แบบนี้ไม่มีวิดีโอย้อนหลัง
                    </Text>
                  </View>
                </View>
                <Button3D
                  title="เตรียมกล้อง"
                  icon="camera"
                  size="lg"
                  fullWidth
                  loading={pending === 'prepare'}
                  loadingText="กำลังเตรียมช่องส่งภาพ…"
                  disabled={locked}
                  onPress={onPrepare}
                  style={styles.gapMd}
                />
              </>
            ) : ingest && ingest.rtmps_url && ingest.stream_key ? (
              <>
                <SecretField label="ที่อยู่เซิร์ฟเวอร์ (Server)" value={ingest.rtmps_url} />
                <SecretField
                  label="คีย์สตรีม (Stream key)"
                  value={ingest.stream_key}
                  secret
                  revealed={revealKey}
                  onToggleReveal={() => setRevealKey((v) => !v)}
                  hint="ห้ามส่งคีย์นี้ให้ใคร — ใครมีคีย์ส่งภาพเข้าไลฟ์ของร้านคุณได้"
                  style={styles.gapMd}
                />
                <SecretField
                  label="ลิงก์เต็มสำหรับ Larix"
                  value={joinIngestUrl(ingest.rtmps_url, ingest.stream_key)}
                  secret
                  revealed={revealKey}
                  onToggleReveal={() => setRevealKey((v) => !v)}
                  hint="ที่อยู่เซิร์ฟเวอร์ต่อด้วยคีย์สตรีม — วางช่อง URL ช่องเดียวในแอป Larix"
                  style={styles.gapMd}
                />
                <View style={[styles.howTo, { backgroundColor: colors.inset, borderColor: colors.border }]}>
                  <HowToLine
                    n={1}
                    text='OBS (คอมพิวเตอร์): ตั้งค่า › สตรีม › บริการ เลือก "กำหนดเอง (Custom)" › วางที่อยู่เซิร์ฟเวอร์ในช่อง Server และคีย์สตรีมในช่อง Stream Key › กด "เริ่มสตรีม"'
                  />
                  <HowToLine
                    n={2}
                    text='Larix Broadcaster (มือถือ): ตั้งค่า › Connections › เพิ่มการเชื่อมต่อ › วาง "ลิงก์เต็มสำหรับ Larix" ในช่อง URL › กลับมากดปุ่มบันทึกสีแดง'
                  />
                  <HowToLine n={3} text='เมื่อโปรแกรมเริ่มส่งภาพแล้ว กลับมาที่แอปแล้วกด "เริ่มไลฟ์" ด้านล่าง เพื่อเปิดให้ลูกค้าเห็น' />
                </View>
                <Button3D
                  title="ซ่อนข้อมูลส่งภาพ"
                  icon="eye-slash"
                  size="sm"
                  variant="ghost"
                  onPress={hideIngest}
                  style={styles.gapSm}
                />
              </>
            ) : (
              <>
                <View style={styles.rowTop}>
                  <IconTile icon="broadcast" tone="info" />
                  <View style={styles.flex}>
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ไลฟ์ผ่านโปรแกรม OBS / Larix (RTMPS)</Text>
                    <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
                      กด &quot;เตรียมช่องส่งภาพ&quot; เพื่อรับที่อยู่เซิร์ฟเวอร์และคีย์สตรีม แล้ววางในโปรแกรมไลฟ์บนคอมหรือแอป Larix
                      Broadcaster · ไลฟ์แบบนี้มีวิดีโอย้อนหลัง และส่งต่อ Facebook/YouTube ได้
                    </Text>
                  </View>
                </View>
                <Button3D
                  title={session.is_prepared ? 'แสดงที่อยู่และคีย์สตรีม' : 'เตรียมช่องส่งภาพ'}
                  icon="key"
                  size="lg"
                  fullWidth
                  loading={pending === 'prepare'}
                  loadingText="กำลังเตรียมช่องส่งภาพ…"
                  disabled={locked}
                  onPress={onPrepare}
                  style={styles.gapMd}
                />
              </>
            )}
          </Card3D>
          </TourTarget>

          {/* 2. เริ่ม / จบ */}
          <TourTarget id="shop.live-ctl-app.start">
          <SectionHeader
            title={isLive ? 'กำลังออกอากาศ' : 'เริ่มออกอากาศ'}
            icon={isLive ? 'broadcast' : 'play'}
            style={styles.section}
          />
          <Card3D padding={spacing.lg} radius={radii.lg} style={styles.block}>
            {status === 'scheduled' && (
              <>
                {restreamOn && session.supports_restream && (
                  <RestreamPicker
                    info={restream}
                    error={restreamError}
                    destinations={activeDestinations}
                    selected={selectedDest}
                    onToggle={toggleDestination}
                    onRetry={loadRestream}
                  />
                )}
                <Button3D
                  title="เริ่มไลฟ์"
                  icon="broadcast"
                  size="lg"
                  fullWidth
                  loading={pending === 'start'}
                  loadingText="กำลังเริ่มไลฟ์…"
                  disabled={locked}
                  onPress={onStart}
                />
                <Text style={[typography.caption, styles.centerText, styles.gapSm, { color: colors.textFaint }]}>
                  กดแล้วลูกค้าเห็นไลฟ์ทันที และผู้ติดตามร้านได้รับแจ้งเตือน
                </Text>
              </>
            )}
            {isLive && (
              <Text style={[typography.bodySm, { color: colors.textMuted }]}>
                ลูกค้าเห็นไลฟ์อยู่ตอนนี้ · ราคาไลฟ์มีผลกับตะกร้าจนกว่าจะจบไลฟ์
              </Text>
            )}
            <Button3D
              title={isLive ? 'จบไลฟ์' : 'ยกเลิกไลฟ์'}
              icon={isLive ? 'power' : 'x-circle'}
              variant={isLive ? 'danger' : 'ghost'}
              fullWidth
              loading={pending === 'end'}
              loadingText={isLive ? 'กำลังจบไลฟ์…' : 'กำลังยกเลิก…'}
              disabled={locked}
              onPress={onEnd}
              style={styles.gapMd}
            />
          </Card3D>
          </TourTarget>

          {productsSection}
          {commentsSection}
          {outputsSection}
          {isLive && reportSection}
        </>
      )}

      <StoreProductPickerSheet
        visible={pickerOpen}
        excludeIds={productIds}
        onPick={onPick}
        onClose={() => setPickerOpen(false)}
      />
      <LiveProductSheet
        visible={!!editing}
        product={editing?.target ?? null}
        initial={editing?.initial ?? null}
        title={editing && productIds.includes(editing.target.id) ? 'แก้ราคาไลฟ์' : 'ตั้งราคาไลฟ์'}
        submitLabel={editing && productIds.includes(editing.target.id) ? 'บันทึก' : 'ใส่ในไลฟ์'}
        onSubmit={saveProduct}
        onClose={() => setEditing(null)}
      />
    </Screen>
  );
}

// =====================================================
// ชิ้นส่วนย่อย
// =====================================================

/** เวลาที่ไลฟ์มาแล้ว (นับทุกวินาที เฉพาะตอนหน้านี้อยู่ด้านหน้า — ไม่ให้ทั้งหน้าวาดใหม่ทุกวินาที) */
const ElapsedClock: React.FC<{ startedAt: string | null }> = ({ startedAt }) => {
  const { colors } = useTheme();
  const [now, setNow] = useState(() => Date.now());
  useFocusEffect(
    useCallback(() => {
      setNow(Date.now());
      const timer = setInterval(() => setNow(Date.now()), 1000);
      return () => clearInterval(timer);
    }, [])
  );
  const start = startedAt ? new Date(startedAt).getTime() : NaN;
  if (!Number.isFinite(start)) return null;
  return (
    <View style={styles.clockRow}>
      <Icon name="timer" size={16} color={colors.danger} />
      <Text style={[typography.bodyStrong, styles.tabular, { color: colors.danger }]}>
        ไลฟ์มาแล้ว {formatElapsed(now - start)}
      </Text>
    </View>
  );
};

const HeadStat: React.FC<{ icon: IconName; text: string }> = ({ icon, text }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.headStat}>
      <Icon name={icon} size={14} color={colors.textFaint} />
      <Text style={[typography.caption, { color: colors.textMuted }]}>{text}</Text>
    </View>
  );
};

const HowToLine: React.FC<{ n: number; text: string }> = ({ n, text }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.howToLine}>
      <Text style={[typography.caption, styles.bold, { color: colors.goldDeep }]}>{n}.</Text>
      <Text style={[typography.caption, styles.flex, { color: colors.text }]}>{text}</Text>
    </View>
  );
};

/** เลือกปลายทางส่งต่อก่อนเริ่มไลฟ์ (โหมด RTMPS) */
const RestreamPicker: React.FC<{
  info: SellerRestreamInfo | null;
  error: string | null;
  destinations: RestreamDestination[];
  selected: number[];
  onToggle: (d: RestreamDestination) => void;
  onRetry: () => void;
}> = ({ info, error, destinations, selected, onToggle, onRetry }) => {
  const { colors } = useTheme();

  if (!info) {
    return error ? (
      <View style={styles.restreamBox}>
        <Text style={[typography.caption, { color: colors.textMuted }]}>โหลดปลายทางส่งต่อไม่สำเร็จ: {error}</Text>
        <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="ghost" onPress={onRetry} />
      </View>
    ) : null;
  }
  // แอดมินยังไม่เปิดบริการส่งต่อ → ไม่ต้องแสดงอะไร
  if (!info.billing.enabled) return null;

  const needPass = info.billing.mode === 'pass' && !info.billing.has_pass;

  return (
    <View style={styles.restreamBox}>
      <View style={styles.rowCenter}>
        <Icon name="share-network" size={18} color={colors.goldDeep} />
        <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>ส่งต่อไป Facebook / YouTube / TikTok</Text>
      </View>
      {destinations.length === 0 ? (
        <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
          ยังไม่มีปลายทางที่เปิดใช้งาน — ตั้งค่าปลายทางก่อน แล้วกลับมาเลือกที่นี่
        </Text>
      ) : (
        <>
          <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>
            เลือกได้สูงสุด {info.billing.max_targets} ปลายทาง (ไม่เลือก = ไลฟ์ในแอปอย่างเดียว) · {billingDescription(info.billing)}
            {info.billing.mode === 'per_minute' ? ` · ในกระเป๋ามี ${formatMoney(info.billing.wallet_balance)}` : ''}
          </Text>
          <View style={styles.chipRow}>
            {destinations.map((d) => (
              <Chip
                key={d.id}
                label={d.label}
                icon={selected.includes(d.id) ? 'check' : 'share-network'}
                selected={selected.includes(d.id)}
                onPress={() => onToggle(d)}
                accessibilityLabel={`${selected.includes(d.id) ? 'ยกเลิกเลือก' : 'เลือก'} ส่งต่อไป ${d.label} ${platformLabel(d.platform)}`}
              />
            ))}
          </View>
          {needPass && selected.length > 0 && (
            <Text style={[typography.caption, styles.gapXs, { color: colors.warning }]}>
              ต้องซื้อแพ็กส่งต่อก่อน ถึงจะส่งต่อได้
            </Text>
          )}
        </>
      )}
      <Button3D
        title="จัดการปลายทาง"
        icon="gear-six"
        size="sm"
        variant="ghost"
        onPress={() => router.push('/merchant/live/restream' as never)}
        style={styles.gapXs}
      />
    </View>
  );
};

interface ProductRowProps {
  product: SellerLiveProduct;
  first: boolean;
  status: string;
  pinned: boolean;
  editable: boolean;
  locked: boolean;
  pending: string | null;
  onPin: () => void;
  onEdit: () => void;
  onRemove: () => void;
}

const ProductRow: React.FC<ProductRowProps> = ({ product: p, first, status, pinned, editable, locked, pending, onPin, onEdit, onRemove }) => {
  const { colors } = useTheme();
  const quotaOut = p.quota !== null && p.quota_remaining !== null && p.quota_remaining <= 0;

  // ราคาไลฟ์มีผลกับลูกค้าตอนนี้หรือไม่
  let priceTag: { label: string; tone: Tone } | null = null;
  if (p.live_price !== null) {
    if (p.live_price_active) priceTag = { label: 'ราคาไลฟ์ใช้อยู่', tone: 'success' };
    else if (status === 'scheduled') priceTag = { label: 'ใช้เมื่อเริ่มไลฟ์', tone: 'info' };
    else if (quotaOut) priceTag = { label: 'ราคาไลฟ์ครบจำนวนแล้ว', tone: 'warning' };
    else priceTag = { label: 'ราคาไลฟ์ไม่มีผลตอนนี้', tone: 'neutral' };
  }

  const meta = [
    p.quota !== null
      ? `ขายราคาไลฟ์แล้ว ${formatCount(p.sold_qty)}/${formatCount(p.quota)} ชิ้น`
      : `ขายราคาไลฟ์แล้ว ${formatCount(p.sold_qty)} ชิ้น (ไม่จำกัดจำนวน)`,
    p.per_buyer_limit !== null ? `จำกัด ${p.per_buyer_limit} ชิ้น/คน` : null,
    p.stock !== null ? `สต๊อก ${formatCount(p.stock)}` : null,
  ]
    .filter(Boolean)
    .join(' · ');

  return (
    <View style={[styles.productRow, !first && { borderTopColor: colors.divider, borderTopWidth: 1 }]}>
      <View style={styles.rowTop}>
        <ThumbImage uri={p.image} size={56} radius={14} />
        <View style={styles.flex}>
          <Text numberOfLines={2} style={[typography.bodySm, styles.bold, { color: colors.textStrong }]}>
            {p.name}
          </Text>
          {p.live_price !== null ? (
            <View style={styles.priceRow}>
              <PriceText amount={p.live_price} size="sm" tone="danger" />
              <PriceText amount={p.price} size="xs" tone="muted" strike />
            </View>
          ) : (
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              ราคาปกติ {formatMoney(p.price)} (ไม่ได้ตั้งราคาไลฟ์)
            </Text>
          )}
          <View style={styles.tagRow}>
            {pinned && <Pill label="ปักหมุดอยู่" tone="danger" icon="map-pin" size="sm" />}
            {!!priceTag && <Pill label={priceTag.label} tone={priceTag.tone} size="sm" />}
          </View>
          <Text style={[typography.micro, styles.gapXs, { color: colors.textMuted }]}>{meta}</Text>
          {!p.is_buyable && (
            <Text style={[typography.micro, { color: colors.danger }]}>ขายไม่ได้ตอนนี้ (สินค้าหมด หรือปิดการขายอยู่)</Text>
          )}
        </View>
      </View>
      {editable && (
        <View style={styles.productActions}>
          <Button3D
            title={pinned ? 'เลิกปัก' : 'ปักหมุด'}
            icon="map-pin"
            size="sm"
            variant={pinned ? 'secondary' : 'navy'}
            loading={pending === `pin:${p.id}`}
            disabled={locked}
            onPress={onPin}
            accessibilityLabel={pinned ? `เลิกปักหมุด ${p.name}` : `ปักหมุด ${p.name} ให้ลูกค้าเห็นก่อน`}
            style={styles.flex}
          />
          <Button3D
            title="แก้ราคา"
            icon="pencil-simple"
            size="sm"
            variant="secondary"
            disabled={locked}
            onPress={onEdit}
            accessibilityLabel={`แก้ราคาไลฟ์ ${p.name}`}
            style={styles.flex}
          />
          <Button3D
            title="นำออก"
            icon="trash"
            size="sm"
            variant="ghost"
            loading={pending === `remove:${p.id}`}
            disabled={locked}
            onPress={onRemove}
            accessibilityLabel={`นำ ${p.name} ออกจากไลฟ์`}
            style={styles.flex}
          />
        </View>
      )}
    </View>
  );
};

interface CommentRowProps {
  comment: LiveComment;
  first: boolean;
  locked: boolean;
  hiding: boolean;
  banning: boolean;
  onHide: () => void;
  onBan: () => void;
}

const CommentRow: React.FC<CommentRowProps> = ({ comment: c, first, locked, hiding, banning, onHide, onBan }) => {
  const { colors } = useTheme();
  const canBan = !c.is_seller && !!c.user_id;
  return (
    <View style={[styles.commentRow, !first && { borderTopColor: colors.divider, borderTopWidth: 1 }]}>
      <View style={styles.commentHead}>
        {/* 🏅 สีชื่อ + ป้ายเกียรติยศของผู้ชม */}
        <DecoratedName
          name={c.name}
          cosmetics={c.cosmetics}
          style={[typography.bodySm, styles.bold, { color: c.is_seller ? colors.goldDeep : colors.textStrong }]}
          containerStyle={styles.flexShrink}
          badgeSize={16}
        />
        {c.is_seller && <Pill label="ร้าน" tone="gold" size="sm" />}
        {!!c.created_at && <Text style={[typography.micro, { color: colors.textFaint }]}>{formatClock(c.created_at)}</Text>}
      </View>
      {/* คอมเมนต์ของขวัญจากผู้ชม: อีโมจิ + "ส่ง {ชื่อ} x{จำนวน}" */}
      {!!c.gift && (
        <Text style={[typography.bodySm, styles.gapXs, styles.bold, { color: colors.goldDeep }]}>
          {c.gift.emoji} {c.gift.cosmetic_kind ? `มอบ ${c.gift.name_th}` : `ส่ง ${c.gift.name_th} x${c.gift.quantity}`}
        </Text>
      )}
      {!!c.body && (!c.gift || !c.body.includes(c.gift.name_th)) && (
        <Text style={[typography.bodySm, styles.gapXs, { color: colors.text }]}>{c.body}</Text>
      )}
      <View style={styles.commentActions}>
        <SmallAction icon="eye-slash" label={hiding ? 'กำลังซ่อน…' : 'ซ่อน'} disabled={locked} onPress={onHide} a11y={`ซ่อนคอมเมนต์ของ ${c.name}`} />
        {canBan && (
          <SmallAction
            icon="prohibit"
            label={banning ? 'กำลังแบน…' : 'แบนผู้ใช้'}
            danger
            disabled={locked}
            onPress={onBan}
            a11y={`แบน ${c.name} ไม่ให้คอมเมนต์ในไลฟ์ของร้าน`}
          />
        )}
      </View>
    </View>
  );
};

const SmallAction: React.FC<{ icon: IconName; label: string; onPress: () => void; disabled?: boolean; danger?: boolean; a11y: string }> = ({
  icon,
  label,
  onPress,
  disabled = false,
  danger = false,
  a11y,
}) => {
  const { colors } = useTheme();
  const fg = danger ? colors.danger : colors.textMuted;
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled}
      hitSlop={6}
      accessibilityRole="button"
      accessibilityLabel={a11y}
      accessibilityState={{ disabled }}
      style={({ pressed }) => [styles.smallAction, { borderColor: colors.border, opacity: disabled ? 0.45 : pressed ? 0.6 : 1 }]}
    >
      <Icon name={icon} size={14} color={fg} />
      <Text style={[typography.micro, { color: fg }]}>{label}</Text>
    </Pressable>
  );
};

interface OutputRowProps {
  output: LiveOutput;
  first: boolean;
  canStop: boolean;
  busy: boolean;
  locked: boolean;
  onStop: () => void;
}

const OutputRow: React.FC<OutputRowProps> = ({ output: o, first, canStop, busy, locked, onStop }) => {
  const { colors } = useTheme();
  const note = outputNote(o);
  const fee =
    o.billed_minutes > 0 || o.fee_amount > 0
      ? `คิดเงิน ${formatCount(o.billed_minutes)} นาที = ${formatMoney(o.fee_amount)}`
      : o.billing_mode === 'per_minute' && isOutputRunning(o)
        ? `${formatMoney(o.rate_per_minute)} ต่อนาที`
        : null;
  return (
    <View style={[styles.outputRow, !first && { borderTopColor: colors.divider, borderTopWidth: 1 }]}>
      <View style={styles.flex}>
        <View style={styles.rowCenter}>
          <Text numberOfLines={1} style={[typography.bodySm, styles.bold, styles.flexShrink, { color: colors.textStrong }]}>
            {o.label}
          </Text>
          <Pill label={OUTPUT_STATUS_LABEL[o.status] ?? 'ไม่ทราบสถานะ'} tone={OUTPUT_STATUS_TONE[o.status] ?? 'neutral'} size="sm" />
        </View>
        <Text style={[typography.micro, { color: colors.textMuted }]}>
          {[platformLabel(o.platform), fee].filter(Boolean).join(' · ')}
        </Text>
        {!!note && <Text style={[typography.micro, { color: o.status === 'failed' ? colors.danger : colors.textMuted }]}>{note}</Text>}
      </View>
      {canStop && (
        <Button3D title="หยุด" icon="x-circle" size="sm" variant="ghost" loading={busy} disabled={locked} onPress={onStop} />
      )}
    </View>
  );
};

/** ตัวเลขรายงานไลฟ์ (LivePresenter::report) — 2 คอลัมน์ */
const ReportGrid: React.FC<{ session: SellerLiveSession }> = ({ session }) => {
  const { colors } = useTheme();
  const r = session.report;
  const tiles: { key: string; label: string; value: string; caption?: string; icon: IconName; tone: Tone }[] = [
    { key: 'sales', label: 'ยอดขายจากไลฟ์', value: formatMoney(r.sales_amount), caption: `ชำระแล้ว ${formatMoney(r.paid_sales_amount)}`, icon: 'coins', tone: 'gold' },
    {
      key: 'orders',
      label: 'ออเดอร์',
      value: formatCount(r.orders_count),
      caption: `${formatCount(r.units_sold)} ชิ้น · ${formatCount(r.buyers_count)} ผู้ซื้อ`,
      icon: 'receipt',
      tone: 'success',
    },
    { key: 'viewers', label: 'คนดูทั้งหมด', value: formatCount(r.total_viewers), caption: `สูงสุดพร้อมกัน ${formatCount(r.peak_viewers)}`, icon: 'eye', tone: 'info' },
    { key: 'conversion', label: 'คนดูที่ซื้อ', value: `${(Number.isFinite(r.conversion_rate) ? r.conversion_rate : 0).toFixed(1)}%`, caption: 'ผู้ซื้อ ÷ คนดูทั้งหมด', icon: 'target', tone: 'gold' },
    { key: 'engage', label: 'ถูกใจ / คอมเมนต์', value: `${formatCount(r.likes_count)} / ${formatCount(r.comments_count)}`, icon: 'heart', tone: 'danger' },
    {
      key: 'duration',
      label: 'ระยะเวลา',
      value: formatMinutes(r.duration_minutes),
      caption: r.restream_fee > 0 ? `ค่าส่งต่อ ${formatMoney(r.restream_fee)}` : undefined,
      icon: 'timer',
      tone: 'neutral',
    },
  ];
  return (
    <View style={styles.grid}>
      {tiles.map((t) => (
        <StatTile
          key={t.key}
          label={t.label}
          value={
            <Text numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.7} style={[typography.h2, styles.tabular, { color: colors.textStrong }]}>
              {t.value}
            </Text>
          }
          caption={t.caption}
          icon={t.icon}
          tone={t.tone}
          accessibilityLabel={[t.label, t.value, t.caption].filter(Boolean).join(' ')}
          style={styles.gridItem}
        />
      ))}
    </View>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  flexShrink: {
    flexShrink: 1,
  },
  bold: {
    fontWeight: '600',
  },
  tabular: {
    fontVariant: ['tabular-nums'],
  },
  centerText: {
    textAlign: 'center',
  },
  block: {
    marginBottom: spacing.md,
  },
  banner: {
    marginBottom: spacing.md,
  },
  section: {
    marginTop: spacing.sm,
    marginBottom: spacing.sm,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapSm: {
    marginTop: spacing.sm,
  },
  gapMd: {
    marginTop: spacing.md,
  },
  rowTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
  },
  rowCenter: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  pillRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.xs,
  },
  statsRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.md,
    marginTop: spacing.md,
  },
  headStat: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  clockRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginTop: spacing.xs,
  },
  headActions: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  howTo: {
    borderWidth: 1,
    borderRadius: radii.md,
    padding: spacing.md,
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  howToLine: {
    flexDirection: 'row',
    gap: spacing.xs,
  },
  restreamBox: {
    marginBottom: spacing.md,
  },
  chipRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  productRow: {
    paddingVertical: spacing.md,
  },
  priceRow: {
    flexDirection: 'row',
    alignItems: 'baseline',
    gap: spacing.sm,
    marginTop: 2,
  },
  tagRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.xs,
  },
  productActions: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  commentRow: {
    paddingVertical: spacing.sm,
  },
  commentHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
  },
  commentActions: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.xs,
  },
  smallAction: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    minHeight: 32,
    paddingHorizontal: spacing.sm,
    borderRadius: radii.pill,
    borderWidth: 1,
  },
  outputRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: spacing.sm,
  },
  addOutputs: {
    borderTopWidth: 1,
    marginTop: spacing.sm,
    paddingTop: spacing.sm,
  },
  destRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginBottom: spacing.md,
  },
  gridItem: {
    width: '48.5%',
    flexGrow: 1,
  },
});
