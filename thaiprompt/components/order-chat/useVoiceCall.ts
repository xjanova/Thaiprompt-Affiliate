/**
 * 📞 สายโทรในแอป 1 สาย (โทรออก/รับสาย) — ใช้ร่วมกันระหว่างหน้าแชทออเดอร์และหน้าโทรสอบถามร้าน
 *
 * เสียงและ WebRTC อยู่ใน OrderChatEngine (WebView ที่ซ่อนอยู่ในหน้าเดียวกัน) hook นี้คุมลำดับสายกับเซิร์ฟเวอร์:
 *   โทรออก: start → mic → offer → POST calls → โพลรอ answer
 *   รับสาย: start → mic → answer → POST accept
 * โพลสายทุก ~1.5 วิ (= heartbeat) · candidate ส่งเป็นชุดทุก 250 ms · ออกจากหน้า = วางสาย
 */

import { useCallback, useEffect, useRef, useState, type RefObject } from 'react';
import { Alert, Linking } from 'react-native';
import { Camera } from 'expo-camera';
import { resultHaptic } from '@/components/ui';
import {
  acceptOrderCall,
  declineOrderCall,
  getCallIceServers,
  getOrderCall,
  hangupOrderCall,
  sendOrderCallCandidates,
  type IceServers,
  type OrderCall,
  type OrderCallCandidate,
} from '@/services/api/orderChatApi';
import type { ApiResult } from '@/services/api/client';
import { canUseCallEngine, type EngineEvent, type OrderChatEngineHandle } from './OrderChatEngine';

export const TERMINAL_CALL_STATUSES = new Set(['ended', 'declined', 'missed', 'cancelled', 'failed']);

export type CallPhase = 'idle' | 'preparing' | 'incoming' | 'outgoing' | 'connecting' | 'active' | 'ended';

export interface CallState {
  phase: CallPhase;
  call: OrderCall | null;
  /** คนที่กำลังโทรหา (ก่อน server สร้างสาย) */
  target: { name: string; role_label: string } | null;
  muted: boolean;
  connectedAt: number | null;
}

const IDLE_CALL: CallState = { phase: 'idle', call: null, target: null, muted: false, connectedAt: null };

/** ขอสิทธิ์ไมโครโฟน (เช็คก่อนว่า build ประกาศสิทธิ์ไว้ — iOS ไม่มีคำอธิบายไมค์แล้วขอ = แอปล้ม) */
export const ensureMicrophone = async (): Promise<boolean> => {
  if (!canUseCallEngine()) return false;
  try {
    let mic = await Camera.getMicrophonePermissionsAsync();
    if (!mic.granted && mic.canAskAgain) mic = await Camera.requestMicrophonePermissionsAsync();
    if (mic.granted) return true;
    Alert.alert('ต้องการสิทธิ์ไมโครโฟน', 'เปิดสิทธิ์ไมโครโฟนให้แอปในการตั้งค่าของเครื่อง เพื่อโทรหรืออัดข้อความเสียง', [
      { text: 'ไว้ก่อน', style: 'cancel' },
      { text: 'เปิดการตั้งค่า', onPress: () => Linking.openSettings().catch(() => {}) },
    ]);
    return false;
  } catch {
    return false;
  }
};

export interface DialRequest {
  target: { name: string; role_label: string };
  iceServers: () => Promise<ApiResult<IceServers>>;
  start: (offerSdp: string) => Promise<ApiResult<OrderCall>>;
}

interface Options {
  engineRef: RefObject<OrderChatEngineHandle | null>;
  /** เครื่องโทรพร้อมใช้ (WebView โหลดแล้วและมี WebRTC) */
  usable: boolean;
  /** สายจบและจอสายปิดแล้ว */
  onClosed?: () => void;
  /**
   * ร้านรับได้หลายเครื่อง: เครื่องนี้รับไม่ได้หรือปิดหน้าไป ไม่ปฏิเสธสายแทนเครื่องอื่น
   * (กดปุ่ม "ปฏิเสธ" เองเท่านั้นที่ปฏิเสธ)
   */
  leaveRinging?: boolean;
}

