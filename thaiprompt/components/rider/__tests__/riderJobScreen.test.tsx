/**
 * หน้างานไรเดอร์แบบกดน้อย: รับงาน → แผนที่ไปร้านเปิดเอง → สแกนรับของ → ไปหาลูกค้าในการกดเดียว
 * + งานไม่ว่างแล้วเสนองานใกล้ที่สุด + เน็ตช้า/หลุด + งานถูกยกเลิก + กดรัว
 *
 * รัน: npx jest components/rider/__tests__/riderJobScreen.test.tsx
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import { Alert, Linking } from 'react-native';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('react-native-worklets', () => jest.requireActual('react-native-worklets/src/mock'));
jest.mock('react-native-reanimated', () => ({
  ...(jest.requireActual('react-native-reanimated/mock') as object),
  useReducedMotion: () => true,
}));
const mockRouter = { push: jest.fn(), back: jest.fn(), replace: jest.fn(), navigate: jest.fn() };
const mockParams: { value: Record<string, string> } = { value: {} };
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  return {
    get router() {
      return mockRouter;
    },
    useRouter: () => mockRouter,
    useIsFocused: () => true,
    useSegments: () => [],
    usePathname: () => '/rider-job-detail',
    useLocalSearchParams: () => mockParams.value,
    useFocusEffect: (cb: () => void | (() => void)) => R.useEffect(cb, [cb]),
  };
});
jest.mock('react-native-safe-area-context', () => ({
  useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }),
  SafeAreaView: ({ children }: { children: unknown }) => children,
}));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
jest.mock('@/services/notifications', () => ({ addNotificationReceivedListener: () => ({ remove: () => undefined }) }));
jest.mock('@/stores/authStore', () => {
  const state = { isAuthenticated: true, user: { id: 1 }, token: 't' };
  const useAuthStore = (pick?: (s: typeof state) => unknown) => (pick ? pick(state) : state);
  return { __esModule: true, useAuthStore: Object.assign(useAuthStore, { getState: () => state, subscribe: () => () => undefined }) };
});
jest.mock('@/hooks/useSensitiveScreen', () => ({ useSensitiveScreen: () => undefined }));
const mockKeepOn = jest.fn();
jest.mock('@/hooks/useKeepScreenOn', () => ({ useKeepScreenOn: (key: string, active: boolean) => mockKeepOn(key, active) }));
jest.mock('@/services/api', () => {
  const api = { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } };
  return { __esModule: true, default: api, apiClient: api };
});
const mockTracking = { mode: 'background' as string };
jest.mock('@/services/location', () => ({
  FRESH_FIX_MAX_AGE_MS: 30000,
  RECENT_FIX_MAX_AGE_MS: 60000,
  calculateDistance: () => 0,
  getCurrentCoords: () => Promise.resolve({ latitude: 13.7, longitude: 100.5 }),
  getJobTrackingState: () => Promise.resolve({ jobId: 7, mode: mockTracking.mode }),
  isLocationServiceEnabled: () => Promise.resolve(true),
  pingRiderLocation: () => Promise.resolve(true),
  startJobTracking: () => Promise.resolve(mockTracking.mode),
  stopJobTrackingFor: () => Promise.resolve(),
  subscribeLocationIgnored: () => () => undefined,
}));
const mockOfferBackground = jest.fn<() => Promise<boolean>>();
jest.mock('@/components/rider/useRiderPermissionFlow', () => ({
  showPreciseLocationHelp: () => undefined,
  useRiderPermissionFlow: () => ({
    element: null,
    ensureForeground: () => Promise.resolve(true),
    offerBackground: () => mockOfferBackground(),
    requestConsent: () => Promise.resolve(true),
    requirePrecise: () => Promise.resolve(true),
    permissions: null,
    refreshPermissions: () => Promise.resolve({}),
  }),
}));
jest.mock('@/components/order-chat/OrderChatButton', () => ({ OrderChatButton: () => null }));
jest.mock('@/components/moderation/PartyModerationPanel', () => ({ PartyModerationPanel: () => null }));
jest.mock('@/components/rider/JobCompleteCelebration', () => ({ JobCompleteCelebration: () => null }));
jest.mock('@/components/rider/RiderErrandCard', () => ({ RiderErrandCard: () => null }));
const mockPickupSheet: { props: any } = { props: null };
jest.mock('@/components/rider/RiderPickupScanSheet', () => ({
  RiderPickupScanSheet: (props: unknown) => {
    mockPickupSheet.props = props;
    return null;
  },
}));
const mockCustomerScanner: { props: any } = { props: null };
jest.mock('@/components/handover/QrScannerSheet', () => ({
  QrScannerSheet: (props: unknown) => {
    mockCustomerScanner.props = props;
    return null;
  },
}));

const mockApi = {
  getRiderJob: jest.fn<(id: number) => Promise<unknown>>(),
  getAvailableJobs: jest.fn<() => Promise<unknown>>(),
  acceptRiderJob: jest.fn<(id: number) => Promise<unknown>>(),
  updateRiderJobStatus: jest.fn<(id: number, status: string) => Promise<unknown>>(),
  rejectRiderJob: jest.fn<(id: number) => Promise<unknown>>(),
};
jest.mock('@/services/api/riderApi', () => ({
  getRiderJob: (id: number) => mockApi.getRiderJob(id),
  getAvailableJobs: () => mockApi.getAvailableJobs(),
  acceptRiderJob: (id: number) => mockApi.acceptRiderJob(id),
  updateRiderJobStatus: (id: number, status: string) => mockApi.updateRiderJobStatus(id, status),
  rejectRiderJob: (id: number) => mockApi.rejectRiderJob(id),
  getCurrentJob: () => Promise.resolve({ success: true, data: { has_job: false, job: null } }),
  getRiderHandover: () => Promise.resolve({ success: false, code: 'NETWORK_ERROR', message: 'เชื่อมต่อไม่ได้' }),
}));

import RiderJobDetailScreen from '@/app/rider-job-detail';
import { clearNotificationAction, rememberNotificationAction } from '@/components/alerts/notificationActions';
import { getQueuedActions, resetActionQueueForTest } from '@/services/actionQueue';

const ALLOWED: Record<string, string[]> = {
  pending: ['accept'],
  accepted: ['picking_up', 'pickup_scan', 'release'],
  picking_up: ['pickup_scan', 'release'],
  picked_up: ['delivering', 'handover_scan', 'arrival_photo', 'fail'],
  delivering: ['handover_scan', 'arrival_photo', 'fail'],
};
const job = (status: string, over: Record<string, unknown> = {}) => ({
  id: 7,
  job_number: 'RJ-7',
  job_type: 'fresh_market',
  job_type_text: 'ตลาดไทยพร้อม',
  title: 'ส่งผัก',
  items_summary: null,
  description: null,
  status,
  status_text: status,
  is_mine: status !== 'pending',
  dispatch_type: 'broadcast',
  pickup: { name: 'ร้านป้าแดง', address: 'ตลาดบางรัก', latitude: 13.7001, longitude: 100.5001, phone: '0811111111' },
  dropoff: { name: 'คุณลูกค้า', address: '88/8', latitude: 13.7402, longitude: 100.5302, phone: '0822222222' },
  distance_km: 3,
  distance_to_pickup_km: 1,
  estimated_duration_minutes: 12,
  base_fee: 30,
  distance_fee: 10,
  extra_fee: 0,
  total_fee: 40,
  platform_fee: 5,
  rider_earnings: 35,
  cod_amount: 0,
  is_cod: false,
  allowed_actions: ALLOWED[status] ?? [],
  created_at: null,
  accepted_at: null,
  completed_at: null,
  handover: { required: true },
  customer_live_location: null,
  timeline: {},
  photos: {},
  rider: { id: 1, vehicle_type: 'motorcycle' },
  ...over,
});
const ok = (data: unknown) => ({ success: true, status: 200, message: '', data });
const fail = (code: string, message = 'ไม่สำเร็จ') => ({ success: false, status: 409, code, message });

const PICKUP_MAP = encodeURIComponent('13.7001,100.5001');
const DROPOFF_MAP = encodeURIComponent('13.7402,100.5302');

let tree: TestRenderer.ReactTestRenderer | null = null;
let alertSpy: any;
let openUrl: any;

const flush = async (ms = 0) => {
  await act(async () => {
    await jest.advanceTimersByTimeAsync(ms);
  });
};
const open = async (params: Record<string, string> = { id: '7' }) => {
  mockParams.value = params;
  await act(async () => {
    tree = TestRenderer.create(<RiderJobDetailScreen />);
  });
  await flush();
};
const button = (label: string) =>
  tree!.root.findAll((n) => n.props.accessibilityLabel === label && typeof n.props.onPress === 'function' && !n.props.disabled)[0];
const press = async (label: string) => {
  const node = button(label);
  if (!node) throw new Error(`ไม่พบปุ่ม ${label}`);
  await act(async () => {
    node.props.onPress({ stopPropagation: () => undefined });
  });
  await flush();
};
const screenText = (): string => {
  const walk = (n: any): string =>
    typeof n === 'string' ? n : Array.isArray(n) ? n.map(walk).join('') : n && typeof n === 'object' ? `${walk(n.children)}\n` : '';
  return walk(tree!.toJSON());
};
const maps = (): string[] => openUrl.mock.calls.map((c: unknown[]) => String(c[0]));
const alertTitles = (): string[] => alertSpy.mock.calls.map((c: unknown[]) => String(c[0]));

beforeEach(() => {
  jest.useFakeTimers();
  mockTracking.mode = 'background';
  mockOfferBackground.mockReset().mockResolvedValue(false);
  mockKeepOn.mockReset();
  Object.values(mockRouter).forEach((fn) => fn.mockReset());
  Object.values(mockApi).forEach((fn) => fn.mockReset());
  mockApi.rejectRiderJob.mockResolvedValue(ok({}));
  alertSpy = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
  openUrl = jest.spyOn(Linking, 'openURL').mockImplementation(() => Promise.resolve(true) as never);
});
afterEach(async () => {
  await act(async () => {
    tree?.unmount();
  });
  tree = null;
  alertSpy.mockRestore();
  openUrl.mockRestore();
  jest.useRealTimers();
});

describe('หน้างานไรเดอร์', () => {
  it('แตะแจ้งเตือน → กดรับงานครั้งเดียว: แจ้งกำลังไปร้าน + แผนที่ไปร้านเปิดเอง + จอไม่ดับ', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('pending') }));
    mockApi.acceptRiderJob.mockResolvedValue(ok({ job: job('accepted') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(ok({ job: job('picking_up') }));
    await open();
    expect(mockKeepOn).toHaveBeenLastCalledWith('rider-job', false);

    await press('รับงานนี้');

    expect(mockApi.updateRiderJobStatus.mock.calls).toEqual([[7, 'picking_up']]);
    expect(maps()).toHaveLength(1);
    expect(maps()[0]).toContain(PICKUP_MAP);
    expect(maps()[0]).toContain('two-wheeler');
    expect(mockKeepOn).toHaveBeenLastCalledWith('rider-job', true);
    // กลับเข้าแอปที่ร้าน: ปุ่มหลัก = สแกน · ปุ่มรอง = เปิดแผนที่อีกครั้ง (ไม่ส่งสถานะซ้ำ)
    expect(button('สแกน QR ที่ร้าน')).toBeTruthy();
    await press('นำทางไปร้าน');
    expect(maps()).toHaveLength(2);
    expect(mockApi.updateRiderJobStatus).toHaveBeenCalledTimes(1);
  });

  it('รับจากหน้ารายการ (accepted=1) → เปิดแผนที่ให้ครั้งเดียว · เปิดงานเดิมเฉยๆ → ไม่เปิดเอง', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('accepted') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(fail('NETWORK_ERROR'));
    await open({ id: '7', accepted: '1' });
    expect(maps()).toHaveLength(1);
    await flush(45_000); // โหลดซ้ำอีก 2 รอบ งานยังเป็น accepted
    expect(maps()).toHaveLength(1);
    await act(async () => tree?.unmount());

    openUrl.mockClear();
    await open({ id: '7' });
    expect(maps()).toHaveLength(0);
  });

  it('กดรัว → ส่งสถานะและเปิดแผนที่ครั้งเดียว', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('picked_up') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(ok({ job: job('delivering') }));
    await open();
    const node = button('นำทางไปหาลูกค้า');
    await act(async () => {
      node.props.onPress({});
      node.props.onPress({});
      node.props.onPress({});
    });
    await flush();
    expect(mockApi.updateRiderJobStatus).toHaveBeenCalledTimes(1);
    expect(maps()).toHaveLength(1);
  });

  it('เน็ตช้า → เปิดแผนที่ก่อนไม่ให้รอ แล้วบอกให้กดซ้ำเมื่อบันทึกไม่สำเร็จ', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('picked_up') }));
    let finish: (v: unknown) => void = () => undefined;
    mockApi.updateRiderJobStatus.mockReturnValue(new Promise((resolve) => (finish = resolve)));
    await open();
    await press('นำทางไปหาลูกค้า');
    expect(maps()).toHaveLength(0);
    await flush(2600);
    expect(maps()).toHaveLength(1);
    expect(maps()[0]).toContain(DROPOFF_MAP);
    await act(async () => finish(fail('TIMEOUT', 'เน็ตช้า')));
    expect(alertTitles()).toEqual(['ยังแจ้งร้านและลูกค้าไม่ได้']);
    expect(button('นำทางไปหาลูกค้า')).toBeTruthy(); // กดซ้ำได้
  });

  it('งานถูกยกเลิกระหว่างนั้น → ไม่พาไปร้าน แจ้งแล้วโหลดใหม่', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('accepted') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(fail('INVALID_TRANSITION', 'งานถูกยกเลิกแล้ว'));
    await open();
    await press('นำทางไปร้าน');
    expect(maps()).toHaveLength(0);
    expect(alertTitles()).toEqual(['สถานะงานเปลี่ยนไปแล้ว']);
  });

  it('สแกนรับของสำเร็จ → กล่องแจ้งมีปุ่มไปหาลูกค้า กดครั้งเดียว = เริ่มไปส่ง + แผนที่', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('picking_up') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(ok({ job: job('delivering') }));
    await open();
    await press('สแกน QR ที่ร้าน');
    expect(mockPickupSheet.props.visible).toBe(true);

    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('picked_up') }));
    await act(async () => mockPickupSheet.props.onPickedUp('รับของเรียบร้อย นำส่งผู้รับได้เลย'));
    await flush(500);
    const buttons = alertSpy.mock.calls[0][2] as { text: string; onPress?: () => void }[];
    await act(async () => buttons.find((b) => b.text === 'นำทางไปหาลูกค้า')?.onPress?.());
    await flush();

    expect(mockApi.updateRiderJobStatus.mock.calls).toEqual([[7, 'delivering']]);
    expect(maps()[0]).toContain(DROPOFF_MAP);
  });

  it('ถึงลูกค้า: ปุ่มสแกนอยู่ท้ายจอปุ่มเดียว กดแล้วกล้องในแผงส่งมอบเปิด', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('delivering') }));
    await open();
    expect(screenText().split('สแกน QR ของลูกค้า\n').length - 1).toBe(1);
    expect(mockCustomerScanner.props.visible).toBe(false);
    await press('สแกน QR ของลูกค้า');
    expect(mockCustomerScanner.props.visible).toBe(true);
  });

  it('แตะแจ้งเตือนช้าไป → เสนองานที่ใกล้ที่สุด กดรับได้เลย แล้วพาไปร้านของงานใหม่', async () => {
    const next = { id: 9, job_number: 'RJ-9', distance_to_pickup_km: 0.5, pickup: { name: 'ร้านลุงดำ', latitude: 13.8, longitude: 100.6 } };
    mockApi.getRiderJob.mockResolvedValue(fail('NOT_YOUR_JOB', 'งานนี้ไม่ว่างแล้ว'));
    mockApi.getAvailableJobs.mockResolvedValue(
      ok({ jobs: [job('pending', { id: 8, distance_to_pickup_km: 4 }), job('pending', next)], reason: null, active_job_id: null })
    );
    mockApi.acceptRiderJob.mockResolvedValue(ok({ job: job('accepted', next) }));
    mockApi.updateRiderJobStatus.mockResolvedValue(ok({ job: job('picking_up', next) }));
    await open();
    expect(screenText()).toContain('งานนี้ไม่ว่างแล้ว');
    expect(screenText()).toContain('ร้านลุงดำ');

    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('picking_up', next) }));
    await act(async () => {
      tree!.root.findAll((n) => typeof n.props.onAccept === 'function' && n.props.job?.id === 9)[0].props.onAccept();
    });
    await flush();

    expect(mockApi.acceptRiderJob).toHaveBeenCalledWith(9);
    expect(mockApi.updateRiderJobStatus.mock.calls).toEqual([[9, 'picking_up']]);
    expect(maps()[0]).toContain(encodeURIComponent('13.8,100.6'));
    expect(screenText()).not.toContain('งานนี้ไม่ว่างแล้ว');
    expect(mockApi.getRiderJob).toHaveBeenLastCalledWith(9);
  });

  it('กดรับแล้วโดนตัดหน้า → เปลี่ยนเป็นงานใกล้ที่สุด · ไม่มีงานเหลือ → ปุ่มไปหน้ารายการ', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('pending') }));
    mockApi.acceptRiderJob.mockImplementation(() => {
      mockApi.getRiderJob.mockResolvedValue(fail('NOT_YOUR_JOB'));
      return Promise.resolve(fail('JOB_TAKEN'));
    });
    mockApi.getAvailableJobs.mockResolvedValue(ok({ jobs: [job('pending')], reason: null, active_job_id: null }));
    await open();
    await press('รับงานนี้');
    expect(maps()).toHaveLength(0);
    expect(screenText()).toContain('งานนี้ไม่ว่างแล้ว');
    await press('ดูงานอื่น'); // รายการมีแต่ใบที่เพิ่งโดนตัดหน้า → ไม่เสนอซ้ำ
    expect(mockRouter.replace).toHaveBeenCalledWith('/rider-jobs');
  });

  it('ติดตามได้แค่ตอนเปิดแอป → ถาม "ตลอดเวลา" ครั้งเดียวก่อนสลับไปแผนที่', async () => {
    mockTracking.mode = 'foreground';
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('pending') }));
    mockApi.acceptRiderJob.mockResolvedValue(ok({ job: job('accepted') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(ok({ job: job('picking_up') }));
    await open();
    await press('รับงานนี้');
    expect(maps()).toHaveLength(0);
    await flush(3000);
    expect(mockOfferBackground).toHaveBeenCalledTimes(1);
    expect(mockApi.updateRiderJobStatus).toHaveBeenCalledTimes(1);
  });
});

describe('เน็ตหลุดกับปุ่มบนแจ้งเตือน', () => {
  const offline = { success: false, status: 0, code: 'NETWORK_ERROR', message: 'ไม่มีเน็ต' };
  const plain = { handover: { required: false } };
  const steps = () => getQueuedActions().map((i) => `${i.targetId}:${i.action}`);
  beforeEach(() => {
    resetActionQueueForTest();
    clearNotificationAction();
  });

  it('ไม่มีเน็ต: ปุ่มถูกจำไว้ แผนที่เปิดเลย และกดขั้นต่อไปได้โดยไม่ส่งแซง', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('picked_up', plain) }));
    mockApi.updateRiderJobStatus.mockResolvedValue(offline);
    await open();
    await press('นำทางไปหาลูกค้า');
    expect(steps()).toEqual(['7:delivering']);
    expect(maps()[0]).toContain(DROPOFF_MAP);
    expect(alertTitles()).toEqual([]);
    expect(screenText()).toContain('ไม่มีเน็ต แต่จำไว้ให้แล้ว');
    // server ยังตอบสถานะเดิม จอต้องไม่ถอยกลับ
    await flush(45_000);
    expect(screenText()).toContain('ไม่มีเน็ต แต่จำไว้ให้แล้ว');
  });

  it('server ถึงขั้นนั้นแล้ว = เลิกรอส่ง', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('accepted') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(offline);
    await open();
    await press('นำทางไปร้าน');
    expect(steps()).toEqual(['7:picking_up']);
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('picked_up') }));
    await flush(30_000);
    expect(steps()).toEqual([]);
    expect(screenText()).not.toContain('จำไว้ให้แล้ว');
  });

  it('กด "รับงาน" บนแจ้งเตือน → รับให้ทันทีครั้งเดียว แล้วพาไปร้าน', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('pending') }));
    mockApi.acceptRiderJob.mockResolvedValue(ok({ job: job('accepted') }));
    mockApi.updateRiderJobStatus.mockResolvedValue(ok({ job: job('picking_up') }));
    rememberNotificationAction('accept', { type: 'rider_job_offer', job_id: 7 });
    await open();
    expect(mockApi.acceptRiderJob.mock.calls).toEqual([[7]]);
    expect(maps()[0]).toContain(PICKUP_MAP);
  });

  it('แตะแจ้งเตือนเฉยๆ หรือกดรับของงานอื่น = ไม่รับให้', async () => {
    mockApi.getRiderJob.mockResolvedValue(ok({ job: job('pending') }));
    rememberNotificationAction('accept', { type: 'rider_job_offer', job_id: 99 });
    await open();
    expect(mockApi.acceptRiderJob).not.toHaveBeenCalled();
    expect(button('รับงานนี้')).toBeTruthy();
  });
});
