/**
 * สมัครเป็นช่าง — wizard 5 ขั้น (ข้อมูลที่กรอกอยู่ครบเมื่อย้อนกลับ)
 *
 * 1 ข้อมูลส่วนตัว + รูปบัตร (กล้อง) + รูปโปรไฟล์  2 งานที่รับ  3 พื้นที่รับงาน  4 บัญชีรับเงิน  5 เวลาทำงาน + เงื่อนไข
 * POST /provider/register (multipart) · 422 KYC_REQUIRED → sheet ยืนยันตัวตน (ข้อมูลยังอยู่ กลับมากดส่งได้)
 * 409 ALREADY_REGISTERED → กลับหน้าหลักช่าง · 422 validation → กระโดดไปขั้นที่ช่องนั้นอยู่
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, Switch, View } from 'react-native';
import { PhotoBox, pickPhoto } from '@/components/services/ProviderPhoto';
import { router } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, EmptyState, Icon, Screen, resultHaptic } from '@/components/ui';
import { FormField, NoticeBar } from '@/components/services/ServiceKit';
import { GenderPicker, SkillPicker } from '@/components/services/SkillPicker';
import { useAuthStore } from '@/stores/authStore';
import { useTheme, spacing, radii, typography } from '@/theme';
import {
  getProviderRegistrationOptions,
  registerProvider,
  type PickedImage,
  type ProviderRegistrationOptions,
} from '@/services/api/providerApi';
import { guardKycRequired } from '@/services/ekyc/kycGate';
import { groupAreasByProvince, isValidHHmm } from '@/utils/serviceBooking';
import { skillsBody, type Gender, type SkillMap } from '@/utils/providerSkills';
import { formatThaiIdCard, isValidBankAccount, isValidThaiMobile, onlyDigits, thaiIdCardError } from '@/utils/thaiId';

const STEPS = ['ข้อมูลส่วนตัว', 'งานที่รับ', 'พื้นที่รับงาน', 'บัญชีรับเงิน', 'เวลาทำงาน'];
const ID_PHOTO_MAX = 5 * 1024 * 1024;
const PROFILE_PHOTO_MAX = 3 * 1024 * 1024;

/** ช่องของ server → ขั้นใน wizard */
const FIELD_STEP: Record<string, number> = {
  display_name: 0,
  description: 0,
  phone: 0,
  gender: 0,
  id_card_number: 0,
  id_card_photo: 0,
  profile_photo: 0,
  categories: 1,
  skills: 1,
  service_areas: 2,
  service_all_areas: 2,
  max_distance_km: 2,
  bank_name: 3,
  bank_account_number: 3,
  bank_account_name: 3,
  working_hours_start: 4,
  working_hours_end: 4,
  auto_accept: 4,
  accept_terms: 4,
};

interface FormState {
  display_name: string;
  description: string;
  phone: string;
  id_card_number: string;
  id_card_photo: PickedImage | null;
  profile_photo: PickedImage | null;
  categories: number[];
  gender: Gender | null;
  skills: SkillMap;
  service_areas: number[];
  service_all_areas: boolean;
  max_distance_km: string;
  bank_name: string;
  bank_account_number: string;
  bank_account_name: string;
  working_hours_start: string;
  working_hours_end: string;
  auto_accept: boolean;
  accept_terms: boolean;
}

