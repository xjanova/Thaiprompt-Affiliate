/**
 * หน้ากระเป๋าเงินในแอป (ถอน / เติม / แท็บกระเป๋า) — ข้อความเรื่องเงินต้องตรงกับที่ server ส่ง
 *
 * รัน: npx jest components/wallet/__tests__/walletScreens.test.tsx
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import React from 'react';
import { Alert } from 'react-native';
import TestRenderer, { act } from 'react-test-renderer';

jest.mock('react-native-worklets', () => jest.requireActual('react-native-worklets/src/mock'));
jest.mock('react-native-reanimated', () => ({
  ...(jest.requireActual('react-native-reanimated/mock') as object),
  useReducedMotion: () => true,
}));
const mockPush = jest.fn();
const mockFocus: { cb: (() => void | (() => void)) | null } = { cb: null };
jest.mock('expo-router', () => {
  const R = jest.requireActual('react') as typeof React;
  const router = { push: (...a: unknown[]) => mockPush(...a), back: jest.fn(), replace: jest.fn() };
  return {
    router,
    useRouter: () => router,
    useLocalSearchParams: () => ({}),
    useIsFocused: () => true,
    useSegments: () => [],
    usePathname: () => '/wallet',
    useFocusEffect: (cb: () => void | (() => void)) => {
      mockFocus.cb = cb;
      R.useEffect(cb, [cb]);
    },
  };
});
jest.mock('react-native-safe-area-context', () => ({
  useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }),
  SafeAreaView: ({ children }: { children: unknown }) => children,
}));
jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: { getItem: () => Promise.resolve(null), setItem: () => Promise.resolve(), removeItem: () => Promise.resolve() },
}));
jest.mock('@/hooks/useSensitiveScreen', () => ({ useSensitiveScreen: () => undefined }));
jest.mock('@/services/ekyc/kycGate', () => ({ guardKycRequired: jest.fn() }));
jest.mock('expo-image-picker', () => ({ launchImageLibraryAsync: jest.fn() }));
const mockAuth = { isAuthenticated: true, user: { name: 'ทดสอบ', wallet_address: 'W1' } };
jest.mock('@/stores/authStore', () => ({
  useAuthStore: (sel?: (s: typeof mockAuth) => unknown) => (sel ? sel(mockAuth) : mockAuth),
}));

// ข้อมูลดิบแบบที่ server ส่ง → ผ่านตัวแปลงจริงของ accountApi ก่อนถึงหน้าจอ
const mockAccount = {
  getWithdrawInfo: jest.fn<() => Promise<unknown>>(),
  getWithdrawals: jest.fn<() => Promise<unknown>>(),
  previewWithdraw: jest.fn<(amount: number) => Promise<unknown>>(),
  withdraw: jest.fn<(body: any, key: string) => Promise<unknown>>(),
  getPayoutAccounts: jest.fn<() => Promise<unknown>>(),
  setPayoutAccountWallets: jest.fn<(id: number, types: string[], pin: string) => Promise<unknown>>(),
};
jest.mock('@/services/api/accountApi', () => {
  const actual = jest.requireActual('@/services/api/accountApi') as typeof import('@/services/api/accountApi');
  const map = (res: any, fn: (data: any) => unknown) => (res?.success ? { ...res, data: fn(res.data) } : res);
  return {
    ...actual,
    getWithdrawInfo: async () => map(await mockAccount.getWithdrawInfo(), actual.normalizeWithdrawInfo),
    getWithdrawals: async () => map(await mockAccount.getWithdrawals(), (d) => ({ ...d, items: d.items.map(actual.normalizeWithdrawal) })),
    previewWithdraw: async (amount: number) =>
      map(await mockAccount.previewWithdraw(amount), (d) => actual.normalizeWithdrawPreview(d, amount)),
    getPayoutAccounts: () => mockAccount.getPayoutAccounts(),
    setPayoutAccountWallets: (id: number, types: string[], pin: string) => mockAccount.setPayoutAccountWallets(id, types, pin),
    withdraw: async (body: unknown, key: string) => map(await mockAccount.withdraw(body, key), actual.normalizeWithdrawal),
  };
});
const mockApi = {
  getWallet: jest.fn<() => Promise<unknown>>(),
  getWalletTransactions: jest.fn<() => Promise<unknown>>(),
  getKycStatus: jest.fn<() => Promise<unknown>>(),
  initializeWalletTopup: jest.fn<() => Promise<unknown>>(),
  checkPaymentStatus: jest.fn<() => Promise<unknown>>(),
};
jest.mock('@/services/api', () => ({
  // client.ts ติดตั้ง interceptor ตอน import
  __esModule: true,
  default: { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } },
  apiClient: { interceptors: { request: { use: () => 0 }, response: { use: () => 0 } } },
  getWallet: () => mockApi.getWallet(),
  getWalletTransactions: () => mockApi.getWalletTransactions(),
  getKycStatus: () => mockApi.getKycStatus(),
  getDepositMethods: () =>
    Promise.resolve({ success: true, methods: [{ id: 'promptpay', name: 'พร้อมเพย์', category: 'qr', is_available: true }] }),
  initializeWalletTopup: () => mockApi.initializeWalletTopup(),
  checkPaymentStatus: () => mockApi.checkPaymentStatus(),
}));
jest.mock('@/stores/tpixPriceStore', () => ({ useTpixSpot: () => ({ spot: null, paymentsEnabled: false }) }));

import WalletScreen from '@/app/(tabs)/wallet';
import WalletTopupScreen from '@/app/wallet-topup';
import WalletWithdrawScreen from '@/app/wallet-withdraw';

// เทสต์แรกของไฟล์รวมเวลาแปลงโค้ดทั้งหน้าจอ (แคชว่าง + เครื่องงานเยอะเกิน 5 วินาที)
jest.setTimeout(60000);

const INFO = {
  balance: '800.00',
  currency: 'THB',
  has_pin: true,
  wallet_locked: false,
  kyc_verified: true,
  email_ready: true,
  require_verified_bank: false,
  limits: { min_amount: 100, max_amount: 50000 },
  fee: { type: 'percentage', amount: 2.5, min: 0, max: null },
  pending_withdrawal_amount: 0,
  blocking_debt_amount: 0,
  payment_methods: [
    { id: 1, type: 'bank_transfer', bank_name: 'ธนาคารกสิกรไทย', account_name: 'ทดสอบ', account_number_masked: 'xxx1234', account_last4: '1234', is_default: true, is_verified: true },
  ],
};

let r: TestRenderer.ReactTestRenderer;
const flat = (v: unknown): string =>
  v === null || v === undefined || typeof v === 'boolean' ? '' : Array.isArray(v) ? v.map(flat).join('') : typeof v === 'object' ? '' : String(v);
/** ข้อความทั้งหมดบนจอ */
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
const typeAmount = async (value: string) => {
  const input = r.root.findAll((n) => n.props.accessibilityLabel === 'จำนวนเงินที่ต้องการถอน' && typeof n.props.onChangeText === 'function')[0];
  await act(async () => {
    input.props.onChangeText(value);
  });
  await flush(600);
};
/** ปุ่มถอนเงินกดได้ไหม */
const withdrawEnabled = () => r.root.findAll((n) => n.props.title === 'ถอนเงิน' && 'disabled' in n.props)[0].props.disabled !== true;

