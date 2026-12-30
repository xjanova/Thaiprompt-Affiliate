/**
 * คณิต/ข้อความของกระเป๋าเงิน (ไม่มี React — เทสต์ได้ตรงๆ)
 *
 * - ตัวเลขจาก server บางค่าเป็นข้อความ เช่น "2196.00" → toMoney ก่อนบวกทุกครั้ง ไม่งั้นกลายเป็นต่อข้อความ
 * - ค่าธรรมเนียมคิดจากกติกาที่ server ส่งมาเท่านั้น ห้ามฮาร์ดโค้ดอัตราในแอป
 */

/** แปลงยอดเงินจาก server เป็นตัวเลข (อ่านไม่ออก = 0) */
export const toMoney = (value: unknown): number => {
  const n = typeof value === 'string' ? Number(value.replace(/,/g, '')) : Number(value);
  return Number.isFinite(n) ? n : 0;
};

/** แปลงตัวเลขจาก server แบบแยก "ไม่ได้ส่งมา/อ่านไม่ออก" (null) ออกจาก 0 */
export const readMoney = (value: unknown): number | null => {
  if (typeof value === 'number') return Number.isFinite(value) ? value : null;
  if (typeof value !== 'string' || value.trim() === '') return null;
  const n = Number(value.replace(/,/g, ''));
  return Number.isFinite(n) ? n : null;
};

/**
 * ปัดเป็น 2 ตำแหน่งแบบเดียวกับ round() ของ server
 *
 * @example roundSatang(10.075) // 10.08 (Math.round(n * 100) / 100 ได้ 10.07)
 */
export const roundSatang = (value: number): number => Math.round(Number((value * 100).toFixed(6))) / 100;

/** กติกาค่าธรรมเนียมการโอนจาก GET /wallet → transferPolicy */
export interface TransferPolicy {
  fee_type: 'fixed' | 'percentage' | string;
  fee_amount: number;
  fee_min: number;
  fee_max: number;
  min_amount: number;
  daily_limit?: number | null;
  daily_remaining?: number | null;
}

/** ค่าธรรมเนียมโอน (สูตรเดียวกับ WalletSetting::calculateTransferFee) */
export const transferFee = (policy: TransferPolicy | null | undefined, amount: number): number => {
  if (!policy || !(amount > 0)) return 0;
  const rate = toMoney(policy.fee_amount);
  const raw = policy.fee_type === 'percentage' ? (amount * rate) / 100 : rate;
  return roundSatang(Math.max(toMoney(policy.fee_min), Math.min(toMoney(policy.fee_max), raw)));
};

/**
 * ยอดเติมเงินที่เข้ากระเป๋าจริง + เศษสตางค์ที่ระบบเติมไว้จับคู่ยอดโอน
 *
 * @example topupCredit({ amount: '500.37', credit_amount: 500 }) // { credit: 500, extra: 0.37 }
 */
export const topupCredit = (
  tx: { amount?: unknown; credit_amount?: unknown } | null | undefined
): { credit: number; extra: number } => {
  const pay = toMoney(tx?.amount);
  // server รุ่นเก่าไม่ส่ง credit_amount → ใช้ยอดที่โอน
  const credit = tx?.credit_amount === null || tx?.credit_amount === undefined ? pay : toMoney(tx.credit_amount);
  return { credit, extra: Math.max(0, roundSatang(pay - credit)) };
};

/** ยอดถอนเกินยอดในกระเป๋าไหม (เทียบเป็นสตางค์) */
export const exceedsBalance = (amount: number, balance: unknown): boolean =>
  Math.round(amount * 100) > Math.round(toMoney(balance) * 100);

