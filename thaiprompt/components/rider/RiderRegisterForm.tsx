/**
 * RiderRegisterForm — ฟอร์มสมัครไรเดอร์ / ส่งใบสมัครใหม่หลังถูกปฏิเสธ / แก้ใบสมัครที่รอตรวจ
 *
 * ตรวจในเครื่องก่อนส่ง (ข้อความไทย) ให้ตรงกับกฎของ server:
 *   ชื่อ-นามสกุล · เบอร์ 0 + 8-9 หลัก · เลขบัตร 13 หลัก (checksum) · อายุ 18+ · ที่อยู่ ≥ 10 ตัวอักษร
 *   · รถมีเครื่องยนต์: ทะเบียน เครื่องยนต์ ขนาด และเชื้อเพลิงต้องครบ (riderVehicle.ts — เปลี่ยนทีหลังต้องให้แอดมินอนุมัติ)
 *   · ติ๊กยินยอม PDPA ทุกครั้งที่ส่งใบสมัคร (เหมือนหน้าเว็บ — server บันทึก riders.pdpa_consent_at)
 * error ราย field จาก server (422 errors) แสดงใต้ช่องนั้นๆ
 */

import React, { useCallback, useMemo, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, View, type KeyboardTypeOptions } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import { router } from 'expo-router';
import { useTheme, spacing, typography } from '@/theme';
import { Button3D, Card3D, Chip, Icon, resultHaptic, selectionHaptic, type IconName } from '@/components/ui';
import { FocusInput, IconTile } from './RiderVisuals';
import {
  registerRider,
  type RiderRegisterBody,
  type RiderRegisterResponse,
  type RiderStatus,
} from '@/services/api/riderApi';
import { guardKycRequired } from '@/services/ekyc/kycGate';
import { TourTarget } from '@/components/eve/tour/EveTour';
import {
  SAME_VEHICLE_RULE,
  VEHICLES,
  ageFromIsoDate,
  digitsOnly,
  formatBirthDateInput,
  formatThaiIdInput,
  isValidThaiId,
  isValidThaiPhone,
  isoToThaiBirthInput,
  parseBirthDate,
} from './riderHelpers';
import { changeVehicleType, validateVehicle, vehicleBody, vehicleDraftFrom, vehicleNeedsPlate, type VehicleDraft } from './riderVehicle';
import { useRiderVehicleOptions } from './useRiderVehicleOptions';
import { VehicleBrandField, VehicleColorField, VehicleEngineFields, VehiclePlateField } from './RiderVehicleFields';

type FieldKey =
  | 'full_name'
  | 'phone'
  | 'id_card_number'
  | 'birth_date'
  | 'address'
  | 'province'
  | 'district'
  | keyof VehicleDraft
  | 'pdpa_consent';

interface FormState extends VehicleDraft {
  full_name: string;
  phone: string;
  id_card_number: string;
  birth_date: string;
  address: string;
  province: string;
  district: string;
}

export interface RiderRegisterFormProps {
  /** ข้อมูลเดิม (ส่งใบสมัครใหม่/แก้ใบสมัคร) */
  rider?: RiderStatus | null;
  defaultName?: string;
  defaultPhone?: string;
  onDone: (result: RiderRegisterResponse, message: string) => void;
  onCancel?: () => void;
}

const Field: React.FC<{
  label: string;
  value: string;
  onChangeText: (text: string) => void;
  error?: string;
  placeholder?: string;
  hint?: string;
  required?: boolean;
  keyboardType?: KeyboardTypeOptions;
  maxLength?: number;
  multiline?: boolean;
  autoCapitalize?: 'none' | 'sentences' | 'words' | 'characters';
  inputRef?: React.RefObject<TextInput | null>;
  onSubmitEditing?: () => void;
}> = ({
  label,
  value,
  onChangeText,
  error,
  placeholder,
  hint,
  required,
  keyboardType,
  maxLength,
  multiline,
  autoCapitalize,
  inputRef,
  onSubmitEditing,
}) => {
  const { colors } = useTheme();
  return (
    <View style={styles.field}>
      <Text style={[typography.bodySm, styles.label, { color: colors.textStrong }]}>
        {label}
        {required ? <Text style={{ color: colors.danger }}> *</Text> : null}
      </Text>
      <FocusInput
        ref={inputRef}
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        keyboardType={keyboardType}
        maxLength={maxLength}
        multiline={multiline}
        autoCapitalize={autoCapitalize}
        onSubmitEditing={onSubmitEditing}
        accessibilityLabel={label}
        invalid={!!error}
      />
      {!!error && (
        <View style={styles.messageRow}>
          <Icon name="warning-circle" size={14} color={colors.danger} weight="fill" />
          <Text style={[typography.caption, styles.flex, { color: colors.danger }]}>{error}</Text>
        </View>
      )}
      {!error && !!hint && <Text style={[typography.caption, { color: colors.textMuted }]}>{hint}</Text>}
    </View>
  );
};

