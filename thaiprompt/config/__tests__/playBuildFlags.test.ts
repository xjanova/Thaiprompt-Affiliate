/**
 * สวิตช์ของ build Play กับ APK บนเว็บ — ของที่นโยบาย Play ไม่ให้มีต้องปิดเองจากค่าตอน build ค่าเดียว
 */
import { describe, expect, it, jest, afterEach } from '@jest/globals';

const HIDDEN_ON_PLAY = ['DIGITAL_GIFTS_ENABLED', 'LIVE_RESTREAM_ENABLED', 'MEMBER_TREE_ENABLED', 'NETWORK_CONTENT_ENABLED'] as const;

const load = (distribution?: string) => {
  jest.resetModules();
  if (distribution === undefined) delete process.env.EXPO_PUBLIC_DISTRIBUTION;
  else process.env.EXPO_PUBLIC_DISTRIBUTION = distribution;
  // eslint-disable-next-line @typescript-eslint/no-require-imports
  return require('../appConfig') as typeof import('../appConfig');
};

afterEach(() => {
  delete process.env.EXPO_PUBLIC_DISTRIBUTION;
});

describe('สวิตช์ตามช่องทางแจกแอป', () => {
  it('build Play ปิดของดิจิทัล ส่งต่อไลฟ์ และเรื่องเครือข่ายทั้งหมด', () => {
    const { isFeatureEnabled } = load('play');
    HIDDEN_ON_PLAY.forEach((f) => expect([f, isFeatureEnabled(f)]).toEqual([f, false]));
  });

  it('APK บนเว็บยังมีครบเหมือนเดิม', () => {
    const { isFeatureEnabled } = load();
    HIDDEN_ON_PLAY.forEach((f) => expect([f, isFeatureEnabled(f)]).toEqual([f, true]));
  });
});

describe('สิทธิ์ Android', () => {
  it('ไม่ขอตำแหน่งเบื้องหลัง และกันไม่ให้ไลบรารีเติมกลับมา', () => {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    const { android, plugins } = require('../../app.json').expo;
    expect(android.permissions).not.toContain('android.permission.ACCESS_BACKGROUND_LOCATION');
    expect(android.blockedPermissions).toContain('android.permission.ACCESS_BACKGROUND_LOCATION');
    // ไรเดอร์ยังส่งตำแหน่งตอนปิดจอได้ผ่าน foreground service
    expect(android.permissions).toContain('android.permission.FOREGROUND_SERVICE_LOCATION');
    const location = plugins.find((p: unknown) => Array.isArray(p) && p[0] === 'expo-location')[1];
    expect(location.isAndroidBackgroundLocationEnabled).toBe(false);
    expect(location.isAndroidForegroundServiceEnabled).toBe(true);
  });
});
