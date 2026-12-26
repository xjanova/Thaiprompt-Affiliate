<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * บันทึก VAT ที่แพลตฟอร์มนำส่งแทนร้าน (1 แถว = 1 รายการขาย) — เจ้าของสั่ง 2026-12-19
 *
 * แพลตฟอร์มนำส่ง VAT ของยอดขายร้านเสมอ แม้ร้านไม่จด VAT
 * ร้านที่จด VAT ต้องขอใบกำกับภาษีที่ชำระแล้วผ่านระบบ — 1 แถวผูกได้กับคำขอเดียว (tax_invoice_request_id) กันเคลมซ้ำ
 *
 * source_type: pos (ขายหน้าร้าน หัก 7/107 จากเงินร้าน) | order (ออเดอร์ในแอป ผู้ซื้อจ่าย VAT บนยอดชำระ)
 */
return new class extends Migration
{
    /**
     * สร้างตาราง platform_vat_records
     */
    public function up(): void
    {
        if (Schema::hasTable('platform_vat_records')) {
            return;
        }

        Schema::create('platform_vat_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('store_id')->nullable()->index();
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->decimal('sale_amount', 12, 2)->comment('ยอดขายรวม VAT');
            $table->decimal('base_amount', 12, 2)->comment('มูลค่าก่อน VAT');
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('vat_amount', 12, 2);
            $table->string('collected_from', 10)->comment('buyer = ผู้ซื้อจ่ายเพิ่ม · seller = หักจากเงินร้าน');
            $table->date('tax_period')->comment('วันแรกของเดือนภาษี');
            $table->unsignedBigInteger('tax_invoice_request_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['source_type', 'source_id'], 'pvr_source_unique');
            $table->index(['seller_id', 'tax_period'], 'pvr_seller_period_idx');
        });
    }

    /**
     * ลบตาราง platform_vat_records
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_vat_records');
    }
};