beforeEach(() => {
  jest.useFakeTimers({ doNotFake: ['setImmediate', 'queueMicrotask', 'nextTick'] });
  mockPush.mockClear();
  mockAccount.withdraw.mockReset();
  mockAccount.setPayoutAccountWallets.mockReset();
  mockAccount.getPayoutAccounts.mockResolvedValue({ success: true, data: { items: [], max_accounts: 5 } });
  mockAccount.getWithdrawals.mockResolvedValue({ success: true, data: { items: [] } });
  mockAccount.previewWithdraw.mockResolvedValue({ success: true, data: { amount: 500, fee: 12.5, tax: 0, net_amount: 487.5, errors: [] } });
});
afterEach(async () => {
  await act(async () => {
    r?.unmount();
  });
  jest.useRealTimers();
});

describe('หน้าถอนเงิน', () => {
  it('มียอดค้างชำระ → บอกยอดก่อนฟอร์ม และกดถอนไม่ได้', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: { ...INFO, blocking_debt_amount: 120.5 } });
    await mount(<WalletWithdrawScreen />);
    const text = screen();
    expect(text).toContain('มียอดค้างชำระ ฿120.50 ยังถอนเงินไม่ได้');
    expect(text.indexOf('มียอดค้างชำระ')).toBeLessThan(text.indexOf('จำนวนเงิน'));
    await typeAmount('500');
    expect(withdrawEnabled()).toBe(false);
  });

  it('ยอดเกินเงินในกระเป๋า → บอกทันทีและกดไม่ได้ · ยอดพอดีกดได้', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: INFO });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('1000');
    expect(screen()).toContain('ยอดเงินในกระเป๋าไม่พอ (มี ฿800.00)');
    expect(withdrawEnabled()).toBe(false);
    await typeAmount('500');
    expect(screen()).not.toContain('ไม่พอ');
    expect(withdrawEnabled()).toBe(true);
  });

  it('ถูกทีมงานระงับ → ไม่บอกว่าใส่ PIN ผิด และมีปุ่มติดต่อทีมงาน', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({
      success: true,
      data: { ...INFO, wallet_locked: true, lock_reason: 'suspended', lock_message: 'กระเป๋าเงินถูกระงับ กรุณาติดต่อทีมงาน' },
    });
    await mount(<WalletWithdrawScreen />);
    expect(screen()).toContain('กระเป๋าเงินถูกระงับ');
    expect(screen()).not.toContain('PIN');
    expect(screen()).toContain('ติดต่อทีมงาน');
  });

  it('ประวัติถอนแสดงยอดรับจริง ค่าธรรมเนียม และภาษี', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: INFO });
    mockAccount.getWithdrawals.mockResolvedValue({
      success: true,
      data: {
        items: [
          { id: 9, amount: 1000, fee: 25, tax: 30, net_amount: 945, status: 'completed', status_label: 'โอนแล้ว', can_cancel: false, payment_method: null, rejection_reason: null, created_at: '2026-12-20T10:00:00+07:00' },
        ],
      },
    });
    await mount(<WalletWithdrawScreen />);
    expect(screen()).toContain('ได้รับ ฿945.00 · ค่าธรรมเนียม ฿25.00 · ภาษี ฿30.00');
  });

  it('กดซ้ำระหว่างคำขอเดิมยังทำงาน (DUPLICATE_REQUEST) → ไม่บอกว่าถอนไม่สำเร็จ', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: INFO });
    mockAccount.withdraw.mockResolvedValue({ success: false, code: 'DUPLICATE_REQUEST', message: 'รายการนี้กำลังดำเนินการอยู่' });
    const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    const sheet = () => r.root.findAll((n) => n.props.title === 'ยืนยันด้วย PIN' && typeof n.props.onAccept === 'function')[0];
    await act(async () => {
      r.root.findAll((n) => n.props.title === 'ถอนเงิน' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    await act(async () => {
      r.root.findAll((n) => n.props.label === 'PIN 6 หลัก' && typeof n.props.onChangeText === 'function')[0].props.onChangeText('123456');
    });
    await act(async () => {
      await sheet().props.onAccept();
    });
    const titles = alert.mock.calls.map((c) => c[0]);
    expect(titles).toContain('ยังไม่แน่ใจว่าถอนเงินสำเร็จไหม');
    expect(titles).not.toContain('ถอนเงินไม่สำเร็จ');
    alert.mockRestore();
  });
});

