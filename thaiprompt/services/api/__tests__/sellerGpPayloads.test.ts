/**
 * สถานะ GP / ราคาที่ลูกค้าเห็น ในคำตอบของฟอร์มสินค้า รายได้ และภาพรวมร้าน
 * — server ใหม่ส่งครบ, server รุ่นเก่าส่งบางช่อง, ตัวเลขมาเป็นข้อความได้
 *
 * รัน: npx jest services/api/__tests__/sellerGpPayloads.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { isRestrictedNotification } from '@/utils/storePolicy';
import { gpDetailLines, gpHeadline } from '../gpState';
import { normalizeSellerProductMeta, productGpText } from '../sellerProductApi';
import { normalizeDashboard } from '../taladsodSellerApi';
import { normalizeEarnings, normalizeListingForm, normalizePricePreview } from '../taladsodSellerManageApi';

const FREE = {
  gp_rate: 0,
  gp_free: true,
  gp_free_until: '2027-01-22T23:59:59+07:00',
  gp_free_reason: 'new_shop',
  gp_free_days_left: 12,
  gp_free_pending: false,
  gp_rate_after: 10,
  gp_rate_after_label: 'ตลาดไทยพร้อมอัตราเดียวทุกร้าน',
  gp_note: 'ฟรีค่า GP ถึงวันที่ 22/01/2027 จากนั้น 10% (ตลาดไทยพร้อมอัตราเดียวทุกร้าน)',
};

describe('ตลาดไทยพร้อม', () => {
  it('ฟอร์มสินค้า / รายได้ / ภาพรวมร้าน อ่านสถานะ GP ชุดเดียวกัน', () => {
    for (const gp of [normalizeListingForm(FREE).gp, normalizeEarnings(FREE).gp, normalizeDashboard(FREE).gp]) {
      expect(gp && gpHeadline(gp)).toBe(FREE.gp_note);
      expect(gp && gpDetailLines(gp)).toEqual(['ฟรีอีก 12 วัน']);
    }
  });

  it('server รุ่นเก่าไม่มีช่อง GP ในภาพรวมร้าน = null ไม่ล้ม', () => {
    const dashboard = normalizeDashboard({ shop_name: 'ร้านป้า', subscription_type: 'monthly', monthly_subscription_fee: 199 });
    expect(dashboard.gp).toBeNull();
    expect(dashboard.outstanding_gp_debt).toBe(0);
    expect(normalizeEarnings(null).gp).toBeNull();
    expect(normalizeListingForm(undefined).gp).toBeNull();
  });

  it('ช่วงฟรี เพดานเงินคืนเป็น 0', () => {
    expect(normalizeListingForm({ ...FREE, max_cashback_percent: '0' }).max_cashback_percent).toBe(0);
  });

  it('ราคาที่ลูกค้าเห็น: ใช้ตัวเลขของ server ทั้งหมด (ข้อความตัวเลขก็อ่านได้)', () => {
    expect(
      normalizePricePreview({
        store_price: '50.00',
        online_price: 55,
        channel_preview: {
          online: { label_th: 'สั่งออนไลน์', unit_price: 55, customer_pays: 55, seller_net: 50 },
          pickup: { label_th: 'รับที่ร้าน', unit_price: 50, customer_pays: 50, seller_net: 50 },
        },
      })
    ).toMatchObject({ store_price: 50, online_price: 55, channels: [{ channel: 'online', seller_net: 50 }, { channel: 'pickup', customer_pays: 50 }] });
  });

  it('ตอบมาไม่ครบ = null ไม่เดาราคาแทน server', () => {
    for (const raw of [null, undefined, {}, { store_price: 50 }, { store_price: 50, online_price: null }, { store_price: 'x', online_price: 55 }, { store_price: 0, online_price: 0 }]) {
      expect(normalizePricePreview(raw)).toBeNull();
    }
  });
});

describe('แจ้งเตือนใกล้หมดช่วงฟรีค่า GP', () => {
  it('ไม่ถูกกรองทิ้งเป็นเนื้อหาต้องห้ามของสโตร์', () => {
    expect(
      isRestrictedNotification({
        type: 'seller_gp_free_ending',
        title: 'อีก 7 วันหมดช่วงฟรีค่า GP',
        body: `ร้าน "ร้านป้าแดง" ${FREE.gp_note} ราคาร้านของคุณเท่าเดิมและได้รับเต็มราคา ระบบคิดราคาที่ลูกค้าเห็นออนไลน์ใหม่ให้เอง`,
        data: { event: 'gp_free_ending', shop_type: 'fresh', seller_id: 3 },
      })
    ).toBe(false);
  });
});

describe('ร้าน e-commerce — ฟอร์มสินค้า', () => {
  const storeNote = 'ฟรีค่า GP ถึงวันที่ 22/01/2027 จากนั้น 8% (แพ็กเกจ Silver)';

  it('เดือนฟรี: อ่านสถานะจาก data.gp', () => {
    const { gp } = normalizeSellerProductMeta({
      gp: { rate: 0, label: 'ร้านใหม่ฟรี', source: 'new_shop_free', promo_active: true, gp_free: true, gp_free_days_left: 1, gp_rate_after: 8, gp_note: storeNote },
    });
    expect(gp.state && gpHeadline(gp.state)).toBe(storeNote);
    expect(gp.state && gpDetailLines(gp.state)).toEqual(['ฟรีอีก 1 วัน']);
    expect(productGpText(gp, { gp_rate: 0, gp_label: 'ร้านใหม่ฟรี' })).toBeNull();
    // หมดช่วงฟรีแล้วแต่คำตอบไม่มีอัตรามา → ไม่บอกว่าสินค้านี้ 0%
    const paid = normalizeSellerProductMeta({ gp: { rate: 8, gp_free: false, gp_note: 'ค่า GP 8% (แพ็กเกจ Silver)' } }).gp;
    expect(productGpText(paid, { gp_rate: 0, gp_label: '' })).toBeNull();
  });

  it('สินค้าที่แอดมินกำหนดอัตราเอง → บอกอัตราที่ใช้จริง ไม่ปล่อยให้เข้าใจว่าฟรี', () => {
    const { gp } = normalizeSellerProductMeta({ gp: { rate: 0, promo_active: true, gp_free: true, gp_note: storeNote } });
    expect(productGpText(gp, { gp_rate: 15, gp_label: 'อัตรา GP ที่แอดมินกำหนดให้สินค้านี้' })).toBe(
      'สินค้านี้ใช้ค่า GP 15% (อัตรา GP ที่แอดมินกำหนดให้สินค้านี้)'
    );
  });

  it('server รุ่นเก่า (rate / label / promo_active)', () => {
    const paid = normalizeSellerProductMeta({ gp: { rate: '8.00', label: 'อัตราตามแพ็กเกจ Silver', source: 'package', promo_active: false } }).gp;
    expect(paid.state && gpHeadline(paid.state)).toBe('ค่า GP ตอนนี้ 8%');
    expect(productGpText(paid, null)).toBe('อัตราตามแพ็กเกจ Silver');

    const promo = normalizeSellerProductMeta({ gp: { rate: 0, label: 'ฟรี GP ช่วงเปิดตัว', source: 'launch_promo', promo_active: true } }).gp;
    expect(promo.state && gpHeadline(promo.state)).toBe('ตอนนี้ฟรีค่า GP');
    expect(productGpText(promo, null)).toBeNull();
  });

  it('อ่านอัตราไม่ได้ → ไม่มีกล่องสถานะ เหลือข้อความจาก server', () => {
    const { gp } = normalizeSellerProductMeta({ gp: { rate: null, label: 'อัตรา GP ตามที่แพลตฟอร์มกำหนด', source: 'unknown' } });
    expect(gp.state).toBeNull();
    expect(productGpText(gp, { gp_rate: 8, gp_label: '' })).toBe('อัตรา GP ตามที่แพลตฟอร์มกำหนด');
    expect(normalizeSellerProductMeta({}).gp.state).toBeNull();
    expect(productGpText(undefined, null)).toBeNull();
  });
});
