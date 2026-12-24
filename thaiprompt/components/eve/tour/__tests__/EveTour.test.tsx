/**
 * โหมดสอนน้อง Eve ทั้งตัว (Provider + จอจำลอง + การ์ดสอน) — หยุดเองเมื่อหน้าจอไม่ตรงกับขั้น
 *
 * รัน: npx jest components/eve/tour/__tests__/EveTour.test.tsx
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import { Text, View } from 'react-native';
import TestRenderer, { act } from 'react-test-renderer';

const mockRoute = { segments: ['register'] as string[], path: '/register' };
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  return {
    useSegments: () => mockRoute.segments,
    usePathname: () => mockRoute.path,
    useFocusEffect: (cb: () => void | (() => void)) => R.useEffect(cb, [cb]),
  };
});
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve() },
}));
const mockSpoken: string[] = [];
jest.mock('@/services/eveVoice', () => ({
  minReadMs: () => 1500,
  onVoicePlaying: () => () => undefined,
  stopSpeaking: () => undefined,
  speak: (t: string) => { mockSpoken.push(t); return Promise.resolve(true); },
}));
const mockStep = (id: string, target: string | null, more: object = {}) => ({
  id, title: `T-${id}`, body: `B-${id}`, target, action: 'info', require: false, navigates: false, optional: false, ...more,
});
const mockTours = [{
  id: 'reg', group: 'signup', groupLabel: '', title: 'สมัคร', summary: '', pages: ['register'],
  steps: [
    mockStep('intro', null),
    mockStep('invite', 'invite', { optional: true }),
    mockStep('name', 'name', { action: 'input', require: true }),
    mockStep('next1', 'next1', { action: 'click' }),
    mockStep('password', 'password', { action: 'input', require: true }),
  ],
}];
jest.mock('@/services/api/eveTourApi', () => ({
  loadEveTours: () => Promise.resolve(mockTours),
  toursForScreen: (tours: { pages: string[] }[], s: string) => tours.filter((t) => t.pages.includes(s)),
}));

import { useEveTourPrefs } from '@/stores/eveTourPrefsStore';
import { EveDockButton, EveTourHost, EveTourProvider, TourTarget, useEveTour } from '../EveTour';

let api: ReturnType<typeof useEveTour> = null;
const Grab = () => { api = useEveTour(); return null; };

/** จอสมัครจำลอง: phase 1 = ชื่อ + ปุ่มถัดไป · phase 2 = รหัสผ่าน */
const App = ({ phase = 1, name = '', header = false }: { phase?: number; name?: string; header?: boolean }) => (
  <EveTourProvider>
    <Grab />
    {header && <EveDockButton />}
    {phase === 1 && <TourTarget id="name" filled={!!name}><Text>name</Text></TourTarget>}
    {phase === 1 && <TourTarget id="next1"><Text>next</Text></TourTarget>}
    {phase === 2 && <TourTarget id="password" filled={false}><Text>pw</Text></TourTarget>}
    <EveTourHost />
  </EveTourProvider>
);

let r: TestRenderer.ReactTestRenderer;
const texts = () => r.root.findAllByType(Text).map((t) => [t.props.children].flat(9).join('')).join('|');
const avatars = () => r.root.findAll((n) => typeof n.type === 'string' && n.props.accessibilityLabel === 'น้อง Eve');
const wait = async (ms: number) => { for (let i = 0; i < ms; i += 100) await act(async () => { jest.advanceTimersByTime(100); }); };
const show = async (props: object = {}) => { await act(async () => { r.update(<App {...props} />); }); };
const press = async (label: string) => {
  const node = r.root.findAll((n) => typeof n.props.onPress === 'function'
    && n.findAllByType(Text).some((t) => t.props.children === label)).pop();
  if (!node) throw new Error(`ไม่มีปุ่ม ${label}: ${texts()}`);
  await act(async () => { node.props.onPress(); });
};
const tap = async (id: string, moveBy = 0) => {
  const host = r.root.findAllByType(TourTarget).find((n) => n.props.id === id)!.findAll((n) => typeof n.props.onTouchEnd === 'function')[0];
  await act(async () => {
    host.props.onTouchStart({ nativeEvent: { pageX: 10, pageY: 10 } });
    host.props.onTouchEnd({ nativeEvent: { pageX: 10, pageY: 10 + moveBy } });
  });
};
const toNext1 = async () => {
  await act(async () => { api!.start('reg'); });
  await wait(1700);
  await press('ถัดไป');
  await wait(2200);
  await show({ name: 'ก' });
  await press('ถัดไป');
  await wait(600);
};

