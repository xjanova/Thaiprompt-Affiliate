/**
 * ภาพไอคอน 3D ของหมวดบริการ (ชุดเดียวกับ brand/icons — ครีม-ทอง พื้นโปร่ง, ChatGPT 2026-11-21 และ 2026-12-29)
 *
 * เลือกจาก "ชื่อหมวด" เพราะ server ส่ง icon เป็นอีโมจิ/ชื่อ FontAwesome ที่ไม่ตรงชุดแอป
 * ลำดับใน SERVICE_ART_RULES สำคัญ: คำที่เจาะจงกว่าต้องมาก่อน
 *   - "ซ่อมเครื่องใช้ไฟฟ้า" ต้องเจอ appliance ก่อน electric (มีคำว่า "ไฟ")
 *   - "ล้างรถ" ต้องเจอ carwash ก่อน ride (มีคำว่า "รถ")
 *   - "สอนฟิตเนส" ต้องเจอ fitness ก่อน tutor (มีคำว่า "สอน")
 *   - 24 อาชีพที่มีภาพของตัวเอง (ชุด 2026-12-29) อยู่บนสุด เพราะชื่อยาวและเจาะจงกว่าคำกว้างด้านล่าง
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
  | 'roadside-assist'
  | 'tow-truck'
  | 'car-mechanic'
  | 'motorcycle-mechanic'
  | 'locksmith'
  | 'computer-it'
  | 'cctv-internet'
  | 'renovation'
  | 'welding-glass'
  | 'pest-control'
  | 'septic-tank'
  | 'home-inspection'
  | 'farm-work'
  | 'makeup-artist'
  | 'babysitter'
  | 'event-staff'
  | 'chef-catering'
  | 'tailor'
  | 'translator'
  | 'driver'
  | 'gas-water'
  | 'scrap-buyer'
  | 'design-media'
  | 'accounting-tax'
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
  'roadside-assist': require('@/assets/images/services/roadside-assist.webp'),
  'tow-truck': require('@/assets/images/services/tow-truck.webp'),
  'car-mechanic': require('@/assets/images/services/car-mechanic.webp'),
  'motorcycle-mechanic': require('@/assets/images/services/motorcycle-mechanic.webp'),
  locksmith: require('@/assets/images/services/locksmith.webp'),
  'computer-it': require('@/assets/images/services/computer-it.webp'),
  'cctv-internet': require('@/assets/images/services/cctv-internet.webp'),
  renovation: require('@/assets/images/services/renovation.webp'),
  'welding-glass': require('@/assets/images/services/welding-glass.webp'),
  'pest-control': require('@/assets/images/services/pest-control.webp'),
  'septic-tank': require('@/assets/images/services/septic-tank.webp'),
  'home-inspection': require('@/assets/images/services/home-inspection.webp'),
  'farm-work': require('@/assets/images/services/farm-work.webp'),
  'makeup-artist': require('@/assets/images/services/makeup-artist.webp'),
  babysitter: require('@/assets/images/services/babysitter.webp'),
  'event-staff': require('@/assets/images/services/event-staff.webp'),
  'chef-catering': require('@/assets/images/services/chef-catering.webp'),
  tailor: require('@/assets/images/services/tailor.webp'),
  translator: require('@/assets/images/services/translator.webp'),
  driver: require('@/assets/images/services/driver.webp'),
  'gas-water': require('@/assets/images/services/gas-water.webp'),
  'scrap-buyer': require('@/assets/images/services/scrap-buyer.webp'),
  'design-media': require('@/assets/images/services/design-media.webp'),
  'accounting-tax': require('@/assets/images/services/accounting-tax.webp'),
  other: require('@/assets/images/services/other.webp'),
};

/** กฎจับคู่ชื่อหมวด → ภาพ (ตรวจตามลำดับ · อาชีพที่ยังไม่มีภาพของตัวเองใช้ภาพที่ใกล้ที่สุด) */
export const SERVICE_ART_RULES: ReadonlyArray<readonly [RegExp, ServiceArtKey]> = [
  [/รถเสีย|roadside/i, 'roadside-assist'],
  [/รถยก|รถสไลด์|\btow/i, 'tow-truck'],
  [/ซ่อมรถยนต์|ช่างรถยนต์|car\s*mechanic/i, 'car-mechanic'],
  [/ซ่อมมอเตอร์ไซค์|ซ่อมจักรยานยนต์|motorcycle\s*mechanic/i, 'motorcycle-mechanic'],
  [/กุญแจ|locksmith/i, 'locksmith'],
  [/ซ่อมคอม|คอมพิวเตอร์|ซ่อมมือถือ|computer/i, 'computer-it'],
  [/กล้องวงจรปิด|ไวไฟ|cctv|wi-?fi/i, 'cctv-internet'],
  [/ตรวจบ้าน|home\s*inspect/i, 'home-inspection'],
  [/ต่อเติม|ทาสี|กระเบื้อง|renovat/i, 'renovation'],
  [/ช่างเหล็ก|อลูมิเนียม|กระจก|weld/i, 'welding-glass'],
  [/กำจัด|ปลวก|แมลง|pest/i, 'pest-control'],
  [/ส้วม|ลอกท่อ|septic/i, 'septic-tank'],
  [/ไร่นา|เกษตร|\bfarm/i, 'farm-work'],
  [/แต่งหน้า|makeup/i, 'makeup-artist'],
  [/พี่เลี้ยงเด็ก|babysit|nanny/i, 'babysitter'],
  [/พิธีกร|ดนตรี|เครื่องเสียง|event/i, 'event-staff'],
  [/พ่อครัว|แม่ครัว|จัดเลี้ยง|chef|catering/i, 'chef-catering'],
  [/ตัดเย็บ|เย็บผ้า|tailor/i, 'tailor'],
  [/ล่าม|แปลเอกสาร|แปลภาษา|translat|interpret/i, 'translator'],
  [/คนขับรถ|driver/i, 'driver'],
  [/แก๊ส|น้ำดื่ม/i, 'gas-water'],
  [/ของเก่า|scrap/i, 'scrap-buyer'],
  [/ออกแบบ|ตัดต่อ|graphic\s*design/i, 'design-media'],
  [/บัญชี|ภาษี|account/i, 'accounting-tax'],
  [/นวด|สปา|massage|spa/i, 'massage'],
  [/ตัดผม|ทำผม|ช่างผม|hair|barber/i, 'hair'],
  [/เสริมสวย|ความงาม|เล็บ|beauty|nail/i, 'beauty'],
  [/แอร์|air\s*con/i, 'aircon'],
  [/เครื่องใช้ไฟฟ้า|appliance/i, 'appliance'],
  [/ไฟฟ้า|ช่างไฟ|electric/i, 'electric'],
  [/ประปา|plumb/i, 'plumbing'],
  [/ทำความสะอาด|แม่บ้าน|clean|maid|housekeep/i, 'cleaning'],
  [/ล้างรถ|car\s*wash/i, 'carwash'],
  [/ซ่อมรถ/i, 'car-mechanic'],
  [/เย็บ|เสื้อผ้า/i, 'tailor'],
  [/ซัก|รีด|laundry|iron/i, 'laundry'],
  [/ส่งอาหาร|อาหาร|food/i, 'food-delivery'],
  [/พัสดุ|parcel|courier/i, 'parcel'],
  [/ขนย้าย|ย้ายบ้าน|moving/i, 'moving'],
  [/ฟิตเนส|ออกกำลัง|fitness|gym|yoga/i, 'fitness'],
  [/สอน|ติว|tutor|lesson/i, 'tutor'],
  [/สัตว์|pet/i, 'pet'],
  [/พยาบาล|ผู้ป่วย|ผู้สูงอายุ|nurs|caregiver/i, 'nursing'],
  [/ช่างภาพ|ถ่ายภาพ|ถ่ายรูป|photo/i, 'photo'],
  [/สวน|ต้นไม้|garden/i, 'garden'],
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
