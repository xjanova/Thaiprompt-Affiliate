/**
 * ถอนเงิน — ใช้ API ถอนเงินชุดเดียวกับเว็บ (E2: WithdrawalService + PIN) · ธีมรอยัล น้ำเงินกรมท่า-ทอง
 *
 * ลำดับ: GET /wallet/withdraw/info → (ยังไม่ยืนยันตัวตน: ไป KYC) → (ยังไม่มี PIN: ตั้ง PIN)
 *        → (ยังไม่มีบัญชี: เพิ่มบัญชี) → กรอกยอด (preview จาก server) → ใส่ PIN → POST /wallet/withdraw
 *
 * ค่าธรรมเนียม / ภาษี / ขั้นต่ำ มาจาก server ทั้งหมด — ห้ามฮาร์ดโค้ดในแอป
 *
 * ภาษีหัก ณ ที่จ่าย (2026-12-23): หักทุกครั้งที่ถอน อัตราตามที่มาของเงิน
 *   - ยังไม่กรอกยอด → TaxPolicyCard (อัตรา + เหตุผลของเงินที่มีอยู่) · กรอกแล้ว → แยกภาษีทีละส่วนตาม preview
 *   - ส่ง expected_net_amount (ยอดสุทธิที่เห็นในแผ่น PIN) ไปด้วย · server ตอบ 409 AMOUNTS_CHANGED = ยังไม่กันเงิน
 *     → แสดงยอดใหม่ในแผ่นเดิม ล้าง PIN แล้วให้ยืนยันใหม่ด้วย Idempotency-Key ใหม่
 *   - เน็ตหลุด/ตอบช้าแล้วกดยอดเดิมซ้ำ = ใช้คีย์เดิมเสมอ แม้ยอดสุทธิที่เห็นจะขยับ (คีย์ใหม่ตอนนั้น = เสี่ยงถอนซ้ำ)
 *   - server รุ่นเก่าไม่ส่งรายละเอียดภาษี = หน้าจอทำงานแบบเดิม
 *
 * จัดการบัญชีรับเงิน (ปุ่มจุดสามจุดท้ายแถว):
 *   - ตั้งเป็นบัญชีหลัก → ถามยืนยัน → POST /wallet/bank-accounts/{id}/default
 *   - ลบบัญชี → ถามยืนยันพร้อม PIN → POST /wallet/bank-accounts/{id}/delete
 *     (มีคำขอถอนค้าง = 409 IN_USE · PIN ผิด = บอกจำนวนครั้งที่เหลือ · ลบบัญชีหลัก = server ตั้งบัญชีอื่นเป็นหลักให้)
 *
 *   - เลือกว่าบัญชีใช้กับกระเป๋าไหน → ยืนยันด้วย PIN → POST /wallet/bank-accounts/{id}/wallets
 *
 * หน้าตา: การ์ดยอดเงินน้ำเงินแบบบัตรโลหะ · บัญชีรับเงินเป็นแถวในการ์ดเดียว (เลือกแบบวิทยุ)
 *         ตัวเลขถอนตัวใหญ่ · ฟอร์ม PIN/บัญชีเป็นการ์ดขาวหัวไอคอน · ธนาคารเลือกเป็นแถว
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  StyleSheet,
  View,
} from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import { router, useLocalSearchParams } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { guardKycRequired } from '@/services/ekyc/kycGate';
import { useAuthStore } from '@/stores/authStore';
import {
  accountWallets,
  addPayoutAccount,
  cancelWithdrawal,
  deletePayoutAccount,
  getPayoutAccounts,
  getWithdrawInfo,
  getWithdrawals,
  normalizeWithdrawPreview,
  previewWithdraw,
  OWN_WALLET_LABELS,
  toOwnWallet,
  type OwnWallet,
  setDefaultPayoutAccount,
  setPayoutAccountWallets,
  setWalletPin,
  uploadPayoutAccountProof,
  withdraw,
  type PayoutAccount,
  type WithdrawInfo,
  type WithdrawPreview,
  type Withdrawal,
} from '@/services/api/accountApi';
import { newIdempotencyKey } from '@/services/api/client';
import {
  Button3D,
  Card3D,
  Chip,
  ConsentSheet,
  EmptyState,
  Icon,
  OnHeaderProvider,
  Pill,
  PriceText,
  Screen,
  SectionHeader,
  formatBaht,
  openWebsite,
  resultHaptic,
  selectionHaptic,
  type IconName,
} from '@/components/ui';
import { WEB_PROFILE_PATH } from '@/utils/accountEmail';
import { IconTile, MoneyInput, MoneyText, NavyCard, type TileTone } from '@/components/wallet/WalletKit';
import { AccountWalletsPicker, PICK_WALLET_ERROR } from '@/components/wallet/AccountWallets';
import { TaxPolicyCard, TaxSplitLines, WithdrawAmounts } from '@/components/wallet/WithdrawTax';
import {
  exceedsBalance,
  findNewWithdrawal,
  payoutBankNames,
  pinErrorText,
  roundSatang,
  walletLockNotice,
  withdrawalBreakdown,
} from '@/utils/walletMath';
import { useTheme, spacing, radii, typography, type Tone } from '@/theme';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';

const WITHDRAWAL_TONE: Record<string, Tone> = {
  pending: 'warning',
  processing: 'info',
  approved: 'info',
  completed: 'success',
  rejected: 'danger',
  cancelled: 'neutral',
};

/** โทนป้าย → โทนกล่องไอคอน (neutral = น้ำเงิน) */
const TILE_TONE: Record<Tone, TileTone> = {
  neutral: 'navy',
  gold: 'gold',
  success: 'success',
  danger: 'danger',
  info: 'info',
  warning: 'warning',
};

/** เก็บเฉพาะตัวเลข + ทศนิยม 2 ตำแหน่ง */
const sanitizeAmount = (text: string): string => {
  const cleaned = text.replace(/[^0-9.]/g, '');
  const [intPart, ...rest] = cleaned.split('.');
  if (rest.length === 0) return intPart.slice(0, 9);
  return `${intPart.slice(0, 9)}.${rest.join('').slice(0, 2)}`;
};

const onlyDigits = (text: string, max: number) => text.replace(/\D/g, '').slice(0, max);

const sameMoney = (a: number, b: number): boolean => Math.abs(a - b) < 0.005;

/** วันเวลาของคำขอ (อ่านไม่ได้ = ว่าง) */
const requestTime = (value: unknown): string => {
  const d = typeof value === 'string' && value ? new Date(value) : null;
  return d && Number.isFinite(d.getTime())
    ? d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
    : '';
};

/** ช่วงยอดที่ถอนได้ต่อครั้ง (server ไม่กำหนดด้านไหน = ไม่พูดถึงด้านนั้น) */
const limitsText = ({ min_amount: min, max_amount: max }: WithdrawInfo['limits']): string => {
  if (min > 0 && max > 0) return `ถอนได้ครั้งละ ${formatBaht(min)} – ${formatBaht(max)}`;
  if (max > 0) return `ถอนได้ครั้งละไม่เกิน ${formatBaht(max)}`;
  return min > 0 ? `ถอนได้ครั้งละ ${formatBaht(min)} ขึ้นไป` : '';
};

/** คำขอที่กำลังให้ยืนยันในแผ่น PIN — ล็อกค่าไว้ตอนเปิดแผ่น ตัวเลขที่เห็น = ตัวเลขที่ส่ง */
interface WithdrawDraft {
  amount: number;
  account: PayoutAccount;
  note: string;
  preview: WithdrawPreview;
  /** ยอดสุทธิที่เห็นก่อนหน้า (มีค่า = server แจ้งว่ายอดเปลี่ยน กำลังให้ยืนยันรอบใหม่) */
  previousNet: number | null;
}

// =====================================================
// ช่องกรอกแบบธีม (พื้นยุบ มุม 14 · โฟกัส = ขอบทอง)
// =====================================================

const Field = ({
  label,
  hint,
  icon,
  onFocus,
  onBlur,
  ...inputProps
}: React.ComponentProps<typeof TextInput> & { label: string; hint?: string; icon?: IconName }) => {
  const { colors } = useTheme();
  const [focused, setFocused] = useState(false);
  return (
    <View style={styles.field}>
      <Text style={[typography.caption, styles.fieldLabel, { color: colors.textMuted }]}>{label}</Text>
      <View
        style={[
          styles.inputBox,
          { backgroundColor: colors.inset, borderColor: focused ? colors.gold : colors.border },
        ]}
      >
        {!!icon && <Icon name={icon} size={19} color={focused ? colors.goldDeep : colors.textFaint} />}
        <TextInput
          placeholderTextColor={colors.textFaint}
          selectionColor={colors.gold}
          {...inputProps}
          onFocus={(e) => {
            setFocused(true);
            onFocus?.(e);
          }}
          onBlur={(e) => {
            setFocused(false);
            onBlur?.(e);
          }}
          style={[styles.input, { color: colors.textStrong }, inputProps.style]}
          accessibilityLabel={label}
        />
      </View>
      {!!hint && <Text style={[typography.micro, { color: colors.textFaint }]}>{hint}</Text>}
    </View>
  );
};