beforeEach(async () => {
  jest.useFakeTimers();
  mockRoute.segments = ['register'];
  mockRoute.path = '/register';
  mockSpoken.length = 0;
  useEveTourPrefs.setState({ enabled: true, sound: true, avatar: true, docked: false, loaded: true });
  await act(async () => {
    r = TestRenderer.create(<App />, {
      createNodeMock: () => ({ measureInWindow: (cb: (...a: number[]) => void) => cb(10, 100, 200, 40) }),
    });
  });
  // jest ของ React Native ให้ measureInWindow เป็นตัวเปล่า → ใส่ขนาดจริงให้จุดชี้
  (View as unknown as { prototype: { measureInWindow?: unknown } }).prototype.measureInWindow =
    (cb: (...a: number[]) => void) => cb(10, 100, 200, 40);
});
afterEach(async () => {
  await act(async () => { r.unmount(); });
  jest.useRealTimers();
});

const LAUNCH = 'ให้น้อง Eve สอนการใช้งานหน้านี้';
const CLOSE = 'ปิดปุ่มลอยของน้อง Eve';
/** ปุ่มที่ผู้ใช้เห็นตามป้ายอ่านหน้าจอ (นับตัวที่กดได้ชั้นนอกสุดครั้งเดียว) */
const labelled = (label: string) => r.root.findAll(
  (n) => n.props.accessibilityLabel === label && typeof n.props.onPress === 'function', { deep: false });
const hit = async (label: string) => { await act(async () => { labelled(label)[0].props.onPress(); }); };

describe('ปิดปุ่มลอย', () => {
  it('จอมีหัว: ปิดแล้วเหลือไอคอนบนหัวอันเดียว กดแล้วเปิดแผ่นบทสอน และปิดแผ่นแล้วปุ่มลอยไม่กลับมา', async () => {
    await show({ header: true });
    expect(labelled(LAUNCH)).toHaveLength(1);   // ยังลอยอยู่ = หัวไม่มีไอคอนซ้ำ
    await hit(CLOSE);
    expect(useEveTourPrefs.getState()).toMatchObject({ docked: true, enabled: true });
    expect(labelled(CLOSE)).toHaveLength(0);
    expect(labelled(LAUNCH)).toHaveLength(1);
    expect(r.root.findByType(EveDockButton).findAll((n) => n.props.accessibilityLabel === LAUNCH).length).toBeGreaterThan(0);

    await hit(LAUNCH);
    expect(texts()).toContain('ให้น้อง Eve ลอยข้างจอเหมือนเดิม');
    await press('ปิด');
    expect(labelled(CLOSE)).toHaveLength(0);
  });

  it('จอไม่มีหัว: ยังมีแท็บชิดขอบให้กดเรียก', async () => {
    await hit(CLOSE);
    expect(labelled(LAUNCH)).toHaveLength(1);
    await hit(LAUNCH);
    expect(texts()).toContain('ให้น้อง Eve ลอยข้างจอเหมือนเดิม');
  });

  it('สอนจบแล้วปุ่มลอยไม่กลับมาเอง · กดให้ลอยเหมือนเดิมแล้วกลับมา', async () => {
    await show({ header: true });
    await hit(CLOSE);
    await act(async () => { api!.start('reg'); });
    expect(labelled(LAUNCH)).toHaveLength(0);   // ระหว่างสอนไม่มีปุ่มเรียกซ้ำ
    await act(async () => { api!.stop(); });
    expect(labelled(CLOSE)).toHaveLength(0);
    await hit(LAUNCH);
    await press('ให้น้อง Eve ลอยข้างจอเหมือนเดิม');
    expect(useEveTourPrefs.getState().docked).toBe(false);
    expect(labelled(CLOSE)).toHaveLength(1);
  });

  it('ยังอ่านค่าไม่เสร็จ = ยังไม่แสดงปุ่มลอย (ไม่โผล่แวบ)', async () => {
    await act(async () => { useEveTourPrefs.setState({ loaded: false }); });
    expect(labelled(LAUNCH)).toHaveLength(0);
  });
});

