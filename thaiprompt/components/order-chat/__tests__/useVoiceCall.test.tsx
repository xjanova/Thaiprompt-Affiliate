/**
 * 📞 ลำดับสายในแอป (ใช้ร่วมกันระหว่างแชทออเดอร์และโทรสอบถามร้าน) — เครื่องโทรและเซิร์ฟเวอร์จำลอง
 *
 * รัน: npx jest components/order-chat/__tests__/useVoiceCall.test.tsx
 */
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import { Alert } from 'react-native';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('@/components/ui', () => ({ resultHaptic: () => undefined }));
jest.mock('expo-camera', () => ({
  Camera: { getMicrophonePermissionsAsync: () => Promise.resolve({ granted: true, canAskAgain: true }) },
}));
jest.mock('../OrderChatEngine', () => ({ canUseCallEngine: () => true }));

type Reply = { success: boolean; data?: unknown; status?: number; message?: string };
const mockApi = {
  acceptOrderCall: jest.fn<(id: number, sdp: string) => Promise<Reply>>(),
  declineOrderCall: jest.fn<(id: number) => Promise<Reply>>(),
  getCallIceServers: jest.fn<(id: number) => Promise<Reply>>(),
  getOrderCall: jest.fn<(id: number, after: number) => Promise<Reply>>(),
  hangupOrderCall: jest.fn<(id: number, failed?: boolean) => Promise<Reply>>(),
  sendOrderCallCandidates: jest.fn<(id: number, list: unknown[]) => Promise<Reply>>(),
};
jest.mock('@/services/api/orderChatApi', () => ({
  acceptOrderCall: (id: number, sdp: string) => mockApi.acceptOrderCall(id, sdp),
  declineOrderCall: (id: number) => mockApi.declineOrderCall(id),
  getCallIceServers: (id: number) => mockApi.getCallIceServers(id),
  getOrderCall: (id: number, after: number) => mockApi.getOrderCall(id, after),
  hangupOrderCall: (id: number, failed?: boolean) => mockApi.hangupOrderCall(id, failed),
  sendOrderCallCandidates: (id: number, list: unknown[]) => mockApi.sendOrderCallCandidates(id, list),
}));

import { useVoiceCall } from '../useVoiceCall';
import type { OrderCall } from '@/services/api/orderChatApi';

const call = (extra: Partial<OrderCall> = {}): OrderCall => ({
  id: 7,
  status: 'ringing',
  status_text: 'กำลังเรียกสาย',
  is_caller: true,
  order: { type: 'inquiry', id: 3, number: 'ร้านป้าแดง' },
  peer: { user_id: 2, role: 'store', role_label: 'ร้านค้า', name: 'ร้านป้าแดง' },
  offer_sdp: null,
  answer_sdp: null,
  candidates: [],
  ring_expires_at: null,
  accepted_at: null,
  ended_at: null,
  end_reason: null,
  duration_seconds: 0,
  max_seconds: 1800,
  server_time: '',
  poll_ms: 1500,
  ...extra,
});
const ok = (data: unknown = null): Promise<Reply> => Promise.resolve({ success: true, data });
const ice = { ice_servers: [{ urls: ['stun:x'] }], turn: false };

const engine = { send: jest.fn<(c: { cmd: string }) => void>() };
const engineRef = { current: engine };
const onClosed = jest.fn();
type Api = ReturnType<typeof useVoiceCall>;
let api!: Api;
let tree: TestRenderer.ReactTestRenderer | null = null;
const Host = ({ leaveRinging }: { leaveRinging?: boolean }) => {
  api = useVoiceCall({ engineRef: engineRef as never, usable: true, onClosed, leaveRinging });
  return null;
};
const mount = (leaveRinging = false) =>
  act(async () => {
    tree = TestRenderer.create(<Host leaveRinging={leaveRinging} />);
  });
