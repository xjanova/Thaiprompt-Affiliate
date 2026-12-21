<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบตัวเลือกสินค้า (สี / ขนาด) — 2026-12-20
 *
 * สินค้าหลัก (parent) เก็บกลุ่มตัวเลือกใน variant_options
 *   [{"name":"สี","values":["แดง","ดำ"]},{"name":"ขนาด","values":["S","M"]}]  (ไม่เกิน 2 กลุ่ม)
 * ตัวเลือกแต่ละแบบ = แถวสินค้าลูก (parent_product_id = สินค้าหลัก) มีราคา/สต็อก/SKU ของตัวเอง
 *   variant_values    ค่าที่เลือก เรียงตามกลุ่ม ["แดง","M"]
 *   variant_label     ข้อความแสดง "แดง / M"
 *   variant_signature sha1 ของค่าที่เลือก (กันแถวซ้ำต่อสินค้าหลัก)
 *   variant_sort      ลำดับในตาราง
 * ตะกร้า/ชำระเงิน/ตัดสต็อก/ออเดอร์ ใช้ product_id ของแถวลูกตามปกติ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $this->safeAddColumn($table, 'products', 'variant_options', fn ($t) => $t->json('variant_options')->nullable());
            $this->safeAddColumn($table, 'products', 'variant_values', fn ($t) => $t->json('variant_values')->nullable());
            $this->safeAddColumn($table, 'products', 'variant_label', fn ($t) => $t->string('variant_label', 191)->nullable());
            $this->safeAddColumn($table, 'products', 'variant_signature', fn ($t) => $t->char('variant_signature', 40)->nullable());
            $this->safeAddColumn($table, 'products', 'variant_sort', fn ($t) => $t->unsignedSmallInteger('variant_sort')->default(0));
        });

        $this->safeAddIndex('products', ['parent_product_id', 'variant_signature'], 'products_parent_variant_signature_unique', 'unique');
    }

    public function down(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        if ($this->indexExists('products', 'products_parent_variant_signature_unique')) {
            Schema::table('products', fn (Blueprint $table) => $table->dropUnique('products_parent_variant_signature_unique'));
        }

        $this->safeDropColumn('products', ['variant_options', 'variant_values', 'variant_label', 'variant_signature', 'variant_sort']);
    }
};
