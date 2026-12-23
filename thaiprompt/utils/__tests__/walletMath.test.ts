import { describe, expect, it } from '@jest/globals';
import {
  FALLBACK_PAYOUT_BANKS,
  exceedsBalance,
  payoutBankNames,
  roundSatang,
  shouldReloadOnFocus,
  toMoney,
  topupCredit,
  transferFee,
  walletLockNotice,
  withdrawalBreakdown,
} from '../walletMath';

describe('toMoney', () => {
  it('แปลงยอดที่ server ส่งเป็นข้อความก่อนบวก', () => {
    expect(toMoney('2196.00') + 500).toBe(2696);
    expect(toMoney('1,250.50')).toBe(1250.5);
    expect(toMoney(null)).toBe(0);
    expect(toMoney('abc')).toBe(0);
  });
});

describe('roundSatang', () => {
  it('ปัดเหมือน round() ของ server (403 / 406.20 / 641 บาท ที่ 2.5%)', () => {
    expect(roundSatang((403 * 2.5) / 100)).toBe(10.08);
    expect(roundSatang((406.2 * 2.5) / 100)).toBe(10.16);
    expect(roundSatang((641 * 2.5) / 100)).toBe(16.03);
  });
});

describe('transferFee', () => {
  const base = { fee_type: 'fixed', fee_amount: 5, fee_min: 0, fee_max: 999999, min_amount: 0 };
  it('ใช้กติกาจาก server', () => {
    expect(transferFee(base, 100)).toBe(5);
    expect(transferFee({ ...base, fee_type: 'percentage', fee_amount: 1, fee_min: 2, fee_max: 50 }, 100)).toBe(2);
    expect(transferFee({ ...base, fee_type: 'percentage', fee_amount: 1, fee_max: 50 }, 100000)).toBe(50);
  });
  it('ไม่มีกติกาหรือยอด 0 = 0', () => {
    expect(transferFee(null, 100)).toBe(0);
    expect(transferFee(base, 0)).toBe(0);
  });
});

describe('topupCredit', () => {
  it('แยกยอดเข้ากระเป๋ากับเศษสตางค์', () => {
    expect(topupCredit({ amount: '500.37', credit_amount: 500 })).toEqual({ credit: 500, extra: 0.37 });
    expect(topupCredit({ amount: 500, credit_amount: 500 })).toEqual({ credit: 500, extra: 0 });
  });
  it('server รุ่นเก่าไม่ส่ง credit_amount', () => {
    expect(topupCredit({ amount: '500.37' })).toEqual({ credit: 500.37, extra: 0 });
    expect(topupCredit(null)).toEqual({ credit: 0, extra: 0 });
  });
});

describe('exceedsBalance', () => {
  it('เทียบเป็นสตางค์', () => {
    expect(exceedsBalance(1000, 800)).toBe(true);
    expect(exceedsBalance(800, '800.00')).toBe(false);
    expect(exceedsBalance(0.3, 0.1 + 0.2)).toBe(false);
  });
});

describe('walletLockNotice', () => {
  it('ถูกระงับกับล็อก PIN คนละข้อความ', () => {
    const suspended = walletLockNotice({ lock_reason: 'suspended', lock_message: null });
    expect(suspended.suspended).toBe(true);
    expect(suspended.message).toContain('ติดต่อทีมงาน');
    expect(suspended.message).not.toContain('PIN');
    expect(walletLockNotice({ lock_reason: 'pin_locked', lock_message: 'ใช้ได้อีกครั้งเวลา 10:30 น.' }).message).toContain('10:30');
  });
  it('server รุ่นเก่าไม่บอกสาเหตุ → ไม่เดาว่า PIN ผิด', () => {
    expect(walletLockNotice({}).message).not.toContain('PIN');
  });
});

describe('payoutBankNames', () => {
  it('ใช้รายชื่อจาก server ก่อน ไม่มีจึงใช้ชุดสำรอง', () => {
    expect(payoutBankNames([{ code: 'GHB', name: 'ธนาคารอาคารสงเคราะห์' }, { code: 'X' }, null])).toEqual(['ธนาคารอาคารสงเคราะห์']);
    expect(payoutBankNames(undefined)).toBe(FALLBACK_PAYOUT_BANKS);
    expect(FALLBACK_PAYOUT_BANKS).toHaveLength(15);
  });
});

describe('withdrawalBreakdown', () => {
  const baht = (n: number) => `฿${n.toFixed(2)}`;
  const base = { amount: 1000, fee: 25, tax: 30, net_amount: 945 };
  it('บอกยอดได้รับจริง ค่าธรรมเนียม และภาษี', () => {
    expect(withdrawalBreakdown({ ...base, status: 'pending' }, baht)).toBe('จะได้รับ ฿945.00 · ค่าธรรมเนียม ฿25.00 · ภาษี ฿30.00');
    expect(withdrawalBreakdown({ ...base, tax: 0, net_amount: '975.00', status: 'completed' }, baht)).toBe('ได้รับ ฿975.00 · ค่าธรรมเนียม ฿25.00');
  });
  it('ไม่ได้โอน = เงินคืนแล้ว', () => {
    expect(withdrawalBreakdown({ ...base, status: 'cancelled' }, baht)).toBe('เงินคืนเข้ากระเป๋าแล้ว');
    expect(withdrawalBreakdown({ ...base, status: 'rejected' }, baht)).toBe('เงินคืนเข้ากระเป๋าแล้ว');
  });
});

describe('shouldReloadOnFocus', () => {
  it('เว้นช่วงกันยิงซ้ำ แต่กลับมาภายหลังโหลดใหม่เสมอ', () => {
    expect(shouldReloadOnFocus(0, 1000)).toBe(true);
    expect(shouldReloadOnFocus(1000, 2000)).toBe(false);
    expect(shouldReloadOnFocus(1000, 4000)).toBe(true);
    expect(shouldReloadOnFocus(9000, 1000)).toBe(true);
  });
});
