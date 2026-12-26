/**
 * แถบเมนูล่างของแต่ละโหมด — ทุกเมนูต้องมีหน้าจริง และแถบต้องอยู่ต่อเมื่อเปิดเมนูนั้น
 *
 * รัน: npx jest components/work/__tests__/modes.test.ts
 */

import { describe, expect, it, jest } from '@jest/globals';
import { existsSync } from 'fs';
import { join } from 'path';

jest.mock('@/config/appConfig', () => ({ isFeatureEnabled: (f: string) => f !== 'SERVICES_ENABLED' }));

import { availableModes, dockTabs, isDockPath, modeInfo, type DockContext } from '../modes';
import type { WorkMode } from '@/stores/workModeStore';

const APP = join(__dirname, '../../../app');
const hasScreen = (path: string) => existsSync(join(APP, `${path}.tsx`)) || existsSync(join(APP, path, 'index.tsx'));

const CASES: Array<[WorkMode, DockContext]> = [
  ['rider', {}],
  ['shop', {}],
  ['shop', { hasFreshShop: true }],
  ['shop', { hasOnlineShop: true }],
  ['shop', { hasFreshShop: true, hasOnlineShop: true }],
  ['provider', {}],
];

describe('แถบเมนูของโหมด', () => {
  it.each(CASES)('%s %j: เริ่มที่หน้าแรกของโหมด ไม่เกิน 4 ช่อง ทุกช่องมีหน้าจริงและมีแถบ', (mode, ctx) => {
    const tabs = dockTabs(mode, ctx);
    expect(tabs[0].path).toBe(modeInfo(mode).home);
    expect(tabs.length).toBeLessThanOrEqual(4);
    tabs.forEach((tab) => {
      expect(hasScreen(tab.path)).toBe(true);
      expect(isDockPath(mode, tab.path)).toBe(true);
    });
  });

  it('ไรเดอร์ถืองานอยู่ → ช่องงานพากลับไปงานใบนั้น และหน้ารายละเอียดงานไม่มีแถบ', () => {
    expect(dockTabs('rider', { jobId: 77 })[1]).toMatchObject({ label: 'งานที่ส่ง', href: '/rider-job-detail?id=77' });
    expect(isDockPath('rider', '/rider-job-detail')).toBe(false);
    expect(isDockPath('rider', '/merchant/board')).toBe(false);
  });

  it('ปิดระบบไหนไว้ โหมดนั้นไม่ให้เลือก', () => {
    expect(availableModes().map((m) => m.mode)).toEqual(['customer', 'rider', 'shop']);
  });
});
