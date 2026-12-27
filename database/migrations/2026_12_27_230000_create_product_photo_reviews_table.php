<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📷 (เจ้าของสั่ง 2026-12-27) รูปหลักไม่ผ่าน AI แต่ร้านยืนยันใช้ → รอแอดมินอนุมัติก่อนขึ้นขาย
 *
 * product_photo_reviews : คิวให้แอดมินตัดสิน (สินค้าร้าน e-commerce และตลาดไทยพร้อมใช้ตารางเดียวกัน)
 * photo_review_status   : pending | rejected = สินค้าขึ้นขายไม่ได้ · null = ปกติ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        if (! Schema::hasTable('product_photo_reviews')) {
            Schema::create('product_photo_reviews', function (Blueprint $table) {
                $table->id();
                $table->string('reviewable_type', 120);
                $table->unsignedBigInteger('reviewable_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('product_name');
                $table->string('image_path', 500);
                $table->string('issue', 500);
                $table->string('status', 20)->default('pending');
                // ก่อนถูกพักขาย สินค้าเปิดขายอยู่ไหม — อนุมัติแล้วคืนสถานะเดิม
                $table->boolean('was_selling')->default(true);
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();

                $table->index(['reviewable_type', 'reviewable_id'], 'photo_reviews_item_idx');
                $table->index(['status', 'id'], 'photo_reviews_status_idx');
            });
        }

        foreach (['products', 'fresh_market_listings'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $this->safeAddColumn($table, $name, 'photo_review_status', fn ($t) => $t->string('photo_review_status', 20)->nullable());
            });
        }
    }

    public function down(): void
    {
        $this->safeDropColumn('products', ['photo_review_status']);
        $this->safeDropColumn('fresh_market_listings', ['photo_review_status']);
        Schema::dropIfExists('product_photo_reviews');
    }
};
