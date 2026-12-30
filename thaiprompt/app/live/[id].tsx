/**
 * หน้าดูไลฟ์สด — GET /live/{id} แล้วถาม /live/{id}/state ทุก 3 วินาที (เท่าหน้าเว็บ)
 *
 * - วิดีโอ: LivePlayer (เครื่องเล่น Cloudflare ตัวเดียวกับเว็บ)
 * - สินค้าในไลฟ์: ตัวที่ร้านปักหมุดขึ้นก่อน · ราคาไลฟ์ (ขีดฆ่าราคาปกติ) · เหลือกี่ชิ้น
 *   "ใส่ตะกร้า" ใช้ตะกร้าเดิม — server คิดราคาไลฟ์ให้เองระหว่างไลฟ์กำลังขาย
 *   ราคาเปลี่ยนก่อนจ่าย (ของหมด/ไลฟ์จบ) → หน้าชำระเงินจับ PRICE_CHANGED อยู่แล้ว
 * - คอมเมนต์: ส่งได้ 300 ตัวอักษร · ส่งถี่เกิน (COMMENT_TOO_FAST) / ถูกปิดคอมเมนต์ (COMMENT_BLOCKED) → แจ้งใต้ช่องพิมพ์
 * - ถูกใจ: กดรัวได้ รวมยอดแล้วส่งทีเดียวทุก ~0.8 วินาที (server รับครั้งละ ≤ 20)
 * - แจ้งเตือนเมื่อร้านไลฟ์ (POST /live/stores/{id}/notify) — เปิด = ติดตามร้านด้วย
 * - ส่งของขวัญให้คนไลฟ์ (GiftSheet · context live_session) — คอมเมนต์ที่มี gift จาก poll = ทุกคนเห็นแอนิเมชันฉลองครั้งเดียว
 *   คอมเมนต์ของขวัญในชุดแรกที่เก่ากว่า ~15 วินาทีไม่เล่นซ้ำ · ของขวัญที่เราส่งเองเล่นทันทีแล้วไม่เล่นซ้ำตอน poll กลับมา
 * - หยุดถามเมื่อออกจากหน้า / แอปไปเบื้องหลัง / ไลฟ์จบแล้ว · ถามพลาดชั่วคราว = ข้อมูลเดิมค้างไว้ ไม่ล้างจอ
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  AppState,
  FlatList,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  View,
} from 'react-native';
import { Image } from 'expo-image';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Pill, PriceText, Screen, formatBaht, resultHaptic, tapHaptic } from '@/components/ui';
import { CartButton } from '@/components/shop';
import { LivePlayer } from '@/components/live/LivePlayer';
import { LiveBadge, compactCount } from '@/components/live/LiveKit';
import {
  DecoratedName,
  FramedAvatar,
  GiftAnimationOverlay,
  GiftSheet,
  type GiftAnimationOverlayHandle,
  type GiftOverlayEvent,
} from '@/components/gifts';
import type { GiftSend, UserCosmetics } from '@/services/api/giftsApi';
import { useAuthStore } from '@/stores/authStore';
import { useCartStore } from '@/stores/cartStore';
import {
  LIVE_COMMENT_MAX,
  LIVE_POLL_MS,
  getLiveDetail,
  getLiveState,
  likeLive,
  postLiveComment,
  setLiveNotify,
  type LiveCard,
  type LiveComment,
  type LiveProduct,
  type LiveState,
} from '@/services/api/liveApi';
import { isFeatureEnabled } from '@/config/appConfig';
import { ContentReportSheet, type ContentReportTarget } from '@/components/moderation/ContentReportSheet';
import { ReportContentButton, ensureSignedInToReport } from '@/components/moderation/ReportContentButton';
import { useBlockedUsersStore, withoutBlocked } from '@/stores/blockedUsersStore';
import { useTheme, radii, spacing, typography } from '@/theme';

/** เก็บคอมเมนต์ไว้แสดงไม่เกินนี้ (ไลฟ์ยาวๆ ไม่ให้หน่วยความจำบวม) */
const MAX_COMMENTS = 200;
const LIKE_FLUSH_MS = 800;
/** คอมเมนต์ของขวัญในชุดแรกที่เก่ากว่านี้ ไม่เล่นแอนิเมชันซ้ำ */
const GIFT_REPLAY_WINDOW_MS = 15_000;
/** ของขวัญที่เราส่งเอง — รอ poll กลับมาไม่เกินนี้ (เกินแล้วลืม) */
const OWN_GIFT_TTL_MS = 60_000;

const isFinished = (status: string) => status === 'ended' || status === 'cancelled';

