/**
 * ทดสอบ path ที่แอปยอมพาไป — หน้าใต้ /taladsod ที่มีเฉพาะบนเว็บต้องไม่นับเป็นหน้าในแอป
 *
 * รัน: npx jest utils/__tests__/linking.test.ts
 */

import { existsSync } from 'fs';
import { join } from 'path';
import { describe, expect, it } from '@jest/globals';
import { INTERNAL_ROUTE_PREFIXES, isAllowedInternalRoute, splitWebSessionPath, webSessionPathOf } from '../linking';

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

describe('webSessionPathOf — ลิงก์ที่เปิดแล้วล็อกอินให้เอง', () => {
  it.each([
    ['https://main.thaiprompt.online', '/'],
    ['https://main.thaiprompt.online/?ref=A1', '/?ref=A1'],
    ['https://main.thaiprompt.online/orders/5?tab=a', '/orders/5?tab=a'],
    ['https://main.thaiprompt.online/user', '/user'],
  ])('%s → %s', (url, path) => expect(webSessionPathOf(url)).toBe(path));

  it.each([
    'https://evil.example/user',
    'https://main.thaiprompt.online.evil.example/user',
    'https://main.thaiprompt.online@evil.example/user',
    'https://other.thaiprompt.online/user',
    'https://main.thaiprompt.online/admin',
    'https://main.thaiprompt.online/username',
    'https://main.thaiprompt.online//evil.example',
  ])('%s → ไม่ขอ session', (url) => expect(webSessionPathOf(url)).toBeNull());
});

describe('splitWebSessionPath', () => {
  it('แยก query ส่งต่อครบ', () =>
    expect(splitWebSessionPath('/shop/search?q=%E0%B8%81+b&page=2#x')).toEqual({ path: '/shop/search', query: { q: 'ก b', page: '2' }, ok: true }));

  it.each(['/shop?f[]=1', '/shop?a=1&a=2', `/shop?a=${'x'.repeat(201)}`])('ค่าที่ server จะทิ้ง %s → ok=false', (path) =>
    expect(splitWebSessionPath(path).ok).toBe(false));
});
