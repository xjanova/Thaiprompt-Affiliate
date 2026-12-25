<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⏱️ ร้านตลาดไทยพร้อมรับออเดอร์พร้อมบอกเวลา + เรียกไรเดอร์ล่วงหน้า (2026-12-25)
 *
 * - prep_minutes  = เวลาทำทั้งหมดที่ร้านบอก (นาที นับจากกดรับ · กดเพิ่มเวลาแล้วรวมที่เพิ่ม)
 * - prep_due_at   = เวลาที่ของน่าจะเสร็จ (ผู้ซื้อ + ไรเดอร์เห็น)
 * - rider_call_at = เวลาที่ระบบจะเรียกไรเดอร์ให้เอง (null = ไม่ต้องเรียกล่วงหน้า / เรียกไปแล้ว)
 *
 * ออเดอร์เดิม + ร้านที่กดรับแบบไม่บอกเวลา = null ทั้งสามช่อง → ทำงานแบบเดิมทุกอย่าง
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('fresh_market_orders', function (Blueprint $table) {
            $this->safeAddColumn($table, 'fresh_market_orders', 'prep_minutes', function (Blueprint $table) {
                $table->unsignedSmallInteger('prep_minutes')->nullable()->after('preparing_at');
            });
            $this->safeAddColumn($table, 'fresh_market_orders', 'prep_due_at', function (Blueprint $table) {
                $table->timestamp('prep_due_at')->nullable()->after('prep_minutes');
            });
            $this->safeAddColumn($table, 'fresh_market_orders', 'rider_call_at', function (Blueprint $table) {
                $table->timestamp('rider_call_at')->nullable()->after('prep_due_at');
            });
        });

        // ตัวกวาดทุกนาทีหา "ถึงเวลาเรียกไรเดอร์" จากคอลัมน์นี้
        $this->safeAddIndex('fresh_market_orders', 'rider_call_at', 'fmo_rider_call_at_idx');
    }

    public function down(): void
    {
        $this->safeDropIndex('fresh_market_orders', 'fmo_rider_call_at_idx');
        $this->safeDropColumn('fresh_market_orders', ['prep_minutes', 'prep_due_at', 'rider_call_at']);
    }
};
