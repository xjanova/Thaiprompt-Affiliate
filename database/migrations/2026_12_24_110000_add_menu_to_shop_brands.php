<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เมนูหลักของแบรนด์ให้ลูกค้ากดเลือกตอนฝากซื้อ + ลิงก์เว็บของแบรนด์ (ดูโปรและราคาวันนี้)
 *
 * ชื่อเมนูเป็นคำเรียกอาหารทั่วไปที่เราเขียนเอง — ห้ามคัดลอกรูป คำบรรยาย หรือโปรโมชันจากเว็บแบรนด์
 * (เงื่อนไขเว็บ KFC ข้อ 8 ห้ามนำเนื้อหาไปเก็บหรือเผยแพร่ที่เว็บอื่น) · ราคาเว้นไว้ แอดมินใส่ราคาประมาณเองได้
 */
return new class extends Migration
{
    private const KFC_MENU = [
        'ไก่ทอด 1 ชิ้น', 'ปีกไก่ทอดรสแซ่บ 2 ชิ้น', 'ปีกไก่ทอดรสแซ่บ 3 ชิ้น', 'นักเก็ตไก่ 6 ชิ้น', 'ไก่ป๊อป 7 ชิ้น',
        'ไก่สตริปกรอบ 2 ชิ้น', 'เบอร์เกอร์ไก่กรอบ', 'ข้าวไก่กรอบรสเผ็ด', 'ข้าวไก่กรอบแกงเขียวหวาน', 'ข้าวเปล่า',
        'เฟรนช์ฟรายส์ ปกติ', 'เฟรนช์ฟรายส์ ใหญ่', 'มันบด ปกติ', 'โคลสลอว์', 'ทาร์ตไข่ 1 ชิ้น', 'เป๊ปซี่ 1 แก้ว', 'น้ำเปล่า',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('shop_brands')) {
            return;
        }

        Schema::table('shop_brands', function (Blueprint $table) {
            if (! Schema::hasColumn('shop_brands', 'menu_items')) {
                $table->json('menu_items')->nullable()->after('icon');
            }
            if (! Schema::hasColumn('shop_brands', 'official_url')) {
                $table->string('official_url', 255)->nullable()->after('icon');
            }
        });

        // ใส่เฉพาะที่ยังว่าง — ของที่แอดมินแก้แล้วไม่ถูกทับ
        DB::table('shop_brands')->where('slug', 'kfc')->whereNull('menu_items')->update([
            'menu_items' => json_encode(array_map(fn (string $name) => ['name' => $name, 'price' => null], self::KFC_MENU), JSON_UNESCAPED_UNICODE),
        ]);
        DB::table('shop_brands')->where('slug', 'kfc')->whereNull('official_url')->update(['official_url' => 'https://www.kfc.co.th/menu']);
    }

    public function down(): void
    {
        foreach (['menu_items', 'official_url'] as $column) {
            if (Schema::hasTable('shop_brands') && Schema::hasColumn('shop_brands', $column)) {
                Schema::table('shop_brands', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
