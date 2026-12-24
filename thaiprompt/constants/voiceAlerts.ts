/**
 * 🔊 เสียงแจ้งเตือน "น้องพร้อม" (คลิปอัดสำเร็จ ฝังในแอป)
 *
 * แต่ละคลิป = ช่องแจ้งเตือน Android `np_{key}` ที่ผูกไฟล์ `np_{key}.wav` (assets/sounds — app.json ฝังให้ตอน build)
 * เซิร์ฟเวอร์ส่ง push ที่มี data.voice = key → เลือกช่องนี้ให้เฉพาะเครื่องแอปรุ่นใหม่ที่เปิดเสียงไว้
 * ต้องตรงกับ app/Support/NongPromptVoice.php ฝั่งเซิร์ฟเวอร์ (ลำดับเดียวกัน — มี test ตรวจ)
 *
 * ⚠️ Android แก้เสียงของช่องที่สร้างไปแล้วไม่ได้ — เปลี่ยนไฟล์เสียง = ต้องเปลี่ยนชื่อช่อง/ไฟล์ใหม่
 */

export type VoiceAlertRole = 'seller' | 'buyer' | 'rider';

export interface VoiceAlertClip {
  key: string;
  role: VoiceAlertRole;
  /** ชื่อช่องแจ้งเตือน (ผู้ใช้เห็นในตั้งค่า Android) */
  name: string;
  /** บทพูดของน้องพร้อม (แสดงในหน้าตั้งค่าเสียง) */
  text: string;
}

export const VOICE_ALERT_CLIPS: VoiceAlertClip[] = [
  { key: 'seller_new_order', role: 'seller', name: 'ร้าน: ออเดอร์ใหม่', text: 'ติ๊งต่อง! มีออเดอร์ใหม่เข้ามาแล้วค่ะ รีบกดรับออเดอร์เลยนะคะ' },
  { key: 'seller_order_reminder', role: 'seller', name: 'ร้าน: เตือนออเดอร์ที่ยังไม่รับ', text: 'ออเดอร์ยังรอร้านกดรับอยู่นะคะ ลูกค้ากำลังรออยู่ค่ะ' },
  { key: 'seller_order_urgent', role: 'seller', name: 'ร้าน: ออเดอร์ใกล้หมดเวลารับ', text: 'ด่วนเลยค่ะ! ออเดอร์ใกล้หมดเวลาแล้ว กดรับตอนนี้เลยนะคะ' },
  { key: 'seller_rider_coming', role: 'seller', name: 'ร้าน: ได้ไรเดอร์แล้ว', text: 'ได้ไรเดอร์แล้วค่ะ กำลังมารับของที่ร้าน เตรียมของให้พร้อมนะคะ' },
  { key: 'seller_rider_near', role: 'seller', name: 'ร้าน: ไรเดอร์ใกล้ถึงร้าน', text: 'ไรเดอร์ใกล้ถึงร้านแล้วค่ะ แพ็กของให้พร้อมส่งได้เลยนะคะ' },
  { key: 'seller_rider_arrived', role: 'seller', name: 'ร้าน: ไรเดอร์ถึงร้านแล้ว', text: 'ไรเดอร์มาถึงร้านแล้วค่ะ ส่งของให้ไรเดอร์ได้เลยนะคะ' },
  { key: 'buyer_shop_accepted', role: 'buyer', name: 'ผู้ซื้อ: ร้านรับออเดอร์แล้ว', text: 'ร้านรับออเดอร์แล้วค่ะ กำลังเตรียมของให้นะคะ' },
  { key: 'buyer_shop_slow', role: 'buyer', name: 'ผู้ซื้อ: ร้านยังไม่รับออเดอร์', text: 'ร้านยังไม่ได้กดรับออเดอร์นะคะ น้องพร้อมกำลังตามร้านให้อยู่ค่ะ' },
  { key: 'buyer_shop_timeout', role: 'buyer', name: 'ผู้ซื้อ: ร้านไม่รับออเดอร์ตามเวลา', text: 'ขอโทษนะคะ ร้านยังไม่รับออเดอร์ภายในเวลาที่กำหนด เปิดแอปเพื่อเลือกรอต่อ หรือยกเลิกได้เลยค่ะ' },
  { key: 'buyer_rider_assigned', role: 'buyer', name: 'ผู้ซื้อ: ได้ไรเดอร์แล้ว', text: 'ได้ไรเดอร์แล้วค่ะ กำลังไปรับของที่ร้านให้นะคะ' },
  { key: 'buyer_rider_picked_up', role: 'buyer', name: 'ผู้ซื้อ: ไรเดอร์รับของแล้ว', text: 'ไรเดอร์รับของแล้ว กำลังเดินทางไปส่งให้นะคะ' },
  { key: 'buyer_rider_near', role: 'buyer', name: 'ผู้ซื้อ: ไรเดอร์ใกล้ถึง', text: 'ไรเดอร์ใกล้ถึงแล้วค่ะ เตรียมตัวออกไปรับของได้เลยนะคะ' },
  { key: 'buyer_rider_arrived', role: 'buyer', name: 'ผู้ซื้อ: ไรเดอร์มาถึงแล้ว', text: 'ไรเดอร์มาถึงแล้วค่ะ ออกไปรับของได้เลยนะคะ' },
  { key: 'buyer_handover_ready', role: 'buyer', name: 'ผู้ซื้อ: สแกนรับของ / บอกรหัส', text: 'ไรเดอร์มาถึงแล้วค่ะ เปิดแอปสแกนคิวอาร์ของไรเดอร์ หรือบอกรหัสหกหลักให้ไรเดอร์ เพื่อยืนยันรับของได้เลยค่ะ' },
  { key: 'buyer_delivered', role: 'buyer', name: 'ผู้ซื้อ: ส่งของถึงแล้ว', text: 'ส่งของถึงแล้วค่ะ ขอบคุณที่อุดหนุนนะคะ' },
  { key: 'rider_new_job', role: 'rider', name: 'ไรเดอร์: งานใหม่', text: 'มีงานส่งใหม่ใกล้คุณค่ะ รีบกดรับงานก่อนนะคะ' },
  { key: 'rider_near_shop', role: 'rider', name: 'ไรเดอร์: ใกล้ถึงร้าน', text: 'ใกล้ถึงร้านแล้วค่ะ เตรียมรับของจากร้านนะคะ' },
  { key: 'rider_near_customer', role: 'rider', name: 'ไรเดอร์: ใกล้ถึงจุดส่ง', text: 'ใกล้ถึงจุดส่งแล้วค่ะ โทรหาลูกค้า แล้วเตรียมส่งของได้เลยนะคะ' },
  { key: 'rider_handover_ready', role: 'rider', name: 'ไรเดอร์: เตรียมปิดงานด้วยรหัส', text: 'ใกล้ถึงจุดส่งแล้วค่ะ ให้ลูกค้าสแกนคิวอาร์ หรือขอรหัสหกหลักจากลูกค้าเพื่อปิดงานนะคะ' },
];

