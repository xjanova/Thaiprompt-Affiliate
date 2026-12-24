/**
 * ตรวจว่าเครื่องนี้พร้อมให้แจ้งเตือนสำคัญดังไหม (ส่วนคำนวณล้วน ไม่แตะ native — ทดสอบได้)
 *
 * ใช้คู่กับ AlertHealthBanner (หน้าร้าน / หน้าไรเดอร์ / หน้าตั้งค่าแจ้งเตือน)
 */

import { ALARM_KEYS, type AlarmKey } from '@/constants/voiceAlerts';

/** บทบาทของผู้ใช้ในหน้านั้น — ใช้เลือกว่าต้องตรวจช่องแจ้งเตือนไหนบ้าง */
export type AlertRole = 'shop' | 'rider';

/** ระดับความสำคัญของช่อง (ค่าเดียวกับ AndroidImportance ของ expo-notifications: 2 = ปิด, 4 = เงียบ, 5 = ปกติ, 6 = สูง, 7 = สูงสุด) */
export const IMPORTANCE_NONE = 2;
export const IMPORTANCE_DEFAULT = 5;
export const IMPORTANCE_HIGH = 6;

/** สภาพช่องแจ้งเตือนสำคัญหนึ่งช่อง ตามที่ Android ตอบมาจริง (ผู้ใช้อาจปรับเองในตั้งค่าเครื่อง) */
export interface AlarmChannelState {
  key: AlarmKey;
  /** false = ยังไม่มีช่องนี้ในเครื่อง */
  exists: boolean;
  importance: number;
  /** false = ผู้ใช้เลือก "ไม่มีเสียง" ให้ช่องนี้ */
  hasSound: boolean;
  /** true = ช่องนี้ดังทะลุโหมดห้ามรบกวนได้ */
  bypassDnd: boolean;
}

export interface AlertHealthSnapshot {
  platform: 'android' | 'ios' | 'other';
  permissionGranted: boolean;
  /** false = ผู้ใช้เคยปฏิเสธถาวร ต้องไปเปิดในตั้งค่าเครื่อง */
  canAskAgain: boolean;
  /** เซิร์ฟเวอร์รู้จักเครื่องนี้แล้ว (null = กำลังเชื่อมต่ออยู่ ยังตอบไม่ได้) */
  tokenRegistered: boolean | null;
  /** กลุ่ม "แจ้งเตือนสำคัญ" ถูกปิดทั้งกลุ่ม */
  groupBlocked: boolean;
  channels: AlarmChannelState[];
}

export type AlertIssueKind = 'permission' | 'channel' | 'token' | 'dnd';

export interface AlertIssue {
  kind: AlertIssueKind;
  title: string;
  detail: string;
  /** ข้อความบนปุ่มแก้ */
  action: string;
  /** ช่องแรกที่ต้องแก้ (kind = channel / dnd) */
  channelKey?: AlarmKey;
}

/** ช่องสำคัญที่แต่ละบทบาทต้องมี */
export const alarmKeysForRole = (role: AlertRole): AlarmKey[] =>
  ALARM_KEYS.filter((key) => key.startsWith(role === 'shop' ? 'seller_' : 'rider_'));

/** ช่องนี้จะดังและเด้งบนจอไหม */
const isChannelOk = (channel: AlarmChannelState): boolean =>
  channel.exists && channel.hasSound && channel.importance >= IMPORTANCE_HIGH;

/**
 * รายการสิ่งที่ทำให้แจ้งเตือนสำคัญไม่ดัง เรียงจากร้ายแรงสุด (ว่าง = พร้อม)
 *
 * ปิดสิทธิ์แจ้งเตือนอยู่ = บอกเรื่องเดียวก่อน เพราะเรื่องอื่นยังตรวจไม่ได้จริงจนกว่าจะเปิด
 */
