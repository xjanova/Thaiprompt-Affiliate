/**
 * ตรรกะของฟอร์มสินค้า (เพิ่ม/แก้) — แยกจากหน้าจอเพื่อทดสอบได้ · หน้าจอ: app/merchant/products/[id].tsx
 * กฎเดียวกับ SellerProductService::rules() ฝั่ง server
 */

import type {
  SellerProductDetail,
  SellerProductInput,
  SellerProductMeta,
  SellerShippingMethod,
} from '@/services/api/sellerProductApi';
import { formatInputNumber, parseInteger, parseMoney } from './formNumbers';

export type ProductTextKey =
  | 'name'
  | 'price'
  | 'compare_at_price'
  | 'cost_price'
  | 'stock_quantity'
  | 'short_description'
  | 'description'
  | 'brand'
  | 'weight'
  | 'dimensions'
  | 'sku'
  | 'shipping_fee'
  | 'shipping_fee_additional'
  | 'shipping_weight_kg'
  | 'free_shipping_min_amount';

export interface ProductFormState extends Record<ProductTextKey, string> {
  category_id: number | null;
  track_inventory: boolean;
  shipping_method: SellerShippingMethod;
}

export type ProductFormErrors = Partial<Record<ProductTextKey | 'category_id' | 'images', string>>;

export const EMPTY_PRODUCT_FORM: ProductFormState = {
  name: '',
  category_id: null,
  price: '',
  compare_at_price: '',
  cost_price: '',
  stock_quantity: '0',
  track_inventory: true,
  short_description: '',
  description: '',
  brand: '',
  weight: '',
  dimensions: '',
  sku: '',
  shipping_method: 'store_default',
  shipping_fee: '50',
  shipping_fee_additional: '',
  shipping_weight_kg: '',
  free_shipping_min_amount: '',
};

export const productFormFrom = (p: SellerProductDetail): ProductFormState => ({
  name: p.name,
  category_id: p.category_id,
  price: formatInputNumber(p.price),
  compare_at_price: formatInputNumber(p.compare_at_price),
  cost_price: formatInputNumber(p.cost_price),
  stock_quantity: String(p.stock_quantity),
  track_inventory: p.track_inventory,
  short_description: p.short_description ?? '',
  description: p.description ?? '',
  brand: p.brand ?? '',
  weight: formatInputNumber(p.weight),
  dimensions: p.dimensions ?? '',
  sku: p.sku ?? '',
  shipping_method: p.shipping_method,
  shipping_fee: formatInputNumber(p.shipping_fee) || '0',
  shipping_fee_additional: formatInputNumber(p.shipping_fee_additional),
  shipping_weight_kg: formatInputNumber(p.shipping_weight_kg),
  free_shipping_min_amount: formatInputNumber(p.free_shipping_min_amount),
});

/** ค่าที่ใช้เทียบว่าแก้ฟอร์มหรือยัง */
export const serializeProductForm = (f: ProductFormState): string => JSON.stringify(f);

