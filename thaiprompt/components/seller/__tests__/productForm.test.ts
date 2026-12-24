/**
 * ทดสอบตรรกะฟอร์มสินค้า: ค่าส่งชิ้นแรก/ชิ้นถัดไป (seller-8) และราคาร้าน (seller-13)
 *
 * รัน: npx jest components/seller/__tests__/productForm.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import { normalizeSellerProduct } from '@/services/api/sellerProductApi';
import { EMPTY_PRODUCT_FORM, productFormFrom, productInputFrom, validateProductForm, type ProductFormState } from '../productForm';

const filled = (patch: Partial<ProductFormState> = {}): ProductFormState => ({
  ...EMPTY_PRODUCT_FORM,
  name: 'เสื้อยืด',
  category_id: 3,
  price: '110',
  ...patch,
});

describe('productInputFrom', () => {
  it('ส่งราคาร้านคู่กับ price เสมอ (server ใช้ store_price ตรงๆ แม้ราคาใหม่เท่าราคาออนไลน์เดิม)', () => {
    const input = productInputFrom(filled());
    expect(input.price).toBe(110);
    expect(input.store_price).toBe(110);
  });

  it('ค่าส่งเหมา: ส่งค่าส่งชิ้นถัดไป · ว่าง = null (คิดครั้งเดียว)', () => {
    const base = { shipping_method: 'flat_rate' as const, shipping_fee: '40' };
    expect(productInputFrom(filled({ ...base, shipping_fee_additional: '10' }))).toMatchObject({ shipping_fee: 40, shipping_fee_additional: 10 });
    expect(productInputFrom(filled({ ...base, shipping_fee_additional: '' })).shipping_fee_additional).toBeNull();
  });

  it('วิธีส่งอื่น: ไม่ส่งคีย์ค่าส่งชิ้นถัดไป (server คงค่าเดิม)', () => {
    expect(productInputFrom(filled({ shipping_method: 'free', shipping_fee_additional: '10' }))).not.toHaveProperty('shipping_fee_additional');
  });
});

describe('productFormFrom', () => {
  it('อ่านค่าส่งชิ้นถัดไปจาก server · รุ่นเก่าไม่ส่ง = ว่าง', () => {
    expect(productFormFrom(normalizeSellerProduct({ id: 1, shipping_fee: 40, shipping_fee_additional: 10 })).shipping_fee_additional).toBe('10');
    expect(productFormFrom(normalizeSellerProduct({ id: 1, shipping_fee: 40 })).shipping_fee_additional).toBe('');
  });
});

describe('validateProductForm', () => {
  it('ค่าส่งชิ้นถัดไป: ว่างได้ แต่ตัวเลขผิด/เกินเพดานไม่ผ่าน', () => {
    const base = { shipping_method: 'flat_rate' as const, shipping_fee: '40' };
    expect(validateProductForm(filled({ ...base, shipping_fee_additional: '' }), null, 1, true)).toEqual({});
    expect(validateProductForm(filled({ ...base, shipping_fee_additional: '1.2.3' }), null, 1, true).shipping_fee_additional).toBeTruthy();
    expect(validateProductForm(filled({ ...base, shipping_fee_additional: '99999' }), null, 1, true).shipping_fee_additional).toBeTruthy();
  });

  it('ฟอร์มว่าง: บอกช่องที่ต้องกรอก', () => {
    const errors = validateProductForm(EMPTY_PRODUCT_FORM, null, 0, true);
    expect(Object.keys(errors).sort()).toEqual(['category_id', 'images', 'name', 'price']);
  });
});
