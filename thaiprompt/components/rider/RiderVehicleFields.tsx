/**
 * ช่องข้อมูลรถไรเดอร์ — ใช้ร่วมกันระหว่างใบสมัคร (RiderRegisterForm) และตั้งค่าไรเดอร์ (rider-settings)
 *
 * แยกเป็นชิ้นเพื่อให้แต่ละหน้าครอบ TourTarget ของตัวเองได้: ยี่ห้อ/รุ่น · สี · เครื่องยนต์+ขนาด+เชื้อเพลิง
 * ทุกอย่างที่เลือกได้เป็นปุ่มให้แตะ พิมพ์เองเฉพาะตัวเลขที่ไม่มีในปุ่มลัด
 */

import React, { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Chip, Icon, selectionHaptic } from '@/components/ui';
import { Field } from '@/components/shop';
import { useTheme, spacing, typography } from '@/theme';
import type { RiderVehicleOptions } from '@/services/api/riderApi';
import { fuelsFor, matchModels, pickEngine, pickModel, type VehicleDraft, type VehicleErrors } from './riderVehicle';
import type { VehicleOptionsState } from './useRiderVehicleOptions';

/** จำนวนรุ่นที่แสดงก่อนกด "ดูรุ่นอื่น" */
const MODELS_SHOWN = 6;

export interface VehicleFieldProps {
  value: VehicleDraft;
  options: RiderVehicleOptions | null;
  errors: VehicleErrors;
  onChange: (patch: Partial<VehicleDraft>) => void;
  disabled?: boolean;
}

const Label: React.FC<{ text: string; required?: boolean }> = ({ text, required }) => {
  const { colors } = useTheme();
  return (
    <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>
      {text}
      {required ? <Text style={{ color: colors.danger }}> *</Text> : null}
    </Text>
  );
};

const ErrorText: React.FC<{ text?: string }> = ({ text }) => {
  const { colors } = useTheme();
  if (!text) return null;
  return (
    <View style={styles.error}>
      <Icon name="warning-circle" size={14} color={colors.danger} weight="fill" />
      <Text style={[typography.caption, styles.flex, { color: colors.danger }]}>{text}</Text>
    </View>
  );
};

const Choices: React.FC<{
  items: Array<{ value: string; label: string }>;
  selected: string;
  onPick: (value: string) => void;
  disabled?: boolean;
}> = ({ items, selected, onPick, disabled }) => (
  <View style={styles.chips}>
    {items.map((item) => (
      <Chip
        key={item.value}
        label={item.label}
        size="sm"
        tone="gold"
        selected={selected === item.value}
        disabled={disabled}
        onPress={() => {
          selectionHaptic();
          onPick(item.value);
        }}
      />
    ))}
  </View>
);

export const VehiclePlateField: React.FC<VehicleFieldProps> = ({ value, errors, onChange, disabled }) => (
  <Field
    label="ทะเบียนรถ"
    required
    value={value.vehicle_plate}
    onChangeText={(t) => onChange({ vehicle_plate: t })}
    placeholder="เช่น 1กข 1234"
    maxLength={20}
    editable={!disabled}
    error={errors.vehicle_plate}
  />
);

/** ยี่ห้อ/รุ่น — แตะรุ่นยอดนิยมแล้วช่วยกรอกเครื่องยนต์ ซีซี และเชื้อเพลิงให้ */
export const VehicleBrandField: React.FC<VehicleFieldProps> = ({ value, options, errors, onChange, disabled }) => {
  const { colors } = useTheme();
  const [showAll, setShowAll] = useState(false);
  const models = options?.types[value.vehicle_type]?.models ?? [];
  const matched = matchModels(models, value.vehicle_brand);
  const shown = showAll ? matched : matched.slice(0, MODELS_SHOWN);

  return (
    <View>
      <Field
        label="ยี่ห้อ/รุ่น"
        value={value.vehicle_brand}
        onChangeText={(t) => onChange({ vehicle_brand: t })}
        placeholder="เช่น Honda Wave110i"
        maxLength={50}
        editable={!disabled}
        error={errors.vehicle_brand}
      />
      {shown.length > 0 && (
        <>
          <Text style={[typography.caption, styles.hint, { color: colors.textMuted }]}>
            แตะรุ่นของคุณ ระบบช่วยกรอกข้อมูลเครื่องยนต์ให้ แล้วตรวจให้ตรงเล่มทะเบียนอีกครั้ง
          </Text>
          <Choices
            items={shown.map((m) => ({ value: m.name, label: m.name }))}
            selected={value.vehicle_brand}
            disabled={disabled}
            onPick={(name) => {
              const model = models.find((m) => m.name === name);
              if (model) onChange(pickModel(model));
            }}
          />
          {matched.length > MODELS_SHOWN && (
            <Button3D
              title={showAll ? 'ย่อรายการ' : `ดูรุ่นอื่นอีก ${matched.length - MODELS_SHOWN} รุ่น`}
              size="sm"
              variant="ghost"
              onPress={() => setShowAll((v) => !v)}
              style={styles.more}
            />
          )}
        </>
      )}
    </View>
  );
};