/** หัวข้อกลุ่มในฟอร์ม (ไอคอนทอง + ชื่อกลุ่ม + เส้นบาง) */
const FormSection: React.FC<{ icon: IconName; title: string }> = ({ icon, title }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.section}>
      <Icon name={icon} size={16} color={colors.goldDeep} weight="fill" />
      <Text style={[typography.overline, { color: colors.textMuted }]}>{title}</Text>
      <View style={[styles.sectionLine, { backgroundColor: colors.divider }]} />
    </View>
  );
};

/** รายละเอียด PDPA — ข้อความเดียวกับหน้าสมัครไรเดอร์บนเว็บ (user/rider/register.blade.php) */
const PDPA_DETAILS: { title: string; body: string }[] = [
  {
    title: 'ข้อมูลที่เก็บ',
    body: 'ชื่อ-นามสกุล เบอร์โทร เลขบัตรประชาชน วันเกิด ที่อยู่ ข้อมูลยานพาหนะ รูปบัตรประชาชนและใบหน้าจากการยืนยันตัวตน (KYC) รูปเอกสาร (ใบขับขี่ ทะเบียนรถ ป้ายภาษี พ.ร.บ.) รูปรถด้านหน้าและด้านหลัง รูปหน้าตรงถ้าคุณเพิ่มไว้ และตำแหน่ง GPS ระหว่างที่คุณเปิดรับงานหรือกำลังส่งงาน',
  },
  {
    title: 'เพื่อ',
    body: 'ยืนยันตัวตนและคุณสมบัติไรเดอร์ จับคู่งานใกล้คุณ ให้ลูกค้าติดตามการส่งของ ความปลอดภัยของลูกค้าและร้านค้า และการจ่ายรายได้',
  },
  {
    title: 'การเปิดเผย',
    body: 'ลูกค้าและร้านเห็นชื่อ เบอร์ ยานพาหนะ รูปหน้าตรง และตำแหน่งของคุณเฉพาะงานที่คุณรับ ส่วนเลขบัตร รูปเอกสาร และรูปรถเห็นเฉพาะทีมงานที่ตรวจสอบ',
  },
  {
    title: 'สิทธิ์ของคุณ',
    body: 'ขอดู แก้ไข หรือขอลบข้อมูล และถอนความยินยอมได้ โดยติดต่อทีมงาน หรือลบบัญชีได้ที่หน้าตั้งค่าความปลอดภัย',
  },
];

