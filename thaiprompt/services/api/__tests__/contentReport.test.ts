/**
 * แจ้งเนื้อหา + บล็อก: รูปแบบข้อมูลที่ส่ง · ซ่อนของคนที่บล็อก · บทสอนรุ่น Play
 */
import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockGet = jest.fn<(...args: unknown[]) => Promise<unknown>>();
const mockPost = jest.fn<(...args: unknown[]) => Promise<unknown>>();
jest.mock('../client', () => ({
  apiGet: (...a: unknown[]) => mockGet(...a),
  apiPost: (...a: unknown[]) => mockPost(...a),
  num: (v: unknown, d = 0) => (Number.isFinite(Number(v)) && v !== null ? Number(v) : d),
}));
jest.mock('@/services/cache', () => ({ getCache: jest.fn(), setCache: jest.fn() }));

import { FALLBACK_CONTENT_REASONS, getContentReportReasons, submitContentReport } from '../moderationApi';
import { playSafeTours, type Tour } from '../eveTourApi';
import { useBlockedUsersStore, withoutBlocked } from '@/stores/blockedUsersStore';

beforeEach(() => {
  mockGet.mockReset();
  mockPost.mockReset();
  useBlockedUsersStore.setState({ userId: null, ids: [] });
});

describe('แจ้งเนื้อหา', () => {
  it('ส่งชนิด เลข และเหตุผล แล้วอ่านเจ้าของเนื้อหากลับมา', async () => {
    mockPost.mockResolvedValue({ success: true, message: 'ok', data: { blocked: true, owner_user_id: '42' } });
    const res = await submitContentReport({ content_type: 'live_comment', content_id: 7, reason: 'spam', also_block: true });
    expect(mockPost.mock.calls[0].slice(0, 2)).toEqual([
      '/moderation/content-reports',
      { content_type: 'live_comment', content_id: 7, reason: 'spam', also_block: true },
    ]);
    expect(res).toMatchObject({ success: true, data: { blocked: true, owner_user_id: 42 } });
  });

  it('เนื้อหาไม่มีเจ้าของแล้ว = null ไม่ใช่ 0', async () => {
    mockPost.mockResolvedValue({ success: true, data: { blocked: false, owner_user_id: 0 } });
    const res = await submitContentReport({ content_type: 'product', content_id: 1, reason: 'other' });
    expect(res.success && res.data.owner_user_id).toBeNull();
  });

  it('หัวข้อที่ข้อมูลไม่ครบถูกตัดทิ้ง และชุดสำรองมีเรื่องเด็กกับของผิดกฎหมายเสมอ', async () => {
    mockGet.mockResolvedValue({ success: true, data: { reasons: [{ code: 'spam', label: 'สแปม' }, { code: '', label: 'x' }, null] } });
    const res = await getContentReportReasons();
    expect(res.success && res.data).toEqual([{ code: 'spam', label: 'สแปม' }]);
    expect(FALLBACK_CONTENT_REASONS.map((r) => r.code)).toEqual(expect.arrayContaining(['child_safety', 'illegal', 'sexual']));
  });
});

describe('ซ่อนของคนที่บล็อก', () => {
  it('ตัดเฉพาะคนที่บล็อก ไม่มีเลขผู้ใช้ = เก็บไว้', () => {
    const items = [{ id: 1, user_id: 5 }, { id: 2, user_id: 6 }, { id: 3, user_id: null }];
    expect(withoutBlocked(items, [5]).map((i) => i.id)).toEqual([2, 3]);
    expect(withoutBlocked(items, [])).toHaveLength(3);
  });

  it('รายการผูกกับบัญชี: เปลี่ยนบัญชีแล้วไม่เห็นของเดิม และผลที่มาช้าของบัญชีเก่าถูกทิ้ง', async () => {
    const store = useBlockedUsersStore.getState();
    store.add(1, 9);
    store.add(1, 9);
    expect(useBlockedUsersStore.getState().ids).toEqual([9]);

    let release: (v: unknown) => void = () => undefined;
    mockGet.mockReturnValueOnce(new Promise((r) => (release = r)));
    const slow = store.load(1);
    await store.load(null);
    release({ success: true, data: { blocks: [{ id: 1, target_user_id: 77, target_role: 'store' }] } });
    await slow;
    expect(useBlockedUsersStore.getState()).toMatchObject({ userId: null, ids: [] });
  });
});

describe('บทสอนรุ่น Play', () => {
  const tour = (id: string, bodies: string[]): Tour => ({
    id, group: 'order', groupLabel: '', title: id, summary: '', pages: ['x'],
    steps: bodies.map((body, i) => ({ id: `s${i}`, title: 't', body, target: null, action: 'info', require: false, navigates: false, optional: false })),
  });

  it('ตัดบรรทัดเรื่องเหรียญ ตัดขั้นที่เหลือว่าง และตัดบทสอนของหน้าที่ปิด', () => {
    const out = playSafeTours([
      tour('order.checkout-app', ['พร้อมเพย์\nจ่ายด้วยเหรียญ', 'ราคา TPIX']),
      tour('member.wardrobe-app', ['ตู้']),
    ]);
    expect(out).toHaveLength(1);
    expect(out[0].steps.map((s) => s.body)).toEqual(['พร้อมเพย์']);
  });
});
