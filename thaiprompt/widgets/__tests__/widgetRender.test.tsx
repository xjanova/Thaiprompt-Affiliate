/**
 * ทดสอบวาดวิดเจ็ตทุกสถานะเป็นต้นไม้ native (buildWidgetTree) — ไม่ล้ม · ข้อความไทยครบ · ยอดเงินซ่อนได้ · ปุ่มรีเฟรช/ลิงก์ถูกต้อง
 *
 * วิดเจ็ตต้องเป็นฟังก์ชันล้วน (ห้าม hook) ไม่งั้น buildWidgetTree ล้ม — เทสต์นี้กันพลาดตอนแก้หน้าตา
 *
 * รัน: npx jest widgets/__tests__/widgetRender.test.tsx
 */

import React from 'react';
import { describe, expect, it, jest } from '@jest/globals';

// ไลบรารีวิดเจ็ตเรียก native module ตอน import — เทสต์ต้องการแค่ตัวสร้างต้นไม้ (ล้วน JS)
jest.mock('react-native/Libraries/TurboModule/TurboModuleRegistry', () => ({
  getEnforcing: () => ({}),
  get: () => null,
}));

// @ts-ignore — ไลบรารีไม่ประกาศชนิดของไฟล์ภายในนี้ (ใช้ในเทสต์เท่านั้น)
import { buildWidgetTree } from 'react-native-android-widget/lib/commonjs/api/build-widget-tree';
import { NpOrderWidget } from '../NpOrderWidget';
import { NpRiderWidget } from '../NpRiderWidget';
import type { OrderWidgetModel, RiderWidgetModel } from '../widgetModel';

type Tree = { type: string; props: any; children?: Tree[] } | string;

const walk = (tree: Tree, visit: (node: Exclude<Tree, string>) => void): void => {
  if (typeof tree === 'string') return;
  visit(tree);
  (tree.children ?? []).forEach((c) => walk(c, visit));
};

const textsOf = (tree: Tree): string[] => {
  const out: string[] = [];
  walk(tree, (n) => {
    if (n.type === 'TextWidget' && typeof n.props?.text === 'string') out.push(n.props.text);
  });
  return out;
};

const uris = (tree: Tree): string[] => {
  const out: string[] = [];
  walk(tree, (n) => {
    if (n.props?.clickAction === 'OPEN_URI' && typeof n.props?.clickActionData?.uri === 'string') out.push(n.props.clickActionData.uri);
  });
  return out;
};

const hasRefresh = (tree: Tree): boolean => {
  let found = false;
  walk(tree, (n) => {
    if (n.props?.clickAction === 'REFRESH') found = true;
  });
  return found;
};

// เวลาปัจจุบันจริง (isStale เทียบกับเวลาปัจจุบัน — ค่าคงที่ในอดีตจะถูกนับเป็นข้อมูลเก่า)
const NOW = Date.now();

const orderTree = (model: OrderWidgetModel, extra: { hide?: boolean; width?: number; cache?: boolean } = {}): Tree =>
  buildWidgetTree(<NpOrderWidget model={model} at={NOW} fromCache={!!extra.cache} hideAmounts={!!extra.hide} width={extra.width ?? 320} />) as unknown as Tree;

const riderTree = (model: RiderWidgetModel, extra: { hide?: boolean; width?: number } = {}): Tree =>
  buildWidgetTree(<NpRiderWidget model={model} at={NOW} fromCache={false} hideAmounts={!!extra.hide} width={extra.width ?? 320} />) as unknown as Tree;

const seller: OrderWidgetModel = {
  kind: 'seller',
  storeName: 'ร้านป้าแดง',
  toConfirm: 3,
  toShip: 2,
  shipping: 1,
  riderActive: 1,
  awaitingPayment: 0,
  todaySales: 12345,
};

