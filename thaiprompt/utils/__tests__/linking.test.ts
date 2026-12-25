/**
 * ทดสอบ path ที่แอปยอมพาไป — หน้าใต้ /taladsod ที่มีเฉพาะบนเว็บต้องไม่นับเป็นหน้าในแอป
 *
 * รัน: npx jest utils/__tests__/linking.test.ts
 */

import { existsSync } from 'fs';
import { join } from 'path';
import { describe, expect, it } from '@jest/globals';
import { INTERNAL_ROUTE_PREFIXES, isAllowedInternalRoute } from '../linking';

const APP_DIR = join(__dirname, '../../app');
const hasScreen = (path: string): boolean =>
  [`${path}.tsx`, `(tabs)/${path}.tsx`, `${path}/index.tsx`, path].some((file) => existsSync(join(APP_DIR, file)));

describe('isAllowedInternalRoute — ตลาดไทยพร้อม', () => {
  it.each(['/taladsod', '/taladsod?tab=near', '/taladsod/cart', '/taladsod/orders', '/taladsod/order/5', '/taladsod/shop/3', '/taladsod/listing/9', '/taladsod/errand/9'])(
    'หน้าในแอป %s → ไปได้',
    (path) => expect(isAllowedInternalRoute(path)).toBe(true)
  );

  it.each(['/taladsod/brands/kfc', '/taladsod/errands/9', '/taladsod/errands?x=1', '/taladsod/seller/earnings', '/taladsod/track/abc'])(
    'หน้าเฉพาะเว็บ %s → ไม่ใช่หน้าในแอป',
    (path) => expect(isAllowedInternalRoute(path)).toBe(false)
  );
});

describe('INTERNAL_ROUTE_PREFIXES', () => {
  it('ทุก prefix มีหน้าจออยู่จริง', () => {
    expect(INTERNAL_ROUTE_PREFIXES.filter((prefix) => !hasScreen(prefix.slice(1)))).toEqual([]);
  });
});