const mergeComments = (prev: LiveComment[], incoming: LiveComment[]): LiveComment[] => {
  if (incoming.length === 0) return prev;
  const seen = new Set(prev.map((c) => c.id));
  const merged = [...prev, ...incoming.filter((c) => c.id > 0 && !seen.has(c.id))];
  merged.sort((a, b) => a.id - b.id);
  return merged.length > MAX_COMMENTS ? merged.slice(merged.length - MAX_COMMENTS) : merged;
};

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready' }
  | { kind: 'not_found'; message: string }
  | { kind: 'error'; message: string };

export default function LiveWatchScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const liveId = /^\d+$/.test(String(id || '')) ? Number(id) : 0;
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const myUserId = useAuthStore((s) => s.user?.id ?? 0);
  const addToCart = useCartStore((s) => s.add);

  const [load, setLoad] = useState<LoadState>({ kind: 'loading' });
  const [session, setSession] = useState<LiveCard | null>(null);
  const [live, setLive] = useState<LiveState | null>(null);
  const [comments, setComments] = useState<LiveComment[]>([]);
  const [viewer, setViewer] = useState<{ is_host: boolean; notify_live: boolean }>({ is_host: false, notify_live: false });
  // 🏅 ของแต่งเกียรติยศของผู้ไลฟ์ (หัวห้อง)
  const [hostCosmetics, setHostCosmetics] = useState<UserCosmetics | null>(null);
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const [commentNote, setCommentNote] = useState<string | null>(null);
  const [likes, setLikes] = useState(0);
  const [addingId, setAddingId] = useState<number | null>(null);
  const [notifyBusy, setNotifyBusy] = useState(false);
  const [giftOpen, setGiftOpen] = useState(false);
  // แจ้งคอมเมนต์ / ไลฟ์นี้ + ซ่อนคอมเมนต์ของคนที่บล็อก
  const [reportTarget, setReportTarget] = useState<ContentReportTarget | null>(null);
  const blockedIds = useBlockedUsersStore((s) => s.ids);
  useEffect(() => {
    useBlockedUsersStore.getState().load(myUserId);
  }, [myUserId]);
  const shownComments = useMemo(() => withoutBlocked(comments, blockedIds), [comments, blockedIds]);
  const reportComment = useCallback((c: LiveComment) => {
    if (ensureSignedInToReport()) setReportTarget({ type: 'live_comment', id: c.id, name: c.name });
  }, []);

  const mountedRef = useRef(true);
  const lastIdRef = useRef(0);
  const pollBusyRef = useRef(false);
  const statusRef = useRef<string>('scheduled');
  const pendingLikesRef = useRef(0);
  const likeTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const listRef = useRef<FlatList<LiveComment>>(null);
  /** อยู่ท้ายรายการคอมเมนต์ → คอมเมนต์ใหม่เลื่อนตาม · เปิดหน้าใหม่/ดูวิดีโอ-สินค้าอยู่ → ไม่ดึงจอลง */
  const nearBottomRef = useRef(false);
  const overlayRef = useRef<GiftAnimationOverlayHandle>(null);
  /** แอนิเมชันที่มาก่อน overlay จะ mount (ชุดแรกตอนหน้ายังโหลด) — เล่นเมื่อหน้าพร้อม */
  const pendingOverlayRef = useRef<GiftOverlayEvent[]>([]);
  /** id คอมเมนต์ของขวัญที่เล่นแอนิเมชันไปแล้ว (กันเล่นซ้ำ) */
  const playedGiftIdsRef = useRef<Set<number>>(new Set());
  /** ของขวัญที่เราเพิ่งส่ง (เล่นไปแล้วตอนส่ง) — poll กลับมาตรงกัน = ข้าม */
  const ownGiftsRef = useRef<{ code: string; quantity: number; at: number }[]>([]);
  const myUserIdRef = useRef(myUserId);
  myUserIdRef.current = myUserId;

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  /**
   * เล่นแอนิเมชันของคอมเมนต์ของขวัญใหม่ (ครั้งเดียวต่อคอมเมนต์)
   * initial = ชุดแรกตอนเปิดหน้า → เล่นเฉพาะอันที่ส่งมาไม่เกิน ~15 วินาที (เทียบเวลา server ถ้ามี)
   */
  const playGiftComments = useCallback((incoming: LiveComment[], initial: boolean, serverTime: string | null) => {
    const serverNow = serverTime ? Date.parse(serverTime) : NaN;
    const now = Number.isFinite(serverNow) ? serverNow : Date.now();
    const played = playedGiftIdsRef.current;
    for (const c of incoming) {
      if (!c.gift || c.id <= 0 || played.has(c.id)) continue;
      played.add(c.id);
      if (initial) {
        const at = c.created_at ? Date.parse(c.created_at) : NaN;
        if (!Number.isFinite(at) || now - at > GIFT_REPLAY_WINDOW_MS) continue;
      }
      // ของขวัญที่เราส่งเอง เล่นไปแล้วตอนกดส่ง → ข้าม (จับคู่ด้วยรหัส + จำนวน)
      if (myUserIdRef.current && c.user_id === myUserIdRef.current) {
        const cutoff = Date.now() - OWN_GIFT_TTL_MS;
        ownGiftsRef.current = ownGiftsRef.current.filter((o) => o.at >= cutoff);
        const idx = ownGiftsRef.current.findIndex((o) => o.code === c.gift!.code && o.quantity === c.gift!.quantity);
        if (idx >= 0) {
          ownGiftsRef.current.splice(idx, 1);
          continue;
        }
      }
      const event: GiftOverlayEvent = {
        emoji: c.gift.emoji,
        animation: c.gift.animation,
        tier: c.gift.tier,
        quantity: c.gift.quantity,
        title: c.gift.cosmetic_kind ? `${c.name} มอบ ${c.gift.name_th}` : `${c.name} ส่ง ${c.gift.name_th} x${c.gift.quantity}`,
        subtitle: c.gift.amount_total > 0 ? formatBaht(c.gift.amount_total) : undefined,
      };
      if (overlayRef.current) overlayRef.current.play(event);
      else pendingOverlayRef.current.push(event);
    }
    // กันชุด id โตไม่สิ้นสุดในไลฟ์ยาวๆ
    if (played.size > MAX_COMMENTS * 2) {
      const keep = Array.from(played).slice(-MAX_COMMENTS);
      playedGiftIdsRef.current = new Set(keep);
    }
  }, []);

  const applyComments = useCallback(
    (incoming: LiveComment[], opts?: { initial?: boolean; serverTime?: string | null }) => {
      if (incoming.length === 0) return;
      for (const c of incoming) if (c.id > lastIdRef.current) lastIdRef.current = c.id;
      setComments((prev) => mergeComments(prev, incoming));
      playGiftComments(incoming, opts?.initial === true, opts?.serverTime ?? null);
    },
    [playGiftComments]
  );

  const applyState = useCallback((s: LiveState) => {
    statusRef.current = s.status;
    setLive(s);
    // ยอดถูกใจของ server รวมของเราที่ยังไม่ได้ส่งด้วย (ตัวเลขไม่ถอยหลังตอนกดรัว)
    setLikes(s.likes_count + pendingLikesRef.current);
  }, []);

  // ---------- โหลดครั้งแรก ----------
  const loadDetail = useCallback(async () => {
    if (!isAuthenticated || !liveId) {
      if (!liveId) setLoad({ kind: 'not_found', message: 'ไม่พบไลฟ์นี้' });
      return;
    }
    const res = await getLiveDetail(liveId);
    if (!mountedRef.current) return;
    if (res.success) {
      setSession(res.data.session);
      setViewer(res.data.viewer);
      setHostCosmetics(res.data.host.cosmetics);
      lastIdRef.current = 0;
      setComments([]);
      applyComments(res.data.comments, { initial: true, serverTime: res.data.state.server_time });
      applyState(res.data.state);
      setLoad({ kind: 'ready' });
    } else if (res.status === 404 || res.code === 'LIVE_NOT_FOUND') {
      setLoad({ kind: 'not_found', message: res.message });
    } else {
      setLoad((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
    }
  }, [isAuthenticated, liveId, applyComments, applyState]);

  useEffect(() => {
    loadDetail();
  }, [loadDetail]);

  // ---------- ถามสถานะซ้ำ (เฉพาะตอนเปิดหน้าอยู่ + แอปอยู่หน้าจอ + ไลฟ์ยังไม่จบ) ----------
  const poll = useCallback(async () => {
    if (!liveId || pollBusyRef.current || isFinished(statusRef.current)) return;
    pollBusyRef.current = true;
    const res = await getLiveState(liveId, lastIdRef.current || null);
    pollBusyRef.current = false;
    if (!mountedRef.current) return;
    if (res.success) {
      applyState(res.data.state);
      applyComments(res.data.comments, { serverTime: res.data.state.server_time });
    } else if (res.code === 'LIVE_NOT_FOUND') {
      // ร้านยกเลิก/ระบบไลฟ์ถูกปิดระหว่างดู
      statusRef.current = 'cancelled';
      setLoad({ kind: 'not_found', message: res.message });
    }
    // พลาดชั่วคราว (เน็ตหลุด) → รอรอบหน้า ข้อมูลเดิมค้างไว้
  }, [liveId, applyComments, applyState]);

  const isReady = load.kind === 'ready';

  // หน้าพร้อม (overlay mount แล้ว) → เล่นแอนิเมชันที่ค้างจากชุดแรก
  useEffect(() => {
    if (!isReady || pendingOverlayRef.current.length === 0) return;
    const queued = pendingOverlayRef.current;
    pendingOverlayRef.current = [];
    requestAnimationFrame(() => queued.forEach((e) => overlayRef.current?.play(e)));
  }, [isReady]);
  useFocusEffect(
    useCallback(() => {
      if (!isReady) return undefined;
      let timer: ReturnType<typeof setInterval> | null = null;
      const start = () => {
        if (timer) return;
        timer = setInterval(poll, LIVE_POLL_MS);
      };
      const stop = () => {
        if (timer) clearInterval(timer);
        timer = null;
      };
      start();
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
    }, [isReady, poll])
  );

  // ---------- ถูกใจ (รวมยอดแล้วส่ง) ----------
  const flushLikes = useCallback(async () => {
    likeTimerRef.current = null;
    const count = pendingLikesRef.current;
    if (!liveId || count <= 0) return;
    pendingLikesRef.current = 0;
    const res = await likeLive(liveId, Math.min(20, count));
    if (!mountedRef.current) return;
    if (res.success) setLikes(res.data.likes_count + pendingLikesRef.current);
  }, [liveId]);

  // ออกจากหน้าก่อนส่ง → ส่งที่ค้างไว้
  useEffect(
    () => () => {
      if (likeTimerRef.current) {
        clearTimeout(likeTimerRef.current);
        likeTimerRef.current = null;
        const count = pendingLikesRef.current;
        pendingLikesRef.current = 0;
        if (liveId && count > 0) likeLive(liveId, Math.min(20, count)).catch(() => {});
      }
    },
    [liveId]
  );

  const onLike = () => {
    if (statusRef.current !== 'live') return;
    tapHaptic();
    pendingLikesRef.current += 1;
    setLikes((n) => n + 1);
    if (!likeTimerRef.current) likeTimerRef.current = setTimeout(flushLikes, LIKE_FLUSH_MS);
  };

  // ---------- คอมเมนต์ ----------
  const trimmed = text.trim();
  const onSend = async () => {
    if (!liveId || !trimmed || sending) return;
    setSending(true);
    setCommentNote(null);
    const res = await postLiveComment(liveId, trimmed);
    if (!mountedRef.current) return;
    setSending(false);
    if (res.success) {
      setText('');
      applyComments([res.data]);
      nearBottomRef.current = true;
      requestAnimationFrame(() => listRef.current?.scrollToEnd({ animated: true }));
    } else {
      resultHaptic('warning');
      // ข้อความไทยจาก server (ช้าลงหน่อย / ถูกปิดคอมเมนต์ / ไลฟ์ยังไม่เริ่ม) — ข้อความที่พิมพ์ยังอยู่
      setCommentNote(res.message);
    }
  };

  // ---------- แจ้งเตือนเมื่อร้านไลฟ์ ----------
  const storeId = session?.store?.id ?? 0;
  const onToggleNotify = async () => {
    if (!storeId || notifyBusy) return;
    const next = !viewer.notify_live;
    setNotifyBusy(true);
    setViewer((v) => ({ ...v, notify_live: next }));
    const res = await setLiveNotify(storeId, next);
    if (!mountedRef.current) return;
    setNotifyBusy(false);
    if (res.success) {
      setViewer((v) => ({ ...v, notify_live: res.data.notify_live }));
    } else {
      setViewer((v) => ({ ...v, notify_live: !next }));
      Alert.alert('ตั้งค่าแจ้งเตือนไม่สำเร็จ', res.message);
    }
  };

  // ---------- ส่งของขวัญให้คนไลฟ์ ----------
  const onGiftSent = (g: GiftSend) => {
    setGiftOpen(false);
    const isTip = g.kind === 'tip' || !g.gift;
    if (!isTip && g.gift) {
      // poll จะส่งคอมเมนต์ของขวัญนี้กลับมา → จำไว้ จะได้ไม่เล่นซ้ำ
      ownGiftsRef.current.push({ code: g.gift.code, quantity: g.quantity, at: Date.now() });
    }
    overlayRef.current?.play({
      emoji: isTip ? '💰' : g.gift!.emoji,
      animation: isTip ? 'tip' : g.gift!.animation,
      tier: isTip ? 'medium' : g.gift!.tier,
      quantity: g.quantity,
      title: isTip ? `คุณส่งทิป ${formatBaht(g.amount_total)} ให้ร้าน` : `คุณส่ง ${g.gift!.name_th} x${g.quantity}`,
    });
    // ดึงคอมเมนต์ใหม่เร็วขึ้น (ไม่ต้องรอรอบ 3 วินาที)
    setTimeout(() => poll(), 600);
  };

  // ---------- ใส่ตะกร้า ----------
  const onAdd = async (p: LiveProduct) => {
    if (addingId !== null) return;
    setAddingId(p.id);
    const res = await addToCart(p.id, 1);
    if (!mountedRef.current) return;
    setAddingId(null);
    if (res.success) {
      resultHaptic('success');
      Alert.alert(
        'ใส่ตะกร้าแล้ว',
        p.live_price !== null
          ? 'ราคาไลฟ์ใช้ได้ระหว่างไลฟ์และตามจำนวนที่ร้านกำหนด ชำระเงินเร็วหน่อยนะ'
          : `${p.name} อยู่ในตะกร้าแล้ว`,
        [
          { text: 'ดูต่อ', style: 'cancel' },
          { text: 'ไปตะกร้า', onPress: () => router.push('/cart') },
        ]
      );
    } else {
      resultHaptic('error');
      Alert.alert('ใส่ตะกร้าไม่สำเร็จ', res.message);
    }
  };

  // สินค้า: ตัวที่ปักหมุดขึ้นก่อน
  const products = useMemo(() => {
    const list = live?.products ?? [];
    const pinnedId = live?.pinned_product_id ?? null;
    return [...list].sort((a, b) => Number(b.id === pinnedId || b.is_pinned) - Number(a.id === pinnedId || a.is_pinned));
  }, [live]);

  // ---------- หน้าจอ ----------
  if (!isAuthenticated) {
    return (
      <Screen title="ไลฟ์สด" scroll={false}>
        <EmptyState
          icon="lock-key"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อดูไลฟ์และซื้อของราคาพิเศษ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  if (load.kind === 'loading') {
    return (
      <Screen title="ไลฟ์สด" scroll={false}>
        <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
      </Screen>
    );
  }

  if (load.kind === 'not_found' || load.kind === 'error') {
    const notFound = load.kind === 'not_found';
    return (
      <Screen title="ไลฟ์สด" scroll={false}>
        <EmptyState
          variant={notFound ? 'empty' : 'error'}
          icon={notFound ? 'broadcast' : undefined}
          title={notFound ? 'ไลฟ์นี้ไม่เปิดให้ดูแล้ว' : undefined}
          message={notFound ? 'ร้านอาจยกเลิกไลฟ์ หรือไลฟ์ถูกปิดไปแล้ว ลองดูไลฟ์อื่นนะ' : load.message}
          actionLabel={notFound ? 'ดูไลฟ์อื่น' : 'ลองใหม่'}
          onAction={notFound ? () => router.replace('/live' as never) : loadDetail}
        />
      </Screen>
    );
  }

  const status = live?.status ?? session?.status ?? 'scheduled';
  const isLive = status === 'live';
  const commentsOn = live?.comments_enabled ?? session?.comments_enabled ?? true;
  const placeholder =
    status === 'scheduled'
      ? 'ไลฟ์ยังไม่เริ่ม รอสักครู่นะ'
      : status === 'live'
        ? 'ร้านกำลังเตรียมภาพ…'
        : 'ไลฟ์จบแล้ว ไม่มีวิดีโอย้อนหลัง';

  const header = (
    <View>
      <LivePlayer playerUrl={live?.playback.player_url ?? null} isLive={isLive} cover={session?.cover_image ?? null} placeholder={placeholder} />

      {/* ชื่อไลฟ์ + ร้าน + ตัวเลข */}
      <View style={styles.titleRow}>
        <LiveBadge status={status} />
        <Text numberOfLines={2} style={[typography.h3, styles.flex, { color: colors.textStrong }]}>
          {live?.title || session?.title || 'ไลฟ์สด'}
        </Text>
      </View>
      <View style={styles.metaRow}>
        <Pressable
          onPress={() => storeId && router.push(`/store/${storeId}` as never)}
          style={styles.storeRow}
          accessibilityRole="button"
          accessibilityLabel={`ไปหน้าร้าน ${session?.store?.name ?? ''}`}
        >
          {session?.store?.logo ? (
            // 🏅 กรอบรูปเกียรติยศของผู้ไลฟ์ (ไม่มี = รูปเดิม)
            <FramedAvatar cosmetics={hostCosmetics} size={28}>
              <Image source={{ uri: session.store.logo }} style={[styles.logo, { backgroundColor: colors.inset }]} contentFit="cover" />
            </FramedAvatar>
          ) : (
            <Icon name="storefront" size={18} color={colors.textMuted} />
          )}
          <DecoratedName
            name={session?.store?.name ?? 'ร้านค้า'}
            cosmetics={hostCosmetics}
            style={[typography.bodyStrong, { color: colors.text }]}
            containerStyle={styles.flex}
          />
        </Pressable>
      </View>
      <View style={styles.statRow}>
        {isLive && (
          <View style={styles.stat}>
            <Icon name="eye" size={15} color={colors.textMuted} />
            <Text style={[typography.caption, { color: colors.textMuted }]}>{compactCount(live?.viewer_count ?? 0)}</Text>
          </View>
        )}
        <Pressable
          onPress={onLike}
          disabled={!isLive}
          style={[styles.likeBtn, { backgroundColor: colors.dangerSoft, opacity: isLive ? 1 : 0.6 }]}
          accessibilityRole="button"
          accessibilityLabel={`ถูกใจ ${likes} ครั้ง`}
        >
          <Icon name="heart" size={16} color={colors.danger} weight="fill" />
          <Text style={[typography.caption, { color: colors.danger }]}>{compactCount(likes)}</Text>
        </Pressable>
        {isLive && !viewer.is_host && isFeatureEnabled('DIGITAL_GIFTS_ENABLED') && (
          <Pressable
            onPress={() => {
              tapHaptic();
              setGiftOpen(true);
            }}
            style={[styles.likeBtn, { backgroundColor: colors.goldSoft }]}
            accessibilityRole="button"
            accessibilityLabel="ส่งของขวัญให้ร้าน"
          >
            <Icon name="gift" size={16} color={colors.goldDeep} weight="fill" />
            <Text style={[typography.caption, { color: colors.goldDeep }]}>ของขวัญ</Text>
          </Pressable>
        )}
      </View>

      {!viewer.is_host && !!storeId && (
        <Button3D
          title={viewer.notify_live ? 'เปิดแจ้งเตือนเมื่อร้านไลฟ์แล้ว' : 'แจ้งเตือนฉันเมื่อร้านนี้ไลฟ์'}
          icon={viewer.notify_live ? 'bell-ringing' : 'bell'}
          size="sm"
          variant={viewer.notify_live ? 'ghost' : 'secondary'}
          onPress={onToggleNotify}
          disabled={notifyBusy}
          style={styles.notifyBtn}
        />
      )}

      {/* สินค้าในไลฟ์ */}
      {products.length > 0 && (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.products} style={styles.bleed}>
          {products.map((p) => (
            <LiveProductCard
              key={p.id}
              product={p}
              pinned={p.id === live?.pinned_product_id || p.is_pinned}
              status={status}
              busy={addingId === p.id}
              onAdd={() => onAdd(p)}
            />
          ))}
        </ScrollView>
      )}

      <Text style={[typography.bodyStrong, styles.commentsTitle, { color: colors.textStrong }]}>คอมเมนต์</Text>
    </View>
  );

  return (
    <Screen title="ไลฟ์สด" subtitle={session?.store?.name} scroll={false} right={
      <>
        {!viewer.is_host && (
          <ReportContentButton
            variant="icon"
            iconColor={colors.onHeader}
            target={{ type: 'live', id: liveId, name: session?.title }}
            onReported={(r) => {
              if (r.blocked) router.replace('/live' as never); // บล็อกร้านนี้แล้ว ไม่ต้องดูต่อ
            }}
          />
        )}
        <CartButton />
      </>
    }>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={80}>
        <FlatList
          ref={listRef}
          data={shownComments}
          keyExtractor={(c) => String(c.id)}
          ListHeaderComponent={header}
          renderItem={({ item }) => (
            <CommentRow comment={item} onReport={item.id > 0 && item.user_id !== null && item.user_id !== myUserId ? reportComment : undefined} />
          )}
          ListEmptyComponent={
            <Text style={[typography.caption, styles.emptyComments, { color: colors.textMuted }]}>
              {isLive ? 'ยังไม่มีคอมเมนต์ ทักร้านได้เลย' : 'ยังไม่มีคอมเมนต์'}
            </Text>
          }
          onScroll={({ nativeEvent: e }) => {
            nearBottomRef.current = e.contentOffset.y + e.layoutMeasurement.height >= e.contentSize.height - 120;
          }}
          scrollEventThrottle={100}
          onContentSizeChange={() => {
            if (nearBottomRef.current) listRef.current?.scrollToEnd({ animated: false });
          }}
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={styles.listContent}
          style={styles.flex}
        />

        {/* ช่องพิมพ์คอมเมนต์ */}
        {isFinished(status) ? (
          <View style={[styles.closedBar, { borderTopColor: colors.divider, paddingBottom: Math.max(insets.bottom, spacing.sm) }]}>
            <Icon name="lock" size={14} color={colors.textMuted} />
            <Text style={[typography.caption, { color: colors.textMuted }]}>ไลฟ์จบแล้ว คอมเมนต์เพิ่มไม่ได้</Text>
          </View>
        ) : !commentsOn && !viewer.is_host ? (
          <View style={[styles.closedBar, { borderTopColor: colors.divider, paddingBottom: Math.max(insets.bottom, spacing.sm) }]}>
            <Icon name="chat-circle-dots" size={14} color={colors.textMuted} />
            <Text style={[typography.caption, { color: colors.textMuted }]}>ร้านปิดคอมเมนต์ในไลฟ์นี้</Text>
          </View>
        ) : (
          <View style={[styles.inputBar, { borderTopColor: colors.divider, paddingBottom: Math.max(insets.bottom, spacing.sm) }]}>
            {!!commentNote && (
              <Text style={[typography.caption, styles.note, { color: colors.danger }]} accessibilityLiveRegion="polite">
                {commentNote}
              </Text>
            )}
            <View style={styles.inputRow}>
              <TextInput
                value={text}
                onChangeText={(v) => {
                  setText(v.slice(0, LIVE_COMMENT_MAX));
                  if (commentNote) setCommentNote(null);
                }}
                placeholder={isLive ? 'พิมพ์คอมเมนต์…' : 'คอมเมนต์ได้เมื่อไลฟ์เริ่ม'}
                placeholderTextColor={colors.textFaint}
                editable={isLive}
                maxLength={LIVE_COMMENT_MAX}
                returnKeyType="send"
                onSubmitEditing={onSend}
                style={[typography.body, styles.input, { backgroundColor: colors.inset, borderColor: colors.border, color: colors.textStrong }]}
                accessibilityLabel="พิมพ์คอมเมนต์"
              />
              <Button3D
                title="ส่ง"
                icon="paper-plane-tilt"
                size="sm"
                onPress={onSend}
                disabled={!trimmed || sending || !isLive}
                accessibilityLabel="ส่งคอมเมนต์"
              />
            </View>
          </View>
        )}
      </KeyboardAvoidingView>

      {/* ส่งของขวัญให้คนไลฟ์ + แอนิเมชันฉลอง (ไม่บังการกด) */}
      <GiftSheet
        visible={giftOpen}
        onClose={() => setGiftOpen(false)}
        contextType="live_session"
        contextId={liveId}
        recipientRole="host"
        recipientName={session?.store?.name ?? 'ร้านที่ไลฟ์'}
        playOverlay={false}
        onSent={onGiftSent}
      />
      <GiftAnimationOverlay ref={overlayRef} />
      <ContentReportSheet target={reportTarget} onClose={() => setReportTarget(null)} />
    </Screen>
  );
}

// =====================================================
// ชิ้นส่วนย่อย
// =====================================================

const CommentRow: React.FC<{ comment: LiveComment; onReport?: (c: LiveComment) => void }> = React.memo(({ comment, onReport }) => {
  const { colors } = useTheme();
  const flag = onReport ? (
    <Pressable
      onPress={() => onReport(comment)}
      hitSlop={10}
      accessibilityRole="button"
      accessibilityLabel={`แจ้งปัญหาคอมเมนต์ของ ${comment.name}`}
      style={styles.commentFlag}
    >
      <Icon name="flag" size={14} color={colors.textFaint} />
    </Pressable>
  ) : null;
  if (comment.gift) {
    // บรรทัดของขวัญ: อีโมจิ + "ส่ง {ชื่อ} x{จำนวน}"
    return (
      <View style={[styles.comment, styles.giftComment, { backgroundColor: colors.goldSoft, borderColor: colors.gold }]}>
        <Text allowFontScaling={false} style={styles.giftEmoji}>
          {comment.gift.emoji}
        </Text>
        <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
          <DecoratedName
            inline
            name={comment.name}
            cosmetics={comment.cosmetics}
            style={[typography.bodySm, styles.commentName, { color: colors.textStrong }]}
          />
          {'  '}
          <Text style={[typography.bodySm, styles.commentName, { color: colors.goldDeep }]}>
            {comment.gift.cosmetic_kind ? `มอบ ${comment.gift.name_th}` : `ส่ง ${comment.gift.name_th} x${comment.gift.quantity}`}
          </Text>
          {/* ข้อความแนบ (ข้ามถ้า server ใส่ชื่อของขวัญไว้ใน body ซ้ำ) */}
          {comment.body && !comment.body.includes(comment.gift.name_th) ? `  ${comment.body}` : ''}
        </Text>
        {flag}
      </View>
    );
  }
  return (
    <View style={[styles.comment, styles.commentRow]}>
      <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
        {/* 🏅 สีชื่อ + ป้ายเกียรติยศ (inline = span ล้วน ไม่มีแอนิเมชัน เบาสำหรับรายการยาว) */}
        <DecoratedName
          inline
          name={comment.name}
          cosmetics={comment.cosmetics}
          style={[typography.bodySm, styles.commentName, { color: comment.is_seller ? colors.goldDeep : colors.textStrong }]}
        />
        {comment.is_seller ? (
          <Text style={[typography.bodySm, styles.commentName, { color: colors.goldDeep }]}> · ร้าน</Text>
        ) : null}
        {'  '}
        {comment.body}
      </Text>
      {flag}
    </View>
  );
});
CommentRow.displayName = 'CommentRow';

interface LiveProductCardProps {
  product: LiveProduct;
  pinned: boolean;
  status: string;
  busy: boolean;
  onAdd: () => void;
}

const LiveProductCard: React.FC<LiveProductCardProps> = ({ product: p, pinned, status, busy, onAdd }) => {
  const { colors } = useTheme();
  const shownLivePrice = p.live_price ?? (status === 'scheduled' ? p.upcoming_live_price : null);
  const soldOut = p.quota_remaining !== null && p.quota_remaining <= 0;
  const canBuy = p.is_buyable && !isFinished(status);

  return (
    <Card3D padding={spacing.sm} radius={radii.lg} shadow="sm" gradientBorder={pinned} style={styles.productCard}>
      <View>
        {p.image ? (
          <Image source={{ uri: p.image }} style={[styles.productImg, { backgroundColor: colors.inset }]} contentFit="cover" />
        ) : (
          <View style={[styles.productImg, styles.center, { backgroundColor: colors.inset }]}>
            <Icon name="package" size={26} color={colors.textFaint} />
          </View>
        )}
        {pinned && <Pill label="ปักหมุด" onPhoto icon="fire" style={styles.pinPill} />}
      </View>
      <Text numberOfLines={2} style={[typography.caption, styles.productName, { color: colors.textStrong }]}>
        {p.name}
      </Text>
      {shownLivePrice !== null ? (
        <View>
          <PriceText amount={shownLivePrice} size="md" tone="danger" />
          <PriceText amount={p.price} size="xs" tone="muted" strike />
        </View>
      ) : (
        <PriceText amount={p.price} size="md" tone="strong" />
      )}
      <Text style={[typography.micro, { color: colors.textMuted }]}>
        {p.live_price === null && status === 'scheduled' && p.upcoming_live_price !== null
          ? 'ราคานี้เมื่อไลฟ์เริ่ม'
          : soldOut
            ? 'ราคาไลฟ์หมดแล้ว'
            : p.quota_remaining !== null && p.live_price !== null
              ? `ราคาไลฟ์เหลือ ${p.quota_remaining} ชิ้น`
              : p.per_buyer_limit
                ? `จำกัด ${p.per_buyer_limit} ชิ้น/คน`
                : ' '}
      </Text>
      <Button3D
        title={canBuy ? 'ใส่ตะกร้า' : 'ซื้อไม่ได้ตอนนี้'}
        icon={canBuy ? 'shopping-cart-simple' : undefined}
        size="sm"
        variant={pinned ? 'primary' : 'secondary'}
        fullWidth
        disabled={!canBuy || busy}
        onPress={onAdd}
        style={styles.addBtn}
      />
    </Card3D>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  center: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  listContent: {
    paddingHorizontal: spacing.screen,
    paddingBottom: spacing.md,
  },
  titleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  metaRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.sm,
  },
  statRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.xs,
  },
  storeRow: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 44,
  },
  logo: {
    width: 28,
    height: 28,
    borderRadius: 14,
  },
  stat: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  likeBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: spacing.md,
    minHeight: 40,
    borderRadius: radii.pill,
  },
  notifyBtn: {
    marginTop: spacing.sm,
    alignSelf: 'flex-start',
  },
  bleed: {
    marginHorizontal: -spacing.screen,
    marginTop: spacing.md,
  },
  products: {
    gap: spacing.md,
    paddingHorizontal: spacing.screen,
    paddingVertical: spacing.xs,
  },
  productCard: {
    width: 156,
  },
  productImg: {
    width: '100%',
    aspectRatio: 1,
    borderRadius: radii.md,
  },
  pinPill: {
    position: 'absolute',
    top: 6,
    left: 6,
  },
  productName: {
    marginTop: spacing.xs,
    minHeight: 32,
  },
  addBtn: {
    marginTop: spacing.xs,
  },
  commentsTitle: {
    marginTop: spacing.lg,
    marginBottom: spacing.xs,
  },
  emptyComments: {
    paddingVertical: spacing.md,
  },
  comment: {
    paddingVertical: 5,
  },
  commentName: {
    fontWeight: '700',
  },
  commentRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  commentFlag: {
    paddingTop: 2,
  },
  giftComment: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.sm,
    marginVertical: 2,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  giftEmoji: {
    fontSize: 22,
    lineHeight: 28,
  },
  inputBar: {
    borderTopWidth: 1,
    paddingTop: spacing.sm,
    paddingHorizontal: spacing.screen,
  },
  note: {
    marginBottom: spacing.xs,
  },
  inputRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  input: {
    flex: 1,
    minHeight: 44,
    borderWidth: 1,
    borderRadius: radii.lg,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  closedBar: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    borderTopWidth: 1,
    paddingTop: spacing.sm,
    paddingHorizontal: spacing.screen,
  },
});