/** ข้อความหน้ากระเป๋าถูกล็อก — แยก "ใส่ PIN ผิด" (รอแล้วหาย) กับ "ถูกทีมงานระงับ" (ต้องติดต่อ) */
export const walletLockNotice = (info: {
  lock_reason?: string | null;
  lock_message?: string | null;
}): { title: string; message: string; suspended: boolean } => {
  if (info.lock_reason === 'suspended') {
    return {
      title: 'กระเป๋าเงินถูกระงับ',
      message: info.lock_message || 'กระเป๋าเงินถูกระงับการใช้งาน กรุณาติดต่อทีมงาน',
      suspended: true,
    };
  }
  return {
    title: 'กระเป๋าเงินถูกล็อกชั่วคราว',
    message:
      info.lock_message ||
      (info.lock_reason === 'pin_locked'
        ? 'ใส่ PIN ผิดหลายครั้ง ลองใหม่อีกครั้งภายหลังนะ'
        : 'ลองใหม่อีกครั้งภายหลัง ถ้ายังใช้ไม่ได้ ติดต่อทีมงานนะ'),
    suspended: false,
  };
};

/** รายชื่อธนาคารสำรอง (ใช้เมื่อ server รุ่นเก่าไม่ส่ง banks) — ชุดเดียวกับหน้าเว็บ */
export const FALLBACK_PAYOUT_BANKS: string[] = [
  'ธนาคารกรุงเทพ',
  'ธนาคารกสิกรไทย',
  'ธนาคารไทยพาณิชย์',
  'ธนาคารกรุงไทย',
  'ธนาคารกรุงศรีอยุธยา',
  'ธนาคารทหารไทยธนชาต',
  'ธนาคารออมสิน',
  'ธนาคารอาคารสงเคราะห์',
  'ธนาคารเพื่อการเกษตรและสหกรณ์การเกษตร',
  'ธนาคารเกียรตินาคินภัทร',
  'ธนาคารซีไอเอ็มบีไทย',
  'ธนาคารทิสโก้',
  'ธนาคารยูโอบี',
  'ธนาคารแลนด์ แอนด์ เฮ้าส์',
  'ธนาคารไอซีบีซี (ไทย)',
];

/** ชื่อธนาคารที่เลือกได้ตอนเพิ่มบัญชีรับเงิน */
export const payoutBankNames = (banks: unknown): string[] => {
  const names = Array.isArray(banks)
    ? banks
        .map((b) => (b && typeof (b as { name?: unknown }).name === 'string' ? (b as { name: string }).name.trim() : ''))
        .filter((name, i, all) => name !== '' && all.indexOf(name) === i)
    : [];
  return names.length > 0 ? names : FALLBACK_PAYOUT_BANKS;
};

/** รายละเอียดยอดของคำขอถอน: ได้รับจริงเท่าไร หักอะไรบ้าง (จบแบบไม่โอน = บอกว่าเงินคืนแล้ว) */
export const withdrawalBreakdown = (
  w: { status: string; amount: unknown; fee: unknown; tax: unknown; net_amount: unknown },
  baht: (n: number) => string
): string => {
  if (w.status === 'rejected' || w.status === 'cancelled') return 'เงินคืนเข้ากระเป๋าแล้ว';
  const fee = toMoney(w.fee);
  const tax = toMoney(w.tax);
  return [
    `${w.status === 'completed' ? 'ได้รับ' : 'จะได้รับ'} ${baht(toMoney(w.net_amount))}`,
    ...(fee > 0 ? [`ค่าธรรมเนียม ${baht(fee)}`] : []),
    ...(tax > 0 ? [`ภาษี ${baht(tax)}`] : []),
  ].join(' · ');
};

/**
 * คำขอถอนที่เกิดหลังเลข afterId ด้วยยอดและบัญชีเดียวกัน — ใช้ตอนเน็ตหลุดแล้วไม่รู้ว่าคำขอที่ส่งไปเข้าระบบหรือยัง
 * (คำขอเก่ายอดเท่ากันไม่นับ · server ไม่บอกเลขบัญชี = เทียบแค่ยอด)
 */
export const findNewWithdrawal = <W extends { id: number; amount: number; payment_method?: { account_last4?: string | null } | null }>(
  items: W[],
  sent: { afterId: number; amount: number; accountLast4?: string | null }
): W | undefined =>
  items.find((w) => {
    const last4 = w.payment_method?.account_last4;
    return (
      w.id > sent.afterId &&
      Math.abs(w.amount - sent.amount) < 0.005 &&
      (!last4 || !sent.accountLast4 || String(last4) === String(sent.accountLast4))
    );
  });