const commands = () => engine.send.mock.calls.map(([c]) => c.cmd);
const pass = (ms: number) => act(async () => { await jest.advanceTimersByTimeAsync(ms); });

const incoming = () => call({ is_caller: false, offer_sdp: 'OFFER', peer: { user_id: 5, role: 'buyer', role_label: 'ลูกค้า', name: 'สมชาย' } });

beforeEach(() => {
  jest.useFakeTimers();
  jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
  Object.values(mockApi).forEach((fn) => (fn as jest.Mock).mockReset().mockImplementation(() => ok()));
  mockApi.getCallIceServers.mockImplementation(() => ok(ice));
  engine.send.mockClear();
  onClosed.mockClear();
});
afterEach(async () => {
  await act(async () => tree?.unmount());
  tree = null;
  jest.useRealTimers();
  jest.restoreAllMocks();
});

describe('โทรออก', () => {
  const start = jest.fn<(sdp: string) => Promise<Reply>>();
  const dial = () =>
    act(async () => {
      await api.dial({ target: { name: 'ร้านป้าแดง', role_label: 'ร้านค้า' }, iceServers: (() => ok(ice)) as never, start: start as never });
    });

  it('ขอเสียง → เสนอสาย → ร้านรับ → คุย → วาง', async () => {
    start.mockReset().mockImplementation(() => ok(call()));
    await mount();
    await dial();
    expect(api.callState.phase).toBe('preparing');
    expect(commands()).toEqual(['stopPlay', 'start']);

    await act(async () => { await api.handleEngineEvent({ type: 'mic', ok: true }); });
    // ข้อมูลเส้นทางเน็ตที่มาก่อนเซิร์ฟเวอร์สร้างสาย ต้องไม่หาย
    await act(async () => { await api.handleEngineEvent({ type: 'candidate', candidate: { candidate: 'c1' } }); });
    await act(async () => { await api.handleEngineEvent({ type: 'offer', sdp: 'OFFER' }); });
    expect(start).toHaveBeenCalledWith('OFFER');
    expect(api.callState.phase).toBe('outgoing');
    expect(mockApi.sendOrderCallCandidates).toHaveBeenCalledWith(7, [{ candidate: 'c1' }]);

    mockApi.getOrderCall.mockImplementation(() =>
      ok(call({ status: 'accepted', answer_sdp: 'ANSWER', candidates: [{ id: 11, candidate: { candidate: 'r1' } }] }))
    );
    await pass(1500);
    expect(engine.send).toHaveBeenCalledWith({ cmd: 'remoteAnswer', sdp: 'ANSWER' });
    expect(engine.send).toHaveBeenCalledWith({ cmd: 'candidates', list: [{ candidate: 'r1' }] });
    expect(api.callState.phase).toBe('connecting');

    await act(async () => { await api.handleEngineEvent({ type: 'state', state: 'connected' }); });
    expect(api.callState.phase).toBe('active');
    await pass(1500);
    expect(mockApi.getOrderCall).toHaveBeenLastCalledWith(7, 11);

    await act(async () => { api.hangup(); });
    expect(mockApi.hangupOrderCall).toHaveBeenCalledWith(7, false);
    await pass(1800);
    expect(api.callState.phase).toBe('idle');
    expect(onClosed).toHaveBeenCalledTimes(1);
  });

  it('เซิร์ฟเวอร์ไม่ให้โทร (ร้านเพิ่งปิด) → บอกเหตุผลแล้วปิดจอสาย', async () => {
    start.mockReset().mockImplementation(() => Promise.resolve({ success: false, status: 409, message: 'ร้านปิดอยู่' }));
    await mount();
    await dial();
    await act(async () => { await api.handleEngineEvent({ type: 'offer', sdp: 'OFFER' }); });
    expect(Alert.alert).toHaveBeenCalledWith('โทรไม่สำเร็จ', 'ร้านปิดอยู่');
    expect(api.callState.phase).toBe('idle');
  });

  it('กดวางระหว่างรอเซิร์ฟเวอร์สร้างสาย → สายที่เพิ่งสร้างถูกวาง ไม่ดังค้างที่ร้าน', async () => {
    let answer!: (r: Reply) => void;
    start.mockReset().mockImplementation(() => new Promise<Reply>((resolve) => { answer = resolve; }));
    await mount();
    await dial();
    let pending!: Promise<boolean>;
    await act(async () => { pending = api.handleEngineEvent({ type: 'offer', sdp: 'OFFER' }); });
    await act(async () => { api.hangup(); });
    expect(api.callState.phase).toBe('idle');
    await act(async () => { answer({ success: true, data: call() }); await pending; });
    expect(mockApi.hangupOrderCall).toHaveBeenCalledWith(7, undefined);
    expect(api.callState.phase).toBe('idle');
  });
});

