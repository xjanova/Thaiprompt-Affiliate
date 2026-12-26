/**
 * โหมดการใช้งานแอป (2026-12-26) — ชื่อ ภาพ หน้าแรก และแถบเมนูล่างของแต่ละโหมด กำหนดที่นี่ที่เดียว
 *
 * customer = ซื้อของ (แถบล่างเดิม) · rider = ไรเดอร์ · shop = ร้านค้า · provider = ช่างและบริการ
 */

import type { ImageSourcePropType } from 'react-native';
import { isFeatureEnabled } from '@/config/appConfig';
import type { IconName } from '@/components/ui/Icon';
import type { WorkMode } from '@/stores/workModeStore';

export interface ModeInfo {
  mode: WorkMode;
  label: string;
  /** ใช้โหมดนี้แล้วได้อะไร */
  desc: string;
  icon: IconName;
  art: ImageSourcePropType;
  /** หน้าแรกของโหมด */
  home: string;
  feature?: 'RIDER_ENABLED' | 'MERCHANT_ENABLED' | 'SERVICES_ENABLED';
}

const MODES: readonly ModeInfo[] = [
  {
    mode: 'customer',
    label: 'ซื้อของ',
    desc: 'สั่งอาหาร ช้อปปิ้ง และเรียกช่าง',
    icon: 'shopping-bag',
    art: require('@/assets/images/brand/icons/bag.webp'),
    home: '/(tabs)',
  },
  {
    mode: 'rider',
    label: 'ไรเดอร์',
    desc: 'เปิดแอปมาพร้อมรับงานใกล้ตัว',
    icon: 'moped',
    art: require('@/assets/images/brand/icons/scooter.webp'),
    home: '/rider',
    feature: 'RIDER_ENABLED',
  },
  {
    mode: 'shop',
    label: 'ร้านค้า',
    desc: 'เปิดแอปมาเจอออเดอร์ทุกร้าน',
    icon: 'storefront',
    art: require('@/assets/images/brand/icons/store.webp'),
    home: '/merchant/board',
    feature: 'MERCHANT_ENABLED',
  },
  {
    mode: 'provider',
    label: 'ช่างและบริการ',
    desc: 'เปิดแอปมาเจองานที่ลูกค้าเรียก',
    icon: 'gear-six',
    art: require('@/assets/images/hub/provider.webp'),
    home: '/provider',
    feature: 'SERVICES_ENABLED',
  },
];

export const modeInfo = (mode: WorkMode): ModeInfo => MODES.find((m) => m.mode === mode) ?? MODES[0];

/** โหมดที่เปิดให้ใช้อยู่ (ปิดระบบไหนไว้ โหมดนั้นหายไป) */
export const availableModes = (): ModeInfo[] => MODES.filter((m) => !m.feature || isFeatureEnabled(m.feature));

export interface DockTab {
  /** path ที่ usePathname คืนมา (ไม่มี query) */
  path: string;
  label: string;
  icon: IconName;
  /** ที่อยู่เต็มเมื่อมี query */
  href?: string;
}

export interface DockContext {
  /** งานที่ไรเดอร์กำลังส่งอยู่ */
  jobId?: number | string | null;
  hasFreshShop?: boolean;
  hasOnlineShop?: boolean;
}

/** หน้าที่แถบเมนูของโหมดแสดง — หน้าอื่น (รายละเอียดงาน ฟอร์ม) ใช้พื้นที่เต็มจอ */
const DOCK_PATHS: Record<WorkMode, readonly string[]> = {
  customer: [],
  rider: ['/rider', '/rider-jobs', '/rider-earnings', '/rider-settings'],
  shop: ['/merchant/board', '/merchant', '/merchant/products', '/merchant/taladsod', '/merchant/taladsod/listings', '/merchant/taladsod/earnings'],
  provider: ['/provider', '/provider/earnings', '/provider/profile'],
};

export const isDockPath = (mode: WorkMode, pathname: string): boolean => DOCK_PATHS[mode].includes(pathname);

/** เมนูในแถบล่างของโหมด (ไม่รวมปุ่ม "โหมด" ที่อยู่ขวาสุดเสมอ) ไม่เกิน 4 ช่อง */
export const dockTabs = (mode: WorkMode, ctx: DockContext = {}): DockTab[] => {
  switch (mode) {
    case 'rider':
      return [
        { path: '/rider', label: 'หน้างาน', icon: 'moped' },
        // รับได้ทีละงาน → ระหว่างส่ง ช่องนี้พากลับไปงานที่ถืออยู่
        ctx.jobId
          ? { path: '/rider-job-detail', label: 'งานที่ส่ง', icon: 'navigation-arrow', href: `/rider-job-detail?id=${ctx.jobId}` }
          : { path: '/rider-jobs', label: 'งานใกล้ฉัน', icon: 'map-pin' },
        { path: '/rider-earnings', label: 'รายได้', icon: 'chart-bar' },
        { path: '/rider-settings', label: 'ตั้งค่า', icon: 'sliders-horizontal' },
      ];
    case 'shop': {
      const board: DockTab = { path: '/merchant/board', label: 'ออเดอร์', icon: 'clipboard-text' };
      const goods: DockTab = { path: '/merchant/taladsod/listings', label: 'สินค้า', icon: 'package' };
      if (ctx.hasFreshShop && ctx.hasOnlineShop) {
        return [
          board,
          { path: '/merchant/taladsod', label: 'ร้านตลาด', icon: 'basket' },
          goods,
          { path: '/merchant', label: 'e-commerce', icon: 'storefront' },
        ];
      }
      if (ctx.hasFreshShop) {
        return [
          board,
          { path: '/merchant/taladsod', label: 'ร้าน', icon: 'storefront' },
          goods,
          { path: '/merchant/taladsod/earnings', label: 'รายได้', icon: 'chart-bar' },
        ];
      }
      if (ctx.hasOnlineShop) {
        return [
          board,
          { path: '/merchant', label: 'ร้าน', icon: 'storefront' },
          { path: '/merchant/products', label: 'สินค้า', icon: 'package' },
        ];
      }
      return [board];
    }
    case 'provider':
      return [
        { path: '/provider', label: 'งาน', icon: 'clipboard-text' },
        { path: '/provider/earnings', label: 'รายได้', icon: 'chart-bar' },
        { path: '/provider/profile', label: 'โปรไฟล์', icon: 'user-circle' },
      ];
    default:
      return [];
  }
};
