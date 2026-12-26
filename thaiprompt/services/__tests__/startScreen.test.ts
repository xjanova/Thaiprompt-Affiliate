/**
 * โหมดทำงาน — เปิดแอปมาเจอหน้างานของตัวเอง โดยไม่แย่งหน้าที่แจ้งเตือน/ลิงก์พาไป
 *
 * รัน: npx jest services/__tests__/startScreen.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockDisk = new Map<string, string>();
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: {
    getItem: (k: string) => Promise.resolve(mockDisk.get(k) ?? null),
    setItem: (k: string, v: string) => Promise.resolve(void mockDisk.set(k, v)),
  },
}));
const mockState = { url: null as string | null, tap: false, job: null as { jobId: number } | null, features: true };
jest.mock('expo-linking', () => ({
  getInitialURL: () => Promise.resolve(mockState.url),
  // รูปแบบเดียวกับของจริง: thaiprompt://rider-jobs → hostname = rider-jobs · https://x/product/1 → path = product/1
  parse: (url: string) => {
    const m = /^([a-z+-]+):\/\/([^/?]*)\/?([^?]*)/.exec(url);
    return { scheme: m?.[1] ?? null, hostname: m?.[2] || null, path: m?.[3] || null };
  },
}));
jest.mock('@/services/notifications', () => ({ hasPendingNotificationTap: () => mockState.tap }));
jest.mock('@/services/location', () => ({ getJobTrackingState: () => Promise.resolve(mockState.job) }));
jest.mock('@/config/appConfig', () => ({ isFeatureEnabled: () => mockState.features }));

type Start = typeof import('../startScreen');
type Store = typeof import('@/stores/workModeStore');
const fresh = (): Start & Store => {
  let mods: Start & Store;
  jest.isolateModules(() => {
    mods = { ...require('@/stores/workModeStore'), ...require('../startScreen') };
  });
  return mods!;
};
const save = (userId: number, mode: string, chosen = false) => mockDisk.set(`work_mode_${userId}`, JSON.stringify({ mode, chosen }));

beforeEach(() => {
  mockDisk.clear();
  Object.assign(mockState, { url: null, tap: false, job: null, features: true });
});

describe('หน้าแรกหลังเปิดแอป', () => {
  it('ลูกค้าทั่วไป / ข้อมูลเสีย = หน้าลูกค้าเหมือนเดิม', async () => {
    expect(await fresh().takeStartRoutes(1)).toEqual([]);
    mockDisk.set('work_mode_1', '{oops');
    expect(await fresh().takeStartRoutes(1)).toEqual([]);
  });

  it('ร้าน → กระดานออเดอร์ · ไรเดอร์ → หน้างาน · มีงานค้างอยู่ → เปิดงานนั้นเลย', async () => {
    save(1, 'shop');
    expect(await fresh().takeStartRoutes(1)).toEqual(['/merchant/board']);
    save(1, 'rider');
    expect(await fresh().takeStartRoutes(1)).toEqual(['/rider']);
    mockState.job = { jobId: 77 };
    expect(await fresh().takeStartRoutes(1)).toEqual(['/rider', '/rider-job-detail?id=77']);
  });

  it('ทำครั้งเดียวต่อการเปิดแอป · ออกจากระบบแล้วล็อกอินใหม่ทำอีกครั้ง', async () => {
    save(1, 'shop');
    const app = fresh();
    expect(await app.takeStartRoutes(1)).toHaveLength(1);
    expect(await app.takeStartRoutes(1)).toEqual([]);
    app.resetStartScreen();
    expect(await app.takeStartRoutes(1)).toHaveLength(1);
  });

  it('เปิดแอปจากแจ้งเตือน = ไม่แย่งหน้า และกลับมาแท็บหลักทีหลังก็ไม่เด้ง', async () => {
    save(1, 'shop');
    const app = fresh();
    app.skipStartScreen();
    expect(await app.takeStartRoutes(1)).toEqual([]);
    expect(await app.takeStartRoutes(1)).toEqual([]);

    mockState.tap = true;
    expect(await fresh().takeStartRoutes(1)).toEqual([]);
  });

  it('แตะแจ้งเตือนตอนแอปเปิดอยู่แล้ว ไม่ทำให้ล็อกอินครั้งหน้าถูกข้าม', async () => {
    save(1, 'shop');
    const app = fresh();
    await app.takeStartRoutes(1);
    app.skipStartScreen();
    app.resetStartScreen();
    expect(await app.takeStartRoutes(1)).toHaveLength(1);
  });

  it('เปิดจากวิดเจ็ต/ลิงก์ = ไม่แย่งหน้า · ลิงก์หน้าแรกเปล่าๆ = ทำตามปกติ', async () => {
    save(1, 'rider');
    for (const url of ['thaiprompt://rider-jobs', 'https://main.thaiprompt.online/product/1']) {
      mockState.url = url;
      expect(await fresh().takeStartRoutes(1)).toEqual([]);
    }
    for (const url of ['thaiprompt://', 'https://main.thaiprompt.online/', 'exp+thaiprompt://expo-development-client']) {
      mockState.url = url;
      expect(await fresh().takeStartRoutes(1)).toEqual(['/rider']);
    }
  });

  it('ปิดระบบไรเดอร์/ร้านไว้ = หน้าลูกค้า', async () => {
    save(1, 'rider');
    mockState.features = false;
    expect(await fresh().takeStartRoutes(1)).toEqual([]);
  });
});

describe('จำโหมดทำงาน', () => {
  it('เข้าหน้างานแล้วจำให้เอง ใช้หน้างานล่าสุด · แยกตามบัญชี', async () => {
    const { useWorkMode } = fresh();
    await useWorkMode.getState().visited(1, 'rider');
    await useWorkMode.getState().visited(1, 'shop');
    expect(await fresh().useWorkMode.getState().loadFor(1)).toBe('shop');
    expect(await fresh().useWorkMode.getState().loadFor(2)).toBe('customer');
  });

  it('ผู้ใช้เลือกเองแล้ว แอปไม่เปลี่ยนกลับให้', async () => {
    const { useWorkMode } = fresh();
    await useWorkMode.getState().visited(1, 'rider');
    useWorkMode.getState().choose(1, 'customer');
    await useWorkMode.getState().visited(1, 'rider');
    expect(await fresh().useWorkMode.getState().loadFor(1)).toBe('customer');
  });

  it('กดเลือกระหว่างที่กำลังอ่านจากเครื่อง = ใช้ค่าที่กด', async () => {
    save(1, 'rider');
    const { useWorkMode } = fresh();
    const loading = useWorkMode.getState().loadFor(1);
    useWorkMode.getState().choose(1, 'shop');
    expect(await loading).toBe('shop');
  });
});
