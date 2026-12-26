/**
 * สร้าง / แก้รายละเอียดไลฟ์ — POST /seller/live · PUT /seller/live/{id} (?id= = แก้)
 *
 * ช่องเดียวกับหน้าเว็บ /seller/live/create: ชื่อ (≤150) · รายละเอียด (≤1,000) · วันเวลา (ไม่บังคับ) · วิธีส่งภาพ · เปิดคอมเมนต์
 * - วันเวลา: "ไลฟ์ตอนนี้" (ไม่ตั้งเวลา) หรือเลือกวัน + ชั่วโมง/นาที (ตอนนี้ถึง 60 วันข้างหน้า) — ส่งเป็นเวลาไทย +07:00
 * - วิธีส่งภาพ: กล้องมือถือ (WebRTC/whip) หรือ OBS/Larix (RTMPS — ส่งต่อ Facebook/YouTube ได้ มีย้อนหลัง)
 *   เตรียมช่องส่งภาพแล้ว/กำลังไลฟ์ → เปลี่ยนวิธีส่งภาพไม่ได้ · กำลังไลฟ์ → เปลี่ยนเวลาไม่ได้ (กติกา server)
 * - สร้างใหม่: เลือกสินค้าของร้าน + ราคาไลฟ์/จำนวน/จำกัดต่อคน ได้เลย (สินค้าตัวไหนไม่ผ่าน = server ไม่สร้างไลฟ์ทั้งก้อน)
 *   แก้ไข: จัดการสินค้าที่หน้าควบคุมไลฟ์ (บันทึกทีละชิ้นทันที)
 * - แก้แล้วยังไม่บันทึกแล้วจะออก → ถามก่อน · สร้างสำเร็จ → ไปหน้าควบคุมไลฟ์ (แทนหน้านี้)
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams, useNavigation } from 'expo-router';
import { usePreventRemove } from 'expo-router/react-navigation';
import { Text } from '@/components/ui/Text';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { Button3D, Card3D, Chip, EmptyState, Icon, PriceText, Screen, resultHaptic } from '@/components/ui';
import { Field, RadioMark, ThumbImage } from '@/components/shop';
import { ErrorNote, FormCard, FormSkeleton, SellerGateNotice, ToggleRow, isGateFailure } from '@/components/seller';
import {
  INGEST_MODE_OPTIONS,
  LiveProductSheet,
  ScheduleChooser,
  StoreProductPickerSheet,
  formatMoney,
  isLiveFinished,
  parseIso,
  toBangkokIso,
  type LiveProductSheetTarget,
  type LiveProductValues,
} from '@/components/merchant/live';
import { useAuthStore } from '@/stores/authStore';
import type { ApiFailure } from '@/services/api/client';
import type { SellerProductListItem } from '@/services/api/sellerProductApi';
import {
  LIVE_DESCRIPTION_MAX,
  LIVE_MAX_PRODUCTS,
  LIVE_SCHEDULE_MAX_DAYS,
  LIVE_TITLE_MAX,
  createSellerLive,
  getSellerLive,
  updateSellerLive,
  type LiveIngestMode,
  type SellerLiveInput,
  type SellerLiveSession,
} from '@/services/api/sellerLiveApi';
import { useTheme, radii, spacing, typography } from '@/theme';

/** รอแผ่นเลือกสินค้าปิดให้สุดก่อนเปิดแผ่นตั้งราคา (iOS เปิด Modal ซ้อนระหว่างอีกอันกำลังปิดไม่ได้) */
const SHEET_SWAP_MS = 380;

interface DraftProduct {
  product: LiveProductSheetTarget;
  values: LiveProductValues;
}

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready' }
  | { kind: 'gate'; failure: ApiFailure }
  | { kind: 'finished' }
  | { kind: 'error'; message: string };

