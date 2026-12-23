/**
 * ทดสอบกติกา "ไรเดอร์กำลังเปิดรับงานอยู่ไหม" ของตัวส่งตำแหน่งกลาง (eta-2)
 *
 * รัน: npx jest components/rider/__tests__/riderPresence.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import {
  EMPTY_PRESENCE,
  PRESENCE_RECENT_MS,
  nextPresence,
  parsePresence,
  presenceFor,
  shouldPing,
  type RiderPresence,
} from '../riderPresence';

const mockStorage = new Map<string, string>();
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: {
    getItem: async (key: string) => mockStorage.get(key) ?? null,
    setItem: async (key: string, value: string) => {
      mockStorage.set(key, value);
    },
  },
}));

// eslint-disable-next-line import/first
import { useRiderPresenceStore } from '../riderPresenceStore';

const NOW = 1_800_000_000_000;
const online: RiderPresence = { userId: '7', online: true, autoOffline: false, alerted: false };

describe('nextPresence', () => {
  it('ผู้ใช้ที่ไม่เคยเปิดรับงาน: server ตอบ offline = ไม่เด้งอะไร และไม่ส่งตำแหน่ง', () => {
    const start = presenceFor(EMPTY_PRESENCE, '7');
    const next = nextPresence(start, { type: 'server', availability: 'offline', active: true });
    expect(next).toBe(start);
    expect(shouldPing(next, 0, NOW)).toBe(false);
  });

  it('เปิดรับงานไว้แล้ว server ปิดให้ → หยุดส่ง และต้องบอกไรเดอร์', () => {
    const next = nextPresence(online, { type: 'server', availability: 'offline', active: true });
    expect(next).toMatchObject({ online: false, autoOffline: true, alerted: false });
    expect(shouldPing(next, 0, NOW)).toBe(false);
  });

  it('บอกไปแล้วหนึ่งครั้ง → server ตอบ offline ซ้ำ ไม่กลับมาเด้งใหม่', () => {
    const told = nextPresence(nextPresence(online, { type: 'server', availability: 'offline' }), { type: 'alerted' });
    expect(told.alerted).toBe(true);
    expect(nextPresence(told, { type: 'server', availability: 'offline' })).toBe(told);
  });

  it('กดหยุดเอง → ไม่ใช่ระบบปิดให้ ไม่เด้งเตือน', () => {
    const off = nextPresence(online, { type: 'user_offline' });
    expect(off).toMatchObject({ online: false, autoOffline: false });
    expect(nextPresence(off, { type: 'server', availability: 'offline' }).autoOffline).toBe(false);
  });

  it('บัญชีถูกระงับ → หยุดส่งตำแหน่ง แต่ไม่ชวนกดเริ่มรับงาน', () => {
    expect(nextPresence(online, { type: 'server', availability: 'offline', active: false })).toMatchObject({
      online: false,
      autoOffline: false,
    });
  });

  it('server รุ่นเก่าไม่บอกสถานะ → ไม่เดา', () => {
    expect(nextPresence(online, { type: 'server', availability: undefined })).toBe(online);
  });
});

describe('shouldPing — จับเวลาตัวเดียว ไม่ส่งซ้ำกับหน้าอื่น', () => {
  it('หน้าอื่นเพิ่งส่งไป = ข้ามรอบนี้ · นานพอแล้ว = ส่ง', () => {
    expect(shouldPing(online, 0, NOW)).toBe(true);
    expect(shouldPing(online, NOW - 5_000, NOW)).toBe(false);
    expect(shouldPing(online, NOW - PRESENCE_RECENT_MS, NOW)).toBe(true);
  });
});

describe('parsePresence', () => {
  it('ค่าของบัญชีอื่น / ค่าเสีย / ไม่มีค่า = เริ่มใหม่', () => {
    const empty = { userId: '7', online: false, autoOffline: false, alerted: false };
    expect(parsePresence(JSON.stringify({ ...online, userId: '8' }), '7')).toEqual(empty);
    expect(parsePresence('{พัง', '7')).toEqual(empty);
    expect(parsePresence('null', '7')).toEqual(empty);
    expect(parsePresence(null, '7')).toEqual(empty);
  });

  it('ปิดแอประหว่างเปิดรับงาน → เปิดใหม่แล้วจำได้', () => {
    expect(parsePresence(JSON.stringify(online), '7')).toEqual(online);
  });
});

describe('riderPresenceStore', () => {
  beforeEach(() => {
    mockStorage.clear();
    useRiderPresenceStore.setState({ presence: EMPTY_PRESENCE, userActionAt: 0 });
  });

  it('คำตอบ server ที่ถามไว้ก่อนผู้ใช้กดหยุด = เก่า ไม่ทับ', () => {
    const { report } = useRiderPresenceStore.getState();
    report(7, { type: 'user_online' });
    const askedAt = Date.now() - 1000;
    report(7, { type: 'user_offline' });
    report(7, { type: 'server', availability: 'online', active: true }, askedAt);
    expect(useRiderPresenceStore.getState().presence).toMatchObject({ userId: '7', online: false, autoOffline: false });
  });

  it('สลับบัญชี → ไม่เอาสถานะเปิดรับงานของบัญชีเดิมไปใช้', async () => {
    const store = useRiderPresenceStore.getState();
    store.report(7, { type: 'user_online' });
    await store.hydrate('8');
    expect(useRiderPresenceStore.getState().presence).toMatchObject({ userId: '8', online: false });
  });

  it('ไม่ได้ล็อกอิน = ไม่บันทึกอะไร', () => {
    useRiderPresenceStore.getState().report(null, { type: 'user_online' });
    expect(useRiderPresenceStore.getState().presence).toBe(EMPTY_PRESENCE);
    expect(mockStorage.size).toBe(0);
  });
});
