/**
 * GiftSheet — แผ่นล่างส่งสติ๊กเกอร์ของขวัญ / ทิปเงิน ให้ไรเดอร์ ร้าน หรือคนไลฟ์ (ตัดจากกระเป๋าเงิน)
 *
 * ขั้นตอน: เลือก (สติ๊กเกอร์ + จำนวน หรือ ทิปตามจำนวนเงิน) + ข้อความ → ยืนยัน "รวม ฿X" → ส่ง → แอนิเมชันฉลอง
 *
 * - ราคา / ขั้นต่ำทิป / เพดาน / จำนวนสูงสุด / ค่าธรรมเนียม มาจาก GET /gifts/catalog ทุกครั้งที่เปิดแผ่น
 * - idempotency_key สร้างครั้งเดียวต่อ "การกดยืนยัน" หนึ่งรอบ — กดซ้ำ/เน็ตหลุดแล้วลองใหม่ใช้ key เดิม (server ไม่ตัดเงินซ้ำ)
 *   เปลี่ยนของ/จำนวน/ข้อความ หรือ server ปฏิเสธชัดเจน (4xx) → รอบหน้าสร้าง key ใหม่
 * - ระหว่างส่งปิดแผ่นไม่ได้ และทุกปุ่มถูกปิด (กันกดซ้ำ)
 * - เงินไม่พอ → ปุ่มไปหน้าเติมเงิน (app/wallet-topup.tsx)
 * - ส่งสำเร็จ → เล่น GiftAnimationOverlay (ภายในแผ่น เต็มจอ ไม่บังการกด) + เรียก onSent
 *   (ไม่อยากให้แผ่นเล่นเอง เช่น หน้าไลฟ์ที่มี overlay ของตัวเอง → playOverlay={false})
 * - 🏅 แท็บ "ของแต่ง" (2026-12-20): สีชื่อ / ป้ายข้างชื่อ / กรอบรูป มอบให้ผู้รับ 1 ชิ้นต่อครั้ง
 *   ซื้อให้ตัวเองไม่ได้ (server ตอบ SELF_PURCHASE) · ผู้รับเลือกสวมได้ที่ "ตู้ของแต่ง"
 * - 🔐 PIN (2026-12-20): ยอดเกินค่าที่แอดมินตั้ง (catalog.pin) → ขั้นยืนยันต้องใส่ PIN กระเป๋าเงิน 6 หลัก
 *   ยังไม่มี PIN → ตั้งได้ในแผ่นนี้เลย (POST /wallet/pin เดียวกับหน้าถอนเงิน) · PIN ไม่ถูกเก็บ ล้างทุกครั้งหลังกดส่ง
 *   ผิด = บอกจำนวนครั้งที่เหลือ · ครบ 5 ครั้งกระเป๋าล็อก 30 นาที (ตัวนับเดียวกับถอน/โอน — นับที่ server)
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Modal,
  Pressable,
  ScrollView,
  StyleSheet,
  View,
} from 'react-native';
import { router } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, Icon, formatBaht, resultHaptic, selectionHaptic } from '@/components/ui';
import {
  cosmeticDurationText,
  getGiftCatalog,
  giftPinNeeded,
  newGiftIdempotencyKey,
  recipientRoleLabel,
  roundMoney,
  sendGift,
  type CosmeticCatalogItem,
  type CosmeticKind,
  type CosmeticRef,
  type GiftCatalog,
  type GiftContextType,
  type GiftItem,
  type GiftPinStatus,
  type GiftRecipientRole,
  type GiftSend,
} from '@/services/api/giftsApi';
import { setWalletPin } from '@/services/api/accountApi';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, radii, spacing, typography, withAlpha } from '@/theme';
import { GiftAnimationOverlay, type GiftAnimationOverlayHandle } from './GiftAnimationOverlay';
import { CosmeticBadge, DecoratedName, FramedAvatar } from './Cosmetics';

export type GiftSheetTab = 'sticker' | 'cosmetic' | 'tip';

/** กลุ่มของแต่งในแท็บ (ลำดับที่แสดง) */
const COSMETIC_GROUPS: { kind: CosmeticKind; label: string }[] = [
  { kind: 'name_color', label: 'สีชื่อ' },
  { kind: 'badge', label: 'ป้ายข้างชื่อ' },
  { kind: 'frame', label: 'กรอบรูป' },
];

/** ของในแคตตาล็อก → รูปแบบที่ตัวแสดงผลใช้ (ตัวอย่างหน้าตาในแผ่น) */
const previewRef = (c: CosmeticCatalogItem): CosmeticRef => ({
  id: c.id,
  code: c.code,
  kind: c.kind,
  name_th: c.name_th,
  emoji: c.emoji,
  colors: c.colors,
  effect: c.effect,
  given_by: 'คุณ',
  expires_at: null,
});

const onlyDigits = (v: string) => v.replace(/\D/g, '').slice(0, 6);

export interface GiftSheetProps {
  visible: boolean;
  onClose: () => void;
  contextType: GiftContextType;
  contextId: number;
  recipientRole: GiftRecipientRole;
  recipientUserId?: number;
  recipientName?: string;
  /** แท็บที่เปิดก่อน (ค่าเริ่มต้น = สติ๊กเกอร์) */
  initialTab?: GiftSheetTab;
  /** เล่นแอนิเมชันฉลองในแผ่นเองหลังส่งสำเร็จ (ค่าเริ่มต้น true) */
  playOverlay?: boolean;
  onSent?: (gift: GiftSend) => void;
}

type Step = 'pick' | 'confirm' | 'done';

/** error ที่ "อาจถึง server แล้ว" — ลองใหม่ต้องใช้ key เดิม */
const isRetryableFailure = (status: number, code: string) =>
  status === 0 || status >= 500 || code === 'NETWORK_ERROR' || code === 'TIMEOUT';

