/**
 * ฟอร์มเรียกบริการตามอาชีพ — ใช้ร่วมกันระหว่างหน้าหมวด (/services/category/{id}) และหน้าบริการที่มีราคาอ้างอิง (/services/book/{id})
 *
 * - คำถาม คำเรียกผู้ให้บริการ และรูปแบบสถานที่มาจาก server ทั้งหมด (utils/serviceTrades.ts แปลง/ตรวจ)
 * - จ่ายผ่านแอปเฉพาะค่าธรรมเนียมต่อบิล ค่างานตกลงกันหลังมีคนรับงาน จ่ายกันเองหรือผ่านแพลตฟอร์มก็ได้
 * - ปักหมุด: ตำแหน่งตอนนี้ · แตะ/ลากหมุดบนแผนที่ · เลือกจากสมุดที่อยู่
 * - กันกดซ้ำ: submittingRef + Idempotency-Key เดิมต่อข้อมูลชุดเดิม
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import * as Location from 'expo-location';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, Icon, LiveMap, Pill, SectionHeader, formatBaht, resultHaptic, type LiveMapMarker } from '@/components/ui';
import { FormField, NoticeBar, NumberStepper } from './ServiceKit';
import { ScopeLines } from './ScopeLines';
import { useTheme, spacing, radii, typography } from '@/theme';
import { useAuthStore } from '@/stores/authStore';
import { useTpixSpot } from '@/stores/tpixPriceStore';
import { IS_PLAY_BUILD } from '@/config/distribution';
import { getAddresses, type Address } from '@/services/api/shopApi';
import { getWallet } from '@/services/api';
import { newIdempotencyKey } from '@/services/api/client';
import { normalizeTpixPayment, rememberTpixPayment } from '@/services/api/tpixApi';
import { createServiceCall, getCallHours, isInsufficientBalance, type CallHours } from '@/services/api/serviceBookingApi';
import { guardKycRequired } from '@/services/ekyc/kycGate';
import { FRESH_FIX_MAX_AGE_MS, getCurrentCoords } from '@/services/location';
import { buildDayOptions, buildTimeSlots, combineDayTime } from '@/utils/serviceBooking';
import {
  buildCallBody,
  toggleKey,
  topicHints,
  validateCall,
  visibleQuestions,
  type CallDraft,
  type CallPoint,
  type TradeForm,
  type TradeQuestion,
} from '@/utils/serviceTrades';

/** จุดเริ่มของแผนที่ตอนยังไม่มีหมุด (กลางประเทศไทย) */
const MAP_START: CallPoint = { latitude: 15.12, longitude: 101.6 };
const round7 = (v: number): number => Math.round(v * 1e7) / 1e7;

interface Props {
  form: TradeForm;
  categoryId: number;
  /** บริการที่มีราคาอ้างอิง (ไม่มี = เรียกจากหมวด) */
  serviceId?: number | null;
}

