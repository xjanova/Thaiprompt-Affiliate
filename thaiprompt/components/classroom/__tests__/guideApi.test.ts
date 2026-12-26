/**
 * ทดสอบตัวแปลงข้อมูลคู่มือใช้งาน — ภาพ https เท่านั้น · กรอบชี้ (% ของภาพ) · ความคืบหน้า · path เว็บ
 *
 * รัน: npx jest components/classroom/__tests__/guideApi.test.ts
 */

import { describe, expect, it, jest } from '@jest/globals';

// ใช้ความจำในหน่วยความจำแทน AsyncStorage จริง (เทสต์ความคืบหน้า)
jest.mock('@react-native-async-storage/async-storage', () => {
  const store = new Map<string, string>();
  return {
    __esModule: true,
    default: {
      getItem: async (k: string) => (store.has(k) ? (store.get(k) as string) : null),
      setItem: async (k: string, v: string) => {
        store.set(k, v);
      },
    },
  };
});

import {
  loadGuideProgress,
  saveGuideProgress,
  guideProgressPct,
  guideWebPath,
  normalizeGuideDetail,
  normalizeGuideMark,
  normalizeGuideStep,
  normalizeGuideSummary,
  safeGuideImage,
} from '../guideApi';

describe('safeGuideImage', () => {
  it('รับเฉพาะ https', () => {
    expect(safeGuideImage('https://main.thaiprompt.online/a.webp?v=1')).toBe('https://main.thaiprompt.online/a.webp?v=1');
    expect(safeGuideImage('http://main.thaiprompt.online/a.webp')).toBeNull();
    expect(safeGuideImage('javascript:alert(1)')).toBeNull();
    expect(safeGuideImage('')).toBeNull();
    expect(safeGuideImage(null)).toBeNull();
    expect(safeGuideImage(42)).toBeNull();
  });
});

describe('normalizeGuideMark', () => {
  it('กรอบปกติ: คงค่า % และหมายเลข', () => {
    const m = normalizeGuideMark({ n: 2, text: ' ปุ่มยืนยัน ', box: { x: 10, y: 20.5, w: 30, h: 8 } }, 0);
    expect(m).toEqual({ n: 2, text: 'ปุ่มยืนยัน', box: { x: 10, y: 20.5, w: 30, h: 8 } });
  });

  it('กรอบหาย/กว้างหรือสูง 0 = ไม่วาด (box null) แต่ยังมีข้อความ', () => {
    expect(normalizeGuideMark({ text: 'a', box: null }, 3).box).toBeNull();
    expect(normalizeGuideMark({ text: 'a', box: { x: 1, y: 1, w: 0, h: 5 } }, 3).box).toBeNull();
    expect(normalizeGuideMark({ text: 'a', box: { x: 1, y: 1, w: 5, h: 0 } }, 3).box).toBeNull();
    // ไม่มี n → ใช้ลำดับ (เริ่ม 1)
    expect(normalizeGuideMark({ text: 'a' }, 3).n).toBe(4);
  });

  it('ค่าเกินช่วง/ชนิดแปลก ถูกบีบเข้า 0–100', () => {
    const m = normalizeGuideMark({ n: 1, text: 'x', box: { x: -5, y: '40', w: 500, h: 'abc' } }, 0);
    // h 'abc' = 0 → วาดไม่ได้
    expect(m.box).toBeNull();
    const ok = normalizeGuideMark({ n: 1, text: 'x', box: { x: -5, y: '40', w: 500, h: 10 } }, 0);
    expect(ok.box).toEqual({ x: 0, y: 40, w: 100, h: 10 });
  });
});

