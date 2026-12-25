/**
 * หน้าเขตในแอป: คนที่จองเขตไม่ได้เห็น "ผู้จัดการเขตใกล้คุณ" · คนที่จองได้เห็นแผนที่ทั้งประเทศ
 *
 * รัน: npx jest components/zoneMap/__tests__/zoneNearbyScreen.test.tsx
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('react-native-worklets', () => jest.requireActual('react-native-worklets/src/mock'));
jest.mock('react-native-reanimated', () => ({
  ...(jest.requireActual('react-native-reanimated/mock') as object),
  useReducedMotion: () => true,
}));
const mockPush = jest.fn();
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  const router = { push: (...a: unknown[]) => mockPush(...a), back: jest.fn(), replace: jest.fn(), canGoBack: () => true };
  return {
    router,
    useRouter: () => router,
    useIsFocused: () => true,
    useSegments: () => ['zone-map'],
    usePathname: () => '/zone-map',
    useFocusEffect: (cb: () => void | (() => void)) => R.useEffect(cb, [cb]),
  };
});
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
const mockAuth = { isAuthenticated: true, user: { name: 'ทดสอบ' } };
jest.mock('@/stores/authStore', () => ({
  useAuthStore: Object.assign((sel?: (s: typeof mockAuth) => unknown) => (sel ? sel(mockAuth) : mockAuth), {
    subscribe: () => () => undefined,
    getState: () => mockAuth,
  }),
}));
jest.mock('@/services/api', () => {
  const api = { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } };
  return { __esModule: true, default: api, apiClient: api };
});
const mockOpenWebsite = jest.fn(async (..._a: unknown[]) => 'session');
jest.mock('@/components/ui/WebsiteButton', () => ({ WebsiteButton: () => null, openWebsite: (...a: unknown[]) => mockOpenWebsite(...a) }));
jest.mock('@/components/ui/LiveMap', () => ({ LiveMap: () => null, openInGoogleMaps: jest.fn(), decodePolyline: () => [] }));

type Coords = { latitude: number; longitude: number } | null;
const mockLocation = { peek: jest.fn<() => Promise<Coords>>(), request: jest.fn<(reason: string) => Promise<Coords>>() };
jest.mock('@/components/taladsod/useBuyerLocation', () => ({
  useBuyerLocation: () => ({ element: null, locating: false, ...mockLocation }),
}));

const mockGet = jest.fn<(path: string) => Promise<unknown>>();
const mockPost = jest.fn<(path: string, body: any) => Promise<unknown>>();
jest.mock('@/services/api/client', () => ({
  ...(jest.requireActual('@/services/api/client') as object),
  apiGet: (path: string) => mockGet(path),
  apiPost: (path: string, body: unknown) => mockPost(path, body),
}));
const mockLoadModel = jest.fn<() => Promise<unknown>>();
jest.mock('@/components/zoneMap/loadZoneModel', () => ({ cachedZoneModel: () => null, loadZoneModel: () => mockLoadModel() }));
const mockCanvas: { onTapAmphoe?: (a: unknown) => void } = {};
jest.mock('@/components/zoneMap/ZoneMapCanvas', () => ({
  ZoneMapCanvas: (props: { onTapAmphoe: (a: unknown) => void }) => {
    mockCanvas.onTapAmphoe = props.onTapAmphoe;
    return null;
  },
}));

import ZoneMapScreen from '@/app/zone-map/index';
import { buildZoneMapModel } from '@/utils/zoneMapGeo';

const square = (x: number) => [[x, 18], [1, 0], [0, 1], [-1, 0], [0, -1]];
const amp = (i: number, code: string, name: string) => ({
  type: 'Polygon' as const,
  arcs: [[i]],
  properties: { amp_code: code, amp_th: name, pro_code: '50', pro_th: 'เชียงใหม่', reg_royin: 'North', lat: 18.5, lon: 98.5 + i },
});
const model = buildZoneMapModel({
  type: 'Topology',
  arcs: [square(98), square(99)],
  objects: {
    amphoe: { type: 'GeometryCollection', geometries: [amp(0, '5007', 'แม่ริม'), amp(1, '5001', 'เมืองเชียงใหม่')] },
    province: { type: 'GeometryCollection', geometries: [{ type: 'Polygon', arcs: [[0]], properties: { pro_code: '50', pro_th: 'เชียงใหม่', reg_royin: 'North' } }] },
    region: { type: 'GeometryCollection', geometries: [{ type: 'MultiPolygon', arcs: [[[0]], [[1]]], properties: { reg_royin: 'North' } }] },
  },
});

const ok = (data: unknown, message = 'ok') => ({ success: true, status: 200, message, data });
const nearby = (from: string, here = '5007') => {
  const zones = [
    { code: '5007', label: 'อ.แม่ริม จ.เชียงใหม่', km: 0, shops: 2, manager: 4 },
    { code: '5001', label: 'อ.เมืองเชียงใหม่ จ.เชียงใหม่', km: 14, shops: 0, manager: null },
  ];
  return ok({
    status: 'ok',
    from,
    here,
    zones: here === '5007' ? zones : [...zones].reverse(),
    managers: [{ id: 4, name: 'ผจก.แม่ริม', photo: '', color: '#A855F7', office: null }],
  });
};
const zoneMap = (me: object, over: object = {}) =>
  ok({
    me: { id: 1, keyman: false, nearby_only: true, unread: 0, ...me },
    complaint_topics: [
      { key: 'shop', label: 'ร้านค้าในพื้นที่' },
      { key: 'manager', label: 'ผู้จัดการเขต' },
    ],
    managers: [],
    claims: {},
    ...over,
  });

let tree: TestRenderer.ReactTestRenderer | null = null;
const render = async () => {
  await act(async () => {
    tree = TestRenderer.create(<ZoneMapScreen />);
  });
  await act(async () => undefined);
  return tree as TestRenderer.ReactTestRenderer;
};
const texts = (r: TestRenderer.ReactTestRenderer): string => {
  const walk = (n: unknown): string =>
    typeof n === 'string' ? n : Array.isArray(n) ? n.map(walk).join('') : n && typeof n === 'object' ? `${walk((n as any).children)}\n` : '';
  return walk(r.toJSON());
};
const find = (r: TestRenderer.ReactTestRenderer, label: string) =>
  r.root.findAll((n) => n.props.accessibilityLabel === label && typeof n.props.onPress === 'function')[0];
const press = async (r: TestRenderer.ReactTestRenderer, label: string) => {
  const node = find(r, label);
  if (!node) throw new Error(`ไม่พบปุ่ม ${label}`);
  await act(async () => {
    await node.props.onPress({ stopPropagation: () => undefined });
  });
};
const type = async (r: TestRenderer.ReactTestRenderer, label: string, value: string) => {
  const node = r.root.findAll((n) => n.props.accessibilityLabel === label && typeof n.props.onChangeText === 'function')[0];
  await act(async () => node.props.onChangeText(value));
};

beforeEach(() => {
  jest.useFakeTimers();
  [mockPush, mockOpenWebsite, mockGet, mockPost, mockLoadModel, mockLocation.peek, mockLocation.request].forEach((fn) => fn.mockReset());
  mockOpenWebsite.mockResolvedValue('session');
  mockGet.mockResolvedValue(zoneMap({}));
  mockPost.mockResolvedValue(nearby('address'));
  mockLoadModel.mockResolvedValue(model);
  mockLocation.peek.mockResolvedValue(null);
  mockLocation.request.mockResolvedValue(null);
});
afterEach(async () => {
  await act(async () => tree?.unmount());
  tree = null;
  jest.useRealTimers();
});

describe('ใครเห็นหน้าไหน', () => {
  it('จองเขตไม่ได้ = หน้าใกล้คุณ ไม่มีแผนที่ทั้งประเทศ', async () => {
    const r = await render();
    expect(texts(r)).toContain('ผู้จัดการเขตใกล้คุณ');
    expect(texts(r)).toContain('ผจก.แม่ริม');
    expect(find(r, 'ทั้งประเทศ')).toBeUndefined();
    expect(texts(r)).not.toContain('แผนที่ผู้จัดการเขต');
  });

  it('จองเขตได้ = แผนที่ทั้งประเทศเหมือนเดิม และไม่ถามตำแหน่ง', async () => {
    mockGet.mockResolvedValue(zoneMap({ keyman: true, nearby_only: false }));
    const r = await render();
    expect(texts(r)).toContain('แผนที่ผู้จัดการเขต');
    expect(texts(r)).toContain('คุณเป็นผู้จัดการเขตได้');
    expect(mockPost).not.toHaveBeenCalled();
    expect(mockLocation.peek).not.toHaveBeenCalled();
  });

  // ช่วงเปิดให้ทุกคนจองเขต: server รวมเขตไกลเป็นแถวเดียว "มีผู้ดูแลแล้ว" (ไม่ใช่คนจริง แชทไม่ได้)
  const HIDDEN = { id: 2147483647, name: 'มีผู้ดูแลแล้ว', photo: '', color: '#64748B', count: 1, provinces: [], office: null, hidden: true };
  const openMap = async (managers: object[]) => {
    mockGet.mockResolvedValue(zoneMap({ keyman: true, nearby_only: false }, { managers, claims: { '5007': 4, '5001': HIDDEN.id } }));
    const r = await render();
    // ภาค → จังหวัด → อำเภอ
    const tap = async (code: string, times: number) => {
      for (let i = 0; i < times; i++) await act(async () => mockCanvas.onTapAmphoe?.(model.ampByCode[code]));
    };
    return { r, tap };
  };

  it('แถวที่ปิดชื่อไว้ไม่ขึ้นรายชื่อและไม่มีปุ่มแชท · ผู้จัดการเขตจริงยังแชทได้', async () => {
    const { r, tap } = await openMap([{ id: 4, name: 'ผจก.แม่ริม', color: '#A855F7', count: 1 }, HIDDEN]);
    expect(texts(r)).not.toContain('มีผู้ดูแลแล้ว');
    expect(find(r, 'แชทกับ มีผู้ดูแลแล้ว')).toBeUndefined();
    expect(find(r, 'แชทกับ ผจก.แม่ริม')).toBeDefined();

    await tap('5001', 3);
    expect(texts(r)).toContain('อ.เมืองเชียงใหม่');
    expect(texts(r)).toContain('อำเภอนี้มีผู้ดูแลแล้ว');
    expect(find(r, 'แชท')).toBeUndefined();
    expect(find(r, 'จองอำเภอนี้')).toBeUndefined();

    await tap('5007', 1);
    await press(r, 'แชท');
    expect(mockPush).toHaveBeenCalledWith({ pathname: '/zone-map/chat/[id]', params: { id: '4', amp: '5007' } });
  });

  it('มีแต่แถวที่ปิดชื่อไว้ = ไม่บอกว่ายังไม่มีผู้จัดการเขตเลย', async () => {
    const { r } = await openMap([HIDDEN]);
    expect(texts(r)).toContain('ยังไม่มีผู้จัดการเขตใกล้ที่อยู่ของคุณ');
  });
});

describe('หาเขต', () => {
  it('เคยอนุญาตตำแหน่งแล้ว = ใช้ตำแหน่งตอนนี้เลย', async () => {
    mockLocation.peek.mockResolvedValue({ latitude: 18.9, longitude: 98.9 });
    mockPost.mockResolvedValue(nearby('gps'));
    const r = await render();
    expect(mockPost).toHaveBeenCalledTimes(1);
    expect(mockPost).toHaveBeenCalledWith('/zone-map/nearby', { lat: 18.9, lng: 98.9 });
    expect(texts(r)).toContain('ตามตำแหน่งของคุณตอนนี้');
  });

  it('ไม่รู้ที่อยู่และไม่อนุญาตตำแหน่ง → เลือกอำเภอเองได้', async () => {
    mockPost.mockResolvedValueOnce(ok({ status: 'need_place' }));
    const r = await render();
    expect(mockLocation.request).not.toHaveBeenCalled();
    expect(texts(r)).toContain('บอกตำแหน่งของคุณก่อน');

    await press(r, 'ใช้ตำแหน่งตอนนี้');
    expect(mockLocation.request).toHaveBeenCalledWith('zone');
    expect(texts(r)).toContain('กดเลือกอำเภอเอง');

    mockPost.mockResolvedValueOnce(nearby('picked', '5001'));
    await press(r, 'เลือกอำเภอเอง');
    await press(r, 'เชียงใหม่');
    await press(r, 'เมืองเชียงใหม่');
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/nearby', { amp_code: '5001' });
    expect(texts(r)).toContain('เขตที่คุณเลือก');
    expect(texts(r)).toContain('เขตนี้ยังไม่มีผู้จัดการเขต');
    expect(texts(r)).not.toContain('กดเลือกอำเภอเองเพื่อ');
  });

  it('คำตอบเก่าที่มาช้าไม่ทับอำเภอที่เพิ่งเลือก', async () => {
    let late: (v: unknown) => void = () => undefined;
    mockPost.mockReturnValueOnce(new Promise((resolve) => (late = resolve)));
    const r = await render();
    mockPost.mockResolvedValueOnce(nearby('picked', '5001'));
    await press(r, 'เลือกอำเภอเอง');
    await press(r, 'เชียงใหม่');
    await press(r, 'เมืองเชียงใหม่');
    await act(async () => late(nearby('address')));
    expect(texts(r)).toContain('ตามอำเภอที่คุณเลือก');
    expect(texts(r)).not.toContain('ตามที่อยู่จัดส่งของคุณ');
  });

  it('แผนที่โหลดไม่ขึ้น รายชื่อเขตและแชทยังใช้ได้', async () => {
    mockLoadModel.mockRejectedValue(new Error('offline'));
    const r = await render();
    expect(texts(r)).toContain('โหลดแผนที่ไม่สำเร็จ ดูรายชื่อเขตด้านล่างได้ตามปกติ');
    await press(r, 'แชทกับผู้จัดการเขต');
    expect(mockPush).toHaveBeenCalledWith({ pathname: '/zone-map/chat/[id]', params: { id: '4', amp: '5007' } });
  });

  it('server ขัดข้อง = บอกเหตุผลเป็นไทยและลองใหม่ได้', async () => {
    mockPost.mockResolvedValueOnce({ success: false, status: 500, code: 'ZONE_NEARBY_FAILED', message: 'หาเขตของคุณไม่สำเร็จ กรุณาลองใหม่อีกครั้ง' });
    const r = await render();
    expect(texts(r)).toContain('หาเขตของคุณไม่สำเร็จ');
    await press(r, 'ลองใหม่');
    expect(texts(r)).toContain('ผจก.แม่ริม');
  });
});

describe('ร้องเรียน', () => {
  const DETAILS = 'ร้านปิดก่อนเวลาที่แจ้งไว้ทุกวัน';

  it('ตรวจก่อนส่ง · ส่งให้ผู้จัดการเขตด้วยเมื่อติ๊ก · ได้เลขที่เรื่องและลิงก์ติดตาม', async () => {
    const r = await render();
    await press(r, 'ร้องเรียนเรื่องในเขตนี้');
    await press(r, 'ส่งเรื่องถึงทีมงาน');
    expect(texts(r)).toContain('กรุณาเลือกเรื่องที่ร้องเรียน');
    await press(r, 'ร้านค้าในพื้นที่');
    await press(r, 'ส่งเรื่องถึงทีมงาน');
    expect(texts(r)).toContain('อย่างน้อย 10 ตัวอักษร');
    expect(mockPost).toHaveBeenCalledTimes(1);

    await type(r, 'รายละเอียด', DETAILS);
    await press(r, 'ให้ผู้จัดการเขตช่วยดูด้วย');
    mockPost.mockResolvedValueOnce(ok({ ticket_id: 9, ticket_number: 'TK-000009', manager: 'ผจก.แม่ริม' }));
    await press(r, 'ส่งเรื่องถึงทีมงาน');
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/complaints', { amp_code: '5007', topic: 'shop', details: DETAILS, tell_manager: true });
    expect(texts(r)).toContain('TK-000009');
    expect(texts(r)).toContain('ผจก.แม่ริม ได้รับเรื่องในแชทแล้ว');

    await press(r, 'ติดตามเรื่องนี้');
    await act(async () => {
      jest.advanceTimersByTime(400);
    });
    expect(mockOpenWebsite).toHaveBeenCalledWith('/user/tickets/9');
  });

  it('ร้องเรียนตัวผู้จัดการเขต = ไม่มีตัวเลือกส่งให้ผู้จัดการเขต และไม่ส่งแม้ติ๊กไว้ก่อน', async () => {
    const r = await render();
    await press(r, 'ร้องเรียนเรื่องในเขตนี้');
    await press(r, 'ร้านค้าในพื้นที่');
    await press(r, 'ให้ผู้จัดการเขตช่วยดูด้วย');
    await press(r, 'ผู้จัดการเขต');
    expect(find(r, 'ให้ผู้จัดการเขตช่วยดูด้วย')).toBeUndefined();
    expect(texts(r)).toContain('เรื่องนี้ส่งถึงทีมงานเท่านั้น ผู้จัดการเขตไม่เห็น');

    await type(r, 'รายละเอียด', 'ขอเก็บเงินนอกระบบจากร้าน');
    mockPost.mockResolvedValueOnce(ok({ ticket_id: 10, ticket_number: 'TK-000010', manager: null }));
    await press(r, 'ส่งเรื่องถึงทีมงาน');
    expect(mockPost.mock.calls.at(-1)?.[1]).toMatchObject({ topic: 'manager', tell_manager: false });
    expect(find(r, 'เปิดแชทกับผู้จัดการเขต')).toBeUndefined();
  });

  it('เปลี่ยนเขตในฟอร์ม = ยินยอมให้ผู้จัดการเขตคนเดิมไม่ติดไปด้วย', async () => {
    const r = await render();
    await press(r, 'ร้องเรียนเรื่องในเขตนี้');
    await press(r, 'ร้านค้าในพื้นที่');
    await press(r, 'ให้ผู้จัดการเขตช่วยดูด้วย');
    await press(r, 'อ.เมืองเชียงใหม่ จ.เชียงใหม่');
    await press(r, 'อ.แม่ริม จ.เชียงใหม่');
    await type(r, 'รายละเอียด', DETAILS);
    mockPost.mockResolvedValueOnce(ok({ ticket_id: 11, ticket_number: 'TK-000011', manager: null }));
    await press(r, 'ส่งเรื่องถึงทีมงาน');
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/complaints', expect.objectContaining({ amp_code: '5007', tell_manager: false }));
  });

  it('ส่งไม่สำเร็จ = ข้อความที่พิมพ์ยังอยู่ และกดซ้ำระหว่างส่งไม่ส่งสองครั้ง', async () => {
    const r = await render();
    await press(r, 'ร้องเรียนเรื่องในเขตนี้');
    await press(r, 'ร้านค้าในพื้นที่');
    await type(r, 'รายละเอียด', DETAILS);
    let answer: (v: unknown) => void = () => undefined;
    mockPost.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)));
    const send = find(r, 'ส่งเรื่องถึงทีมงาน').props.onPress;
    await act(async () => {
      send({});
      send({});
    });
    expect(mockPost).toHaveBeenCalledTimes(2); // หาเขต 1 + ร้องเรียน 1
    await act(async () => answer({ success: false, status: 0, code: 'NETWORK_ERROR', message: 'เชื่อมต่ออินเทอร์เน็ตไม่ได้' }));
    expect(texts(r)).toContain('เชื่อมต่ออินเทอร์เน็ตไม่ได้');
    expect(r.root.findAll((n) => n.props.accessibilityLabel === 'รายละเอียด' && n.props.value === DETAILS).length).toBeGreaterThan(0);
  });
});