export const alertIssues = (snapshot: AlertHealthSnapshot, role: AlertRole): AlertIssue[] => {
  if (snapshot.platform === 'other') return [];

  if (!snapshot.permissionGranted) {
    return [
      {
        kind: 'permission',
        title: 'ปิดแจ้งเตือนอยู่',
        detail: role === 'shop' ? 'มีออเดอร์เข้ามา ร้านจะไม่รู้เลย' : 'มีงานเข้ามา คุณจะไม่รู้เลย',
        action: snapshot.canAskAgain ? 'เปิดแจ้งเตือน' : 'เปิดในตั้งค่าเครื่อง',
      },
    ];
  }

  const issues: AlertIssue[] = [];
  const keys = alarmKeysForRole(role);
  const channels = snapshot.channels.filter((c) => keys.includes(c.key));

  if (snapshot.platform === 'android') {
    const broken = channels.find((c) => !isChannelOk(c));
    if (snapshot.groupBlocked || broken) {
      const silent = snapshot.groupBlocked || !broken || !broken.hasSound || broken.importance < IMPORTANCE_DEFAULT;
      issues.push({
        kind: 'channel',
        title: silent ? 'เสียงแจ้งเตือนถูกปิดในเครื่อง' : 'แจ้งเตือนถูกลดความสำคัญ',
        detail: silent ? 'แตะแก้ไข แล้วเปิดเสียงของช่องนี้' : 'แตะแก้ไข แล้วเลือกให้เด้งบนหน้าจอ',
        action: 'แก้ไข',
        channelKey: broken?.key ?? keys[0],
      });
    }
  }

  if (snapshot.tokenRegistered === false) {
    issues.push({
      kind: 'token',
      title: 'เครื่องนี้ยังไม่ได้เชื่อมกับระบบแจ้งเตือน',
      detail: 'ต่อเน็ตแล้วแตะเชื่อมต่อใหม่',
      action: 'เชื่อมต่อใหม่',
    });
  }

  if (snapshot.platform === 'android') {
    // ช่องที่เสียอยู่แล้วบอกไปข้างบน — ตรงนี้ดูเฉพาะช่องที่ดังปกติแต่ยังไม่ทะลุโหมดห้ามรบกวน
    const blockedByDnd = channels.find((c) => isChannelOk(c) && !c.bypassDnd);
    if (blockedByDnd) {
      issues.push({
        kind: 'dnd',
        title: 'โหมดห้ามรบกวนอาจปิดเสียงนี้',
        detail: 'อนุญาตให้ Thai Prompt APP ดังได้แม้เปิดโหมดห้ามรบกวน',
        action: 'อนุญาต',
        channelKey: blockedByDnd.key,
      });
    }
  }

  return issues;
};

// =====================================================
// คำแนะนำแบตเตอรี่ตามยี่ห้อ
// =====================================================

export interface BatteryHint {
  brand: string;
  steps: string;
}

/**
 * มือถือบางยี่ห้อปิดแอปเบื้องหลังเองเพื่อประหยัดแบต ทำให้แจ้งเตือนมาช้าหรือไม่มา
 * ชื่อเมนูต่างกันตามรุ่น จึงบอกเป็นแนวทางสั้นๆ
 */
const BATTERY_HINTS: Array<{ match: RegExp; brand: string; steps: string }> = [
  { match: /realme/, brand: 'Realme', steps: 'ตั้งค่า > แบตเตอรี่ > Thai Prompt APP > อนุญาตให้ทำงานเบื้องหลัง และเปิดอัตโนมัติ' },
  { match: /oppo|oneplus/, brand: 'Oppo', steps: 'ตั้งค่า > แบตเตอรี่ > Thai Prompt APP > อนุญาตให้ทำงานเบื้องหลัง และเปิดอัตโนมัติ' },
  { match: /vivo|iqoo/, brand: 'Vivo', steps: 'ตั้งค่า > แบตเตอรี่ > ใช้พลังงานเบื้องหลังสูง > เปิดให้ Thai Prompt APP' },
  { match: /xiaomi|redmi|poco/, brand: 'Xiaomi', steps: 'ตั้งค่า > แอป > Thai Prompt APP > เปิดอัตโนมัติ และตั้งประหยัดแบตเป็น "ไม่จำกัด"' },
  { match: /samsung/, brand: 'Samsung', steps: 'ตั้งค่า > แอป > Thai Prompt APP > แบตเตอรี่ > เลือก "ไม่จำกัด"' },
  { match: /huawei|honor/, brand: 'Huawei', steps: 'ตั้งค่า > แบตเตอรี่ > เปิดแอป > Thai Prompt APP > จัดการเอง แล้วเปิดให้ครบทุกข้อ' },
];

/** คำแนะนำแบตเตอรี่ของเครื่องนี้ (null = ยี่ห้อที่ไม่ต้องตั้งอะไรเพิ่ม) */
export const batteryHintFor = (brand?: string | null, manufacturer?: string | null): BatteryHint | null => {
  // ดูยี่ห้อก่อนผู้ผลิต: Realme/Redmi บางรุ่นแจ้งผู้ผลิตเป็น Oppo/Xiaomi
  for (const name of [brand, manufacturer]) {
    const text = (name || '').toLowerCase();
    if (!text) continue;
    const hit = BATTERY_HINTS.find((hint) => hint.match.test(text));
    if (hit) return { brand: hit.brand, steps: hit.steps };
  }
  return null;
};
