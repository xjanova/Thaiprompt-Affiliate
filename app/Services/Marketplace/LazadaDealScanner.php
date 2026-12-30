<?php

namespace App\Services\Marketplace;

use App\Services\Sourcing\LazadaSource;

/**
 * ⚡ แปลงแถวจากหน้ารายการสินค้าของ Lazada → ข้อมูลดีลที่ใช้ต่อได้
 *
 * แถวมาจาก `/catalog/?ajax=true&q=<คำค้น>&page=N` ซึ่งมีของที่ฟีด affiliate ไม่มีให้:
 *
 *   price          = ราคาที่หน้ารายการโชว์ (บัญชีที่ล็อกอินอยู่เห็นราคาที่หักคูปองแล้ว)
 *   originalPrice  = ราคาก่อนลด  ← ตัวนี้แหละที่ทำให้ทำ Flash Deals จริงได้
 *   discount       = ข้อความ "58% Off" (เราคำนวณ % เองจากตัวเลข ไม่แกะจากข้อความ)
 *   inStock        = ของยังมีอยู่ไหม
 *
 * 🚨 คลาสนี้ไม่ยิงหน้า Lazada เอง และห้ามใส่กลับ — Lazada ให้หน้ายืนยันตัวตนกับเซิร์ฟเวอร์เรา
 *    (วัด 30 ธ.ค. 2569: header `bxpunish: 1` ทุกคำค้นทุกรอบ ตั้งแต่ 9 ก.ย. 2569 ผ่านมารอบเดียว)
 *    คนอ่านหน้าคือ Chrome ที่เชื่อมกับเว็บ ผ่านคิวเดียวกับการหาสินค้าเข้าร้าน (LazadaDealFinds)
 */
class LazadaDealScanner
{
    /**
     * @param  array<string,mixed>  $data  ผลค้นที่ส่วนขยายใน Chrome ส่งกลับมา
     * @return array<int,array<string,mixed>> เฉพาะแถวที่แปลงค่าได้ครบ
     */
    public function rows(array $data): array
    {
        $rows = array_filter((array) ($data['items'] ?? []), 'is_array');

        // ข้อมูลมาจากหน้าเว็บ ช่องที่ใช้เป็นข้อความหรือตัวเลขเท่านั้น
        return array_values(array_filter(array_map(fn (array $row) => $this->normalizeRow(array_filter($row, 'is_scalar')), $rows)));
    }

    /**
     * ใส่ราคาจากฟีดทางการลงในดีล แล้วคิดส่วนลดใหม่
     *
     * หน้ารายการโชว์ราคาหลังหักคูปอง ลูกค้าที่ไม่มีคูปองจ่ายแพงกว่านั้น (วัด 40 ชิ้น 30 ธ.ค. 2569: 12 ชิ้นฟีดแพงกว่า
     * เช่นหน้ารายการ 5,192 ฟีด 7,490 · ไม่มีชิ้นไหนฟีดถูกกว่า) จึงใช้ราคาที่สูงกว่าเสมอ ไม่โชว์ถูกกว่าหรือลดมากกว่าจริง
     *
     * @param  array<string,mixed>  $row
     * @return array<string,mixed>|null null = ราคาจริงไม่ได้ต่ำกว่าราคาก่อนลด
     */
    public static function withFeedPrice(array $row, float $feedPrice): ?array
    {
        $price = round(max((float) $row['price'], $feedPrice), 2);
        if ($feedPrice <= 0 || $row['original_price'] === null || $price >= $row['original_price']) {
            return null;
        }

        return ['price' => $price, 'discount_percent' => self::discount($price, (float) $row['original_price'])] + $row;
    }

    /** ส่วนลดคิดจากตัวเลขเสมอ — ข้อความ "58% Off" ของ Lazada บางทีเป็นส่วนลดของคูปอง */
    private static function discount(float $price, float $original): int
    {
        return $original > $price ? (int) round((($original - $price) / $original) * 100) : 0;
    }

    /**
     * แปลง 1 แถวจากหน้ารายการ Lazada → รูปแบบภายในของเรา
     *
     * คืน null เมื่อข้อมูลไม่พอจะเชื่อได้ (ไม่มี id / ชื่อ / ราคา)
     *
     * @param  array<string,mixed>  $row
     * @return array<string,mixed>|null
     */
    private function normalizeRow(array $row): ?array
    {
        $itemId = trim((string) ($row['itemId'] ?? $row['nid'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));
        $price = $this->toFloat($row['price'] ?? null);
        $originalPrice = $this->toFloat($row['originalPrice'] ?? null);

        if (! preg_match('/^\d{5,20}$/', $itemId) || $name === '' || $price <= 0) {
            return null;
        }

        $image = trim((string) ($row['image'] ?? ''));
        if ($image !== '' && str_starts_with($image, '//')) {
            $image = 'https:'.$image;
        }
        if ($image !== '' && ! str_starts_with($image, 'https://')) {
            $image = '';
        }

        return [
            'item_id' => $itemId,
            'name' => mb_substr($name, 0, 500),
            'image' => $image,
            'price' => $price,
            'original_price' => $originalPrice > $price ? $originalPrice : null,
            'discount_percent' => self::discount($price, $originalPrice),
            'in_stock' => (bool) ($row['inStock'] ?? false),
            'seller_name' => mb_substr(trim((string) ($row['sellerName'] ?? '')), 0, 190),
            'seller_id' => trim((string) ($row['sellerId'] ?? '')),
            'brand' => mb_substr(trim((string) ($row['brandName'] ?? '')), 0, 100),
            'brand_id' => trim((string) ($row['brandId'] ?? '')),
            'rating' => round($this->toFloat($row['ratingScore'] ?? null), 2),
            'review_count' => (int) $this->toFloat($row['review'] ?? null),
            'sold_count' => LazadaSource::soldCount((string) ($row['itemSoldCntShow'] ?? '')),
            'url' => 'https://www.lazada.co.th/products/pdp-i'.$itemId.'.html',
        ];
    }

    /**
     * แปลงตัวเลขที่ Lazada ส่งมาเป็นสตริง ("4590", "4.59E 3", "") → float
     *
     * ⚠️ ห้ามใช้ (float) ตรง ๆ กับค่าที่มีคอมมา — "1,290" จะกลายเป็น 1
     */
    private function toFloat(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (! is_string($value)) {
            return 0.0;
        }

        $clean = preg_replace('/[^0-9.]/', '', $value);

        return is_numeric($clean) ? (float) $clean : 0.0;
    }
}
