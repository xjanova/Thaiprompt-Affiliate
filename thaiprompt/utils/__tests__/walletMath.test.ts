import { describe, expect, it } from '@jest/globals';
import {
  FALLBACK_PAYOUT_BANKS,
  exceedsBalance,
  findNewWithdrawal,
  payoutBankNames,
  pinErrorText,
  readMoney,
  roundSatang,
  shouldReloadOnFocus,
  taxLineDetail,
  taxRateLabel,
  taxRuleReason,
  toMoney,
  walletTxStatus,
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

describe('pinErrorText', () => {
  it('server บอกจำนวนครั้งแล้ว = ไม่บอกซ้ำ · ยังไม่บอก = เติมให้ · ไม่รู้จำนวน = ข้อความเดิม', () => {
    expect(pinErrorText('PIN ไม่ถูกต้อง (เหลือ 3 ครั้ง)', 3)).toBe('PIN ไม่ถูกต้อง (เหลือ 3 ครั้ง)');
    expect(pinErrorText('PIN ไม่ถูกต้อง', '3')).toBe('PIN ไม่ถูกต้อง (ลองได้อีก 3 ครั้ง)');
    for (const unknown of [undefined, null, '', 'abc']) expect(pinErrorText('PIN ไม่ถูกต้อง', unknown)).toBe('PIN ไม่ถูกต้อง');
  });
});

describe('findNewWithdrawal', () => {
  const row = (id: number, amount = 500, last4: string | null = '1234') => ({ id, amount, payment_method: last4 ? { account_last4: last4 } : null });
  const sent = { afterId: 5, amount: 500, accountLast4: '1234' };
  it('นับเฉพาะคำขอใหม่ที่ยอดและบัญชีตรงกัน', () => {
    expect(findNewWithdrawal([row(5), row(4)], sent)).toBeUndefined();
    expect(findNewWithdrawal([row(6, 300), row(7, 500, '9999')], sent)).toBeUndefined();
    expect(findNewWithdrawal([row(8), row(5)], sent)?.id).toBe(8);
    // server รุ่นเก่าไม่บอกบัญชี = เทียบแค่ยอด
    expect(findNewWithdrawal([row(8, 500, null)], sent)?.id).toBe(8);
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

describe('ข้อความภาษีตอนถอน (ตัวเลขมาจาก server)', () => {
  const baht = (n: number) => `฿${n.toFixed(2)}`;

  it('อัตราเป็นข้อความ ไม่มีเศษทศนิยมลอย · 0 = ไม่หักภาษี', () => {
    expect(taxRateLabel(3)).toBe('หัก 3%');
    expect(taxRateLabel(1.5)).toBe('หัก 1.5%');
    expect(taxRateLabel(0.1 + 0.2)).toBe('หัก 0.3%');
    expect(taxRateLabel(0)).toBe('ไม่หักภาษี');
  });

  it('รายละเอียดต่อส่วน: หักเท่าไร แพลตฟอร์มออกให้เท่าไร', () => {
    expect(taxLineDetail({ rate: 1.5, tax: 6, platform_share: 6 }, baht)).toBe('หัก 1.5% = ฿6.00 · แพลตฟอร์มออกให้ ฿6.00');
    expect(taxLineDetail({ rate: 0, tax: 0, platform_share: 0 }, baht)).toBe('ไม่หักภาษี');
    // ยอดน้อยจนภาษีปัดเป็นศูนย์ ≠ ไม่หักภาษี
    expect(taxLineDetail({ rate: 3, tax: 0, platform_share: 0 }, baht)).toBe('หัก 3% = ฿0.00');
    // server ไม่บอกอัตรา → บอกแค่ยอดที่หัก
    expect(taxLineDetail({ rate: null, tax: 15, platform_share: 0 }, baht)).toBe('หัก ฿15.00');
  });

  it('เหตุผล: ใช้ของ server ก่อน · ไม่มีจึงเขียนจากอัตรา', () => {
    expect(taxRuleReason({ rate: 3, platform_rate: 0, reason: 'จาก server' })).toBe('จาก server');
    expect(taxRuleReason({ rate: 1.5, platform_rate: 1.5, reason: '' })).toBe('คุณจ่าย 1.5% แพลตฟอร์มออกให้อีก 1.5%');
    expect(taxRuleReason({ rate: 0, platform_rate: 3, reason: '' })).toBe('แพลตฟอร์มออกภาษีให้ทั้งหมด 3%');
    expect(taxRuleReason({ rate: 0, platform_rate: 0, reason: '' })).toBe('ไม่หักภาษีตอนถอน');
  });

  it('readMoney แยก "ไม่ได้ส่งมา" ออกจาก 0', () => {
    expect(readMoney('1,234.50')).toBe(1234.5);
    expect(readMoney(0)).toBe(0);
    for (const bad of [undefined, null, '', ' ', 'abc', NaN, true, {}]) expect(readMoney(bad)).toBeNull();
  });
});

describe('walletTxStatus', () => {
  it('เงินที่ล็อกไว้แสดงต่างจากที่จ่ายแล้ว', () => {
    expect(walletTxStatus('completed', 'held')).toBe('held');
    expect(walletTxStatus('completed', 'released')).toBe('released');
    expect(walletTxStatus('completed', 'captured')).toBe('completed');
    expect(walletTxStatus('failed', 'held')).toBe('failed');
    expect(walletTxStatus(undefined)).toBe('completed');
  });
});