/** เวลาเริ่มต้นของตัวเลือก: อีก 1 ชั่วโมง ปัดขึ้นเป็นทุก 5 นาที */
const defaultSchedule = (): Date => {
  const d = new Date(Date.now() + 60 * 60 * 1000);
  d.setSeconds(0, 0);
  d.setMinutes(Math.ceil(d.getMinutes() / 5) * 5);
  return d;
};

const scheduleError = (when: Date): string | null => {
  const now = Date.now();
  if (when.getTime() < now) return 'เวลานี้ผ่านไปแล้ว เลือกเวลาใหม่ หรือเลือก "ไลฟ์ตอนนี้"';
  if (when.getTime() > now + LIVE_SCHEDULE_MAX_DAYS * 24 * 60 * 60 * 1000) {
    return `ตั้งเวลาไลฟ์ได้ไม่เกิน ${LIVE_SCHEDULE_MAX_DAYS} วันข้างหน้า`;
  }
  return null;
};

const firstError = (errors: ApiFailure['errors'], key: string): string | undefined => {
  const list = errors?.[key];
  return Array.isArray(list) && typeof list[0] === 'string' ? list[0] : undefined;
};

export default function SellerLiveFormScreen() {
  const { id } = useLocalSearchParams<{ id?: string }>();
  const editId = /^\d+$/.test(String(id ?? '')) ? Number(id) : 0;
  const isEdit = editId > 0;
  const { colors } = useTheme();
  const navigation = useNavigation();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const [load, setLoad] = useState<LoadState>(isEdit ? { kind: 'loading' } : { kind: 'ready' });
  const [session, setSession] = useState<SellerLiveSession | null>(null);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [scheduleOn, setScheduleOn] = useState(false);
  const [scheduleAt, setScheduleAt] = useState<Date>(defaultSchedule);
  const [scheduleTouched, setScheduleTouched] = useState(false);
  const [mode, setMode] = useState<LiveIngestMode>('whip');
  const [commentsOn, setCommentsOn] = useState(true);
  const [products, setProducts] = useState<DraftProduct[]>([]);
  const [errors, setErrors] = useState<{ title?: string; description?: string; schedule?: string }>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [pickerOpen, setPickerOpen] = useState(false);
  const [editing, setEditing] = useState<{ target: LiveProductSheetTarget; initial: LiveProductValues | null } | null>(null);
  const [baseline, setBaseline] = useState<string | null>(null);
  const [exitTo, setExitTo] = useState<string | 'back' | null>(null);

  const mountedRef = useRef(true);
  const savingRef = useRef(false);
  const swapTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      if (swapTimerRef.current) clearTimeout(swapTimerRef.current);
    };
  }, []);

  const serialize = useCallback(
    () =>
      JSON.stringify({
        title,
        description,
        scheduleOn,
        scheduleAt: scheduleOn ? scheduleAt.getTime() : null,
        mode,
        commentsOn,
        products: products.map((p) => [p.product.id, p.values.live_price, p.values.quota, p.values.per_buyer_limit]),
      }),
    [title, description, scheduleOn, scheduleAt, mode, commentsOn, products]
  );

  // ---------- โหลดไลฟ์เดิม (โหมดแก้) ----------
  const loadSession = useCallback(async () => {
    if (!isEdit) return;
    setLoad({ kind: 'loading' });
    const res = await getSellerLive(editId);
    if (!mountedRef.current) return;
    if (!res.success) {
      if (isGateFailure(res)) setLoad({ kind: 'gate', failure: res });
      else setLoad({ kind: 'error', message: res.message });
      return;
    }
    const s = res.data.session;
    setSession(s);
    if (isLiveFinished(s.status)) {
      setLoad({ kind: 'finished' });
      return;
    }
    const when = parseIso(s.scheduled_at);
    setTitle(s.title);
    setDescription(s.description ?? '');
    setScheduleOn(!!when);
    if (when) setScheduleAt(when);
    setScheduleTouched(false);
    setMode(s.ingest_mode);
    setCommentsOn(s.comments_enabled);
    setLoad({ kind: 'ready' });
  }, [isEdit, editId]);

  useEffect(() => {
    if (isAuthenticated) loadSession();
  }, [isAuthenticated, loadSession]);

  // จดค่าตั้งต้นหลังเติมฟอร์มเสร็จ (ใช้เทียบว่ามีการแก้ไขไหม)
  const ready = load.kind === 'ready';
  useEffect(() => {
    if (ready && baseline === null) setBaseline(serialize());
  }, [ready, baseline, serialize]);

  const dirty = ready && baseline !== null && serialize() !== baseline;

  // ---------- ออกจากหน้าโดยยังไม่บันทึก → ถามก่อน ----------
  usePreventRemove((dirty || saving) && exitTo === null, ({ data }) => {
    Alert.alert(
      saving ? 'กำลังบันทึกอยู่' : 'ยังไม่ได้บันทึก',
      saving ? 'รอให้บันทึกเสร็จก่อนนะ' : 'มีข้อมูลที่ยังไม่บันทึก ออกจากหน้านี้แล้วข้อมูลจะหายไป',
      saving
        ? [{ text: 'ตกลง', style: 'cancel' }]
        : [
            { text: 'อยู่ต่อ', style: 'cancel' },
            { text: 'ทิ้งข้อมูล', style: 'destructive', onPress: () => navigation.dispatch(data.action) },
          ]
    );
  });

  // ไปหน้าถัดไปหลัง render ที่ปลดตัวถามแล้ว (ถ้าไปทันทีจะโดนถาม "ยังไม่ได้บันทึก" เอง)
  useEffect(() => {
    if (exitTo === null) return;
    if (exitTo === 'back') {
      if (router.canGoBack()) router.back();
      else router.replace('/merchant/live' as never);
    } else {
      router.replace(exitTo as never);
    }
  }, [exitTo]);

  // ---------- สินค้า (เฉพาะตอนสร้าง) ----------
  const onPick = (p: SellerProductListItem) => {
    setPickerOpen(false);
    const target: LiveProductSheetTarget = { id: p.id, name: p.name, image: p.main_image, price: p.price, sold_qty: 0 };
    if (swapTimerRef.current) clearTimeout(swapTimerRef.current);
    swapTimerRef.current = setTimeout(() => {
      swapTimerRef.current = null;
      if (mountedRef.current) setEditing({ target, initial: null });
    }, SHEET_SWAP_MS);
  };

  const saveDraftProduct = (values: LiveProductValues): string | null => {
    if (!editing) return null;
    const target = editing.target;
    setProducts((prev) => {
      const exists = prev.some((d) => d.product.id === target.id);
      if (exists) return prev.map((d) => (d.product.id === target.id ? { ...d, values } : d));
      if (prev.length >= LIVE_MAX_PRODUCTS) return prev;
      return [...prev, { product: target, values }];
    });
    setEditing(null);
    return null;
  };

  const removeDraftProduct = (productId: number) => {
    setProducts((prev) => prev.filter((d) => d.product.id !== productId));
  };

  // ---------- บันทึก ----------
  const modeLocked = !!session && (session.is_prepared || session.status === 'live');
  const timeLocked = !!session && session.status === 'live';

  const submit = async () => {
    if (savingRef.current) return;
    setFormError(null);

    const nextErrors: { title?: string; description?: string; schedule?: string } = {};
    const cleanTitle = title.trim();
    if (!cleanTitle) nextErrors.title = 'กรุณาตั้งชื่อไลฟ์';
    else if (cleanTitle.length > LIVE_TITLE_MAX) nextErrors.title = `ชื่อไลฟ์ต้องไม่เกิน ${LIVE_TITLE_MAX} ตัวอักษร`;
    if (description.trim().length > LIVE_DESCRIPTION_MAX) {
      nextErrors.description = `รายละเอียดต้องไม่เกิน ${LIVE_DESCRIPTION_MAX.toLocaleString('th-TH')} ตัวอักษร`;
    }
    const sendSchedule = !timeLocked && (!isEdit || scheduleTouched || (!!session && !!session.scheduled_at !== scheduleOn));
    if (sendSchedule && scheduleOn) {
      const err = scheduleError(scheduleAt);
      if (err) nextErrors.schedule = err;
    }
    setErrors(nextErrors);
    if (nextErrors.title || nextErrors.description || nextErrors.schedule) {
      resultHaptic('warning');
      return;
    }

    const scheduledIso = scheduleOn ? toBangkokIso(scheduleAt) : null;
    savingRef.current = true;
    setSaving(true);

    let res;
    if (isEdit && session) {
      const input: SellerLiveInput = {};
      if (cleanTitle !== session.title) input.title = cleanTitle;
      if ((description.trim() || null) !== (session.description ?? null)) input.description = description.trim() || null;
      if (sendSchedule) input.scheduled_at = scheduledIso;
      if (!modeLocked && mode !== session.ingest_mode) input.ingest_mode = mode;
      if (commentsOn !== session.comments_enabled) input.comments_enabled = commentsOn;
      res = await updateSellerLive(editId, input);
    } else {
      res = await createSellerLive({
        title: cleanTitle,
        description: description.trim() || null,
        scheduled_at: scheduledIso,
        ingest_mode: mode,
        comments_enabled: commentsOn,
        products: products.map((d) => ({ product_id: d.product.id, ...d.values })),
      });
    }

    savingRef.current = false;
    if (!mountedRef.current) return;
    setSaving(false);

    if (res.success) {
      resultHaptic('success');
      setExitTo(isEdit ? 'back' : `/merchant/live/${res.data.id}`);
      return;
    }

    resultHaptic('error');
    if (isGateFailure(res)) {
      setLoad({ kind: 'gate', failure: res });
      return;
    }
    const fieldErrors = {
      title: firstError(res.errors, 'title'),
      description: firstError(res.errors, 'description'),
      schedule: firstError(res.errors, 'scheduled_at'),
    };
    setErrors(fieldErrors);
    // ผิดที่ช่องไหนบอกใต้ช่องนั้นแล้ว — ข้อความรวมแสดงเฉพาะเรื่องที่ไม่ใช่ช่องในฟอร์ม (เช่น สินค้า/สิทธิ์ไลฟ์)
    setFormError(fieldErrors.title || fieldErrors.description || fieldErrors.schedule ? null : res.message);
  };

  const pickedIds = useMemo(() => products.map((d) => d.product.id), [products]);

  // ---------- หน้าจอ ----------
  const screenTitle = isEdit ? 'แก้ไขรายละเอียดไลฟ์' : 'สร้างไลฟ์ใหม่';

  if (!isAuthenticated) {
    return (
      <Screen title={screenTitle} scroll={false}>
        <EmptyState icon="lock-key" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  if (load.kind === 'loading') {
    return (
      <Screen title={screenTitle}>
        <FormSkeleton sections={3} />
      </Screen>
    );
  }

  if (load.kind === 'gate') {
    return (
      <Screen title={screenTitle}>
        <SellerGateNotice failure={load.failure} />
      </Screen>
    );
  }

  if (load.kind === 'finished' || load.kind === 'error') {
    return (
      <Screen title={screenTitle} scroll={false}>
        <EmptyState
          variant={load.kind === 'error' ? 'error' : 'empty'}
          icon={load.kind === 'finished' ? 'broadcast' : undefined}
          title={load.kind === 'finished' ? 'ไลฟ์นี้จบแล้ว แก้ไขไม่ได้' : undefined}
          message={load.kind === 'error' ? load.message : 'สร้างไลฟ์ใหม่เพื่อไลฟ์อีกครั้งได้เลย'}
          actionLabel={load.kind === 'error' ? 'ลองใหม่' : 'กลับ'}
          onAction={load.kind === 'error' ? loadSession : () => router.back()}
        />
      </Screen>
    );
  }

  return (
    <Screen title={screenTitle} subtitle={isEdit ? session?.title : 'ไลฟ์สดขายของ'}>
      {/* รายละเอียด */}
      <FormCard icon="note-pencil" title="รายละเอียดไลฟ์">
        <TourTarget id="shop.live-form-app.title" filled={!!title.trim()}>
        <Field
          label="ชื่อไลฟ์"
          required
          value={title}
          onChangeText={(v) => {
            setTitle(v);
            if (errors.title) setErrors((e) => ({ ...e, title: undefined }));
          }}
          placeholder="เช่น ลดล้างสต๊อกเสื้อผ้าหน้าร้อน"
          maxLength={LIVE_TITLE_MAX}
          error={errors.title}
          hint={`${title.length}/${LIVE_TITLE_MAX}`}
        />
        </TourTarget>
        <TourTarget id="shop.live-form-app.desc">
        <Field
          label="รายละเอียด"
          value={description}
          onChangeText={(v) => {
            setDescription(v);
            if (errors.description) setErrors((e) => ({ ...e, description: undefined }));
          }}
          placeholder="บอกลูกค้าว่าไลฟ์นี้มีอะไรพิเศษ"
          multiline
          maxLength={LIVE_DESCRIPTION_MAX}
          error={errors.description}
          hint={`${description.length.toLocaleString('th-TH')}/${LIVE_DESCRIPTION_MAX.toLocaleString('th-TH')}`}
        />
        </TourTarget>
      </FormCard>

      {/* วันเวลา */}
      <TourTarget id="shop.live-form-app.time">
      <FormCard icon="calendar" title="วันเวลาที่จะไลฟ์" subtitle={'ตั้งเวลาไว้ ลูกค้าจะเห็นในหน้า "ไลฟ์ที่กำลังจะมา"'}>
        {timeLocked ? (
          <Text style={[typography.bodySm, styles.gapMd, { color: colors.textMuted }]}>กำลังไลฟ์อยู่ เปลี่ยนเวลาไม่ได้</Text>
        ) : (
          <>
            <View style={styles.chipRow}>
              <Chip
                label="ไลฟ์ตอนนี้ (ไม่ตั้งเวลา)"
                icon="broadcast"
                selected={!scheduleOn}
                onPress={() => {
                  setScheduleOn(false);
                  setErrors((e) => ({ ...e, schedule: undefined }));
                }}
              />
              <Chip
                label="ตั้งเวลาล่วงหน้า"
                icon="clock"
                selected={scheduleOn}
                onPress={() => {
                  if (!scheduleOn) {
                    setScheduleOn(true);
                    setScheduleTouched(true);
                    if (scheduleAt.getTime() < Date.now()) setScheduleAt(defaultSchedule());
                  }
                }}
              />
            </View>
            {scheduleOn ? (
              <View style={styles.gapMd}>
                <ScheduleChooser
                  value={scheduleAt}
                  onChange={(d) => {
                    setScheduleAt(d);
                    setScheduleTouched(true);
                    setErrors((e) => ({ ...e, schedule: undefined }));
                  }}
                  error={errors.schedule}
                />
              </View>
            ) : (
              <Text style={[typography.caption, styles.gapMd, { color: colors.textMuted }]}>
                ไม่ตั้งเวลา — สร้างแล้วเตรียมกล้องและกดเริ่มไลฟ์ได้ทันที
              </Text>
            )}
          </>
        )}
      </FormCard>
      </TourTarget>

      {/* วิธีส่งภาพ */}
      <FormCard icon="broadcast" title="วิธีส่งภาพ" subtitle={modeLocked ? 'เตรียมช่องส่งภาพแล้ว เปลี่ยนวิธีส่งภาพไม่ได้' : undefined}>
        <TourTarget id="shop.live-form-app.mode">
        {INGEST_MODE_OPTIONS.map((opt) => {
          const selected = mode === opt.key;
          const disabled = modeLocked && !selected;
          return (
            <Pressable
              key={opt.key}
              onPress={() => !modeLocked && setMode(opt.key)}
              disabled={modeLocked}
              accessibilityRole="radio"
              accessibilityState={{ checked: selected, disabled: modeLocked }}
              accessibilityLabel={opt.title}
              style={({ pressed }) => [
                styles.modeOption,
                {
                  borderColor: selected ? colors.gold : colors.border,
                  backgroundColor: selected ? colors.goldSoft : colors.inset,
                  opacity: disabled ? 0.45 : pressed ? 0.8 : 1,
                },
              ]}
            >
              <RadioMark selected={selected} disabled={modeLocked} />
              <View style={styles.flex}>
                <View style={styles.modeTitleRow}>
                  <Icon name={opt.icon} size={16} color={colors.textStrong} />
                  <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>{opt.title}</Text>
                </View>
                <Text style={[typography.caption, styles.gapXs, { color: colors.textMuted }]}>{opt.hint}</Text>
              </View>
            </Pressable>
          );
        })}
        </TourTarget>
        <TourTarget id="shop.live-form-app.comments">
        <ToggleRow
          icon="chat-circle-dots"
          title="เปิดให้คนดูคอมเมนต์"
          description="ปิดไว้ คนดูจะพิมพ์คอมเมนต์ไม่ได้ (เปลี่ยนได้ระหว่างไลฟ์)"
          value={commentsOn}
          onValueChange={setCommentsOn}
        />
        </TourTarget>
      </FormCard>

      {/* สินค้า (ตอนสร้าง) */}
      {!isEdit ? (
        <TourTarget id="shop.live-form-app.products">
        <FormCard
          icon="shopping-bag"
          title={`สินค้าในไลฟ์ (${products.length}/${LIVE_MAX_PRODUCTS})`}
          subtitle="ราคาไลฟ์ใช้ได้เฉพาะตอนกำลังไลฟ์ และต้องถูกกว่าราคาปกติ"
          tone="gold"
        >
          {products.length === 0 ? (
            <Text style={[typography.caption, styles.gapMd, { color: colors.textMuted }]}>
              ยังไม่ได้เลือกสินค้า — เพิ่มทีหลังที่หน้าควบคุมไลฟ์ก็ได้
            </Text>
          ) : (
            products.map((d) => (
              <View key={d.product.id} style={[styles.productRow, { borderBottomColor: colors.divider }]}>
                <ThumbImage uri={d.product.image} size={52} radius={14} />
                <View style={styles.flex}>
                  <Text numberOfLines={2} style={[typography.bodySm, styles.productName, { color: colors.textStrong }]}>
                    {d.product.name}
                  </Text>
                  {d.values.live_price !== null ? (
                    <View style={styles.priceRow}>
                      <PriceText amount={d.values.live_price} size="sm" tone="danger" />
                      <PriceText amount={d.product.price} size="xs" tone="muted" strike />
                    </View>
                  ) : (
                    <Text style={[typography.caption, { color: colors.textMuted }]}>
                      ราคาปกติ {formatMoney(d.product.price)} (ไม่ได้ตั้งราคาไลฟ์)
                    </Text>
                  )}
                  {(d.values.quota !== null || d.values.per_buyer_limit !== null) && (
                    <Text style={[typography.micro, { color: colors.textMuted }]}>
                      {[
                        d.values.quota !== null ? `ราคาไลฟ์ ${d.values.quota} ชิ้น` : null,
                        d.values.per_buyer_limit !== null ? `จำกัด ${d.values.per_buyer_limit} ชิ้น/คน` : null,
                      ]
                        .filter(Boolean)
                        .join(' · ')}
                    </Text>
                  )}
                </View>
                <Pressable
                  onPress={() => setEditing({ target: d.product, initial: d.values })}
                  accessibilityRole="button"
                  accessibilityLabel={`แก้ราคาไลฟ์ ${d.product.name}`}
                  hitSlop={6}
                  style={styles.iconBtn}
                >
                  <Icon name="pencil-simple" size={18} color={colors.textStrong} />
                </Pressable>
                <Pressable
                  onPress={() => removeDraftProduct(d.product.id)}
                  accessibilityRole="button"
                  accessibilityLabel={`นำ ${d.product.name} ออก`}
                  hitSlop={6}
                  style={styles.iconBtn}
                >
                  <Icon name="x" size={18} color={colors.danger} />
                </Pressable>
              </View>
            ))
          )}
          {products.length < LIVE_MAX_PRODUCTS ? (
            <Button3D
              title="เพิ่มสินค้าในไลฟ์"
              icon="plus"
              variant="secondary"
              fullWidth
              onPress={() => setPickerOpen(true)}
              style={styles.gapMd}
            />
          ) : (
            <Text style={[typography.caption, styles.gapMd, { color: colors.textMuted }]}>
              ใส่สินค้าครบ {LIVE_MAX_PRODUCTS} รายการแล้ว
            </Text>
          )}
        </FormCard>
        </TourTarget>
      ) : (
        <TourTarget id="shop.live-form-app.products">
        <Card3D padding={spacing.md} radius={radii.lg} style={styles.noteCard}>
          <View style={styles.modeTitleRow}>
            <Icon name="info" size={16} color={colors.textMuted} />
            <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
              สินค้าและราคาไลฟ์ จัดการได้ที่หน้าควบคุมไลฟ์ (บันทึกทีละชิ้นทันที)
            </Text>
          </View>
        </Card3D>
        </TourTarget>
      )}

      {!!formError && <ErrorNote text={formError} style={styles.formError} />}

      <TourTarget id="shop.live-form-app.submit">
      <Button3D
        title={isEdit ? 'บันทึกการแก้ไข' : 'สร้างไลฟ์'}
        icon={isEdit ? 'check' : 'broadcast'}
        size="lg"
        fullWidth
        loading={saving}
        loadingText="กำลังบันทึก…"
        disabled={saving || (isEdit && !dirty)}
        onPress={submit}
        style={styles.submit}
      />
      </TourTarget>
      {!isEdit && (
        <Text style={[typography.caption, styles.submitNote, { color: colors.textFaint }]}>
          สร้างแล้วยังไม่ออกอากาศ — ลูกค้าจะเห็นไลฟ์เมื่อคุณกด &quot;เริ่มไลฟ์&quot; ที่หน้าควบคุม
        </Text>
      )}
      <StoreProductPickerSheet
        visible={pickerOpen}
        excludeIds={pickedIds}
        onPick={onPick}
        onClose={() => setPickerOpen(false)}
      />
      <LiveProductSheet
        visible={!!editing}
        product={editing?.target ?? null}
        initial={editing?.initial ?? null}
        submitLabel={editing && pickedIds.includes(editing.target.id) ? 'บันทึก' : 'ใส่ในไลฟ์'}
        onSubmit={saveDraftProduct}
        onClose={() => setEditing(null)}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapMd: {
    marginTop: spacing.md,
  },
  chipRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  modeOption: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
    borderWidth: 1.5,
    borderRadius: radii.lg,
    padding: spacing.md,
    marginTop: spacing.md,
  },
  modeTitleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  productRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: spacing.sm,
    borderBottomWidth: 1,
    marginTop: spacing.xs,
  },
  productName: {
    fontWeight: '600',
  },
  priceRow: {
    flexDirection: 'row',
    alignItems: 'baseline',
    gap: spacing.sm,
  },
  iconBtn: {
    width: 40,
    height: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  noteCard: {
    marginBottom: spacing.lg,
  },
  formError: {
    marginTop: 0,
    marginBottom: spacing.md,
  },
  submit: {
    marginTop: spacing.sm,
  },
  submitNote: {
    textAlign: 'center',
    marginTop: spacing.sm,
  },
});