export const useVoiceCall = ({ engineRef, usable, onClosed, leaveRinging = false }: Options) => {
  const [callState, setCallState] = useState<CallState>(IDLE_CALL);
  const callRef = useRef<CallState>(IDLE_CALL);
  callRef.current = callState;
  const modeRef = useRef<'outgoing' | 'incoming' | null>(null);
  const dialRef = useRef<DialRequest | null>(null);
  const outbox = useRef<OrderCallCandidate['candidate'][]>([]);
  const candidateAfter = useRef(0);
  const answerApplied = useRef(false);
  const flushTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const mountedRef = useRef(true);
  const closedRef = useRef(onClosed);
  closedRef.current = onClosed;

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      if (flushTimer.current) clearTimeout(flushTimer.current);
      // ออกจากหน้าระหว่างสาย → วางสาย (เครื่องโทรอยู่ในหน้านี้)
      const c = callRef.current;
      if (!c.call || TERMINAL_CALL_STATUSES.has(c.call.status)) return;
      if (c.phase === 'incoming') {
        if (!leaveRinging) declineOrderCall(c.call.id);
      } else {
        hangupOrderCall(c.call.id);
      }
    };
  }, [leaveRinging]);

  const flush = useCallback(() => {
    if (flushTimer.current) clearTimeout(flushTimer.current);
    flushTimer.current = null;
    const call = callRef.current.call;
    if (!call || outbox.current.length === 0) return;
    const batch = outbox.current.splice(0, 20);
    sendOrderCallCandidates(call.id, batch).then(() => {
      if (outbox.current.length) flush();
    });
  }, []);

  const reset = useCallback(() => {
    engineRef.current?.send({ cmd: 'hangup' });
    modeRef.current = null;
    dialRef.current = null;
    outbox.current = [];
    candidateAfter.current = 0;
    answerApplied.current = false;
    if (flushTimer.current) clearTimeout(flushTimer.current);
    flushTimer.current = null;
    callRef.current = IDLE_CALL;
    setCallState(IDLE_CALL);
  }, [engineRef]);

  /** ปิดจอสายทันที (ไม่มีข้อความสรุปสาย) */
  const close = useCallback(() => {
    reset();
    closedRef.current?.();
  }, [reset]);

  /** สายจบ: โชว์ผลสั้นๆ แล้วปิดจอ */
  const finish = useCallback(
    (call: OrderCall | null) => {
      engineRef.current?.send({ cmd: 'hangup' });
      setCallState((s) => ({ ...s, phase: 'ended', call: call ?? s.call }));
      setTimeout(() => {
        if (mountedRef.current) close();
      }, 1800);
    },
    [engineRef, close]
  );

  const hangup = useCallback(
    (failed = false) => {
      const c = callRef.current;
      if (c.phase === 'ended' || c.phase === 'idle') return;
      if (!c.call) {
        close();
        return;
      }
      hangupOrderCall(c.call.id, failed);
      finish({ ...c.call, status: 'ended', status_text: failed ? 'สายหลุด' : 'วางสายแล้ว' });
    },
    [close, finish]
  );

  /** สายจากเซิร์ฟเวอร์ — สายเรียกเข้าหาฉัน = เปิดจอรับสาย (true = เปิดแล้ว) */
  const receive = useCallback((c: OrderCall | null): boolean => {
    if (!c || callRef.current.call || callRef.current.phase !== 'idle') return false;
    if (c.status !== 'ringing' || c.is_caller) return false;
    modeRef.current = 'incoming';
    candidateAfter.current = 0;
    answerApplied.current = false;
    setCallState({ phase: 'incoming', call: c, target: null, muted: false, connectedAt: null });
    resultHaptic('warning');
    return true;
  }, []);

  /** โทรออก (false = ไม่ได้เริ่ม เช่น ไม่อนุญาตไมค์) */
  const dial = useCallback(
    async (request: DialRequest): Promise<boolean> => {
      if (!usable || callRef.current.phase !== 'idle') return false;
      if (!(await ensureMicrophone())) return false;
      if (!mountedRef.current || callRef.current.phase !== 'idle') return false;
      dialRef.current = request;
      const next: CallState = { phase: 'preparing', call: null, target: request.target, muted: false, connectedAt: null };
      callRef.current = next;
      setCallState(next);
      const ice = await request.iceServers();
      if (!mountedRef.current || dialRef.current !== request) return false;
      modeRef.current = 'outgoing';
      engineRef.current?.send({ cmd: 'stopPlay' });
      engineRef.current?.send({ cmd: 'start', iceServers: ice.success ? ice.data.ice_servers : [] });
      return true;
    },
    [usable, engineRef]
  );

  const accept = useCallback(async () => {
    const c = callRef.current;
    if (!c.call || c.phase !== 'incoming') return;
    const id = c.call.id;
    if (!usable || !(await ensureMicrophone())) {
      if (!leaveRinging) {
        declineOrderCall(id);
        close();
      }
      return;
    }
    // ระหว่างขอสิทธิ์ไมค์ สายอาจจบหรือเครื่องอื่นรับไปแล้ว
    if (!mountedRef.current || callRef.current.phase !== 'incoming' || callRef.current.call?.id !== id) return;
    setCallState((s) => ({ ...s, phase: 'connecting' }));
    const ice = await getCallIceServers(id);
    if (!mountedRef.current || callRef.current.call?.id !== id) return;
    engineRef.current?.send({ cmd: 'stopPlay' });
    engineRef.current?.send({ cmd: 'start', iceServers: ice.success ? ice.data.ice_servers : [] });
  }, [usable, leaveRinging, close, engineRef]);

  const decline = useCallback(() => {
    const c = callRef.current;
    if (c.call) declineOrderCall(c.call.id);
    close();
  }, [close]);

  const toggleMute = useCallback(() => {
    setCallState((s) => {
      engineRef.current?.send({ cmd: 'mute', on: !s.muted });
      return { ...s, muted: !s.muted };
    });
  }, [engineRef]);

  // โพลสาย (= heartbeat) ระหว่างมีสาย
  const callId = callState.call?.id ?? null;
  const live = callState.phase !== 'ended' && callState.phase !== 'idle';
  useEffect(() => {
    if (!callId || !live) return undefined;
    let busy = false;
    const timer = setInterval(async () => {
      if (busy) return;
      busy = true;
      const res = await getOrderCall(callId, candidateAfter.current);
      busy = false;
      const current = callRef.current;
      if (!mountedRef.current || current.call?.id !== callId || current.phase === 'ended') return;
      if (!res.success) {
        if (res.status === 404 || res.status === 409) finish(null);
        return;
      }
      const c = res.data;
      if (TERMINAL_CALL_STATUSES.has(c.status)) {
        finish(c);
        return;
      }
      // ยังไม่ได้กดรับที่เครื่องนี้ แต่สายถูกรับไปแล้ว = รับจากเครื่องอื่น → เลิกดัง
      if (current.phase === 'incoming' && c.status === 'accepted') {
        finish({ ...c, status_text: 'รับสายจากอีกเครื่องแล้ว' });
        return;
      }
      setCallState((s) => ({ ...s, call: { ...c, offer_sdp: c.offer_sdp ?? s.call?.offer_sdp ?? null } }));
      if (c.is_caller && c.answer_sdp && !answerApplied.current) {
        answerApplied.current = true;
        engineRef.current?.send({ cmd: 'remoteAnswer', sdp: c.answer_sdp });
        setCallState((s) => (s.phase === 'outgoing' ? { ...s, phase: 'connecting' } : s));
      }
      if (c.candidates.length) {
        candidateAfter.current = c.candidates[c.candidates.length - 1].id;
        engineRef.current?.send({ cmd: 'candidates', list: c.candidates.map((x) => x.candidate) });
      }
    }, Math.max(1000, callRef.current.call?.poll_ms || 1500));
    return () => clearInterval(timer);
  }, [callId, live, finish, engineRef]);

  /** เหตุการณ์จากเครื่องโทรที่เกี่ยวกับสาย (true = จัดการแล้ว · อัด/เล่นเสียงเป็นของหน้าแชท) */
  const handleEngineEvent = useCallback(
    async (e: EngineEvent): Promise<boolean> => {
      switch (e.type) {
        case 'mic': {
          if (!e.ok) {
            const c = callRef.current;
            Alert.alert('เปิดไมโครโฟนไม่ได้', 'ปิดแอปอื่นที่ใช้ไมโครโฟนอยู่ หรือเปิดสิทธิ์ไมโครโฟนในการตั้งค่าแล้วลองใหม่นะ');
            if (leaveRinging && modeRef.current === 'incoming' && c.phase === 'connecting') {
              // สายยังเรียกอยู่ที่เซิร์ฟเวอร์ — กลับไปจอรับสาย ลองใหม่หรือรับที่เครื่องอื่นได้
              engineRef.current?.send({ cmd: 'hangup' });
              setCallState((s) => ({ ...s, phase: 'incoming' }));
              return true;
            }
            if (c.call && c.phase !== 'idle') hangupOrderCall(c.call.id, true);
            close();
            return true;
          }
          if (modeRef.current === 'outgoing') {
            engineRef.current?.send({ cmd: 'offer' });
          } else if (modeRef.current === 'incoming' && callRef.current.call?.offer_sdp) {
            engineRef.current?.send({ cmd: 'answer', sdp: callRef.current.call.offer_sdp });
          }
          return true;
        }
        case 'offer': {
          const request = dialRef.current;
          if (!request) return true;
          const res = await request.start(e.sdp);
          // ผู้ใช้กดวางระหว่างรอเซิร์ฟเวอร์ → สายที่เพิ่งสร้างต้องไม่ดังค้างที่อีกฝั่ง
          if (!mountedRef.current || dialRef.current !== request) {
            if (res.success) hangupOrderCall(res.data.id);
            return true;
          }
          if (!res.success) {
            close();
            Alert.alert('โทรไม่สำเร็จ', res.message);
            return true;
          }
          callRef.current = { ...callRef.current, phase: 'outgoing', call: res.data };
          setCallState((s) => ({ ...s, phase: 'outgoing', call: res.data }));
          flush();
          return true;
        }
        case 'answer': {
          const call = callRef.current.call;
          if (!call) return true;
          const res = await acceptOrderCall(call.id, e.sdp);
          if (!mountedRef.current || callRef.current.call?.id !== call.id || callRef.current.phase === 'ended') return true;
          if (!res.success) {
            close();
            Alert.alert('รับสายไม่สำเร็จ', res.message);
            return true;
          }
          callRef.current = { ...callRef.current, phase: 'connecting', call: res.data };
          setCallState((s) => ({ ...s, phase: s.phase === 'active' ? 'active' : 'connecting', call: res.data }));
          flush();
          return true;
        }
        case 'candidate':
          outbox.current.push(e.candidate);
          if (callRef.current.call && !flushTimer.current) flushTimer.current = setTimeout(flush, 250);
          return true;
        case 'state':
          if (e.state === 'connected') {
            setCallState((s) =>
              s.phase === 'ended' || s.phase === 'idle' ? s : { ...s, phase: 'active', connectedAt: s.connectedAt ?? Date.now() }
            );
          } else if (e.state === 'failed') {
            if (callRef.current.call) hangup(true);
          }
          return true;
        case 'error': {
          if (e.scope !== 'call') return false;
          const c = callRef.current;
          if (c.phase !== 'idle') {
            if (c.call) hangupOrderCall(c.call.id, true);
            close();
            Alert.alert('โทรไม่สำเร็จ', 'เครื่องนี้เชื่อมต่อสายไม่ได้ ลองใหม่อีกครั้งนะ');
          }
          return true;
        }
        default:
          return false;
      }
    },
    [leaveRinging, close, flush, hangup, engineRef]
  );

  return { callState, receive, dial, accept, decline, hangup, toggleMute, handleEngineEvent };
};