describe('ถอนเงิน: บัญชีรับเงินแยกกระเป๋า', () => {
  const WALLETS = [
    { type: 'personal', balance: 800 },
    { type: 'rider', balance: 300 },
  ];
  const ACCOUNT = { ...INFO.payment_methods[0], uses_all_wallets: true, wallet_types: ['personal', 'market', 'shop', 'rider'] };
  const press = (label: string, role = 'button') =>
    act(async () => {
      r.root.findAll((n) => n.props.accessibilityLabel === label && n.props.accessibilityRole === role && typeof n.props.onPress === 'function')[0].props.onPress();
    });
  const sheet = () => r.root.findAll((n) => n.props.title === 'บัญชีนี้รับเงินจากกระเป๋าไหน' && typeof n.props.onAccept === 'function')[0];
  const save = async () => {
    await act(async () => {
      r.root.findAll((n) => n.props.label === 'PIN กระเป๋าเงิน 6 หลัก' && typeof n.props.onChangeText === 'function').slice(-1)[0].props.onChangeText('123456');
    });
    await act(async () => {
      await sheet().props.onAccept();
    });
  };

  it('เลิกใช้ทั้งหมด → ติ๊กกระเป๋าที่เปิดอยู่ให้ · ไม่เลือกสักใบส่งไม่ได้ · เลือกแล้วส่งเฉพาะใบที่ติ๊ก', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: { ...INFO, wallets: WALLETS, payment_methods: [ACCOUNT] } });
    mockAccount.setPayoutAccountWallets.mockResolvedValue({ success: true, data: ACCOUNT });
    await mount(<WalletWithdrawScreen />);
    expect(screen()).toContain('รับเงินจาก ทุกกระเป๋า');
    await press('ธนาคารกสิกรไทย ••1234 รับเงินจาก ทุกกระเป๋า กดเพื่อเปลี่ยน');
    await press('ใช้บัญชีเดียวกันทั้งหมด', 'checkbox');
    await press('กระเป๋าส่วนตัว', 'checkbox');
    await save();
    expect(screen()).toContain('เลือกอย่างน้อย 1 กระเป๋า');
    expect(mockAccount.setPayoutAccountWallets).not.toHaveBeenCalled();
    await press('กระเป๋าไรเดอร์', 'checkbox');
    await save();
    expect(mockAccount.setPayoutAccountWallets).toHaveBeenCalledWith(1, ['rider'], '123456');
  });

  it('กระเป๋านี้ไม่มีบัญชี แต่กระเป๋าอื่นมี → เปิดใช้บัญชีเดิมได้ ไม่ต้องเพิ่มซ้ำ', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: { ...INFO, wallets: WALLETS, payment_methods: [] } });
    mockAccount.getPayoutAccounts.mockResolvedValue({
      success: true,
      data: { items: [{ ...ACCOUNT, uses_all_wallets: false, wallet_types: ['rider'] }], max_accounts: 5 },
    });
    mockAccount.setPayoutAccountWallets.mockResolvedValue({ success: true, data: ACCOUNT });
    await mount(<WalletWithdrawScreen />);
    expect(screen()).toContain('บัญชีของกระเป๋าอื่น');
    await act(async () => {
      r.root.findAll((n) => n.props.title === 'ใช้กับกระเป๋านี้' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    await save();
    expect(mockAccount.setPayoutAccountWallets).toHaveBeenCalledWith(1, ['rider', 'personal'], '123456');
  });
});

