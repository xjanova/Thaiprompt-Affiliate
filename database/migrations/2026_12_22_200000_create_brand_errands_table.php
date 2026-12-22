<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตาราง brand_errands — ฝากไรเดอร์ซื้อของจากสาขาแบรนด์ (เงินผู้ซื้อพักไว้กับระบบจนส่งถึงมือ)
     */
    public function up(): void
    {
        if (Schema::hasTable('brand_errands')) {
            return;
        }

        Schema::create('brand_errands', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->unique('be_order_no_unique');
            $table->string('quote_ref', 40)->unique('be_quote_ref_unique'); // กดสั่งซ้ำด้วยราคาเดิม = ได้ใบเดิม
            $table->foreignId('buyer_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('shop_brand_id')->constrained('shop_brands')->onDelete('restrict');
            $table->foreignId('shop_brand_branch_id')->constrained('shop_brand_branches')->onDelete('restrict');
            $table->string('status', 20)->default('searching');

            $table->json('items');
            $table->string('buyer_note', 500)->nullable();
            $table->string('delivery_address', 500);
            $table->decimal('delivery_latitude', 10, 7);
            $table->decimal('delivery_longitude', 10, 7);

            // เงิน (บาท) — paid_amount = budget + delivery_fee + rider_bonus_amount
            $table->decimal('budget_amount', 10, 2);
            $table->decimal('trip_km', 8, 2);
            $table->decimal('detour_km', 8, 2)->default(0);
            $table->decimal('trip_fee', 10, 2);
            $table->decimal('detour_fee', 10, 2)->default(0);
            $table->decimal('delivery_fee', 10, 2);
            $table->decimal('rider_bonus_amount', 10, 2)->default(0); // ทิปจากผู้ซื้อ ไรเดอร์ได้เต็ม
            $table->decimal('paid_amount', 10, 2);
            $table->decimal('item_price', 10, 2)->nullable();
            $table->decimal('rider_compensation', 10, 2)->default(0);
            $table->decimal('refunded_amount', 10, 2)->default(0);
            $table->string('payment_status', 20)->default('paid');
            $table->string('escrow_status', 20)->default('held');

            $table->foreignId('rider_id')->nullable()->constrained('riders')->nullOnDelete();
            $table->unsignedBigInteger('rider_job_id')->nullable()->index('be_rider_job_idx');
            $table->decimal('rider_start_km', 8, 2)->nullable(); // ระยะไรเดอร์ถึงสาขาตอนรับงาน
            $table->string('evidence_image')->nullable(); // รูปตอนแจ้งของหมด (private disk)

            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('priced_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('stuck_alerted_at')->nullable();
            $table->string('cancelled_by', 20)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->string('resolution', 20)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['buyer_id', 'status'], 'be_buyer_status_idx');
            $table->index(['status', 'escrow_status'], 'be_status_escrow_idx');
        });
    }

    /**
     * ลบตาราง brand_errands
     */
    public function down(): void
    {
        Schema::dropIfExists('brand_errands');
    }
};
