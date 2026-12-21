<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🎁 สติ๊กเกอร์ของขวัญชุดเริ่มต้น (ทิปไรเดอร์/ร้าน + ของขวัญไลฟ์สด) + 🏅 ของแต่งเกียรติยศ (สีชื่อ/ป้าย/กรอบรูป)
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

    /**
     * 🏅 ของแต่งเกียรติยศชุดเริ่มต้น — [code, ชนิด, ชื่อไทย, อีโมจิ, สี (#RRGGBB), เอฟเฟกต์, ราคา, วันใช้งาน (null = ถาวร)]
     *
     * ชนิด: name_color = สีชื่อ · badge = ป้ายวิบวับข้างชื่อ · frame = กรอบรอบรูปโปรไฟล์
     * ซื้อให้ตัวเองไม่ได้ — มอบให้คนอื่นเป็นเกียรติเท่านั้น (GiftService ตรวจ)
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: array<int, string>, 5: string, 6: float, 7: int|null}>
     */
    public const DEFAULT_COSMETICS = [
        // สีชื่อ
        ['nc_emerald', 'name_color', 'สีชื่อมรกต', '💚', ['#10B981', '#34D399'], 'none', 29, 30],
        ['nc_neon_pink', 'name_color', 'สีชื่อนีออนชมพู', '💗', ['#FF2BD6'], 'glow', 39, 7],
        ['nc_neon_cyan', 'name_color', 'สีชื่อนีออนฟ้า', '🩵', ['#06C8F0'], 'glow', 39, 7],
        ['nc_gold', 'name_color', 'สีชื่อทองคำ', '🟡', ['#D4A017', '#F5C542', '#B8860B'], 'shimmer', 59, 30],
        ['nc_sunset', 'name_color', 'สีชื่อพระอาทิตย์ตก', '🌅', ['#FF7A18', '#FF3D77', '#AF002D'], 'shimmer', 69, 30],
        ['nc_rainbow', 'name_color', 'สีชื่อสายรุ้ง', '🌈', ['#FF4D4D', '#FFA62B', '#E3C800', '#22C55E', '#3B82F6', '#A855F7'], 'shimmer', 99, 30],
        ['nc_galaxy', 'name_color', 'สีชื่อกาแล็กซี', '🌌', ['#7F5CFF', '#00B4D8', '#FF4FD8'], 'shimmer', 149, 90],
        ['nc_royal_gold', 'name_color', 'สีชื่อทองราชันย์ (ถาวร)', '👑', ['#B8860B', '#FFD700', '#DAA520'], 'shimmer', 499, null],
        // ป้ายข้างชื่อ
        ['bd_star', 'badge', 'ป้ายดาวเด่น', '⭐', ['#FDE047', '#F59E0B'], 'shimmer', 29, 7],
        ['bd_heart', 'badge', 'ป้ายใจฟู', '💖', ['#FB7185', '#EC4899'], 'pulse', 29, 7],
        ['bd_fire', 'badge', 'ป้ายไฟแรง', '🔥', ['#F97316', '#EF4444'], 'glow', 49, 30],
        ['bd_diamond', 'badge', 'ป้ายเพชรน้ำงาม', '💎', ['#67E8F9', '#3B82F6', '#A78BFA'], 'shimmer', 99, 30],
        ['bd_trophy', 'badge', 'ป้ายแชมป์', '🏆', ['#FDE68A', '#D97706'], 'bounce', 149, 30],
        ['bd_crown', 'badge', 'ป้ายราชา', '👑', ['#FACC15', '#B45309'], 'shimmer', 199, 90],
        ['bd_angel', 'badge', 'ป้ายนางฟ้าใจดี (ถาวร)', '😇', ['#BAE6FD', '#818CF8'], 'glow', 299, null],
        // กรอบรูป
        ['fr_sakura', 'frame', 'กรอบซากุระ', '🌸', ['#FBCFE8', '#F472B6'], 'pulse', 39, 7],
        ['fr_neon', 'frame', 'กรอบนีออน', '💠', ['#22E4FF', '#FF2BD6'], 'glow', 49, 7],
        ['fr_gold', 'frame', 'กรอบทองคำ', '🟡', ['#D4A017', '#FFF3B0', '#B8860B'], 'spin', 59, 30],
        ['fr_rainbow', 'frame', 'กรอบสายรุ้ง', '🌈', ['#FF4D4D', '#FFA62B', '#E3C800', '#22C55E', '#3B82F6', '#A855F7'], 'spin', 99, 30],
        ['fr_flame', 'frame', 'กรอบเปลวไฟ', '🔥', ['#FDE047', '#F97316', '#DC2626'], 'spin', 129, 30],
        ['fr_galaxy', 'frame', 'กรอบกาแล็กซี', '🌌', ['#7F5CFF', '#00B4D8', '#FF4FD8'], 'spin', 199, 90],
        ['fr_diamond', 'frame', 'กรอบเพชร (ถาวร)', '💎', ['#E0F2FE', '#67E8F9', '#A78BFA', '#F0ABFC'], 'spin', 599, null],
    ];

    public function run(): void
    {
        $this->command?->info('🎁 กำลัง seed สติ๊กเกอร์ของขวัญ + ของแต่งเกียรติยศ...');

        $added = self::seedDefaults();

        $this->command?->info($added > 0 ? "✅ เพิ่มสติ๊กเกอร์/ของแต่ง {$added} รายการ" : 'สติ๊กเกอร์และของแต่งมีครบแล้ว ข้าม...');
    }

    /**
     * ใส่ของแต่งเกียรติยศที่ยังไม่มี (ต้องมีคอลัมน์ kind แล้ว — migration 2026_12_20 เรียกเองหลังเพิ่มคอลัมน์)
     *
     * @return int จำนวนที่เพิ่มใหม่
     */
    public static function seedCosmetics(): int
    {
        if (! Schema::hasTable('gift_items') || ! Schema::hasColumn('gift_items', 'kind')) {
            return 0;
        }

        $added = 0;
        foreach (self::DEFAULT_COSMETICS as $index => [$code, $kind, $name, $emoji, $colors, $effect, $price, $days]) {
            if (DB::table('gift_items')->where('code', $code)->exists()) {
                continue;
            }

            DB::table('gift_items')->insert([
                'code' => $code,
                'kind' => $kind,
                'name_th' => $name,
                'emoji' => $emoji,
                'animation' => 'burst',
                'style' => json_encode(['colors' => $colors, 'effect' => $effect]),
                'duration_days' => $days,
                'price_thb' => $price,
                'tier' => match (true) {
                    $price >= 300 => 'legendary',
                    $price >= 150 => 'large',
                    $price >= 50 => 'medium',
                    default => 'small',
                },
                'is_active' => true,
                'sort_order' => 1000 + ($index + 1) * 10,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $added++;
        }

        return $added;
    }

    /**
     * ใส่สติ๊กเกอร์ (และของแต่ง ถ้าตารางพร้อม) ที่ยังไม่มี (เรียกได้จาก migration ด้วย)
     *
     * @return int จำนวนที่เพิ่มใหม่
     */
    public static function seedDefaults(): int
    {
        if (! Schema::hasTable('gift_items')) {
            return 0;
        }

        $added = self::seedCosmetics();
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
