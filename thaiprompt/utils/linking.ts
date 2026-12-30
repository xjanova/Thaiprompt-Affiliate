/**
 * ลิงก์ที่แอปยอมเปิด — ใช้ร่วมกันทุกจุด (deep link webview, push data.url, banner CTA)
 *
 * กติกา (PLAY-23):
 *   - URL ภายนอก: เปิดได้เฉพาะ https:// ที่ host = thaiprompt.online หรือ *.thaiprompt.online
 *   - path ภายในแอป: ต้องขึ้นต้นด้วย '/' (ไม่ใช่ '//') และอยู่ใน INTERNAL_ROUTE_PREFIXES
 *   - scheme อื่น (intent://, javascript:, file:// ฯลฯ) ปฏิเสธทั้งหมด
 */

import { APP_INFO } from '@/config/appConfig';

/** โดเมนหลักที่ไว้ใจ */
export const TRUSTED_ROOT_DOMAIN = 'thaiprompt.online';

/** ดึง host จาก https URL แบบไม่พึ่ง URL polyfill (RN บางรุ่นยังไม่รองรับ .hostname) */
const extractHttpsHost = (url: string): string | null => {
  const match = /^https:\/\/([^/?#@\s]+)(?:[/?#]|$)/i.exec(url.trim());
  if (!match) return null;
  // ตัด port ออก
  const host = match[1].toLowerCase().replace(/:\d+$/, '');
  return host || null;
};

/**
 * URL นี้เป็นเว็บของเราที่เปิดได้อย่างปลอดภัยหรือไม่
 *
 * @example isTrustedWebUrl('https://main.thaiprompt.online/taladsod') // true
 * @example isTrustedWebUrl('intent://evil') // false
 */
export const isTrustedWebUrl = (url: unknown): url is string => {
  if (typeof url !== 'string' || url.length > 2048) return false;
  const host = extractHttpsHost(url);
  if (!host) return false;
  return host === TRUSTED_ROOT_DOMAIN || host.endsWith(`.${TRUSTED_ROOT_DOMAIN}`);
};

/**
 * โดเมน CDN รูปโปรไฟล์จากบัญชีโซเชียลที่ใช้เข้าสู่ระบบ (รูปโปรไฟล์ = รูปอะไรก็ได้ที่ผู้ใช้เลือก)
 * LINE · Google · Facebook — เฉพาะ https เท่านั้น
 */
export const TRUSTED_AVATAR_HOST_SUFFIXES = [
  'line-scdn.net',
  'googleusercontent.com',
  'fbcdn.net',
  // platform-lookaside.fbsbx.com (รูปโปรไฟล์ Facebook แบบ asid)
  'fbsbx.com',
  // Socialite เก็บรูป Facebook เป็น https://graph.facebook.com/{id}/picture (เปลี่ยนทางไป fbcdn/fbsbx เอง)
  // ระบุ host เต็ม ห้ามเปิดทั้ง facebook.com
  'graph.facebook.com',
] as const;

/**
 * URL รูปโปรไฟล์นี้แสดงได้หรือไม่: เว็บของเรา หรือ CDN ของ LINE/Google/Facebook (https เท่านั้น)
 *
 * @example isTrustedAvatarUrl('https://profile.line-scdn.net/0h123') // true
 * @example isTrustedAvatarUrl('https://evil.example/a.jpg') // false
 */
export const isTrustedAvatarUrl = (url: unknown): url is string => {
  if (isTrustedWebUrl(url)) return true;
  if (typeof url !== 'string' || url.length > 2048) return false;
  const host = extractHttpsHost(url);
  if (!host) return false;
  return TRUSTED_AVATAR_HOST_SUFFIXES.some((suffix) => host === suffix || host.endsWith(`.${suffix}`));
};

/** สร้าง URL เว็บไซต์จาก path (ไม่มี session — ใช้เป็นทางสำรอง) */
export const buildWebsiteUrl = (path: string = '/'): string => {
  const clean = path.startsWith('/') ? path : `/${path}`;
  return `${APP_INFO.WEBSITE}${clean}`;
};

/**
 * path ภายในแอปที่ยอมให้ push / banner / deep link พาไป
 * (หน้ารายได้/rank/คริปโตถูกถอดออกจากแอปแล้ว จึงไม่อยู่ในรายการนี้ · ผังสมาชิกเปิดได้ตั้งแต่ 2026-12-18)
 */
export const INTERNAL_ROUTE_PREFIXES = [
  '/(tabs)',
  '/shopping',
  '/stores',
  '/store',
  '/live',
  '/product',
  '/cart',
  '/checkout',
  // จ่ายคำขอจากเครื่อง POS ของร้าน (push pos_payment_request / สแกน QR TPPOS1.)
  '/pos-pay',
  '/addresses',
  '/orders',
  '/order',
  // 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (/order-chat/{shop|fresh-market}/{id})
  '/order-chat',
  // 📞 โทรสอบถามร้าน + รับสายจากลูกค้า (/shop-call/{fresh-market|store}/{id} · /shop-call/incoming)
  '/shop-call',
  '/wallet',
  '/wallet-topup',
  '/wallet-withdraw',
  '/wallet-history',
  '/referral',
  '/member-tree',
  '/notifications',
  '/support',
  '/eve',
  '/settings',
  '/edit-profile',
  '/kyc',
  '/rider',
  '/rider-jobs',
  '/rider-job-detail',
  '/rider-documents',
  '/rider-earnings',
  '/riders',
  '/gift-wardrobe',
  '/handover',
  '/profile-photo',
  '/ekyc',
  '/taladsod',
  // 🗺️ แผนที่ผู้จัดการเขต + แชท (ทำในแอปตั้งแต่ 2026-12-22)
  '/zone-map',
  '/merchant',
  '/classroom',
  '/services',
  '/provider',
  '/tarot',
  '/privacy',
  '/terms',
  '/agreement',
  '/login',
  '/register',
] as const;

/**
 * หน้าใต้ /taladsod ที่แอปมีจริง — ส่วนอื่น (brands · errands มี s · seller ฯลฯ) มีเฉพาะบนเว็บ
 * พาไปในแอปจะเจอหน้าว่าง จึงไม่นับเป็นหน้าในแอป (ตัวเรียกจะเปิดเว็บแทนเอง)
 */
const TALADSOD_APP_SECTIONS = ['cart', 'checkout', 'orders', 'order', 'shop', 'listing', 'errand'];

const isWebOnlyTaladsodPath = (path: string): boolean => {
  const section = /^\/taladsod\/([^/?#]+)/.exec(path)?.[1];
  return section !== undefined && !TALADSOD_APP_SECTIONS.includes(section);
};

/**
 * path นี้พาไปได้หรือไม่
 *
 * @example isAllowedInternalRoute('/order/15') // true
 * @example isAllowedInternalRoute('//evil.com') // false
 */
export const isAllowedInternalRoute = (path: unknown): path is string => {
  if (typeof path !== 'string' || path.length === 0 || path.length > 512) return false;
  if (!path.startsWith('/') || path.startsWith('//') || path.includes('..') || path.includes('\\')) {
    return false;
  }
  if (path === '/') return true;
  if (isWebOnlyTaladsodPath(path)) return false;
  return INTERNAL_ROUTE_PREFIXES.some(
    (prefix) =>
      path === prefix ||
      path.startsWith(`${prefix}/`) ||
      path.startsWith(`${prefix}?`)
  );
};

/** prefix ที่ backend ยอมสร้าง web-session ให้ (ตรงกับ F-platform contract) */
export const WEB_SESSION_PREFIXES = ['/user', '/seller', '/taladsod', '/shop', '/storefront', '/wallet', '/account'] as const;

/** path นี้ขอ web-session ได้หรือไม่ */
export const isWebSessionPath = (path: string): boolean =>
  path.startsWith('/') &&
  !path.startsWith('//') &&
  WEB_SESSION_PREFIXES.some((prefix) => path === prefix || path.startsWith(`${prefix}/`) || path.startsWith(`${prefix}?`));