/** ใส่ PIN ผิด: เติมจำนวนครั้งที่เหลือเฉพาะเมื่อข้อความจาก server ยังไม่บอก */
export const pinErrorText = (message: string, attemptsRemaining: unknown): string => {
  const left = readMoney(attemptsRemaining);
  return left === null || message.includes(String(left)) ? message : `${message} (ลองได้อีก ${left} ครั้ง)`;
};

// =====================================================
// ภาษีหัก ณ ที่จ่ายตอนถอน — จัดข้อความจากตัวเลขของ server เท่านั้น ห้ามคำนวณภาษีเองในแอป
// =====================================================

/**
 * อัตราภาษีเป็นข้อความ
 *
 * @example formatTaxRate(1.5) // '1.5%' · formatTaxRate(3) // '3%'
 */
export const formatTaxRate = (rate: number): string => `${Number(rate.toFixed(2))}%`;

/** ป้ายสั้นของอัตรา (0 = ไม่หัก) */
export const taxRateLabel = (rate: number): string => (rate > 0 ? `หัก ${formatTaxRate(rate)}` : 'ไม่หักภาษี');

/** ภาษีของเงินส่วนหนึ่ง: หักเท่าไร แพลตฟอร์มออกให้เท่าไร */
export const taxLineDetail = (
  line: { rate: number | null; tax: number; platform_share: number },
  baht: (n: number) => string
): string =>
  [
    line.tax > 0
      ? `${line.rate !== null && line.rate > 0 ? `หัก ${formatTaxRate(line.rate)} = ` : 'หัก '}${baht(line.tax)}`
      : line.rate !== null && line.rate > 0
        ? // ยอดน้อยจนภาษีปัดเป็นศูนย์
          `หัก ${formatTaxRate(line.rate)} = ${baht(0)}`
        : 'ไม่หักภาษี',
    ...(line.platform_share > 0 ? [`แพลตฟอร์มออกให้ ${baht(line.platform_share)}`] : []),
  ].join(' · ');

/** เหตุผลของกติกาภาษี — ใช้ข้อความจาก server ก่อน ไม่มีจึงเขียนจากอัตราที่ server ส่งมา */
export const taxRuleReason = (rule: { rate: number; platform_rate: number; reason: string }): string => {
  if (rule.reason) return rule.reason;
  if (rule.platform_rate > 0) {
    return rule.rate > 0
      ? `คุณจ่าย ${formatTaxRate(rule.rate)} แพลตฟอร์มออกให้อีก ${formatTaxRate(rule.platform_rate)}`
      : `แพลตฟอร์มออกภาษีให้ทั้งหมด ${formatTaxRate(rule.platform_rate)}`;
  }
  return rule.rate > 0 ? `หักภาษี ณ ที่จ่าย ${formatTaxRate(rule.rate)} ทุกครั้งที่ถอน` : 'ไม่หักภาษีตอนถอน';
};

/** กลับมาที่หน้าแล้วควรโหลดใหม่ไหม (เพิ่งโหลดไม่กี่วินาทีก่อน = ไม่ต้อง) */
export const shouldReloadOnFocus = (lastLoadedAt: number, now: number, minIntervalMs = 3000): boolean =>
  lastLoadedAt <= 0 || now < lastLoadedAt || now - lastLoadedAt >= minIntervalMs;

/** สถานะที่ใช้แสดง: เงินที่ล็อกไว้บอกว่ายังล็อกหรือคืนแล้ว (ตัดจริงแล้ว = รายการปกติ) */
export const walletTxStatus = (status: unknown, holdState?: unknown): string => {
  const base = typeof status === 'string' && status ? status : 'completed';
  return base === 'completed' && (holdState === 'held' || holdState === 'released') ? holdState : base;
};