const RIDER_REASON = 'ไรเดอร์จ่ายภาษีเพียง 1.5% อีก 1.5% แพลตฟอร์มออกให้ เพราะแพลตฟอร์มหักส่วนแบ่งค่าส่ง 20% ไปแล้ว';
const SHOP_REASON = 'ร้าน e-commerce ไม่ถูกหักภาษีตอนถอน เพราะร้านยื่นภาษีเอง';
const MIXED_NOTE = 'เงินในกระเป๋ามาจากหลายทาง ระบบจึงแยกยอดถอนตามที่มาของเงิน';
const TAX_INFO = {
  ...INFO,
  tax_policy: [
    { source: 'rider', label: 'รายได้ไรเดอร์', rate: 1.5, platform_rate: 1.5, reason: RIDER_REASON, is_yours: true },
    { source: 'shop', label: 'ยอดขายร้าน e-commerce', rate: '0.00', platform_rate: 0, reason: SHOP_REASON, is_yours: true },
    { source: 'general', label: 'รายได้อื่นและเงินรับโอน', rate: 3, platform_rate: 0, reason: 'หักภาษี 3%', is_yours: false },
  ],
  tax_mixed_note: MIXED_NOTE,
};
const TAX_PREVIEW = {
  amount: 500,
  fee: 10,
  tax: 4.5,
  tax_platform_share: 4.5,
  tax_note: MIXED_NOTE,
  tax_effective_rate: 0.9,
  net_amount: 485.5,
  tax_breakdown: [
    { source: 'rider', label: 'รายได้ไรเดอร์', amount: 300, rate: 1.5, tax: 4.5, platform_share: 4.5, reason: RIDER_REASON },
    { source: 'shop', label: 'ยอดขายร้าน e-commerce', amount: 200, rate: 0, tax: 0, platform_share: 0, reason: SHOP_REASON },
  ],
  errors: [],
};