export const CallForm: React.FC<Props> = ({ form, categoryId, serviceId }) => {
  const { colors } = useTheme();
  const user = useAuthStore((s) => s.user);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const { paymentsEnabled } = useTpixSpot(isAuthenticated);
  // build Google Play: ซ่อนการชำระด้วยเหรียญ TPIX (config/distribution.ts)
  const tpixAvailable = !IS_PLAY_BUILD && paymentsEnabled === true;

  const [draft, setDraft] = useState<CallDraft>(() => ({
    topics: [],
    answers: {},
    urgency: form.now ? 'now' : 'schedule',
    scheduledAt: null,
    mode: 'onsite',
    point: null,
    address: '',
    landmark: '',
    building: '',
    floor: '',
    room: '',
    toAddress: '',
    toPoint: null,
    contactName: user?.name || '',
    contactPhone: user?.phone || '',
    notes: '',
    payment: 'wallet',
  }));
  const set = useCallback((patch: Partial<CallDraft>) => setDraft((d) => ({ ...d, ...patch })), []);

  const days = useMemo(() => buildDayOptions(14), []);
  const [dayKey, setDayKey] = useState(days[0]?.key ?? '');
  const [time, setTime] = useState<string | null>(null);
  const [photos, setPhotos] = useState<string[]>([]);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [addressId, setAddressId] = useState<number | null>(null);
  const [pinTarget, setPinTarget] = useState<'from' | 'to'>('from');
  const [locating, setLocating] = useState(false);
  const [mapOpen, setMapOpen] = useState(false);
  const [moreOpen, setMoreOpen] = useState(false);
  const [wallet, setWallet] = useState<number | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  // เวลาที่เลือกไม่มีคนทำงาน → บอกก่อนกดเรียก
  const [off, setOff] = useState<CallHours | null>(null);
  // คนที่อาจได้งานนี้ + ขอบเขตงานของเขา
  const [people, setPeople] = useState<CallHours['people']>([]);

  const mountedRef = useRef(true);
  const submittingRef = useRef(false);
  const idemRef = useRef<{ sig: string; key: string } | null>(null);
  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // สมุดที่อยู่ + ยอดกระเป๋า (กลับจากหน้าเติมเงิน/ปักหมุด → โหลดใหม่)
  useFocusEffect(
    useCallback(() => {
      if (form.place !== 'roadside') {
        getAddresses().then((res) => {
          if (mountedRef.current && res.success) setAddresses((Array.isArray(res.data) ? res.data : []).filter((a) => a.has_location));
        });
      }
      getWallet().then((res) => {
        const balance = Number(res?.data?.balance);
        if (mountedRef.current && res?.success && Number.isFinite(balance)) setWallet(balance);
      });
    }, [form.place])
  );

  useEffect(() => {
    if (draft.payment === 'tpix' && !tpixAvailable) set({ payment: 'wallet' });
  }, [draft.payment, tpixAvailable, set]);

  const who = form.provider;
  const online = form.place === 'flexible' && draft.mode === 'online';
  const now = form.now && draft.urgency === 'now';
  const questions = visibleQuestions(form, draft.topics);
  const hints = topicHints(form, draft.topics);
  const day = days.find((d) => d.key === dayKey) || days[0];
  const slots = useMemo(() => (day ? buildTimeSlots(day.date, { startHour: 6, endHour: 22 }) : []), [day]);
  const walletShort = draft.payment === 'wallet' && wallet !== null && wallet < form.fee;

  // วันที่เลือกไม่มีเวลานั้นแล้ว → ล้างเวลา
  useEffect(() => {
    if (time && !slots.includes(time)) setTime(null);
  }, [slots, time]);
  useEffect(() => {
    set({ scheduledAt: day && time ? combineDayTime(day.date, time) : null });
  }, [day, time, set]);

  const topicKey = draft.topics.join(',');
  // ถามเวลาทำงานและคนรับงานทุกครั้งที่เปลี่ยนเวลา เรื่อง หรือหมุด (หน่วงกันถามรัว)
  const lat = online ? null : draft.point?.latitude ?? null;
  const lng = online ? null : draft.point?.longitude ?? null;
  useEffect(() => {
    if (!isAuthenticated || (!now && !draft.scheduledAt)) {
      setOff(null);
      setPeople([]);
      return undefined;
    }
    let alive = true;
    const t = setTimeout(async () => {
      const res = await getCallHours(categoryId, { urgency: now ? 'now' : 'schedule', at: now ? null : draft.scheduledAt, latitude: lat, longitude: lng, online, topics: topicKey ? topicKey.split(',') : [] });
      if (!alive || !mountedRef.current) return;
      setOff(res?.off_hours ? res : null);
      setPeople(res?.people ?? []);
    }, 500);
    return () => {
      alive = false;
      clearTimeout(t);
    };
  }, [isAuthenticated, categoryId, now, draft.scheduledAt, lat, lng, online, topicKey]);

  /** วันและช่องเวลาถัดไปที่มีคนทำงาน (null = ไม่มีช่องให้เลือก เช่น ดึกหลัง 22:00) */
  const nextSlot = useMemo(() => {
    const at = off?.next_at ? new Date(off.next_at) : null;
    const d = at && days.find((x) => x.date.toDateString() === at.toDateString());
    if (!at || !d) return null;
    const slot = buildTimeSlots(d.date, { startHour: 6, endHour: 22 }).find((s) => Date.parse(combineDayTime(d.date, s) ?? '') >= at.getTime());
    return slot ? { day: d.key, slot } : null;
  }, [off, days]);
  const pickNextSlot = () => {
    if (!nextSlot) return;
    set({ urgency: 'schedule' });
    setDayKey(nextSlot.day);
    setTime(nextSlot.slot);
  };

  // ---------- คำตอบ ----------
  const answer = (q: TradeQuestion, value: string | string[]) =>
    setDraft((d) => ({ ...d, answers: { ...d.answers, [q.key]: value } }));

  const pickAnswer = (q: TradeQuestion, key: string) => {
    const current = draft.answers[q.key];
    if (q.type === 'multi') answer(q, toggleKey(Array.isArray(current) ? current : [], key, true));
    else answer(q, current === key && !q.required ? '' : key);
  };

  // ---------- ตำแหน่ง ----------
  const setPoint = (target: 'from' | 'to', p: CallPoint) => set(target === 'to' ? { toPoint: p } : { point: p });

  const locate = async () => {
    setLocating(true);
    try {
      const permission = await Location.requestForegroundPermissionsAsync();
      if (!mountedRef.current) return;
      if (permission.status !== 'granted') {
        Alert.alert('ยังไม่ได้อนุญาตตำแหน่ง', 'เปิดสิทธิ์ตำแหน่งในการตั้งค่าเครื่อง หรือแตะบนแผนที่เพื่อปักหมุดเอง');
        setMapOpen(true);
        return;
      }
      const pos = await getCurrentCoords({ accuracy: 'high', timeoutMs: 15_000, maxAgeMs: FRESH_FIX_MAX_AGE_MS });
      if (!mountedRef.current) return;
      if (!pos) {
        Alert.alert('ยังจับตำแหน่งไม่ได้', 'ออกไปที่โล่งหรือเปิด GPS แล้วลองใหม่ หรือแตะบนแผนที่เพื่อปักหมุดเอง');
        setMapOpen(true);
        return;
      }
      setAddressId(null);
      set({ point: { latitude: round7(pos.latitude), longitude: round7(pos.longitude) } });
      resultHaptic('success');
      // เติมที่อยู่ให้เฉพาะตอนช่องยังว่าง
      try {
        const place = (await Location.reverseGeocodeAsync({ latitude: pos.latitude, longitude: pos.longitude }))?.[0];
        const text = place ? [place.streetNumber, place.street, place.district, place.subregion || place.city, place.region].filter(Boolean).join(' ') : '';
        if (text && mountedRef.current) setDraft((d) => (d.address.trim() ? d : { ...d, address: text }));
      } catch {
        // แปลงชื่อสถานที่ไม่ได้ พิมพ์เองได้
      }
    } catch {
      if (mountedRef.current) Alert.alert('หาตำแหน่งไม่สำเร็จ', 'ลองใหม่ หรือแตะบนแผนที่เพื่อปักหมุดเอง');
    } finally {
      if (mountedRef.current) setLocating(false);
    }
  };

  const pickAddress = (a: Address) => {
    setAddressId(a.id);
    set({
      point: { latitude: Number(a.latitude), longitude: Number(a.longitude) },
      address: a.full_address || a.address_line_1,
      ...(a.recipient_name ? { contactName: a.recipient_name } : {}),
      ...(a.phone_number ? { contactPhone: a.phone_number } : {}),
    });
  };

  const markers: LiveMapMarker[] = [];
  if (draft.point) markers.push({ id: 'from', kind: 'home', ...draft.point, label: form.place === 'roadside' ? 'รถอยู่ตรงนี้' : form.place === 'route' ? form.routeLabels[0] : 'ให้ไปที่นี่' });
  if (draft.toPoint) markers.push({ id: 'to', kind: 'pin', ...draft.toPoint, label: form.routeLabels[1] });
  // ยังไม่มีหมุด: วางหมุดชั่วคราวให้เลื่อนแผนที่แล้วแตะเอง (ยังไม่นับว่าปักแล้ว)
  if (markers.length === 0 && mapOpen) markers.push({ id: pinTarget, kind: 'pin', ...MAP_START, label: 'เลื่อนแผนที่แล้วแตะจุดของคุณ' });

  // ---------- รูป ----------
  const addPhoto = () => {
    const left = form.maxPhotos - photos.length;
    const add = (uris: string[]) => mountedRef.current && setPhotos((p) => [...p, ...uris].slice(0, form.maxPhotos));
    const camera = async () => {
      const perm = await ImagePicker.requestCameraPermissionsAsync();
      if (perm.status !== 'granted') {
        Alert.alert('ต้องการสิทธิ์กล้อง', 'อนุญาตให้แอปใช้กล้องในการตั้งค่าของเครื่องก่อนนะ');
        return;
      }
      const r = await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 });
      if (!r.canceled) add(r.assets.map((a) => a.uri));
    };
    const library = async () => {
      const r = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6, allowsMultipleSelection: true, selectionLimit: left });
      if (!r.canceled) add(r.assets.map((a) => a.uri));
    };
    Alert.alert('เพิ่มรูป', undefined, [
      { text: 'ถ่ายรูป', onPress: () => camera().catch(() => {}) },
      { text: 'เลือกจากคลังรูป', onPress: () => library().catch(() => {}) },
      { text: 'ยกเลิก', style: 'cancel' },
    ]);
  };

  // ---------- ส่ง ----------
  const promptTopUp = (message?: string) =>
    Alert.alert('ยอดเงินในกระเป๋าไม่พอ', message || `ค่าธรรมเนียม ${formatBaht(form.fee)} แต่มี ${formatBaht(wallet ?? 0, { decimals: 2 })}`, [
      { text: 'ไว้ก่อน', style: 'cancel' },
      { text: 'เติมเงิน', onPress: () => router.push('/wallet-topup' as never) },
    ]);

  const submit = async () => {
    if (submittingRef.current) return;
    const e = validateCall(form, draft);
    setErrors(e);
    const first = Object.values(e)[0];
    if (first) {
      resultHaptic('warning');
      Alert.alert('ยังไม่ครบ', first);
      return;
    }
    if (walletShort) {
      promptTopUp();
      return;
    }
    submittingRef.current = true;
    try {
      const body = buildCallBody(form, draft, { categoryId, serviceId });
      const sig = JSON.stringify([body, photos]);
      if (!idemRef.current || idemRef.current.sig !== sig) idemRef.current = { sig, key: newIdempotencyKey() };
      const res = await createServiceCall(body, form.photo ? photos : [], idemRef.current.key);
      if (!mountedRef.current) return;
      if (res.success) {
        idemRef.current = null;
        resultHaptic('success');
        const id = res.data?.id;
        const detail = (id ? `/services/bookings/${id}` : '/services/bookings') as never;
        if (draft.payment === 'tpix') {
          const tpix = normalizeTpixPayment((res.data as unknown as Record<string, unknown> | undefined)?.tpix);
          if (tpix?.reference) {
            rememberTpixPayment(tpix);
            router.replace(`/tpix-pay/${tpix.reference}?from=booking` as never);
            return;
          }
        }
        // หน้ารายละเอียดบอกสถานะการหาคนเอง ไม่ต้องมีกล่องคั่น
        router.replace(detail);
        return;
      }
      resultHaptic('error');
      if (guardKycRequired(res, 'checkout')) return;
      if (res.errors) {
        const mapped: Record<string, string> = {};
        for (const [k, v] of Object.entries(res.errors)) if (Array.isArray(v) && v[0]) mapped[k] = String(v[0]);
        setErrors(mapped);
      }
      if (draft.payment === 'wallet' && isInsufficientBalance(res)) {
        promptTopUp(res.message);
        return;
      }
      Alert.alert('ยังส่งไม่สำเร็จ', res.message);
    } finally {
      submittingRef.current = false;
    }
  };

  // =====================================================

  const err = (k: string) =>
    errors[k] ? <Text style={[typography.caption, styles.err, { color: colors.danger }]}>{errors[k]}</Text> : null;

  return (
    <View>
      {!!form.safety && <NoticeBar tone="danger" icon="warning" text={form.safety} style={styles.block} />}

      {/* ---------- เรื่องที่ต้องการ ---------- */}
      <SectionHeader title={form.topicLabel} subtitle={form.topicMulti ? 'เลือกได้หลายข้อ' : undefined} />
      <View style={[styles.grid, styles.block]}>
        {form.topics.map((t) => {
          const on = draft.topics.includes(t.key);
          return (
            <Pressable
              key={t.key}
              onPress={() => set({ topics: toggleKey(draft.topics, t.key, form.topicMulti) })}
              accessibilityRole={form.topicMulti ? 'checkbox' : 'radio'}
              accessibilityState={{ checked: on }}
              accessibilityLabel={t.label}
              style={[styles.topic, { backgroundColor: on ? colors.goldSoft : colors.card, borderColor: on ? colors.gold : colors.border }]}
            >
              <Text style={[on ? typography.bodyStrong : typography.body, styles.flex, { color: colors.textStrong }]}>{t.label}</Text>
              {on && <Icon name="check-circle" size={20} color={colors.goldDeep} weight="fill" />}
            </Pressable>
          );
        })}
      </View>
      {err('topics')}
      {hints.map((h) => (
        <NoticeBar key={h} tone="warning" icon="info" text={h} style={styles.block} />
      ))}

      {/* ---------- คำถามของอาชีพ ---------- */}
      {questions.length > 0 && draft.topics.length > 0 && (
        <>
          <SectionHeader title={`รายละเอียดให้${who}เตรียมตัว`} />
          <Card3D padding={spacing.lg} style={styles.block}>
            {questions.map((q) => {
              const value = draft.answers[q.key];
              const note = q.private ? 'เห็นหลังรับงานเท่านั้น' : undefined;
              if (q.type === 'choice' || q.type === 'multi') {
                return (
                  <View key={q.key} style={styles.question}>
                    <Text style={[typography.bodySm, { color: colors.textStrong }]}>
                      {q.label}
                      {q.required ? <Text style={{ color: colors.danger }}> *</Text> : null}
                      {note ? <Text style={[typography.caption, { color: colors.textMuted }]}>{`  ${note}`}</Text> : null}
                    </Text>
                    <View style={styles.chips}>
                      {q.options.map((o) => (
                        <Chip key={o.key} label={o.label} selected={Array.isArray(value) ? value.includes(o.key) : value === o.key} onPress={() => pickAnswer(q, o.key)} />
                      ))}
                    </View>
                    {err(`answers.${q.key}`)}
                  </View>
                );
              }
              if (q.type === 'number') {
                return (
                  <NumberStepper
                    key={q.key}
                    label={q.unit ? `${q.label} (${q.unit})` : q.label}
                    required={q.required}
                    value={typeof value === 'string' ? value : ''}
                    onChange={(t) => answer(q, t)}
                    min={q.min}
                    max={q.max}
                    note={note}
                    error={errors[`answers.${q.key}`]}
                  />
                );
              }
              return (
                <FormField
                  key={q.key}
                  label={q.label}
                  required={q.required}
                  value={typeof value === 'string' ? value : ''}
                  onChangeText={(t) => answer(q, t)}
                  placeholder={q.placeholder ?? undefined}
                  maxLength={200}
                  hint={note}
                  error={errors[`answers.${q.key}`]}
                />
              );
            })}
          </Card3D>
        </>
      )}

      {/* ---------- เวลา ---------- */}
      <SectionHeader title="ต้องการเมื่อไร" />
      {form.now && (
        <View style={[styles.chips, styles.block]}>
          <Chip label="ตอนนี้เลย" icon="lightning" selected={now} onPress={() => set({ urgency: 'now' })} />
          <Chip label="นัดวันและเวลา" icon="calendar" selected={!now} onPress={() => set({ urgency: 'schedule' })} />
        </View>
      )}
      {!now && (
        <>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.bleed} contentContainerStyle={styles.hList}>
            {days.map((d) => (
              <Chip key={d.key} label={`${d.label} ${d.sub}`} selected={d.key === dayKey} onPress={() => setDayKey(d.key)} />
            ))}
          </ScrollView>
          {slots.length === 0 ? (
            <NoticeBar tone="warning" icon="clock" text="วันนี้เลยเวลาแล้ว เลือกวันถัดไปนะ" style={styles.block} />
          ) : (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.bleed} contentContainerStyle={styles.hList}>
              {slots.map((s) => (
                <Chip key={s} label={s} selected={time === s} onPress={() => setTime(s)} />
              ))}
            </ScrollView>
          )}
          <Text style={[typography.caption, styles.block, { color: colors.textMuted }]}>ปรับเวลากันใหม่ได้ตอนคุยกับ{who}</Text>
        </>
      )}
      {err('scheduled_at')}
      {!!off?.message && (
        <View style={styles.block}>
          <NoticeBar tone="warning" icon="clock" text={`${off.message}${now ? ' เรียกตอนนี้ได้ แต่อาจไม่มีคนรับ' : ''}`} />
          {!!nextSlot && <Button3D title={`นัด${off.next_text ?? 'เวลาถัดไป'}`} variant="secondary" size="sm" icon="calendar" onPress={pickNextSlot} style={styles.gapTop} />}
        </View>
      )}

      {/* ---------- สถานที่ ---------- */}
      <SectionHeader title={form.place === 'roadside' ? 'รถจอดอยู่ตรงไหน' : form.place === 'route' ? `${form.routeLabels[0]}และ${form.routeLabels[1]}` : 'ให้ไปที่ไหน'} />
      {form.place === 'flexible' && (
        <View style={[styles.chips, styles.block]}>
          <Chip label="ให้มาหาที่บ้าน" selected={!online} onPress={() => set({ mode: 'onsite' })} />
          <Chip label="ทำออนไลน์" selected={online} onPress={() => set({ mode: 'online' })} />
        </View>
      )}
      {!online && (
        <Card3D padding={spacing.md} style={styles.block}>
          <Button3D title={draft.point ? 'อัปเดตตำแหน่งตอนนี้' : 'ใช้ตำแหน่งตอนนี้'} icon="crosshair" variant="secondary" fullWidth loading={locating} loadingText="กำลังหาตำแหน่ง..." onPress={locate} />
          {form.place !== 'roadside' && addresses.length > 0 && (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.addrList}>
              {addresses.map((a) => (
                <Chip key={a.id} size="sm" icon="map-pin" label={a.recipient_name ? `${a.recipient_name} · ${a.district || a.address_line_1}` : a.address_line_1} selected={addressId === a.id} onPress={() => pickAddress(a)} />
              ))}
            </ScrollView>
          )}
          {form.place === 'route' && (
            <View style={[styles.chips, styles.gapTop]}>
              <Chip size="sm" label={`ปักหมุด${form.routeLabels[0]}`} selected={pinTarget === 'from'} onPress={() => setPinTarget('from')} />
              <Chip size="sm" label={`ปักหมุด${form.routeLabels[1]}`} selected={pinTarget === 'to'} onPress={() => setPinTarget('to')} />
            </View>
          )}
          {markers.length === 0 && <Button3D title="แตะเลือกบนแผนที่" variant="ghost" size="sm" icon="map-pin" onPress={() => setMapOpen(true)} />}
          {markers.length > 0 && (
            <View style={styles.gapTop}>
              <LiveMap
                markers={markers}
                height={210}
                openTargetId={null}
                draggableId={pinTarget}
                onPick={(c) => setPoint(pinTarget, { latitude: round7(c.latitude), longitude: round7(c.longitude) })}
                caption="แตะแผนที่หรือลากหมุดเพื่อปรับ"
                accessibilityLabel="แผนที่ปักหมุด"
              />
            </View>
          )}
          {err('customer_latitude')}
          {form.place === 'roadside' ? (
            <>
              <FormField label="จุดสังเกตใกล้รถ" required value={draft.landmark} onChangeText={(t) => set({ landmark: t })} placeholder="เช่น เลยปั๊มขาเข้าเมือง หลัก กม. 12" maxLength={200} error={errors.landmark} />
              <FormField label="ถนนหรือที่อยู่ ถ้ารู้" value={draft.address} onChangeText={(t) => set({ address: t })} maxLength={400} />
            </>
          ) : (
            <>
              <FormField label={form.place === 'route' ? `ที่อยู่${form.routeLabels[0]}` : 'ที่อยู่'} required multiline value={draft.address} onChangeText={(t) => set({ address: t })} placeholder="บ้านเลขที่ ซอย ถนน ตำบล อำเภอ จังหวัด" maxLength={400} error={errors.customer_address} />
              {moreOpen ? (
                <>
                  <FormField label="อาคาร / หมู่บ้าน" value={draft.building} onChangeText={(t) => set({ building: t })} maxLength={120} />
                  <View style={styles.row}>
                    <View style={styles.flex}>
                      <FormField label="ชั้น" value={draft.floor} onChangeText={(t) => set({ floor: t })} maxLength={10} />
                    </View>
                    <View style={styles.flex}>
                      <FormField label="ห้อง" value={draft.room} onChangeText={(t) => set({ room: t })} maxLength={20} />
                    </View>
                  </View>
                  <FormField label="จุดสังเกต" value={draft.landmark} onChangeText={(t) => set({ landmark: t })} placeholder="เช่น รั้วสีเขียว" maxLength={200} />
                </>
              ) : (
                <Button3D title="เพิ่มอาคาร ชั้น ห้อง จุดสังเกต" variant="ghost" size="sm" icon="plus" onPress={() => setMoreOpen(true)} />
              )}
            </>
          )}
          {form.place === 'route' && (
            <FormField label={form.routeLabels[1]} required multiline value={draft.toAddress} onChangeText={(t) => set({ toAddress: t })} placeholder="ชื่อสถานที่หรือที่อยู่" maxLength={400} error={errors['destination.address']} />
          )}
          <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>ก่อนรับงาน {who}เห็นแค่ย่านและระยะทาง ที่อยู่เต็มเปิดให้เห็นหลังรับงาน</Text>
        </Card3D>
      )}

      {/* ---------- ใครอาจได้งานนี้ ---------- */}
      {people.length > 0 && (
        <>
          <SectionHeader title={`${who}ที่รับงานแบบนี้แถวนี้`} subtitle="ดูขอบเขตงานก่อนเรียก" />
          <Card3D padding={spacing.lg} style={styles.block}>
            {people.map((p, i) => (
              <View key={`${p.name}-${i}`} style={i > 0 ? styles.gapTop : undefined}>
                <View style={styles.row}>
                  {p.photo ? <Image source={{ uri: p.photo }} style={styles.personPhoto} contentFit="cover" /> : <Icon name="user-circle" size={40} color={colors.goldDeep} />}
                  <View style={styles.flex}>
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{p.name}</Text>
                    <Text style={[typography.caption, { color: colors.textMuted }]}>
                      {[p.rating > 0 && p.reviews > 0 ? `${p.rating.toFixed(1)} ดาว (${p.reviews} รีวิว)` : 'ยังไม่มีรีวิว', p.years ? `ประสบการณ์ ${p.years} ปี` : ''].filter(Boolean).join(' · ')}
                    </Text>
                  </View>
                  {p.ready && <Pill label="พร้อมรับงาน" tone="success" />}
                </View>
                <ScopeLines scope={p} />
              </View>
            ))}
            <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>ระบบส่งให้คนที่ตรงและใกล้ที่สุดก่อน รับงานแล้วโทรและแชตคุยรายละเอียดกันได้ทันที</Text>
          </Card3D>
        </>
      )}

      {/* ---------- รูป + ข้อความ + ผู้ติดต่อ ---------- */}
      <SectionHeader title={`รูปและข้อความถึง${who}`} subtitle="ไม่บังคับ" />
      <Card3D padding={spacing.lg} style={styles.block}>
        {!!form.photo && (
          <>
            <Text style={[typography.caption, { color: colors.textMuted }]}>{form.photo}</Text>
            <View style={[styles.chips, styles.gapTop]}>
              {photos.map((uri, i) => (
                <Pressable key={uri} onPress={() => setPhotos((p) => p.filter((_, x) => x !== i))} accessibilityRole="button" accessibilityLabel={`เอารูปที่ ${i + 1} ออก`}>
                  <Image source={{ uri }} style={styles.photo} contentFit="cover" />
                  <View style={[styles.photoX, { backgroundColor: colors.navyFill }]}>
                    <Icon name="x" size={12} color={colors.goldLight} weight="bold" />
                  </View>
                </Pressable>
              ))}
              {photos.length < form.maxPhotos && (
                <Pressable onPress={addPhoto} accessibilityRole="button" accessibilityLabel="เพิ่มรูป" style={[styles.photo, styles.center, { borderColor: colors.border, backgroundColor: colors.inset }]}>
                  <Icon name="camera" size={24} color={colors.goldDeep} />
                </Pressable>
              )}
            </View>
          </>
        )}
        <FormField label={`ข้อความถึง${who}`} value={draft.notes} onChangeText={(t) => set({ notes: t })} multiline maxLength={1000} placeholder="เช่น ที่จอดรถ สุนัข หรือสิ่งที่กังวล" error={errors.customer_notes} />
        <FormField label="ชื่อผู้ติดต่อ" value={draft.contactName} onChangeText={(t) => set({ contactName: t })} maxLength={100} error={errors.contact_name} />
        <FormField label="เบอร์สำรอง" value={draft.contactPhone} onChangeText={(t) => set({ contactPhone: t.replace(/[^\d-]/g, '').slice(0, 12) })} keyboardType="phone-pad" error={errors.contact_phone} />
      </Card3D>

      {/* ---------- ค่าธรรมเนียม ---------- */}
      <Card3D variant="inset" padding={spacing.lg} style={styles.block}>
        <View style={styles.feeRow}>
          <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>ค่าธรรมเนียมต่อบิล</Text>
          <Text style={[typography.h2, { color: colors.goldDeep }]}>{formatBaht(form.fee)}</Text>
        </View>
        <Text style={[typography.bodySm, { color: colors.text }]}>ค่างานตกลงกับ{who}หลังรับงาน โทรและแชตกันในแอปได้ฟรี แล้วเลือกจ่ายกันเอง หรือจ่ายผ่านแพลตฟอร์มที่พักเงินไว้จนงานเรียบร้อย</Text>
        <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>
          กดเรียกแล้วล็อก {formatBaht(form.fee)} ไว้ในกระเป๋าก่อน ตัดเมื่อมีคนรับงานเท่านั้น ไม่มีคนรับหรือ{who}ยกเลิก คืนให้เต็มจำนวน ถ้าคุณยกเลิกหลังมีคนรับงานแล้ว ไม่คืนค่าธรรมเนียม
        </Text>
        <View style={[styles.chips, styles.gapTop]}>
          <Chip icon="wallet" label={wallet !== null ? `กระเป๋าเงิน ${formatBaht(wallet, { decimals: 2 })}` : 'กระเป๋าเงิน'} selected={draft.payment === 'wallet'} onPress={() => set({ payment: 'wallet' })} />
          {tpixAvailable && <Chip icon="coins" label="เหรียญ TPIX" selected={draft.payment === 'tpix'} onPress={() => set({ payment: 'tpix' })} />}
        </View>
        {walletShort && (
          <View style={[styles.row, styles.gapTop]}>
            <Pill label="ยอดไม่พอ" tone="danger" />
            <Button3D title="เติมเงิน" size="sm" variant="secondary" icon="plus" onPress={() => router.push('/wallet-topup' as never)} />
          </View>
        )}
      </Card3D>

      <Button3D title={`${form.call} · ${formatBaht(form.fee)}`} icon="check" size="lg" fullWidth onPress={submit} loadingText="กำลังส่ง..." style={styles.block} />
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  personPhoto: { width: 40, height: 40, borderRadius: 14 },
  center: { alignItems: 'center', justifyContent: 'center' },
  block: { marginBottom: spacing.lg },
  gapTop: { marginTop: spacing.sm },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  grid: { gap: spacing.sm },
  topic: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, minHeight: 50, paddingHorizontal: spacing.md, paddingVertical: spacing.sm, borderRadius: radii.md, borderWidth: 1.5 },
  question: { marginBottom: spacing.lg, gap: spacing.sm },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  bleed: { marginHorizontal: -spacing.screen, marginBottom: spacing.md },
  hList: { paddingHorizontal: spacing.screen, gap: spacing.sm },
  addrList: { gap: spacing.sm, paddingTop: spacing.md },
  err: { marginBottom: spacing.md },
  photo: { width: 76, height: 76, borderRadius: radii.md, borderWidth: 1 },
  photoX: { position: 'absolute', top: -6, right: -6, width: 22, height: 22, borderRadius: 11, alignItems: 'center', justifyContent: 'center' },
  feeRow: { flexDirection: 'row', alignItems: 'center', marginBottom: spacing.xs },
});
