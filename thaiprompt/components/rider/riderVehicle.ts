/**
 * ข้อมูลรถไรเดอร์ (ล้วนๆ ไม่มี UI) — ใช้ร่วมกันระหว่างใบสมัครและหน้าตั้งค่า
 *
 * ตัวเลือก (เครื่องยนต์ → เชื้อเพลิง → ช่วงซีซี · รุ่นยอดนิยม) มาจาก server: GET /rider/vehicle-options
 * แอปไม่เก็บรายการเอง · server รุ่นเก่าไม่มี endpoint นี้ → ไม่แสดงช่องเครื่องยนต์ และไม่ส่งไป
 */

import type {
  RequestedVehicle,
  RiderStatus,
  RiderVehicleModel,
  RiderVehicleOptions,
  RiderVehicleSpecBody,
  RiderVehicleType,
  RiderVehicleTypeOptions,
} from '@/services/api/riderApi';
import { VEHICLES } from './riderHelpers';

export interface VehicleDraft {
  vehicle_type: RiderVehicleType;
  vehicle_plate: string;
  vehicle_brand: string;
  vehicle_color: string;
  vehicle_engine_type: string;
  vehicle_engine_cc: string;
  vehicle_motor_kw: string;
  vehicle_fuel_type: string;
}

export type VehicleErrors = Partial<Record<keyof VehicleDraft, string>>;

/** ทะเบียนไทย: 1กก 1234 · กก 1234 · 70-1234 (ต่อท้ายจังหวัดได้) — กฎเดียวกับ VehicleSpec::PLATE_REGEX */
const PLATE_REGEX = /^(\d{0,2}[ก-ฮ]{1,3}|\d{2,3})[\s-]?\d{1,4}(\s*[ก-๙][ก-๙.\s]*)?$/;

export const vehicleNeedsPlate = (type: RiderVehicleType): boolean => VEHICLES.find((v) => v.value === type)?.needsPlate ?? false;

export const vehicleDraftFrom = (r?: RequestedVehicle | null): VehicleDraft => ({
  vehicle_type: r?.vehicle_type || 'motorcycle',
  vehicle_plate: r?.vehicle_plate || '',
  vehicle_brand: r?.vehicle_brand || '',
  vehicle_color: r?.vehicle_color || '',
  vehicle_engine_type: r?.vehicle_engine_type || '',
  vehicle_engine_cc: r?.vehicle_engine_cc ? String(r.vehicle_engine_cc) : '',
  vehicle_motor_kw: r?.vehicle_motor_kw ? String(r.vehicle_motor_kw) : '',
  vehicle_fuel_type: r?.vehicle_fuel_type || '',
});

/** ข้อมูลรถที่ส่งขอเปลี่ยนไว้และยังรอแอดมินอนุมัติ (ไม่มีคำขอรออยู่ = null) */
export const pendingVehicle = (r?: RiderStatus | null): RequestedVehicle | null =>
  r?.vehicle_request?.status === 'pending' ? (r.vehicle_request.requested ?? null) : null;

/** ค่าที่แสดงในฟอร์มตั้งค่า: มีคำขอรออนุมัติ → ค่าที่ส่งไว้ ไม่ใช่คันเดิม (ไม่งั้นดูเหมือนบันทึกไม่ติด) */
export const formVehicleFrom = (r?: RiderStatus | null): VehicleDraft => vehicleDraftFrom(pendingVehicle(r) ?? r);

/** ค่าที่ต่างกันจริง (ไม่นับช่องว่างหัวท้าย) */
export const isSameVehicle = (a: VehicleDraft, b: VehicleDraft): boolean =>
  (Object.keys(a) as Array<keyof VehicleDraft>).every((key) => a[key].trim() === b[key].trim());

/** ค่าที่ต้องให้แอดมินอนุมัติเมื่อเปลี่ยน (ยี่ห้อ/สีอย่างเดียวไม่ต้อง) — ตรงกับ VehicleSpec::GATED */
export const needsVehicleApproval = (from: VehicleDraft, to: VehicleDraft): boolean => {
  const plate = (v: string) => v.replace(/[\s-]+/g, '');
  return (
    from.vehicle_type !== to.vehicle_type ||
    plate(from.vehicle_plate) !== plate(to.vehicle_plate) ||
    from.vehicle_engine_type !== to.vehicle_engine_type ||
    from.vehicle_engine_cc !== to.vehicle_engine_cc ||
    from.vehicle_motor_kw !== to.vehicle_motor_kw ||
    from.vehicle_fuel_type !== to.vehicle_fuel_type
  );
};

/** เปลี่ยนประเภทรถ → ข้อมูลของคันเดิมใช้ไม่ได้ · กลับมาประเภทเดิม → คืนข้อมูลคันเดิมให้ */
export const changeVehicleType = (type: RiderVehicleType, original?: VehicleDraft): VehicleDraft =>
  original && original.vehicle_type === type ? { ...original } : { ...vehicleDraftFrom(null), vehicle_type: type };

const engineOf = (options: RiderVehicleTypeOptions | undefined, value: string) => options?.engines.find((e) => e.value === value);

export const fuelsFor = (options: RiderVehicleTypeOptions | undefined, engine: string) => engineOf(options, engine)?.fuels ?? [];

