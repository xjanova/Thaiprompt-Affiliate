/**
 * โปรไฟล์ช่าง — แก้ข้อมูลผ่าน POST /provider/profile
 *
 * โหลดค่าเดิมจาก GET /provider/me มาเติมให้ · บัญชีธนาคารส่งเฉพาะเมื่อกรอกเลขบัญชีใหม่ (เลขเดิมเห็นแค่แบบปิดบัง)
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, StyleSheet, Switch, View } from 'react-native';
import { router } from 'expo-router';
import { Image } from 'expo-image';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, EmptyState, Screen, SectionHeader, resultHaptic } from '@/components/ui';
import { FormField, firstImage } from '@/components/services/ServiceKit';
import { GenderPicker, SkillPicker } from '@/components/services/SkillPicker';
import { WorkHoursEditor } from '@/components/services/WorkHoursEditor';
import { PhotoBox, pickPhoto } from '@/components/services/ProviderPhoto';
import { useTheme, spacing, typography } from '@/theme';
import {
  getProviderMe,
  getProviderRegistrationOptions,
  toHHmm,
  updateProviderProfile,
  type PickedImage,
  type ProviderProfile,
  type ProviderProfileInput,
  type ProviderRegistrationOptions,
} from '@/services/api/providerApi';
import { groupAreasByProvince, isValidHHmm } from '@/utils/serviceBooking';
import { skillsBody, type Gender, type SkillMap } from '@/utils/providerSkills';
import { workHoursBody, workHoursError, type WorkHours } from '@/utils/workHours';
import { isValidBankAccount, isValidThaiMobile, onlyDigits } from '@/utils/thaiId';

const PHOTO_MAX = 3 * 1024 * 1024;

export default function ProviderProfileScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();

  const [profile, setProfile] = useState<ProviderProfile | null>(null);
  const [options, setOptions] = useState<ProviderRegistrationOptions | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const [displayName, setDisplayName] = useState('');
  const [description, setDescription] = useState('');
  const [phone, setPhone] = useState('');
  const [photo, setPhoto] = useState<PickedImage | null>(null);
  const [categories, setCategories] = useState<number[]>([]);
  const [gender, setGender] = useState<Gender | null>(null);
  const [skills, setSkills] = useState<SkillMap>({});
  const [areas, setAreas] = useState<number[]>([]);
  const [allAreas, setAllAreas] = useState(false);
  const [maxKm, setMaxKm] = useState('');
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  // null = server รุ่นเก่า ใช้ช่องเวลาเดียวแบบเดิม
  const [hours, setHours] = useState<WorkHours | null>(null);
  const hoursTouchedRef = useRef(false);
  const [autoAccept, setAutoAccept] = useState(false);
  const [bankName, setBankName] = useState('');
  const [bankNumber, setBankNumber] = useState('');
  const [bankAccountName, setBankAccountName] = useState('');

  const mountedRef = useRef(true);
  const savingRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    setLoading(true);
    const [me, opt] = await Promise.all([getProviderMe(), getProviderRegistrationOptions()]);
    if (!mountedRef.current) return;
    if (opt.success) setOptions(opt.data);
    if (me.success && me.data.provider) {
      const p = me.data.provider;
      setProfile(p);
      setDisplayName(p.display_name);
      setDescription(p.description || '');
      setPhone(p.phone || '');
      setCategories(p.categories.map((c) => c.id));
      setGender(p.gender);
      setSkills(Object.fromEntries(p.categories.map((c) => [c.id, c.skills])));
      setAreas(p.areas.map((a) => a.id));
      setAllAreas(p.service_all_areas);
      setMaxKm(p.max_distance_km != null ? String(p.max_distance_km) : '');
      setStart(toHHmm(p.working_hours_start));
      setEnd(toHHmm(p.working_hours_end));
      setHours(p.work_hours);
      hoursTouchedRef.current = false;
      setAutoAccept(p.auto_accept);
      setBankName(p.bank?.name || '');
      setBankAccountName(p.bank?.account_name || '');
      setError(null);
    } else if (me.success) {
      setError('ยังไม่ได้สมัครเป็นช่าง');
    } else {
      setError(me.message);
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const areaGroups = useMemo(() => groupAreasByProvince(options?.areas || []), [options?.areas]);
  const toggle = (list: number[], id: number) => (list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);

  const save = async () => {
    if (savingRef.current) return;
    const e: Record<string, string> = {};
    if (displayName.trim().length < 2) e.display_name = 'กรอกชื่อที่แสดง';
    if (!isValidThaiMobile(phone)) e.phone = 'เบอร์มือถือต้องขึ้นต้นด้วย 0 และมี 10 หลัก';
    if (categories.length === 0) e.categories = 'เลือกงานที่รับอย่างน้อย 1 ประเภท';
    if (!allAreas && areas.length === 0) e.service_areas = 'เลือกพื้นที่อย่างน้อย 1 แห่ง หรือเปิดรับทุกพื้นที่ในรัศมี';
    if (allAreas) {
      const km = Number(maxKm);
      if (!Number.isFinite(km) || km < 1 || km > 100) e.max_distance_km = 'กรอกรัศมี 1-100 กม.';
    }
    const hoursErr = hours && hoursTouchedRef.current ? workHoursError(hours) : null;
    if (hoursErr) e.work_schedule = hoursErr;
    if (!hours && start && !isValidHHmm(start)) e.working_hours_start = 'รูปแบบเวลา HH:mm';
    if (!hours && end && !isValidHHmm(end)) e.working_hours_end = 'รูปแบบเวลา HH:mm';
    const bankChanged = onlyDigits(bankNumber).length > 0;
    if (bankChanged) {
      if (!bankName) e.bank_name = 'เลือกธนาคาร';
      if (!isValidBankAccount(bankNumber)) e.bank_account_number = 'เลขบัญชีต้องเป็นตัวเลข 10-15 หลัก';
      if (bankAccountName.trim().length < 2) e.bank_account_name = 'กรอกชื่อบัญชี';
    }
    setErrors(e);
    if (Object.keys(e).length > 0) {
      resultHaptic('warning');
      return;
    }

    const input: ProviderProfileInput = {
      display_name: displayName.trim(),
      description: description.trim(),
      phone: onlyDigits(phone),
      profile_photo: photo,
      categories,
      gender,
      // server รุ่นเก่า/โหลดตัวเลือกไม่ได้ → ไม่ส่ง ความถนัดเดิมจึงไม่ถูกล้าง
      ...(options?.categories.some((c) => c.skill_form) ? { skills: skillsBody(categories, skills) } : {}),
      service_areas: areas,
      service_all_areas: allAreas,
      max_distance_km: allAreas ? Number(maxKm) : null,
      // ไม่ได้แตะเวลา = ไม่ส่ง (ไม่ถือว่ายืนยันค่าที่แอปรุ่นก่อนเติมให้)
      ...(hours
        ? hoursTouchedRef.current
          ? { work_schedule: workHoursBody(hours) }
          : {}
        : { working_hours_start: start || undefined, working_hours_end: end || undefined }),
      auto_accept: autoAccept,
      ...(bankChanged ? { bank_name: bankName, bank_account_number: onlyDigits(bankNumber), bank_account_name: bankAccountName.trim() } : {}),
    };

    savingRef.current = true;
    try {
      const res = await updateProviderProfile(input);
      if (!mountedRef.current) return;
      if (res.success) {
        resultHaptic('success');
        setBankNumber('');
        setPhoto(null);
        Alert.alert('บันทึกแล้ว', res.message || 'อัปเดตข้อมูลช่างเรียบร้อย', [{ text: 'ตกลง', onPress: () => router.back() }]);
        return;
      }
      resultHaptic('error');
      if (res.errors) {
        const mapped: Record<string, string> = {};
        for (const [k, v] of Object.entries(res.errors)) if (Array.isArray(v) && v[0]) mapped[k.replace(/\.\d+$/, '')] = String(v[0]);
        setErrors(mapped);
      }
      Alert.alert('บันทึกไม่สำเร็จ', res.message);
    } finally {
      savingRef.current = false;
    }
  };

  // =====================================================

  if (loading && !profile) {
    return (
      <Screen title="โปรไฟล์ช่าง">
        <EmptyState icon="user-circle" title="กำลังโหลด..." message="รอสักครู่นะ" />
      </Screen>
    );
  }
  if (!profile) {
    return (
      <Screen title="โปรไฟล์ช่าง">
        <EmptyState
          variant={error === 'ยังไม่ได้สมัครเป็นช่าง' ? 'empty' : 'error'}
          icon="user-circle"
          message={error || 'โหลดข้อมูลไม่สำเร็จ'}
          actionLabel={error === 'ยังไม่ได้สมัครเป็นช่าง' ? 'สมัครเป็นช่าง' : 'ลองใหม่'}
          onAction={error === 'ยังไม่ได้สมัครเป็นช่าง' ? () => router.replace('/provider/register' as never) : load}
        />
      </Screen>
    );
  }

  const currentPhoto = photo?.uri || firstImage(profile.profile_photo_url);
  const err = (k: string) => errors[k] || null;

  return (
    <View style={styles.root}>
      <Screen title="โปรไฟล์ช่าง" subtitle={profile.display_name}>
        <SectionHeader title="ข้อมูลที่ลูกค้าเห็น" />
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.photoRow}>
            {currentPhoto ? <Image source={{ uri: currentPhoto }} style={styles.avatar} contentFit="cover" /> : null}
            <View style={styles.flex}>
              <PhotoBox
                uri={null}
                icon="user-circle"
                hint={photo ? 'รูปใหม่จะบันทึกเมื่อกดบันทึก' : 'เปลี่ยนรูปโปรไฟล์ (ไม่เกิน 3 MB)'}
                actions={[
                  { label: 'ถ่ายรูป', icon: 'camera', onPress: async () => { const p = await pickPhoto('camera', PHOTO_MAX, true); if (p && mountedRef.current) setPhoto(p); } },
                  { label: 'คลังรูป', icon: 'image', onPress: async () => { const p = await pickPhoto('library', PHOTO_MAX, true); if (p && mountedRef.current) setPhoto(p); } },
                ]}
              />
            </View>
          </View>
          <FormField label="ชื่อที่แสดง" required value={displayName} onChangeText={setDisplayName} maxLength={100} error={err('display_name')} />
          <FormField label="แนะนำตัว" value={description} onChangeText={setDescription} multiline maxLength={1000} error={err('description')} />
          <FormField label="เบอร์มือถือ" required value={phone} onChangeText={(t) => setPhone(t.replace(/[^\d-]/g, '').slice(0, 12))} keyboardType="phone-pad" error={err('phone')} />
          <GenderPicker value={gender} onChange={setGender} />
        </Card3D>

        <SectionHeader title="งานที่รับ" />
        <Card3D padding={spacing.lg} style={styles.block}>
          <SkillPicker
            categories={options?.categories || profile.categories.map((c) => ({ id: c.id, name: c.name, icon: c.icon }))}
            picked={categories}
            onToggle={(id) => setCategories((l) => toggle(l, id))}
            skills={skills}
            onSkills={(id, next) => setSkills((s) => ({ ...s, [id]: next }))}
            error={err('categories')}
          />
        </Card3D>

        <SectionHeader title="พื้นที่รับงาน" />
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.switchRow}>
            <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>รับทุกพื้นที่ในรัศมี</Text>
            <Switch value={allAreas} onValueChange={setAllAreas} trackColor={{ false: colors.border, true: colors.gold }} thumbColor={colors.card} accessibilityLabel="รับทุกพื้นที่ในรัศมี" />
          </View>
          {allAreas ? (
            <FormField label="รัศมี (กม.)" required value={maxKm} onChangeText={(t) => setMaxKm(t.replace(/[^\d]/g, '').slice(0, 3))} keyboardType="number-pad" error={err('max_distance_km')} />
          ) : (
            areaGroups.map((g) => (
              <View key={g.province} style={styles.gapTopLg}>
                <Text style={[typography.overline, { color: colors.textMuted }]}>{g.province}</Text>
                <View style={[styles.chips, styles.gapTop]}>
                  {g.areas.map((a) => (
                    <Chip key={a.id} label={a.name} size="sm" selected={areas.includes(a.id)} onPress={() => setAreas((l) => toggle(l, a.id))} />
                  ))}
                </View>
              </View>
            ))
          )}
          {!!err('service_areas') && <Text style={[typography.caption, styles.gapTop, { color: colors.danger }]}>{err('service_areas')}</Text>}
        </Card3D>

        <SectionHeader title="เวลาทำงาน" />
        <Card3D padding={spacing.lg} style={styles.block}>
          {hours ? (
            <WorkHoursEditor
              value={hours}
              onChange={(next) => {
                hoursTouchedRef.current = true;
                setHours(next);
              }}
              error={err('work_schedule')}
            />
          ) : (
          <View style={styles.row}>
            <View style={styles.flex}>
              <FormField label="เริ่มงาน" value={start} onChangeText={(t) => setStart(t.replace(/[^\d:]/g, '').slice(0, 5))} placeholder="08:00" keyboardType="numbers-and-punctuation" error={err('working_hours_start')} />
            </View>
            <View style={styles.flex}>
              <FormField label="เลิกงาน" value={end} onChangeText={(t) => setEnd(t.replace(/[^\d:]/g, '').slice(0, 5))} placeholder="18:00" keyboardType="numbers-and-punctuation" error={err('working_hours_end')} />
            </View>
          </View>
          )}
          <View style={[styles.switchRow, styles.gapTopLg]}>
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รับงานอัตโนมัติ</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>รับงานที่ตรงเงื่อนไขให้ทันที</Text>
            </View>
            <Switch value={autoAccept} onValueChange={setAutoAccept} trackColor={{ false: colors.border, true: colors.gold }} thumbColor={colors.card} accessibilityLabel="รับงานอัตโนมัติ" />
          </View>
        </Card3D>

        <SectionHeader title="บัญชีรับเงิน" subtitle={profile.bank?.account_masked ? `ปัจจุบัน ${profile.bank.name || ''} ${profile.bank.account_masked}` : undefined} />
        <Card3D padding={spacing.lg} style={styles.block}>
          <Text style={[typography.caption, { color: colors.textMuted }]}>กรอกเฉพาะเมื่อต้องการเปลี่ยนบัญชี</Text>
          <View style={[styles.chips, styles.gapTop]}>
            {(options?.banks || []).map((b) => (
              <Chip key={b} label={b} size="sm" icon="bank" selected={bankName === b} onPress={() => setBankName(b)} />
            ))}
          </View>
          {!!err('bank_name') && <Text style={[typography.caption, styles.gapTop, { color: colors.danger }]}>{err('bank_name')}</Text>}
          <FormField label="เลขบัญชีใหม่" value={bankNumber} onChangeText={(t) => setBankNumber(t.replace(/[^\d-]/g, '').slice(0, 20))} keyboardType="number-pad" error={err('bank_account_number')} />
          <FormField label="ชื่อบัญชี" value={bankAccountName} onChangeText={setBankAccountName} maxLength={150} error={err('bank_account_name')} />
        </Card3D>
      </Screen>

      <View style={[styles.footer, { backgroundColor: colors.card, borderTopColor: colors.divider, paddingBottom: insets.bottom + spacing.md }]}>
        <Button3D title="บันทึก" icon="check" size="lg" fullWidth onPress={save} loadingText="กำลังบันทึก..." />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  row: { flexDirection: 'row', gap: spacing.md },
  gapTop: { marginTop: spacing.sm },
  gapTopLg: { marginTop: spacing.lg },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  switchRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  photoRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  avatar: { width: 64, height: 64, borderRadius: 20 },
  footer: { paddingHorizontal: spacing.screen, paddingTop: spacing.md, borderTopWidth: StyleSheet.hairlineWidth },
});
