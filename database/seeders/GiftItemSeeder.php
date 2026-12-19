<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🎁 สติ๊กเกอร์ของขวัญชุดเริ่มต้น (ทิปไรเดอร์/ร้าน + ของขวัญไลฟ์สด)
 *
 * idempotent: ใส่เฉพาะ code ที่ยังไม่มี ไม่ทับราคา/ชื่อที่แอดมินแก้ไว้
 * ราคาขั้นต่ำ ฿10 ตามกฎเจ้าของ (ค่าเงินในระบบเริ่มที่ ฿10)
 */
class GiftItemSeeder extends Seeder
{
    /**
     * [code, ชื่อไทย, อีโมจิ, คีย์แอนิเมชัน, ราคา, ระดับ]
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: float, 5: string}>
     */
    public const DEFAULT_ITEMS = [
        ['heart', 'หัวใจ', '❤️', 'heart', 10, 'small'],
        ['flower', 'ดอกไม้', '🌹', 'flower', 20, 'small'],
        ['coffee', 'กาแฟ', '☕', 'coffee', 39, 'small'],
        ['bouquet', 'ช่อดอกไม้', '💐', 'bouquet', 99, 'medium'],
        ['crown', 'มงกุฎ', '👑', 'burst', 299, 'medium'],
        ['sports_car', 'รถสปอร์ต', '🏎️', 'sports_car', 999, 'large'],
        ['whale', 'ปลาวาฬ', '🐋', 'whale', 1999, 'legendary'],
        ['rocket', 'จรวด', '🚀', 'rocket', 4999, 'legendary'],
    ];

    public function run(): void
    {
        $this->command?->info('🎁 กำลัง seed สติ๊กเกอร์ของขวัญ...');

        $added = self::seedDefaults();

        $this->command?->info($added > 0 ? "✅ เพิ่มสติ๊กเกอร์ {$added} รายการ" : 'สติ๊กเกอร์มีครบแล้ว ข้าม...');
    }

    /**
     * ใส่สติ๊กเกอร์ที่ยังไม่มี (เรียกได้จาก migration ด้วย)
     *
     * @return int จำนวนที่เพิ่มใหม่
     */
    public static function seedDefaults(): int
    {
        if (! Schema::hasTable('gift_items')) {
            return 0;
        }

        $added = 0;
        foreach (self::DEFAULT_ITEMS as $index => [$code, $name, $emoji, $animation, $price, $tier]) {
            if (DB::table('gift_items')->where('code', $code)->exists()) {
                continue;
            }

            DB::table('gift_items')->insert([
                'code' => $code,
                'name_th' => $name,
                'emoji' => $emoji,
                'animation' => $animation,
                'price_thb' => $price,
                'tier' => $tier,
                'is_active' => true,
                'sort_order' => ($index + 1) * 10,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $added++;
        }

        return $added;
    }
}
