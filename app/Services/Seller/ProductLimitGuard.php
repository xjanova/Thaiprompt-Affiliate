<?php

namespace App\Services\Seller;

use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;

/**
 * จำนวนสินค้าสูงสุดตามแพ็กเกจร้าน (vendor_packages.max_products)
 *
 * เดิมตัวเลขนี้แสดงบนหน้าแพ็กเกจอย่างเดียว ไม่เคยถูกบังคับ — ร้านแพ็กเกจฟรีลงสินค้าได้ไม่จำกัด
 *
 * กติกา:
 *  - max_products ว่าง (null) หรือ ≤ 0 = ไม่จำกัด
 *  - นับสินค้าทั้งหมดของผู้ขายที่ยังไม่ถูกลบ (ทุกสถานะ) — กันกรณีสินค้าผูกร้านคนละแถวกับร้านปัจจุบัน
 *  - บังคับเฉพาะตอน "เพิ่มสินค้าใหม่" · สินค้าเดิมที่เกินเพดาน (เช่น หลังกลับไปแพ็กเกจฟรี) ยังขาย/แก้ไขได้ตามปกติ
 */
class ProductLimitGuard
{
    /**
     * @return array{limit: int, count: int, package: string, message: string}|null null = เพิ่มสินค้าได้
     */
    public function check(User $user): ?array
    {
        $store = VendorStore::currentFor($user);
        $package = $store?->package;
        $limit = $package?->max_products;

        if ($limit === null || (int) $limit <= 0) {
            return null;
        }

        $limit = (int) $limit;
        // ตัวเลือกสินค้า (สี/ขนาด) ไม่นับเป็นสินค้าแยก
        $count = Product::where('seller_id', $user->id)->whereNull('parent_product_id')->count();

        if ($count < $limit) {
            return null;
        }

        $name = (string) ($package->display_name ?: $package->package_name);

        return [
            'limit' => $limit,
            'count' => $count,
            'package' => $name,
            'message' => 'แพ็กเกจ '.$name.' ลงสินค้าได้สูงสุด '.number_format($limit).' รายการ ตอนนี้ร้านมี '
                .number_format($count).' รายการแล้ว กรุณาอัปเกรดแพ็กเกจ หรือลบสินค้าที่ไม่ใช้ก่อนเพิ่มสินค้าใหม่',
        ];
    }
}
