/**
 * ทดสอบการส่งตัวเลือกสินค้า (สี/ขนาด) ตอนบันทึกสินค้าจากแอป
 *
 * บั๊กเดิม (seller-1): แอปทิ้งคีย์ options ที่ server ส่งมา แล้วส่ง {"enabled":false} ทุกครั้งที่บันทึก → ตัวเลือกหายหมด
 *
 * รัน: npx jest components/seller/__tests__/productOptions.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { normalizeSellerProduct } from '@/services/api/sellerProductApi';
import {
  emptyOptions,
  isRemovingOptions,
  optionsFromApi,
  optionsPayload,
  optionsToJson,
  rebaseOptionStock,
  type ApiOptionsState,
  type OptionsState,
} from '../productOptions';

const API_OPTIONS: ApiOptionsState = {
  enabled: true,
  options: [{ name: 'สี', values: ['แดง', 'ดำ'] }],
  rows: [
    { values: ['แดง'], price: '199', stock: 5, orig_stock: 5, sku: 'TEE-RED', active: true },
    { values: ['ดำ'], price: '189', stock: 3, orig_stock: 3, sku: 'TEE-BLK', active: true },
  ],
};

const withRow = (state: OptionsState, index: number, patch: Partial<OptionsState['rows'][number]>): OptionsState => ({
  ...state,
  rows: state.rows.map((r, i) => (i === index ? { ...r, ...patch } : r)),
});

describe('normalizeSellerProduct', () => {
  it('ส่งต่อตัวเลือกสินค้าจาก server ให้ฟอร์ม', () => {
    const product = normalizeSellerProduct({ id: 7, name: 'เสื้อยืด', has_variants: true, options: API_OPTIONS });
    expect(product.options).toEqual(API_OPTIONS);
    expect(optionsFromApi(product.options).rows).toHaveLength(2);
  });

  it('server รุ่นเก่าไม่ส่ง options / ข้อมูลเสีย = null ไม่ล้ม', () => {
    expect(normalizeSellerProduct({ id: 7 }).options).toBeNull();
    expect(normalizeSellerProduct({ id: 7, options: 'x' }).options).toBeNull();
    expect(optionsFromApi(null)).toEqual(emptyOptions());
  });
});

describe('optionsPayload', () => {
  const base = optionsFromApi(API_OPTIONS);

  it('แก้แค่รายละเอียดสินค้า = ไม่ส่งตัวเลือกเลย (server ไม่แตะของเดิม)', () => {
    expect(optionsPayload(optionsFromApi(API_OPTIONS), base)).toEqual({});
    expect(optionsPayload(emptyOptions(), emptyOptions())).toEqual({});
  });

  it('แก้ราคาหรือสต็อกของบางแบบ = ส่งทั้งตาราง แต่ไม่ใช่คำสั่งลบ', () => {
    const edited = withRow(base, 0, { price: '209' });
    const payload = optionsPayload(edited, base);
    expect(payload.remove_variants).toBeUndefined();
    expect(JSON.parse(payload.variants_json as string).rows[0].price).toBe('209');
  });

  it('ปิดตัวเลือกของสินค้าที่เคยมี = คำสั่งลบที่มีธงยืนยันกำกับ', () => {
    const off = { ...base, enabled: false };
    expect(isRemovingOptions(off, base)).toBe(true);
    expect(optionsPayload(off, base)).toEqual({ variants_json: '{"enabled":false}', remove_variants: true });
  });

  it('สินค้าที่ไม่เคยมีตัวเลือก: เปิดใช้ครั้งแรกไม่ถือเป็นการลบ', () => {
    expect(isRemovingOptions(base, emptyOptions())).toBe(false);
    expect(optionsPayload(base, emptyOptions())).toEqual({ variants_json: optionsToJson(base) });
  });

  it('ปิดแล้วเปิดกลับโดยไม่แก้อะไร = ไม่ส่ง', () => {
    expect(optionsPayload({ ...base, enabled: true }, base)).toEqual({});
  });
});

describe('rebaseOptionStock', () => {
  const base = optionsFromApi(API_OPTIONS);
  // ระหว่างแก้ไข ลูกค้าซื้อแบบสีแดงไป 2 และสีดำไป 1
  const fresh = optionsFromApi({
    ...API_OPTIONS,
    rows: [
      { ...API_OPTIONS.rows[0], stock: 3, orig_stock: 3 },
      { ...API_OPTIONS.rows[1], stock: 2, orig_stock: 2 },
    ],
  });

  it('แบบที่แก้สต็อกเองคงตัวเลขที่พิมพ์ · แบบที่ไม่ได้แก้ใช้ตัวเลขล่าสุด · ค่าเทียบเป็นสต็อกล่าสุดทั้งคู่', () => {
    const edited = withRow(withRow(base, 0, { stock: '12' }), 1, { price: '179' });
    const next = rebaseOptionStock(edited, base, fresh);
    expect(next.rows[0]).toMatchObject({ stock: '12', orig_stock: 3 });
    expect(next.rows[1]).toMatchObject({ stock: '2', orig_stock: 2, price: '179' });
  });

  it('แบบใหม่ที่ยังไม่มีบน server คงเดิม', () => {
    const added: OptionsState = {
      ...base,
      rows: [...base.rows, { key: '["ขาว"]', values: ['ขาว'], price: '199', stock: '4', orig_stock: null, sku: '', active: true }],
    };
    expect(rebaseOptionStock(added, base, fresh).rows[2]).toEqual(added.rows[2]);
  });
});
