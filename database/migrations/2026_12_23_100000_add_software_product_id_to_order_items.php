<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🧾 ให้ order_items เก็บรายการซอฟต์แวร์จากใบเสนอราคาได้ (2026-12-23)
 *
 * order_items.product_id มี foreign key ไปตาราง products แต่ใบเสนอราคาอ้าง software_products (คนละตาราง)
 * → เอา id ซอฟต์แวร์ใส่ product_id ไม่ได้: ชน foreign key หรือแย่กว่านั้นคือไปตรงกับสินค้าร้านค้าตัวอื่นแล้วตัดสต็อกผิดตัว
 *
 * - product_id          : เป็น null ได้ (null = บรรทัดนี้ไม่ใช่สินค้าร้านค้า) · foreign key เดิมยังอยู่
 * - software_product_id : ซอฟต์แวร์ของบรรทัดนี้ (null = สินค้าร้านค้าปกติ) · ลบซอฟต์แวร์แล้วประวัติออเดอร์ยังอยู่
 *
 * ไม่แตะข้อมูลเดิม ไม่ต้อง backfill
 */
return new class extends Migration
{
    use SafeMigration;

    private const FOREIGN = 'order_items_software_product_id_foreign';

    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $this->safeAddColumn(
                $table,
                'order_items',
                'software_product_id',
                fn ($t) => $t->unsignedBigInteger('software_product_id')->nullable()->after('product_id')
            );
        });

        // safeAddForeign ตั้ง cascade ตายตัว → ลบซอฟต์แวร์แล้วรายการในออเดอร์จะหายไปด้วย จึงสร้างเองเป็น nullOnDelete
        if (! $this->foreignKeyExists('order_items', self::FOREIGN)) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->foreign('software_product_id', self::FOREIGN)
                    ->references('id')
                    ->on('software_products')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        $this->safeDropForeign('order_items', self::FOREIGN);
        $this->safeDropColumn('order_items', ['software_product_id']);

        // มีรายการซอฟต์แวร์ค้างอยู่ → คงให้เป็น null ได้ (บังคับ NOT NULL จะล้ม และห้ามลบประวัติออเดอร์)
        if (! DB::table('order_items')->whereNull('product_id')->exists()) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->unsignedBigInteger('product_id')->nullable(false)->change();
            });
        }
    }
};
