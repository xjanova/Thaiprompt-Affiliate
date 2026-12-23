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

const mockAccount = {
  getWithdrawInfo: jest.fn<() => Promise<unknown>>(),
  getWithdrawals: jest.fn<() => Promise<unknown>>(),
  previewWithdraw: jest.fn<() => Promise<unknown>>(),
  withdraw: jest.fn<() => Promise<unknown>>(),
};
jest.mock('@/services/api/accountApi', () => ({
  getWithdrawInfo: () => mockAccount.getWithdrawInfo(),
  getWithdrawals: () => mockAccount.getWithdrawals(),
  previewWithdraw: () => mockAccount.previewWithdraw(),
  withdraw: () => mockAccount.withdraw(),
}));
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
});
