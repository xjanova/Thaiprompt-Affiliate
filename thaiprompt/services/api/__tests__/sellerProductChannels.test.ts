/**
 * ทดสอบตัวแปลงตัวอย่างเงินแต่ละช่องทางขาย (ราคาร้าน vs ราคาออนไลน์) ของฟอร์มสินค้า
 *
 * รัน: npx jest services/api/__tests__/sellerProductChannels.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { normalizeChannelPreview } from '../sellerProductApi';

describe('normalizeChannelPreview', () => {
  it('เรียง online → pickup → pos และอ่านตัวเลขที่ server คำนวณ', () => {
    const list = normalizeChannelPreview({
      pos: { label_th: 'ขายหน้าร้าน (POS)', unit_price: 100, customer_pays: 100, seller_net: 93.46 },
      online: { label_th: 'สั่งออนไลน์', unit_price: 110, customer_pays: 117.7, seller_net: 95.2 },
      pickup: { label_th: 'รับที่ร้าน', unit_price: 100, customer_pays: 107, seller_net: 93.46 },
    });
    expect(list.map((c) => c.channel)).toEqual(['online', 'pickup', 'pos']);
    expect(list[0]).toEqual({ channel: 'online', label: 'สั่งออนไลน์', unit_price: 110, customer_pays: 117.7, seller_net: 95.2 });
  });

  it('server รุ่นเก่า (ไม่มี channel_preview) = ว่าง ไม่ล้ม', () => {
    expect(normalizeChannelPreview(undefined)).toEqual([]);
    expect(normalizeChannelPreview(null)).toEqual([]);
    expect(normalizeChannelPreview('x')).toEqual([]);
    expect(normalizeChannelPreview({})).toEqual([]);
  });

  it('ช่องทางแปลก/ข้อมูลเสียถูกข้าม · ไม่มีชื่อช่องทาง = ใช้รหัส', () => {
    const list = normalizeChannelPreview({ other: { seller_net: 5 }, online: { unit_price: '50', seller_net: 'abc' }, pos: 'bad' });
    expect(list).toHaveLength(1);
    expect(list[0].label).toBe('online');
    expect(list[0].unit_price).toBe(50);
    expect(list[0].seller_net).toBe(0);
  });
});
