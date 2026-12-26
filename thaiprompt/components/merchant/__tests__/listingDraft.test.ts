/**
 * ฟอร์มสินค้าตลาดไทยพร้อม — ช่วงฟรีค่า GP เพดานเงินคืนเป็น 0 สินค้าที่ตั้งเงินคืนไว้ก่อนแล้วต้องยังแก้ช่องอื่นได้
 *
 * รัน: npx jest components/merchant/__tests__/listingDraft.test.ts
 */

import { describe, expect, it, jest } from '@jest/globals';
import { normalizeListingForm } from '@/services/api/taladsodSellerManageApi';
import { emptyListingDraft, listingPatch, validateListingDraft, type ListingDraft } from '../ListingDetailsForm';

// ทดสอบเฉพาะกฎของฟอร์ม (ไม่วาดหน้าจอ) → ไม่ต้องโหลดชิ้นส่วนหน้าตาที่พึ่ง native module
jest.mock('@/components/ui/Text', () => ({}));
jest.mock('@/components/ui', () => ({}));
jest.mock('@/components/shop', () => ({}));
jest.mock('@/theme', () => ({ radii: {}, spacing: {}, typography: {} }));
jest.mock('../MerchantUi', () => ({}));
jest.mock('../GpStateNote', () => ({}));
jest.mock('../PricePreviewBox', () => ({}));

const base: ListingDraft = { ...emptyListingDraft(), title: 'ผัดกะเพรา', categoryId: 1, priceText: '50', cashbackText: '3' };
const freeMonth = normalizeListingForm({ gp_free: true, max_cashback_percent: 0 });
const regular = normalizeListingForm({ gp_rate: 10, max_cashback_percent: 10 });

describe('เงินคืนลูกค้ากับเดือนฟรีค่า GP', () => {
  it('แก้ราคาโดยไม่แตะเงินคืน = ผ่าน และไม่ส่งเงินคืนไป', () => {
    const next = { ...base, priceText: '55' };
    expect(validateListingDraft(next, { mode: 'edit', form: freeMonth, base })).toEqual({});
    expect(listingPatch(next, base)).toEqual({ price: 55 });
  });

  it('แก้เงินคืนเกินเพดาน หรือลงขายใหม่ = ยังตรวจตามเดิม', () => {
    expect(validateListingDraft({ ...base, cashbackText: '12' }, { mode: 'edit', form: regular, base }).cashbackText).toContain('10%');
    expect(validateListingDraft(base, { mode: 'create', form: freeMonth }).cashbackText).toBeTruthy();
    expect(validateListingDraft({ ...base, cashbackText: '10' }, { mode: 'edit', form: regular, base })).toEqual({});
  });
});
