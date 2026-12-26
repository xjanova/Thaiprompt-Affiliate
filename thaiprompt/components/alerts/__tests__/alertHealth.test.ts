/**
 * ตรวจเครื่องพร้อมแจ้งเตือนไหม — ต้องเตือนเมื่อเสียงจะไม่ดังจริง และไม่เตือนมั่วเมื่อพร้อมแล้ว
 *
 * รัน: npx jest components/alerts/__tests__/alertHealth.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { ALARM_KEYS } from '@/constants/voiceAlerts';
import {
  alarmKeysForRole,
  alertIssues,
  batteryHintFor,
  IMPORTANCE_DEFAULT,
  IMPORTANCE_HIGH,
  IMPORTANCE_NONE,
  type AlarmChannelState,
  type AlertHealthSnapshot,
} from '../alertHealth';

const channel = (key: AlarmChannelState['key'], patch: Partial<AlarmChannelState> = {}): AlarmChannelState => ({
  key,
  exists: true,
  importance: 7,
  hasSound: true,
  bypassDnd: true,
  ...patch,
});

const healthy = (patch: Partial<AlertHealthSnapshot> = {}): AlertHealthSnapshot => ({
  platform: 'android',
  permissionGranted: true,
  canAskAgain: true,
  tokenRegistered: true,
  groupBlocked: false,
  channels: ALARM_KEYS.map((key) => channel(key)),
  ...patch,
});

const withChannel = (key: AlarmChannelState['key'], patch: Partial<AlarmChannelState>) =>
  healthy({ channels: ALARM_KEYS.map((k) => channel(k, k === key ? patch : {})) });

const kinds = (snapshot: AlertHealthSnapshot, role: 'shop' | 'rider') => alertIssues(snapshot, role).map((i) => i.kind);

describe('alertIssues', () => {
  it('พร้อมทุกอย่าง = ไม่เตือน', () => {
    expect(alertIssues(healthy(), 'shop')).toEqual([]);
    expect(alertIssues(healthy(), 'rider')).toEqual([]);
  });

  it('ปิดสิทธิ์แจ้งเตือน = บอกเรื่องเดียว ปุ่มตามว่ายังขอได้ไหม', () => {
    const off = healthy({ permissionGranted: false, tokenRegistered: false, channels: [] });
    expect(kinds(off, 'shop')).toEqual(['permission']);
    expect(alertIssues(off, 'shop')[0].action).toBe('เปิดแจ้งเตือน');
    expect(alertIssues({ ...off, canAskAgain: false }, 'shop')[0].action).toBe('เปิดในตั้งค่าเครื่อง');
  });

  it('ปิดช่อง / ปิดเสียงช่อง / ลดความสำคัญ = เตือน พร้อมชี้ช่องที่ต้องแก้', () => {
    for (const patch of [
      { importance: IMPORTANCE_NONE },
      { hasSound: false },
      { importance: IMPORTANCE_DEFAULT },
      { exists: false, importance: IMPORTANCE_NONE, hasSound: false },
    ]) {
      const [issue] = alertIssues(withChannel('seller_order_urgent', patch), 'shop');
      expect(issue.kind).toBe('channel');
      expect(issue.channelKey).toBe('seller_order_urgent');
    }
    expect(alertIssues(withChannel('seller_new_order', { importance: IMPORTANCE_HIGH }), 'shop')).toEqual([]);
  });

  it('ช่องของอีกบทบาทเสีย ไม่เกี่ยวกับคนนี้', () => {
    expect(alertIssues(withChannel('rider_new_job', { importance: IMPORTANCE_NONE }), 'shop')).toEqual([]);
    expect(kinds(withChannel('rider_new_job', { importance: IMPORTANCE_NONE }), 'rider')).toEqual(['channel']);
  });

  it('ปิดทั้งกลุ่ม = เตือน แม้ช่องข้างในดูปกติ', () => {
    expect(kinds(healthy({ groupBlocked: true }), 'rider')).toEqual(['channel']);
  });

  it('ยังไม่ผูกกับเซิร์ฟเวอร์ = เตือน · กำลังผูกอยู่ = ยังไม่เตือน', () => {
    expect(kinds(healthy({ tokenRegistered: false }), 'shop')).toEqual(['token']);
    expect(kinds(healthy({ tokenRegistered: null }), 'shop')).toEqual([]);
  });

  it('ยังไม่ทะลุห้ามรบกวน = เรื่องรองท้ายสุด', () => {
    const noDnd = healthy({ tokenRegistered: false, channels: ALARM_KEYS.map((k) => channel(k, { bypassDnd: false })) });
    expect(kinds(noDnd, 'shop')).toEqual(['token', 'dnd']);
  });

  it('iPhone / Android รุ่นที่ไม่มีช่อง = ไม่ตรวจช่อง', () => {
    expect(alertIssues(healthy({ platform: 'ios', channels: [] }), 'shop')).toEqual([]);
    expect(alertIssues(healthy({ channels: [] }), 'shop')).toEqual([]);
    expect(alertIssues(healthy({ platform: 'other', permissionGranted: false }), 'shop')).toEqual([]);
  });

  it('ทุกช่องสำคัญมีเจ้าของบทบาท', () => {
    expect([...alarmKeysForRole('shop'), ...alarmKeysForRole('rider')].sort()).toEqual([...ALARM_KEYS].sort());
  });
});

describe('batteryHintFor', () => {
  it('ยี่ห้อที่ปิดแอปเบื้องหลังเองมีคำแนะนำ', () => {
    for (const [brand, expected] of [
      ['OPPO', 'Oppo'],
      ['vivo', 'Vivo'],
      ['Redmi', 'Xiaomi'],
      ['POCO', 'Xiaomi'],
      ['realme', 'Realme'],
      ['samsung', 'Samsung'],
      ['HONOR', 'Huawei'],
    ]) {
      expect(batteryHintFor(brand, null)?.brand).toBe(expected);
    }
  });
  it('ดูยี่ห้อก่อนผู้ผลิต · ยี่ห้ออื่น/ไม่รู้ = ไม่มีคำแนะนำ', () => {
    expect(batteryHintFor('realme', 'OPPO')?.brand).toBe('Realme');
    expect(batteryHintFor(null, 'Xiaomi')?.brand).toBe('Xiaomi');
    expect(batteryHintFor('google', 'Google')).toBeNull();
    expect(batteryHintFor(null, undefined)).toBeNull();
  });
});