describe('วิดเจ็ตออเดอร์', () => {
  it('ร้านค้า: ตัวเลข 3 ช่อง + ยอดขาย + ปุ่มรีเฟรช + ลิงก์กรองออเดอร์', () => {
    const t = orderTree(seller);
    const texts = textsOf(t);
    expect(texts).toEqual(expect.arrayContaining(['3', '2', '1', 'รอยืนยัน', 'รอส่ง', 'กำลังส่ง', 'ขายวันนี้ ฿12,345', 'มี 5 ออเดอร์รอจัดการ']));
    expect(hasRefresh(t)).toBe(true);
    expect(uris(t)).toEqual(
      expect.arrayContaining(['thaiprompt://merchant/orders', 'thaiprompt://merchant/orders?status=to_confirm', 'thaiprompt://merchant/orders?status=to_ship', 'thaiprompt://merchant/orders?status=shipping'])
    );
  });

  it('ซ่อนยอดเงิน: ไม่มีตัวเลขยอดขายหลุดในข้อความใดๆ', () => {
    const texts = textsOf(orderTree(seller, { hide: true })).join(' | ');
    expect(texts).toContain('฿ •••');
    expect(texts).not.toContain('12,345');
  });

  it('กะทัดรัด (แคบ): เหลือ 2 ช่อง ไม่มี "กำลังส่ง"', () => {
    const texts = textsOf(orderTree(seller, { width: 150 }));
    expect(texts).not.toContain('กำลังส่ง');
    expect(texts).toContain('รอยืนยัน');
  });

  it('ไม่มีออเดอร์ค้าง = ข้อความ "ไม่มีออเดอร์ค้าง"', () => {
    const texts = textsOf(orderTree({ ...seller, toConfirm: 0, toShip: 0 } as OrderWidgetModel));
    expect(texts).toContain('ไม่มีออเดอร์ค้าง');
  });

  it('ผู้ซื้อ: โชว์สินค้า + สถานะ · ยังไม่เคยสั่งมีข้อความชวน', () => {
    const buyer = orderTree({ kind: 'buyer', activeCount: 1, latest: { orderNumber: 'A1', statusLabel: 'กำลังจัดส่ง', itemName: 'ข้าวมันไก่', itemsCount: 2, total: 320, active: true } });
    expect(textsOf(buyer).join(' | ')).toContain('ข้าวมันไก่');
    expect(textsOf(buyer)).toContain('กำลังจัดส่ง');
    const empty = orderTree({ kind: 'buyer', activeCount: 0, latest: null });
    expect(textsOf(empty).join(' ')).toContain('ยังไม่มีออเดอร์');
  });

  it('ยังไม่ล็อกอิน / error: มีปุ่มพาไปแอป', () => {
    expect(uris(orderTree({ kind: 'logged_out' }))).toContain('thaiprompt://login');
    expect(textsOf(orderTree({ kind: 'error', message: 'เชื่อมต่อไม่ได้ แตะเพื่อลองใหม่' })).join(' ')).toContain('เชื่อมต่อไม่ได้');
  });

  it('ข้อมูลจากแคช = ติดป้าย "เก่า"', () => {
    expect(textsOf(orderTree(seller, { cache: true })).join(' ')).toContain('เก่า');
    expect(textsOf(orderTree(seller)).join(' ')).not.toContain('เก่า');
  });
});

const rider = (over: Partial<Extract<RiderWidgetModel, { kind: 'rider' }>> = {}): RiderWidgetModel => ({
  kind: 'rider',
  accountStatus: 'approved',
  accountStatusText: 'อนุมัติแล้ว',
  availability: 'online',
  availabilityText: 'ออนไลน์',
  current: null,
  availableJobs: 4,
  todayEarnings: 480,
  todayJobs: 6,
  ...over,
});

describe('วิดเจ็ตไรเดอร์', () => {
  it('ออนไลน์: สถานะ + งานว่าง + ค่าส่งวันนี้', () => {
    const texts = textsOf(riderTree(rider())).join(' | ');
    expect(texts).toContain('ออนไลน์ พร้อมรับงาน');
    expect(texts).toContain('มีงานว่างใกล้คุณ 4 งาน');
    expect(texts).toContain('ค่าส่ง ฿480');
    expect(texts).toContain('วันนี้ส่งแล้ว 6 งาน');
  });

  it('มีงานปัจจุบัน: โชว์ชื่องาน/สถานะ/ค่าส่ง และลิงก์ไปหน้าไรเดอร์', () => {
    const t = riderTree(rider({ current: { title: 'ส่งข้าวกล่อง', statusText: 'กำลังไปรับของ', fee: 35 } }));
    const texts = textsOf(t).join(' | ');
    expect(texts).toContain('กำลังส่งงาน');
    expect(texts).toContain('ส่งข้าวกล่อง');
    expect(texts).toContain('ได้ ฿35');
    expect(uris(t)).toContain('thaiprompt://rider');
  });

  it('ซ่อนยอดเงิน: ไม่โชว์ค่าส่ง/ยอดงาน', () => {
    const texts = textsOf(riderTree(rider({ current: { title: 'x', statusText: 'y', fee: 35 } }), { hide: true })).join(' | ');
    expect(texts).not.toContain('480');
    expect(texts).not.toContain('฿35');
    expect(texts).toContain('฿ •••');
  });

  it('ออฟไลน์: ชวนเปิดแอปแล้วกดออนไลน์ · ไม่มีจำนวนงานว่าง', () => {
    const texts = textsOf(riderTree(rider({ availability: 'offline', availableJobs: null }))).join(' | ');
    expect(texts).toContain('ออฟไลน์');
    expect(texts).toContain('กดออนไลน์รับงาน');
  });

  it('ยังไม่อนุมัติ: โชว์สถานะบัญชี ไม่โชว์รายได้', () => {
    const texts = textsOf(riderTree(rider({ accountStatus: 'other', accountStatusText: 'รอการตรวจสอบเอกสาร' }))).join(' | ');
    expect(texts).toContain('รอการตรวจสอบเอกสาร');
    expect(texts).not.toContain('ค่าส่ง ฿');
  });

  it('ไม่ใช่ไรเดอร์ / ยังไม่ล็อกอิน / error', () => {
    expect(textsOf(riderTree({ kind: 'not_rider' })).join(' ')).toContain('สมัครไรเดอร์');
    expect(uris(riderTree({ kind: 'logged_out' }))).toContain('thaiprompt://login');
    expect(textsOf(riderTree({ kind: 'error', message: 'เชื่อมต่อไม่ได้ แตะเพื่อลองใหม่' })).join(' ')).toContain('ลองใหม่');
  });
});