export default function ProviderRegisterScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const user = useAuthStore((s) => s.user);

  const [options, setOptions] = useState<ProviderRegistrationOptions | null>(null);
  const [optionsError, setOptionsError] = useState<string | null>(null);
  const [step, setStep] = useState(0);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [form, setForm] = useState<FormState>(() => ({
    display_name: user?.name || '',
    description: '',
    phone: user?.phone || '',
    id_card_number: '',
    id_card_photo: null,
    profile_photo: null,
    categories: [],
    gender: null,
    skills: {},
    service_areas: [],
    service_all_areas: false,
    max_distance_km: '10',
    bank_name: '',
    bank_account_number: '',
    bank_account_name: user?.name || '',
    working_hours_start: '08:00',
    working_hours_end: '18:00',
    auto_accept: false,
    accept_terms: false,
  }));

  const mountedRef = useRef(true);
  const submittingRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const loadOptions = useCallback(async () => {
    setOptionsError(null);
    const res = await getProviderRegistrationOptions();
    if (!mountedRef.current) return;
    if (res.success) setOptions(res.data);
    else setOptionsError(res.message);
  }, []);

  useEffect(() => {
    loadOptions();
  }, [loadOptions]);

  const set = useCallback(<K extends keyof FormState>(key: K, value: FormState[K]) => {
    setForm((prev) => ({ ...prev, [key]: value }));
    setErrors((prev) => (prev[key as string] ? { ...prev, [key]: '' } : prev));
  }, []);

  const toggleIn = (key: 'categories' | 'service_areas', id: number) => {
    setForm((prev) => {
      const list = prev[key];
      return { ...prev, [key]: list.includes(id) ? list.filter((x) => x !== id) : [...list, id] };
    });
    setErrors((prev) => ({ ...prev, [key]: '' }));
  };

  const areaGroups = useMemo(() => groupAreasByProvince(options?.areas || []), [options?.areas]);

  // ---------- ตรวจทีละขั้น ----------
  const validateStep = (s: number): Record<string, string> => {
    const e: Record<string, string> = {};
    if (s === 0) {
      if (form.display_name.trim().length < 2) e.display_name = 'กรอกชื่อที่แสดงให้ลูกค้าเห็น';
      if (!isValidThaiMobile(form.phone)) e.phone = 'เบอร์มือถือต้องขึ้นต้นด้วย 0 และมี 10 หลัก';
      const idErr = thaiIdCardError(form.id_card_number);
      if (idErr) e.id_card_number = idErr;
      if (!form.id_card_photo) e.id_card_photo = 'ถ่ายรูปบัตรประชาชนก่อนนะ';
    }
    if (s === 1 && form.categories.length === 0) e.categories = 'เลือกงานที่รับอย่างน้อย 1 ประเภท';
    if (s === 2) {
      if (form.service_all_areas) {
        const km = Number(form.max_distance_km);
        if (!Number.isFinite(km) || km < 1 || km > 100) e.max_distance_km = 'กรอกรัศมี 1-100 กม.';
      } else if (form.service_areas.length === 0) {
        e.service_areas = 'เลือกพื้นที่รับงานอย่างน้อย 1 แห่ง หรือเปิด "รับทุกพื้นที่ในรัศมี"';
      }
    }
    if (s === 3) {
      if (!form.bank_name) e.bank_name = 'เลือกธนาคาร';
      if (!isValidBankAccount(form.bank_account_number)) e.bank_account_number = 'เลขบัญชีต้องเป็นตัวเลข 10-15 หลัก';
      if (form.bank_account_name.trim().length < 2) e.bank_account_name = 'กรอกชื่อบัญชีให้ตรงกับสมุดบัญชี';
    }
    if (s === 4) {
      if (form.working_hours_start && !isValidHHmm(form.working_hours_start)) e.working_hours_start = 'รูปแบบเวลา HH:mm เช่น 08:00';
      if (form.working_hours_end && !isValidHHmm(form.working_hours_end)) e.working_hours_end = 'รูปแบบเวลา HH:mm เช่น 18:00';
      if (!form.accept_terms) e.accept_terms = 'ยอมรับเงื่อนไขการเป็นผู้ให้บริการก่อนนะ';
    }
    return e;
  };

  const next = () => {
    const e = validateStep(step);
    setErrors(e);
    if (Object.values(e).some(Boolean)) {
      resultHaptic('warning');
      return;
    }
    setStep((s) => Math.min(STEPS.length - 1, s + 1));
  };

  const back = () => {
    if (step === 0) router.back();
    else setStep((s) => s - 1);
  };

  const submit = async () => {
    if (submittingRef.current) return;
    // ตรวจทุกขั้นอีกครั้งก่อนส่ง
    for (let s = 0; s < STEPS.length; s += 1) {
      const e = validateStep(s);
      if (Object.values(e).some(Boolean)) {
        setErrors(e);
        setStep(s);
        resultHaptic('warning');
        return;
      }
    }
    if (!form.id_card_photo) return;
    submittingRef.current = true;
    try {
      const res = await registerProvider({
        display_name: form.display_name.trim(),
        description: form.description.trim() || undefined,
        phone: onlyDigits(form.phone),
        id_card_number: onlyDigits(form.id_card_number),
        id_card_photo: form.id_card_photo,
        profile_photo: form.profile_photo,
        categories: form.categories,
        gender: form.gender,
        ...(options?.categories.some((c) => c.skill_form) ? { skills: skillsBody(form.categories, form.skills) } : {}),
        service_areas: form.service_areas,
        service_all_areas: form.service_all_areas,
        max_distance_km: form.service_all_areas ? Number(form.max_distance_km) : null,
        bank_name: form.bank_name,
        bank_account_number: onlyDigits(form.bank_account_number),
        bank_account_name: form.bank_account_name.trim(),
        working_hours_start: form.working_hours_start || undefined,
        working_hours_end: form.working_hours_end || undefined,
        auto_accept: form.auto_accept,
      });
      if (!mountedRef.current) return;
      if (res.success) {
        resultHaptic('success');
        Alert.alert('ส่งใบสมัครแล้ว', res.message || 'ทีมงานจะตรวจสอบโดยเร็ว เมื่ออนุมัติแล้วจะแจ้งเตือนทันที', [
          { text: 'ตกลง', onPress: () => router.replace('/provider' as never) },
        ]);
        return;
      }
      resultHaptic('error');
      // ยังไม่ยืนยันตัวตน → sheet ยืนยันตัวตน ข้อมูลที่กรอกยังอยู่
      if (guardKycRequired(res, 'rider')) return;
      if (res.code === 'ALREADY_REGISTERED') {
        Alert.alert('สมัครไว้แล้ว', res.message || 'คุณสมัครเป็นช่างไว้แล้ว', [{ text: 'ดูสถานะ', onPress: () => router.replace('/provider' as never) }]);
        return;
      }
      if (res.errors) {
        const mapped: Record<string, string> = {};
        let firstStep = STEPS.length;
        for (const [k, v] of Object.entries(res.errors)) {
          const key = k.replace(/\.\d+$/, '');
          if (Array.isArray(v) && v[0]) mapped[key] = String(v[0]);
          if (FIELD_STEP[key] !== undefined) firstStep = Math.min(firstStep, FIELD_STEP[key]);
        }
        setErrors(mapped);
        if (firstStep < STEPS.length) setStep(firstStep);
      }
      Alert.alert('ส่งใบสมัครไม่สำเร็จ', res.message);
    } finally {
      submittingRef.current = false;
    }
  };

  // =====================================================

  if (!options) {
    return (
      <Screen title="สมัครเป็นช่าง">
        {optionsError ? (
          <EmptyState variant="error" message={optionsError} onAction={loadOptions} />
        ) : (
          <EmptyState icon="gear-six" title="กำลังโหลด..." message="รอสักครู่นะ" />
        )}
      </Screen>
    );
  }

  const err = (k: string) => errors[k] || null;

  return (
    <View style={styles.root}>
      <Screen title="สมัครเป็นช่าง" subtitle={`ขั้นที่ ${step + 1}/${STEPS.length} · ${STEPS[step]}`} onBack={back}>
        {/* ---------- ตัวบอกขั้น ---------- */}
        <View style={styles.progress}>
          {STEPS.map((label, i) => (
            <View key={label} style={[styles.progressBar, { backgroundColor: i <= step ? colors.gold : colors.divider }]} />
          ))}
        </View>

        {step === 0 && (
          <Card3D padding={spacing.lg} style={styles.block}>
            <FormField label="ชื่อที่แสดงให้ลูกค้าเห็น" required value={form.display_name} onChangeText={(t) => set('display_name', t)} maxLength={100} placeholder="เช่น ช่างสมชาย แอร์เย็น" error={err('display_name')} />
            <FormField
              label="เบอร์มือถือ"
              required
              value={form.phone}
              onChangeText={(t) => set('phone', t.replace(/[^\d-]/g, '').slice(0, 12))}
              keyboardType="phone-pad"
              placeholder="08X-XXX-XXXX"
              error={err('phone')}
            />
            <FormField
              label="เลขบัตรประชาชน"
              required
              value={form.id_card_number}
              onChangeText={(t) => set('id_card_number', formatThaiIdCard(t))}
              keyboardType="number-pad"
              maxLength={17}
              placeholder="X-XXXX-XXXXX-XX-X"
              hint="ใช้ยืนยันตัวตนเท่านั้น ไม่แสดงให้ลูกค้าเห็น"
              error={err('id_card_number')}
            />
            <FormField label="แนะนำตัว (ไม่บังคับ)" value={form.description} onChangeText={(t) => set('description', t)} multiline maxLength={1000} placeholder="เช่น ประสบการณ์ซ่อมแอร์ 10 ปี" error={err('description')} />
            <GenderPicker value={form.gender} onChange={(g) => set('gender', g)} />

            <Text style={[typography.bodySm, styles.label, { color: colors.textStrong }]}>
              รูปบัตรประชาชน<Text style={{ color: colors.danger }}> *</Text>
            </Text>
            <PhotoBox
              uri={form.id_card_photo?.uri}
              icon="identification-card"
              hint="ถ่ายด้านหน้าบัตรให้เห็นชัดทั้งใบ"
              actions={[{ label: form.id_card_photo ? 'ถ่ายใหม่' : 'ถ่ายรูปบัตร', icon: 'camera', onPress: async () => { const p = await pickPhoto('camera', ID_PHOTO_MAX); if (p && mountedRef.current) set('id_card_photo', p); } }]}
            />
            {!!err('id_card_photo') && <Text style={[typography.caption, { color: colors.danger }]}>{err('id_card_photo')}</Text>}

            <Text style={[typography.bodySm, styles.label, { color: colors.textStrong }]}>รูปโปรไฟล์ (ไม่บังคับ)</Text>
            <PhotoBox
              uri={form.profile_photo?.uri}
              icon="user-circle"
              hint="รูปหน้าตรงช่วยให้ลูกค้ามั่นใจ"
              actions={[
                { label: 'ถ่ายรูป', icon: 'camera', onPress: async () => { const p = await pickPhoto('camera', PROFILE_PHOTO_MAX); if (p && mountedRef.current) set('profile_photo', p); } },
                { label: 'เลือกจากคลัง', icon: 'image', onPress: async () => { const p = await pickPhoto('library', PROFILE_PHOTO_MAX); if (p && mountedRef.current) set('profile_photo', p); } },
              ]}
            />
            {!!err('profile_photo') && <Text style={[typography.caption, { color: colors.danger }]}>{err('profile_photo')}</Text>}
          </Card3D>
        )}

        {step === 1 && (
          <Card3D padding={spacing.lg} style={styles.block}>
            <Text style={[typography.h3, { color: colors.textStrong }]}>คุณรับงานแบบไหนบ้าง</Text>
            {options.categories.length === 0 ? (
              <NoticeBar tone="warning" text="ยังไม่มีประเภทงานเปิดรับ ลองใหม่ภายหลังนะ" style={styles.gapTop} />
            ) : (
              <SkillPicker
                categories={options.categories}
                picked={form.categories}
                onToggle={(id) => toggleIn('categories', id)}
                skills={form.skills}
                onSkills={(id, next) => setForm((prev) => ({ ...prev, skills: { ...prev.skills, [id]: next } }))}
                error={err('categories')}
              />
            )}
          </Card3D>
        )}

        {step === 2 && (
          <Card3D padding={spacing.lg} style={styles.block}>
            <View style={styles.switchRow}>
              <View style={styles.flex}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รับทุกพื้นที่ในรัศมี</Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>รับงานรอบตัวตามระยะทาง ไม่ต้องเลือกเขต</Text>
              </View>
              <Switch
                value={form.service_all_areas}
                onValueChange={(v) => set('service_all_areas', v)}
                trackColor={{ false: colors.border, true: colors.gold }}
                thumbColor={colors.card}
                accessibilityLabel="รับทุกพื้นที่ในรัศมี"
              />
            </View>
            {form.service_all_areas ? (
              <FormField
                label="รัศมีรับงาน (กม.)"
                required
                value={form.max_distance_km}
                onChangeText={(t) => set('max_distance_km', t.replace(/[^\d]/g, '').slice(0, 3))}
                keyboardType="number-pad"
                error={err('max_distance_km')}
              />
            ) : areaGroups.length === 0 ? (
              <NoticeBar tone="warning" text="ยังไม่มีรายชื่อพื้นที่ เปิด “รับทุกพื้นที่ในรัศมี” แทนได้" style={styles.gapTop} />
            ) : (
              areaGroups.map((g) => (
                <View key={g.province} style={styles.gapTopLg}>
                  <Text style={[typography.overline, { color: colors.textMuted }]}>{g.province}</Text>
                  <View style={[styles.chips, styles.gapTop]}>
                    {g.areas.map((a) => (
                      <Chip
                        key={a.id}
                        label={a.district && a.district !== a.name ? `${a.name} (${a.district})` : a.name}
                        size="sm"
                        selected={form.service_areas.includes(a.id)}
                        onPress={() => toggleIn('service_areas', a.id)}
                      />
                    ))}
                  </View>
                </View>
              ))
            )}
            {!!err('service_areas') && <Text style={[typography.caption, styles.gapTop, { color: colors.danger }]}>{err('service_areas')}</Text>}
          </Card3D>
        )}

        {step === 3 && (
          <Card3D padding={spacing.lg} style={styles.block}>
            <Text style={[typography.bodySm, styles.labelTop, { color: colors.textStrong }]}>
              ธนาคาร<Text style={{ color: colors.danger }}> *</Text>
            </Text>
            <View style={[styles.chips, styles.gapTop]}>
              {options.banks.map((b) => (
                <Chip key={b} label={b} size="sm" icon="bank" selected={form.bank_name === b} onPress={() => set('bank_name', b)} />
              ))}
            </View>
            {!!err('bank_name') && <Text style={[typography.caption, styles.gapTop, { color: colors.danger }]}>{err('bank_name')}</Text>}
            <FormField
              label="เลขบัญชี"
              required
              value={form.bank_account_number}
              onChangeText={(t) => set('bank_account_number', t.replace(/[^\d-]/g, '').slice(0, 20))}
              keyboardType="number-pad"
              error={err('bank_account_number')}
            />
            <FormField label="ชื่อบัญชี" required value={form.bank_account_name} onChangeText={(t) => set('bank_account_name', t)} maxLength={150} error={err('bank_account_name')} hint="ต้องตรงกับชื่อในบัตรประชาชน" />
          </Card3D>
        )}

        {step === 4 && (
          <Card3D padding={spacing.lg} style={styles.block}>
            <View style={styles.row}>
              <View style={styles.flex}>
                <FormField label="เริ่มงาน" value={form.working_hours_start} onChangeText={(t) => set('working_hours_start', t.replace(/[^\d:]/g, '').slice(0, 5))} placeholder="08:00" keyboardType="numbers-and-punctuation" error={err('working_hours_start')} />
              </View>
              <View style={styles.flex}>
                <FormField label="เลิกงาน" value={form.working_hours_end} onChangeText={(t) => set('working_hours_end', t.replace(/[^\d:]/g, '').slice(0, 5))} placeholder="18:00" keyboardType="numbers-and-punctuation" error={err('working_hours_end')} />
              </View>
            </View>
            <View style={[styles.switchRow, styles.gapTopLg]}>
              <View style={styles.flex}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รับงานอัตโนมัติ</Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>งานที่ตรงเงื่อนไขจะรับให้ทันที ไม่ต้องกดเอง</Text>
              </View>
              <Switch value={form.auto_accept} onValueChange={(v) => set('auto_accept', v)} trackColor={{ false: colors.border, true: colors.gold }} thumbColor={colors.card} accessibilityLabel="รับงานอัตโนมัติ" />
            </View>
            <Pressable
              onPress={() => set('accept_terms', !form.accept_terms)}
              accessibilityRole="checkbox"
              accessibilityState={{ checked: form.accept_terms }}
              style={[styles.terms, { backgroundColor: colors.inset, borderColor: err('accept_terms') ? colors.danger : colors.border }]}
            >
              <Icon name={form.accept_terms ? 'check-circle' : 'shield'} size={22} color={form.accept_terms ? colors.goldDeep : colors.textMuted} weight={form.accept_terms ? 'fill' : 'regular'} />
              <Text style={[typography.caption, styles.flex, { color: colors.text }]}>
                ยอมรับ{' '}
                <Text style={[styles.link, { color: colors.goldDeep }]} onPress={() => router.push('/terms' as never)} suppressHighlighting>
                  เงื่อนไขการใช้งาน
                </Text>{' '}
                และ{' '}
                <Text style={[styles.link, { color: colors.goldDeep }]} onPress={() => router.push('/privacy' as never)} suppressHighlighting>
                  นโยบายความเป็นส่วนตัว
                </Text>{' '}
                ให้ทีมงานใช้ข้อมูลนี้ตรวจสอบตัวตนผู้ให้บริการ
              </Text>
            </Pressable>
            {!!err('accept_terms') && <Text style={[typography.caption, styles.gapTop, { color: colors.danger }]}>{err('accept_terms')}</Text>}
          </Card3D>
        )}
      </Screen>

      <View style={[styles.footer, { backgroundColor: colors.card, borderTopColor: colors.divider, paddingBottom: insets.bottom + spacing.md }]}>
        <Button3D title={step === 0 ? 'ยกเลิก' : 'ย้อนกลับ'} variant="secondary" onPress={back} style={styles.flex} />
        {step < STEPS.length - 1 ? (
          <Button3D title="ถัดไป" iconRight="arrow-right" onPress={next} style={styles.flex2} />
        ) : (
          <Button3D title="ส่งใบสมัคร" icon="paper-plane-tilt" onPress={submit} loadingText="กำลังส่ง..." style={styles.flex2} />
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  flex: { flex: 1 },
  flex2: { flex: 1.6 },
  center: { alignItems: 'center', justifyContent: 'center' },
  block: { marginBottom: spacing.lg },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  gapTop: { marginTop: spacing.sm },
  gapTopLg: { marginTop: spacing.lg },
  label: { fontWeight: '600', marginTop: spacing.lg, marginBottom: spacing.xs },
  labelTop: { fontWeight: '600' },
  progress: { flexDirection: 'row', gap: 6, marginBottom: spacing.lg },
  progressBar: { flex: 1, height: 5, borderRadius: 3 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  switchRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  terms: { flexDirection: 'row', alignItems: 'flex-start', gap: spacing.sm, padding: spacing.md, borderRadius: 14, borderWidth: 1, marginTop: spacing.lg },
  link: { fontWeight: '600', textDecorationLine: 'underline' },
  footer: { flexDirection: 'row', gap: spacing.md, paddingHorizontal: spacing.screen, paddingTop: spacing.md, borderTopWidth: StyleSheet.hairlineWidth },
});
