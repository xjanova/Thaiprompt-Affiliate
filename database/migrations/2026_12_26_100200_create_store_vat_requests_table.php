<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🧾 คำขอยืนยันว่าร้านจดทะเบียน VAT (แอดมินตรวจกับทะเบียนกรมสรรพากรก่อนอนุมัติ)
     */
    public function up(): void
    {
        if (Schema::hasTable('store_vat_requests')) {
            return;
        }

        Schema::create('store_vat_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('vendor_stores')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->char('tax_id', 13);
            $table->string('registered_name');
            $table->string('document_path')->nullable()->comment('รูป ภ.พ.20 บน private disk');
            $table->string('status', 20)->default('pending');
            $table->string('reject_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'store_vat_req_queue_idx');
            $table->index(['store_id', 'status'], 'store_vat_req_store_idx');
            $table->index('tax_id', 'store_vat_req_tax_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_vat_requests');
    }
};
