/** รับงานเร็ว: มีตำแหน่งล่าสุดที่แม่นและไม่เก่า → ใช้เลย ไม่รอวัดใหม่ · ไม่ผ่านเงื่อนไข → วัดใหม่เหมือนเดิม */

import { beforeEach, expect, it, jest } from '@jest/globals';

type Fix = { coords: { latitude: number; longitude: number; accuracy: number | null }; timestamp: number } | null;
let mockLast: Fix = null;
const mockMeasure = jest.fn(async () => ({ coords: { latitude: 14, longitude: 101, accuracy: 8 }, timestamp: Date.now() }));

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
  getCurrentPositionAsync: () => mockMeasure(),
  getLastKnownPositionAsync: async () => mockLast,
}));
jest.mock('@/theme/tokens', () => ({ palette: { gold400: '#000' } }));
jest.mock('../api', () => ({ stopGpsSharing: async () => ({}) }));
jest.mock('../api/riderApi', () => ({ getCurrentJob: async () => ({ success: false }), sendRiderLocation: async () => ({ success: false }) }));

import { getCurrentCoords, RECENT_FIX_MAX_AGE_MS } from '../location';

const last = (ageMs: number, accuracy: number | null): Fix => ({
  coords: { latitude: 13.7, longitude: 100.5, accuracy },
  timestamp: Date.now() - ageMs,
});
const accept = () => getCurrentCoords({ accuracy: 'high', maxAgeMs: RECENT_FIX_MAX_AGE_MS, preferRecent: true });

beforeEach(() => {
  mockMeasure.mockClear();
});

it('ตำแหน่ง 20 วิก่อน คลาดเคลื่อน 15 ม. → ใช้เลย ไม่วัดใหม่', async () => {
  mockLast = last(20_000, 15);
  expect((await accept())?.latitude).toBe(13.7);
  expect(mockMeasure).not.toHaveBeenCalled();
});

it.each([
  ['เก่าเกิน 60 วิ', last(90_000, 15)],
  ['คลาดเคลื่อนเกิน 100 ม.', last(5_000, 800)],
  ['ไม่รู้ความคลาดเคลื่อน', last(5_000, null)],
  ['เครื่องไม่มีตำแหน่งล่าสุด', null],
])('%s → วัดใหม่', async (_name, value) => {
  mockLast = value;
  expect((await accept())?.latitude).toBe(14);
  expect(mockMeasure).toHaveBeenCalledTimes(1);
});

it('เรื่องอื่นที่ไม่ได้ขอ (ส่งมอบของ ปักหมุด) → วัดใหม่เสมอเหมือนเดิม', async () => {
  mockLast = last(1_000, 5);
  expect((await getCurrentCoords({ accuracy: 'high', maxAgeMs: RECENT_FIX_MAX_AGE_MS }))?.latitude).toBe(14);
});
