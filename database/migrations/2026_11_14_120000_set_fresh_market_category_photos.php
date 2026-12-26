<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ใส่รูปถ่ายประจำหมวดตลาดสด 9 หมวด (แทนอีโมจิที่เล็กและดูไม่เข้าชุด)
 *
 * - รูปอยู่ที่ public/images/taladsod/categories/{slug}.webp (320×320)
 * - เขียนทับเฉพาะหมวดที่ยังไม่มีรูป หรือยังใช้รูปเปิดตัวกะเพราเดิม
 *   → รูปที่แอดมินอัปโหลดเองจะไม่ถูกแตะ
 * - อีโมจิในคอลัมน์ icon ยังเก็บไว้เป็นตัวสำรอง
 */
return new class extends Migration
{
    /** รูปเดิมของหมวด "อาหารพร้อมทาน" ที่ migration เปิดตัวกะเพราใส่ไว้ */
    private const LAUNCH_PHOTO = '/images/taladsod/krapao-hero.webp';

    /** slug ของหมวด → รูปใหม่ */
    private const PHOTOS = [
        'vegetables' => '/images/taladsod/categories/vegetables.webp',
        'fruits' => '/images/taladsod/categories/fruits.webp',
        'meat' => '/images/taladsod/categories/meat.webp',
        'seafood' => '/images/taladsod/categories/seafood.webp',
        'dried-goods' => '/images/taladsod/categories/dried-goods.webp',
        'snacks-bakery' => '/images/taladsod/categories/snacks-bakery.webp',
        'beverages' => '/images/taladsod/categories/beverages.webp',
        'ready-to-eat' => '/images/taladsod/categories/ready-to-eat.webp',
        'ready-meals' => '/images/taladsod/categories/ready-meals.webp',
    ];

    /**
     * ใส่รูปให้หมวดที่ยังไม่มีรูปของตัวเอง
     */
    public function up(): void
    {
        if (! Schema::hasTable('fresh_market_categories') || ! Schema::hasColumn('fresh_market_categories', 'image_url')) {
            return;
        }

        foreach (self::PHOTOS as $slug => $path) {
            DB::table('fresh_market_categories')
                ->where('slug', $slug)
                ->where(function ($q) {
                    $q->whereNull('image_url')
                        ->orWhere('image_url', '')
                        ->orWhere('image_url', self::LAUNCH_PHOTO);
                })
                ->update(['image_url' => $path, 'updated_at' => now()]);
        }
    }

    /**
     * คืนค่าเดิม — เฉพาะแถวที่ยังเป็นรูปที่ migration นี้ใส่
     */
    public function down(): void
    {
        if (! Schema::hasTable('fresh_market_categories') || ! Schema::hasColumn('fresh_market_categories', 'image_url')) {
            return;
        }

        foreach (self::PHOTOS as $slug => $path) {
            DB::table('fresh_market_categories')
                ->where('slug', $slug)
                ->where('image_url', $path)
                ->update(['image_url' => $slug === 'ready-meals' ? self::LAUNCH_PHOTO : null]);
        }
    }
};
