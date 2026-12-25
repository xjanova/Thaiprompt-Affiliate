<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * ร่างสินค้าที่น้อง Eve ช่วยลงให้ (เจ้าของสั่ง 2026-12-25)
     *
     * - open_key       คนละ 1 ร่างที่ยังไม่จบ (unique) — เปิดสองแท็บได้ร่างเดียวกัน จึงหักเงินซ้ำไม่ได้
     * - data           ข้อมูลสินค้าที่ร้านให้มา (ชื่อ ต้นทุน กำไร PV ตัวเลือก ฯลฯ) เก็บไว้จนกว่าจะเสร็จ
     * - photo_path     รูปต้นฉบับที่ร้านถ่าย · studio_path รูปที่ AI ทำให้ (ทั้งคู่อยู่บนดิสก์ส่วนตัว)
     * - attempt        ครั้งที่กด OK (กดใหม่หลังล้มเหลว = ครั้งใหม่ คิดเงินใหม่ เพราะครั้งก่อนคืนเงินแล้ว)
     * - charge_tx_id   รายการหักเงินของครั้งล่าสุด · refund_tx_id รายการคืนเงินของครั้งนั้น
     */
    public function up(): void
    {
        if (Schema::hasTable('eve_product_drafts')) {
            return;
        }

        Schema::create('eve_product_drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique('eve_drafts_uuid_unique');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('open_key', 40)->nullable()->unique('eve_drafts_open_unique');
            $table->string('channel', 10)->nullable()->comment('shop|fresh');
            $table->unsignedBigInteger('shop_id')->nullable()->comment('vendor_stores.id หรือ fresh_market_sellers.id ตาม channel');
            $table->string('status', 15)->default('collecting')->comment('collecting|processing|done|failed|cancelled');
            $table->json('data')->nullable();
            $table->string('asking', 20)->nullable()->comment('คำถามล่าสุดที่น้อง Eve ถาม');
            $table->string('photo_path')->nullable();
            $table->string('studio_path')->nullable();
            $table->decimal('fee_amount', 10, 2)->default(0);
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->unsignedBigInteger('charge_tx_id')->nullable();
            $table->unsignedBigInteger('refund_tx_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('listing_id')->nullable();
            $table->string('failure_code', 40)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->timestamp('processing_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'eve_drafts_user_status_idx');
            $table->index(['status', 'processing_at'], 'eve_drafts_stuck_idx');
        });
    }

    /**
     * ลบตารางร่างสินค้า
     */
    public function down(): void
    {
        Schema::dropIfExists('eve_product_drafts');
    }
};