/** ล้างช่องเงินให้เหลือตัวเลข + จุดเดียว + ทศนิยม 2 ตำแหน่ง */
const sanitizeMoneyInput = (raw: string): string => {
  const cleaned = raw.replace(/,/g, '.').replace(/[^0-9.]/g, '');
  const [intPart, ...rest] = cleaned.split('.');
  const frac = rest.join('').slice(0, 2);
  const intClean = intPart.replace(/^0+(?=\d)/, '').slice(0, 7);
  return rest.length > 0 ? `${intClean || '0'}.${frac}` : intClean;
};

export const GiftSheet: React.FC<GiftSheetProps> = ({
  visible,
  onClose,
  contextType,
  contextId,
  recipientRole,
  recipientUserId,
  recipientName,
  initialTab: requestedTab = 'sticker',
  playOverlay = true,
  onSent,
}) => {
  const { colors, isDark } = useTheme();
  const insets = useSafeAreaInsets();

  const [catalog, setCatalog] = useState<GiftCatalog | null>(null);
  const [loading, setLoading] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);
  // build Play ขายของดิจิทัลในแอปไม่ได้ → เหลือแท็บทิปแท็บเดียว ไม่ว่าหน้าไหนจะขอแท็บอะไร
  const digitalGifts = isFeatureEnabled('DIGITAL_GIFTS_ENABLED');
  const initialTab: GiftSheetTab = digitalGifts ? requestedTab : 'tip';
  const [tab, setTab] = useState<GiftSheetTab>(initialTab);
  const [selectedCode, setSelectedCode] = useState<string | null>(null);
  const [quantity, setQuantity] = useState(1);
  const [tipText, setTipText] = useState('');
  const [message, setMessage] = useState('');
  const [step, setStep] = useState<Step>('pick');
  const [sending, setSending] = useState(false);
  const [note, setNote] = useState<{ text: string; insufficient?: boolean } | null>(null);
  const [balance, setBalance] = useState<number | null>(null);
  const [sent, setSent] = useState<GiftSend | null>(null);
  // 🏅 ของแต่งที่เลือก
  const [selectedCosmeticCode, setSelectedCosmeticCode] = useState<string | null>(null);
  // 🔐 PIN — อยู่ในหน่วยความจำของแผ่นเท่านั้น ล้างทุกครั้งหลังกดส่ง/ปิดแผ่น
  const [pinStatus, setPinStatus] = useState<GiftPinStatus | null>(null);
  const [pin, setPin] = useState('');
  const [newPin, setNewPin] = useState('');
  const [newPin2, setNewPin2] = useState('');
  const [pinSaving, setPinSaving] = useState(false);
  const [pinNote, setPinNote] = useState<{ text: string; ok?: boolean } | null>(null);

  const mountedRef = useRef(true);
  /** key ของการกดยืนยันรอบปัจจุบัน (null = รอบใหม่) */
  const attemptKeyRef = useRef<string | null>(null);
  /** กันกดยืนยันซ้ำก่อน state sending จะทัน render */
  const sendingRef = useRef(false);
  const overlayRef = useRef<GiftAnimationOverlayHandle>(null);
  /** เลขรอบการเปิดแผ่น — ผลโหลดของรอบเก่าห้ามทับรอบใหม่ */
  const openSeqRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const loadCatalog = useCallback(async () => {
    const seq = openSeqRef.current;
    setLoading(true);
    setLoadError(null);
    const res = await getGiftCatalog();
    if (!mountedRef.current || seq !== openSeqRef.current) return;
    setLoading(false);
    if (res.success) {
      setCatalog(res.data);
      setBalance(res.data.wallet_balance);
      setPinStatus(res.data.pin);
      setSelectedCode((prev) => (prev && res.data.items.some((g) => g.code === prev) ? prev : res.data.items[0]?.code ?? null));
      setSelectedCosmeticCode((prev) =>
        prev && res.data.cosmetics.some((c) => c.code === prev) ? prev : res.data.cosmetics[0]?.code ?? null
      );
      // แท็บที่เปิดไม่มีของ → ไปแท็บที่มี
      setTab((t) =>
        t === 'sticker' && res.data.items.length === 0
          ? res.data.cosmetics.length > 0 ? 'cosmetic' : 'tip'
          : t === 'cosmetic' && res.data.cosmetics.length === 0
            ? res.data.items.length > 0 ? 'sticker' : 'tip'
            : t
      );
    } else {
      setLoadError(res.message);
    }
  }, []);

  // เปิดแผ่นทุกครั้ง = เริ่มใหม่หมด (คนละออเดอร์/คนละผู้รับ ไม่ค้างของเก่า)
  useEffect(() => {
    if (!visible) return;
    openSeqRef.current += 1;
    setTab(initialTab);
    setQuantity(1);
    setTipText('');
    setMessage('');
    setStep('pick');
    setNote(null);
    setSent(null);
    setSending(false);
    setPin('');
    setNewPin('');
    setNewPin2('');
    setPinNote(null);
    sendingRef.current = false;
    attemptKeyRef.current = null;
    loadCatalog();
  }, [visible, contextType, contextId, recipientRole, recipientUserId, initialTab, loadCatalog]);

  // ปิดแผ่น = ลืม PIN ที่พิมพ์ค้างไว้
  useEffect(() => {
    if (!visible) {
      setPin('');
      setNewPin('');
      setNewPin2('');
    }
  }, [visible]);

  // ---------- ค่าที่คำนวณ ----------
  const selected: GiftItem | null = useMemo(
    () => catalog?.items.find((g) => g.code === selectedCode) ?? null,
    [catalog, selectedCode]
  );
  const maxQty = catalog?.limits.max_quantity ?? 1;
  const maxMsg = catalog?.limits.max_message_length ?? 140;
  const tipMin = catalog?.tip.min ?? 1;
  const tipMax = catalog?.tip.max_per_send ?? 0;
  const tipAmount = tipText === '' ? 0 : roundMoney(Number(tipText) || 0);

  const selectedCosmetic: CosmeticCatalogItem | null = useMemo(
    () => catalog?.cosmetics.find((c) => c.code === selectedCosmeticCode) ?? null,
    [catalog, selectedCosmeticCode]
  );

  const total =
    tab === 'sticker'
      ? roundMoney((selected?.price_thb ?? 0) * quantity)
      : tab === 'cosmetic'
        ? roundMoney(selectedCosmetic?.price_thb ?? 0)
        : tipAmount;
  // ของแต่ง: ผู้รับได้ cosmetic_recipient_percent ที่เหลือเป็นค่าระบบ (ค่าเริ่มต้น 0% = ผู้รับได้ "เกียรติ" ไม่ใช่เงิน)
  // ไลฟ์คิดค่าธรรมเนียมแบบสติ๊กเกอร์เสมอ (ตรงกับ GiftService)
  const feePercent =
    tab === 'cosmetic'
      ? Math.max(0, 100 - (catalog?.fee.cosmetic_recipient_percent ?? 0))
      : tab === 'sticker' || contextType === 'live_session'
        ? catalog?.fee.sticker_percent ?? 0
        : catalog?.fee.tip_percent ?? 0;
  const recipientGets = roundMoney(total * (1 - feePercent / 100));
  const pinNeeded = giftPinNeeded(pinStatus, total);
  const pinReady = !pinNeeded || (!!pinStatus?.has_pin && pin.length === 6);

  const tipError =
    tab !== 'tip' || tipText === ''
      ? null
      : tipAmount < tipMin
        ? `ทิปขั้นต่ำ ${formatBaht(tipMin)}`
        : tipMax > 0 && tipAmount > tipMax
          ? `ทิปได้ไม่เกิน ${formatBaht(tipMax)} ต่อครั้ง`
          : null;
  const insufficient = balance !== null && total > 0 && total > balance;
  const canContinue =
    !!catalog?.enabled &&
    !sending &&
    (tab === 'sticker'
      ? !!selected && quantity >= 1 && quantity <= maxQty
      : tab === 'cosmetic'
        ? !!selectedCosmetic
        : tipText !== '' && !tipError && tipAmount > 0) &&
    !insufficient;

  const who = recipientName || recipientRoleLabel(recipientRole);
  const summary =
    tab === 'sticker' && selected
      ? `${selected.emoji} ${selected.name_th}${quantity > 1 ? ` x${quantity}` : ''}`
      : tab === 'cosmetic' && selectedCosmetic
        ? `${selectedCosmetic.emoji} ${selectedCosmetic.name_th} (${cosmeticDurationText(selectedCosmetic.duration_days)})`
        : `💰 ทิป ${formatBaht(tipAmount, { decimals: 'auto' })}`;

  // เปลี่ยนสิ่งที่จะส่ง = รอบใหม่ (key ใหม่) + ลบข้อความแจ้งเตือนเดิม
  const resetAttempt = () => {
    attemptKeyRef.current = null;
    if (note) setNote(null);
  };

  // ---------- 🔐 ตั้ง PIN ครั้งแรก (API เดียวกับหน้าถอนเงิน) ----------
  const onSetPin = async () => {
    if (pinSaving) return;
    if (newPin.length !== 6) {
      setPinNote({ text: 'PIN ต้องเป็นตัวเลข 6 หลัก' });
      return;
    }
    if (newPin !== newPin2) {
      setPinNote({ text: 'PIN ทั้งสองช่องไม่ตรงกัน' });
      return;
    }
    const seq = openSeqRef.current;
    setPinSaving(true);
    setPinNote(null);
    const res = await setWalletPin({ pin: newPin, pin_confirmation: newPin2 });
    if (!mountedRef.current || seq !== openSeqRef.current) return;
    setPinSaving(false);
    if (res.success || res.code === 'CURRENT_PIN_REQUIRED') {
      // CURRENT_PIN_REQUIRED = มี PIN อยู่แล้ว (ตั้งจากเครื่องอื่น) → ใช้ PIN เดิมยืนยันได้เลย
      setPinStatus((p) => (p ? { ...p, has_pin: true } : p));
      setNewPin('');
      setNewPin2('');
      const waitNote = res.success ? res.data.wait_note : undefined;
      setPinNote({
        text: waitNote ?? (res.success ? 'ตั้ง PIN แล้ว ใส่ PIN เพื่อยืนยันการส่งได้เลย' : 'บัญชีนี้มี PIN อยู่แล้ว ใส่ PIN เดิมเพื่อยืนยันได้เลย'),
        ok: !waitNote,
      });
      resultHaptic('success');
      return;
    }
    resultHaptic('error');
    setPinNote({ text: res.message });
  };

  const close = () => {
    if (sendingRef.current) return;
    onClose();
  };

  const goTopup = () => {
    if (sendingRef.current) return;
    onClose();
    router.push('/wallet-topup' as never);
  };

  // ---------- ส่ง ----------
  const onConfirm = async () => {
    if (sendingRef.current || !catalog) return;
    if (tab === 'sticker' && !selected) return;
    if (tab === 'cosmetic' && !selectedCosmetic) return;
    // 🔐 ต้องใส่ PIN แต่ยังไม่ครบ → ไม่ยิง (server ตรวจซ้ำอีกชั้นเสมอ)
    if (pinNeeded && !pinReady) {
      setNote({ text: pinStatus?.has_pin ? 'ใส่ PIN 6 หลักเพื่อยืนยันการส่งนะ' : 'ตั้ง PIN กระเป๋าเงินก่อนนะ' });
      return;
    }
    if (!attemptKeyRef.current) attemptKeyRef.current = newGiftIdempotencyKey();
    const key = attemptKeyRef.current;
    const seq = openSeqRef.current;
    const pinToSend = pinNeeded ? pin : undefined;

    sendingRef.current = true;
    setSending(true);
    setNote(null);
    setPinNote(null);
    const res = await sendGift({
      recipient_role: recipientRole,
      recipient_user_id: recipientUserId,
      context_type: contextType,
      context_id: contextId,
      idempotency_key: key,
      message: message.trim() || undefined,
      pin: pinToSend,
      ...(tab === 'sticker' && selected
        ? { gift_code: selected.code, quantity }
        : tab === 'cosmetic' && selectedCosmetic
          ? { gift_code: selectedCosmetic.code, quantity: 1 }
          : { tip_amount: tipAmount }),
    });
    sendingRef.current = false;
    if (!mountedRef.current || seq !== openSeqRef.current) return;
    setSending(false);
    // PIN ใช้ครั้งเดียวต่อการกด — ไม่ค้างในหน่วยความจำ
    setPin('');

    if (res.success) {
      attemptKeyRef.current = null;
      resultHaptic('success');
      if (res.data.wallet_balance !== null) setBalance(res.data.wallet_balance);
      setSent(res.data.gift);
      setStep('done');
      if (playOverlay) {
        const g = res.data.gift;
        const isTip = g.kind === 'tip' || !g.gift;
        overlayRef.current?.play({
          emoji: isTip ? '💰' : g.gift!.emoji,
          animation: isTip ? 'tip' : g.gift!.animation,
          tier: isTip ? (g.amount_total >= 500 ? 'large' : g.amount_total >= 100 ? 'medium' : 'small') : g.gift!.tier,
          quantity: g.quantity,
          title: g.cosmetic_kind ? `มอบให้ ${who} แล้ว` : `ส่งให้ ${who} แล้ว`,
          subtitle: isTip ? `ทิป ${formatBaht(g.amount_total)}` : g.cosmetic_kind ? g.gift!.name_th : `${g.gift!.name_th} x${g.quantity}`,
        });
      }
      onSent?.(res.data.gift);
      return;
    }

    resultHaptic('error');
    // ไม่แน่ใจว่าถึง server ไหม → เก็บ key เดิมไว้ลองใหม่ · ถูกปฏิเสธชัดเจน → รอบหน้าใช้ key ใหม่
    if (!isRetryableFailure(res.status, res.code)) attemptKeyRef.current = null;
    if (res.code === 'INVALID_PIN') {
      // อยู่หน้ายืนยัน ใส่ใหม่ได้ (บอกจำนวนครั้งที่เหลือก่อนล็อก)
      const left = Number(res.data?.attempts_remaining);
      setNote({ text: Number.isFinite(left) ? `${res.message} (ลองได้อีก ${left} ครั้งก่อนกระเป๋าถูกล็อก)` : res.message });
    } else if (res.code === 'PIN_NOT_SET') {
      setPinStatus((p) => (p ? { ...p, has_pin: false, required: true } : p));
      setNote({ text: res.message });
    } else if (res.code === 'PIN_REQUIRED') {
      // ค่าตั้งที่ server เปลี่ยนระหว่างเปิดแผ่น → ถาม PIN
      setPinStatus((p) => (p ? { ...p, required: true, min_amount: 0 } : p));
      setNote({ text: res.message });
    } else if (res.code === 'WALLET_LOCKED') {
      setPinStatus((p) => (p ? { ...p, wallet_locked: true } : p));
      setNote({ text: res.message });
    } else if (res.code === 'INSUFFICIENT_BALANCE') {
      setNote({ text: res.message, insufficient: true });
      setStep('pick');
    } else if (
      res.code === 'GIFTS_DISABLED' ||
      res.code === 'NOT_ELIGIBLE' ||
      res.code === 'WALLET_INACTIVE' ||
      res.code === 'SELF_PURCHASE'
    ) {
      setNote({ text: res.message });
      setStep('pick');
    } else {
      // เน็ตหลุด / ถี่เกิน / เกินเพดาน → อยู่หน้ายืนยัน กดลองใหม่ได้
      setNote({ text: res.message });
    }
  };

  // ---------- หน้าจอย่อย ----------
  const renderPicker = () => {
    if (!catalog) return null;
    return (
      <>
        {/* แท็บ สติ๊กเกอร์ / ทิป */}
        <View style={[styles.tabs, { backgroundColor: colors.inset, borderColor: colors.border }]}>
          {(!digitalGifts
            ? (['tip'] as GiftSheetTab[])
            : catalog.cosmetics.length > 0
              ? (['sticker', 'cosmetic', 'tip'] as GiftSheetTab[])
              : (['sticker', 'tip'] as GiftSheetTab[])).map((t) => {
            const active = tab === t;
            const disabled = t === 'sticker' && catalog.items.length === 0;
            return (
              <Pressable
                key={t}
                disabled={disabled || sending}
                onPress={() => {
                  selectionHaptic();
                  setTab(t);
                  resetAttempt();
                }}
                style={[styles.tab, active && { backgroundColor: colors.card, borderColor: colors.gold }, disabled && styles.dim]}
                accessibilityRole="tab"
                accessibilityState={{ selected: active, disabled }}
              >
                <Icon
                  name={t === 'sticker' ? 'gift' : t === 'cosmetic' ? 'medal' : 'coins'}
                  size={16}
                  color={active ? colors.goldDeep : colors.textMuted}
                  weight={active ? 'fill' : 'regular'}
                />
                <Text style={[typography.bodyStrong, { color: active ? colors.textStrong : colors.textMuted }]}>
                  {t === 'sticker' ? 'สติ๊กเกอร์' : t === 'cosmetic' ? 'ของแต่ง' : 'ทิป'}
                </Text>
              </Pressable>
            );
          })}
        </View>

        {tab === 'cosmetic' ? (
          <View style={styles.cosmeticBox}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              มอบเป็นเกียรติให้ {who} — แสดงข้างชื่อ/รูปของเขาพร้อม "ได้รับจากคุณ" · ซื้อให้ตัวเองไม่ได้
            </Text>
            {COSMETIC_GROUPS.map((group) => {
              const list = catalog.cosmetics.filter((c) => c.kind === group.kind);
              if (list.length === 0) return null;
              return (
                <View key={group.kind} style={styles.cosmeticGroup}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{group.label}</Text>
                  <View style={styles.cosmeticGrid}>
                    {list.map((c) => {
                      const active = c.code === selectedCosmeticCode;
                      const ref = previewRef(c);
                      return (
                        <Pressable
                          key={c.code}
                          disabled={sending}
                          onPress={() => {
                            selectionHaptic();
                            setSelectedCosmeticCode(c.code);
                            resetAttempt();
                          }}
                          style={[
                            styles.cosmeticCell,
                            { backgroundColor: active ? colors.goldSoft : colors.inset, borderColor: active ? colors.gold : colors.border },
                          ]}
                          accessibilityRole="button"
                          accessibilityState={{ selected: active }}
                          accessibilityLabel={`${group.label} ${c.name_th} ราคา ${formatBaht(c.price_thb)} ${cosmeticDurationText(c.duration_days)}`}
                        >
                          {/* ตัวอย่างหน้าตา */}
                          <View style={styles.cosmeticPreview}>
                            {c.kind === 'name_color' ? (
                              <DecoratedName
                                name={recipientName || 'ชื่อผู้รับ'}
                                cosmetics={{ name_color: ref, badges: [], frame: null }}
                                style={[typography.bodyStrong, { color: colors.textStrong }]}
                              />
                            ) : c.kind === 'badge' ? (
                              <CosmeticBadge badge={ref} size={30} />
                            ) : (
                              <FramedAvatar cosmetics={{ name_color: null, badges: [], frame: ref }} size={34}>
                                <View style={[styles.framePlaceholder, { backgroundColor: colors.card }]}>
                                  <Icon name="user" size={18} color={colors.textMuted} />
                                </View>
                              </FramedAvatar>
                            )}
                          </View>
                          <Text numberOfLines={1} style={[typography.caption, { color: colors.textStrong }]}>
                            {c.name_th}
                          </Text>
                          <Text numberOfLines={1} style={[typography.micro, { color: colors.goldDeep }]}>
                            {formatBaht(c.price_thb)} · {cosmeticDurationText(c.duration_days)}
                          </Text>
                        </Pressable>
                      );
                    })}
                  </View>
                </View>
              );
            })}
          </View>
        ) : tab === 'sticker' ? (
          <>
            <View style={styles.grid}>
              {catalog.items.map((g) => {
                const active = g.code === selectedCode;
                return (
                  <Pressable
                    key={g.code}
                    disabled={sending}
                    onPress={() => {
                      selectionHaptic();
                      setSelectedCode(g.code);
                      resetAttempt();
                    }}
                    style={[
                      styles.cell,
                      {
                        backgroundColor: active ? colors.goldSoft : colors.inset,
                        borderColor: active ? colors.gold : colors.border,
                      },
                    ]}
                    accessibilityRole="button"
                    accessibilityState={{ selected: active }}
                    accessibilityLabel={`${g.name_th} ราคา ${formatBaht(g.price_thb)}`}
                  >
                    <Text allowFontScaling={false} style={styles.cellEmoji}>
                      {g.emoji}
                    </Text>
                    <Text numberOfLines={1} style={[typography.caption, { color: colors.textStrong }]}>
                      {g.name_th}
                    </Text>
                    <Text style={[typography.micro, { color: colors.goldDeep }]}>{formatBaht(g.price_thb)}</Text>
                  </Pressable>
                );
              })}
            </View>

            {/* จำนวน */}
            <View style={styles.qtyRow}>
              <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>จำนวน</Text>
              <Pressable
                disabled={sending || quantity <= 1}
                onPress={() => {
                  selectionHaptic();
                  setQuantity((q) => Math.max(1, q - 1));
                  resetAttempt();
                }}
                style={[styles.qtyBtn, { backgroundColor: colors.inset, borderColor: colors.border }, quantity <= 1 && styles.dim]}
                accessibilityRole="button"
                accessibilityLabel="ลดจำนวน"
              >
                <Icon name="minus" size={18} color={colors.textStrong} />
              </Pressable>
              <Text style={[typography.h2, styles.qtyValue, { color: colors.textStrong }]} accessibilityLabel={`จำนวน ${quantity}`}>
                {quantity}
              </Text>
              <Pressable
                disabled={sending || quantity >= maxQty}
                onPress={() => {
                  selectionHaptic();
                  setQuantity((q) => Math.min(maxQty, q + 1));
                  resetAttempt();
                }}
                style={[styles.qtyBtn, { backgroundColor: colors.inset, borderColor: colors.border }, quantity >= maxQty && styles.dim]}
                accessibilityRole="button"
                accessibilityLabel="เพิ่มจำนวน"
              >
                <Icon name="plus" size={18} color={colors.textStrong} />
              </Pressable>
            </View>
          </>
        ) : (
          <View style={styles.tipBox}>
            <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>
              จำนวนเงินทิป (ขั้นต่ำ {formatBaht(tipMin)}
              {tipMax > 0 ? ` · สูงสุด ${formatBaht(tipMax)}` : ''})
            </Text>
            <View style={[styles.tipInputWrap, { backgroundColor: colors.inset, borderColor: tipError ? colors.danger : colors.border }]}>
              <Text style={[typography.h2, { color: colors.textMuted }]}>฿</Text>
              <TextInput
                value={tipText}
                onChangeText={(v) => {
                  setTipText(sanitizeMoneyInput(v));
                  resetAttempt();
                }}
                editable={!sending}
                keyboardType="decimal-pad"
                placeholder={String(tipMin)}
                placeholderTextColor={colors.textFaint}
                style={[typography.h2, styles.tipInput, { color: colors.textStrong }]}
                accessibilityLabel="จำนวนเงินทิป"
              />
            </View>
            {!!tipError && <Text style={[typography.caption, styles.gapXs, { color: colors.danger }]}>{tipError}</Text>}
            <View style={styles.quickRow}>
              {[20, 50, 100, 200]
                .filter((v) => v >= tipMin && (tipMax <= 0 || v <= tipMax))
                .map((v) => (
                  <Pressable
                    key={v}
                    disabled={sending}
                    onPress={() => {
                      selectionHaptic();
                      setTipText(String(v));
                      resetAttempt();
                    }}
                    style={[styles.quick, { backgroundColor: colors.inset, borderColor: tipAmount === v ? colors.gold : colors.border }]}
                    accessibilityRole="button"
                    accessibilityLabel={`ทิป ${v} บาท`}
                  >
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{formatBaht(v)}</Text>
                  </Pressable>
                ))}
            </View>
          </View>
        )}

        {/* ข้อความถึงผู้รับ */}
        {maxMsg > 0 && (
          <View style={styles.msgBox}>
            <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>ข้อความถึง {who} (ไม่ใส่ก็ได้)</Text>
            <TextInput
              value={message}
              onChangeText={(v) => {
                setMessage(v.slice(0, maxMsg));
                resetAttempt();
              }}
              editable={!sending}
              maxLength={maxMsg}
              placeholder="ขอบคุณมากนะ 🙏"
              placeholderTextColor={colors.textFaint}
              style={[typography.body, styles.msgInput, { backgroundColor: colors.inset, borderColor: colors.border, color: colors.textStrong }]}
              accessibilityLabel="ข้อความถึงผู้รับ"
            />
            <Text style={[typography.micro, styles.counter, { color: colors.textFaint }]}>
              {message.length}/{maxMsg}
            </Text>
          </View>
        )}
      </>
    );
  };

  /** 🔐 ช่อง PIN (มี PIN แล้ว) หรือฟอร์มตั้ง PIN (ยังไม่มี) */
  const renderPin = () => {
    if (!pinNeeded || !pinStatus) return null;
    if (pinStatus.wallet_locked) {
      return (
        <View style={[styles.note, { backgroundColor: colors.dangerSoft }]}>
          <Icon name="lock" size={16} color={colors.danger} weight="fill" />
          <Text style={[typography.caption, styles.flex, { color: colors.text }]}>
            กระเป๋าเงินถูกล็อกชั่วคราว (ใส่ PIN ผิดหลายครั้ง) ลองใหม่อีกครั้งภายหลังนะ
          </Text>
        </View>
      );
    }
    return (
      <View style={[styles.pinBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
        {pinStatus.has_pin ? (
          <>
            <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ใส่ PIN กระเป๋าเงินเพื่อยืนยัน</Text>
            <TextInput
              value={pin}
              onChangeText={(v) => {
                setPin(onlyDigits(v));
                if (note) setNote(null);
              }}
              editable={!sending}
              keyboardType="number-pad"
              secureTextEntry
              maxLength={6}
              placeholder="••••••"
              placeholderTextColor={colors.textFaint}
              textContentType="oneTimeCode"
              autoComplete="off"
              style={[typography.h2, styles.pinInput, { backgroundColor: colors.card, borderColor: colors.border, color: colors.textStrong }]}
              accessibilityLabel="PIN กระเป๋าเงิน 6 หลัก"
            />
            <Text style={[typography.micro, { color: colors.textFaint }]}>ใส่ผิด 5 ครั้ง กระเป๋าเงินจะถูกล็อก 30 นาที</Text>
          </>
        ) : (
          <>
            <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ตั้ง PIN กระเป๋าเงินก่อน</Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              ใช้ยืนยันทุกครั้งที่ส่งของขวัญ ถอนเงิน และแก้บัญชีรับเงิน (กันกดพลาด/คนอื่นหยิบเครื่องไปใช้)
            </Text>
            <View style={styles.pinRow}>
              <TextInput
                value={newPin}
                onChangeText={(v) => setNewPin(onlyDigits(v))}
                editable={!pinSaving}
                keyboardType="number-pad"
                secureTextEntry
                maxLength={6}
                placeholder="PIN ใหม่"
                placeholderTextColor={colors.textFaint}
                style={[typography.body, styles.pinInput, styles.flex, { backgroundColor: colors.card, borderColor: colors.border, color: colors.textStrong }]}
                accessibilityLabel="PIN ใหม่ 6 หลัก"
              />
              <TextInput
                value={newPin2}
                onChangeText={(v) => setNewPin2(onlyDigits(v))}
                editable={!pinSaving}
                keyboardType="number-pad"
                secureTextEntry
                maxLength={6}
                placeholder="ยืนยัน PIN"
                placeholderTextColor={colors.textFaint}
                style={[typography.body, styles.pinInput, styles.flex, { backgroundColor: colors.card, borderColor: colors.border, color: colors.textStrong }]}
                accessibilityLabel="ยืนยัน PIN อีกครั้ง"
              />
            </View>
            <Button3D
              title="บันทึก PIN"
              icon="lock-key"
              size="sm"
              variant="secondary"
              loading={pinSaving}
              loadingText="กำลังบันทึก…"
              disabled={pinSaving || newPin.length !== 6 || newPin2.length !== 6}
              onPress={onSetPin}
            />
          </>
        )}
        {!!pinNote && (
          <Text style={[typography.caption, { color: pinNote.ok ? colors.success : colors.danger }]} accessibilityLiveRegion="polite">
            {pinNote.text}
          </Text>
        )}
      </View>
    );
  };

  const renderConfirm = () => (
    <>
      <View style={[styles.confirmBox, { backgroundColor: colors.inset, borderColor: colors.gold }]}>
        <Text allowFontScaling={false} style={styles.confirmEmoji}>
          {tab === 'sticker' && selected ? selected.emoji : tab === 'cosmetic' && selectedCosmetic ? selectedCosmetic.emoji : '💰'}
        </Text>
        <Text style={[typography.h3, styles.centerText, { color: colors.textStrong }]}>
          {tab === 'cosmetic' ? 'ยืนยันมอบ' : 'ยืนยันส่ง'} {summary} ให้ {who}
        </Text>
        <Text style={[typography.money, { color: colors.goldDeep }]}>รวม {formatBaht(total, { decimals: 'auto' })}</Text>
        {tab === 'cosmetic' && feePercent >= 100 ? (
          <Text style={[typography.caption, styles.centerText, { color: colors.textMuted }]}>
            ของแต่งเป็นเกียรติ — {who} ได้ของไปสวม ไม่ได้รับเป็นเงิน
          </Text>
        ) : (
          feePercent > 0 && (
            <Text style={[typography.caption, styles.centerText, { color: colors.textMuted }]}>
              {who} ได้รับประมาณ {formatBaht(recipientGets)} (ค่าธรรมเนียมระบบ {feePercent}%)
            </Text>
          )
        )}
        {!!message.trim() && (
          <Text numberOfLines={3} style={[typography.bodySm, styles.centerText, { color: colors.text }]}>
            “{message.trim()}”
          </Text>
        )}
        <Text style={[typography.micro, styles.centerText, { color: colors.textFaint }]}>ตัดเงินจากกระเป๋าเงิน ส่งแล้วยกเลิกไม่ได้</Text>
      </View>
      {renderPin()}
    </>
  );

  const renderDone = () => (
    <View style={[styles.confirmBox, { backgroundColor: colors.successSoft, borderColor: colors.success }]}>
      <Text allowFontScaling={false} style={styles.confirmEmoji}>
        {sent && sent.kind === 'gift' && sent.gift ? sent.gift.emoji : '💰'}
      </Text>
      <Text style={[typography.h3, styles.centerText, { color: colors.textStrong }]}>
        {sent?.cosmetic_kind ? `มอบให้ ${who} แล้ว จะแสดงข้างชื่อของเขาพร้อม "ได้รับจากคุณ"` : `ส่งให้ ${who} แล้ว ขอบคุณที่ใจดีนะ`}
      </Text>
      {!!sent && (
        <Text style={[typography.bodySm, { color: colors.textMuted }]}>
          {sent.kind === 'gift' && sent.gift
            ? sent.cosmetic_kind
              ? `${sent.gift.name_th} · `
              : `${sent.gift.name_th} x${sent.quantity} · `
            : 'ทิป · '}
          {formatBaht(sent.amount_total)}
        </Text>
      )}
    </View>
  );

  // ---------- ปุ่มล่าง ----------
  const renderButtons = () => {
    if (!catalog) {
      return <Button3D title="ปิด" variant="ghost" size="md" fullWidth onPress={close} />;
    }
    if (step === 'done') {
      return (
        <>
          <Button3D
            title="ส่งอีก"
            icon="gift"
            variant="secondary"
            size="md"
            fullWidth
            onPress={() => {
              setStep('pick');
              setSent(null);
              setNote(null);
              attemptKeyRef.current = null;
            }}
          />
          <Button3D title="ปิด" variant="ghost" size="md" fullWidth onPress={close} />
        </>
      );
    }
    if (step === 'confirm') {
      return (
        <>
          <Button3D
            title={`ยืนยันส่ง ${formatBaht(total, { decimals: 'auto' })}`}
            icon="paper-plane-tilt"
            size="lg"
            fullWidth
            loading={sending}
            loadingText="กำลังส่ง…"
            disabled={sending || !pinReady || !!(pinNeeded && pinStatus?.wallet_locked)}
            onPress={onConfirm}
          />
          <Button3D
            title="แก้ไข"
            variant="ghost"
            size="md"
            fullWidth
            disabled={sending}
            onPress={() => {
              setStep('pick');
              setNote(null);
              setPin('');
              setPinNote(null);
            }}
          />
        </>
      );
    }
    return (
      <>
        {insufficient || note?.insufficient ? (
          <Button3D title="เติมเงินเข้ากระเป๋า" icon="wallet" size="lg" fullWidth onPress={goTopup} />
        ) : (
          <Button3D
            title={total > 0 ? `ถัดไป · รวม ${formatBaht(total, { decimals: 'auto' })}` : 'ถัดไป'}
            icon="arrow-right"
            size="lg"
            fullWidth
            disabled={!canContinue}
            onPress={() => {
              setNote(null);
              setStep('confirm');
            }}
          />
        )}
        <Button3D title="ปิด" variant="ghost" size="md" fullWidth disabled={sending} onPress={close} />
      </>
    );
  };

  return (
    <Modal visible={visible} transparent animationType="slide" statusBarTranslucent onRequestClose={close}>
      <KeyboardAvoidingView style={styles.root} behavior="padding">
        <Pressable
          style={[StyleSheet.absoluteFill, { backgroundColor: colors.overlay }]}
          onPress={close}
          accessibilityRole="button"
          accessibilityLabel="ปิด"
        />
        <View
          accessibilityViewIsModal
          style={[
            styles.sheet,
            {
              backgroundColor: colors.card,
              borderColor: isDark ? colors.border : 'transparent',
              paddingBottom: Math.max(insets.bottom, spacing.lg) + spacing.sm,
              boxShadow: `0px -18px 40px -20px ${withAlpha(colors.shadowDark, isDark ? 0.95 : 0.5)}`,
            },
          ]}
        >
          <View style={[styles.handle, { backgroundColor: colors.border }]} />

          {/* หัวแผ่น + ยอดกระเป๋า */}
          <View style={styles.header}>
            <View style={[styles.headIcon, { backgroundColor: colors.goldSoft }]}>
              <Icon name="gift" size={22} color={colors.goldDeep} weight="fill" />
            </View>
            <View style={styles.flex}>
              <Text accessibilityRole="header" numberOfLines={1} style={[typography.h2, { color: colors.textStrong }]}>
                ส่งของขวัญให้ {who}
              </Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                {balance !== null ? `ยอดในกระเป๋า ${formatBaht(balance, { decimals: 2 })}` : 'ตัดเงินจากกระเป๋าเงิน'}
              </Text>
            </View>
          </View>

          <ScrollView bounces={false} keyboardShouldPersistTaps="handled" contentContainerStyle={styles.scroll}>
            {loading && !catalog ? (
              <ActivityIndicator color={colors.gold} style={styles.loader} />
            ) : loadError && !catalog ? (
              <View style={styles.errorBox}>
                <Text style={[typography.body, styles.centerText, { color: colors.textMuted }]}>{loadError}</Text>
                <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={loadCatalog} />
              </View>
            ) : catalog && !catalog.enabled ? (
              <View style={styles.errorBox}>
                <Icon name="gift" size={32} color={colors.textFaint} />
                <Text style={[typography.body, styles.centerText, { color: colors.textMuted }]}>
                  ระบบส่งของขวัญปิดอยู่ชั่วคราว ลองใหม่ภายหลังนะ
                </Text>
              </View>
            ) : step === 'confirm' ? (
              renderConfirm()
            ) : step === 'done' ? (
              renderDone()
            ) : (
              renderPicker()
            )}

            {/* เงินไม่พอ / ข้อผิดพลาดจาก server */}
            {catalog?.enabled && step === 'pick' && insufficient && !note && (
              <View style={[styles.note, { backgroundColor: colors.warningSoft }]}>
                <Icon name="warning-circle" size={16} color={colors.warning} weight="fill" />
                <Text style={[typography.caption, styles.flex, { color: colors.text }]}>
                  ยอดในกระเป๋าไม่พอสำหรับ {formatBaht(total, { decimals: 'auto' })} เติมเงินก่อนนะ
                </Text>
              </View>
            )}
            {!!note && (
              <View style={[styles.note, { backgroundColor: colors.dangerSoft }]} accessibilityLiveRegion="polite">
                <Icon name="warning-circle" size={16} color={colors.danger} weight="fill" />
                <Text style={[typography.caption, styles.flex, { color: colors.text }]}>{note.text}</Text>
              </View>
            )}
          </ScrollView>

          <View style={styles.buttons}>{renderButtons()}</View>
        </View>

        {/* แอนิเมชันฉลอง — อยู่ใน Modal จึงเต็มจอ และไม่บังการกด */}
        <GiftAnimationOverlay ref={overlayRef} />
      </KeyboardAvoidingView>
    </Modal>
  );
};

const styles = StyleSheet.create({
  root: {
    flex: 1,
    justifyContent: 'flex-end',
  },
  flex: {
    flex: 1,
  },
  dim: {
    opacity: 0.45,
  },
  sheet: {
    borderTopLeftRadius: radii.xxl,
    borderTopRightRadius: radii.xxl,
    borderWidth: 1,
    borderBottomWidth: 0,
    paddingHorizontal: spacing.xl,
    paddingTop: spacing.sm,
    maxHeight: '92%',
  },
  handle: {
    alignSelf: 'center',
    width: 44,
    height: 5,
    borderRadius: 3,
    marginBottom: spacing.md,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginBottom: spacing.md,
  },
  headIcon: {
    width: 44,
    height: 44,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  scroll: {
    paddingBottom: spacing.md,
  },
  loader: {
    marginVertical: spacing.xxxl,
  },
  errorBox: {
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.xxl,
  },
  centerText: {
    textAlign: 'center',
  },
  tabs: {
    flexDirection: 'row',
    borderRadius: radii.lg,
    borderWidth: 1,
    padding: 3,
    gap: 3,
  },
  tab: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    minHeight: 42,
    borderRadius: radii.md,
    borderWidth: 1,
    borderColor: 'transparent',
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  cell: {
    width: '23%',
    flexGrow: 1,
    minHeight: 96,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 2,
    paddingVertical: spacing.sm,
    paddingHorizontal: 4,
    borderRadius: radii.md,
    borderWidth: 1.5,
  },
  cellEmoji: {
    fontSize: 32,
    lineHeight: 40,
  },
  qtyRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.lg,
  },
  qtyBtn: {
    width: 44,
    height: 44,
    borderRadius: 22,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  qtyValue: {
    minWidth: 32,
    textAlign: 'center',
  },
  tipBox: {
    marginTop: spacing.md,
  },
  label: {
    marginBottom: spacing.xs,
    fontWeight: '600',
  },
  tipInputWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 56,
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
  },
  tipInput: {
    flex: 1,
    paddingVertical: spacing.sm,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  quickRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  quick: {
    minHeight: 40,
    paddingHorizontal: spacing.md,
    borderRadius: radii.pill,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  msgBox: {
    marginTop: spacing.lg,
  },
  msgInput: {
    minHeight: 48,
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  counter: {
    alignSelf: 'flex-end',
    marginTop: 2,
  },
  confirmBox: {
    alignItems: 'center',
    gap: spacing.xs,
    padding: spacing.lg,
    borderRadius: radii.lg,
    borderWidth: 1.5,
  },
  confirmEmoji: {
    fontSize: 56,
    lineHeight: 68,
  },
  cosmeticBox: {
    marginTop: spacing.md,
    gap: spacing.sm,
  },
  cosmeticGroup: {
    gap: spacing.xs,
  },
  cosmeticGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  cosmeticCell: {
    width: '31%',
    flexGrow: 1,
    minHeight: 104,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 2,
    paddingVertical: spacing.sm,
    paddingHorizontal: 4,
    borderRadius: radii.md,
    borderWidth: 1.5,
  },
  cosmeticPreview: {
    minHeight: 44,
    maxWidth: '100%',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 2,
  },
  framePlaceholder: {
    flex: 1,
    alignSelf: 'stretch',
    alignItems: 'center',
    justifyContent: 'center',
  },
  pinBox: {
    gap: spacing.sm,
    padding: spacing.md,
    borderRadius: radii.lg,
    borderWidth: 1,
    marginTop: spacing.md,
  },
  pinRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  pinInput: {
    minHeight: 50,
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
    textAlign: 'center',
    letterSpacing: 6,
  },
  note: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.xs,
    padding: spacing.sm,
    borderRadius: radii.sm,
    marginTop: spacing.md,
  },
  buttons: {
    gap: spacing.xs,
    paddingTop: spacing.sm,
  },
});

export default GiftSheet;