describe('ถอนเงิน: ภาษีตามที่มาของเงิน', () => {
  const pinSheet = () => r.root.findAll((n) => n.props.title === 'ยืนยันด้วย PIN' && typeof n.props.onAccept === 'function')[0];
  const pinField = () => r.root.findAll((n) => n.props.label === 'PIN 6 หลัก' && typeof n.props.onChangeText === 'function')[0];
  const openSheet = () =>
    act(async () => {
      r.root.findAll((n) => n.props.title === 'ถอนเงิน' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
  const typePin = () =>
    act(async () => {
      pinField().props.onChangeText('123456');
    });
  const accept = () =>
    act(async () => {
      await pinSheet().props.onAccept();
    });
  let alert: jest.SpiedFunction<typeof Alert.alert>;

  beforeEach(() => {
    alert = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: TAX_INFO });
    mockAccount.previewWithdraw.mockResolvedValue({ success: true, data: TAX_PREVIEW });
  });
  afterEach(() => {
    alert.mockRestore();
  });

  it('ยังไม่กรอกยอด → บอกอัตราและเหตุผลของเงินที่มี · กดดูรายได้แบบอื่นได้ · กรอกแล้วซ่อน', async () => {
    await mount(<WalletWithdrawScreen />);
    let text = screen();
    expect(text).toContain('ภาษีหัก ณ ที่จ่ายตอนถอน');
    expect(text).toContain('หัก 1.5%');
    expect(text).toContain(RIDER_REASON);
    expect(text).toContain(SHOP_REASON);
    expect(text).toContain(MIXED_NOTE);
    expect(text).not.toContain('รายได้อื่นและเงินรับโอน');
    await act(async () => {
      r.root.findAll((n) => n.props.accessibilityLabel === 'ดูอัตราภาษีของรายได้แบบอื่น' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    text = screen();
    expect(text).toContain('รายได้อื่นและเงินรับโอน');
    expect(text).toContain('หัก 3%');
    await typeAmount('500');
    expect(screen()).not.toContain('ภาษีหัก ณ ที่จ่ายตอนถอน');
  });

  it('กรอกยอด → แยกแต่ละที่มา: ยอด อัตรา ภาษี เหตุผล และส่วนที่แพลตฟอร์มออกให้', async () => {
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    const text = screen();
    expect(text).toContain('หัก 1.5% = ฿4.50 · แพลตฟอร์มออกให้ ฿4.50');
    expect(text).toContain(RIDER_REASON);
    expect(text).toContain('ไม่หักภาษี');
    expect(text).toContain(SHOP_REASON);
    expect(text).toContain('แพลตฟอร์มออกภาษีให้คุณ ฿4.50 ไม่หักจากยอดของคุณ');
    expect(text.split(MIXED_NOTE)).toHaveLength(2);
    expect(text).not.toMatch(/undefined|NaN/);
  });

  it('ร้าน e-commerce อย่างเดียว → ภาษี ฿0.00 พร้อมเหตุผล และไม่แสดงเหตุผลซ้ำ', async () => {
    mockAccount.previewWithdraw.mockResolvedValue({
      success: true,
      data: { ...TAX_PREVIEW, tax: 0, tax_platform_share: 0, net_amount: 490, tax_note: SHOP_REASON, tax_breakdown: [{ ...TAX_PREVIEW.tax_breakdown[1], amount: 500 }] },
    });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    const text = screen();
    expect(text).toContain('หักภาษี ณ ที่จ่าย');
    expect(text.split(SHOP_REASON)).toHaveLength(2);
    expect(text).not.toContain('แพลตฟอร์มออกภาษีให้คุณ');
  });

  it('server รุ่นเก่า (ไม่มีคีย์ภาษีใหม่) → ไม่มีการ์ดกติกา ยอดรวมแสดงแบบเดิม ถอนได้', async () => {
    mockAccount.getWithdrawInfo.mockResolvedValue({ success: true, data: INFO });
    mockAccount.previewWithdraw.mockResolvedValue({ success: true, data: { amount: 500, fee: 12.5, tax: 15, net_amount: 472.5, errors: [] } });
    await mount(<WalletWithdrawScreen />);
    expect(screen()).not.toContain('ภาษีหัก ณ ที่จ่ายตอนถอน');
    await typeAmount('500');
    expect(screen()).toContain('หักภาษี ณ ที่จ่าย');
    expect(screen()).toContain('ยอดที่จะได้รับ');
    expect(screen()).not.toMatch(/undefined|NaN/);
    expect(withdrawEnabled()).toBe(true);
  });

  it('คิดยอดไม่สำเร็จ → บอกเหตุผล มีปุ่มลองใหม่ และถอนไม่ได้จนกว่าจะรู้ยอด', async () => {
    mockAccount.previewWithdraw.mockResolvedValueOnce({ success: false, code: 'NETWORK_ERROR', status: 0, message: 'เชื่อมต่ออินเทอร์เน็ตไม่ได้' });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    expect(screen()).toContain('เชื่อมต่ออินเทอร์เน็ตไม่ได้');
    expect(withdrawEnabled()).toBe(false);
    await act(async () => {
      r.root.findAll((n) => n.props.title === 'ลองใหม่' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    await flush(600);
    expect(screen()).not.toContain('เชื่อมต่ออินเทอร์เน็ตไม่ได้');
    expect(withdrawEnabled()).toBe(true);
  });

  it('ส่งยอดสุทธิที่เห็นไปด้วย · แตะยืนยันสองครั้งส่งคำขอเดียว', async () => {
    let finish: (v: unknown) => void = () => undefined;
    mockAccount.withdraw.mockImplementation(() => new Promise((resolve) => (finish = resolve)));
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    await openSheet();
    await typePin();
    const press = pinSheet().props.onAccept;
    await act(async () => {
      press();
      press();
    });
    // ระหว่างรอผล ปิดแผ่นไม่ได้
    await act(async () => {
      pinSheet().props.onDecline();
    });
    expect(pinSheet().props.visible).toBe(true);
    await act(async () => {
      pinSheet().props.onAccept();
    });
    expect(mockAccount.withdraw).toHaveBeenCalledTimes(1);
    expect(mockAccount.withdraw.mock.calls[0][0]).toMatchObject({ amount: 500, pin: '123456', payment_method_id: 1, expected_net_amount: 485.5 });
    await act(async () => {
      finish({ success: true, data: { id: 1, net_amount: 485.5, status: 'pending', status_label: 'รอตรวจสอบ' } });
    });
    expect(pinSheet().props.visible).toBe(false);
    expect(alert.mock.calls.map((c) => c[0])).toContain('ส่งคำขอถอนเงินแล้ว');
  });

  it('AMOUNTS_CHANGED → แสดงยอดใหม่ ล้าง PIN และยืนยันใหม่ด้วยคีย์ใหม่กับยอดใหม่', async () => {
    mockAccount.withdraw.mockResolvedValueOnce({
      success: false,
      code: 'AMOUNTS_CHANGED',
      status: 409,
      message: 'ยอดที่จะได้รับเปลี่ยนไปจากที่แสดงไว้',
      data: { amount: 500, fee: 10, tax: '15.00', tax_platform_share: 0, tax_breakdown: [], tax_note: '', net_amount: '475.00' },
    });
    mockAccount.withdraw.mockResolvedValueOnce({ success: true, data: { id: 2, net_amount: 475, status: 'pending', status_label: 'รอตรวจสอบ' } });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    await openSheet();
    await typePin();
    await accept();
    expect(pinSheet().props.visible).toBe(true);
    expect(screen()).toContain('ยอดที่จะได้รับเปลี่ยนจาก ฿485.50 เป็น ฿475.00');
    expect(pinField().props.value).toBe('');
    expect(pinSheet().props.acceptDisabled).toBe(true);
    expect(pinSheet().props.acceptLabel).toBe('ยืนยันยอดใหม่');
    // แตะซ้ำโดยยังไม่ใส่ PIN ใหม่ = ไม่ส่ง
    await accept();
    expect(mockAccount.withdraw).toHaveBeenCalledTimes(1);

    await typePin();
    await accept();
    expect(mockAccount.withdraw).toHaveBeenCalledTimes(2);
    const [first, second] = mockAccount.withdraw.mock.calls;
    expect(second[0]).toMatchObject({ amount: 500, expected_net_amount: 475 });
    expect(second[1]).not.toBe(first[1]);
    expect(pinSheet().props.visible).toBe(false);
  });

  it('AMOUNTS_CHANGED ที่อ่านยอดใหม่ไม่ได้ → ปิดแผ่น บอกว่ายังไม่หักเงิน', async () => {
    mockAccount.withdraw.mockResolvedValueOnce({ success: false, code: 'AMOUNTS_CHANGED', status: 409, message: 'ยอดเปลี่ยนไป', data: null });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    await openSheet();
    await typePin();
    await accept();
    expect(pinSheet().props.visible).toBe(false);
    expect(alert.mock.calls[0]).toEqual(['ยอดที่จะได้รับเปลี่ยนไป', 'ยอดเปลี่ยนไป\nยังไม่มีการหักเงิน']);
  });

  it('เน็ตหลุดแล้วกดยอดเดิมซ้ำ → คีย์เดิม แม้ยอดสุทธิที่คิดใหม่จะต่างไป', async () => {
    mockAccount.withdraw.mockResolvedValue({ success: false, code: 'TIMEOUT', status: 0, message: 'หมดเวลา' });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    await openSheet();
    await typePin();
    mockAccount.previewWithdraw.mockResolvedValue({ success: true, data: { ...TAX_PREVIEW, net_amount: 485.49 } });
    await accept();
    expect(alert.mock.calls.map((c) => c[0])).toContain('ยังไม่แน่ใจว่าถอนเงินสำเร็จไหม');
    await flush(600);
    await openSheet();
    await typePin();
    await accept();
    const [first, second] = mockAccount.withdraw.mock.calls;
    expect(second[1]).toBe(first[1]);
    expect(second[0].expected_net_amount).toBe(485.49);
  });

  it('เน็ตหลุดแต่คำขอเข้าไปแล้ว → เจอในประวัติ ไม่ชวนกดซ้ำ · คำขอเก่ายอดเท่ากันไม่นับ', async () => {
    const row = (id: number) => ({ id, amount: 500, fee: 10, tax: 4.5, net_amount: 485.5, status: 'pending', status_label: 'รอตรวจสอบ' });
    mockAccount.getWithdrawals.mockResolvedValue({ success: true, data: { items: [row(5)] } });
    mockAccount.withdraw.mockResolvedValue({ success: false, code: 'NETWORK_ERROR', status: 0, message: 'เน็ตหลุด' });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    await openSheet();
    await typePin();
    await accept();
    expect(alert.mock.calls.map((c) => c[0])).toEqual(['ยังไม่แน่ใจว่าถอนเงินสำเร็จไหม']);

    await flush(600);
    mockAccount.getWithdrawals.mockResolvedValue({ success: true, data: { items: [row(6), row(5)] } });
    await openSheet();
    await typePin();
    await accept();
    expect(alert.mock.calls.map((c) => c[0])[1]).toBe('ส่งคำขอถอนเงินแล้ว');
  });

  describe('คำขอที่ไม่รู้ผลตอนส่ง', () => {
    const row = (id: number, over: object = {}) => ({ id, amount: 500, fee: 10, tax: 4.5, net_amount: 485.5, status: 'pending', status_label: 'รอตรวจสอบ', ...over });
    const listed = (...ids: number[]) => ({ success: true, data: { items: ids.map((id) => row(id)) } });
    const offline = { success: false, code: 'NETWORK_ERROR', status: 0, message: 'เน็ตหลุด' };
    const titles = () => alert.mock.calls.map((c) => c[0]);
    const pullToRefresh = async () => {
      await act(async () => {
        r.root.findAll((n) => typeof n.props.onRefresh === 'function')[0].props.onRefresh();
      });
      await flush(600);
    };
    const send = async () => {
      await openSheet();
      await typePin();
      await accept();
      await flush(600);
    };

    it('รีเฟรชแล้วเจอคำขอเดิม → บอกว่าส่งแล้ว ล้างยอด และการถอนยอดเดิมครั้งใหม่ใช้คีย์ใหม่', async () => {
      mockAccount.getWithdrawals.mockResolvedValueOnce(listed(5)).mockResolvedValueOnce(offline);
      mockAccount.withdraw.mockResolvedValueOnce({ success: false, code: 'TIMEOUT', status: 0, message: 'หมดเวลา' });
      await mount(<WalletWithdrawScreen />);
      await typeAmount('500');
      await send();
      expect(titles()).toEqual(['ยังไม่แน่ใจว่าถอนเงินสำเร็จไหม']);

      mockAccount.getWithdrawals.mockResolvedValue(listed(6, 5));
      await pullToRefresh();
      expect(titles()[1]).toBe('ส่งคำขอถอนเงินแล้ว');
      expect(alert.mock.calls[1][1]).toContain('พบคำขอถอน ฿500.00 ในรายการล่าสุดแล้ว');
      expect(withdrawEnabled()).toBe(false);
      await pullToRefresh();
      expect(titles()).toHaveLength(2);

      mockAccount.withdraw.mockResolvedValueOnce({ success: true, data: row(7) });
      await typeAmount('500');
      await send();
      const [first, second] = mockAccount.withdraw.mock.calls;
      expect(second[1]).not.toBe(first[1]);
      expect(titles()[2]).toBe('ส่งคำขอถอนเงินแล้ว');
    });

    it('ประวัติมาถึงตอนแผ่น PIN เปิดอยู่ → ยังใช้คีย์เดิม (กันถอนซ้ำ) และบอกตรงๆ ว่าไม่ได้สร้างคำขอใหม่', async () => {
      mockAccount.getWithdrawals.mockResolvedValueOnce(listed(5)).mockResolvedValueOnce(offline);
      mockAccount.withdraw.mockResolvedValueOnce({ success: false, code: 'TIMEOUT', status: 0, message: 'หมดเวลา' });
      await mount(<WalletWithdrawScreen />);
      await typeAmount('500');
      await send();

      let arrive: (v: unknown) => void = () => undefined;
      mockAccount.getWithdrawals.mockImplementationOnce(() => new Promise((resolve) => (arrive = resolve)));
      await pullToRefresh();
      await openSheet();
      await typePin();
      await act(async () => arrive(listed(6, 5)));
      await flush();
      expect(titles()).toHaveLength(1);

      mockAccount.withdraw.mockResolvedValueOnce({ success: true, data: row(6) });
      await accept();
      const [first, second] = mockAccount.withdraw.mock.calls;
      expect(second[1]).toBe(first[1]);
      expect(titles()[1]).toBe('คำขอนี้ส่งไปก่อนหน้านี้แล้ว');
      expect(alert.mock.calls[1][1]).toContain('ครั้งนี้ไม่ได้สร้างคำขอใหม่');
    });

    it('ไม่เคยโหลดประวัติได้ก่อนส่ง → แยกคำขอไม่ออก เก็บคีย์เดิมไว้', async () => {
      mockAccount.getWithdrawals.mockResolvedValueOnce(offline).mockResolvedValue(listed(6));
      mockAccount.withdraw.mockResolvedValueOnce({ success: false, code: 'TIMEOUT', status: 0, message: 'หมดเวลา' });
      await mount(<WalletWithdrawScreen />);
      await typeAmount('500');
      await send();
      await pullToRefresh();
      expect(titles()).toEqual(['ยังไม่แน่ใจว่าถอนเงินสำเร็จไหม']);
      mockAccount.withdraw.mockResolvedValueOnce({ success: true, data: row(6) });
      await send();
      const [first, second] = mockAccount.withdraw.mock.calls;
      expect(second[1]).toBe(first[1]);
      expect(titles()[1]).toBe('คำขอนี้ส่งไปก่อนหน้านี้แล้ว');
    });
  });

  it('PIN ผิด → บอกจำนวนครั้งที่เหลือครั้งเดียว', async () => {
    mockAccount.withdraw.mockResolvedValueOnce({
      success: false,
      code: 'INVALID_PIN',
      status: 403,
      message: 'PIN ไม่ถูกต้อง (เหลือ 4 ครั้ง)',
      data: { attempts_remaining: 4 },
    });
    await mount(<WalletWithdrawScreen />);
    await typeAmount('500');
    await openSheet();
    await typePin();
    await accept();
    expect(screen()).toContain('PIN ไม่ถูกต้อง (เหลือ 4 ครั้ง)');
    expect(screen()).not.toContain('ลองได้อีก');
    expect(pinSheet().props.visible).toBe(true);
  });

  it('ประวัติ: แสดงภาษีแยกที่มาเมื่อมี · คำขอที่ยกเลิกไม่แสดง', async () => {
    const base = { fee: 10, tax: 4.5, net_amount: 485.5, amount: 500, tax_breakdown: TAX_PREVIEW.tax_breakdown };
    mockAccount.getWithdrawals.mockResolvedValue({ success: true, data: { items: [{ ...base, id: 3, status: 'completed', status_label: 'โอนแล้ว' }] } });
    await mount(<WalletWithdrawScreen />);
    expect(screen()).toContain('รายได้ไรเดอร์ ฿300.00 · หัก 1.5% = ฿4.50 · แพลตฟอร์มออกให้ ฿4.50');
    expect(screen()).toContain('ยอดขายร้าน e-commerce ฿200.00 · ไม่หักภาษี');
    expect(screen()).not.toContain('Invalid Date');
    await act(async () => {
      r.unmount();
    });
    mockAccount.getWithdrawals.mockResolvedValue({ success: true, data: { items: [{ ...base, id: 3, status: 'cancelled', status_label: 'ยกเลิกแล้ว' }] } });
    await mount(<WalletWithdrawScreen />);
    expect(screen()).toContain('เงินคืนเข้ากระเป๋าแล้ว');
    expect(screen()).not.toContain('รายได้ไรเดอร์ ฿300.00');
  });
});

describe('หน้าเติมเงิน', () => {
  it('ยอดหลังเติมบวกเป็นตัวเลข · ใบสำเร็จแสดงยอดที่เข้ากระเป๋าจริง ไม่ใช่ยอดที่มีเศษสตางค์', async () => {
    // server รุ่นเก่าส่งยอดเป็นข้อความ
    mockApi.getWallet.mockResolvedValue({ success: true, data: { balance: '2196.00' } });
    const bill = { transaction_id: 'T1', amount: '500.37', credit_amount: 500, currency: 'THB', payment_method: 'promptpay', status: 'pending' };
    mockApi.initializeWalletTopup.mockResolvedValue({ success: true, transaction: bill });
    mockApi.checkPaymentStatus.mockResolvedValue({ success: true, data: { ...bill, status: 'completed' } });
    await mount(<WalletTopupScreen />);

    await act(async () => {
      r.root.findAll((n) => n.props.accessibilityLabel === 'กรอกจำนวนเงินเอง' && typeof n.props.onChangeText === 'function')[0].props.onChangeText('500');
    });
    expect(screen()).toContain('฿2,696.00');

    await act(async () => {
      r.root.findAll((n) => String(n.props.title).startsWith('เลือกวิธีชำระเงิน') && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    await flush();
    await act(async () => {
      r.root.findAll((n) => n.props.method?.id === 'promptpay' && typeof n.props.onPress === 'function')[0].props.onPress();
    });
    await flush();
    expect(screen()).toContain('โอนให้ตรงทุกสตางค์ เศษสตางค์ใช้จับคู่ยอดโอน เงินเข้ากระเป๋า ฿500.00');

    await flush(3100);
    await flush();
    // MoneyText แยกสตางค์เป็นข้อความย่อย → รวมก่อนเทียบ
    const text = screen().replace(/\|/g, '');
    expect(text).toContain('เติมเงินสำเร็จ!');
    expect(text).toContain('+฿500.00');
    expect(text).toContain('คุณโอน ฿500.37 เศษสตางค์ใช้จับคู่ยอดโอน ไม่เข้ากระเป๋า');
  });
});

describe('แท็บกระเป๋า', () => {
  it('กลับมาที่แท็บแล้วยอดอัปเดตเอง และยอดคืนเงินแยกจากรายรับ', async () => {
    const wallet = { balance: '2196.00', availableBalance: '2196.00', pendingBalance: 0, thisMonthIncome: 0, thisMonthExpense: 0, thisMonthRefund: 250, currency: 'THB' };
    mockApi.getWalletTransactions.mockResolvedValue({ success: true, data: { items: [] } });
    mockApi.getKycStatus.mockResolvedValue({ success: true, data: { status: 'approved' } });
    mockApi.getWallet.mockResolvedValue({ success: true, data: wallet });
    await mount(<WalletScreen />);
    expect(screen()).toContain('฿2,196.00');
    expect(screen()).toContain('เงินคืนเข้ากระเป๋าเดือนนี้ ฿250.00');

    mockApi.getWallet.mockResolvedValue({ success: true, data: { ...wallet, balance: 2696, availableBalance: 2696 } });
    await flush(5000);
    await act(async () => {
      mockFocus.cb?.();
    });
    await flush();
    expect(screen()).toContain('฿2,696.00');
  });

  it('ยืนยันตัวตนใช้เฉพาะตอนถอนเงิน · ยังไม่รู้สถานะ = ไม่เตือน และเข้าหน้าถอนได้ (หน้านั้นตรวจเอง)', async () => {
    const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => undefined);
    const pressWithdraw = () =>
      act(async () => {
        r.root.findAll((n) => n.props.label === 'ถอนเงิน' && typeof n.props.onPress === 'function')[0].props.onPress();
      });
    mockApi.getWalletTransactions.mockResolvedValue({ success: true, data: { items: [] } });
    mockApi.getWallet.mockResolvedValue({ success: true, data: { balance: 100, currency: 'THB' } });

    mockApi.getKycStatus.mockResolvedValue({ success: false });
    await mount(<WalletScreen />);
    expect(screen()).not.toContain('ยืนยันตัวตน');
    await pressWithdraw();
    expect(alert).not.toHaveBeenCalled();
    expect(mockPush).toHaveBeenCalledWith('/wallet-withdraw');
    await act(async () => {
      r.unmount();
    });

    mockPush.mockClear();
    mockApi.getKycStatus.mockResolvedValue({ success: true, data: { status: 'not_submitted' } });
    await mount(<WalletScreen />);
    expect(screen()).toContain('ใช้เฉพาะตอนถอนเงิน สั่งซื้อและเติมเงินได้ตามปกติ');
    await pressWithdraw();
    expect(alert.mock.calls[0]?.[0]).toBe('ยืนยันตัวตนก่อนถอนเงิน');
    expect(mockPush).not.toHaveBeenCalled();
    alert.mockRestore();
  });
});