export const RiderRegisterForm: React.FC<RiderRegisterFormProps> = ({
  rider,
  defaultName,
  defaultPhone,
  onDone,
  onCancel,
}) => {
  const { colors } = useTheme();
  const isReapply = !!rider;

  const [form, setForm] = useState<FormState>(() => ({
    full_name: rider?.full_name || defaultName || '',
    phone: rider?.phone || defaultPhone || '',
    id_card_number: '',
    birth_date: isoToThaiBirthInput(rider?.birth_date),
    address: rider?.address || '',
    province: rider?.province || '',
    district: rider?.district || '',
    ...vehicleDraftFrom(rider),
  }));
  const [errors, setErrors] = useState<Partial<Record<FieldKey, string>>>({});
  /** ยินยอม PDPA — เริ่มที่ยังไม่ติ๊กทุกครั้ง (รวมส่งใบสมัครใหม่) */
  const [pdpaConsent, setPdpaConsent] = useState(false);
  const [pdpaOpen, setPdpaOpen] = useState(false);
  const submittingRef = useRef(false);

  const vehicleOptions = useRiderVehicleOptions();
  const originalVehicle = useMemo(() => (rider ? vehicleDraftFrom(rider) : undefined), [rider]);

  const set = useCallback(<K extends keyof FormState>(key: K, value: FormState[K]) => {
    setForm((prev) => ({ ...prev, [key]: value }));
    setErrors((prev) => (prev[key as FieldKey] ? { ...prev, [key]: undefined } : prev));
  }, []);

  const updateVehicle = useCallback((patch: Partial<VehicleDraft>) => {
    setForm((prev) => ({ ...prev, ...patch }));
    setErrors((prev) => ({ ...prev, ...Object.fromEntries(Object.keys(patch).map((key) => [key, undefined])) }));
  }, []);
  const vehicleFields = { value: form as VehicleDraft, options: vehicleOptions.options, errors, onChange: updateVehicle };

  const validate = (): { body: RiderRegisterBody | null; errors: Partial<Record<FieldKey, string>> } => {
    const e: Partial<Record<FieldKey, string>> = {};
    const name = form.full_name.trim().replace(/\s+/g, ' ');
    if (name.length < 4) e.full_name = 'กรอกชื่อและนามสกุลให้ครบ';
    if (!isValidThaiPhone(form.phone)) e.phone = 'เบอร์มือถือต้องขึ้นต้นด้วย 0 และมี 9-10 หลัก';
    if (!isValidThaiId(form.id_card_number)) {
      e.id_card_number = digitsOnly(form.id_card_number).length !== 13
        ? 'เลขบัตรประชาชนต้องมี 13 หลัก'
        : 'เลขบัตรประชาชนไม่ถูกต้อง ตรวจอีกครั้งนะ';
    }
    const birthIso = parseBirthDate(form.birth_date);
    if (!birthIso) {
      e.birth_date = 'กรอกวันเกิดแบบ วว/ดด/ปปปป เช่น 05/08/2540';
    } else {
      const age = ageFromIsoDate(birthIso);
      if (age < 18) e.birth_date = 'ต้องมีอายุ 18 ปีขึ้นไปจึงสมัครไรเดอร์ได้';
      else if (age > 80) e.birth_date = 'ตรวจวันเกิดอีกครั้งนะ';
    }
    if (form.address.trim().length < 10) e.address = 'กรอกที่อยู่ให้ละเอียด (อย่างน้อย 10 ตัวอักษร)';
    Object.assign(e, validateVehicle(form, vehicleOptions.options));
    if (!pdpaConsent) e.pdpa_consent = 'กรุณาอ่านและยอมรับการเก็บและใช้ข้อมูลส่วนบุคคล (PDPA) ก่อนส่งใบสมัคร';

    if (Object.keys(e).length > 0 || !birthIso) return { body: null, errors: e };

    const body: RiderRegisterBody = {
      full_name: name,
      phone: digitsOnly(form.phone),
      id_card_number: digitsOnly(form.id_card_number),
      birth_date: birthIso,
      address: form.address.trim(),
      ...vehicleBody(form, vehicleOptions.options),
      pdpa_consent: true,
    };
    if (form.province.trim()) body.province = form.province.trim();
    if (form.district.trim()) body.district = form.district.trim();
    return { body, errors: {} };
  };

  const submit = async () => {
    if (submittingRef.current) return;
    // รถมีเครื่องยนต์ต้องกรอกให้ครบตั้งแต่แรก — ยังไม่มีตัวเลือกให้เลือก = ยังส่งไม่ได้
    if (vehicleNeedsPlate(form.vehicle_type) && ['loading', 'error'].includes(vehicleOptions.state)) {
      if (vehicleOptions.state === 'error') vehicleOptions.reload();
      Alert.alert('รอสักครู่นะ', 'กำลังโหลดตัวเลือกเครื่องยนต์และเชื้อเพลิง เลือกให้ครบแล้วค่อยกดส่งใบสมัครอีกครั้ง');
      return;
    }
    const { body, errors: localErrors } = validate();
    if (!body) {
      setErrors(localErrors);
      resultHaptic('warning');
      return;
    }

    submittingRef.current = true;
    try {
      const result = await registerRider(body);
      if (result.success) {
        resultHaptic('success');
        onDone(result.data, result.message);
        return;
      }

      resultHaptic('error');
      // ยังไม่ยืนยันตัวตน (แอป build ≥ 44) → sheet ยืนยันตัวตน ข้อมูลที่กรอกยังอยู่ กลับมากดส่งได้เลย
      if (guardKycRequired(result, 'rider')) return;
      if (result.code === 'VALIDATION_ERROR' && result.errors) {
        const mapped: Partial<Record<FieldKey, string>> = {};
        for (const [key, messages] of Object.entries(result.errors)) {
          const first = Array.isArray(messages) ? messages[0] : undefined;
          if (first) mapped[key as FieldKey] = first;
        }
        setErrors(mapped);
        if (Object.keys(mapped).length === 0) Alert.alert('ข้อมูลยังไม่ถูกต้อง', result.message);
        return;
      }
      // เลขบัตรประชาชนนี้มีไรเดอร์อีกบัญชีใช้แล้ว (server บังคับไม่ซ้ำ) → แสดงใต้ช่องเลขบัตร
      if (result.code === 'ID_CARD_TAKEN') {
        setErrors({ id_card_number: result.message });
        return;
      }
      if (result.code === 'ALREADY_REGISTERED' && result.data?.rider) {
        onDone({ outcome: 'updated', rider: result.data.rider }, result.message);
        return;
      }
      Alert.alert('ส่งใบสมัครไม่สำเร็จ', result.message);
    } finally {
      submittingRef.current = false;
    }
  };

  return (
    <Card3D style={styles.card} padding={spacing.lg + 2}>
      <View style={styles.header}>
        <IconTile icon="identification-card" tone="gold" size={48} />
        <View style={styles.flex}>
          <Text style={[typography.h2, { color: colors.textStrong }]}>
            {isReapply ? 'แก้ไขใบสมัครไรเดอร์' : 'กรอกข้อมูลสมัครไรเดอร์'}
          </Text>
          <Text style={[typography.bodySm, { color: colors.textMuted }]}>
            ใช้ข้อมูลจริงตามบัตรประชาชน ทีมงานจะตรวจสอบก่อนเปิดให้รับงาน
          </Text>
        </View>
      </View>

      <FormSection icon="user" title="ข้อมูลส่วนตัว" />
      <TourTarget id="signup.rider-apply.full-name" filled={form.full_name.trim().length >= 4}>
        <Field
          label="ชื่อ-นามสกุล"
          required
          value={form.full_name}
          onChangeText={(t) => set('full_name', t)}
          placeholder="เช่น สมชาย ใจดี"
          error={errors.full_name}
          maxLength={120}
        />
      </TourTarget>
      <TourTarget id="signup.rider-apply.phone" filled={isValidThaiPhone(form.phone)}>
        <Field
          label="เบอร์มือถือ"
          required
          value={form.phone}
          onChangeText={(t) => set('phone', t.replace(/[^\d-]/g, '').slice(0, 12))}
          placeholder="08X-XXX-XXXX"
          keyboardType="phone-pad"
          error={errors.phone}
        />
      </TourTarget>
      <TourTarget id="signup.rider-apply.id-card" filled={isValidThaiId(form.id_card_number)}>
        <Field
          label="เลขบัตรประชาชน"
          required
          value={form.id_card_number}
          onChangeText={(t) => set('id_card_number', formatThaiIdInput(t))}
          placeholder="X-XXXX-XXXXX-XX-X"
          keyboardType="number-pad"
          maxLength={17}
          error={errors.id_card_number}
          hint={
            isReapply && rider?.id_card_number_masked
              ? `เลขเดิม ${rider.id_card_number_masked} — กรอกใหม่อีกครั้งเพื่อยืนยัน`
              : 'ใช้ยืนยันตัวตนไรเดอร์เท่านั้น ไม่แสดงให้ผู้อื่นเห็น'
          }
        />
      </TourTarget>
      <TourTarget id="signup.rider-apply.birth-date" filled={!!parseBirthDate(form.birth_date)}>
        <Field
          label="วันเกิด"
          required
          value={form.birth_date}
          onChangeText={(t) => set('birth_date', formatBirthDateInput(t))}
          placeholder="วว/ดด/ปปปป (พ.ศ.)"
          keyboardType="number-pad"
          maxLength={10}
          error={errors.birth_date}
          hint="ต้องมีอายุ 18 ปีขึ้นไป"
        />
      </TourTarget>
      <FormSection icon="map-pin" title="ที่อยู่" />
      <TourTarget id="signup.rider-apply.address" filled={form.address.trim().length >= 10}>
        <Field
          label="ที่อยู่ปัจจุบัน"
          required
          value={form.address}
          onChangeText={(t) => set('address', t)}
          placeholder="บ้านเลขที่ ซอย ถนน ตำบล"
          multiline
          maxLength={500}
          error={errors.address}
        />
      </TourTarget>
      <View style={styles.row}>
        <TourTarget id="signup.rider-apply.district" style={styles.flex}>
          <Field
            label="อำเภอ/เขต"
            value={form.district}
            onChangeText={(t) => set('district', t)}
            placeholder="เช่น บางรัก"
            maxLength={100}
            error={errors.district}
          />
        </TourTarget>
        <TourTarget id="signup.rider-apply.province" style={styles.flex}>
          <Field
            label="จังหวัด"
            value={form.province}
            onChangeText={(t) => set('province', t)}
            placeholder="เช่น กรุงเทพฯ"
            maxLength={100}
            error={errors.province}
          />
        </TourTarget>
      </View>

      <FormSection icon="moped" title="การเดินทาง" />
      <TourTarget id="signup.rider-apply.vehicle" filled={!!form.vehicle_type} style={styles.field}>
        <Text style={[typography.bodySm, styles.label, { color: colors.textStrong }]}>
          ยานพาหนะ<Text style={{ color: colors.danger }}> *</Text>
        </Text>
        <View style={styles.chips}>
          {VEHICLES.map((v) => (
            <Chip
              key={v.value}
              label={v.label}
              icon={v.icon}
              selected={form.vehicle_type === v.value}
              onPress={() => {
                if (v.value !== form.vehicle_type) updateVehicle(changeVehicleType(v.value, originalVehicle));
              }}
              tone="gold"
            />
          ))}
        </View>
      </TourTarget>

      {vehicleNeedsPlate(form.vehicle_type) && (
        <>
          <Text style={[typography.caption, styles.vehicleNote, { color: colors.textMuted }]}>
            เลือกให้ตรงกับเล่มทะเบียนรถ หลังอนุมัติแล้วถ้าจะเปลี่ยนรถ ต้องให้แอดมินอนุมัติ ยกเว้นจักรยานหรือเดินเท้า ระบบอนุมัติให้เอง
          </Text>
          <Text style={[typography.caption, styles.vehicleNote, { color: colors.warning }]}>{SAME_VEHICLE_RULE}</Text>
          <TourTarget id="signup.rider-apply.plate" filled={form.vehicle_plate.trim().length >= 2}>
            <VehiclePlateField {...vehicleFields} />
          </TourTarget>
        </>
      )}
      {form.vehicle_type !== 'walk' && (
        <>
          <TourTarget id="signup.rider-apply.brand">
            <VehicleBrandField key={form.vehicle_type} {...vehicleFields} />
          </TourTarget>
          <TourTarget id="signup.rider-apply.color">
            <VehicleColorField {...vehicleFields} />
          </TourTarget>
        </>
      )}
      {vehicleNeedsPlate(form.vehicle_type) && vehicleOptions.state !== 'unsupported' && (
        <TourTarget id="signup.rider-apply.engine" filled={!!form.vehicle_engine_type && !!form.vehicle_fuel_type}>
          <VehicleEngineFields {...vehicleFields} state={vehicleOptions.state} onRetry={vehicleOptions.reload} />
        </TourTarget>
      )}

      <FormSection icon="shield-check" title="การเก็บและใช้ข้อมูลส่วนบุคคล (PDPA)" />
      <TourTarget id="signup.rider-apply.pdpa">
        <View style={[styles.privacy, { backgroundColor: colors.inset, borderColor: colors.border }]}>
          <Pressable
            onPress={() => setPdpaOpen((v) => !v)}
            accessibilityRole="button"
            accessibilityState={{ expanded: pdpaOpen }}
            style={styles.pdpaToggle}
          >
            <Text style={[typography.bodySm, styles.flex, styles.label, { color: colors.goldDeep }]}>
              อ่านรายละเอียดว่าเราใช้ข้อมูลอะไร เพื่ออะไร
            </Text>
            <Icon name={pdpaOpen ? 'caret-up' : 'caret-down'} size={16} color={colors.goldDeep} />
          </Pressable>
          {pdpaOpen && (
            <View style={styles.pdpaBody}>
              {PDPA_DETAILS.map((row) => (
                <View key={row.title} style={styles.pdpaRow}>
                  <Text style={[typography.caption, styles.label, { color: colors.textStrong }]}>{row.title}</Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>{row.body}</Text>
                </View>
              ))}
              <Text
                style={[typography.caption, styles.link, { color: colors.goldDeep }]}
                onPress={() => router.push('/privacy' as never)}
                suppressHighlighting
              >
                อ่านนโยบายความเป็นส่วนตัวฉบับเต็ม
              </Text>
            </View>
          )}
        </View>
        <Pressable
          onPress={() => {
            selectionHaptic();
            setPdpaConsent((v) => !v);
            setErrors((prev) => (prev.pdpa_consent ? { ...prev, pdpa_consent: undefined } : prev));
          }}
          accessibilityRole="checkbox"
          accessibilityState={{ checked: pdpaConsent }}
          accessibilityLabel="ยืนยันว่าข้อมูลเป็นความจริง และยินยอมให้เก็บและใช้ข้อมูลส่วนบุคคล"
          style={styles.consentRow}
        >
          <View
            style={[
              styles.checkbox,
              pdpaConsent
                ? { borderColor: colors.gold, backgroundColor: colors.gold }
                : { borderColor: errors.pdpa_consent ? colors.danger : colors.border, backgroundColor: colors.inset },
            ]}
          >
            {pdpaConsent && <Icon name="check" size={15} color={colors.textOnGold} weight="bold" />}
          </View>
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
            ฉันยืนยันว่าข้อมูลเป็นความจริง และยินยอมให้เก็บและใช้ข้อมูลส่วนบุคคลตามรายละเอียดข้างต้น
          </Text>
        </Pressable>
      </TourTarget>
      {!!errors.pdpa_consent && (
        <View style={styles.messageRow}>
          <Icon name="warning-circle" size={14} color={colors.danger} weight="fill" />
          <Text style={[typography.caption, styles.flex, { color: colors.danger }]}>{errors.pdpa_consent}</Text>
        </View>
      )}

      <TourTarget id="signup.rider-apply.submit">
        <Button3D
          title={isReapply ? 'ส่งใบสมัครอีกครั้ง' : 'ส่งใบสมัคร'}
          icon="paper-plane-tilt"
          size="lg"
          fullWidth
          onPress={submit}
          loadingText="กำลังส่ง..."
          style={styles.submit}
        />
      </TourTarget>
      {!!onCancel && <Button3D title="ยกเลิก" variant="ghost" size="sm" onPress={onCancel} style={styles.cancel} />}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  card: {
    marginBottom: spacing.lg,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  section: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    marginTop: spacing.xl,
    marginBottom: spacing.xxs,
  },
  sectionLine: {
    flex: 1,
    height: 1,
  },
  field: {
    gap: 6,
    marginTop: spacing.md,
  },
  label: {
    fontWeight: '600',
  },
  messageRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 5,
  },
  privacy: {
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: 14,
    borderWidth: 1,
  },
  pdpaToggle: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  pdpaBody: {
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  pdpaRow: {
    gap: 2,
  },
  consentRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  checkbox: {
    width: 24,
    height: 24,
    borderRadius: 8,
    borderWidth: 1.5,
    alignItems: 'center',
    justifyContent: 'center',
  },
  link: {
    fontWeight: '600',
    textDecorationLine: 'underline',
  },
  row: {
    flexDirection: 'row',
    gap: spacing.md,
  },
  flex: {
    flex: 1,
  },
  chips: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  vehicleNote: {
    marginTop: spacing.sm,
  },
  submit: {
    marginTop: spacing.lg,
  },
  cancel: {
    alignSelf: 'center',
    marginTop: spacing.sm,
  },
});

export default RiderRegisterForm;