/** เลือกเครื่องยนต์ → เชื้อเพลิงที่เติมไม่ได้ถูกล้าง (มีแบบเดียวเลือกให้เลย) */
export const pickEngine = (draft: VehicleDraft, options: RiderVehicleTypeOptions | undefined, engine: string): Partial<VehicleDraft> => {
  const fuels = fuelsFor(options, engine);
  const keep = fuels.some((f) => f.value === draft.vehicle_fuel_type);
  return {
    vehicle_engine_type: engine,
    vehicle_fuel_type: keep ? draft.vehicle_fuel_type : fuels.length === 1 ? fuels[0].value : '',
    ...(engine === 'electric' ? { vehicle_engine_cc: '' } : { vehicle_motor_kw: '' }),
  };
};

export const pickModel = (model: RiderVehicleModel): Partial<VehicleDraft> => ({
  vehicle_brand: model.name,
  vehicle_engine_type: model.engine_type,
  vehicle_engine_cc: String(model.engine_cc),
  vehicle_motor_kw: '',
  vehicle_fuel_type: model.fuel_type,
});

/** รุ่นที่ตรงกับคำที่พิมพ์ (ว่าง หรือตรงรุ่นที่เลือกแล้ว = แสดงทั้งหมด) */
export const matchModels = (models: RiderVehicleModel[], typed: string): RiderVehicleModel[] => {
  const q = typed.trim().toLowerCase();
  if (!q || models.some((m) => m.name.toLowerCase() === q)) return models;
  const words = q.split(/\s+/);
  return models.filter((m) => words.every((w) => m.name.toLowerCase().includes(w)));
};

/**
 * ตรวจข้อมูลรถก่อนส่ง (กฎเดียวกับ VehicleSpec::rules แบบบังคับกรอกครบ)
 * options = null (server รุ่นเก่า) → ตรวจแค่ทะเบียนแบบเดิม
 */
export const validateVehicle = (d: VehicleDraft, options: RiderVehicleOptions | null): VehicleErrors => {
  const e: VehicleErrors = {};
  const type = options?.types[d.vehicle_type];
  const plate = d.vehicle_plate.trim();

  if (vehicleNeedsPlate(d.vehicle_type)) {
    if (!plate) e.vehicle_plate = 'กรุณากรอกทะเบียนรถ';
    else if (type && !PLATE_REGEX.test(plate)) e.vehicle_plate = 'ทะเบียนรถไม่ถูกต้อง เช่น 1กก 1234 หรือ กก 1234';
  }
  if (!type?.motor) return e;

  const engine = engineOf(type, d.vehicle_engine_type);
  if (!engine) {
    e.vehicle_engine_type = 'กรุณาเลือกประเภทเครื่องยนต์';
    return e;
  }
  if (!engine.fuels.some((f) => f.value === d.vehicle_fuel_type)) e.vehicle_fuel_type = 'กรุณาเลือกเชื้อเพลิงที่เติม';

  if (engine.value === 'electric') {
    const [min, max] = type.kw_range ?? [0, Infinity];
    const kw = Number(d.vehicle_motor_kw);
    if (!d.vehicle_motor_kw.trim()) e.vehicle_motor_kw = 'กรุณากรอกกำลังมอเตอร์ (กิโลวัตต์)';
    else if (!(kw >= min && kw <= max)) e.vehicle_motor_kw = `กำลังมอเตอร์ต้องอยู่ระหว่าง ${min} ถึง ${max} กิโลวัตต์`;
  } else {
    const [min, max] = type.cc_range ?? [0, Infinity];
    const cc = Number(d.vehicle_engine_cc);
    if (!d.vehicle_engine_cc.trim()) e.vehicle_engine_cc = 'กรุณากรอกขนาดเครื่องยนต์ (ซีซี)';
    else if (!(Number.isInteger(cc) && cc >= min && cc <= max)) e.vehicle_engine_cc = `ขนาดเครื่องยนต์ต้องอยู่ระหว่าง ${min} ถึง ${max} ซีซี`;
  }
  return e;
};

/**
 * ข้อมูลรถสำหรับส่ง server
 * options = null หรือ withSpecs = false → ไม่ส่งช่องเครื่องยนต์ (server คงค่าเดิมไว้)
 */
export const vehicleBody = (d: VehicleDraft, options: RiderVehicleOptions | null, withSpecs = true): RiderVehicleSpecBody => {
  const text = (v: string) => v.trim() || undefined;
  const walking = d.vehicle_type === 'walk';
  const body: RiderVehicleSpecBody = {
    vehicle_type: d.vehicle_type,
    vehicle_plate: vehicleNeedsPlate(d.vehicle_type) ? text(d.vehicle_plate) : undefined,
    vehicle_brand: walking ? undefined : text(d.vehicle_brand),
    vehicle_color: walking ? undefined : text(d.vehicle_color),
  };
  if (!withSpecs || !options?.types[d.vehicle_type]?.motor) return body;

  const electric = d.vehicle_engine_type === 'electric';
  return {
    ...body,
    vehicle_specs: 1,
    vehicle_engine_type: d.vehicle_engine_type,
    vehicle_fuel_type: d.vehicle_fuel_type,
    vehicle_engine_cc: electric ? undefined : Number(d.vehicle_engine_cc),
    vehicle_motor_kw: electric ? Number(d.vehicle_motor_kw) : undefined,
  };
};

const VEHICLE_KEYS = Object.keys(vehicleDraftFrom(null)) as Array<keyof VehicleDraft>;

/** error ราย field จาก server → ใต้ช่องที่ผิด */
export const vehicleErrorsFrom = (errors?: Record<string, string[]> | null): VehicleErrors => {
  const e: VehicleErrors = {};
  for (const key of VEHICLE_KEYS) {
    const first = errors?.[key]?.[0];
    if (first) e[key] = first;
  }
  return e;
};