describe('เดินขั้นให้ตรงหน้าจอ', () => {
  it('ขั้น optional ที่ไม่มีบนจอไม่โผล่และไม่ถูกอ่าน · ช่องบังคับว่าง = ไปต่อไม่ได้', async () => {
    await act(async () => { api!.start('reg'); });
    expect(texts()).toContain('T-intro');
    await press('ถัดไป');   // ยังอ่านไม่จบ
    expect(texts()).toContain('T-intro');
    await wait(1700);
    await press('ถัดไป');
    await wait(2200);
    expect(texts()).toContain('T-name');
    expect(mockSpoken.join()).not.toContain('T-invite');
    await press('ถัดไป');
    expect(texts()).toContain('กรอกข้อมูลในช่องที่ไฮไลต์ก่อน');
  });

  it('แตะปุ่มแล้วฟอร์มไม่ผ่าน = อยู่ขั้นเดิม · จอไปขั้นใหม่จริง = ไปต่อ', async () => {
    await toNext1();
    expect(texts()).toContain('T-next1');
    expect(texts()).not.toContain('ถัดไป|');
    await tap('next1');
    await wait(4600);
    expect(texts()).toContain('T-next1');
    expect(texts()).toContain('หน้ายังไม่ไปต่อค่ะ');

    await tap('next1');
    await show({ phase: 2 });
    await wait(1000);
    expect(texts()).toContain('T-password');
    // ช่องชื่อไม่อยู่บนจอแล้ว → ไม่มีปุ่มย้อนกลับ
    expect(texts()).not.toContain('ย้อนกลับ');
  });

  it('เน็ตช้า จอเปลี่ยนหลังหมดเวลารอ = ไปต่อ ไม่หยุดสอน', async () => {
    await toNext1();
    await tap('next1');
    await wait(4600);
    expect(texts()).toContain('หน้ายังไม่ไปต่อค่ะ');
    await show({ phase: 2 });
    await wait(1500);
    expect(texts()).toContain('T-password');
  });

  it('ลากนิ้วเลื่อนจอผ่านปุ่ม ไม่นับว่าแตะ', async () => {
    await toNext1();
    await tap('next1', 60);
    await wait(4600);
    expect(texts()).not.toContain('หน้ายังไม่ไปต่อค่ะ');
  });
});

describe('หยุดสอนเอง', () => {
  it('ออกจากหน้าที่สอน', async () => {
    await act(async () => { api!.start('reg'); });
    mockRoute.segments = ['login'];
    mockRoute.path = '/login';
    await show();
    expect(api!.active).toBeNull();
    expect(texts()).toContain('ออกจากหน้าที่กำลังสอนแล้ว');
  });

  it('จุดที่ต้องสอนไม่อยู่บนจอ', async () => {
    await act(async () => { api!.start('reg'); });
    await show({ phase: 2 });
    await wait(1700);
    await press('ถัดไป');
    await wait(5000);
    expect(api!.active).toBeNull();
    expect(texts()).toContain('ไม่ตรงกับขั้นที่จะสอน (T-name)');
    expect(mockSpoken.some((t) => t.startsWith('T-name'))).toBe(false);
  });

  it('จุดที่กำลังสอนหายไปกลางทาง', async () => {
    await toNext1();
    await show({ phase: 3 });
    await wait(7500);
    expect(api!.active).toBeNull();
    expect(texts()).toContain('ไม่อยู่แล้วค่ะ');
    await wait(10500);
    expect(texts()).not.toContain('ไม่อยู่แล้วค่ะ');   // ปิดเอง
  });

  it('เปิดผิดหน้า = ไม่เริ่มสอนเลย', async () => {
    mockRoute.segments = ['shop'];
    mockRoute.path = '/shop';
    await show();
    let ok = true;
    await act(async () => { ok = api!.start('reg'); });
    expect(ok).toBe(false);
    expect(api!.active).toBeNull();
  });
});

describe('ตัวน้อง Eve', () => {
  it('เปิดปิดการแสดงได้ ทั้งบนปุ่มและการ์ดสอน', async () => {
    expect(avatars()).toHaveLength(1);
    await act(async () => { api!.start('reg'); });
    expect(avatars()).toHaveLength(1);
    await act(async () => { useEveTourPrefs.getState().setAvatar(false); });
    expect(avatars()).toHaveLength(0);
    expect(texts()).toContain('T-intro');
  });
});
