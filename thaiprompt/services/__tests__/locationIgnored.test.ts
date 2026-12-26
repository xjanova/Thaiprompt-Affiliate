/**
 * server ไม่ใช้ตำแหน่งที่คลาดเกิน 1 กม. → หน้างานต้องรู้ และหายเองเมื่อส่งครั้งถัดไปที่ใช้ได้
 *
 * รัน: npx jest services/__tests__/locationIgnored.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockReplies: Array<{ success: boolean; data?: Record<string, unknown> }> = [];

jest.mock('react-native', () => ({ Platform: { OS: 'android', Version: 34 } }));
jest.mock('expo-device', () => ({ modelName: 'Test' }));
jest.mock('expo-task-manager', () => ({ isTaskDefined: () => true, defineTask: () => {} }));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: async () => null, setItem: async () => {}, removeItem: async () => {} },
}));
jest.mock('expo-location', () => ({
  Accuracy: { Balanced: 3, High: 4 },
  ActivityType: {},
  getForegroundPermissionsAsync: async () => ({ status: 'granted' }),
  getCurrentPositionAsync: async () => ({ coords: { latitude: 13.7, longitude: 100.5, accuracy: 2000 }, timestamp: Date.now() }),
  hasStartedLocationUpdatesAsync: async () => false,
}));
jest.mock('@/theme/tokens', () => ({ palette: { gold400: '#000' } }));
jest.mock('../api', () => ({ stopGpsSharing: async () => ({}) }));
jest.mock('../api/riderApi', () => ({
  getCurrentJob: async () => ({ success: false }),
  sendRiderLocation: async () => mockReplies.shift() ?? { success: false },
}));

import { pingRiderPresence, stopJobTracking, subscribeLocationIgnored } from '../location';
import { ignoredReasonOf } from '../locationFix';

const reply = (extra: Record<string, unknown> = {}) => ({ success: true, data: { has_active_job: true, availability: 'busy', ...extra } });
const IGNORED = { location_ignored: true, ignored_reason: 'low_accuracy' };

describe('ignoredReasonOf', () => {
  it('ไม่มีคีย์ (server รุ่นเก่า) / false = ใช้ตามปกติ · true = บอกเหตุผล', () => {
    expect(ignoredReasonOf({})).toBeNull();
    expect(ignoredReasonOf(undefined)).toBeNull();
    expect(ignoredReasonOf({ location_ignored: false, ignored_reason: null })).toBeNull();
    expect(ignoredReasonOf(IGNORED)).toBe('low_accuracy');
    expect(ignoredReasonOf({ location_ignored: true })).toBe('low_accuracy');
  });
});

describe('subscribeLocationIgnored', () => {
  let seen: Array<string | null>;
  let off: () => void;

  beforeEach(async () => {
    off?.();
    await stopJobTracking();
    mockReplies.length = 0;
    seen = [];
    off = subscribeLocationIgnored((reason) => seen.push(reason));
  });

  const ping = async (next: (typeof mockReplies)[number]) => {
    mockReplies.push(next);
    return pingRiderPresence({ force: true });
  };

  it('ถูกเมินซ้ำ = แจ้งครั้งเดียว · ส่งไม่สำเร็จ = คงสถานะเดิม · ครั้งถัดไปที่ใช้ได้ = หาย', async () => {
    expect(await ping(reply(IGNORED))).toEqual({ availability: 'busy' });
    await ping(reply(IGNORED));
    await ping({ success: false });
    expect(seen).toEqual([null, 'low_accuracy']);

    await ping(reply({ location_ignored: false, ignored_reason: null }));
    expect(seen).toEqual([null, 'low_accuracy', null]);
  });

  it('server รุ่นเก่าไม่ส่งคีย์นี้ = ไม่เตือน · งานจบแล้ว = ล้างคำเตือน', async () => {
    await ping(reply());
    expect(seen).toEqual([null]);

    await ping(reply(IGNORED));
    await stopJobTracking();
    expect(seen).toEqual([null, 'low_accuracy', null]);
  });
});
