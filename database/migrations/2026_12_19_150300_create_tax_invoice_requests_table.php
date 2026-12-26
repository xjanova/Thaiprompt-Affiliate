<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * คำขอใบกำกับภาษีของร้านที่จด VAT — เจ้าของสั่ง 2026-12-19
 *
 * แพลตฟอร์มนำส่ง VAT ของยอดขายร้านแทนเสมอ (platform_vat_records)
 * ร้านที่จด VAT ขอเอกสารยืนยันว่าชำระ VAT แล้ว เพื่อไม่ให้เคลม/ชำระซ้ำ
 * 1 แถวใน platform_vat_records ผูกได้กับคำขอเดียว (ปฏิเสธ/ยกเลิก = ปล่อยให้ขอใหม่ได้)
 */
return new class extends Migration
{
    /**
     * สร้างตาราง tax_invoice_requests
     */
    public function up(): void
    {
        if (Schema::hasTable('tax_invoice_requests')) {
            return;
        }

        Schema::create('tax_invoice_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 30)->unique();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('store_id')->nullable()->index();
            $table->date('period_from');
            $table->date('period_to');
            $table->unsignedInteger('record_count')->default(0);
            $table->decimal('sale_total', 14, 2)->default(0);
            $table->decimal('base_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->string('tax_id', 20);
            $table->string('taxpayer_name', 255);
            $table->text('taxpayer_address');
            $table->string('branch', 50)->nullable()->comment('สำนักงานใหญ่ / สาขาที่');
            $table->string('status', 20)->default('pending')->comment('pending|issued|rejected|cancelled');
            $table->string('document_number', 30)->nullable()->unique();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reject_reason')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index(['seller_id', 'status'], 'tir_seller_status_idx');
        });
    }

    /**
     * ลบตาราง tax_invoice_requests
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_invoice_requests');
    }
};
