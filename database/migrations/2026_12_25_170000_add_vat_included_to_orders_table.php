<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * บอกว่าราคาในออเดอร์รวม VAT แล้วหรือยัง (เจ้าของสั่ง 2026-12-25)
 *
 * - 1 = ร้านจด VAT สั่งหลังเปลี่ยนกติกา: ราคาสินค้าและค่าส่งรวม VAT แล้ว · tax_amount = VAT ที่อยู่ในยอดชำระ
 * - 0 = ออเดอร์เดิม (tax_amount = VAT ที่บวกบนยอดชำระ) หรือร้านไม่จด VAT (tax_amount = 0)
 *   → ออเดอร์เดิมทุกใบแบ่งเงินและคืนเงินเหมือนเดิมทุกสตางค์
 */
return new class extends Migration
{
    use SafeMigration;

    /**
     * เพิ่มคอลัมน์ orders.vat_included
     */
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $this->safeAddColumn($table, 'orders', 'vat_included', function (Blueprint $table) {
                $table->boolean('vat_included')->default(false)->after('vat_percentage')
                    ->comment('1 = ราคาสินค้าและค่าส่งรวม VAT แล้ว (tax_amount อยู่ในยอด) · 0 = ออเดอร์เดิม/ร้านไม่จด VAT');
            });
        });
    }

    /**
     * ลบคอลัมน์
     */
    public function down(): void
    {
        $this->safeDropColumn('orders', 'vat_included');
    }
};
