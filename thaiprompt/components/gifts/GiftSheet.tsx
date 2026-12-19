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
  getGiftCatalog,
  newGiftIdempotencyKey,
  recipientRoleLabel,
  roundMoney,
  sendGift,
  type GiftCatalog,
  type GiftContextType,
  type GiftItem,
  type GiftRecipientRole,
  type GiftSend,
} from '@/services/api/giftsApi';
import { useTheme, radii, spacing, typography, withAlpha } from '@/theme';
import { GiftAnimationOverlay, type GiftAnimationOverlayHandle } from './GiftAnimationOverlay';

export type GiftSheetTab = 'sticker' | 'tip';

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
  initialTab = 'sticker',
  playOverlay = true,
  onSent,
}) => {
  const { colors, isDark } = useTheme();
  const insets = useSafeAreaInsets();

  const [catalog, setCatalog] = useState<GiftCatalog | null>(null);
  const [loading, setLoading] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);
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
      setSelectedCode((prev) => (prev && res.data.items.some((g) => g.code === prev) ? prev : res.data.items[0]?.code ?? null));
      if (res.data.items.length === 0) setTab('tip');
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
    sendingRef.current = false;
    attemptKeyRef.current = null;
    loadCatalog();
  }, [visible, contextType, contextId, recipientRole, recipientUserId, initialTab, loadCatalog]);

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

  const total = tab === 'sticker' ? roundMoney((selected?.price_thb ?? 0) * quantity) : tipAmount;
  const feePercent = tab === 'sticker' ? catalog?.fee.sticker_percent ?? 0 : catalog?.fee.tip_percent ?? 0;
  const recipientGets = roundMoney(total * (1 - feePercent / 100));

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
    (tab === 'sticker' ? !!selected && quantity >= 1 && quantity <= maxQty : tipText !== '' && !tipError && tipAmount > 0) &&
    !insufficient;

  const who = recipientName || recipientRoleLabel(recipientRole);
  const summary =
    tab === 'sticker' && selected
      ? `${selected.emoji} ${selected.name_th}${quantity > 1 ? ` x${quantity}` : ''}`
      : `💰 ทิป ${formatBaht(tipAmount, { decimals: 'auto' })}`;

  // เปลี่ยนสิ่งที่จะส่ง = รอบใหม่ (key ใหม่) + ลบข้อความแจ้งเตือนเดิม
  const resetAttempt = () => {
    attemptKeyRef.current = null;
    if (note) setNote(null);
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
    if (!attemptKeyRef.current) attemptKeyRef.current = newGiftIdempotencyKey();
    const key = attemptKeyRef.current;
    const seq = openSeqRef.current;

    sendingRef.current = true;
    setSending(true);
    setNote(null);
    const res = await sendGift({
      recipient_role: recipientRole,
      recipient_user_id: recipientUserId,
      context_type: contextType,
      context_id: contextId,
      idempotency_key: key,
      message: message.trim() || undefined,
      ...(tab === 'sticker' && selected ? { gift_code: selected.code, quantity } : { tip_amount: tipAmount }),
    });
    sendingRef.current = false;
    if (!mountedRef.current || seq !== openSeqRef.current) return;
    setSending(false);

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
          title: `ส่งให้ ${who} แล้ว`,
          subtitle: isTip ? `ทิป ${formatBaht(g.amount_total)}` : `${g.gift!.name_th} x${g.quantity}`,
        });
      }
      onSent?.(res.data.gift);
      return;
    }

    resultHaptic('error');
    // ไม่แน่ใจว่าถึง server ไหม → เก็บ key เดิมไว้ลองใหม่ · ถูกปฏิเสธชัดเจน → รอบหน้าใช้ key ใหม่
    if (!isRetryableFailure(res.status, res.code)) attemptKeyRef.current = null;
    if (res.code === 'INSUFFICIENT_BALANCE') {
      setNote({ text: res.message, insufficient: true });
      setStep('pick');
    } else if (res.code === 'GIFTS_DISABLED' || res.code === 'NOT_ELIGIBLE' || res.code === 'WALLET_INACTIVE') {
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
          {(['sticker', 'tip'] as GiftSheetTab[]).map((t) => {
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
                <Icon name={t === 'sticker' ? 'gift' : 'coins'} size={16} color={active ? colors.goldDeep : colors.textMuted} weight={active ? 'fill' : 'regular'} />
                <Text style={[typography.bodyStrong, { color: active ? colors.textStrong : colors.textMuted }]}>
                  {t === 'sticker' ? 'สติ๊กเกอร์' : 'ทิป'}
                </Text>
              </Pressable>
            );
          })}
        </View>

        {tab === 'sticker' ? (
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

  const renderConfirm = () => (
    <View style={[styles.confirmBox, { backgroundColor: colors.inset, borderColor: colors.gold }]}>
      <Text allowFontScaling={false} style={styles.confirmEmoji}>
        {tab === 'sticker' && selected ? selected.emoji : '💰'}
      </Text>
      <Text style={[typography.h3, styles.centerText, { color: colors.textStrong }]}>
        ยืนยันส่ง {summary} ให้ {who}
      </Text>
      <Text style={[typography.money, { color: colors.goldDeep }]}>รวม {formatBaht(total, { decimals: 'auto' })}</Text>
      {feePercent > 0 && (
        <Text style={[typography.caption, styles.centerText, { color: colors.textMuted }]}>
          {who} ได้รับประมาณ {formatBaht(recipientGets)} (ค่าธรรมเนียมระบบ {feePercent}%)
        </Text>
      )}
      {!!message.trim() && (
        <Text numberOfLines={3} style={[typography.bodySm, styles.centerText, { color: colors.text }]}>
          “{message.trim()}”
        </Text>
      )}
      <Text style={[typography.micro, styles.centerText, { color: colors.textFaint }]}>ตัดเงินจากกระเป๋าเงิน ส่งแล้วยกเลิกไม่ได้</Text>
    </View>
  );

  const renderDone = () => (
    <View style={[styles.confirmBox, { backgroundColor: colors.successSoft, borderColor: colors.success }]}>
      <Text allowFontScaling={false} style={styles.confirmEmoji}>
        {sent && sent.kind === 'gift' && sent.gift ? sent.gift.emoji : '💰'}
      </Text>
      <Text style={[typography.h3, styles.centerText, { color: colors.textStrong }]}>ส่งให้ {who} แล้ว ขอบคุณที่ใจดีนะ</Text>
      {!!sent && (
        <Text style={[typography.bodySm, { color: colors.textMuted }]}>
          {sent.kind === 'gift' && sent.gift ? `${sent.gift.name_th} x${sent.quantity} · ` : 'ทิป · '}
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
            disabled={sending}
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