/** ข้อความผิดพลาดใต้ฟอร์ม (กล่องแดงอ่อน + ไอคอน) */
const ErrorNote = ({ text }: { text: string }) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.errorNote, { backgroundColor: colors.dangerSoft }]} accessibilityRole="alert">
      <Icon name="warning-circle" size={18} color={colors.danger} />
      <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>{text}</Text>
    </View>
  );
};

/** (2026-12-23) มียอดค้างชำระ → บอกก่อนกรอกอะไร ว่ายังถอนไม่ได้และค้างเท่าไร */
const DebtNotice = ({ amount }: { amount: number }) => {
  const { colors } = useTheme();
  return (
    <View
      style={[styles.debtNote, { backgroundColor: colors.warningSoft, borderColor: colors.warning }]}
      accessibilityRole="alert"
    >
      <Icon name="warning" size={20} color={colors.warning} weight="fill" />
      <View style={styles.flex}>
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
          มียอดค้างชำระ {formatBaht(amount, { decimals: 2 })} ยังถอนเงินไม่ได้
        </Text>
        <Text style={[typography.bodySm, { color: colors.text }]}>
          ระบบจะหักจากรายได้ครั้งถัดไปให้เอง หักครบแล้วจึงถอนได้
        </Text>
      </View>
    </View>
  );
};

/** วงเลือกแบบวิทยุ (เลือก = วงทองติ๊ก) */
const Radio = ({ checked }: { checked: boolean }) => {
  const { colors } = useTheme();
  return checked ? (
    <View style={[styles.radio, { backgroundColor: colors.gold, borderColor: colors.gold }]}>
      <Icon name="check" size={13} color={colors.textOnGold} weight="bold" />
    </View>
  ) : (
    <View style={[styles.radio, { borderColor: colors.border, backgroundColor: colors.card }]} />
  );
};

/** หัวการ์ดฟอร์ม: กล่องไอคอนทอง + หัวข้อ + คำอธิบาย */
const FormHead = ({ icon, title, lead }: { icon: IconName; title: string; lead?: string }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.formHead}>
      <IconTile icon={icon} tone="gold" size={48} weight="fill" />
      <View style={styles.flex}>
        <Text style={[typography.h2, { color: colors.textStrong }]}>{title}</Text>
        {!!lead && <Text style={[typography.bodySm, { color: colors.textMuted }]}>{lead}</Text>}
      </View>
    </View>
  );
};

// =====================================================
// ตั้ง PIN
// =====================================================

/**
 * (2026-12-21) ถอนได้เฉพาะบัญชีที่แอดมินยืนยันแล้ว — สถานะยืนยันของบัญชี (null = ยืนยันแล้ว/server ไม่บังคับ)
 */
const accountVerifyState = (
  m: PayoutAccount,
  required: boolean
): { label: string; tone: 'warning' | 'danger' | 'info' } | null => {
  if (!required || m.is_verified || m.verification_status === 'verified') return null;
  if (m.verification_status === 'rejected') return { label: 'ไม่ผ่าน ส่งรูปใหม่', tone: 'danger' };
  if (m.verification_status === 'pending' || m.has_proof) return { label: 'รอตรวจ', tone: 'info' };
  return { label: 'ยังไม่ยืนยัน', tone: 'warning' };
};

const PinSetupCard = ({ onDone }: { onDone: () => void }) => {
  const [pin, setPin] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState<string | null>(null);

  const submit = async () => {
    setError(null);
    if (pin.length !== 6) {
      setError('PIN ต้องเป็นตัวเลข 6 หลัก');
      return;
    }
    if (pin !== confirm) {
      setError('PIN ทั้งสองช่องไม่ตรงกัน');
      return;
    }
    const result = await setWalletPin({ pin, pin_confirmation: confirm });
    if (result.success) {
      resultHaptic('success');
      onDone();
    } else {
      resultHaptic('error');
      setError(result.message);
    }
  };

  return (
    <Card3D padding={spacing.xl}>
      <FormHead
        icon="lock-key"
        title="ตั้งรหัส PIN กระเป๋าเงิน"
        lead="ใช้ PIN 6 หลักยืนยันทุกครั้งที่ถอนเงินหรือแก้ไขบัญชีรับเงิน"
      />
      <Field label="PIN 6 หลัก" value={pin} onChangeText={(t) => setPin(onlyDigits(t, 6))} keyboardType="number-pad" secureTextEntry maxLength={6} placeholder="••••••" style={styles.pinInput} />
      <Field label="ยืนยัน PIN อีกครั้ง" value={confirm} onChangeText={(t) => setConfirm(onlyDigits(t, 6))} keyboardType="number-pad" secureTextEntry maxLength={6} placeholder="••••••" style={styles.pinInput} />
      {!!error && <ErrorNote text={error} />}
      <Button3D title="บันทึก PIN" icon="check-circle" size="lg" fullWidth onPress={submit} style={styles.cta} />
    </Card3D>
  );
};

// =====================================================
// เพิ่มบัญชีรับเงิน
// =====================================================

const AddAccountCard = ({
  banks,
  wallet,
  pickWallets,
  onDone,
  onCancel,
}: {
  /** ชื่อธนาคารที่เลือกได้ (มาจาก server) */
  banks: string[];
  /** กระเป๋าที่เปิดอยู่ */
  wallet: OwnWallet;
  /** มีหลายกระเป๋า = ให้เลือกว่าบัญชีใช้กับใบไหน */
  pickWallets: boolean;
  onDone: (created?: PayoutAccount) => void;
  onCancel?: () => void;
}) => {
  const { colors } = useTheme();
  const [type, setType] = useState<'bank_transfer' | 'promptpay'>('bank_transfer');
  const [bankName, setBankName] = useState('');
  const [accountName, setAccountName] = useState('');
  const [accountNumber, setAccountNumber] = useState('');
  const [walletTypes, setWalletTypes] = useState<OwnWallet[] | null>(null);
  const [pin, setPin] = useState('');
  const [error, setError] = useState<string | null>(null);

  const submit = async () => {
    setError(null);
    if (type === 'bank_transfer' && !bankName) {
      setError('เลือกธนาคารก่อนนะ');
      return;
    }
    if (accountName.trim().length < 2) {
      setError('กรอกชื่อบัญชีให้ตรงกับหน้าสมุดบัญชี');
      return;
    }
    const digits = accountNumber.replace(/\D/g, '');
    if (digits.length < 9 || digits.length > 30) {
      setError(type === 'promptpay' ? 'กรอกเบอร์โทรหรือเลขบัตรประชาชนที่ผูก PromptPay' : 'เลขบัญชีไม่ถูกต้อง');
      return;
    }
    if (walletTypes?.length === 0) {
      setError(PICK_WALLET_ERROR);
      return;
    }
    if (pin.length !== 6) {
      setError('กรอก PIN 6 หลักเพื่อยืนยัน');
      return;
    }
    const result = await addPayoutAccount({
      type,
      account_name: accountName.trim(),
      account_number: digits,
      ...(type === 'bank_transfer' ? { bank_name: bankName } : {}),
      ...(walletTypes ? { wallet_types: walletTypes } : {}),
      pin,
    });
    if (result.success) {
      resultHaptic('success');
      onDone(result.data);
    } else {
      resultHaptic('error');
      setError(result.message);
    }
  };

  return (
    <Card3D padding={spacing.xl}>
      <FormHead icon="bank" title="เพิ่มบัญชีรับเงิน" />
      <View style={styles.chipRow}>
        <Chip label="บัญชีธนาคาร" icon="bank" selected={type === 'bank_transfer'} onPress={() => setType('bank_transfer')} />
        <Chip label="PromptPay" icon="device-mobile" selected={type === 'promptpay'} onPress={() => setType('promptpay')} />
      </View>

      {type === 'bank_transfer' && (
        <View style={styles.field}>
          <Text style={[typography.caption, styles.fieldLabel, { color: colors.textMuted }]}>ธนาคาร</Text>
          <View style={[styles.bankList, { backgroundColor: colors.inset, borderColor: colors.border }]}>
            {banks.map((bank, index) => {
              const selected = bankName === bank;
              return (
                <Pressable
                  key={bank}
                  onPress={() => {
                    selectionHaptic();
                    setBankName(bank);
                  }}
                  accessibilityRole="radio"
                  accessibilityState={{ checked: selected }}
                  accessibilityLabel={bank}
                  style={({ pressed }) => [
                    styles.bankRow,
                    index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider },
                    selected && { backgroundColor: colors.goldSoft },
                    pressed && styles.pressedDim,
                  ]}
                >
                  <Icon name="bank" size={18} color={selected ? colors.goldDeep : colors.textFaint} weight={selected ? 'fill' : 'regular'} />
                  <Text
                    style={[
                      typography.body,
                      styles.flex,
                      { color: colors.textStrong, fontWeight: selected ? '700' : '400' },
                    ]}
                  >
                    {bank}
                  </Text>
                  <Radio checked={selected} />
                </Pressable>
              );
            })}
          </View>
        </View>
      )}

      <Field label="ชื่อบัญชี" icon="user" value={accountName} onChangeText={setAccountName} placeholder="ชื่อ-นามสกุล ตามบัญชี" maxLength={100} />
      <Field
        label={type === 'promptpay' ? 'เบอร์โทร / เลขบัตรประชาชน (PromptPay)' : 'เลขบัญชี'}
        icon={type === 'promptpay' ? 'device-mobile' : 'credit-card'}
        value={accountNumber}
        onChangeText={(t) => setAccountNumber(t.replace(/[^0-9-]/g, '').slice(0, 30))}
        keyboardType="number-pad"
        placeholder={type === 'promptpay' ? '08x-xxx-xxxx' : 'xxx-x-xxxxx-x'}
      />
      {pickWallets && <AccountWalletsPicker value={walletTypes} current={wallet} onChange={setWalletTypes} />}
      <Field label="PIN กระเป๋าเงิน" icon="lock" value={pin} onChangeText={(t) => setPin(onlyDigits(t, 6))} keyboardType="number-pad" secureTextEntry maxLength={6} placeholder="••••••" />

      {!!error && <ErrorNote text={error} />}
      <Button3D title="บันทึกบัญชี" icon="check-circle" size="lg" fullWidth onPress={submit} style={styles.cta} />
      {onCancel && <Button3D title="ยกเลิก" variant="ghost" size="sm" onPress={onCancel} style={styles.secondary} />}
    </Card3D>
  );
};

