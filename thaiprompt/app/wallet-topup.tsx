/**
 * หน้าเติมเงิน (Top-up) — Native Payment Flow · ธีมรอยัล น้ำเงินกรมท่า-ทอง
 *
 * Features:
 * - ปุ่มจำนวนเงินด่วน: 100, 300, 500, 1000, 2000, 5000, 10000
 * - กรอกจำนวนเงินเอง (100-100,000 บาท) ตัวเลขใหญ่
 * - เลือกวิธีชำระเงิน (PLAY-18: PromptPay/QR และโอนธนาคาร ตามที่ server เปิด)
 *   + โอนธนาคาร: ยอดมีเศษสตางค์ เงินเข้าเอง · ไม่เข้าแนบสลิปได้ · ปิดแอปไปโอนแล้วกลับมาเปิดบิลเดิมได้
 *   + 🪙 เหรียญ TPIX เมื่อ server เปิดรับ (GET /tpix/price) → หน้า /tpix-pay/{reference}?from=topup
 * - ชำระเงินผ่าน API โดยตรง (ไม่ต้องเปิดเว็บ)
 * - แสดง QR Code (การ์ดขาวกรอบน้ำเงิน-ทอง) / ข้อมูลโอนเงิน ภายในแอพ
 * - แถบขั้นตอน: จำนวนเงิน → วิธีชำระ → ชำระเงิน → เสร็จสิ้น · ปุ่มหลักลอยท้ายจอ
 */

import { SvgXml } from 'react-native-svg';
import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  View,
  ScrollView,
  Pressable,
  StyleSheet,
  Alert,
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Image,
  Linking,
} from 'react-native';
import { Text } from '@/components/ui/Text';
import { LinearGradient } from 'expo-linear-gradient';
import { Image as BrandImage } from 'expo-image';
import { useRouter } from 'expo-router';
import * as Clipboard from 'expo-clipboard';
import { useAuthStore } from '@/stores/authStore';
import { resolveQrSource } from '@/utils/qrSource';
import { toMoney, topupCredit } from '@/utils/walletMath';
import {
  getWallet,
  getDepositMethods,
  initializeWalletTopup,
  checkPaymentStatus,
  PaymentMethod,
  PaymentTransaction,
} from '@/services/api';
import { attachTopupSlip, getPendingBankTopups } from '@/services/api/topupApi';
import { choosePhotoSource, pickImages } from '@/components/seller/pickImages';
import { formatCurrency } from '@/constants';
import {
  Button3D,
  Card3D,
  Icon,
  Pill,
  Screen,
  SectionHeader,
  usePressGuard,
  type IconName,
} from '@/components/ui';
import {
  ActionBar,
  IconTile,
  InfoRow,
  MoneyInput,
  MoneyText,
  NavyCard,
  StepTrack,
  type TileTone,
} from '@/components/wallet/WalletKit';
import { useTheme, LIGHT_THEME, radii, shadowStyle, spacing, typography, withAlpha } from '@/theme';
import { isThaiText } from '@/services/api/client';
import { estimateTpixTotal, formatTpix, normalizeTpixPayment, rememberTpixPayment } from '@/services/api/tpixApi';
import { useTpixSpot } from '@/stores/tpixPriceStore';
import { IS_PLAY_BUILD } from '@/config/distribution';

// จำนวนเงินด่วน
const QUICK_AMOUNTS = [100, 300, 500, 1000, 2000, 5000, 10000];

// ขั้นต่ำและขั้นสูง
const MIN_AMOUNT = 100;
const MAX_AMOUNT = 100000;

// เช็คสถานะการชำระเงิน
const POLL_INTERVAL_MS = 3000;
/** server ไม่บอกเวลาหมดอายุ → รอได้นานสุดเท่านี้ */
const DEFAULT_EXPIRY_MS = 15 * 60 * 1000;
/** กันค่าแปลกจาก server / นาฬิกาเครื่องเพี้ยน */
const MIN_EXPIRY_MS = 60 * 1000;
const MAX_EXPIRY_MS = 60 * 60 * 1000;
/** บิลโอนธนาคารอยู่ได้ 24 ชม. (เท่าหน้าเว็บ) */
const MAX_BANK_EXPIRY_MS = 25 * 60 * 60 * 1000;
/** รอผลตรวจสลิปอัตโนมัติในหน้านี้นานสุด */
const SLIP_WAIT_MS = 5 * 60 * 1000;
const MAX_SLIP_BYTES = 5 * 1024 * 1024;
/** เช็คไม่ได้ติดกันครบเท่านี้ (~15 วินาที) → หยุดแล้วแสดงปุ่มลองใหม่ */
const MAX_POLL_FAILURES = 5;
const TERMINAL_STATUSES: string[] = ['completed', 'failed', 'cancelled', 'expired'];

/** บิลโอนธนาคาร (รวมใบที่แนบสลิปแล้ว) */
const isBankBill = (tx: PaymentTransaction | null | undefined): boolean => /^bank_transfer/.test(tx?.payment_method ?? '');

const parseTime = (value: unknown): number | null => {
  if (typeof value !== 'string' || !value) return null;
  const t = Date.parse(value);
  return Number.isFinite(t) ? t : null;
};

/**
 * เวลาหมดอายุของรายการ (ms): expired_at / expires_at จาก server ถ้ามี ไม่งั้น 15 นาทีจากตอนนี้
 * บีบให้อยู่ในช่วง 1–60 นาทีจากตอนนี้ โอนธนาคารได้ถึง 24 ชม. (นาฬิกาเครื่องอาจไม่ตรงกับ server — server ตัดสินสถานะจริงอยู่แล้ว)
 */
const resolveDeadline = (tx: PaymentTransaction, now: number = Date.now()): number => {
  const server = parseTime(tx.expired_at) ?? parseTime(tx.expires_at);
  if (server === null) return now + DEFAULT_EXPIRY_MS;
  return Math.min(Math.max(server, now + MIN_EXPIRY_MS), now + (isBankBill(tx) ? MAX_BANK_EXPIRY_MS : MAX_EXPIRY_MS));
};