export const VehicleColorField: React.FC<VehicleFieldProps> = ({ value, options, errors, onChange, disabled }) => (
  <View>
    <Field
      label="สีรถ"
      value={value.vehicle_color}
      onChangeText={(t) => onChange({ vehicle_color: t })}
      placeholder="เช่น แดง"
      maxLength={30}
      editable={!disabled}
      error={errors.vehicle_color}
    />
    {!!options && (
      <View style={styles.hint}>
        <Choices
          items={options.colors.map((c) => ({ value: c, label: c }))}
          selected={value.vehicle_color}
          disabled={disabled}
          onPick={(color) => onChange({ vehicle_color: color })}
        />
      </View>
    )}
  </View>
);

/** เครื่องยนต์ → ขนาด (ซีซี/กิโลวัตต์) → เชื้อเพลิงที่เติมได้ */
export const VehicleEngineFields: React.FC<VehicleFieldProps & { state: VehicleOptionsState; onRetry: () => void }> = ({
  value,
  options,
  errors,
  onChange,
  disabled,
  state,
  onRetry,
}) => {
  const { colors } = useTheme();

  if (state === 'error') {
    return (
      <View>
        <ErrorText text="โหลดตัวเลือกเครื่องยนต์และเชื้อเพลิงไม่สำเร็จ" />
        <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={onRetry} style={styles.more} />
      </View>
    );
  }

  const type = options?.types[value.vehicle_type];
  if (!type?.motor) return null;

  const electric = value.vehicle_engine_type === 'electric';
  const fuels = fuelsFor(type, value.vehicle_engine_type);

  return (
    <View>
      <Label text="ประเภทเครื่องยนต์" required />
      <Choices
        items={type.engines}
        selected={value.vehicle_engine_type}
        disabled={disabled}
        onPick={(engine) => onChange(pickEngine(value, type, engine))}
      />
      <ErrorText text={errors.vehicle_engine_type} />

      {electric ? (
        <Field
          label="กำลังมอเตอร์ (กิโลวัตต์)"
          required
          value={value.vehicle_motor_kw}
          onChangeText={(t) => onChange({ vehicle_motor_kw: t.replace(/[^0-9.]/g, '').slice(0, 6) })}
          keyboardType="decimal-pad"
          placeholder="เช่น 3"
          editable={!disabled}
          error={errors.vehicle_motor_kw}
        />
      ) : (
        <>
          <Field
            label="ขนาดเครื่องยนต์ (ซีซี)"
            required
            value={value.vehicle_engine_cc}
            onChangeText={(t) => onChange({ vehicle_engine_cc: t.replace(/\D/g, '').slice(0, 4) })}
            keyboardType="number-pad"
            placeholder="เช่น 125"
            editable={!disabled}
            error={errors.vehicle_engine_cc}
          />
          <View style={styles.hint}>
            <Choices
              items={type.cc_choices.map((cc) => ({ value: String(cc), label: cc.toLocaleString('th-TH') }))}
              selected={value.vehicle_engine_cc}
              disabled={disabled}
              onPick={(cc) => onChange({ vehicle_engine_cc: cc })}
            />
          </View>
        </>
      )}

      <Label text="เชื้อเพลิงที่เติมประจำ" required />
      {fuels.length > 0 ? (
        <Choices items={fuels} selected={value.vehicle_fuel_type} disabled={disabled} onPick={(fuel) => onChange({ vehicle_fuel_type: fuel })} />
      ) : (
        <Text style={[typography.caption, { color: colors.textMuted }]}>เลือกประเภทเครื่องยนต์ก่อน</Text>
      )}
      <ErrorText text={errors.vehicle_fuel_type} />
    </View>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  label: {
    marginTop: spacing.lg,
    marginBottom: spacing.xs,
    fontWeight: '600',
  },
  chips: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
  },
  hint: {
    marginTop: spacing.xs,
    marginBottom: spacing.xs,
  },
  more: {
    alignSelf: 'flex-start',
    marginTop: spacing.xs,
  },
  error: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 5,
    marginTop: spacing.xs,
  },
});