// =====================================================
// หน้าหลัก
// =====================================================

export default function WalletWithdrawScreen() {
  // ข้อมูลส่วนตัว/การเงิน — กันแคปหน้าจอและอัดหน้าจอ (ไรเดอร์รอบ 2)
  useSensitiveScreen('wallet-withdraw');
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((state) => state.isAuthenticated);

  // กระเป๋าที่จะถอน — ร้านตลาดไทยพร้อมเปิดมาพร้อม ?wallet=market · ร้าน e-commerce = shop · ไรเดอร์ = rider
  const params = useLocalSearchParams<{ wallet?: string }>();
  const [wallet, setWallet] = useState<OwnWallet>(toOwnWallet(params.wallet));
  const walletRef = useRef(wallet);

  const [info, setInfo] = useState<WithdrawInfo | null>(null);
  /** บัญชีที่ผูกไว้กับกระเป๋าใบอื่น — ถอนจากใบนี้ยังไม่ได้ แต่เปิดให้ใช้ได้ (เพิ่มซ้ำ = DUPLICATE_ACCOUNT) */
  const [otherAccounts, setOtherAccounts] = useState<PayoutAccount[]>([]);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const [accountId, setAccountId] = useState<number | null>(null);
  const [amount, setAmount] = useState('');
  const [note, setNote] = useState('');
  const [preview, setPreview] = useState<WithdrawPreview | null>(null);
  const [previewLoading, setPreviewLoading] = useState(false);
  /** คิดยอดไม่สำเร็จ (เน็ตหลุด/ระบบไม่ว่าง) — retryable = มีปุ่มลองใหม่ */
  const [previewError, setPreviewError] = useState<{ message: string; retryable: boolean } | null>(null);
  const [previewRetry, setPreviewRetry] = useState(0);
  const [showAddAccount, setShowAddAccount] = useState(false);

  /** เปิดแผ่นใส่ PIN = มีคำขอรอยืนยัน */
  const [draft, setDraft] = useState<WithdrawDraft | null>(null);
  const [pin, setPin] = useState('');
  const [pinError, setPinError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const [history, setHistory] = useState<Withdrawal[]>([]);

  // ลบบัญชีรับเงิน (ยืนยันด้วย PIN)
  const [removeTarget, setRemoveTarget] = useState<PayoutAccount | null>(null);
  const [removePin, setRemovePin] = useState('');
  const [removeError, setRemoveError] = useState<string | null>(null);
  // เลือกกระเป๋าที่ใช้บัญชีนี้ (ยืนยันด้วย PIN)
  const [walletsTarget, setWalletsTarget] = useState<PayoutAccount | null>(null);
  const [walletsPick, setWalletsPick] = useState<OwnWallet[] | null>(null);
  const [walletsPin, setWalletsPin] = useState('');
  const [walletsError, setWalletsError] = useState<string | null>(null);
  /** กันกดตั้งบัญชีหลัก/ลบซ้อนกัน */
  const accountBusyRef = useRef(false);
  /** กำลังส่งรูปหน้าสมุดบัญชี (id บัญชี) */
  const [proofUploadingId, setProofUploadingId] = useState<number | null>(null);

  const mountedRef = useRef(true);
  const previewReq = useRef(0);
  /**
   * Idempotency-Key ต่อ (ยอด, บัญชี, หมายเหตุ) — กดซ้ำด้วยข้อมูลเดิมหลังเน็ตหลุดจะใช้คีย์เดิม
   * ห้ามเอายอดสุทธิมาคิดด้วย: คำขอแรกอาจสำเร็จแล้วและทำให้ยอดสุทธิขยับ คีย์ใหม่จะกลายเป็นถอนซ้ำ
   * ล้างเมื่อรู้ผลแน่นอนแล้วเท่านั้น (สำเร็จ / AMOUNTS_CHANGED / เจอคำขอนั้นในประวัติ)
   */
  const idempotencyRef = useRef<{ signature: string; key: string } | null>(null);
  /** คำขอที่ส่งแล้วไม่รู้ผล — ประวัติรอบไหนเจอคำขอนี้ก็ล้างคีย์ได้ ไม่งั้นการถอนยอดเดิมครั้งถัดไปจะได้คำตอบเก่า */
  const unresolvedRef = useRef<{ key: string; afterId: number; amount: number; accountLast4: string; note: string } | null>(null);
  /** แผ่น PIN เปิดอยู่ — ห้ามล้างคีย์ระหว่างนี้ ผู้ใช้อาจกำลังกดซ้ำคำขอเดิมโดยยังไม่เห็นประวัติใหม่ (คีย์ใหม่ = ถอนซ้ำ) */
  const pinSheetOpenRef = useRef(false);
  /** กันส่งคำขอถอนซ้อนกัน (แตะสองครั้งติดกันก่อนหน้าจอวาดใหม่) */
  const submittingRef = useRef(false);
  const cancellingRef = useRef(false);
  /** เลขคำขอล่าสุดที่รู้จัก (null = ยังโหลดประวัติไม่ได้) — ใช้แยกคำขอใหม่ตอนเน็ตหลุด/ตอบช้า */
  const lastRequestIdRef = useRef<number | null>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // ---------- โหลดข้อมูล ----------
  /** โหลดคำขอถอนล่าสุด (โหลดไม่สำเร็จ = คงรายการเดิมไว้) */
  const loadHistory = useCallback(async () => {
    const result = await getWithdrawals(1);
    if (!mountedRef.current || !result.success) return;
    const { items } = result.data;
    lastRequestIdRef.current = items.reduce((max, w) => Math.max(max, w.id), 0);
    setHistory(items.slice(0, 5));

    // คำขอที่เคยไม่รู้ผลโผล่ในประวัติแล้ว → รู้ผลแน่นอน บอกผู้ใช้ แล้วครั้งถัดไปใช้คีย์ใหม่ได้
    const sent = unresolvedRef.current;
    const found = sent && !pinSheetOpenRef.current ? findNewWithdrawal(items, sent) : undefined;
    if (sent && found) {
      unresolvedRef.current = null;
      if (idempotencyRef.current?.key === sent.key) idempotencyRef.current = null;
      setAmount((current) => (sameMoney(Number(current) || 0, sent.amount) ? '' : current));
      setNote((current) => (current.trim().slice(0, 200) === sent.note ? '' : current));
      const closed = found.status === 'rejected' || found.status === 'cancelled';
      Alert.alert(
        'ส่งคำขอถอนเงินแล้ว',
        `พบคำขอถอน ${formatBaht(found.amount, { decimals: 2 })} ในรายการล่าสุดแล้ว ${closed ? `สถานะ: ${found.status_label}` : 'ไม่ต้องกดซ้ำนะ'}`,
        [{ text: 'ตกลง' }]
      );
    }
  }, []);

  const loadInfo = useCallback(async (mode: 'initial' | 'refresh' = 'initial') => {
    if (!mountedRef.current) return;
    if (!isAuthenticated) {
      setLoading(false);
      return;
    }
    if (mode === 'refresh') setRefreshing(true);
    const [result, accounts] = await Promise.all([getWithdrawInfo(wallet), getPayoutAccounts()]);
    // สลับกระเป๋าไปแล้ว → ทิ้งคำตอบของกระเป๋าเดิม
    if (!mountedRef.current || walletRef.current !== wallet) return;
    if (result.success) {
      setInfo(result.data);
      setLoadError(null);
      const methods = result.data.payment_methods;
      // โหลดรายการทั้งหมดไม่สำเร็จ = ไม่แสดงส่วนบัญชีของกระเป๋าอื่น (ถอนได้ตามปกติ)
      const all = accounts.success && Array.isArray(accounts.data?.items) ? accounts.data.items : [];
      setOtherAccounts(all.filter((a) => !methods.some((m) => m.id === a.id)));
      setAccountId((current) => {
        if (current && methods.some((m) => m.id === current)) return current;
        return (methods.find((m) => m.is_default) || methods[0])?.id ?? null;
      });
    } else if (!info) {
      setLoadError(result.message);
    }
    setLoading(false);
    setRefreshing(false);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isAuthenticated, wallet]);

  /** สลับกระเป๋า — ยอด/ผลคำนวณของกระเป๋าเดิมใช้ต่อไม่ได้ */
  const switchWallet = (next: OwnWallet) => {
    if (next === walletRef.current || submittingRef.current) return;
    walletRef.current = next;
    selectionHaptic();
    setInfo(null);
    setPreview(null);
    setAmount('');
    setLoadError(null);
    setLoading(true);
    setWallet(next);
  };

  useEffect(() => {
    loadInfo('initial');
    loadHistory();
  }, [loadInfo, loadHistory]);

  // ---------- preview จาก server (debounce 500ms) ----------
  const amountNum = Number(amount) || 0;
  useEffect(() => {
    // เลขรอบใหม่ทุกครั้งที่ยอดเปลี่ยน — คำตอบของยอดเก่าที่มาช้าต้องไม่ทับยอดใหม่
    const req = ++previewReq.current;
    setPreviewError(null);
    if (!info || amountNum <= 0) {
      setPreview(null);
      setPreviewLoading(false);
      return;
    }
    setPreviewLoading(true);
    const timer = setTimeout(async () => {
      const result = await previewWithdraw(amountNum, wallet);
      if (!mountedRef.current || req !== previewReq.current) return;
      if (result.success) {
        setPreview(result.data);
      } else {
        setPreview(null);
        setPreviewError({
          message: result.message,
          retryable: result.status === 0 || result.status === 429 || result.status >= 500 || result.code === 'SERVER_ERROR',
        });
      }
      setPreviewLoading(false);
    }, 500);
    return () => clearTimeout(timer);
  }, [amountNum, info, previewRetry, wallet]);

  const selectedAccount: PayoutAccount | null = useMemo(
    () => info?.payment_methods.find((m) => m.id === accountId) || null,
    [info, accountId]
  );

  const requireVerifiedBank = info?.require_verified_bank === true;
  const selectedVerify = selectedAccount ? accountVerifyState(selectedAccount, requireVerifiedBank) : null;

  const debtAmount = info?.blocking_debt_amount ?? 0;
  /** ยอดเกินเงินในกระเป๋า — รู้ได้ทันทีไม่ต้องรอ server (server ตรวจซ้ำอีกครั้งตอนถอน) */
  const overBalance = !!info && exceedsBalance(amountNum, info.balance);

  const canContinue =
    !!info &&
    !!selectedAccount &&
    !selectedVerify &&
    debtAmount <= 0 &&
    amountNum > 0 &&
    !overBalance &&
    !previewLoading &&
    !!preview &&
    // ยอดที่คิดมาต้องเป็นของยอดที่กรอกอยู่ตอนนี้
    sameMoney(preview.amount, amountNum) &&
    preview.net_amount > 0 &&
    preview.errors.length === 0;

  // ---------- ยืนยันด้วย PIN ----------
  const openPinSheet = () => {
    if (!canContinue || !preview || !selectedAccount || submittingRef.current) return;
    setPin('');
    setPinError(null);
    pinSheetOpenRef.current = true;
    setDraft({
      amount: amountNum,
      account: selectedAccount,
      note: note.trim().slice(0, 200),
      preview,
      previousNet: null,
    });
  };

  const closePinSheet = () => {
    pinSheetOpenRef.current = false;
    setDraft(null);
    setPin('');
  };

  const submitWithdraw = async () => {
    if (!draft || submittingRef.current) return;
    if (pin.length !== 6) {
      setPinError('กรอก PIN 6 หลัก');
      return;
    }
    submittingRef.current = true;
    setSubmitting(true);
    setPinError(null);
    try {
      await sendWithdraw(draft, pin);
    } finally {
      submittingRef.current = false;
      if (mountedRef.current) setSubmitting(false);
    }
  };

  const sendWithdraw = async (request: WithdrawDraft, pinCode: string) => {
    const signature = `${wallet}|${request.amount.toFixed(2)}|${request.account.id}|${request.note}`;
    if (!idempotencyRef.current || idempotencyRef.current.signature !== signature) {
      idempotencyRef.current = { signature, key: newIdempotencyKey() };
    }
    const { key } = idempotencyRef.current;
    // คำขอล่าสุดก่อนกด — คำขอที่เลขมากกว่านี้คือคำขอใหม่
    const lastKnownId = lastRequestIdRef.current;

    const result = await withdraw(
      {
        ...(wallet !== 'personal' ? { wallet } : {}),
        amount: request.amount,
        pin: pinCode,
        payment_method_id: request.account.id,
        ...(request.note ? { note: request.note } : {}),
        // ยอดสุทธิที่ผู้ใช้เห็นอยู่ในแผ่นนี้ — ไม่ตรงกับที่ server คิดได้ = ถามใหม่ก่อน ไม่หักเงินเลย
        expected_net_amount: roundSatang(request.preview.net_amount),
      },
      key
    );
    if (!mountedRef.current) return;

    if (result.success) {
      idempotencyRef.current = null;
      unresolvedRef.current = null;
      resultHaptic('success');
      closePinSheet();
      setAmount('');
      setNote('');
      // คีย์เดิมที่เคยไม่รู้ผล → server ตอบคำขอเดิมกลับมา (เลขไม่ใหม่กว่าที่เห็นในประวัติ) ห้ามบอกว่าส่งคำขอใหม่แล้ว
      const alreadySent = lastKnownId !== null && result.data.id > 0 && result.data.id <= lastKnownId;
      Alert.alert(
        alreadySent ? 'คำขอนี้ส่งไปก่อนหน้านี้แล้ว' : 'ส่งคำขอถอนเงินแล้ว',
        [
          ...(alreadySent ? ['ครั้งนี้ไม่ได้สร้างคำขอใหม่ ถ้าต้องการถอนเพิ่ม กรอกยอดแล้วกดถอนเงินอีกครั้ง'] : []),
          ...(result.data.net_amount > 0 ? [`ยอดที่จะได้รับ ${formatBaht(result.data.net_amount, { decimals: 2 })}`] : []),
          `สถานะ: ${result.data.status_label}`,
        ].join('\n'),
        [{ text: 'ตกลง' }]
      );
      loadInfo('refresh');
      loadHistory();
      return;
    }

    resultHaptic('error');
    switch (result.code) {
      case 'INVALID_PIN':
        setPinError(pinErrorText(result.message, result.data?.attempts_remaining));
        setPin('');
        return;
      case 'AMOUNTS_CHANGED': {
        // server ยังไม่ได้กันเงิน → การยืนยันรอบใหม่ใช้คีย์ใหม่ และต้องใส่ PIN ใหม่ (แตะซ้ำเพลินๆ จะไม่ยืนยันยอดใหม่ให้เอง)
        idempotencyRef.current = null;
        unresolvedRef.current = null;
        setPin('');
        const next = normalizeWithdrawPreview(result.data, request.amount);
        loadInfo('refresh');
        if (!next || next.net_amount <= 0 || next.errors.length > 0 || !sameMoney(next.amount, request.amount)) {
          closePinSheet();
          Alert.alert('ยอดที่จะได้รับเปลี่ยนไป', `${result.message}\nยังไม่มีการหักเงิน`);
          return;
        }
        setPreview(next);
        setDraft({ ...request, preview: next, previousNet: request.preview.net_amount });
        return;
      }
      case 'EMAIL_REQUIRED':
        // ยังไม่มีอีเมลจริง (สมัครด้วย LINE/Facebook/Google) → โหลดข้อมูลใหม่ หน้าจอจะแสดงขั้นเพิ่มอีเมล
        closePinSheet();
        Alert.alert('เพิ่มอีเมลก่อนถอนเงิน', result.message);
        loadInfo('refresh');
        return;
      case 'KYC_REQUIRED':
        // ยังไม่ยืนยันตัวตน → sheet ยืนยันตัวตน (eKYC) แล้วกลับมาถอนต่อ
        closePinSheet();
        guardKycRequired(result, 'withdraw');
        return;
      case 'BANK_NOT_VERIFIED': {
        // บัญชีนี้แอดมินยังไม่ยืนยัน → ชวนส่งรูปหน้าสมุดบัญชี
        closePinSheet();
        loadInfo('refresh');
        const targetId = Number(result.data?.payment_method_id) || request.account.id;
        const reason =
          typeof result.data?.rejection_reason === 'string' && result.data.rejection_reason ? `\nเหตุผล: ${result.data.rejection_reason}` : '';
        Alert.alert('บัญชียังไม่ผ่านการยืนยัน', `${result.message}${reason}`, [
          { text: 'ไว้ก่อน', style: 'cancel' },
          { text: 'ส่งรูปหน้าสมุดบัญชี', onPress: () => sendProof(targetId) },
        ]);
        return;
      }
      case 'PIN_NOT_SET':
      case 'PAYMENT_METHOD_REQUIRED':
      case 'WALLET_LOCKED':
      case 'OUTSTANDING_DEBT':
        // โหลดใหม่แล้วหน้าจอจะแสดงสาเหตุค้างไว้ให้ (ล็อก / ยอดค้างชำระ)
        closePinSheet();
        Alert.alert('ถอนเงิน', result.message);
        loadInfo('refresh');
        return;
      case 'TIMEOUT':
      case 'NETWORK_ERROR':
      // 5xx ที่ไม่บอกสาเหตุ (เช่น gateway ตัดก่อนได้คำตอบ) — คำขออาจเข้าไปแล้ว
      case 'SERVER_ERROR':
      case 'REQUEST_IN_PROGRESS':
      // server กำลังทำคำขอเดิมที่ใช้ Idempotency-Key เดียวกันอยู่ — ห้ามขึ้นว่า "ถอนเงินไม่สำเร็จ"
      case 'DUPLICATE_REQUEST': {
        // ไม่รู้ว่า server สร้างคำขอไปแล้วหรือยัง → ห้ามชวน "ลองใหม่" ทันที ตรวจรายการล่าสุดก่อน
        // ประวัติไม่เคยโหลดได้ = แยกคำขอใหม่กับคำขอเก่าไม่ออก → เก็บคีย์เดิมไว้ (ถอนซ้ำไม่ได้แน่นอน)
        // กดซ้ำคีย์เดิม = ยังเทียบกับประวัติก่อนส่งครั้งแรก
        if (unresolvedRef.current?.key !== key) {
          unresolvedRef.current =
            lastKnownId === null
              ? null
              : { key, afterId: lastKnownId, amount: request.amount, accountLast4: request.account.account_last4, note: request.note };
        }
        const canVerify = unresolvedRef.current !== null;
        closePinSheet();
        loadInfo('refresh');
        // เจอคำขอนี้ในประวัติ (รอบนี้หรือรอบหลัง) = loadHistory บอกผู้ใช้และล้างคีย์ให้
        await loadHistory();
        if (!mountedRef.current) return;
        if (!canVerify || unresolvedRef.current) {
          Alert.alert(
            'ยังไม่แน่ใจว่าถอนเงินสำเร็จไหม',
            'ตรวจสอบรายการล่าสุดก่อนลองใหม่นะ ถ้ายังไม่มีคำขอนี้ ค่อยกดถอนเงินอีกครั้ง',
            [{ text: 'ตกลง' }]
          );
        }
        return;
      }
      default:
        closePinSheet();
        Alert.alert('ถอนเงินไม่สำเร็จ', result.message);
    }
  };

  const handleCancelWithdrawal = (item: Withdrawal) => {
    Alert.alert('ยกเลิกคำขอถอนเงิน', `ยกเลิกคำขอ ${formatBaht(item.amount, { decimals: 2 })} ใช่ไหม?`, [
      { text: 'ไม่ยกเลิก', style: 'cancel' },
      {
        text: 'ยกเลิกคำขอ',
        style: 'destructive',
        onPress: async () => {
          if (cancellingRef.current) return;
          cancellingRef.current = true;
          const result = await cancelWithdrawal(item.id);
          cancellingRef.current = false;
          if (!mountedRef.current) return;
          if (result.success) {
            loadInfo('refresh');
            loadHistory();
          } else {
            Alert.alert('ยกเลิกไม่สำเร็จ', result.message);
          }
        },
      },
    ]);
  };

  // ---------- จัดการบัญชีรับเงิน ----------
  const accountLabel = (m: PayoutAccount) =>
    `${m.type === 'promptpay' ? 'PromptPay' : m.bank_name || 'บัญชีธนาคาร'}${m.account_last4 ? ` ••${m.account_last4}` : ''}`;

  const walletsText = (m: PayoutAccount) =>
    accountWallets(m)
      ?.map((t) => OWN_WALLET_LABELS[t])
      .join(' · ') ?? 'ทุกกระเป๋า';

  const doSetDefault = async (m: PayoutAccount) => {
    if (accountBusyRef.current) return;
    accountBusyRef.current = true;
    const result = await setDefaultPayoutAccount(m.id);
    accountBusyRef.current = false;
    if (!mountedRef.current) return;
    if (result.success) {
      resultHaptic('success');
      // แสดงผลทันที แล้วโหลดใหม่ให้ตรง server
      setInfo((prev) =>
        prev ? { ...prev, payment_methods: prev.payment_methods.map((x) => ({ ...x, is_default: x.id === m.id })) } : prev
      );
      loadInfo('refresh');
    } else {
      resultHaptic('error');
      Alert.alert('ตั้งบัญชีหลักไม่สำเร็จ', result.message);
      if (result.code === 'NOT_FOUND') loadInfo('refresh');
    }
  };

  const openRemove = (m: PayoutAccount) => {
    setRemovePin('');
    setRemoveError(null);
    setRemoveTarget(m);
  };

  const submitRemove = async () => {
    const target = removeTarget;
    if (!target || accountBusyRef.current) return;
    if (removePin.length !== 6) {
      setRemoveError('กรอก PIN 6 หลัก');
      return;
    }
    accountBusyRef.current = true;
    setRemoveError(null);
    const result = await deletePayoutAccount(target.id, removePin);
    accountBusyRef.current = false;
    if (!mountedRef.current) return;

    if (result.success) {
      resultHaptic('success');
      setRemoveTarget(null);
      setRemovePin('');
      Alert.alert('ลบบัญชีแล้ว', `ลบ ${accountLabel(target)} ออกจากบัญชีรับเงินแล้ว`);
      loadInfo('refresh');
      return;
    }

    resultHaptic('error');
    if (result.code === 'INVALID_PIN') {
      setRemoveError(pinErrorText(result.message, result.data?.attempts_remaining));
      setRemovePin('');
      return;
    }
    setRemoveTarget(null);
    setRemovePin('');
    Alert.alert('ลบบัญชีไม่สำเร็จ', result.message);
    if (result.code === 'WALLET_LOCKED' || result.code === 'NOT_FOUND' || result.code === 'PIN_NOT_SET') loadInfo('refresh');
  };

  const openWallets = (m: PayoutAccount) => {
    const now = accountWallets(m);
    // เปิดจากกระเป๋าที่ยังไม่ได้ใช้บัญชีนี้ → ติ๊กกระเป๋านี้เพิ่มไว้ให้
    setWalletsPick(now && !now.includes(wallet) ? [...now, wallet] : now);
    setWalletsPin('');
    setWalletsError(null);
    setWalletsTarget(m);
  };

  const closeWallets = () => {
    if (accountBusyRef.current) return;
    setWalletsTarget(null);
    setWalletsPin('');
    setWalletsError(null);
  };

  const submitWallets = async () => {
    const target = walletsTarget;
    if (!target || accountBusyRef.current) return;
    // ห้ามส่งรายการว่าง — server นับว่าใช้ได้ทุกกระเป๋า
    if (walletsPick?.length === 0) {
      setWalletsError(PICK_WALLET_ERROR);
      return;
    }
    accountBusyRef.current = true;
    setWalletsError(null);
    const result = await setPayoutAccountWallets(target.id, walletsPick ?? [], walletsPin);
    accountBusyRef.current = false;
    if (!mountedRef.current) return;

    if (result.success) {
      resultHaptic('success');
      closeWallets();
      setShowAddAccount(false);
      loadInfo('refresh');
      return;
    }

    resultHaptic('error');
    setWalletsPin('');
    if (result.code === 'WALLET_LOCKED' || result.code === 'NOT_FOUND' || result.code === 'PIN_NOT_SET') {
      closeWallets();
      Alert.alert('บันทึกไม่สำเร็จ', result.message);
      loadInfo('refresh');
      return;
    }
    const attempts = result.data?.attempts_remaining;
    setWalletsError(result.code === 'INVALID_PIN' ? pinErrorText(result.message, attempts) : result.message);
  };

  /** เลือกรูปหน้าสมุดบัญชี → ส่งให้แอดมินยืนยัน (ตัวเลือกรูปของระบบ ไม่ต้องขอสิทธิ์อ่านรูปทั้งเครื่อง) */
  const sendProof = async (id: number) => {
    if (proofUploadingId !== null) return;
    let uri: string;
    try {
      const picked = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.8 });
      if (picked.canceled || !picked.assets?.[0]?.uri) return;
      uri = picked.assets[0].uri;
    } catch {
      Alert.alert('เปิดรูปไม่ได้', 'ลองใหม่อีกครั้งนะ');
      return;
    }
    if (!mountedRef.current) return;
    setProofUploadingId(id);
    const result = await uploadPayoutAccountProof(id, uri);
    if (!mountedRef.current) return;
    setProofUploadingId(null);
    resultHaptic(result.success ? 'success' : 'error');
    if (result.success) {
      Alert.alert('ส่งรูปแล้ว', 'แอดมินจะตรวจหน้าสมุดบัญชี ยืนยันแล้วจึงถอนเข้าบัญชีนี้ได้');
      loadInfo('refresh');
    } else {
      Alert.alert('ส่งรูปไม่สำเร็จ', result.message);
      if (result.code === 'ALREADY_VERIFIED' || result.code === 'NOT_FOUND') loadInfo('refresh');
    }
  };

  const manageAccount = (m: PayoutAccount) => {
    const buttons: Array<{ text: string; style?: 'cancel' | 'destructive'; onPress?: () => void }> = [];
    if (accountVerifyState(m, requireVerifiedBank)) {
      buttons.push({ text: 'ส่งรูปหน้าสมุดบัญชี', onPress: () => sendProof(m.id) });
    }
    if (!m.is_default) {
      buttons.push({
        text: 'ตั้งเป็นบัญชีหลัก',
        onPress: () =>
          Alert.alert('ตั้งเป็นบัญชีหลัก?', `${accountLabel(m)} จะถูกเลือกไว้ก่อนทุกครั้งที่ถอนเงิน`, [
            { text: 'ยกเลิก', style: 'cancel' },
            { text: 'ตั้งเป็นบัญชีหลัก', onPress: () => doSetDefault(m) },
          ]),
      });
    }
    buttons.push({ text: 'ลบบัญชีนี้', style: 'destructive', onPress: () => openRemove(m) });
    buttons.push({ text: 'ปิด', style: 'cancel' });
    Alert.alert(accountLabel(m), `${m.account_name}${m.is_default ? ' · บัญชีหลัก' : ''}`, buttons);
  };

  // กระเป๋าที่เปิดอยู่ต้องอยู่ในรายการเสมอ (เข้ามาจากหน้าร้านที่ยังไม่มียอด) · ส่วนตัวอยู่หน้าสุด
  const ownWallets = Array.from(new Set<OwnWallet>(['personal', ...(info?.wallets ?? []).map((w) => w.type), wallet]));

  const renderWalletChips = () =>
    ownWallets.length > 1 && (
      <View style={styles.chipRow}>
        {ownWallets.map((t) => (
          <Chip key={t} label={OWN_WALLET_LABELS[t]} selected={wallet === t} onPress={() => switchWallet(t)} />
        ))}
      </View>
    );

  /** บัญชีที่ผูกกับกระเป๋าอื่น + ปุ่มเปิดให้ใช้กับกระเป๋านี้ */
  const renderOtherAccounts = () =>
    otherAccounts.length > 0 && (
      <>
        <SectionHeader title="บัญชีของกระเป๋าอื่น" style={styles.sectionHeader} />
        <Card3D padding={0} contentStyle={styles.listCard}>
          {otherAccounts.map((m, index) => (
            <View
              key={m.id}
              style={[styles.otherRow, index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}
            >
              <View style={styles.flex}>
                <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                  {accountLabel(m)}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>รับเงินจาก {walletsText(m)}</Text>
              </View>
              <Button3D title="ใช้กับกระเป๋านี้" variant="ghost" size="sm" onPress={() => openWallets(m)} />
            </View>
          ))}
        </Card3D>
      </>
    );

  // ---------- render ----------
  if (!isAuthenticated) {
    return (
      <Screen title="ถอนเงิน" scroll={false}>
        <EmptyState art="wallet" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  const renderContent = () => {
    if (loading) {
      return <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />;
    }
    if (!info) {
      return <EmptyState compact variant="error" message={loadError || undefined} onAction={() => loadInfo('initial')} />;
    }

    // ต้องมีอีเมลจริงก่อน (server เช็คก่อน KYC) — เปลี่ยนอีเมลทำบนเว็บ (ส่งรหัสยืนยัน 6 หลัก)
    if (info.email_ready === false) {
      return (
        <EmptyState
          compact
          icon="envelope"
          title="เพิ่มอีเมลจริงก่อนถอนเงิน"
          message="บัญชีที่สมัครด้วย LINE, Facebook หรือ Google ยังไม่มีอีเมลจริง เพิ่มอีเมลของคุณที่หน้าโปรไฟล์บนเว็บไซต์ แล้วกลับมากดตรวจอีกครั้ง"
          actionLabel="เพิ่มอีเมลบนเว็บไซต์"
          onAction={async () => {
            await openWebsite(WEB_PROFILE_PATH);
            if (mountedRef.current) loadInfo('refresh');
          }}
          secondaryActionLabel="เพิ่มแล้ว ตรวจอีกครั้ง"
          onSecondaryAction={() => loadInfo('refresh')}
        />
      );
    }

    if (!info.kyc_verified) {
      return (
        <EmptyState
          compact
          icon="identification-card"
          title="ยืนยันตัวตนก่อนถอนเงิน"
          message="เพื่อความปลอดภัย ต้องยืนยันตัวตน (KYC) ก่อนถอนเงินครั้งแรก"
          actionLabel="ไปยืนยันตัวตน"
          onAction={() => router.push('/ekyc?from=withdraw' as never)}
        />
      );
    }

    if (info.wallet_locked) {
      const lock = walletLockNotice(info);
      return (
        <EmptyState
          compact
          variant="error"
          icon="lock"
          title={lock.title}
          message={lock.message}
          actionLabel={lock.suspended ? 'ติดต่อทีมงาน' : 'ลองใหม่'}
          onAction={() => (lock.suspended ? router.push('/support') : loadInfo('refresh'))}
          secondaryActionLabel={lock.suspended ? 'ตรวจอีกครั้ง' : undefined}
          onSecondaryAction={lock.suspended ? () => loadInfo('refresh') : undefined}
        />
      );
    }

    // ยอดค้างชำระบังไว้บนสุดทุกขั้น — ไม่ให้ตั้ง PIN/เพิ่มบัญชี/กรอกยอดจนจบแล้วค่อยรู้ว่าถอนไม่ได้
    const debtNotice = debtAmount > 0 ? <DebtNotice amount={debtAmount} /> : null;

    if (!info.has_pin) {
      return (
        <>
          {debtNotice}
          <PinSetupCard onDone={() => loadInfo('refresh')} />
        </>
      );
    }

    if (info.payment_methods.length === 0 || showAddAccount) {
      return (
        <>
          {debtNotice}
          {renderWalletChips()}
          {!showAddAccount && renderOtherAccounts()}
          <AddAccountCard
            banks={payoutBankNames(info.banks)}
            wallet={wallet}
            pickWallets={ownWallets.length > 1}
            onDone={(created) => {
              setShowAddAccount(false);
              loadInfo('refresh');
              if (created && requireVerifiedBank && !created.is_verified) {
                Alert.alert('ยืนยันบัญชีก่อนถอนเงิน', 'ส่งรูปหน้าสมุดบัญชีที่เห็นชื่อและเลขบัญชีชัดเจน ให้แอดมินยืนยันก่อนถอนเข้าบัญชีนี้', [
                  { text: 'ไว้ก่อน', style: 'cancel' },
                  { text: 'ส่งรูปเลย', onPress: () => sendProof(created.id) },
                ]);
              }
            }}
            onCancel={info.payment_methods.length > 0 ? () => setShowAddAccount(false) : undefined}
          />
        </>
      );
    }

    const quickAmounts = [info.limits.min_amount, 500, 1000, info.balance]
      .map((v) => Math.floor(Number(v) || 0))
      .filter((v, i, arr) => v > 0 && v <= info.balance && arr.indexOf(v) === i);

    return (
      <>
        {debtNotice}
        {renderWalletChips()}
        {/* ยอดที่ถอนได้ — การ์ดน้ำเงินแบบบัตรโลหะ */}
        <NavyCard>
          <View style={styles.cardHeadRow}>
            <Icon name="wallet" size={18} color={colors.goldLight} weight="fill" />
            <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>{ownWallets.length > 1 ? `ยอดใน${OWN_WALLET_LABELS[wallet]}` : 'ยอดในกระเป๋าเงิน'}</Text>
          </View>
          <MoneyText text={formatBaht(info.balance, { decimals: 2 })} color={colors.goldLight} size={36} style={styles.balance} />
          {info.pending_withdrawal_amount > 0 && (
            <OnHeaderProvider value>
              <Pill
                label={`รอโอน ${formatBaht(info.pending_withdrawal_amount, { decimals: 2 })}`}
                tone="warning"
                icon="hourglass"
                style={styles.pendingPill}
              />
            </OnHeaderProvider>
          )}
          {!!limitsText(info.limits) && (
            <View style={[styles.limitsRow, { borderTopColor: colors.headerGlassBorder }]}>
              <Icon name="info" size={14} color={colors.onHeaderMuted} />
              <Text style={[typography.micro, styles.flex, { color: colors.onHeaderMuted }]}>{limitsText(info.limits)}</Text>
            </View>
          )}
          {!!info.payout_schedule && (
            <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>
              {`โอนเข้าบัญชี${info.payout_schedule}${info.next_payout_date_text ? ` · ขอวันนี้จะได้รับ${info.next_payout_date_text}` : ''}`}
            </Text>
          )}
        </NavyCard>

        {/* บัญชีรับเงิน */}
        <SectionHeader
          title="โอนเข้าบัญชี"
          actionLabel={info.payment_methods.length + otherAccounts.length < 5 ? 'เพิ่มบัญชี' : undefined}
          onAction={() => setShowAddAccount(true)}
          style={styles.sectionHeader}
        />
        <Card3D padding={0} contentStyle={styles.listCard}>
          {info.payment_methods.map((m, index) => {
            const selected = m.id === accountId;
            // แถว = พื้นที่เลือกบัญชี (วิทยุ) + ปุ่มจัดการแยกกัน — ถ้าซ้อนปุ่มในปุ่ม VoiceOver จะกดปุ่มข้างในไม่ได้
            return (
              <View
                key={m.id}
                style={[
                  index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider },
                  selected && { backgroundColor: colors.goldSoft },
                ]}
              >
                <View style={styles.accountRowWrap}>
                  <Pressable
                    onPress={() => {
                      selectionHaptic();
                      setAccountId(m.id);
                    }}
                    accessibilityRole="radio"
                    accessibilityState={{ checked: selected }}
                    accessibilityLabel={`${m.bank_name || 'PromptPay'} ${m.account_name} ลงท้าย ${m.account_last4}${m.is_default ? ' บัญชีหลัก' : ''}`}
                    style={({ pressed }) => [styles.accountRow, pressed && styles.pressedDim]}
                  >
                    <IconTile icon={m.type === 'promptpay' ? 'device-mobile' : 'bank'} tone={selected ? 'gold' : 'navy'} />
                    <View style={styles.flex}>
                      <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                        {m.type === 'promptpay' ? 'PromptPay' : m.bank_name || 'บัญชีธนาคาร'}
                      </Text>
                      <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
                        ••{m.account_last4} · {m.account_name}
                      </Text>
                      {/* ป้ายอยู่ใต้ชื่อ — วางข้างกันแล้วเลขบัญชีถูกตัดจนแยกบัญชีไม่ออก */}
                      <View style={styles.accountPills}>
                        {(() => {
                          const v = accountVerifyState(m, requireVerifiedBank);
                          return v ? <Pill label={proofUploadingId === m.id ? 'กำลังส่งรูป…' : v.label} tone={v.tone} /> : null;
                        })()}
                        {m.is_default && <Pill label="หลัก" tone="gold" />}
                      </View>
                    </View>
                    <Radio checked={selected} />
                  </Pressable>
                  <Pressable
                    onPress={() => manageAccount(m)}
                    accessibilityRole="button"
                    accessibilityLabel={`จัดการบัญชี ${accountLabel(m)} ตั้งเป็นบัญชีหลักหรือลบ`}
                    hitSlop={6}
                    style={({ pressed }) => [styles.manageButton, pressed && styles.pressedDim]}
                  >
                    <Icon name="dots-three-vertical" size={20} color={colors.textMuted} weight="bold" />
                  </Pressable>
                </View>
                {(ownWallets.length > 1 || accountWallets(m) !== null) && (
                  <Pressable
                    onPress={() => openWallets(m)}
                    accessibilityRole="button"
                    accessibilityLabel={`${accountLabel(m)} รับเงินจาก ${walletsText(m)} กดเพื่อเปลี่ยน`}
                    style={({ pressed }) => [styles.walletsLine, pressed && styles.pressedDim]}
                  >
                    <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>รับเงินจาก {walletsText(m)}</Text>
                    <Text style={[typography.caption, styles.fieldLabel, { color: colors.goldDeep }]}>เปลี่ยน</Text>
                  </Pressable>
                )}
              </View>
            );
          })}
        </Card3D>
        {renderOtherAccounts()}
        {selectedAccount && selectedVerify && (
          <Card3D padding={spacing.lg} style={styles.sectionHeader}>
            <Text style={[typography.body, { color: colors.text }]}>
              {selectedVerify.tone === 'info'
                ? 'ส่งรูปหน้าสมุดบัญชีแล้ว รอแอดมินตรวจ ยืนยันแล้วจึงถอนเข้าบัญชีนี้ได้'
                : selectedVerify.tone === 'danger'
                  ? `รูปหน้าสมุดบัญชีไม่ผ่าน${selectedAccount.rejection_reason ? ` (${selectedAccount.rejection_reason})` : ''} ส่งรูปใหม่เพื่อถอนเข้าบัญชีนี้`
                  : 'บัญชีนี้ยังไม่ยืนยัน ส่งรูปหน้าสมุดบัญชีให้แอดมินตรวจก่อนถอนเงิน'}
            </Text>
            <Button3D
              title={selectedVerify.tone === 'info' ? 'ส่งรูปใหม่' : 'ส่งรูปหน้าสมุดบัญชี'}
              icon="image"
              variant={selectedVerify.tone === 'info' ? 'ghost' : 'primary'}
              size="sm"
              loading={proofUploadingId === selectedAccount.id}
              onPress={() => sendProof(selectedAccount.id)}
              style={styles.sectionHeader}
            />
          </Card3D>
        )}

        {/* จำนวนเงิน */}
        <SectionHeader title="จำนวนเงิน" style={styles.sectionHeader} />
        <Card3D padding={spacing.lg}>
          <MoneyInput
            value={amount}
            onChangeText={(t) => setAmount(sanitizeAmount(t))}
            keyboardType="decimal-pad"
            placeholder="0"
            accessibilityLabel="จำนวนเงินที่ต้องการถอน"
          />
          {quickAmounts.length > 0 && (
            <View style={styles.chipRow}>
              {quickAmounts.map((v) => (
                <Chip
                  key={v}
                  size="sm"
                  label={v === Math.floor(info.balance) ? 'ถอนทั้งหมด' : formatBaht(v)}
                  selected={amountNum === v}
                  onPress={() => setAmount(String(v))}
                />
              ))}
            </View>
          )}

          <Field label="หมายเหตุ (ไม่บังคับ)" icon="note-pencil" value={note} onChangeText={setNote} maxLength={200} placeholder="เช่น ถอนค่าส่งของสัปดาห์นี้" />

          {amountNum > 0 && (
            <View style={[styles.previewBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
              {overBalance ? (
                <View style={styles.previewError}>
                  <Icon name="warning-circle" size={16} color={colors.danger} />
                  <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>
                    ยอดเงินในกระเป๋าไม่พอ (มี {formatBaht(info.balance, { decimals: 2 })})
                  </Text>
                </View>
              ) : previewLoading ? (
                <ActivityIndicator color={colors.gold} accessibilityLabel="กำลังคิดยอดที่จะได้รับ" />
              ) : previewError ? (
                <>
                  <View style={styles.previewError}>
                    <Icon name="warning-circle" size={16} color={colors.danger} />
                    <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>{previewError.message}</Text>
                  </View>
                  {previewError.retryable && (
                    <Button3D
                      title="ลองใหม่"
                      icon="arrows-clockwise"
                      size="sm"
                      variant="secondary"
                      onPress={() => setPreviewRetry((n) => n + 1)}
                      style={styles.secondary}
                    />
                  )}
                </>
              ) : !preview ? (
                <ActivityIndicator color={colors.gold} />
              ) : preview.errors.length > 0 ? (
                preview.errors.map((e) => (
                  <View key={e} style={styles.previewError}>
                    <Icon name="warning-circle" size={16} color={colors.danger} />
                    <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>{e}</Text>
                  </View>
                ))
              ) : (
                <WithdrawAmounts preview={preview} />
              )}
            </View>
          )}

          <Button3D
            title="ถอนเงิน"
            icon="bank"
            size="lg"
            fullWidth
            disabled={!canContinue}
            onPress={openPinSheet}
            style={styles.cta}
          />
        </Card3D>

        {/* กติกาภาษี — ก่อนกรอกยอด (กรอกแล้วเห็นภาษีจริงของยอดนั้นด้านบน) */}
        {amountNum <= 0 && <TaxPolicyCard policy={info.tax_policy} mixedNote={info.tax_mixed_note} style={styles.taxPolicy} />}

        {/* หนังสือรับรองภาษีของเงินที่ถอนแล้ว — พิมพ์/บันทึก PDF ได้บนเว็บ */}
        <Button3D
          title="หนังสือรับรอง 50 ทวิ"
          icon="file-text"
          variant="ghost"
          size="sm"
          accessibilityHint="เปิดหน้าหนังสือรับรองภาษีบนเว็บไซต์"
          onPress={() => openWebsite('/user/wallet/tax-certificates')}
          style={styles.secondary}
        />

        {/* ประวัติล่าสุด */}
        {history.length > 0 && (
          <>
            <SectionHeader title="คำขอล่าสุด" style={styles.sectionHeader} />
            <Card3D padding={0} contentStyle={styles.listCard}>
              {history.map((w, index) => {
                const tone = WITHDRAWAL_TONE[w.status] || 'neutral';
                return (
                  <View
                    key={w.id}
                    style={[
                      styles.historyRow,
                      index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider },
                    ]}
                  >
                    <View style={styles.historyTop}>
                      <IconTile icon="bank" tone={TILE_TONE[tone]} />
                      <View style={styles.flex}>
                        <PriceText amount={w.amount} size="md" tone="strong" decimals={2} />
                        <Text numberOfLines={1} style={[typography.micro, { color: colors.textFaint }]}>
                          {[
                            requestTime(w.created_at),
                            w.payment_method
                              ? `${w.payment_method.bank_name || 'PromptPay'}${w.payment_method.account_last4 ? ` ••${w.payment_method.account_last4}` : ''}`
                              : '',
                          ]
                            .filter(Boolean)
                            .join(' · ')}
                        </Text>
                        <Text style={[typography.caption, { color: colors.textMuted }]}>
                          {withdrawalBreakdown(w, (n) => formatBaht(n, { decimals: 2 }))}
                        </Text>
                        {!!w.rejection_reason && (
                          <Text style={[typography.micro, { color: colors.danger }]}>{w.rejection_reason}</Text>
                        )}
                      </View>
                      <Pill label={w.status_label} tone={tone} />
                    </View>
                    {/* ไม่ได้โอน (ปฏิเสธ/ยกเลิก) = ไม่มีภาษีให้แสดง */}
                    {w.status !== 'rejected' && w.status !== 'cancelled' && (
                      <TaxSplitLines lines={w.tax_breakdown} style={styles.historyTax} />
                    )}
                    {w.can_cancel && (
                      <Pressable
                        onPress={() => handleCancelWithdrawal(w)}
                        accessibilityRole="button"
                        hitSlop={8}
                        style={({ pressed }) => [styles.cancelLink, pressed && styles.pressedDim]}
                      >
                        <Icon name="x-circle" size={15} color={colors.danger} />
                        <Text style={[typography.caption, styles.cancelText, { color: colors.danger }]}>ยกเลิกคำขอ</Text>
                      </Pressable>
                    )}
                  </View>
                );
              })}
            </Card3D>
          </>
        )}
      </>
    );
  };

  return (
    <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <Screen
        title="ถอนเงิน"
        subtitle="โอนเข้าบัญชีธนาคารหรือ PromptPay"
        refreshing={refreshing}
        onRefresh={() => {
          loadInfo('refresh');
          loadHistory();
        }}
      >
        {renderContent()}
      </Screen>

      <ConsentSheet
        visible={!!draft}
        // ยอดเปลี่ยน = มีข้อความเพิ่ม → ตัดรูปหัวออก จอเล็กจะได้เห็นยอดใหม่กับช่อง PIN พร้อมกัน
        icon={draft && draft.previousNet !== null ? undefined : 'lock-key'}
        title="ยืนยันด้วย PIN"
        description={
          draft
            ? `ถอน ${formatBaht(draft.amount, { decimals: 2 })} เข้า ${accountLabel(draft.account)} ได้รับจริง ${formatBaht(draft.preview.net_amount, { decimals: 2 })}`
            : undefined
        }
        acceptLabel={draft && draft.previousNet !== null ? 'ยืนยันยอดใหม่' : 'ยืนยันถอนเงิน'}
        declineLabel="ยกเลิก"
        acceptDisabled={pin.length !== 6}
        onAccept={submitWithdraw}
        dismissible={!submitting}
        onDecline={() => {
          // ระหว่างส่งคำขอห้ามปิด — ปิดไปก็หยุดคำขอไม่ได้ และจะไม่รู้ผล
          if (!submittingRef.current) closePinSheet();
        }}
      >
        {draft && draft.previousNet !== null && (
          <View style={[styles.changedNote, { backgroundColor: colors.warningSoft }]} accessibilityRole="alert">
            <Icon name="warning" size={18} color={colors.warning} weight="fill" />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
              {sameMoney(draft.previousNet, draft.preview.net_amount)
                ? 'ค่าธรรมเนียมหรือภาษีเปลี่ยนไป'
                : `ยอดที่จะได้รับเปลี่ยนจาก ${formatBaht(draft.previousNet, { decimals: 2 })} เป็น ${formatBaht(draft.preview.net_amount, { decimals: 2 })}`}
              {' ยังไม่มีการหักเงิน ตรวจยอดใหม่แล้วใส่ PIN อีกครั้งเพื่อยืนยัน'}
            </Text>
          </View>
        )}
        <Field
          label="PIN 6 หลัก"
          value={pin}
          onChangeText={(t) => setPin(onlyDigits(t, 6))}
          keyboardType="number-pad"
          secureTextEntry
          maxLength={6}
          placeholder="••••••"
          autoFocus
          editable={!submitting}
          style={styles.pinInput}
        />
        {!!pinError && <ErrorNote text={pinError} />}
        {draft && (
          <View style={[styles.previewBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
            <WithdrawAmounts preview={draft.preview} compact />
          </View>
        )}
      </ConsentSheet>

      <ConsentSheet
        visible={!!removeTarget}
        icon="trash"
        title="ลบบัญชีรับเงิน"
        description={
          removeTarget
            ? `ลบ ${accountLabel(removeTarget)} (${removeTarget.account_name}) ออกจากบัญชีรับเงิน${removeTarget.is_default ? ' — บัญชีนี้เป็นบัญชีหลัก ระบบจะตั้งบัญชีอื่นเป็นหลักแทน' : ''}`
            : undefined
        }
        acceptLabel="ลบบัญชี"
        acceptVariant="danger"
        declineLabel="ไม่ลบ"
        acceptDisabled={removePin.length !== 6}
        onAccept={submitRemove}
        onDecline={() => {
          setRemoveTarget(null);
          setRemovePin('');
          setRemoveError(null);
        }}
        footnote="บัญชีที่มีคำขอถอนเงินค้างอยู่ ลบได้หลังโอนเงินเสร็จ"
      >
        <Field
          label="PIN กระเป๋าเงิน 6 หลัก"
          value={removePin}
          onChangeText={(t) => {
            setRemovePin(onlyDigits(t, 6));
            setRemoveError(null);
          }}
          keyboardType="number-pad"
          secureTextEntry
          maxLength={6}
          placeholder="••••••"
          autoFocus
          style={styles.pinInput}
        />
        {!!removeError && <ErrorNote text={removeError} />}
      </ConsentSheet>

      <ConsentSheet
        visible={!!walletsTarget}
        title="บัญชีนี้รับเงินจากกระเป๋าไหน"
        description={walletsTarget ? `${accountLabel(walletsTarget)} · ${walletsTarget.account_name}` : undefined}
        acceptLabel="บันทึก"
        declineLabel="ยกเลิก"
        acceptDisabled={walletsPin.length !== 6}
        onAccept={submitWallets}
        onDecline={closeWallets}
      >
        <AccountWalletsPicker
          value={walletsPick}
          current={wallet}
          onChange={(next) => {
            setWalletsPick(next);
            setWalletsError(null);
          }}
        />
        <Field
          label="PIN กระเป๋าเงิน 6 หลัก"
          value={walletsPin}
          onChangeText={(t) => {
            setWalletsPin(onlyDigits(t, 6));
            setWalletsError(null);
          }}
          keyboardType="number-pad"
          secureTextEntry
          maxLength={6}
          placeholder="••••••"
          style={styles.pinInput}
        />
        {!!walletsError && <ErrorNote text={walletsError} />}
      </ConsentSheet>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  field: {
    marginTop: spacing.md,
    gap: spacing.xs,
  },
  fieldLabel: {
    fontWeight: '600',
  },
  inputBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderWidth: 1,
    borderRadius: 14,
    paddingHorizontal: spacing.md,
    minHeight: 50,
  },
  input: {
    flex: 1,
    paddingVertical: spacing.md,
    fontSize: 16,
  },
  pinInput: {
    fontSize: 22,
    fontWeight: '700',
    letterSpacing: 8,
    textAlign: 'center',
  },
  debtNote: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
    borderWidth: 1,
    borderRadius: radii.md,
    padding: spacing.lg,
    marginBottom: spacing.lg,
  },
  errorNote: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    borderRadius: radii.sm,
    padding: spacing.md,
    marginTop: spacing.md,
  },
  cta: {
    marginTop: spacing.lg,
  },
  secondary: {
    marginTop: spacing.sm,
    alignSelf: 'center',
  },
  formHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginBottom: spacing.xs,
  },
  chipRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.md,
    marginBottom: spacing.sm,
  },
  accountPills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: 2,
  },
  bankList: {
    borderWidth: 1,
    borderRadius: radii.md,
    overflow: 'hidden',
  },
  bankRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 50,
    paddingHorizontal: spacing.md,
  },
  radio: {
    width: 22,
    height: 22,
    borderRadius: 11,
    borderWidth: 1.5,
    alignItems: 'center',
    justifyContent: 'center',
  },
  pressedDim: {
    opacity: 0.7,
  },

  // การ์ดยอดเงิน
  cardHeadRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
  },
  balance: {
    marginTop: spacing.xs,
  },
  pendingPill: {
    marginTop: spacing.xs,
  },
  limitsRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginTop: spacing.md,
    paddingTop: spacing.md,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  sectionHeader: {
    marginTop: spacing.xxl,
  },

  // แถวในการ์ด
  listCard: {
    overflow: 'hidden',
  },
  accountRowWrap: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  walletsLine: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 44,
    paddingHorizontal: 14,
  },
  otherRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: 14,
  },
  accountRow: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: 14,
    paddingLeft: 14,
    paddingRight: spacing.xs,
  },
  manageButton: {
    width: 44,
    height: 44,
    alignItems: 'center',
    justifyContent: 'center',
    marginRight: spacing.xs,
  },
  previewBox: {
    marginTop: spacing.lg,
    borderWidth: 1,
    borderRadius: radii.md,
    padding: spacing.md,
    gap: spacing.xxs,
  },
  previewError: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.xs,
  },
  changedNote: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    borderRadius: radii.sm,
    padding: spacing.md,
    marginTop: spacing.md,
  },
  taxPolicy: {
    marginTop: spacing.lg,
  },
  historyTax: {
    marginTop: spacing.sm,
  },
  historyRow: {
    padding: 14,
  },
  historyTop: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  cancelLink: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: spacing.sm,
    alignSelf: 'flex-end',
  },
  cancelText: {
    fontWeight: '700',
  },
});