/** เวลาแบบ 24 ชม. "14:05" ข้ามวันมีคำว่า พรุ่งนี้ (ไม่พึ่ง Intl) */
const formatClock = (ms: number): string => {
  const d = new Date(ms);
  const day = d.getDate() === new Date().getDate() ? '' : 'พรุ่งนี้ ';
  return `${day}${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
};

// Payment Steps
type PaymentStep = 'amount' | 'method' | 'processing' | 'result';

/** ลำดับขั้นบนแถบขั้นตอน (ตรงกับ PaymentStep) */
const STEP_ORDER: PaymentStep[] = ['amount', 'method', 'processing', 'result'];
const STEP_LABELS = ['จำนวนเงิน', 'วิธีชำระ', 'ชำระเงิน', 'เสร็จสิ้น'];

// ไอคอนเส้นสำหรับวิธีชำระเงิน (ตาม category ที่ server ส่งมา)
const PAYMENT_ICONS: Record<string, IconName> = {
  promptpay: 'qr-code',
  qr: 'qr-code',
  credit_card: 'credit-card',
  card: 'credit-card',
  bank_transfer: 'bank',
  bank: 'bank',
  truemoney: 'device-mobile',
  wallet: 'wallet',
  default: 'coins',
};

/** จุดเด่นความปลอดภัยใต้ฟอร์มเติมเงิน */
const TRUST_POINTS: Array<{ icon: IconName; tone: TileTone; text: string }> = [
  { icon: 'shield-check', tone: 'success', text: 'ชำระเงินผ่านระบบที่ปลอดภัย' },
  { icon: 'lightning', tone: 'gold', text: 'เงินเข้ากระเป๋าเองเมื่อระบบพบยอดโอน' },
  { icon: 'bank', tone: 'navy', text: 'จ่ายจากแอปธนาคารไหนก็ได้' },
];

const KANOK = require('@/assets/images/brand/kanok-gold.webp');

/**
 * วิธีชำระเงินนี้ใช้ได้หรือไม่ — backend ส่ง `enabled` (บางรุ่นส่ง `is_available`)
 * เดิมเช็คแค่ is_available ทำให้ทุกวิธีขึ้น "ไม่พร้อมใช้งาน" เมื่อ server ไม่ส่งคีย์นี้
 */
const isMethodAvailable = (method: PaymentMethod): boolean => {
  const flags = method as PaymentMethod & { is_available?: boolean };
  return flags.enabled !== false && flags.is_available !== false;
};

// =====================================================
// การ์ดวิธีชำระเงิน
// =====================================================

interface MethodCardProps {
  method: PaymentMethod;
  selected: boolean;
  /** กำลังสร้างรายการด้วยวิธีนี้ */
  busy: boolean;
  /** อีกวิธีกำลังสร้างรายการอยู่ → จางลง */
  dimmed: boolean;
  disabled: boolean;
  onPress: () => unknown;
}

const MethodCard: React.FC<MethodCardProps> = ({ method, selected, busy, dimmed, disabled, onPress }) => {
  const { colors } = useTheme();
  const available = isMethodAvailable(method);
  const { run } = usePressGuard(onPress, { disabled });

  return (
    <Pressable
      onPress={run}
      disabled={disabled}
      accessibilityRole="button"
      accessibilityState={{ disabled, selected, busy }}
      style={({ pressed }) => [
        styles.methodCard,
        {
          backgroundColor: colors.card,
          borderColor: selected ? colors.gold : colors.border,
          borderWidth: selected ? 1.5 : 1,
        },
        shadowStyle('sm', colors.shadowDark),
        !available && styles.methodUnavailable,
        dimmed && styles.methodDimmed,
        pressed && styles.pressed,
      ]}
    >
      <IconTile icon={PAYMENT_ICONS[method.category] || PAYMENT_ICONS.default} tone="gold" size={48} />
      <View style={styles.flex}>
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{method.name}</Text>
        {!!method.description && (
          <Text style={[typography.caption, styles.methodDesc, { color: colors.textMuted }]}>{method.description}</Text>
        )}
        {!available && <Pill label="ไม่พร้อมใช้งาน" tone="danger" style={styles.methodPill} />}
      </View>
      {busy ? (
        <ActivityIndicator color={colors.gold} />
      ) : (
        <Icon name="caret-right" size={18} color={selected ? colors.goldDeep : colors.textFaint} weight="bold" />
      )}
    </Pressable>
  );
};

// =====================================================
// แถวข้อมูลบัญชีโอน (มีปุ่มคัดลอก)
// =====================================================

const BankInfoLine: React.FC<{ label: string; value: string; money?: boolean; onCopy?: () => void }> = ({
  label,
  value,
  money = false,
  onCopy,
}) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.bankLine, { borderTopColor: colors.divider }]}>
      <View style={styles.flex}>
        <Text style={[typography.caption, { color: colors.textMuted }]}>{label}</Text>
        <Text
          style={[
            money ? typography.h2 : typography.bodyStrong,
            money && styles.tabular,
            { color: money ? colors.goldDeep : colors.textStrong },
          ]}
        >
          {value}
        </Text>
      </View>
      {!!onCopy && (
        <Pressable
          onPress={onCopy}
          hitSlop={8}
          accessibilityRole="button"
          accessibilityLabel={`คัดลอก${label}`}
          style={({ pressed }) => [styles.copyBtn, { backgroundColor: colors.goldSoft, opacity: pressed ? 0.7 : 1 }]}
        >
          <Icon name="copy" size={14} color={colors.goldDeep} weight="bold" />
          <Text style={[typography.caption, styles.copyText, { color: colors.goldDeep }]}>คัดลอก</Text>
        </Pressable>
      )}
    </View>
  );
};

export default function WalletTopupScreen() {
  // ไม่กันแคปหน้าจอ: ผู้ใช้ต้องแคป QR พร้อมเพย์ไปสแกนในแอปธนาคารได้ (FIXES L1 — เดิมกันไว้แล้วจ่ายไม่ได้)
  const router = useRouter();
  const { colors, gradients, isDark } = useTheme();
  const { isAuthenticated } = useAuthStore();

  // State - ข้อมูลพื้นฐาน
  // null = ยังโหลดยอดไม่ได้ (ห้ามแสดง ฿0.00 ให้ตกใจ)
  const [walletBalance, setWalletBalance] = useState<number | null>(null);
  const [selectedAmount, setSelectedAmount] = useState<number | null>(null);
  const [customAmount, setCustomAmount] = useState<string>('');
  const [isLoading, setIsLoading] = useState(false);

  // State - Payment Flow
  const [currentStep, setCurrentStep] = useState<PaymentStep>('amount');
  const [paymentMethods, setPaymentMethods] = useState<PaymentMethod[]>([]);
  const [selectedMethod, setSelectedMethod] = useState<PaymentMethod | null>(null);
  const [transaction, setTransaction] = useState<PaymentTransaction | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [loadingMethods, setLoadingMethods] = useState(false);
  // โหลดวิธีชำระไม่สำเร็จ (คนละเรื่องกับ "ยังไม่เปิดให้เติม")
  const [methodsError, setMethodsError] = useState(false);

  // สร้างรายการไม่สำเร็จ (แสดงการ์ดพร้อมปุ่มลองใหม่ในขั้นเลือกวิธีชำระ)
  const [createError, setCreateError] = useState<string | null>(null);
  // เช็คสถานะไม่ได้ติดกันหลายครั้ง (แสดงการ์ดพร้อมปุ่มลองใหม่ในขั้นชำระเงิน)
  const [pollError, setPollError] = useState<string | null>(null);
  // โอนธนาคาร: บิลที่ค้างอยู่ + กำลังส่งสลิป
  const [pendingBills, setPendingBills] = useState<PaymentTransaction[]>([]);
  const [sendingSlip, setSendingSlip] = useState(false);
  // เวลาที่รายการ/QR หมดอายุ (ms) — จาก server ถ้ามี ไม่งั้น 15 นาทีหลังสร้าง
  const [expiresAtMs, setExpiresAtMs] = useState<number | null>(null);

  // ตัวจับเวลา polling (setTimeout ต่อกันทีละรอบ — ไม่ยิงซ้อนกันตอนเน็ตช้า)
  const pollingTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const deepLinkTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  // รอบ polling ปัจจุบัน — ผลที่กลับมาจากรอบเก่า (ยกเลิก/เริ่มใหม่แล้ว) ต้องทิ้ง
  const pollSessionRef = useRef(0);
  const pollFailuresRef = useRef(0);
  const deadlineRef = useRef(0);
  const mountedRef = useRef(true);

  // 🪙 เติมเงินด้วยเหรียญ TPIX (แสดงเมื่อ server เปิดรับ) — ยอดเหรียญจริงออกให้ในหน้าจ่าย TPIX
  const { spot: tpixSpot, paymentsEnabled: tpixEnabled } = useTpixSpot(isAuthenticated);

  // โหลดข้อมูล wallet
  const loadWallet = useCallback(async () => {
    if (!isAuthenticated) return;

    setIsLoading(true);
    try {
      const response = await getWallet();
      if (!mountedRef.current) return;
      if (response?.success && response.data) {
        // server รุ่นเก่าส่งยอดเป็นข้อความ ("2196.00") — ไม่แปลงก่อน จะกลายเป็นต่อข้อความตอนบวกยอดเติม
        setWalletBalance(toMoney(response.data.balance));
      }
    } catch (error) {
      console.error('Load wallet error:', error);
    } finally {
      if (mountedRef.current) setIsLoading(false);
    }
  }, [isAuthenticated]);

  // โหลดวิธีชำระเงิน (กรอง wallet ออกเพื่อป้องกันการ pump เงิน)
  const loadPaymentMethods = useCallback(async () => {
    setLoadingMethods(true);
    setMethodsError(false);
    try {
      console.log('📋 Loading deposit methods...');
      const response = await getDepositMethods();
      if (!mountedRef.current) return;
      if (response?.success && response.methods) {
        // กรอง wallet/balance ออก - ไม่ให้ใช้ wallet เติม wallet (ป้องกัน pump เงิน)
        // PLAY-18: เติมเงินในแอปใช้ PromptPay (QR) กับโอนธนาคาร — กระเป๋าเงินแบบใช้ในระบบสำหรับสินค้า/ค่าส่ง
        const filteredMethods = response.methods.filter(
          (method) =>
            method.category !== 'wallet' &&
            method.id !== 'wallet' &&
            method.id !== 'balance' &&
            (method.category === 'qr' || method.id === 'bank_transfer' || /promptpay/i.test(String(method.id)))
        ).map((method) =>
          method.id === 'bank_transfer'
            ? { ...method, description: 'โอนเข้าบัญชีบริษัทตามยอดที่แจ้ง เงินเข้ากระเป๋าเอง' }
            : method
        );
        console.log('📋 Got methods:', filteredMethods.length, '(filtered wallet out)');
        setPaymentMethods(filteredMethods);
      } else {
        setMethodsError(true);
      }
    } catch (error) {
      console.error('Load payment methods error:', error);
      if (mountedRef.current) setMethodsError(true);
    } finally {
      if (mountedRef.current) setLoadingMethods(false);
    }
  }, []);

  useEffect(() => {
    loadWallet();
  }, [loadWallet]);

  // บิลโอนธนาคารที่ค้างอยู่ — โหลดทุกครั้งที่กลับมาขั้นเลือกจำนวนเงิน
  useEffect(() => {
    if (!isAuthenticated || currentStep !== 'amount') return undefined;
    let stale = false;
    getPendingBankTopups().then((bills) => {
      if (!stale) setPendingBills(bills);
    });
    return () => {
      stale = true;
    };
  }, [isAuthenticated, currentStep]);

  // ออกจากหน้า → หยุด polling + ตัวจับเวลาทั้งหมด
  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      pollSessionRef.current += 1;
      if (pollingTimerRef.current) clearTimeout(pollingTimerRef.current);
      if (deepLinkTimerRef.current) clearTimeout(deepLinkTimerRef.current);
      pollingTimerRef.current = null;
      deepLinkTimerRef.current = null;
    };
  }, []);

  // คำนวณจำนวนเงินที่จะเติม
  const getAmount = (): number => {
    if (selectedAmount) return selectedAmount;
    if (customAmount) return parseFloat(customAmount) || 0;
    return 0;
  };

  // เลือกจำนวนเงินด่วน
  const handleQuickAmount = (amount: number) => {
    setSelectedAmount(amount);
    setCustomAmount('');
  };

  // กรอกจำนวนเงินเอง
  const handleCustomAmount = (text: string) => {
    const numericValue = text.replace(/[^0-9]/g, '');
    setCustomAmount(numericValue);
    setSelectedAmount(null);
  };

  // ไปขั้นตอนเลือกวิธีชำระเงิน
  const handleProceedToMethod = async () => {
    const amount = getAmount();

    if (amount < MIN_AMOUNT) {
      Alert.alert('จำนวนเงินไม่ถูกต้อง', `เติมเงินขั้นต่ำ ${formatCurrency(MIN_AMOUNT)}`);
      return;
    }

    if (amount > MAX_AMOUNT) {
      Alert.alert('จำนวนเงินไม่ถูกต้อง', `เติมเงินสูงสุด ${formatCurrency(MAX_AMOUNT)}`);
      return;
    }

    // โหลดวิธีชำระเงินก่อนไปขั้นตอนถัดไป
    await loadPaymentMethods();
    setCurrentStep('method');
  };

  // เลือกวิธีชำระเงินและเริ่มทำรายการ
  const handleSelectPaymentMethod = async (method: PaymentMethod) => {
    if (isSubmitting) return;
    setSelectedMethod(method);
    setIsSubmitting(true);
    setCreateError(null);

    try {
      console.log('💳 Starting payment with method:', method.id);
      const amount = getAmount();

      const response = await initializeWalletTopup(amount, method.id);
      if (!mountedRef.current) return;

      if (response.success && response.transaction) {
        setTransaction(response.transaction);
        setCurrentStep('processing');

        // เริ่ม polling สำหรับ QR / Bank Transfer (หมดเวลาตาม expired_at จาก server หรือ 15 นาที)
        if (method.category === 'qr' || method.category === 'bank') {
          startStatusPolling(response.transaction.transaction_id, resolveDeadline(response.transaction));
        }

        // เปิด Deep Link สำหรับ TrueMoney หรือ wallet อื่น
        const deepLink = response.transaction.deep_link;
        if (deepLink) {
          if (deepLinkTimerRef.current) clearTimeout(deepLinkTimerRef.current);
          deepLinkTimerRef.current = setTimeout(() => {
            deepLinkTimerRef.current = null;
            Linking.openURL(deepLink).catch(() => {
              console.log('Cannot open deep link');
            });
          }, 500);
        }
      } else {
        setCreateError(
          isThaiText(response.message) ? response.message : 'สร้างรายการเติมเงินไม่สำเร็จ ลองใหม่อีกครั้งนะ'
        );
      }
    } catch (error) {
      console.error('Payment error:', error);
      if (mountedRef.current) setCreateError('เชื่อมต่อไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่นะ');
    } finally {
      if (mountedRef.current) setIsSubmitting(false);
    }
  };

  /**
   * 🪙 เติมเงินด้วยเหรียญ TPIX — POST /wallet/topup {payment_method:'tpix'} → เปิดหน้าจ่าย TPIX
   * (สถานะ/QR/ส่งเลขธุรกรรมอยู่ในหน้านั้น · สำเร็จแล้วเงินเข้ากระเป๋าอัตโนมัติ)
   */
  const handleTpixTopup = async (method: PaymentMethod) => {
    // กันกดซ้ำ: MethodCard ใช้ usePressGuard + การ์ดถูกปิดระหว่าง isSubmitting
    if (isSubmitting) return;
    setSelectedMethod(method);
    setIsSubmitting(true);
    try {
      const response = await initializeWalletTopup(getAmount(), 'tpix');
      if (!mountedRef.current) return;
      const tpix = response.success ? normalizeTpixPayment(response.transaction?.tpix) : null;
      if (tpix) {
        rememberTpixPayment(tpix);
        router.push(`/tpix-pay/${tpix.reference}?from=topup` as never);
      } else {
        Alert.alert(
          'เติมเงินด้วย TPIX ไม่สำเร็จ',
          isThaiText(response.message) ? response.message : 'ระบบยังออกยอดเหรียญให้ไม่ได้ตอนนี้ ลองใหม่อีกครั้ง หรือเลือกวิธีอื่นนะ'
        );
      }
    } catch {
      if (mountedRef.current) Alert.alert('เติมเงินด้วย TPIX ไม่สำเร็จ', 'เชื่อมต่อไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่นะ');
    } finally {
      if (mountedRef.current) {
        setIsSubmitting(false);
        setSelectedMethod(null);
      }
    }
  };

  // หยุด polling (ผลของรอบที่ยังค้างอยู่จะถูกทิ้ง)
  const stopPolling = () => {
    pollSessionRef.current += 1;
    if (pollingTimerRef.current) {
      clearTimeout(pollingTimerRef.current);
      pollingTimerRef.current = null;
    }
  };

  // หมดเวลาชำระ → หยุดเช็ค แล้วแสดงผล "หมดเวลา"
  const markExpired = () => {
    stopPolling();
    setPollError(null);
    setTransaction((prev) => (prev ? { ...prev, status: 'expired' } : prev));
    setCurrentStep('result');
  };

  /**
   * เริ่ม polling เช็คสถานะทุก 3 วินาที จนกว่าจะจบ / หมดเวลา (deadline) / เช็คไม่ได้ติดกันหลายครั้ง
   * @param deadline เวลาหมดอายุ (ms) — ถึงเวลาแล้วเช็คอีกรอบสุดท้ายก่อนตัดสินว่าหมดเวลา
   * @param immediate เช็ครอบแรกทันที (ใช้ตอนกด "ลองใหม่")
   */
  const startStatusPolling = (transactionId: string, deadline: number, immediate = false) => {
    console.log('🔄 Starting status polling for:', transactionId);
    stopPolling();
    const session = pollSessionRef.current;
    deadlineRef.current = deadline;
    pollFailuresRef.current = 0;
    setExpiresAtMs(deadline);
    setPollError(null);

    const isStale = () => !mountedRef.current || session !== pollSessionRef.current;

    const schedule = () => {
      pollingTimerRef.current = setTimeout(tick, POLL_INTERVAL_MS);
    };

    const tick = async () => {
      pollingTimerRef.current = null;
      if (isStale()) return;
      const expiredLocally = Date.now() >= deadlineRef.current;

      let response: Awaited<ReturnType<typeof checkPaymentStatus>>;
      try {
        response = await checkPaymentStatus(transactionId);
      } catch (error) {
        console.error('Status poll error:', error);
        response = { success: false };
      }
      if (isStale()) return;

      if (response.success && response.data) {
        pollFailuresRef.current = 0;
        console.log('🔄 Status check:', response.data.status);
        // /payment/{id}/status ไม่ส่ง qr_code/bank_info กลับมา → รวมกับค่าเดิม ไม่ทับทั้งก้อน (QR ไม่หายหลัง 3 วินาที)
        const fresh = Object.fromEntries(
          Object.entries(response.data).filter(([, v]) => v !== null && v !== undefined)
        ) as Partial<PaymentTransaction>;
        const latest = response.data;
        setTransaction((prev) => (prev ? { ...prev, ...fresh } : latest));

        if (TERMINAL_STATUSES.includes(response.data.status)) {
          stopPolling();
          setCurrentStep('result');
          if (response.data.status === 'completed') loadWallet();
          return;
        }
        // แนบสลิปแล้ว: บิลไม่หมดอายุ · ถึงมือแอดมินหรือรอนานพอแล้ว = หยุดเช็คในหน้านี้
        if (response.data.slip) {
          if (response.data.slip.checking && !expiredLocally) schedule();
          else stopPolling();
          return;
        }
        if (expiredLocally || response.data.is_expired === true) {
          markExpired();
          return;
        }
        schedule();
        return;
      }

      // เช็คไม่สำเร็จ
      if (expiredLocally) {
        markExpired();
        return;
      }
      pollFailuresRef.current += 1;
      if (pollFailuresRef.current >= MAX_POLL_FAILURES) {
        stopPolling();
        setPollError(
          isThaiText(response.message)
            ? response.message
            : 'เช็คสถานะการชำระเงินไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วกดลองใหม่นะ'
        );
        return;
      }
      schedule();
    };

    if (immediate) tick();
    else schedule();
  };

  // กด "ลองใหม่" หลังเช็คสถานะไม่ได้ (หมดเวลาแล้วก็ยังเช็คอีกรอบสุดท้ายให้)
  const handleRetryPolling = () => {
    if (!transaction) return;
    startStatusPolling(transaction.transaction_id, deadlineRef.current || resolveDeadline(transaction), true);
  };

  // เปิดบิลโอนธนาคารที่ค้างอยู่ต่อ
  const handleResumeBill = (bill: PaymentTransaction) => {
    setTransaction(bill);
    setCurrentStep('processing');
    startStatusPolling(bill.transaction_id, bill.slip ? Date.now() + SLIP_WAIT_MS : resolveDeadline(bill), true);
  };

  // แนบสลิปกับบิลเดิม (ระบบยังไม่เห็นเงินเข้า หรือโอนยอดไม่ตรง)
  const handleAttachSlip = async () => {
    const bill = transaction;
    if (!bill || sendingSlip) return;
    const source = await choosePhotoSource('แนบสลิปโอนเงิน');
    if (!source) return;
    const picked = await pickImages({ source, max: 1, maxBytes: MAX_SLIP_BYTES });
    const uri = picked?.uris[0];
    if (!uri || !mountedRef.current) return;

    setSendingSlip(true);
    const result = await attachTopupSlip(bill.transaction_id, uri);
    if (!mountedRef.current) return;
    setSendingSlip(false);
    if (result.success) {
      setTransaction((prev) => (prev?.transaction_id === bill.transaction_id ? { ...prev, ...result.data } : prev));
      setCurrentStep('processing');
      startStatusPolling(bill.transaction_id, Date.now() + SLIP_WAIT_MS);
      return;
    }
    Alert.alert('ส่งสลิปไม่สำเร็จ', result.message);
    // เน็ตหลุดหลังส่งถึงแล้ว หรือเงินเพิ่งเข้าพอดี → ให้สถานะจริงจาก server ตัดสิน
    if (currentStep === 'processing') startStatusPolling(bill.transaction_id, deadlineRef.current || resolveDeadline(bill), true);
  };

  // กด "ลองใหม่" หลังสร้างรายการไม่สำเร็จ
  const handleRetryCreate = () => {
    if (selectedMethod && selectedMethod.id !== 'tpix') handleSelectPaymentMethod(selectedMethod);
    else setCreateError(null);
  };

  // ล้างสถานะของรายการที่จบ/ยกเลิกแล้ว
  const resetPaymentState = () => {
    stopPolling();
    setTransaction(null);
    setSelectedMethod(null);
    setPollError(null);
    setCreateError(null);
    setExpiresAtMs(null);
  };

  // Copy to clipboard
  const handleCopy = async (text: string, label: string) => {
    await Clipboard.setStringAsync(text);
    Alert.alert('คัดลอกแล้ว', `${label} ถูกคัดลอกแล้ว`);
  };

  // กลับไปขั้นตอนก่อนหน้า
  const handleBack = () => {
    // ระหว่างรอชำระ: หยุดเช็คสถานะเฉพาะเมื่อผู้ใช้ยืนยันยกเลิกจริง (กด "ไม่ยกเลิก" = ยังรอผลต่อ)
    if (currentStep !== 'processing') {
      stopPolling();
    }

    if (currentStep === 'method') {
      // กำลังสร้างรายการ — ย้อนตอนนี้แล้วรายการจะเด้งกลับมาหน้าชำระเงินเอง
      if (isSubmitting) return;
      setCurrentStep('amount');
      setSelectedMethod(null);
      setCreateError(null);
    } else if (currentStep === 'processing' && isBankBill(transaction)) {
      // บิลโอนธนาคารไม่ถูกยกเลิก: โอนไปแล้วเงินยังเข้าเอง และเปิดบิลเดิมต่อได้
      if (sendingSlip) return;
      resetPaymentState();
      setCurrentStep('amount');
      loadWallet();
    } else if (currentStep === 'processing') {
      Alert.alert(
        'ยกเลิกการชำระเงิน?',
        'หากยกเลิกตอนนี้ รายการจะถูกยกเลิก',
        [
          { text: 'ไม่ยกเลิก', style: 'cancel' },
          {
            text: 'ยกเลิก',
            style: 'destructive',
            onPress: () => {
              resetPaymentState();
              setCurrentStep('amount');
            },
          },
        ]
      );
    } else if (currentStep === 'result') {
      // Reset all
      resetPaymentState();
      setCurrentStep('amount');
      setSelectedAmount(null);
      setCustomAmount('');
    } else {
      router.back();
    }
  };

  // ทำรายการใหม่
  const handleNewTransaction = () => {
    resetPaymentState();
    setCurrentStep('amount');
    setSelectedAmount(null);
    setCustomAmount('');
    loadWallet();
  };

  const amount = getAmount();
  const isValidAmount = amount >= MIN_AMOUNT && amount <= MAX_AMOUNT;

  // 🪙 การ์ดวิธีเติมด้วยเหรียญ TPIX (ไอคอนเหรียญจาก category 'other')
  const tpixEstimate = estimateTpixTotal(amount, tpixSpot?.price_thb ?? null);
  const tpixMethod: PaymentMethod = {
    id: 'tpix',
    name: 'เหรียญ TPIX',
    description:
      tpixEstimate !== null && tpixSpot
        ? `≈ ${formatTpix(tpixEstimate)} TPIX · 1 TPIX = ${tpixSpot.price_thb_display} · โอนจากกระเป๋าคริปโตบนเครือข่าย TPIX Chain`
        : 'โอนจากกระเป๋าคริปโตบนเครือข่าย TPIX Chain ระบบยืนยันบนเชนให้อัตโนมัติ',
    category: 'other',
    enabled: true,
  };

  // Render Step 1: เลือกจำนวนเงิน
  const renderAmountStep = () => (
    <>
      {/* ยอดเงินปัจจุบัน — การ์ดน้ำเงินแบบบัตรโลหะ */}
      <NavyCard>
        <View style={styles.cardHeadRow}>
          <Icon name="wallet" size={18} color={colors.goldLight} weight="fill" />
          <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>ยอดเงินปัจจุบัน</Text>
        </View>
        <View style={styles.balanceLine}>
          {isLoading ? (
            <ActivityIndicator color={colors.goldLight} />
          ) : (
            <MoneyText text={walletBalance === null ? '—' : formatCurrency(walletBalance)} color={colors.goldLight} size={34} />
          )}
        </View>
        {/* PLAY-18: กระเป๋าเงินแบบใช้ในระบบ — สำหรับสินค้าจริงและค่าจัดส่งเท่านั้น */}
        <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>
          ยอดเติมใช้ชำระค่าสินค้าและค่าจัดส่งในแอป
        </Text>
      </NavyCard>

      {/* บิลโอนธนาคารที่ค้างอยู่ — กลับมาทำต่อได้ */}
      {pendingBills.map((bill) => (
        <Card3D key={bill.transaction_id} style={styles.block} padding={spacing.lg}>
          <View style={styles.statusRow}>
            <IconTile icon="bank" tone="gold" size={44} />
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                {bill.slip ? 'รอตรวจสลิป' : 'รอโอนเงิน'} {formatCurrency(toMoney(bill.amount))}
              </Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                {bill.slip ? bill.slip.message : `โอนภายใน ${formatClock(resolveDeadline(bill))} น.`}
              </Text>
            </View>
          </View>
          <Button3D
            title={bill.slip ? 'ดูรายการ' : 'ดูบัญชีและยอดโอน'}
            variant="secondary"
            size="md"
            fullWidth
            style={styles.retryBtn}
            onPress={() => handleResumeBill(bill)}
          />
        </Card3D>
      ))}

      {/* เลือกจำนวนเงิน */}
      <Card3D style={styles.block} padding={spacing.lg}>
        <Text style={[typography.h3, { color: colors.textStrong }]}>เลือกจำนวนเงินที่ต้องการเติม</Text>

        {/* ปุ่มจำนวนเงินด่วน */}
        <View style={styles.quickGrid}>
          {QUICK_AMOUNTS.map((amt) => {
            const selected = selectedAmount === amt;
            return (
              <Pressable
                key={amt}
                onPress={() => handleQuickAmount(amt)}
                accessibilityRole="button"
                accessibilityState={{ selected }}
                style={({ pressed }) => [styles.quickItem, pressed && styles.pressed]}
              >
                {selected ? (
                  <LinearGradient
                    colors={gradients.navy}
                    start={{ x: 0, y: 0 }}
                    end={{ x: 0, y: 1 }}
                    style={[
                      styles.quickTile,
                      { borderColor: withAlpha(colors.gold, 0.6) },
                      shadowStyle('sm', colors.shadowDark),
                    ]}
                  >
                    <Text style={[styles.quickText, { color: colors.goldLight }]}>฿{amt.toLocaleString()}</Text>
                  </LinearGradient>
                ) : (
                  <View style={[styles.quickTile, { backgroundColor: colors.surface, borderColor: colors.border }]}>
                    <Text style={[styles.quickText, { color: colors.textStrong }]}>฿{amt.toLocaleString()}</Text>
                  </View>
                )}
              </Pressable>
            );
          })}
        </View>

        {/* กรอกจำนวนเงินเอง */}
        <View style={styles.orRow}>
          <View style={[styles.orLine, { backgroundColor: colors.divider }]} />
          <Text style={[typography.caption, { color: colors.textMuted }]}>หรือกรอกจำนวนเงินเอง</Text>
          <View style={[styles.orLine, { backgroundColor: colors.divider }]} />
        </View>

        <MoneyInput
          value={customAmount}
          onChangeText={handleCustomAmount}
          placeholder="0"
          keyboardType="numeric"
          maxLength={7}
          accessibilityLabel="กรอกจำนวนเงินเอง"
        />

        <View style={styles.hintRow}>
          <Icon name="info" size={14} color={colors.textFaint} />
          <Text style={[typography.caption, styles.flex, { color: colors.textFaint }]}>
            ขั้นต่ำ {formatCurrency(MIN_AMOUNT)} - สูงสุด {formatCurrency(MAX_AMOUNT)}
          </Text>
        </View>
      </Card3D>

      {/* สรุปการเติมเงิน */}
      {amount > 0 && (
        <Card3D variant="inset" style={styles.block} padding={spacing.lg}>
          <InfoRow label="จำนวนเงินที่จะเติม" value={formatCurrency(amount)} />
          {walletBalance !== null && (
            <>
              <View style={[styles.divider, { backgroundColor: colors.divider }]} />
              <InfoRow label="ยอดเงินหลังเติม" strong>
                <Text style={[typography.h2, styles.tabular, { color: colors.success }]}>
                  {formatCurrency(walletBalance + amount)}
                </Text>
              </InfoRow>
            </>
          )}
        </Card3D>
      )}

      {/* ข้อมูลการชำระเงิน */}
      <Card3D style={styles.block} padding={spacing.md}>
        {TRUST_POINTS.map((point, index) => (
          <View
            key={point.text}
            style={[
              styles.trustRow,
              index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider },
            ]}
          >
            <IconTile icon={point.icon} tone={point.tone} size={36} />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{point.text}</Text>
          </View>
        ))}
      </Card3D>
    </>
  );

  // Render Step 2: เลือกวิธีชำระเงิน
  const renderMethodStep = () => (
    <>
      {/* แสดงจำนวนเงิน */}
      <NavyCard contentStyle={styles.amountHero}>
        <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>จำนวนเงินที่จะเติม</Text>
        <MoneyText text={formatCurrency(amount)} color={colors.goldLight} size={38} />
      </NavyCard>

      <SectionHeader title="เลือกวิธีชำระเงิน" style={styles.sectionHeader} />

      {/* สร้างรายการไม่สำเร็จ → การ์ดแจ้งพร้อมปุ่มลองใหม่ */}
      {!!createError && (
        <Card3D style={[styles.block, { marginBottom: spacing.lg }]} padding={spacing.lg}>
          <View style={styles.statusRow}>
            <View style={[styles.statusSpinner, { backgroundColor: colors.dangerSoft }]}>
              <Icon name="warning-circle" size={20} color={colors.danger} />
            </View>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>สร้างรายการไม่สำเร็จ</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{createError}</Text>
            </View>
          </View>
          <Button3D
            title="ลองใหม่"
            icon="arrows-clockwise"
            size="md"
            fullWidth
            style={styles.retryBtn}
            loading={isSubmitting}
            disabled={isSubmitting}
            onPress={handleRetryCreate}
          />
        </Card3D>
      )}

      {loadingMethods ? (
        <View style={styles.centerBox}>
          <ActivityIndicator size="large" color={colors.gold} />
          <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>
            กำลังโหลดวิธีชำระเงิน...
          </Text>
        </View>
      ) : methodsError && paymentMethods.length === 0 ? (
        <Card3D variant="flat" padding={spacing.xl} contentStyle={styles.centerBox}>
          <IconTile icon="warning-circle" tone="gold" size={56} />
          <Text style={[typography.body, styles.centerText, { color: colors.textMuted }]}>
            โหลดวิธีชำระเงินไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่นะ
          </Text>
          <Button3D title="ลองใหม่" icon="arrows-clockwise" size="md" onPress={loadPaymentMethods} />
        </Card3D>
      ) : paymentMethods.length === 0 ? (
        <Card3D variant="flat" padding={spacing.xl} contentStyle={styles.centerBox}>
          <IconTile icon="wallet" tone="gold" size={56} />
          <Text style={[typography.body, styles.centerText, { color: colors.textMuted }]}>
            ตอนนี้ยังเติมเงินในแอปไม่ได้ ลองใหม่ภายหลังนะ
          </Text>
        </Card3D>
      ) : (
        <View style={styles.methodList}>
          {paymentMethods.map((method) => {
            const selected = selectedMethod?.id === method.id;
            return (
              <MethodCard
                key={method.id}
                method={method}
                selected={selected}
                busy={isSubmitting && selected}
                dimmed={isSubmitting && !selected}
                disabled={!isMethodAvailable(method) || isSubmitting}
                onPress={() => isMethodAvailable(method) && handleSelectPaymentMethod(method)}
              />
            );
          })}
        </View>
      )}

      {/* 🪙 เหรียญ TPIX — แสดงเมื่อ server เปิดรับ · ยอดเหรียญโดยประมาณจากราคาจริงบน DEX */}
      {!IS_PLAY_BUILD && !loadingMethods && tpixEnabled === true && (
        <View style={[styles.methodList, styles.tpixMethod]}>
          <MethodCard
            method={tpixMethod}
            selected={selectedMethod?.id === 'tpix'}
            busy={isSubmitting && selectedMethod?.id === 'tpix'}
            dimmed={isSubmitting && selectedMethod?.id !== 'tpix'}
            disabled={isSubmitting}
            onPress={() => handleTpixTopup(tpixMethod)}
          />
        </View>
      )}
    </>
  );

  // Render Step 3: กำลังชำระเงิน
  const renderProcessingStep = () => (
    <View>
      {/* QR Code สำหรับ PromptPay — การ์ดขาว แถบน้ำเงิน กรอบทอง */}
      {transaction?.qr_code && (
        <View
          style={[
            styles.qrCard,
            { backgroundColor: colors.card, borderColor: colors.border },
            shadowStyle('md', colors.shadowDark),
          ]}
        >
          <View style={styles.qrClip}>
            <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.qrBand}>
              <BrandImage
                source={KANOK}
                contentFit="contain"
                accessible={false}
                pointerEvents="none"
                style={[styles.qrKanok, { opacity: isDark ? 0.3 : 0.42 }]}
              />
              <View style={styles.qrTitleRow}>
                <Icon name="qr-code" size={20} color={colors.goldLight} />
                <Text style={[typography.serifSm, { color: colors.onHeader }]}>สแกน QR Code เพื่อชำระเงิน</Text>
              </View>
            </LinearGradient>

            <View style={styles.qrBody}>
              {/* QR ต้องอยู่บนพื้นขาวเสมอ (สแกนติดทั้งโหมดมืด/สว่าง) → ใช้สีการ์ดของธีมสว่าง */}
              <LinearGradient
                colors={gradients.goldBorder}
                start={{ x: 0, y: 0 }}
                end={{ x: 1, y: 1 }}
                style={[styles.qrFrame, shadowStyle('md', colors.shadowDark)]}
              >
                <View style={[styles.qrPlate, { backgroundColor: LIGHT_THEME.colors.card }]}>
                  {(() => {
                    // qr_code จาก server ส่วนใหญ่เป็น data:image/svg+xml → ต้องวาดด้วย SvgXml (Image วาด SVG ไม่ได้)
                    const qr = resolveQrSource(transaction.qr_code, transaction.qr_code_url);
                    if (qr?.kind === 'svg') {
                      return <SvgXml xml={qr.xml} width={styles.qrImage.width} height={styles.qrImage.height} />;
                    }
                    if (qr?.kind === 'image') {
                      return <Image source={{ uri: qr.uri }} style={styles.qrImage} resizeMode="contain" />;
                    }
                    return (
                      <Text style={[typography.bodySm, styles.centerText, { color: LIGHT_THEME.colors.textMuted }]}>
                        แสดง QR ไม่ได้ กรุณาใช้ข้อมูลบัญชีด้านล่าง หรือลองใหม่อีกครั้ง
                      </Text>
                    );
                  })()}
                </View>
              </LinearGradient>

              <MoneyText text={formatCurrency(toMoney(transaction.amount))} color={colors.goldDeep} size={32} style={styles.qrAmount} />
              <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>
                เปิดแอพธนาคารแล้วสแกน QR Code นี้
              </Text>
            </View>
          </View>
        </View>
      )}

      {/* ยอดโอนมีเศษสตางค์ → บอกบรรทัดเดียวว่าทำไม และเงินเข้าจริงเท่าไร */}
      {topupCredit(transaction).extra > 0 && !transaction?.slip && (
        <Text style={[typography.bodySm, styles.centerText, styles.creditNote, { color: colors.textMuted }]}>
          โอนให้ตรงทุกสตางค์ เศษสตางค์ใช้จับคู่ยอดโอน เงินเข้ากระเป๋า {formatCurrency(topupCredit(transaction).credit)}
        </Text>
      )}

      {/* Bank Transfer Info */}
      {transaction?.bank_info && !transaction.slip && (
        <Card3D style={styles.block} padding={spacing.lg}>
          <View style={styles.cardTitleRow}>
            <IconTile icon="bank" tone="navy" size={40} />
            <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>โอนเงินไปยังบัญชีนี้</Text>
          </View>

          <BankInfoLine label="ธนาคาร" value={transaction.bank_info.bank_name} />
          <BankInfoLine label="ชื่อบัญชี" value={transaction.bank_info.account_name} />
          <BankInfoLine
            label="เลขบัญชี"
            value={transaction.bank_info.account_number}
            onCopy={() => handleCopy(transaction.bank_info!.account_number.replace(/\D/g, ''), 'เลขบัญชี')}
          />
          <BankInfoLine
            label="จำนวนเงิน"
            value={formatCurrency(toMoney(transaction.amount))}
            money
            onCopy={() => handleCopy(toMoney(transaction.amount).toFixed(2), 'จำนวนเงิน')}
          />
        </Card3D>
      )}

      {/* แนบสลิปแล้ว → ผลตรวจ */}
      {!!transaction?.slip && (
        <Card3D style={styles.block} padding={spacing.lg}>
          <View style={styles.statusRow}>
            <View style={[styles.statusSpinner, { backgroundColor: colors.goldSoft }]}>
              {transaction.slip.checking ? (
                <ActivityIndicator size="small" color={colors.goldDeep} />
              ) : (
                <Icon name="receipt" size={20} color={colors.goldDeep} />
              )}
            </View>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ได้รับสลิปแล้ว</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{transaction.slip.message}</Text>
            </View>
          </View>
        </Card3D>
      )}

      {/* Status — เช็คสถานะไม่ได้ = การ์ดแจ้งพร้อมปุ่มลองใหม่ */}
      {pollError ? (
        <Card3D style={styles.block} padding={spacing.lg}>
          <View style={styles.statusRow}>
            <View style={[styles.statusSpinner, { backgroundColor: colors.dangerSoft }]}>
              <Icon name="warning-circle" size={20} color={colors.danger} />
            </View>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>เช็คสถานะการชำระเงินไม่ได้</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{pollError}</Text>
            </View>
          </View>
          <Button3D
            title="ลองใหม่"
            icon="arrows-clockwise"
            size="md"
            fullWidth
            style={styles.retryBtn}
            onPress={handleRetryPolling}
          />
        </Card3D>
      ) : transaction?.slip ? null : (
        <Card3D style={styles.block} padding={spacing.lg}>
          <View style={styles.statusRow}>
            <View style={[styles.statusSpinner, { backgroundColor: colors.goldSoft }]}>
              <ActivityIndicator size="small" color={colors.goldDeep} />
            </View>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รอการชำระเงิน...</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                {expiresAtMs
                  ? `ชำระภายใน ${formatClock(expiresAtMs)} น. · ระบบจะอัปเดตอัตโนมัติเมื่อชำระสำเร็จ`
                  : 'ระบบจะอัปเดตอัตโนมัติเมื่อชำระสำเร็จ'}
              </Text>
            </View>
          </View>
        </Card3D>
      )}

      {/* โอนแล้วเงินไม่เข้า → แนบสลิป */}
      {isBankBill(transaction) && !transaction?.slip && (
        <Card3D style={styles.block} padding={spacing.lg}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>โอนแล้วเงินยังไม่เข้า?</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            รอ 1-5 นาทีก่อน ถ้ายังไม่เข้าหรือโอนยอดไม่ตรง แนบสลิปที่เห็น QR ยอด และเวลาโอน
          </Text>
          <Button3D
            title="แนบสลิป"
            icon="receipt"
            variant="secondary"
            size="md"
            fullWidth
            style={styles.retryBtn}
            loading={sendingSlip}
            disabled={sendingSlip}
            onPress={handleAttachSlip}
          />
        </Card3D>
      )}

      {/* Transaction ID */}
      <View style={styles.txIdRow}>
        <Icon name="receipt" size={14} color={colors.textFaint} />
        <Text style={[typography.caption, { color: colors.textFaint }]}>
          รหัสรายการ: {transaction?.transaction_id}
        </Text>
      </View>
    </View>
  );

  // Render Step 4: ผลลัพธ์
  const renderResultStep = () => {
    const isSuccess = transaction?.status === 'completed';
    // หมดเวลาแต่อาจโอนไปแล้ว → ยังแนบสลิปได้
    const canSendSlip = transaction?.status === 'expired' && isBankBill(transaction) && !transaction.slip;

    return (
      <ScrollView
        style={styles.flex}
        contentContainerStyle={styles.resultScroll}
        showsVerticalScrollIndicator={false}
      >
        <StepTrack steps={STEP_LABELS} current={STEP_ORDER.indexOf('result')} style={styles.steps} />

        <Card3D padding={spacing.xl} contentStyle={styles.resultCard}>
          <View style={[styles.resultHalo, { backgroundColor: isSuccess ? colors.successSoft : colors.dangerSoft }]}>
            <View style={[styles.resultIcon, { backgroundColor: isSuccess ? colors.success : colors.danger }]}>
              <Icon name={isSuccess ? 'check' : 'x'} size={34} color={colors.textOnAccent} weight="bold" />
            </View>
          </View>

          <Text style={[typography.serif, styles.centerText, { color: colors.textStrong }]}>
            {isSuccess ? 'เติมเงินสำเร็จ!' : 'การชำระเงินไม่สำเร็จ'}
          </Text>

          {isSuccess ? (
            <>
              <MoneyText text={`+${formatCurrency(topupCredit(transaction).credit)}`} color={colors.success} size={34} />
              <Text style={[typography.bodySm, styles.centerText, { color: colors.textMuted }]}>
                {topupCredit(transaction).extra > 0
                  ? `คุณโอน ${formatCurrency(toMoney(transaction?.amount))} เศษสตางค์ใช้จับคู่ยอดโอน ไม่เข้ากระเป๋า`
                  : 'เงินเข้ากระเป๋าแล้ว'}
              </Text>
            </>
          ) : (
            <Text style={[typography.body, styles.centerText, { color: colors.textMuted }]}>
              {transaction?.slip ? transaction.slip.message :
                canSendSlip ? 'หมดเวลาโอนแล้ว ถ้าโอนไปแล้วให้แนบสลิป ถ้ายังไม่ได้โอนให้สร้างรายการใหม่' :
                transaction?.status === 'expired' ? 'QR หมดอายุแล้ว สร้างรายการใหม่เพื่อเติมเงินอีกครั้งนะ' :
                transaction?.status === 'cancelled' ? 'รายการถูกยกเลิก' :
                  'กรุณาลองใหม่อีกครั้ง'}
            </Text>
          )}

          {/* New Balance */}
          {isSuccess && (
            <View style={[styles.newBalance, { borderTopColor: colors.divider }]}>
              <Text style={[typography.caption, { color: colors.textMuted }]}>ยอดเงินใหม่</Text>
              <MoneyText text={walletBalance === null ? '—' : formatCurrency(walletBalance)} color={colors.textStrong} size={28} />
            </View>
          )}
        </Card3D>

        {/* Actions */}
        <View style={styles.resultActions}>
          {canSendSlip && (
            <Button3D
              title="โอนแล้ว แนบสลิป"
              icon="receipt"
              variant="secondary"
              size="lg"
              fullWidth
              loading={sendingSlip}
              disabled={sendingSlip}
              onPress={handleAttachSlip}
            />
          )}
          <Button3D
            title={isSuccess ? 'เติมเงินอีก' : 'ลองใหม่'}
            icon={isSuccess ? 'plus' : 'arrows-clockwise'}
            size="lg"
            fullWidth
            onPress={handleNewTransaction}
          />
          <Button3D title="กลับหน้าหลัก" variant="secondary" size="lg" fullWidth onPress={() => router.back()} />
        </View>
      </ScrollView>
    );
  };

  // Render footer button (แถบลอยท้ายจอ)
  const renderFooter = () => {
    if (currentStep === 'amount') {
      return (
        <ActionBar>
          <Button3D
            title={`เลือกวิธีชำระเงิน ${amount > 0 ? formatCurrency(amount) : ''}`}
            icon="credit-card"
            size="lg"
            fullWidth
            disabled={!isValidAmount || isSubmitting}
            onPress={handleProceedToMethod}
          />
        </ActionBar>
      );
    }

    if (currentStep === 'method' && isSubmitting) {
      return (
        <ActionBar>
          <Button3D title="กำลังสร้างรายการ..." size="lg" fullWidth loading />
        </ActionBar>
      );
    }

    if (currentStep === 'processing' && isBankBill(transaction)) {
      return (
        <ActionBar>
          <Button3D title="กลับหน้าเติมเงิน" variant="secondary" size="lg" fullWidth disabled={sendingSlip} onPress={handleBack} />
        </ActionBar>
      );
    }

    if (currentStep === 'processing') {
      return (
        <ActionBar>
          <Button3D title="ยกเลิก" icon="x" variant="secondary" size="lg" fullWidth onPress={handleBack} />
        </ActionBar>
      );
    }

    return null;
  };

  // Get header title
  const getHeaderTitle = () => {
    switch (currentStep) {
      case 'amount':
        return 'เติมเงิน';
      case 'method':
        return 'เลือกวิธีชำระเงิน';
      case 'processing':
        return 'ชำระเงิน';
      case 'result':
        return 'ผลลัพธ์';
      default:
        return 'เติมเงิน';
    }
  };

  return (
    <Screen title={getHeaderTitle()} onBack={handleBack} scroll={false}>
      {currentStep === 'result' ? (
        // Result step ไม่มีช่องกรอก → ไม่ต้องหลบคีย์บอร์ด
        renderResultStep()
      ) : (
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
          style={styles.flex}
        >
          <ScrollView
            style={styles.flex}
            contentContainerStyle={styles.content}
            showsVerticalScrollIndicator={false}
            keyboardShouldPersistTaps="handled"
          >
            <StepTrack steps={STEP_LABELS} current={STEP_ORDER.indexOf(currentStep)} style={styles.steps} />

            {currentStep === 'amount' && renderAmountStep()}
            {currentStep === 'method' && renderMethodStep()}
            {currentStep === 'processing' && renderProcessingStep()}
          </ScrollView>

          {renderFooter()}
        </KeyboardAvoidingView>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  content: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    paddingBottom: spacing.xxl,
  },
  steps: {
    marginBottom: spacing.xl,
  },
  block: {
    marginTop: spacing.lg,
  },
  sectionHeader: {
    marginTop: spacing.xxl,
  },
  pressed: {
    opacity: 0.85,
    transform: [{ scale: 0.98 }],
  },
  tabular: {
    fontVariant: ['tabular-nums'],
  },
  centerText: {
    textAlign: 'center',
  },
  divider: {
    height: StyleSheet.hairlineWidth,
    marginVertical: spacing.sm,
  },

  // การ์ดยอดเงิน
  cardHeadRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
  },
  balanceLine: {
    minHeight: 44,
    justifyContent: 'center',
    alignItems: 'flex-start',
    marginTop: spacing.xs,
    marginBottom: spacing.xs,
  },
  amountHero: {
    alignItems: 'center',
    gap: spacing.xs,
    paddingVertical: spacing.xxl,
  },

  // จำนวนเงินด่วน — 4 ช่องแถวแรก 3 ช่องแถวสอง (ยืดเต็มแถว)
  quickGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  quickItem: {
    flexGrow: 1,
    flexBasis: '22%',
  },
  quickTile: {
    height: 50,
    borderRadius: 16,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: spacing.xs,
  },
  quickText: {
    fontSize: 15,
    fontWeight: '700',
    fontVariant: ['tabular-nums'],
  },
  orRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.xl,
    marginBottom: spacing.md,
  },
  orLine: {
    flex: 1,
    height: 1,
  },
  hintRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginTop: spacing.sm,
  },
  trustRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.sm,
  },

  // วิธีชำระเงิน
  centerBox: {
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.xxl,
  },
  methodList: {
    gap: spacing.md,
  },
  tpixMethod: {
    marginTop: spacing.md,
  },
  methodCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    borderRadius: 20,
    padding: spacing.lg,
  },
  methodDesc: {
    marginTop: 2,
  },
  methodPill: {
    marginTop: spacing.xs,
  },
  methodUnavailable: {
    opacity: 0.5,
  },
  methodDimmed: {
    opacity: 0.6,
  },

  // QR
  qrCard: {
    borderRadius: radii.xl,
    borderWidth: 1,
  },
  qrClip: {
    // เส้นขอบ 1px ของการ์ดดันเนื้อหาเข้ามา → มุมด้านในเล็กกว่ามุมนอก 1
    borderRadius: radii.xl - 1,
    overflow: 'hidden',
  },
  qrBand: {
    paddingHorizontal: spacing.xl,
    paddingTop: spacing.lg,
    paddingBottom: 52,
  },
  qrKanok: {
    position: 'absolute',
    top: -12,
    right: -34,
    width: 150,
    height: 132,
  },
  qrTitleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  qrBody: {
    alignItems: 'center',
    paddingHorizontal: spacing.xl,
    paddingBottom: spacing.xl,
  },
  qrFrame: {
    marginTop: -38,
    borderRadius: 24,
    padding: 2,
  },
  qrPlate: {
    borderRadius: 22,
    padding: spacing.lg,
  },
  qrImage: {
    width: 216,
    height: 216,
  },
  qrAmount: {
    marginTop: spacing.lg,
  },
  creditNote: {
    marginTop: spacing.md,
    paddingHorizontal: spacing.md,
  },

  // ข้อมูลโอนเงิน
  cardTitleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginBottom: spacing.sm,
  },
  bankLine: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.md,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  copyBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
    borderRadius: radii.pill,
  },
  copyText: {
    fontWeight: '700',
  },
  statusRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  statusSpinner: {
    width: 44,
    height: 44,
    borderRadius: 15,
    alignItems: 'center',
    justifyContent: 'center',
  },
  retryBtn: {
    marginTop: spacing.md,
  },
  txIdRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.xs,
    paddingVertical: spacing.lg,
  },

  // ผลลัพธ์
  resultScroll: {
    flexGrow: 1,
    justifyContent: 'center',
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    paddingBottom: spacing.xxxl,
  },
  resultCard: {
    alignItems: 'center',
    gap: spacing.sm,
  },
  resultHalo: {
    width: 96,
    height: 96,
    borderRadius: 48,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: spacing.sm,
  },
  resultIcon: {
    width: 64,
    height: 64,
    borderRadius: 32,
    alignItems: 'center',
    justifyContent: 'center',
  },
  newBalance: {
    alignSelf: 'stretch',
    alignItems: 'center',
    marginTop: spacing.md,
    paddingTop: spacing.lg,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  resultActions: {
    gap: spacing.md,
    marginTop: spacing.xl,
  },
});
