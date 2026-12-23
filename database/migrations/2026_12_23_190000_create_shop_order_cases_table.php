<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เรื่องที่ร้านปฏิเสธ/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว (2026-12-23)
 *
 * เจ้าของระบบ: "ร้านที่ไม่รับออเดอร์ที่จ่ายเงินแล้ว หรือปฏิเสธ ให้ร้านใส่เหตุผล
 * ถ้าเหตุผลไม่ดีก็มีสิทธิ์แรงก์หรือดาวร้านลดลง แอดมินต้องเห็นและพิจารณา"
 *
 * 1 แถว = 1 ออเดอร์ + 1 ร้าน + 1 ชนิดเรื่อง (ใช้ร่วมกันทั้งร้านค้าออนไลน์และตลาดสด)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shop_order_cases')) {
            return;
        }

        Schema::create('shop_order_cases', function (Blueprint $table) {
            $table->id();

            // ออเดอร์ต้นทาง: order = ร้านค้าออนไลน์ · fresh_market_order = ตลาดสด
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id');
            $table->string('order_no', 60);

            // บัญชี/ร้านที่ถูกลบแล้วเรื่องยังอยู่ให้แอดมินดูย้อนหลังได้
            $table->foreignId('seller_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vendor_store_id')->nullable()->constrained('vendor_stores')->nullOnDelete();
            $table->foreignId('fresh_market_seller_id')->nullable()->constrained('fresh_market_sellers')->nullOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();

            // declined = ยกเลิกก่อนรับ · cancelled_after_accept = รับแล้วค่อยยกเลิก · not_accepted = ปล่อยไว้ไม่กดรับ
            $table->string('kind', 30);
            $table->string('reason_code', 40)->nullable();
            $table->string('reason_text', 500)->nullable();
            $table->timestamp('reason_given_at')->nullable();
            $table->string('channel', 10)->default('system');

            $table->boolean('was_paid')->default(true);
            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedInteger('waited_minutes')->nullable();
            $table->unsignedInteger('accepted_after_minutes')->nullable();

            // waiting_reason | open | accepted_reason | warned | penalized | voided
            $table->string('status', 20)->default('waiting_reason');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('admin_notified_at')->nullable();

            // ผลพิจารณา (เขียนผ่าน ShopOrderCaseService เท่านั้น)
            $table->unsignedTinyInteger('penalty_stars')->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('admin_note', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            // ทุกครั้งที่แอดมินตัดสิน/ยกเลิกผล: ใคร เมื่อไร ทำอะไร หมายเหตุอะไร
            $table->json('decisions')->nullable();

            $table->timestamps();

            // กดซ้ำ/รันซ้ำต้องไม่ได้เรื่องซ้ำ
            $table->unique(['source_type', 'source_id', 'seller_user_id', 'kind'], 'soc_source_seller_kind_uq');
            $table->index(['status', 'opened_at'], 'soc_status_opened_idx');
            $table->index(['seller_user_id', 'created_at'], 'soc_seller_created_idx');
            $table->index(['vendor_store_id', 'status'], 'soc_store_status_idx');
            $table->index(['fresh_market_seller_id', 'status'], 'soc_fms_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_order_cases');
    }
};
