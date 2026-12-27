/**
 * ค่าตั้งโหมดสอนน้อง Eve — เปิด/ปิดการสอน และเสียง (เก็บในเครื่อง · ค่าเริ่มต้นเปิด)
 *
 * รัน: npx jest stores/__tests__/eveTourPrefsStore.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mem: Record<string, string> = {};
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: {
    getItem: (k: string) => Promise.resolve(k in mem ? mem[k] : null),
    setItem: (k: string, v: string) => {
      mem[k] = v;
      return Promise.resolve();
    },
  },
}));

import { EVE_TOUR_AVATAR_KEY, EVE_TOUR_DOCKED_KEY, EVE_TOUR_ENABLED_KEY, EVE_TOUR_SOUND_KEY, useEveTourPrefs } from '../eveTourPrefsStore';

const reset = () => useEveTourPrefs.setState({ enabled: true, sound: true, avatar: true, docked: true, loaded: false });

beforeEach(() => {
  for (const k of Object.keys(mem)) delete mem[k];
  reset();
});

describe('useEveTourPrefs', () => {
  it('ยังไม่เคยตั้ง = เปิดทั้งการสอนและเสียง', async () => {
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState()).toMatchObject({ enabled: true, sound: true, loaded: true });
  });

  it("อ่านค่าที่ปิดไว้ ('0') — คีย์เสียงเดียวกับเว็บ", async () => {
    mem[EVE_TOUR_ENABLED_KEY] = '0';
    mem[EVE_TOUR_SOUND_KEY] = '0';
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState()).toMatchObject({ enabled: false, sound: false });
    expect(EVE_TOUR_SOUND_KEY).toBe('eve-tour-sound');
  });

  it('กดเปลี่ยนแล้วบันทึกลงเครื่อง', () => {
    useEveTourPrefs.getState().setEnabled(false);
    useEveTourPrefs.getState().setSound(false);
    expect(mem[EVE_TOUR_ENABLED_KEY]).toBe('0');
    expect(mem[EVE_TOUR_SOUND_KEY]).toBe('0');
    useEveTourPrefs.getState().setSound(true);
    expect(mem[EVE_TOUR_SOUND_KEY]).toBe('1');
  });

  it('ตัวน้อง Eve: ค่าเริ่มต้นแสดง · ซ่อนแล้วจำไว้ ไม่กระทบระบบสอนและเสียง', async () => {
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState().avatar).toBe(true);
    useEveTourPrefs.getState().setAvatar(false);
    expect(mem[EVE_TOUR_AVATAR_KEY]).toBe('0');
    reset();
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState()).toMatchObject({ enabled: true, sound: true, avatar: false });
  });

  it('ปุ่มลอย: ค่าเริ่มต้นอยู่บนหัวจอ · เลือกให้ลอยหรือปิดแล้วจำไว้ โดยระบบสอนยังเปิดอยู่', async () => {
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState().docked).toBe(true);
    useEveTourPrefs.getState().setDocked(false);
    expect(mem[EVE_TOUR_DOCKED_KEY]).toBe('0');
    reset();
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState().docked).toBe(false);
    useEveTourPrefs.getState().setDocked(true);
    expect(mem[EVE_TOUR_DOCKED_KEY]).toBe('1');
    reset();
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState()).toMatchObject({ enabled: true, sound: true, avatar: true, docked: true });
  });

  it('เรียก load ซ้ำหลังผู้ใช้กดเปลี่ยน = ไม่ทับค่าที่กด', async () => {
    mem[EVE_TOUR_SOUND_KEY] = '1';
    useEveTourPrefs.getState().setSound(false);
    await useEveTourPrefs.getState().load();
    expect(useEveTourPrefs.getState().sound).toBe(false);
  });
});
