/**
 * ปุ่มของน้อง Eve → จอในแอป
 * server ส่งชื่อหน้าเว็บมา ถ้าแอปมีจอเดียวกันให้เปิดในแอป ไม่มีค่อยเปิดเว็บไซต์ (ล็อกอินให้เอง)
 */

import type { EveAction } from '@/services/api/eveChatApi';

/** {ชื่อค่า} = ค่าจากลิงก์ รับเฉพาะตัวเลข */
const SCREENS: Record<string, string> = {
  login: '/login',
  register: '/register',
  'user.home': '/(tabs)',
  'user.profile': '/edit-profile',
  'user.settings': '/settings',
  'user.kyc.index': '/ekyc?from=profile',
  'user.kyc.create': '/ekyc?from=profile',
  'user.notifications.index': '/notifications',
  'user.moderation.index': '/blocked-parties',
  'user.wallet.index': '/(tabs)/wallet',
  'user.wallet.deposit': '/wallet-topup',
  'user.wallet.topup': '/wallet-topup',
  'user.wallet.withdraw': '/wallet-withdraw',
  'user.wallet.withdrawals': '/wallet-history',
  'user.wallet.transactions': '/wallet-history',
  'cart.index': '/cart',
  'orders.index': '/(tabs)/orders',
  'orders.show': '/order/{id}',
  'shipping-addresses.index': '/addresses',
  'shipping-addresses.create': '/addresses/edit',
  'gifts.wardrobe': '/gift-wardrobe',
  'user.zone-map.index': '/zone-map',
  'user.tickets.index': '/support',
  'user.tickets.create': '/support',
  'user.classroom.index': '/classroom',
  'user.classroom.achievements': '/classroom/achievements',
  'user.classroom.certificates': '/classroom/certificates',
  'user.classroom.course': '/classroom/{course}',
  'user.classroom.lesson': '/classroom/lesson/{lesson}',
  'user.services.index': '/services',
  'user.bookings.index': '/services/bookings',
  'user.favorite-riders.index': '/favorite-riders',
  'storefront.index': '/(tabs)/shop',
  'storefront.stores': '/stores',
  'live.index': '/live',
  'wiki.index': '/wiki',
  'taladsod.home': '/taladsod',
  'taladsod.search': '/taladsod',
  'taladsod.cart': '/taladsod/cart',
  'taladsod.orders': '/taladsod/orders',
  'taladsod.orders.show': '/taladsod/order/{order}',
  'taladsod.register-seller': '/merchant/taladsod/register',
  'taladsod.seller.dashboard': '/merchant/taladsod',
  'taladsod.seller.orders': '/merchant/taladsod/orders',
  'taladsod.seller.listings': '/merchant/taladsod/listings',
  'taladsod.listing.create': '/merchant/taladsod/listing/new',
  'taladsod.seller.earnings': '/merchant/taladsod/earnings',
  'taladsod.seller.profile': '/merchant/taladsod/profile',
  'user.seller-apply.index': '/merchant/apply',
  'seller.dashboard': '/merchant',
  'seller.products.index': '/merchant/products',
  'seller.orders.index': '/merchant/orders',
  'seller.order-cases.index': '/merchant/order-cases',
  'seller.riders.index': '/merchant/riders',
  'seller.live.index': '/merchant/live',
  'seller.store.settings': '/merchant/store-settings',
  'user.rider.register': '/rider',
  'user.rider.status': '/rider',
  'user.rider.dashboard': '/rider',
  'user.rider.documents': '/rider-documents',
  'user.rider.jobs': '/rider-jobs',
  'user.rider.earnings': '/rider-earnings',
  'user.rider.settings': '/rider-settings',
};

/** จอในแอปของปุ่มนี้ (null = ไม่มี ให้เปิดเว็บ) */
export const appPathOf = (action: EveAction): string | null => {
  if (action.app) return /^\/(?!\/)[\w\-/]*$/.test(action.app) ? action.app : null;
  const screen = action.route && Object.prototype.hasOwnProperty.call(SCREENS, action.route) ? SCREENS[action.route] : null;
  if (!screen) return null;
  let missing = false;
  const path = screen.replace(/\{(\w+)\}/g, (_all, key: string) => {
    const value = String(action.params?.[key] ?? '');
    if (!/^\d+$/.test(value)) missing = true;
    return value;
  });
  return missing ? null : path;
};

/** path + query ของลิงก์เว็บเรา สำหรับ openWebsite */
export const webTargetOf = (url: string): { path: string; query?: Record<string, string> } => {
  const [path, search = ''] = url.replace(/^https?:\/\/[^/]+/i, '').split('#')[0].split('?');
  const query: Record<string, string> = {};
  for (const pair of search.split('&').filter(Boolean)) {
    const [key, value = ''] = pair.split('=');
    try {
      query[decodeURIComponent(key)] = decodeURIComponent(value.replace(/\+/g, ' '));
    } catch {
      // ค่าที่ถอดรหัสไม่ได้ ไม่ส่งต่อ
    }
  }
  return { path: path || '/', query: Object.keys(query).length ? query : undefined };
};
