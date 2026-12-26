<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * แบรนด์ร้านดัง (KFC, Swensen's, พันธุ์ไทย, 7-Eleven) + พิกัดสาขา
 *
 * ใช้แสดงตำแหน่งสาขาใกล้ผู้ซื้อเท่านั้น — แบรนด์เหล่านี้ไม่ใช่ร้านในระบบ และยังสั่งซื้อผ่านเราไม่ได้
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shop_brands')) {
            Schema::create('shop_brands', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('name', 120);
                $table->string('category', 120)->nullable();
                $table->string('icon', 60)->default('fa-store');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('shop_brand_branches')) {
            Schema::create('shop_brand_branches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shop_brand_id')->constrained('shop_brands')->onDelete('cascade');
                $table->string('source', 20)->default('osm');
                $table->string('source_ref', 40);
                $table->string('label', 120)->nullable();
                $table->string('landmark', 120)->nullable();
                $table->string('district', 80)->nullable();
                $table->string('province', 80)->nullable();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->string('hours_text', 80)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['shop_brand_id', 'source', 'source_ref'], 'sbb_source_unique');
                $table->index(['shop_brand_id', 'latitude', 'longitude'], 'sbb_geo_idx');
                $table->index(['shop_brand_id', 'province'], 'sbb_province_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_brand_branches');
        Schema::dropIfExists('shop_brands');
    }
};
