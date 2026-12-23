<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ร้านใหม่ฟรีค่า GP เดือนแรก (เจ้าของสั่ง 2026-12-23) — โครงตารางอย่างเดียว ข้อมูลอยู่ในไฟล์ถัดไป
 *
 * 1) vendor_stores.gp_free_until / fresh_market_sellers.gp_free_until
 *    null = ยังไม่เคยได้เดือนฟรี · มีค่า = ฟรีถึงเวลานั้น (และเป็นหลักฐานว่าใช้สิทธิ์ไปแล้ว จึงไม่ล้างค่าทิ้ง)
 *    ใช้ opened_at / subscription_started_at แทนไม่ได้ เพราะสองช่องนั้นถูกเขียนใหม่ทุกครั้งที่เปิดร้าน/เปลี่ยนแพ็กเกจ
 * 2) gp_free_notices — บันทึกว่าเตือนร้านรอบไหนไปแล้ว (unique) คำสั่งเตือนรันซ้ำหรือชนกันก็ไม่ส่งซ้ำ
 */
return new class extends Migration
{
    private const TABLES = ['vendor_stores', 'fresh_market_sellers'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name) || Schema::hasColumn($name, 'gp_free_until')) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dateTime('gp_free_until')->nullable()
                    ->comment('ร้านใหม่ฟรีค่า GP ถึงเวลานี้ (null = ยังไม่เคยได้เดือนฟรี)');
                // คำสั่งเตือนร้านก่อนหมดเดือนฟรีค้นด้วยช่วงวันที่
                $table->index('gp_free_until', $name === 'vendor_stores' ? 'vstore_gp_free_idx' : 'fm_seller_gp_free_idx');
            });
        }

        if (! Schema::hasTable('gp_free_notices')) {
            Schema::create('gp_free_notices', function (Blueprint $table) {
                $table->id();
                $table->string('shop_type', 20)->comment('store = ร้านค้าออนไลน์ | fresh = ร้านตลาดสด');
                $table->unsignedBigInteger('shop_id');
                // แอดมินเลื่อนวันแล้วต้องเตือนรอบใหม่ได้ จึงนับวันสิ้นสุดเป็นส่วนหนึ่งของกุญแจ
                $table->date('free_until');
                $table->unsignedTinyInteger('stage')->comment('เตือนก่อนหมดกี่วัน (7 หรือ 1)');
                $table->timestamp('created_at')->nullable();

                $table->unique(['shop_type', 'shop_id', 'free_until', 'stage'], 'gp_free_notice_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gp_free_notices');

        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'gp_free_until')) {
                Schema::table($name, function (Blueprint $table) use ($name) {
                    $table->dropIndex($name === 'vendor_stores' ? 'vstore_gp_free_idx' : 'fm_seller_gp_free_idx');
                    $table->dropColumn('gp_free_until');
                });
            }
        }
    }
};
