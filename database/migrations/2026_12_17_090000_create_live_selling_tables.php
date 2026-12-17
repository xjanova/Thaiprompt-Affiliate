<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตารางของระบบไลฟ์สดขายของ (เจ้าของสั่ง 2026-12-16)
     *
     * ผู้ขายเริ่มไลฟ์จากแอป → Cloudflare Stream → คนดูดูบนเว็บ/แอปแล้วสั่งซื้อผ่านตะกร้าเดิม
     * ส่งต่อ (restream) ไป Facebook / YouTube / TikTok ได้ และเก็บค่าบริการจากกระเป๋าเงินของร้าน
     */
    public function up(): void
    {
        // ไลฟ์ 1 ครั้ง
        if (! Schema::hasTable('live_sessions')) {
            Schema::create('live_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained('vendor_stores')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('title', 150);
                $table->string('description', 1000)->nullable();
                $table->string('cover_image', 500)->nullable();
                // scheduled = ตั้งเวลาไว้ / live = กำลังไลฟ์ / ended = จบแล้ว / cancelled = ยกเลิก
                $table->string('status', 20)->default('scheduled');
                // rtmps = อัดเก็บ + ส่งต่อได้ / whip = หน่วงต่ำ แต่อัดเก็บและส่งต่อไม่ได้ (ข้อจำกัดของ Cloudflare)
                $table->string('ingest_mode', 10)->default('rtmps');
                $table->timestamp('scheduled_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->string('ended_reason', 40)->nullable();

                // ข้อมูลจาก Cloudflare Stream (คีย์ส่งภาพเข้ารหัสเสมอ ห้ามส่งให้คนดู)
                $table->string('cf_input_uid', 64)->nullable();
                $table->string('cf_playback_host', 120)->nullable();
                $table->text('cf_rtmps_url')->nullable();
                $table->text('cf_stream_key')->nullable();
                $table->text('cf_whip_url')->nullable();
                $table->text('cf_whep_url')->nullable();
                $table->timestamp('recording_purged_at')->nullable();

                $table->boolean('comments_enabled')->default(true);
                $table->unsignedBigInteger('pinned_product_id')->nullable();
                $table->unsignedInteger('viewer_count')->default(0);
                $table->unsignedInteger('peak_viewers')->default(0);
                $table->unsignedInteger('total_viewers')->default(0);
                $table->unsignedBigInteger('likes_count')->default(0);
                $table->unsignedInteger('comments_count')->default(0);
                $table->timestamp('followers_notified_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'started_at'], 'live_sessions_status_idx');
                $table->index(['store_id', 'status'], 'live_sessions_store_idx');
                $table->index('cf_input_uid', 'live_sessions_cf_input_idx');
            });
        }

        // สินค้าในไลฟ์ (ราคาไลฟ์ + โควตา)
        if (! Schema::hasTable('live_session_products')) {
            Schema::create('live_session_products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                // ราคาพิเศษเฉพาะตอนไลฟ์ (null = ขายราคาปกติ)
                $table->decimal('live_price', 12, 2)->nullable();
                // จำนวนที่ขายราคาไลฟ์ได้ (null = ไม่จำกัด ตามสต็อกจริง)
                $table->unsignedInteger('quota')->nullable();
                // จำนวนที่สั่งไปแล้วระหว่างไลฟ์ (ยกเลิกออเดอร์ = คืน)
                $table->unsignedInteger('sold_qty')->default(0);
                $table->unsignedInteger('per_buyer_limit')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['live_session_id', 'product_id'], 'live_products_unique');
                $table->index('product_id', 'live_products_product_idx');
            });
        }

        // คอมเมนต์ในไลฟ์
        if (! Schema::hasTable('live_comments')) {
            Schema::create('live_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('body', 500);
                $table->boolean('is_seller')->default(false);
                $table->boolean('is_hidden')->default(false);
                $table->unsignedBigInteger('hidden_by')->nullable();
                $table->timestamps();

                $table->index(['live_session_id', 'id'], 'live_comments_session_idx');
                $table->index(['user_id', 'created_at'], 'live_comments_user_idx');
            });
        }

        // ผู้ใช้ที่ร้านห้ามคอมเมนต์ (ผูกกับร้าน ใช้ได้ทุกไลฟ์ของร้านนั้น)
        if (! Schema::hasTable('live_comment_bans')) {
            Schema::create('live_comment_bans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained('vendor_stores')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('banned_by')->nullable();
                $table->string('reason', 255)->nullable();
                $table->timestamps();

                $table->unique(['store_id', 'user_id'], 'live_bans_unique');
            });
        }

        // คนดู (นับจากสัญญาณชีพที่หน้าดูส่งมา)
        if (! Schema::hasTable('live_viewers')) {
            Schema::create('live_viewers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
                // user:{id} หรือ guest:{hash}
                $table->string('viewer_key', 80);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('platform', 20)->nullable();
                $table->timestamp('first_seen_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();

                $table->unique(['live_session_id', 'viewer_key'], 'live_viewers_unique');
                $table->index(['live_session_id', 'last_seen_at'], 'live_viewers_seen_idx');
            });
        }

        // ปลายทางส่งต่อที่ร้านบันทึกไว้ (Facebook / YouTube / TikTok / กำหนดเอง)
        if (! Schema::hasTable('live_restream_destinations')) {
            Schema::create('live_restream_destinations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained('vendor_stores')->cascadeOnDelete();
                $table->string('platform', 20);
                $table->string('label', 100);
                $table->string('rtmp_url', 500);
                // คีย์ของแพลตฟอร์มปลายทาง — เข้ารหัส
                $table->text('stream_key');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['store_id', 'is_active'], 'live_dest_store_idx');
            });
        }

        // การส่งต่อของไลฟ์แต่ละครั้ง (1 แถว = 1 ปลายทาง) + ยอดที่คิดเงินไปแล้ว
        if (! Schema::hasTable('live_session_outputs')) {
            Schema::create('live_session_outputs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
                $table->unsignedBigInteger('destination_id')->nullable();
                $table->string('platform', 20);
                $table->string('label', 100);
                $table->string('cf_output_uid', 64)->nullable();
                // pending = รอเริ่ม / active = กำลังส่ง / stopped = หยุดแล้ว / failed = เริ่มไม่ได้
                $table->string('status', 20)->default('pending');
                $table->string('stop_reason', 40)->nullable();
                $table->string('error', 255)->nullable();
                // free | per_minute | pass (ล็อกตอนเริ่มส่ง)
                $table->string('billing_mode', 20)->default('free');
                $table->decimal('rate_per_minute', 10, 2)->default(0);
                $table->unsignedInteger('billed_minutes')->default(0);
                $table->decimal('fee_amount', 12, 2)->default(0);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('stopped_at')->nullable();
                $table->timestamps();

                $table->index(['live_session_id', 'status'], 'live_outputs_session_idx');
                $table->index('status', 'live_outputs_status_idx');
            });
        }

        // แพ็กส่งต่อรายเดือนของร้าน (โหมดคิดเงินแบบ pass)
        if (! Schema::hasTable('live_restream_passes')) {
            Schema::create('live_restream_passes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained('vendor_stores')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->decimal('price', 12, 2)->default(0);
                $table->unsignedInteger('days')->default(30);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->unsignedBigInteger('wallet_transaction_id')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'expires_at'], 'live_pass_store_idx');
            });
        }
    }

    /**
     * ลบตารางของระบบไลฟ์สด
     */
    public function down(): void
    {
        Schema::dropIfExists('live_restream_passes');
        Schema::dropIfExists('live_session_outputs');
        Schema::dropIfExists('live_restream_destinations');
        Schema::dropIfExists('live_viewers');
        Schema::dropIfExists('live_comment_bans');
        Schema::dropIfExists('live_comments');
        Schema::dropIfExists('live_session_products');
        Schema::dropIfExists('live_sessions');
    }
};
