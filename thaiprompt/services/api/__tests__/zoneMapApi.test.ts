/**
 * API แผนที่เขตผู้จัดการในแอป (/api/v1/zone-map) — ตัวแปลงข้อมูล + เส้นที่เรียก + แคชไฟล์แผนที่
 *
 * รัน: npx jest services/api/__tests__/zoneMapApi.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockGet = jest.fn(async (..._a: unknown[]) => ({ success: true, data: {} as any, message: 'ok', status: 200 }));
const mockDelete = jest.fn(async (..._a: unknown[]) => ({ success: true, data: { released: ['1001'] } as any, message: 'ok', status: 200 }));
const mockPost = jest.fn(async (..._a: unknown[]) => ({ success: true, data: {} as any, message: 'ok', status: 200 }));
const mockUpload = jest.fn(async (..._a: unknown[]) => ({ success: true, data: { id: 5, name: 'ทีม', color: '#3B82F6' } as any, message: 'ok', status: 200 }));

jest.mock('../client', () => {
  const actual = jest.requireActual('../client') as object;
  return {
    ...actual,
    apiGet: (...a: unknown[]) => mockGet(...a),
    apiDelete: (...a: unknown[]) => mockDelete(...a),
    apiPost: (...a: unknown[]) => mockPost(...a),
    apiUpload: (...a: unknown[]) => mockUpload(...a),
  };
});

const files: Record<string, string> = {};
jest.mock('expo-file-system/legacy', () => ({
  cacheDirectory: 'file:///cache/',
  getInfoAsync: async (f: string) => ({ exists: f in files }),
  readAsStringAsync: async (f: string) => files[f],
  writeAsStringAsync: async (f: string, s: string) => {
    files[f] = s;
  },
  deleteAsync: async (f: string) => {
    delete files[f];
  },
}));

import {
  getNearbyZones,
  getZoneMessages,
  loadZoneTopology,
  normalizeManager,
  normalizeMessage,
  normalizeNearby,
  normalizeThread,
  normalizeZoneMapData,
  releaseAmphoes,
  saveZoneOffice,
  saveZoneProfile,
  sendZoneComplaint,
} from '../zoneMapApi';

beforeEach(() => {
  mockGet.mockClear();
  mockDelete.mockClear();
  mockPost.mockClear();
  mockUpload.mockClear();
  for (const k of Object.keys(files)) delete files[k];
});

describe('ตัวแปลงข้อมูล', () => {
  it('ข้อมูลแผนที่ครบ', () => {
    const d = normalizeZoneMapData({
      me: { id: 7, keyman: true, profile: true, suggested_name: 'สมชาย', suggested_photo: 'https://x/p.jpg', unread: 3 },
      managers: [
        { id: 7, name: 'ทีมกรุงเทพ', photo: 'https://x/a.jpg', color: '#3B82F6', count: 2, provinces: ['กรุงเทพมหานคร'], office: { name: 'ออฟฟิศ', lat: '13.75', lng: 100.5 } },
      ],
      claims: { '1001': 7, '1002': '7' },
      total: 928,
      max_claims: 150,
      palette: ['#3B82F6', 'red'],
      topo_url: 'https://main.thaiprompt.online/data/thailand-zones.topo.json',
      topo_version: '1734',
    });
    expect(d.me).toEqual({ id: 7, keyman: true, nearbyOnly: false, hasProfile: true, suggestedName: 'สมชาย', suggestedPhoto: 'https://x/p.jpg', unread: 3 });
    expect(d.claims).toEqual({ '1001': 7, '1002': 7 });
    expect(d.managers[0].office).toEqual({ name: 'ออฟฟิศ', address: null, hours: null, lat: 13.75, lng: 100.5 });
    expect(d.palette).toEqual(['#3B82F6']);
    expect(d.topoVersion).toBe('1734');
  });

  it('ส่วนแบ่งจากออเดอร์ในเขต: ครบ / server รุ่นเก่าไม่ส่ง / ข้อมูลเพี้ยน', () => {
    const d = normalizeZoneMapData({
      income: { orders: 3, gp: '300.00', jobs: 2, job_pool: '8.00', pool: 61.6, paid: 61.6, central: 0, percent: 20, fee_percent: 2, approved: true, rows: [{ amp_code: '5019', label: 'อ.สารภี จ.เชียงใหม่', user_id: 7, orders: 3, gp: 300, jobs: 2, job_pool: 8, amount: 61.6 }] },
    });
    expect(d.income).toEqual({
      orders: 3, gp: 300, jobs: 2, paid: 61.6, percent: 20, feePercent: 2, approved: true,
      rows: [{ ampCode: '5019', label: 'อ.สารภี จ.เชียงใหม่', orders: 3, gp: 300, jobs: 2, amount: 61.6 }],
    });
    expect(normalizeZoneMapData({}).income).toBeNull();
    expect(normalizeZoneMapData({ income: [] }).income).toBeNull();
    // อนุมัติแล้วต้องเป็น true จริงๆ เท่านั้น · ยอดเพี้ยน/ติดลบ = 0
    expect(normalizeZoneMapData({ income: { approved: 1, paid: -5, gp: 'x', rows: [null, { amount: 'x' }] } }).income).toEqual({
      orders: 0, gp: 0, jobs: 0, paid: 0, percent: 0, feePercent: 0, approved: false,
      rows: [{ ampCode: null, label: 'เขตของคุณ', orders: 0, gp: 0, jobs: 0, amount: 0 }],
    });
  });

  it('ข้อมูลหาย/ผิดชนิด → ค่าปลอดภัย ไม่ล้ม', () => {
    const d = normalizeZoneMapData(null);
    expect(d.me.keyman).toBe(false);
    expect(d.managers).toEqual([]);
    expect(d.claims).toEqual({});
    expect(d.maxClaims).toBe(150);
    expect(d.topoUrl).toMatch(/\/data\/thailand-zones\.topo\.json$/);
    // keyman ต้องเป็น true จริงๆ เท่านั้น
    expect(normalizeZoneMapData({ me: { keyman: 'true' } }).me.keyman).toBe(false);
    // รหัสอำเภอแปลก/ผู้จองไม่ถูกต้อง ถูกทิ้ง
    expect(normalizeZoneMapData({ claims: { abc: 1, '1001': 0, '1002': 5 } }).claims).toEqual({ '1002': 5 });
    // ลิงก์แผนที่ที่ไม่ใช่ https ไม่ใช้
    expect(normalizeZoneMapData({ topo_url: 'http://evil/x.json' }).topoUrl).not.toContain('evil');
  });

  it('ผู้จัดการ: สี/รูปผิดรูป → ค่าเริ่มต้น · id ผิด → null', () => {
    expect(normalizeManager({ id: 0 })).toBeNull();
    expect(normalizeManager({ id: 2147483647, name: 'มีผู้ดูแลแล้ว', hidden: true })?.hidden).toBe(true);
    expect(normalizeManager({ id: 3 })?.hidden).toBe(false);
    const m = normalizeManager({ id: 3, color: 'javascript:1', photo: 'http://x/a.jpg', provinces: ['ก', 'ข', 'ค', 'ง'], office: { lat: 'x' } });
    expect(m).toMatchObject({ id: 3, name: 'ผู้จัดการเขต', color: '#94a3b8', photo: '', office: null });
    expect(m?.provinces).toEqual(['ก', 'ข', 'ค']);
  });

  it('ห้องแชท/ข้อความ', () => {
    expect(normalizeThread({ user_id: 4, name: '', unread: -2, manager: true })).toMatchObject({ userId: 4, name: 'สมาชิก', unread: 0, manager: true });
    expect(normalizeThread({})).toBeNull();
    expect(normalizeMessage({ id: 9, mine: 1, body: 'สวัสดี', amp: '' })).toEqual({ id: 9, mine: false, body: 'สวัสดี', amp: null, at: null });
  });
});

describe('เส้นที่เรียก', () => {
  it('ยกเลิกการจองส่ง codes ใน body ของ DELETE', async () => {
    const r = await releaseAmphoes(['1001']);
    expect(mockDelete).toHaveBeenCalledWith('/zone-map/claims', { codes: ['1001'] });
    expect(r.success && r.data).toEqual(['1001']);
  });

  it('ดึงข้อความใหม่ส่ง after เฉพาะเมื่อมี id ล่าสุด', async () => {
    mockGet.mockResolvedValueOnce({ success: true, data: { peer: { id: 4, name: 'ก', can_send: true }, messages: [{ id: 2, body: 'x' }] }, message: 'ok', status: 200 });
    const r = await getZoneMessages(4, 0);
    expect(mockGet).toHaveBeenLastCalledWith('/zone-map/chat/4', undefined);
    expect(r.success && r.data.peer.canSend).toBe(true);
    await getZoneMessages(4, 15);
    expect(mockGet).toHaveBeenLastCalledWith('/zone-map/chat/4', { after: 15 });
  });

  it('บันทึกออฟฟิศปัดพิกัด 7 ตำแหน่ง และส่งช่องว่างเป็น null', async () => {
    await saveZoneOffice({ lat: 13.123456789, lng: 100.5, name: '  ', hours: '9-18' });
    expect(mockPost).toHaveBeenCalledWith('/zone-map/office', { lat: 13.1234568, lng: 100.5, name: null, address: null, hours: '9-18' });
  });

  it('บันทึกโปรไฟล์เป็น multipart (มีรูป = แนบไฟล์)', async () => {
    const r = await saveZoneProfile({ displayName: 'ทีม', color: '#3B82F6', photoUri: 'file:///a.png' });
    expect(mockUpload).toHaveBeenCalledTimes(1);
    expect(mockUpload.mock.calls[0][0]).toBe('/zone-map/profile');
    expect(r.success && r.data?.name).toBe('ทีม');
  });
});

describe('loadZoneTopology — แคชไฟล์แผนที่ตามเวอร์ชัน', () => {
  const topo = { type: 'Topology', arcs: [], objects: {} };
  const realFetch = global.fetch;

  it('ครั้งแรกโหลดจากเว็บแล้วเก็บไฟล์ · เวอร์ชันเดิมไม่โหลดซ้ำ · เวอร์ชันใหม่โหลดใหม่', async () => {
    const fetchMock = jest.fn(async () => ({ ok: true, status: 200, text: async () => JSON.stringify(topo) }));
    (global as any).fetch = fetchMock;
    try {
      await expect(loadZoneTopology('https://x/t.json', 'v1')).resolves.toMatchObject({ type: 'Topology' });
      await Promise.resolve();
      expect(files['file:///cache/zone-map-topo-v1.json']).toBeDefined();
      await loadZoneTopology('https://x/t.json', 'v1');
      expect(fetchMock).toHaveBeenCalledTimes(1);
      await loadZoneTopology('https://x/t.json', 'v2');
      expect(fetchMock).toHaveBeenCalledTimes(2);
    } finally {
      (global as any).fetch = realFetch;
    }
  });

  it('ไฟล์แคชเสีย → ลบแล้วโหลดใหม่ · เว็บตอบ error → โยน Error', async () => {
    files['file:///cache/zone-map-topo-v3.json'] = '{broken';
    const fetchMock = jest.fn(async () => ({ ok: true, status: 200, text: async () => JSON.stringify(topo) }));
    (global as any).fetch = fetchMock;
    try {
      await expect(loadZoneTopology('https://x/t.json', 'v3')).resolves.toMatchObject({ type: 'Topology' });
      expect(fetchMock).toHaveBeenCalledTimes(1);
      (global as any).fetch = jest.fn(async () => ({ ok: false, status: 500, text: async () => '' }));
      await expect(loadZoneTopology('https://x/t.json', 'v4')).rejects.toThrow();
    } finally {
      (global as any).fetch = realFetch;
    }
  });
});

describe('ผู้จัดการเขตใกล้คุณ (คนที่จองเขตไม่ได้)', () => {
  const near = {
    status: 'ok',
    from: 'gps',
    here: '5007',
    zones: [
      { code: '5007', name: 'แม่ริม', province: 'เชียงใหม่', pro_code: '50', label: 'อ.แม่ริม จ.เชียงใหม่', km: 0, shops: 2, manager: 4 },
      { code: '5001', name: 'เมืองเชียงใหม่', province: 'เชียงใหม่', pro_code: '50', label: 'อ.เมืองเชียงใหม่ จ.เชียงใหม่', km: 14, shops: 0, manager: null },
    ],
    managers: [{ id: 4, name: 'ผจก.แม่ริม', photo: 'https://x/a.jpg', color: '#A855F7', office: null }],
  };

  it('server บอกว่าใครเห็นหน้าใกล้คุณ · รุ่นเก่าไม่ส่งมา หรือจองเขตได้ = แผนที่เต็ม', () => {
    const only = (me: object) => normalizeZoneMapData({ me: { id: 1, ...me } }).me.nearbyOnly;
    expect(only({ keyman: false, nearby_only: true })).toBe(true);
    expect(only({ keyman: false })).toBe(false);
    expect(only({ keyman: true, nearby_only: true })).toBe(false);
  });

  it('เรื่องที่ร้องเรียนได้มาจาก server และตัดแถวที่เสียออก', () => {
    const d = normalizeZoneMapData({ complaint_topics: [{ key: 'shop', label: 'ร้านค้าในพื้นที่' }, { key: '', label: 'x' }, null] });
    expect(d.complaintTopics).toEqual([{ key: 'shop', label: 'ร้านค้าในพื้นที่' }]);
    expect(normalizeZoneMapData({}).complaintTopics).toEqual([]);
  });

  it('จับคู่ผู้จัดการเขตกับเขต', () => {
    const d = normalizeNearby(near);
    if (d.status !== 'ok') throw new Error('ต้องได้เขต');
    expect(d.here).toBe('5007');
    expect(d.zones[0].manager?.name).toBe('ผจก.แม่ริม');
    expect(d.zones[1]).toEqual({ code: '5001', label: 'อ.เมืองเชียงใหม่ จ.เชียงใหม่', km: 14, shops: 0, manager: null });
  });

  it('ยังไม่รู้ที่อยู่ / นอกประเทศ / ข้อมูลเพี้ยน ไม่ทำให้หน้าล้ม', () => {
    expect(normalizeNearby({ status: 'need_place' })).toEqual({ status: 'need_place' });
    expect(normalizeNearby({ status: 'outside' })).toEqual({ status: 'outside' });
    expect(normalizeNearby(null)).toEqual({ status: 'need_place' });
    expect(normalizeNearby({ status: 'ok', zones: 'x' })).toEqual({ status: 'need_place' });
    // ผู้จัดการที่ server ไม่ส่งรายละเอียดมา = ไม่แสดงชื่อ
    const d = normalizeNearby({ ...near, here: '9999', from: '?', managers: [] });
    expect(d).toMatchObject({ status: 'ok', here: '5007', from: 'address', zones: [{ manager: null }, { manager: null }] });
  });

  it('พิกัดอยู่ใน body เท่านั้น ไม่อยู่ใน URL และไม่ละเอียดเกินจำเป็น', async () => {
    await getNearbyZones({ lat: 13.756331234, lng: 100.501765432 });
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/nearby', { lat: 13.7563, lng: 100.5018 });
    await getNearbyZones({ ampCode: '5007' });
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/nearby', { amp_code: '5007' });
    await getNearbyZones(null);
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/nearby', {});
  });

  it('ร้องเรียนตัวผู้จัดการเขต = ไม่ขอให้ส่งถึงผู้จัดการเขต แม้ติ๊กค้างไว้', async () => {
    mockPost.mockResolvedValueOnce({ success: true, data: { ticket_id: 9, ticket_number: 'TK-9', manager: null }, message: 'ok', status: 200 });
    const res = await sendZoneComplaint({ ampCode: '5007', topic: 'manager', details: '  ขอเก็บเงินนอกระบบ  ', tellManager: true });
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/complaints', {
      amp_code: '5007', topic: 'manager', details: 'ขอเก็บเงินนอกระบบ', tell_manager: false,
    });
    expect(res.success && res.data).toEqual({ ticketId: 9, ticketNumber: 'TK-9', manager: null });
    await sendZoneComplaint({ ampCode: '5007', topic: 'shop', details: 'ร้านปิดก่อนเวลา', tellManager: true });
    expect(mockPost).toHaveBeenLastCalledWith('/zone-map/complaints', expect.objectContaining({ tell_manager: true }));
  });
});
