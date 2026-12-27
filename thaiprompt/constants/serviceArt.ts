/**
 * ภาพไอคอน 3D ของหมวดบริการ (ชุดเดียวกับ brand/icons — ครีม-ทอง พื้นโปร่ง, ChatGPT 2026-11-21)
 *
 * เลือกจาก "ชื่อหมวด" เพราะ server ส่ง icon เป็นอีโมจิ/ชื่อ FontAwesome ที่ไม่ตรงชุดแอป
 * ลำดับใน SERVICE_ART_RULES สำคัญ: คำที่เจาะจงกว่าต้องมาก่อน
 *   - "ซ่อมเครื่องใช้ไฟฟ้า" ต้องเจอ appliance ก่อน electric (มีคำว่า "ไฟ")
 *   - "ล้างรถ" ต้องเจอ carwash ก่อน ride (มีคำว่า "รถ")
 *   - "สอนฟิตเนส" ต้องเจอ fitness ก่อน tutor (มีคำว่า "สอน")
 *   - handyman (ช่าง/ซ่อม) อยู่ท้าย ๆ เพราะหลายหมวดขึ้นต้นด้วย "ช่าง"
 * ไม่ตรงข้อไหนเลย = other (กระดิ่งบริการ)
 *
 * @example
 * serviceArtKey('ซ่อมแอร์') // 'aircon'
 * <Image source={serviceArtFor('นวดและสปา')} />
 */

import type { ImageSourcePropType } from 'react-native';

export type ServiceArtKey =
  | 'massage'
  | 'hair'
  | 'beauty'
  | 'aircon'
  | 'electric'
  | 'plumbing'
  | 'appliance'
  | 'handyman'
  | 'cleaning'
  | 'carwash'
  | 'laundry'
  | 'food-delivery'
  | 'parcel'
  | 'moving'
  | 'ride'
  | 'tutor'
  | 'fitness'
  | 'pet'
  | 'nursing'
  | 'photo'
  | 'garden'
  | 'other';

export const SERVICE_ART: Record<ServiceArtKey, ImageSourcePropType> = {
  massage: require('@/assets/images/services/massage.webp'),
  hair: require('@/assets/images/services/hair.webp'),
  beauty: require('@/assets/images/services/beauty.webp'),
  aircon: require('@/assets/images/services/aircon.webp'),
  electric: require('@/assets/images/services/electric.webp'),
  plumbing: require('@/assets/images/services/plumbing.webp'),
  appliance: require('@/assets/images/services/appliance.webp'),
  handyman: require('@/assets/images/services/handyman.webp'),
  cleaning: require('@/assets/images/services/cleaning.webp'),
  carwash: require('@/assets/images/services/carwash.webp'),
  laundry: require('@/assets/images/services/laundry.webp'),
  'food-delivery': require('@/assets/images/services/food-delivery.webp'),
  parcel: require('@/assets/images/services/parcel.webp'),
  moving: require('@/assets/images/services/moving.webp'),
  ride: require('@/assets/images/services/ride.webp'),
  tutor: require('@/assets/images/services/tutor.webp'),
  fitness: require('@/assets/images/services/fitness.webp'),
  pet: require('@/assets/images/services/pet.webp'),
  nursing: require('@/assets/images/services/nursing.webp'),
  photo: require('@/assets/images/services/photo.webp'),
  garden: require('@/assets/images/services/garden.webp'),
  other: require('@/assets/images/services/other.webp'),
};

/** กฎจับคู่ชื่อหมวด → ภาพ (ตรวจตามลำดับ · อาชีพที่ยังไม่มีภาพของตัวเองใช้ภาพที่ใกล้ที่สุด) */
export const SERVICE_ART_RULES: ReadonlyArray<readonly [RegExp, ServiceArtKey]> = [
  [/นวด|สปา|massage|spa/i, 'massage'],
  [/ตัดผม|ทำผม|ช่างผม|hair|barber/i, 'hair'],
  [/เสริมสวย|ความงาม|เล็บ|แต่งหน้า|beauty|nail|makeup/i, 'beauty'],
  [/แอร์|air\s*con/i, 'aircon'],
  [/เครื่องใช้ไฟฟ้า|appliance/i, 'appliance'],
  [/ไฟฟ้า|ช่างไฟ|electric/i, 'electric'],
  [/ประปา|plumb/i, 'plumbing'],
  [/ทำความสะอาด|แม่บ้าน|clean|maid|housekeep/i, 'cleaning'],
  [/กำจัด|ปลวก|แมลง|pest/i, 'cleaning'],
  [/ส้วม|ลอกท่อ|septic/i, 'plumbing'],
  [/ล้างรถ|car\s*wash/i, 'carwash'],
  [/รถเสีย|ซ่อมรถ|ซ่อมมอเตอร์ไซค์|roadside/i, 'handyman'],
  [/รถยก|รถสไลด์|คนขับรถ|tow/i, 'ride'],
  [/กล้องวงจรปิด|ต่อเติม|ทาสี|cctv/i, 'handyman'],
  [/เย็บ|เสื้อผ้า|tailor/i, 'laundry'],
  [/ซัก|รีด|laundry|iron/i, 'laundry'],
  [/ส่งอาหาร|อาหาร|พ่อครัว|จัดเลี้ยง|food|chef/i, 'food-delivery'],
  [/พัสดุ|parcel|courier/i, 'parcel'],
  [/ขนย้าย|ย้ายบ้าน|moving/i, 'moving'],
  [/ฟิตเนส|ออกกำลัง|fitness|gym|yoga/i, 'fitness'],
  [/สอน|ติว|ล่าม|แปล|tutor|lesson/i, 'tutor'],
  [/สัตว์|pet/i, 'pet'],
  [/พยาบาล|ผู้ป่วย|ผู้สูงอายุ|พี่เลี้ยง|nurs|caregiver/i, 'nursing'],
  [/ช่างภาพ|ถ่ายภาพ|ถ่ายรูป|photo/i, 'photo'],
  [/สวน|ต้นไม้|ไร่นา|เกษตร|garden/i, 'garden'],
  [/เรียกรถ|แท็กซี่|รถรับ|taxi|ride/i, 'ride'],
  [/ช่าง|ซ่อม|handyman|repair/i, 'handyman'],
];

/** คีย์ภาพของหมวดจากชื่อ (ไม่ตรงกฎไหน = other) */
export const serviceArtKey = (name: string | null | undefined): ServiceArtKey => {
  const n = String(name || '').trim();
  if (!n) return 'other';
  for (const [re, key] of SERVICE_ART_RULES) {
    if (re.test(n)) return key;
  }
  return 'other';
};

/** ภาพของหมวดจากชื่อ */
export const serviceArtFor = (name: string | null | undefined): ImageSourcePropType => SERVICE_ART[serviceArtKey(name)];