/** ตรวจก่อนส่ง — กฎเดียวกับ SellerProductService::rules() (+ ช่องที่วิธีส่งนั้นต้องใช้) */
export const validateProductForm = (
  f: ProductFormState,
  meta: SellerProductMeta | null,
  imageCount: number,
  isCreate: boolean
): ProductFormErrors => {
  const e: ProductFormErrors = {};
  const maxPrice = meta?.limits.max_price ?? 10_000_000;
  const maxShip = meta?.limits.max_shipping_fee ?? 5000;
  const money = (key: ProductTextKey, label: string, required = false, max = maxPrice) => {
    const v = parseMoney(f[key]);
    if (v === null) {
      if (required) e[key] = `กรุณากรอก${label}`;
    } else if (Number.isNaN(v)) e[key] = `${label}ต้องเป็นตัวเลข (ทศนิยมไม่เกิน 2 ตำแหน่ง)`;
    else if (v > max) e[key] = `${label}ต้องไม่เกิน ${max.toLocaleString('th-TH')}`;
  };

  const name = f.name.trim();
  if (!name) e.name = 'กรุณากรอกชื่อสินค้า';
  else if (name.length > 255) e.name = 'ชื่อสินค้าต้องไม่เกิน 255 ตัวอักษร';
  if (!f.category_id) e.category_id = 'กรุณาเลือกหมวดหมู่สินค้า';
  money('price', 'ราคาร้าน', true);
  money('compare_at_price', 'ราคาก่อนลด');
  money('cost_price', 'ต้นทุน');

  const stock = parseInteger(f.stock_quantity);
  if (stock === null) e.stock_quantity = 'กรุณากรอกจำนวนในสต็อก';
  else if (Number.isNaN(stock) || stock > 1_000_000) e.stock_quantity = 'จำนวนในสต็อกต้องเป็นจำนวนเต็ม 0 – 1,000,000';

  if (f.short_description.length > 500) e.short_description = 'คำอธิบายสั้นต้องไม่เกิน 500 ตัวอักษร';
  if (f.brand.length > 100) e.brand = 'ชื่อแบรนด์ต้องไม่เกิน 100 ตัวอักษร';
  if (f.dimensions.length > 100) e.dimensions = 'ขนาดสินค้าต้องไม่เกิน 100 ตัวอักษร';
  if (f.sku.length > 100) e.sku = 'รหัสสินค้า (SKU) ต้องไม่เกิน 100 ตัวอักษร';
  money('weight', 'น้ำหนัก', false, 999_999);

  if (f.shipping_method === 'flat_rate') {
    money('shipping_fee', 'ค่าส่งชิ้นแรก', true, maxShip);
    money('shipping_fee_additional', 'ค่าส่งชิ้นถัดไป', false, maxShip);
    money('free_shipping_min_amount', 'ยอดส่งฟรี');
  }
  if (f.shipping_method === 'weight_based') {
    money('shipping_weight_kg', 'น้ำหนักจัดส่ง', true, 99_999);
    money('free_shipping_min_amount', 'ยอดส่งฟรี');
  }

  if (isCreate && imageCount === 0) e.images = 'เพิ่มรูปสินค้าอย่างน้อย 1 รูป';
  return e;
};

/** ฟอร์ม → ข้อมูลที่ส่ง server (ช่องที่วิธีส่งไม่ใช้ = null) */
export const productInputFrom = (f: ProductFormState): SellerProductInput => {
  const text = (v: string) => (v.trim() === '' ? null : v.trim());
  const money = (v: string) => {
    const n = parseMoney(v);
    return n === null || Number.isNaN(n) ? null : n;
  };
  const usesFreeThreshold = f.shipping_method === 'flat_rate' || f.shipping_method === 'weight_based';
  const storePrice = money(f.price) ?? 0;
  return {
    name: f.name.trim(),
    category_id: f.category_id ?? 0,
    price: storePrice,
    // ช่องในฟอร์มคือราคาร้าน → บอก server ตรงๆ (ดูคำอธิบายที่ SellerProductInput.store_price)
    store_price: storePrice,
    compare_at_price: money(f.compare_at_price),
    cost_price: money(f.cost_price),
    stock_quantity: parseInteger(f.stock_quantity) ?? 0,
    track_inventory: f.track_inventory,
    short_description: text(f.short_description),
    description: text(f.description),
    brand: text(f.brand),
    weight: money(f.weight),
    dimensions: text(f.dimensions),
    sku: text(f.sku),
    shipping_method: f.shipping_method,
    shipping_fee: f.shipping_method === 'flat_rate' ? money(f.shipping_fee) : null,
    // วิธีส่งอื่นไม่ใช้ช่องนี้ → ไม่ส่งคีย์ (server คงค่าเดิมไว้ เผื่อสลับกลับมาใช้ค่าส่งเหมา)
    ...(f.shipping_method === 'flat_rate' ? { shipping_fee_additional: money(f.shipping_fee_additional) } : {}),
    shipping_weight_kg: f.shipping_method === 'weight_based' ? money(f.shipping_weight_kg) : null,
    free_shipping_min_amount: usesFreeThreshold ? money(f.free_shipping_min_amount) : null,
  };
};