describe('normalizeGuideStep', () => {
  it('payload ว่าง = ค่าปลอดภัย ไม่ล้ม', () => {
    const s = normalizeGuideStep(undefined, 0);
    expect(s.id).toBe('step-1');
    expect(s.number).toBe(1);
    expect(s.title).toBe('');
    expect(s.marks).toEqual([]);
    expect(s.image_url).toBeNull();
    expect(s.open_url).toBeNull();
  });

  it('ภาพ http / ลิงก์เว็บ http ถูกทิ้ง · tip/warn ว่าง = null', () => {
    const s = normalizeGuideStep(
      { id: 'kyc', number: 3, title: 'ยืนยัน', body: 'เนื้อหา', tip: '  ', warn: 'ระวัง', image_url: 'http://x/y.webp', open_url: 'https://main.thaiprompt.online/user/kyc', marks: [{ n: 1, text: 'a', box: { x: 1, y: 2, w: 3, h: 4 } }] },
      0
    );
    expect(s.image_url).toBeNull();
    expect(s.tip).toBeNull();
    expect(s.warn).toBe('ระวัง');
    expect(s.open_url).toBe('https://main.thaiprompt.online/user/kyc');
    expect(s.marks).toHaveLength(1);
  });
});

describe('normalizeGuideSummary / Detail', () => {
  it('สรุปคู่มือ: จำนวนบท/ขั้นตอนติดลบ = 0', () => {
    const g = normalizeGuideSummary({ slug: 'seller-shop', role: 'seller', title: 'คู่มือร้านค้า', chapter_count: -1, step_count: '24', chapters: [{ slug: 'start', icon: '🚀', title: 'เริ่ม', step_count: 3 }] });
    expect(g.chapter_count).toBe(0);
    expect(g.step_count).toBe(24);
    expect(g.chapters[0].title).toBe('เริ่ม');
  });

  it('รายละเอียดที่ไม่มีบท = chapters ว่าง', () => {
    expect(normalizeGuideDetail({ slug: 'x' }).chapters).toEqual([]);
    expect(normalizeGuideDetail(null).slug).toBe('');
  });

  it('บทที่ไม่มี slug ได้ slug สำรองตามลำดับ', () => {
    const d = normalizeGuideDetail({ slug: 'g', chapters: [{ title: 'a', steps: [] }, { title: 'b', steps: [{ id: 's' }] }] });
    expect(d.chapters.map((c) => c.slug)).toEqual(['chapter-1', 'chapter-2']);
    expect(d.chapters[1].steps).toHaveLength(1);
  });
});

describe('guideProgressPct', () => {
  it('นับเฉพาะบทที่ยังมีอยู่ในเล่ม', () => {
    expect(guideProgressPct(['a', 'b', 'c', 'd'], ['a', 'c'])).toBe(50);
    expect(guideProgressPct(['a', 'b'], ['a', 'zzz'])).toBe(50);
    expect(guideProgressPct(['a', 'b'], ['a', 'b'])).toBe(100);
  });

  it('ไม่มีบท = 0 (ไม่หารศูนย์)', () => {
    expect(guideProgressPct([], ['a'])).toBe(0);
  });
});

describe('guideWebPath', () => {
  it('คืน path เฉพาะลิงก์ของเว็บเราเอง', () => {
    expect(guideWebPath('https://main.thaiprompt.online/user/kyc', 'main.thaiprompt.online')).toBe('/user/kyc');
    expect(guideWebPath('https://main.thaiprompt.online/seller/products?x=1', 'main.thaiprompt.online')).toBe('/seller/products?x=1');
    expect(guideWebPath('https://evil.example/user/kyc', 'main.thaiprompt.online')).toBeNull();
    expect(guideWebPath(null, 'main.thaiprompt.online')).toBeNull();
    expect(guideWebPath('not a url', 'main.thaiprompt.online')).toBeNull();
  });
});

describe('loadGuideProgress / saveGuideProgress', () => {
  it('บันทึกแล้วอ่านกลับได้ (ไม่ซ้ำ)', async () => {
    await saveGuideProgress('seller-shop', ['start', 'products', 'start']);
    expect((await loadGuideProgress('seller-shop')).sort()).toEqual(['products', 'start']);
  });

  it('ยังไม่เคยอ่าน = ว่าง · แยกตามเล่ม', async () => {
    expect(await loadGuideProgress('rider-guide')).toEqual([]);
  });
});
