/**
 * สถานะค่า GP + ราคาที่ลูกค้าเห็น บนจอคนขายตลาดไทยพร้อมและร้าน e-commerce (วาดจริงด้วยคำตอบของ server ใหม่/เก่า)
 *
 * รัน: npx jest components/merchant/__tests__/gpScreens.test.tsx
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('react-native-worklets', () => jest.requireActual('react-native-worklets/src/mock'));
jest.mock('react-native-reanimated', () => ({
  ...(jest.requireActual('react-native-reanimated/mock') as object),
  useReducedMotion: () => true,
}));
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  const router = { push: jest.fn(), back: jest.fn(), replace: jest.fn() };
  return {
    router,
    useRouter: () => router,
    useNavigation: () => ({ dispatch: jest.fn() }),
    useIsFocused: () => true,
    useSegments: () => [],
    usePathname: () => '/merchant',
    useFocusEffect: (cb: () => void | (() => void)) => R.useEffect(cb, [cb]),
  };
});
jest.mock('expo-router/react-navigation', () => ({ usePreventRemove: () => undefined }));
jest.mock('react-native-safe-area-context', () => ({
  useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }),
  SafeAreaView: ({ children }: { children: unknown }) => children,
}));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
jest.mock('@/hooks/useSensitiveScreen', () => ({ useSensitiveScreen: () => undefined }));
jest.mock('@/components/merchant/listingPhotos', () => ({ chooseListingPhotos: jest.fn() }));
const mockAuth = { isAuthenticated: true, user: { name: 'ทดสอบ' } };
jest.mock('@/stores/authStore', () => ({
  useAuthStore: Object.assign((sel?: (s: typeof mockAuth) => unknown) => (sel ? sel(mockAuth) : mockAuth), {
    getState: () => mockAuth,
    subscribe: () => () => undefined,
  }),
}));

type Answer = { success: boolean; data?: unknown; code?: string; status?: number; message?: string };
const mockGet = jest.fn<(url: string, params?: unknown, options?: { signal?: AbortSignal }) => Promise<Answer>>();
jest.mock('@/services/api/client', () => ({
  ...(jest.requireActual('@/services/api/client') as object),
  apiGet: (url: string, params?: unknown, options?: { signal?: AbortSignal }) => mockGet(url, params, options),
}));

import TaladsodSellerEarningsScreen from '@/app/merchant/taladsod/earnings';
import TaladsodNewListingScreen from '@/app/merchant/taladsod/listing/new';
import TaladsodListingsScreen from '@/app/merchant/taladsod/listings';
import SellerProductsScreen from '@/app/merchant/products/index';
import { GpStateNote } from '../GpStateNote';
import { PricePreviewBox } from '../PricePreviewBox';

const NOTE = 'ฟรีค่า GP ถึงวันที่ 22/01/2027 จากนั้น 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)';
const FREE = { gp_rate: 0, gp_free: true, gp_free_until: '2027-01-22T23:59:59+07:00', gp_free_days_left: 5, gp_rate_after: 10, gp_note: NOTE };
const preview = (store: number, online: number): Answer => ({
  success: true,
  data: {
    store_price: store,
    online_price: online,
    channel_preview: {
      online: { label_th: 'สั่งออนไลน์', unit_price: online, customer_pays: online, seller_net: store },
      pickup: { label_th: 'รับที่ร้าน', unit_price: store, customer_pays: store, seller_net: store },
    },
  },
});

let r: TestRenderer.ReactTestRenderer;
const flat = (v: unknown): string =>
  v === null || v === undefined || typeof v === 'boolean' ? '' : Array.isArray(v) ? v.map(flat).join('') : typeof v === 'object' ? '' : String(v);
const screen = () =>
  r.root
    .findAll((n) => (n.type as unknown) === 'Text' && n.props.children !== undefined)
    .map((n) => flat(n.props.children))
    .join('|');
const flush = async (ms = 0) => {
  await act(async () => {
    await Promise.resolve();
    jest.advanceTimersByTime(ms);
    for (let i = 0; i < 10; i += 1) await Promise.resolve();
  });
};
const mount = async (el: React.ReactElement) => {
  await act(async () => {
    r = TestRenderer.create(el);
  });
  await flush();
};
const update = async (el: React.ReactElement) => {
  await act(async () => {
    r.update(el);
  });
};
const previewCalls = () => mockGet.mock.calls.filter(([url]) => url.includes('price-preview'));

beforeEach(() => {
  jest.useFakeTimers({ doNotFake: ['setImmediate', 'queueMicrotask', 'nextTick'] });
  mockGet.mockReset();
});
afterEach(async () => {
  await act(async () => {
    r?.unmount();
  });
  jest.useRealTimers();
});

describe('PricePreviewBox', () => {
  it('พิมพ์ราคาต่อเนื่อง = ถาม server ครั้งเดียวด้วยราคาล่าสุด แล้วแสดงตัวเลขของ server', async () => {
    mockGet.mockImplementation(() => Promise.resolve(preview(55, 60.5)));
    await mount(<PricePreviewBox price={5} unitLabel="จาน" />);
    await flush(300);
    await update(<PricePreviewBox price={55} unitLabel="จาน" />);
    await flush(600);
    expect(previewCalls()).toHaveLength(1);
    expect(previewCalls()[0][1]).toEqual({ store_price: 55 });
    expect(screen()).toContain('฿60.50');
    expect(screen()).toContain('ร้านได้รับต่อจาน');
    expect(screen()).not.toContain('กำลังคำนวณ');
  });

  it('คำตอบของราคาเก่ามาช้า ไม่ทับราคาใหม่', async () => {
    const waiting: Array<(a: Answer) => void> = [];
    mockGet.mockImplementation(() => new Promise<Answer>((resolve) => waiting.push(resolve)));
    await mount(<PricePreviewBox price={50} unitLabel="จาน" />);
    await flush(600);
    await update(<PricePreviewBox price={80} unitLabel="จาน" />);
    await flush(600);
    waiting[1](preview(80, 88));
    await flush();
    waiting[0](preview(50, 55));
    await flush();
    expect(screen()).toContain('฿88');
    expect(screen()).not.toContain('฿55');
  });

  it('โหลดไม่สำเร็จ → แตะลองใหม่ได้', async () => {
    mockGet.mockResolvedValueOnce({ success: false, code: 'NETWORK_ERROR', status: 0, message: 'เน็ตหลุด' });
    mockGet.mockResolvedValueOnce(preview(50, 55));
    await mount(<PricePreviewBox price={50} unitLabel="จาน" />);
    await flush(600);
    expect(screen()).toContain('แตะเพื่อลองใหม่');
    await act(async () => {
      r.root.findAll((n) => n.props.accessibilityRole === 'button' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    await flush(600);
    expect(screen()).toContain('฿55');
  });

  it('server รุ่นเก่าไม่มี endpoint (404) → ซ่อน และไม่ถามซ้ำ', async () => {
    mockGet.mockResolvedValue({ success: false, code: 'NOT_FOUND', status: 404, message: 'ไม่พบ' });
    await mount(<PricePreviewBox price={50} unitLabel="จาน" />);
    await flush(600);
    expect(screen()).toBe('');
    await update(<PricePreviewBox price={60} unitLabel="จาน" />);
    await flush(600);
    expect(previewCalls()).toHaveLength(1);
  });

  it('ออกจากหน้าระหว่างรอ → ยกเลิกคำขอ', async () => {
    mockGet.mockImplementation(() => new Promise<Answer>(() => undefined));
    await mount(<PricePreviewBox price={50} unitLabel="จาน" />);
    await flush(600);
    const signal = previewCalls()[0][2]?.signal;
    await act(async () => r.unmount());
    expect(signal?.aborted).toBe(true);
  });
});

describe('GpStateNote', () => {
  it('ไม่มีข้อมูล = ไม่แสดงอะไร', async () => {
    await mount(<GpStateNote state={null} />);
    expect(r.toJSON()).toBeNull();
  });
});

describe('หน้ารายได้ร้านตลาดไทยพร้อม', () => {
  it('server ใหม่: แสดงประโยคของ server + วันที่เหลือ และไม่บอกว่า GP หักจากร้าน', async () => {
    mockGet.mockResolvedValue({ success: true, data: { ...FREE, gp_debt: 12.5 } });
    await mount(<TaladsodSellerEarningsScreen />);
    const text = screen();
    expect(text).toContain(NOTE);
    expect(text).toContain('ฟรีอีก 5 วัน');
    expect(text).toContain('ค่า GP รอส่งให้ระบบ ฿12.50');
    expect(text).not.toMatch(/ช่วงเปิดตัว|หัก GP|undefined|NaN/);
  });

  it('server รุ่นเก่า: มีแค่อัตรา / ไม่มีข้อมูล GP เลย ก็ไม่ล้ม', async () => {
    mockGet.mockResolvedValue({ success: true, data: { gp_rate: '10.00', gp_free: false } });
    await mount(<TaladsodSellerEarningsScreen />);
    expect(screen()).toContain('ค่า GP ตอนนี้ 10%');
    await act(async () => r.unmount());

    mockGet.mockResolvedValue({ success: true, data: {} });
    await mount(<TaladsodSellerEarningsScreen />);
    expect(screen()).not.toMatch(/บวกเพิ่มบนราคาร้าน|undefined|NaN/);
  });
});

describe('หน้าลงขายสินค้าใหม่', () => {
  const FORM = { categories: [{ id: 1, name: 'อาหาร', parent_id: null }], units: ['จาน'], max_images: 5 };

  it('แสดงสถานะ GP จาก server และไม่คำนวณยอดหัก GP เอง', async () => {
    mockGet.mockImplementation((url) =>
      Promise.resolve(url.includes('price-preview') ? preview(50, 55) : { success: true, data: { ...FORM, ...FREE, max_cashback_percent: 0 } })
    );
    await mount(<TaladsodNewListingScreen />);
    expect(screen()).toContain(NOTE);
    const input = r.root.findAll((n) => n.props.accessibilityLabel === 'ราคาร้าน (บาท)' && typeof n.props.onChangeText === 'function')[0];
    await act(async () => input.props.onChangeText('50'));
    await flush(600);
    expect(previewCalls()).toHaveLength(1);
    expect(screen()).toContain('฿55');
    expect(screen()).not.toMatch(/ร้านรับจริงประมาณ|− GP|ช่วงเปิดตัว|undefined|NaN/);
  });

  it('ลงขายไม่ได้ → ไม่ชวนซื้อแพ็กเกจ มีปุ่มติดต่อทีมงาน', async () => {
    mockGet.mockResolvedValue({ success: true, data: { ...FORM, can_create_listing: false, limit_message: 'ร้านถูกระงับ' } });
    await mount(<TaladsodNewListingScreen />);
    const titles = r.root.findAll((n) => typeof n.props.title === 'string').map((n) => n.props.title);
    expect(titles).toContain('ติดต่อทีมงาน');
    expect(screen()).not.toContain('แพ็กเกจ');
  });
});

describe('แก้ราคาเร็วในหน้าสินค้าของร้านตลาดไทยพร้อม', () => {
  const LISTING = { id: 7, title: 'ผัดกะเพรา', price: 100, compare_at_price: 130, unit: 'จาน', status: 'active', is_available: true, images: [], option_groups: [] };
  const open = async () => {
    mockGet.mockImplementation((url) =>
      Promise.resolve(
        url.includes('price-preview')
          ? preview(110, 121)
          : { success: true, data: [LISTING] }
      )
    );
    await mount(<TaladsodListingsScreen />);
    await act(async () => {
      r.root.findAll((n) => n.props.title === 'แก้ราคา' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
  };
  const input = () => r.root.findAll((n) => n.props.accessibilityLabel === 'ราคาร้าน (บาท)' && typeof n.props.onChangeText === 'function')[0];

  it('ช่องคือราคาร้าน บอกว่าบวก GP และเห็นราคาที่ลูกค้าจ่ายก่อนบันทึก', async () => {
    await open();
    await act(async () => input().props.onChangeText('110'));
    await flush(600);
    expect(previewCalls().at(-1)?.[1]).toEqual({ store_price: 110 });
    const text = screen();
    expect(text).toContain('ค่า GP บวกเพิ่มบนราคาร้าน ไม่ได้หักจากเงินร้าน');
    expect(text).toContain('฿121');
    expect(text).toContain('ร้านได้รับต่อจาน');
    expect(text).not.toMatch(/ราคาขาย|undefined|NaN/);
  });

  it('ราคาร้านไม่ต่ำกว่าราคาก่อนลด → บอกด้วยคำเดียวกัน', async () => {
    await open();
    await act(async () => input().props.onChangeText('130'));
    await act(async () => {
      await r.root.findAll((n) => n.props.title === 'บันทึกราคา' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    expect(screen()).toContain('ราคาร้านต้องต่ำกว่าราคาก่อนลด');
  });
});

describe('หน้าสินค้าของร้าน e-commerce', () => {
  const answer = (meta: Answer) =>
    mockGet.mockImplementation((url) =>
      Promise.resolve(url.includes('/meta') ? meta : { success: true, data: { products: [], pagination: { current_page: 1, last_page: 1 }, counts: {} } })
    );

  it('แสดงสถานะค่า GP ของร้าน (ปลายทางของแจ้งเตือนใกล้หมดช่วงฟรี)', async () => {
    answer({ success: true, data: { gp: { rate: 0, label: '', ...FREE } } });
    await mount(<SellerProductsScreen />);
    expect(screen()).toContain(NOTE);
    expect(screen()).toContain('ฟรีอีก 5 วัน');
    expect(screen()).not.toMatch(/undefined|NaN/);
  });

  it('โหลดสถานะไม่ได้ หรือ server ไม่บอก → ไม่แสดง หน้าใช้งานได้ตามปกติ', async () => {
    for (const meta of [{ success: false, code: 'NETWORK_ERROR', status: 0, message: 'เน็ตหลุด' }, { success: true, data: {} }]) {
      answer(meta);
      await mount(<SellerProductsScreen />);
      expect(screen()).not.toMatch(/GP|เน็ตหลุด|undefined|NaN/);
      expect(r.root.findAll((n) => n.props.title === 'เพิ่มสินค้าใหม่').length).toBeGreaterThan(0);
      await act(async () => r.unmount());
    }
  });
});
