/**
 * ข้อความสำเร็จรูปของไรเดอร์ — กดครั้งเดียวส่ง กดซ้ำไม่รัว เน็ตหลุดลองใหม่ไม่ซ้ำ
 *
 * รัน: npx jest components/order-chat
 */

import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import React from 'react';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('react-native-worklets', () => jest.requireActual('react-native-worklets/src/mock'));
jest.mock('react-native-reanimated', () => ({ ...(jest.requireActual('react-native-reanimated/mock') as object), useReducedMotion: () => true }));
jest.mock('expo-router', () => ({ router: {}, useRouter: () => ({}), useIsFocused: () => true, useSegments: () => [], usePathname: () => '/' }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
jest.mock('@/services/api', () => {
  const api = { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } };
  return { __esModule: true, default: api, apiClient: api };
});
jest.mock('@/stores/authStore', () => ({ useAuthStore: Object.assign(() => null, { getState: () => ({}), subscribe: () => () => undefined }) }));
const mockSend = jest.fn<(...a: any[]) => Promise<unknown>>();
jest.mock('@/services/api/orderChatApi', () => ({ sendOrderChatMessage: (...a: unknown[]) => mockSend(...a) }));

import { QuickMessages } from '../QuickMessages';

const MESSAGES = [
  { label: 'ถึงแล้ว', body: 'ไรเดอร์ถึงแล้วนะ' },
  { label: 'อีก 5 นาที', body: 'อีกประมาณ 5 นาทีถึงนะ' },
];
let tree: TestRenderer.ReactTestRenderer;
const chip = (label: string) => tree.root.findAll((n) => n.props.accessibilityLabel === label && typeof n.props.onPress === 'function')[0];
const tap = (label: string) => act(async () => void chip(label).props.onPress());

beforeEach(async () => {
  jest.useFakeTimers();
  mockSend.mockReset();
  await act(async () => {
    tree = TestRenderer.create(<QuickMessages type="fresh-market" orderId={12} messages={MESSAGES} />);
  });
});
afterEach(async () => {
  await act(async () => tree.unmount());
  jest.useRealTimers();
});

it('กดครั้งเดียวส่ง แล้วกดซ้ำไม่ได้ 30 วินาที', async () => {
  mockSend.mockResolvedValue({ success: true, status: 200, message: '', data: {} });
  const press = chip('ส่งข้อความ ไรเดอร์ถึงแล้วนะ').props.onPress;
  await act(async () => {
    press();
    press();
  });
  expect(mockSend).toHaveBeenCalledTimes(1);
  expect(mockSend.mock.calls[0].slice(0, 2)).toEqual(['fresh-market', 12]);
  expect(chip('ส่งแล้ว ไรเดอร์ถึงแล้วนะ')).toBeTruthy();
  await act(async () => void (await jest.advanceTimersByTimeAsync(30_000)));
  expect(chip('ส่งข้อความ ไรเดอร์ถึงแล้วนะ')).toBeTruthy();
});

it('เน็ตหลุด → บอก และลองใหม่ด้วยรหัสเดิม', async () => {
  mockSend.mockResolvedValueOnce({ success: false, status: 0, code: 'NETWORK_ERROR', message: 'x' });
  await tap('ส่งข้อความ อีกประมาณ 5 นาทีถึงนะ');
  expect(JSON.stringify(tree.toJSON())).toContain('ไม่มีเน็ต');
  mockSend.mockResolvedValueOnce({ success: true, status: 200, message: '', data: {} });
  await tap('ส่งข้อความ อีกประมาณ 5 นาทีถึงนะ');
  expect(mockSend.mock.calls[1][2].client_uuid).toBe(mockSend.mock.calls[0][2].client_uuid);
});

it('ห้องแชทปิดแล้ว = ซ่อนปุ่ม', async () => {
  mockSend.mockResolvedValue({ success: false, status: 403, code: 'ORDER_CHAT_READ_ONLY', message: 'ปิดแล้ว' });
  await tap('ส่งข้อความ ไรเดอร์ถึงแล้วนะ');
  expect(tree.toJSON()).toBeNull();
});
