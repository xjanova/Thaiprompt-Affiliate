<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบหาสินค้าจากแพลตฟอร์มอื่น (เริ่มที่ Lazada) มาขายในร้านทางการ
 *
 * sourcing_workers   เครื่องที่เปิด Chrome + ส่วนขยายไว้
 * sourcing_keywords  คำค้นต่อหมวด + แคมเปญ (มีวันเริ่ม/จบ จำนวนต่อวัน กำไรเฉพาะ)
 * sourcing_jobs      คิวงานที่ส่วนขยายมารับ
 * sourced_products   ต้นทางของสินค้าที่นำเข้าแล้ว + รอบตรวจราคา
 * sourcing_purchases รายการที่ลูกค้าจ่ายแล้วและต้องสั่งต่อที่ต้นทาง
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sourcing_workers')) {
            Schema::create('sourcing_workers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->char('token_hash', 64)->unique('src_workers_token_uq');
                $table->string('token_prefix', 12);
                $table->boolean('is_active')->default(true);
                $table->string('version', 30)->nullable();
                $table->boolean('captcha')->default(false);
                $table->string('captcha_url', 500)->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamp('alerted_at')->nullable();
                $table->string('last_ip', 45)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sourcing_keywords')) {
            Schema::create('sourcing_keywords', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 30)->default('lazada');
                $table->unsignedBigInteger('category_id');
                $table->string('keyword', 150);
                $table->boolean('is_campaign')->default(false);
                $table->string('campaign_name', 150)->nullable();
                $table->unsignedSmallInteger('daily_quota')->nullable();
                $table->decimal('markup_percent', 6, 2)->nullable();
                $table->date('starts_on')->nullable();
                $table->date('ends_on')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('next_page')->default(1);
                $table->timestamp('last_run_at')->nullable();
                $table->timestamps();
                $table->index(['is_active', 'category_id'], 'src_kw_active_cat_idx');
            });
        }

        if (! Schema::hasTable('sourcing_jobs')) {
            Schema::create('sourcing_jobs', function (Blueprint $table) {
                $table->id();
                $table->uuid('public_id')->unique('src_jobs_public_uq');
                $table->string('platform', 30)->default('lazada');
                $table->string('type', 20);
                $table->string('origin', 20);
                $table->string('status', 20)->default('queued');
                $table->unsignedTinyInteger('priority')->default(50);
                $table->json('payload');
                $table->json('result')->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->unsignedBigInteger('keyword_id')->nullable();
                $table->unsignedBigInteger('category_id')->nullable();
                $table->unsignedBigInteger('worker_id')->nullable();
                $table->string('query_key', 191)->nullable();
                $table->string('lease', 40)->nullable();
                $table->timestamp('leased_until')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->string('error_code', 40)->nullable();
                $table->string('error_message', 300)->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'priority', 'id'], 'src_jobs_pick_idx');
                $table->index('parent_id', 'src_jobs_parent_idx');
                $table->index(['query_key', 'created_at'], 'src_jobs_query_idx');
                $table->index('created_at', 'src_jobs_created_idx');
            });
        }

        if (! Schema::hasTable('sourced_products')) {
            Schema::create('sourced_products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
                $table->string('platform', 30);
                $table->string('item_id', 50);
                $table->string('url', 500);
                $table->string('seller_name', 200)->nullable();
                $table->string('origin', 20);
                $table->unsignedBigInteger('keyword_id')->nullable();
                $table->decimal('markup_percent', 6, 2)->nullable();
                $table->decimal('cost', 12, 2);
                $table->decimal('shipping_cost', 10, 2)->default(0);
                $table->decimal('profit', 12, 2)->default(0);
                $table->unsignedInteger('sold_count')->default(0);
                $table->string('status', 20)->default('active');
                $table->string('status_note', 191)->nullable();
                $table->unsignedTinyInteger('fail_count')->default(0);
                $table->timestamp('checked_at')->nullable();
                $table->timestamp('next_check_at')->nullable();
                $table->timestamps();
                $table->unique(['platform', 'item_id'], 'src_products_item_uq');
                $table->unique('product_id', 'src_products_product_uq');
                $table->index(['status', 'next_check_at'], 'src_products_check_idx');
                $table->index(['origin', 'created_at'], 'src_products_origin_idx');
            });
        }

        if (! Schema::hasTable('sourcing_purchases')) {
            Schema::create('sourcing_purchases', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id')->index('src_buy_order_idx');
                $table->unsignedBigInteger('order_item_id')->unique('src_buy_item_uq');
                $table->unsignedBigInteger('product_id')->nullable()->index('src_buy_product_idx');
                $table->string('platform', 30);
                $table->string('item_id', 50);
                $table->string('sku_id', 50)->nullable();
                $table->string('variant_label', 191)->nullable();
                $table->string('url', 500);
                $table->unsignedInteger('quantity');
                $table->decimal('expected_cost', 12, 2);
                $table->decimal('current_cost', 12, 2)->nullable();
                $table->decimal('actual_cost', 12, 2)->nullable();
                $table->string('status', 20)->default('waiting');
                $table->string('external_order_no', 100)->nullable();
                $table->string('tracking_number', 100)->nullable();
                $table->string('carrier', 100)->nullable();
                $table->string('note', 300)->nullable();
                $table->unsignedBigInteger('handled_by')->nullable();
                $table->timestamp('ordered_at')->nullable();
                $table->timestamp('shipped_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'id'], 'src_buy_status_idx');
            });
        }

        // เจ้าของสั่ง 2026-12-28: บวกกำไร 20% (เดิมค่าเริ่มต้น 30) — แก้เฉพาะเมื่อยังเป็นค่าเริ่มต้นเดิม
        if (Schema::hasTable('marketplace_settings')) {
            DB::table('marketplace_settings')
                ->where('setting_key', 'lazada_default_markup_percent')
                ->whereIn('setting_value', ['30', '30.0', '30.00'])
                ->update(['setting_value' => '20', 'updated_at' => now()]);
        }

        // คำค้นตั้งต้นต่อหมวด (ฐานข้อมูลใหม่ที่ยังไม่มีหมวด = SourcingKeywordSeeder ใส่ให้ภายหลัง)
        if (Schema::hasTable('product_categories')) {
            \App\Services\Sourcing\SourcingCategories::seedKeywords();
        }
    }

    public function down(): void
    {
        foreach (['sourcing_purchases', 'sourced_products', 'sourcing_jobs', 'sourcing_keywords', 'sourcing_workers'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
