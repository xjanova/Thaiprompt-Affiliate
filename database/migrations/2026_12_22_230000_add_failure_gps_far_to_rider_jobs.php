<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🛡️ (2026-12-22) ผลตรวจตำแหน่งตอนไรเดอร์แจ้งว่าส่งไม่สำเร็จเพราะลูกค้า
 *
 * failure_gps_far : true  = GPS บอกว่าไรเดอร์ไม่เคยไปถึงแถวจุดส่ง → ไม่หักค่าวิ่งครึ่งหนึ่งจากเงินคืนลูกค้า
 *                   false = ตรวจแล้วไม่ขัดกัน · null = งานเก่า/ไม่ได้ตรวจ
 *
 * ตัดสินครั้งเดียวตอนงานล้ม เพราะพิกัดถูกลบเมื่อครบ 30 วัน (rider:purge-locations) — คำนวณตอนคืนเงินทีหลังจะได้คนละคำตอบ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('rider_jobs', function (Blueprint $table) {
            $this->safeAddColumn($table, 'rider_jobs', 'failure_gps_far', fn ($t) => $t->boolean('failure_gps_far')->nullable());
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('rider_jobs', ['failure_gps_far']);
    }
};