/** ช่องแจ้งเตือน Android ของคลิป */
export const voiceChannelId = (key: string): string => `np_${key}`;

/** ไฟล์เสียงของคลิป (ชื่อเดียวกันทั้ง Android res/raw และ iOS bundle) */
export const voiceSoundFile = (key: string): string => `np_${key}.wav`;

/** กลุ่มช่องแจ้งเตือนในหน้าตั้งค่า Android */
export const VOICE_CHANNEL_GROUP = 'nongprom_voice';

export const VOICE_ROLE_LABEL: Record<VoiceAlertRole, string> = {
  seller: 'สำหรับร้านค้า',
  buyer: 'สำหรับผู้ซื้อ',
  rider: 'สำหรับไรเดอร์',
};

// =====================================================
// 🚨 แจ้งเตือนสำคัญ (ดังแม้ปิดเสียง)
// =====================================================

/**
 * คลิปที่ต้องดังเสมอ แม้เครื่องปิดเสียง/สั่นอยู่ — ใช้ช่อง Android `al_{key}` ที่เล่นผ่าน "เสียงปลุก" ของเครื่อง
 * ต้องตรงกับ NongPromptVoice::ALARM_KEYS ฝั่งเซิร์ฟเวอร์ (มี test ตรวจ)
 * แยกเป็นช่องใหม่ เพราะ Android ไม่ยอมให้แก้ชนิดเสียงของช่อง np_ ที่สร้างไปแล้ว
 */
export const ALARM_KEYS = [
  'seller_new_order',
  'seller_order_reminder',
  'seller_order_urgent',
  'seller_rider_near',
  'seller_rider_arrived',
  'rider_new_job',
] as const;

export type AlarmKey = (typeof ALARM_KEYS)[number];

/** แอปรุ่นแรกที่มีช่อง al_ (ต้องตรงกับ NongPromptVoice::ALARM_MIN_APP_VERSION) */
export const ALARM_MIN_APP_VERSION = '3.403.0';

/** ช่องแจ้งเตือนสำคัญของคลิป */
export const alarmChannelId = (key: AlarmKey): string => `al_${key}`;

/** กลุ่มช่องแจ้งเตือนสำคัญในหน้าตั้งค่า Android */
export const ALARM_CHANNEL_GROUP = 'nongprom_alarm';
export const ALARM_CHANNEL_GROUP_NAME = 'แจ้งเตือนสำคัญ (ดังแม้ปิดเสียง)';

export const isAlarmKey = (key: unknown): key is AlarmKey =>
  typeof key === 'string' && (ALARM_KEYS as readonly string[]).includes(key);
