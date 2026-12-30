/**
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ — /order-chat/{shop|fresh-market}/{orderId}?call={callId}
 *
 * ผู้ซื้อ · ร้าน · ไรเดอร์ของออเดอร์เดียวกันคุยกันในห้องเดียว (server ตัดสินสิทธิ์ — คนนอก = 404)
 * - ข้อความ · ข้อความด่วนตามบทบาท · รูป (กล้อง/คลังรูป) · ตำแหน่ง · ข้อความเสียง · อ่านแล้ว · รายงาน
 * - โทรผ่านเน็ต (WebRTC ใน WebView ที่ซ่อนอยู่ — components/order-chat/OrderChatEngine)
 *   ปุ่มโทร/อัดเสียงซ่อนเองเมื่อ build/เครื่องนี้ไม่มี WebView · ไม่ได้ประกาศสิทธิ์ไมค์ · WebView ไม่มี WebRTC/MediaRecorder
 * - โพลข้อความทุก ~3 วินาทีเฉพาะตอนเปิดหน้านี้และแอปอยู่หน้าจอ · ห้องปิด (ออเดอร์จบ) = อ่านอย่างเดียว
 * - ?call= มาจาก push สายเข้า → โหลดห้องแล้วเปิดจอรับสาย
 *
 * ⚠️ ลิงก์รูป/เสียงเป็นลิงก์ลงชื่ออายุสั้น — ห้าม log / ห้ามเก็บลงเครื่อง
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  AppState,
  FlatList,
  Image,
  KeyboardAvoidingView,
  Linking,
  Modal,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  View,
} from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as ImagePicker from 'expo-image-picker';
import * as Location from 'expo-location';
import * as FileSystem from 'expo-file-system/legacy';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, EmptyState, Icon, Screen, tapHaptic } from '@/components/ui';
import {
  OrderChatEngine,
  canUseCallEngine,
  type EngineEvent,
  type OrderChatEngineHandle,
} from '@/components/order-chat/OrderChatEngine';
import { CallPanel } from '@/components/order-chat/CallPanel';
import { ensureMicrophone, useVoiceCall } from '@/components/order-chat/useVoiceCall';
import { fileFromUri, newIdempotencyKey } from '@/services/api/client';
import {
  getOlderOrderChat,
  getOrderCall,
  getOrderCallIceServers,
  getOrderChatReportCategories,
  getOrderChatRoom,
  isOrderChatType,
  orderChatNoun,
  markOrderChatRead,
  pollOrderChat,
  reportOrderChatMessage,
  sendOrderChatMedia,
  sendOrderChatMessage,
  startOrderCall,
  type OrderChatMessage,
  type OrderChatParticipant,
  type OrderChatRoom,
  type OrderChatType,
} from '@/services/api/orderChatApi';
import { palette, radii, spacing, typography, useTheme, withAlpha } from '@/theme';

// =====================================================
// ตัวช่วย
// =====================================================

const toId = (value: unknown): number => (/^\d+$/.test(String(value ?? '')) ? Number(value) : 0);

const timeOf = (iso: string | null): string => {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
};

const clock = (seconds: number): string => {
  const s = Math.max(0, Math.round(seconds));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
};

const mergeMessages = (current: OrderChatMessage[], incoming: OrderChatMessage[]): OrderChatMessage[] => {
  if (incoming.length === 0) return current;
  const byId = new Map<number, OrderChatMessage>();
  for (const m of current) byId.set(m.id, m);
  for (const m of incoming) byId.set(m.id, m);
  return Array.from(byId.values()).sort((a, b) => a.id - b.id);
};

// =====================================================
// หน้าจอ
// =====================================================

export default function OrderChatScreen() {
  const params = useLocalSearchParams<{ type?: string; id?: string; call?: string }>();
  const chatType: OrderChatType | null = isOrderChatType(params.type) ? params.type : null;
  const orderId = toId(params.id);
  const pushCallId = toId(params.call);
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();

  const [room, setRoom] = useState<OrderChatRoom | null>(null);
  const [messages, setMessages] = useState<OrderChatMessage[]>([]);
  const [hasMore, setHasMore] = useState(false);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const [quickOpen, setQuickOpen] = useState(false);
  const [loadingOlder, setLoadingOlder] = useState(false);

  // เครื่องโทร/อัดเสียง
  const engineAllowed = useMemo(() => canUseCallEngine(), []);
  const [engine, setEngine] = useState<{ ready: boolean; webrtc: boolean; recorder: boolean }>({
    ready: false,
    webrtc: false,
    recorder: false,
  });
  const engineRef = useRef<OrderChatEngineHandle>(null);
  const [recording, setRecording] = useState<{ seconds: number } | null>(null);
  const recordingRef = useRef(false);
  const [playingId, setPlayingId] = useState<number | null>(null);

  // รายงาน
  const [report, setReport] = useState<{ message: OrderChatMessage; categories: Array<{ key: string; label: string }> } | null>(null);

  const mountedRef = useRef(true);
  const listRef = useRef<FlatList<OrderChatMessage>>(null);
  const lastReadSent = useRef(0);
  const pollBusy = useRef(false);
  const mediaRetryAt = useRef(0);
  const messagesRef = useRef<OrderChatMessage[]>([]);
  messagesRef.current = messages;

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const callsUsable = engineAllowed && engine.ready && engine.webrtc;
  const recorderUsable = engineAllowed && engine.ready && engine.recorder;

  // สาย (ลำดับสายทั้งหมดอยู่ใน useVoiceCall ใช้ร่วมกับหน้าโทรสอบถามร้าน)
  const pollRef = useRef<() => void>(() => {});
  const { callState, receive, dial, accept, decline, hangup, toggleMute, handleEngineEvent } = useVoiceCall({
    engineRef,
    usable: callsUsable,
    onClosed: useCallback(() => pollRef.current(), []),
  });

  // =====================================================
  // โหลด / โพล
  // =====================================================

  const scrollToEnd = useCallback((animated = true) => {
    setTimeout(() => listRef.current?.scrollToEnd({ animated }), 60);
  }, []);

  const markRead = useCallback(
    (list: OrderChatMessage[]) => {
      if (!chatType || !orderId || list.length === 0) return;
      const last = list[list.length - 1].id;
      if (last <= lastReadSent.current) return;
      lastReadSent.current = last;
      markOrderChatRead(chatType, orderId, last);
    },
    [chatType, orderId]
  );

  const loadRoom = useCallback(async () => {
    if (!chatType || !orderId) return;
    setLoadError(null);
    const res = await getOrderChatRoom(chatType, orderId);
    if (!mountedRef.current) return;
    setLoading(false);
    if (!res.success) {
      setLoadError(
        res.status === 404 ? `ไม่พบห้องแชทของ${orderChatNoun(chatType)}นี้ หรือคุณไม่ได้อยู่ใน${orderChatNoun(chatType)}นี้แล้ว` : res.message
      );
      return;
    }
    setRoom(res.data);
    setMessages(res.data.messages);
    setHasMore(res.data.has_more);
    receive(res.data.active_call);
    markRead(res.data.messages);
    scrollToEnd(false);
  }, [chatType, orderId, receive, markRead, scrollToEnd]);

  useEffect(() => {
    loadRoom();
  }, [loadRoom]);

  // เปิดจาก push สายเข้า แต่ห้องยังไม่ส่งสายมา (เช่น เพิ่งเปิดแอป) → ถามสายนั้นตรงๆ
  useEffect(() => {
    if (!pushCallId || !room) return;
    getOrderCall(pushCallId, 0).then((res) => {
      if (mountedRef.current && res.success) receive(res.data);
    });
  }, [pushCallId, room, receive]);

  const poll = useCallback(async () => {
    if (!chatType || !orderId || !room || pollBusy.current) return;
    pollBusy.current = true;
    const list = messagesRef.current;
    const afterId = list.length ? list[list.length - 1].id : 0;
    const res = await pollOrderChat(chatType, orderId, afterId);
    pollBusy.current = false;
    if (!mountedRef.current) return;
    if (!res.success) {
      if (res.status === 404 || res.status === 503) {
        setRoom((r) => (r ? { ...r, writable: false, calls_enabled: false } : r));
      }
      return;
    }
    const d = res.data;
    setRoom((r) => (r ? { ...r, writable: d.writable, calls_enabled: d.calls_enabled, reads: d.reads } : r));
    if (d.messages.length) {
      const merged = mergeMessages(messagesRef.current, d.messages);
      setMessages(merged);
      markRead(merged);
      scrollToEnd();
    }
    // อัปเดต "อ่านแล้ว" ของข้อความฉัน
    const maxRead = d.reads.reduce((m, r) => Math.max(m, r.last_read_message_id), 0);
    if (maxRead > 0) {
      setMessages((prev) => {
        let changed = false;
        const next = prev.map((m) => {
          if (m.is_mine && !m.read && maxRead >= m.id) {
            changed = true;
            return { ...m, read: true };
          }
          return m;
        });
        return changed ? next : prev;
      });
    }
    receive(d.active_call);
  }, [chatType, orderId, room, markRead, scrollToEnd, receive]);

  pollRef.current = poll;

  useFocusEffect(
    useCallback(() => {
      if (!room) return undefined;
      let timer: ReturnType<typeof setInterval> | null = null;
      const start = () => {
        if (!timer) timer = setInterval(poll, Math.max(2000, room.poll_ms || 3000));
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
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [room?.conversation_id, room?.poll_ms, poll])
  );

  const loadOlder = useCallback(async () => {
    if (!chatType || !orderId || loadingOlder || !hasMore || messages.length === 0) return;
    setLoadingOlder(true);
    const res = await getOlderOrderChat(chatType, orderId, messages[0].id);
    if (!mountedRef.current) return;
    setLoadingOlder(false);
    if (res.success) {
      setMessages((prev) => mergeMessages(prev, res.data.messages));
      setHasMore(res.data.has_more);
    }
  }, [chatType, orderId, loadingOlder, hasMore, messages]);

  /** ลิงก์รูปหมดอายุ (เปิดหน้าทิ้งไว้นาน) → โหลดห้องใหม่ได้ลิงก์ใหม่ ไม่เกินนาทีละครั้ง */
  const retryMedia = useCallback(() => {
    if (Date.now() - mediaRetryAt.current < 60_000) return;
    mediaRetryAt.current = Date.now();
    loadRoom();
  }, [loadRoom]);

  // =====================================================
  // ส่ง
  // =====================================================

  const afterSend = useCallback(
    (res: Awaited<ReturnType<typeof sendOrderChatMessage>>): boolean => {
      if (!mountedRef.current) return false;
      if (!res.success) {
        if (res.code === 'ORDER_CHAT_READ_ONLY') setRoom((r) => (r ? { ...r, writable: false } : r));
        Alert.alert('ส่งไม่สำเร็จ', res.message);
        return false;
      }
      lastReadSent.current = Math.max(lastReadSent.current, res.data.id);
      setMessages((prev) => mergeMessages(prev, [res.data]));
      scrollToEnd();
      return true;
    },
    [scrollToEnd]
  );

  const sendText = useCallback(async () => {
    const body = text.trim();
    if (!chatType || !orderId || !body || sending) return;
    setSending(true);
    const res = await sendOrderChatMessage(chatType, orderId, { type: 'text', body, client_uuid: newIdempotencyKey() });
    setSending(false);
    if (afterSend(res)) setText('');
  }, [chatType, orderId, text, sending, afterSend]);

  const sendQuick = useCallback(
    async (body: string) => {
      if (!chatType || !orderId || sending) return;
      setQuickOpen(false);
      setSending(true);
      const res = await sendOrderChatMessage(chatType, orderId, { type: 'quick', body, client_uuid: newIdempotencyKey() });
      setSending(false);
      afterSend(res);
    },
    [chatType, orderId, sending, afterSend]
  );

  const uploadPhoto = useCallback(
    async (uri: string) => {
      if (!chatType || !orderId) return;
      setSending(true);
      const res = await sendOrderChatMedia(
        chatType,
        orderId,
        { type: 'image', client_uuid: newIdempotencyKey() },
        fileFromUri(uri, 'photo')
      );
      setSending(false);
      afterSend(res);
    },
    [chatType, orderId, afterSend]
  );

  const pickPhoto = useCallback(() => {
    const fromCamera = async () => {
      const perm = await ImagePicker.requestCameraPermissionsAsync();
      if (perm.status !== 'granted') {
        Alert.alert('ต้องการสิทธิ์กล้อง', 'อนุญาตให้แอปใช้กล้องในการตั้งค่าของเครื่องก่อนนะ');
        return;
      }
      const result = await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 });
      if (!result.canceled && result.assets[0]) uploadPhoto(result.assets[0].uri);
    };
    const fromLibrary = async () => {
      const result = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6 });
      if (!result.canceled && result.assets[0]) uploadPhoto(result.assets[0].uri);
    };
    Alert.alert('ส่งรูป', undefined, [
      { text: 'ถ่ายรูป', onPress: () => fromCamera().catch(() => {}) },
      { text: 'เลือกจากคลังรูป', onPress: () => fromLibrary().catch(() => {}) },
      { text: 'ยกเลิก', style: 'cancel' },
    ]);
  }, [uploadPhoto]);

  const sendLocation = useCallback(async () => {
    if (!chatType || !orderId || sending) return;
    try {
      const perm = await Location.requestForegroundPermissionsAsync();
      if (perm.status !== 'granted') {
        Alert.alert('ต้องการสิทธิ์ตำแหน่ง', 'อนุญาตให้แอปอ่านตำแหน่งในการตั้งค่าของเครื่องก่อนนะ');
        return;
      }
      setSending(true);
      const pos = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      const res = await sendOrderChatMessage(chatType, orderId, {
        type: 'location',
        latitude: pos.coords.latitude,
        longitude: pos.coords.longitude,
        client_uuid: newIdempotencyKey(),
      });
      setSending(false);
      afterSend(res);
    } catch {
      setSending(false);
      Alert.alert('อ่านตำแหน่งไม่ได้', 'เปิด GPS แล้วลองใหม่อีกครั้งนะ');
    }
  }, [chatType, orderId, sending, afterSend]);

  // ---------- ข้อความเสียง (อัดใน WebView เครื่องโทร) ----------
  const startRecording = useCallback(async () => {
    if (!recorderUsable || recordingRef.current || callState.phase !== 'idle') return;
    if (!(await ensureMicrophone())) return;
    engineRef.current?.send({ cmd: 'stopPlay' });
    recordingRef.current = true;
    setRecording({ seconds: 0 });
    engineRef.current?.send({ cmd: 'recStart', maxSeconds: room?.limits.max_voice_seconds ?? 60 });
  }, [recorderUsable, room]);

  const stopRecording = useCallback(() => {
    if (!recordingRef.current) return;
    engineRef.current?.send({ cmd: 'recStop' });
  }, []);

  const cancelRecording = useCallback(() => {
    engineRef.current?.send({ cmd: 'recCancel' });
    recordingRef.current = false;
    setRecording(null);
  }, []);

  const uploadVoice = useCallback(
    async (base64: string, ext: string, mime: string, durationMs: number) => {
      if (!chatType || !orderId) return;
      if (durationMs < 800) {
        Alert.alert('ข้อความเสียงสั้นเกินไป', 'พูดให้นานขึ้นอีกนิดแล้วลองใหม่นะ');
        return;
      }
      const safeExt = /^(webm|m4a|ogg)$/.test(ext) ? ext : 'webm';
      const path = `${FileSystem.cacheDirectory ?? ''}order-chat-voice-${Date.now()}.${safeExt}`;
      setSending(true);
      try {
        await FileSystem.writeAsStringAsync(path, base64, { encoding: FileSystem.EncodingType.Base64 });
        const max = (room?.limits.max_voice_seconds ?? 60) * 1000;
        const res = await sendOrderChatMedia(
          chatType,
          orderId,
          { type: 'voice', client_uuid: newIdempotencyKey(), duration_ms: Math.min(durationMs, max) },
          { uri: path, name: `voice.${safeExt}`, type: mime || 'audio/webm' }
        );
        afterSend(res);
      } catch {
        Alert.alert('ส่งข้อความเสียงไม่สำเร็จ', 'ลองใหม่อีกครั้งนะ');
      } finally {
        setSending(false);
        FileSystem.deleteAsync(path, { idempotent: true }).catch(() => {});
      }
    },
    [chatType, orderId, room, afterSend]
  );

  const togglePlay = useCallback(
    (m: OrderChatMessage) => {
      const url = m.media?.url;
      // ลิงก์ลงชื่อของเรา/R2 เท่านั้น (https) — หน้าเครื่องโทรตรวจซ้ำอีกชั้น
      if (!url || !/^https:\/\//i.test(url)) return;
      if (playingId === m.id) {
        engineRef.current?.send({ cmd: 'stopPlay' });
        setPlayingId(null);
        return;
      }
      engineRef.current?.send({ cmd: 'play', url, id: m.id });
      setPlayingId(m.id);
    },
    [playingId]
  );

  // =====================================================
  // โทร
  // =====================================================

  const startCall = useCallback(
    (p: OrderChatParticipant) => {
      if (!chatType || !orderId || !p.can_call || recordingRef.current) return;
      dial({
        target: { name: p.name, role_label: p.role_label },
        iceServers: () => getOrderCallIceServers(chatType, orderId),
        start: (offerSdp) => startOrderCall(chatType, orderId, p.user_id, offerSdp),
      });
    },
    [chatType, orderId, dial]
  );

  // ---------- เหตุการณ์จากเครื่องโทร ----------
  const onEngineEvent = useCallback(
    async (e: EngineEvent) => {
      if (await handleEngineEvent(e)) return;
      switch (e.type) {
        case 'ready':
          setEngine({ ready: true, webrtc: !!e.webrtc && !!e.calls, recorder: !!e.recorder });
          return;
        case 'recStarted':
          return;
        case 'recTick':
          if (recordingRef.current) setRecording({ seconds: e.seconds });
          return;
        case 'recDone':
          recordingRef.current = false;
          setRecording(null);
          uploadVoice(e.base64, e.ext, e.mime, e.durationMs);
          return;
        case 'playState':
          if (!e.playing) setPlayingId((cur) => (cur === e.id ? null : cur));
          return;
        case 'error':
          if (e.scope === 'rec') {
            recordingRef.current = false;
            setRecording(null);
            Alert.alert('อัดเสียงไม่ได้', 'เปิดสิทธิ์ไมโครโฟนให้แอปแล้วลองใหม่นะ');
          } else if (e.scope === 'play') {
            setPlayingId(null);
          }
          return;
      }
    },
    [handleEngineEvent, uploadVoice]
  );

  const onEngineUnavailable = useCallback(() => {
    setEngine({ ready: true, webrtc: false, recorder: false });
    recordingRef.current = false;
    setRecording(null);
  }, []);

  // =====================================================
  // รายงาน
  // =====================================================

  const openReport = useCallback(async (m: OrderChatMessage) => {
    const res = await getOrderChatReportCategories(m.sender.role);
    if (!mountedRef.current) return;
    const raw = res.success ? res.data.categories : [];
    const categories = Array.isArray(raw)
      ? raw.map((c) => ({ key: String(c.key), label: String(c.label ?? c.key) }))
      : Object.entries(raw).map(([key, label]) => ({ key, label: String(label) }));
    if (categories.length === 0) {
      Alert.alert('รายงานไม่ได้', 'ลองใหม่อีกครั้งนะ');
      return;
    }
    setReport({ message: m, categories });
  }, []);

  const submitReport = useCallback(
    async (category: string, alsoBlock: boolean) => {
      if (!chatType || !orderId || !report) return;
      const res = await reportOrderChatMessage(chatType, orderId, report.message.id, { category, also_block: alsoBlock });
      if (!mountedRef.current) return;
      setReport(null);
      Alert.alert(res.success ? 'ส่งรายงานแล้ว' : 'ส่งรายงานไม่สำเร็จ', res.success ? res.message || 'ทีมงานจะตรวจสอบโดยเร็ว' : res.message);
      if (res.success && alsoBlock) loadRoom();
    },
    [chatType, orderId, report, loadRoom]
  );

  // =====================================================
  // แสดงผล
  // =====================================================

  const others = useMemo(() => (room ? room.participants.filter((p) => !p.is_me) : []), [room]);

  const renderMessage = useCallback(
    ({ item: m }: { item: OrderChatMessage }) => {
      if (m.type === 'system' || m.type === 'call') {
        return (
          <View style={styles.systemRow}>
            <View style={[styles.systemPill, { backgroundColor: colors.inset }]}>
              {m.type === 'call' && <Icon name="phone" size={13} color={colors.textMuted} />}
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                {m.type === 'call' && m.sender.name ? `${m.sender.name} · ` : ''}
                {m.body ?? ''} · {timeOf(m.created_at)}
              </Text>
            </View>
          </View>
        );
      }
      const mine = m.is_mine;
      const fg = mine ? colors.textOnAccent : colors.text;
      return (
        <View style={[styles.msgRow, mine ? styles.rowMine : styles.rowOther]}>
          <View style={styles.msgCol}>
            {!mine && (
              <Text style={[typography.micro, { color: colors.textMuted, marginBottom: 2 }]} numberOfLines={1}>
                {m.sender.name} · {m.sender.role_label}
              </Text>
            )}
            <View
              style={[
                styles.bubble,
                mine
                  ? { backgroundColor: colors.navyFill, borderBottomRightRadius: radii.xs }
                  : { backgroundColor: colors.card, borderBottomLeftRadius: radii.xs, borderColor: colors.border, borderWidth: StyleSheet.hairlineWidth },
              ]}
            >
              {m.type === 'image' &&
                (m.media?.url ? (
                  <Pressable onPress={() => Linking.openURL(m.media!.url!).catch(() => {})} accessibilityLabel="เปิดรูป">
                    <Image source={{ uri: m.media.url }} style={styles.photo} resizeMode="cover" onError={retryMedia} />
                  </Pressable>
                ) : (
                  <Text style={[typography.bodySm, { color: fg, fontStyle: 'italic' }]}>รูปนี้ถูกลบตามระยะเวลาเก็บไฟล์แล้ว</Text>
                ))}
              {m.type === 'voice' &&
                (m.media?.url ? (
                  <Pressable
                    onPress={() => togglePlay(m)}
                    disabled={!recorderUsable}
                    style={styles.voiceRow}
                    accessibilityLabel={playingId === m.id ? 'หยุดเล่นข้อความเสียง' : 'เล่นข้อความเสียง'}
                  >
                    <Icon name={playingId === m.id ? 'pause' : 'play'} size={22} color={fg} weight="fill" />
                    <Text style={[typography.bodyStrong, { color: fg }]}>ข้อความเสียง {clock((m.media.duration_ms ?? 0) / 1000)}</Text>
                  </Pressable>
                ) : (
                  <Text style={[typography.bodySm, { color: fg, fontStyle: 'italic' }]}>ข้อความเสียงนี้ถูกลบตามระยะเวลาเก็บไฟล์แล้ว</Text>
                ))}
              {m.type === 'location' && m.location && (
                <Pressable
                  onPress={() => Linking.openURL(m.location!.maps_url).catch(() => {})}
                  style={styles.voiceRow}
                  accessibilityLabel="เปิดตำแหน่งในแผนที่"
                >
                  <Icon name="map-pin" size={20} color={fg} weight="fill" />
                  <Text style={[typography.bodyStrong, { color: fg, textDecorationLine: 'underline' }]}>เปิดตำแหน่งในแผนที่</Text>
                </Pressable>
              )}
              {!!m.body && m.type !== 'voice' && (
                <Text style={[typography.body, { color: fg, marginTop: m.type === 'image' ? spacing.xs : 0 }]}>{m.body}</Text>
              )}
            </View>
            <View style={[styles.metaRow, mine ? styles.rowMine : styles.rowOther]}>
              <Text style={[typography.micro, { color: colors.textFaint }]}>{timeOf(m.created_at)}</Text>
              {mine && m.read && <Text style={[typography.micro, { color: colors.success }]}>อ่านแล้ว</Text>}
              {!mine && !!m.sender.user_id && (
                <Pressable onPress={() => openReport(m)} hitSlop={8} accessibilityLabel="รายงานข้อความนี้">
                  <Text style={[typography.micro, { color: colors.textFaint }]}>รายงาน</Text>
                </Pressable>
              )}
            </View>
          </View>
        </View>
      );
    },
    [colors, playingId, recorderUsable, togglePlay, openReport, retryMedia]
  );

  if (!chatType || !orderId) {
    return (
      <Screen title={`แชท${orderChatNoun(chatType)}`}>
        <EmptyState icon="chat-circle-dots" title="ไม่พบห้องแชท" message="ลิงก์ไม่ถูกต้อง กลับไปเปิดจากหน้าออเดอร์อีกครั้งนะ" />
      </Screen>
    );
  }

  const subtitle = room
    ? room.participants.map((p) => (p.is_me ? `${p.role_label} (คุณ)` : `${p.role_label}: ${p.name}`)).join(' · ')
    : undefined;
  return (
    <Screen title={room ? `แชท${orderChatNoun(chatType)} ${room.order.number}` : `แชท${orderChatNoun(chatType)}`} subtitle={subtitle} scroll={false}>
      {engineAllowed && <OrderChatEngine ref={engineRef} onEvent={onEngineEvent} onUnavailable={onEngineUnavailable} />}

      {loading ? (
        <View style={styles.center}>
          <ActivityIndicator color={colors.gold} />
        </View>
      ) : loadError ? (
        <View style={styles.center}>
          <EmptyState compact icon="chat-circle-dots" title="เปิดห้องแชทไม่ได้" message={loadError} />
          <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={loadRoom} />
          <Button3D title="กลับ" size="sm" variant="ghost" onPress={() => (router.canGoBack() ? router.back() : router.replace('/orders' as never))} />
        </View>
      ) : (
        <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={insets.top + 60}>
          {/* ปุ่มโทรหาแต่ละคน */}
          {room?.calls_enabled && callsUsable && others.length > 0 && (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.callBar}>
              {others.map((p) => (
                <Pressable
                  key={p.user_id}
                  onPress={() => {
                    tapHaptic();
                    startCall(p);
                  }}
                  disabled={!p.can_call || callState.phase !== 'idle'}
                  style={[styles.callChip, { backgroundColor: withAlpha(colors.success, 0.12), opacity: p.can_call ? 1 : 0.4 }]}
                  accessibilityLabel={`โทรหา${p.role_label} ${p.name}`}
                >
                  <Icon name="phone" size={16} color={colors.success} weight="fill" />
                  <Text style={[typography.caption, { color: colors.success }]}>โทรหา{p.role_label}</Text>
                </Pressable>
              ))}
            </ScrollView>
          )}

          <FlatList
            ref={listRef}
            data={messages}
            keyExtractor={(m) => String(m.id)}
            renderItem={renderMessage}
            contentContainerStyle={styles.listContent}
            onContentSizeChange={() => {
              if (!loadingOlder) listRef.current?.scrollToEnd({ animated: false });
            }}
            ListHeaderComponent={
              hasMore ? (
                <Pressable onPress={loadOlder} style={styles.olderBtn}>
                  <Text style={[typography.caption, { color: colors.goldDeep }]}>{loadingOlder ? 'กำลังโหลด…' : 'ดูข้อความก่อนหน้า'}</Text>
                </Pressable>
              ) : null
            }
            ListEmptyComponent={
              <View style={styles.emptyBox}>
                <Text style={[typography.bodySm, { color: colors.textMuted, textAlign: 'center' }]}>
                  ยังไม่มีข้อความ ทักทายกันได้เลย{'\n'}ทุกข้อความเก็บไว้ในระบบ ทีมงานช่วยตรวจสอบได้ถ้ามีปัญหา
                </Text>
              </View>
            }
          />

          {room && !room.writable ? (
            <View style={[styles.closedBar, { backgroundColor: colors.inset, paddingBottom: insets.bottom + spacing.sm }]}>
              <Text style={[typography.bodySm, { color: colors.textMuted, textAlign: 'center' }]}>{orderChatNoun(chatType)}นี้จบแล้ว ห้องแชทเป็นแบบอ่านอย่างเดียว</Text>
            </View>
          ) : (
            <View style={[styles.composer, { backgroundColor: colors.surface, borderTopColor: colors.divider, paddingBottom: insets.bottom + spacing.sm }]}>
              {quickOpen && !!room?.quick_replies.length && (
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.quickRow} keyboardShouldPersistTaps="handled">
                  {room.quick_replies.map((q) => (
                    <Pressable key={q} onPress={() => sendQuick(q)} style={[styles.quickChip, { backgroundColor: colors.card, borderColor: colors.border }]}>
                      <Text style={[typography.caption, { color: colors.text }]}>{q}</Text>
                    </Pressable>
                  ))}
                </ScrollView>
              )}

              {recording ? (
                <View style={styles.inputRow}>
                  <View style={[styles.recDot, { backgroundColor: colors.danger }]} />
                  <Text style={[typography.bodyStrong, styles.flex, { color: colors.text }]}>
                    กำลังอัดเสียง {recording.seconds}/{room?.limits.max_voice_seconds ?? 60} วินาที
                  </Text>
                  <Button3D title="ยกเลิก" size="sm" variant="ghost" onPress={cancelRecording} />
                  <Button3D title="ส่ง" size="sm" variant="success" icon="paper-plane-tilt" onPress={stopRecording} />
                </View>
              ) : (
                <View style={styles.inputRow}>
                  <Pressable onPress={() => setQuickOpen((v) => !v)} style={styles.iconBtn} accessibilityLabel="ข้อความด่วน" hitSlop={4}>
                    <Icon name="lightning" size={22} color={colors.goldDeep} />
                  </Pressable>
                  <Pressable onPress={pickPhoto} disabled={sending} style={styles.iconBtn} accessibilityLabel="ส่งรูป" hitSlop={4}>
                    <Icon name="camera" size={22} color={colors.navy} />
                  </Pressable>
                  <Pressable onPress={sendLocation} disabled={sending} style={styles.iconBtn} accessibilityLabel="ส่งตำแหน่ง" hitSlop={4}>
                    <Icon name="map-pin" size={22} color={colors.navy} />
                  </Pressable>
                  <TextInput
                    value={text}
                    onChangeText={setText}
                    placeholder="พิมพ์ข้อความ…"
                    placeholderTextColor={colors.textFaint}
                    multiline
                    maxLength={room?.limits.max_text_length ?? 1000}
                    style={[styles.input, typography.body, { backgroundColor: colors.inset, color: colors.text, borderColor: colors.border }]}
                  />
                  {!text.trim() && recorderUsable ? (
                    <Pressable
                      onPress={startRecording}
                      disabled={sending}
                      style={[styles.sendBtn, { backgroundColor: colors.navyFill }]}
                      accessibilityLabel="อัดข้อความเสียง"
                    >
                      <Icon name="broadcast" size={20} color={palette.white} weight="bold" />
                    </Pressable>
                  ) : (
                    <Pressable
                      onPress={sendText}
                      disabled={sending || !text.trim()}
                      style={[styles.sendBtn, { backgroundColor: colors.navyFill, opacity: sending || !text.trim() ? 0.5 : 1 }]}
                      accessibilityLabel="ส่งข้อความ"
                    >
                      {sending ? <ActivityIndicator color={palette.white} size="small" /> : <Icon name="paper-plane-tilt" size={20} color={palette.white} weight="fill" />}
                    </Pressable>
                  )}
                </View>
              )}
            </View>
          )}
        </KeyboardAvoidingView>
      )}

      {/* จอสาย: เรียกเข้า / กำลังโทร / คุยอยู่ */}
      <CallPanel
        state={callState}
        about={`${orderChatNoun(callState.call?.order.type === 'service' ? 'service' : chatType)} ${callState.call?.order.number ?? room?.order.number ?? ''}`}
        usable={callsUsable}
        onAccept={accept}
        onDecline={decline}
        onHangup={() => hangup(false)}
        onToggleMute={toggleMute}
      />

      {/* รายงานข้อความ */}
      <Modal visible={!!report} transparent animationType="slide" onRequestClose={() => setReport(null)}>
        <Pressable style={[styles.sheetBackdrop, { backgroundColor: colors.overlay }]} onPress={() => setReport(null)}>
          <Pressable style={[styles.sheet, { backgroundColor: colors.card, paddingBottom: insets.bottom + spacing.lg }]} onPress={() => {}}>
            <Text style={[typography.h3, { color: colors.textStrong }]}>รายงานข้อความนี้</Text>
            <Text style={[typography.bodySm, { color: colors.textMuted, marginBottom: spacing.sm }]} numberOfLines={2}>
              {report?.message.body || 'ไฟล์แนบ'}
            </Text>
            {report?.categories.map((c) => (
              <Pressable
                key={c.key}
                onPress={() =>
                  Alert.alert('บล็อกคนนี้ด้วยไหม', 'บล็อกแล้วยังแชทเรื่องส่งของได้ แต่โทรหากันผ่านระบบไม่ได้', [
                    { text: 'ไม่บล็อก', onPress: () => submitReport(c.key, false) },
                    { text: 'บล็อกด้วย', style: 'destructive', onPress: () => submitReport(c.key, true) },
                  ])
                }
                style={[styles.reportRow, { borderColor: colors.divider }]}
              >
                <Icon name="flag" size={18} color={colors.danger} />
                <Text style={[typography.body, { color: colors.text }]}>{c.label}</Text>
              </Pressable>
            ))}
            <Button3D title="ยกเลิก" variant="ghost" onPress={() => setReport(null)} />
          </Pressable>
        </Pressable>
      </Modal>
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: spacing.md, padding: spacing.xl },
  callBar: { paddingHorizontal: spacing.screen, paddingVertical: spacing.sm, gap: spacing.sm },
  callChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    borderRadius: radii.pill,
    minHeight: 38,
  },
  listContent: { paddingHorizontal: spacing.md, paddingVertical: spacing.md, gap: spacing.sm, flexGrow: 1 },
  olderBtn: { alignItems: 'center', paddingVertical: spacing.sm },
  emptyBox: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: spacing.xxl },
  systemRow: { alignItems: 'center' },
  systemPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.xs,
    borderRadius: radii.pill,
  },
  msgRow: { flexDirection: 'row' },
  rowMine: { justifyContent: 'flex-end' },
  rowOther: { justifyContent: 'flex-start' },
  msgCol: { maxWidth: '82%' },
  bubble: { borderRadius: radii.lg, paddingHorizontal: spacing.md, paddingVertical: spacing.sm },
  photo: { width: 220, height: 220, borderRadius: radii.md, backgroundColor: palette.black },
  voiceRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, minHeight: 32 },
  metaRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginTop: 2, paddingHorizontal: spacing.xs },
  closedBar: { paddingHorizontal: spacing.lg, paddingTop: spacing.md },
  composer: { borderTopWidth: StyleSheet.hairlineWidth, paddingTop: spacing.sm, paddingHorizontal: spacing.sm },
  quickRow: { gap: spacing.sm, paddingHorizontal: spacing.xs, paddingBottom: spacing.sm },
  quickChip: { paddingHorizontal: spacing.md, paddingVertical: spacing.sm, borderRadius: radii.pill, borderWidth: StyleSheet.hairlineWidth },
  inputRow: { flexDirection: 'row', alignItems: 'flex-end', gap: spacing.xs },
  iconBtn: { width: 40, height: 44, alignItems: 'center', justifyContent: 'center' },
  input: {
    flex: 1,
    minHeight: 44,
    maxHeight: 120,
    borderRadius: radii.lg,
    borderWidth: StyleSheet.hairlineWidth,
    paddingHorizontal: spacing.md,
    paddingTop: 10,
    paddingBottom: 10,
  },
  sendBtn: { width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center' },
  recDot: { width: 12, height: 12, borderRadius: 6, marginHorizontal: spacing.sm, alignSelf: 'center' },
  sheetBackdrop: { flex: 1, justifyContent: 'flex-end' },
  sheet: { borderTopLeftRadius: radii.xxl, borderTopRightRadius: radii.xxl, padding: spacing.lg, gap: spacing.xs },
  reportRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.md,
    borderBottomWidth: StyleSheet.hairlineWidth,
    minHeight: 48,
  },
});
