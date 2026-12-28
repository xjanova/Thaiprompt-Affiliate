<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ใส่รูปถ่ายประจำหมวดตลาดไทยพร้อมอีก 7 หมวดที่ยังแสดงเป็นอีโมจิ
 *
 * - รูปอยู่ที่ public/images/taladsod/categories/{slug}.webp ชุดเดียวกับ 9 หมวดแรก
 * - เขียนเฉพาะหมวดที่ยังไม่มีรูป → รูปที่แอดมินอัปโหลดเองจะไม่ถูกแตะ
 * - อีโมจิในคอลัมน์ icon ยังเก็บไว้เป็นตัวสำรอง
 */
return new class extends Migration
{
    /** slug ของหมวดที่มีรูปใหม่ (ชื่อไฟล์ = slug) */
    private const SLUGS = [
        'eggs',
        'rice-grains',
        'herbs',
        'processed-food',
        'chili-paste-condiments',
        'thai-desserts',
        'flowers-offerings',
    ];

    /**
     * ใส่รูปให้หมวดที่ยังไม่มีรูปของตัวเอง
     */
    public function up(): void
    {
        if (! Schema::hasTable('fresh_market_categories') || ! Schema::hasColumn('fresh_market_categories', 'image_url')) {
            return;
        }

        foreach (self::SLUGS as $slug) {
            DB::table('fresh_market_categories')
                ->where('slug', $slug)
                ->where(fn ($q) => $q->whereNull('image_url')->orWhere('image_url', ''))
                ->update(['image_url' => $this->path($slug), 'updated_at' => now()]);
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

        foreach (self::SLUGS as $slug) {
            DB::table('fresh_market_categories')
                ->where('slug', $slug)
                ->where('image_url', $this->path($slug))
                ->update(['image_url' => null]);
        }
    }

    /**
     * พาธรูปของหมวด
     */
    private function path(string $slug): string
    {
        return "/images/taladsod/categories/{$slug}.webp";
    }
};
