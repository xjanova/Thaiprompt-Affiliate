<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * หมวด "สินค้า Lazada" เดิมเป็นหมวดหลักของทุกหมวดที่สร้างตาม Lazada → เปลี่ยนชื่อเป็น "สินค้าจาก Lazada"
     *
     * แอดมินตั้งชื่ออื่นไว้แล้ว = ไม่แตะ
     */
    public function up(): void
    {
        $this->rename('สินค้า Lazada', 'สินค้าจาก Lazada');
    }

    public function down(): void
    {
        $this->rename('สินค้าจาก Lazada', 'สินค้า Lazada');
    }

    private function rename(string $from, string $to): void
    {
        if (! Schema::hasTable('product_categories')) {
            return;
        }
        DB::table('product_categories')->where('slug', 'lazada-affiliate')->where('name', $from)->update(['name' => $to, 'updated_at' => now()]);
        Cache::forget('storefront_categories_v2');
    }
};