describe('รับสาย', () => {
  it('กดรับ → ส่งคำตอบ → คุย', async () => {
    mockApi.acceptOrderCall.mockImplementation(() => ok(call({ ...incoming(), status: 'accepted' })));
    await mount(true);
    await act(async () => { expect(api.receive(incoming())).toBe(true); });
    await act(async () => { await api.accept(); });
    await act(async () => { await api.handleEngineEvent({ type: 'mic', ok: true }); });
    expect(engine.send).toHaveBeenCalledWith({ cmd: 'answer', sdp: 'OFFER' });
    await act(async () => { await api.handleEngineEvent({ type: 'answer', sdp: 'ANSWER' }); });
    expect(mockApi.acceptOrderCall).toHaveBeenCalledWith(7, 'ANSWER');
    expect(api.callState.phase).toBe('connecting');
  });

  it('เครื่องอื่นรับไปแล้ว → หยุดดังโดยไม่ปฏิเสธหรือวางสายแทน', async () => {
    mockApi.getOrderCall.mockImplementation(() => ok({ ...incoming(), status: 'accepted' }));
    await mount(true);
    await act(async () => { api.receive(incoming()); });
    await pass(1500);
    expect(api.callState.phase).toBe('ended');
    expect(api.callState.call?.status_text).toBe('รับสายจากอีกเครื่องแล้ว');
    await pass(1800);
    await act(async () => tree?.unmount());
    expect(mockApi.declineOrderCall).not.toHaveBeenCalled();
    expect(mockApi.hangupOrderCall).not.toHaveBeenCalled();
  });

  it('ปิดหน้ารับสายของร้านโดยไม่กดปฏิเสธ = สายยังดังที่เครื่องอื่น · ห้องแชทออเดอร์ = ปฏิเสธ', async () => {
    await mount(true);
    await act(async () => { api.receive(incoming()); });
    await act(async () => tree?.unmount());
    expect(mockApi.declineOrderCall).not.toHaveBeenCalled();

    await mount(false);
    await act(async () => { api.receive(incoming()); });
    await act(async () => tree?.unmount());
    expect(mockApi.declineOrderCall).toHaveBeenCalledWith(7);
  });

  it('ไมค์เปิดไม่ได้ที่เครื่องนี้ → กลับไปจอรับสาย ให้เครื่องอื่นรับได้', async () => {
    await mount(true);
    await act(async () => { api.receive(incoming()); });
    await act(async () => { await api.accept(); });
    await act(async () => { await api.handleEngineEvent({ type: 'mic', ok: false }); });
    expect(api.callState.phase).toBe('incoming');
    expect(mockApi.hangupOrderCall).not.toHaveBeenCalled();
  });

  it('สายที่จบแล้วหรือสายที่ตัวเองโทรออก ไม่เปิดจอรับสาย', async () => {
    await mount(true);
    await act(async () => {
      expect(api.receive({ ...incoming(), status: 'missed' })).toBe(false);
      expect(api.receive(call())).toBe(false);
      expect(api.receive(null)).toBe(false);
    });
    expect(api.callState.phase).toBe('idle');
  });
});
