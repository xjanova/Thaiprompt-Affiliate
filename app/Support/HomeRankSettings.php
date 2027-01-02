<?php

namespace App\Support;

use App\Models\Setting;

/**
 * ค่าตั้งของสินค้าแนะนำหน้าแรก (หลังบ้าน → สินค้าแนะนำหน้าแรก) ทุกที่ต้องอ่านผ่านคลาสนี้
 *
 * ค่าที่คืนถูกบีบให้อยู่ในช่วงเสมอ ค่าเพี้ยนในฐานข้อมูลต้องไม่ทำให้หน้าแรกพัง
 */
final class HomeRankSettings
{
    private const KEY = 'home_rank';

    /** ด้านที่ให้คะแนน → [ชื่อ, คำอธิบาย] */
    public const SIGNALS = [
        'popular' => ['ความฮิต', 'จำนวนผู้ซื้อและผู้เปิดดูจริงในช่วงที่ผ่านมา คนเดิมนับครั้งเดียว'],
        'rating' => ['คะแนน', 'ดาวเฉลี่ย ถ่วงด้วยจำนวนรีวิว รีวิวเดียว 5 ดาวจึงไม่ชนะร้อยรีวิว'],
        'reviews' => ['จำนวนรีวิว', 'ยิ่งมีคนรีวิวมาก ยิ่งน่าเชื่อถือ'],
        'near' => ['ใกล้ลูกค้า', 'ระยะจากลูกค้าถึงร้าน ใช้เมื่อรู้ตำแหน่งลูกค้าเท่านั้น'],
        'interest' => ['ตรงความต้องการ', 'หมวดที่ลูกค้าคนนั้นดู ถูกใจ ใส่ตะกร้า หรือซื้อ ใช้เมื่อมีประวัติเท่านั้น'],
    ];

    /** ชื่อค่า → [ค่าเริ่มต้น, ต่ำสุด, สูงสุด] */
    public const LIMITS = [
        'popular' => [30, 0, 100],
        'rating' => [20, 0, 100],
        'reviews' => [10, 0, 100],
        'near' => [20, 0, 100],
        'interest' => [30, 0, 100],
        'window_days' => [30, 7, 90],
        'near_km' => [30, 1, 300],
        'per_shop' => [3, 1, 12],
        'new_slots' => [2, 0, 4],
        'new_days' => [14, 1, 60],
    ];

    /**
     * @return array<string, int|bool>
     */
    public static function all(): array
    {
        $saved = Setting::get(self::KEY);
        $saved = is_array($saved) ? $saved : [];

        $out = ['enabled' => (bool) ($saved['enabled'] ?? true)];
        foreach (self::LIMITS as $key => [$default, $min, $max]) {
            $value = $saved[$key] ?? $default;
            $out[$key] = max($min, min($max, is_numeric($value) ? (int) $value : $default));
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function save(array $values): void
    {
        $keep = ['enabled' => (bool) ($values['enabled'] ?? false)];
        foreach (array_keys(self::LIMITS) as $key) {
            $keep[$key] = (int) $values[$key];
        }

        Setting::set(self::KEY, json_encode($keep), 'json', 'storefront');
    }
}
