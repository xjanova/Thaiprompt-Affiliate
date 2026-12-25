<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🎓 (2026-12-25) ร้านใหม่ / ไรเดอร์ใหม่ต้องสอบผ่านห้องเรียนก่อน (ดู App\Services\Classroom\TrainingGate)
 *
 * คอลัมน์ default = true → แถวที่สร้างหลังจากนี้ติดด่าน
 * แถวที่ "ทำงานอยู่แล้ว" ตั้งเป็น false ครั้งเดียวตอนเพิ่มคอลัมน์ (รันซ้ำไม่ยกเว้นร้านใหม่เพิ่ม)
 */
return new class extends Migration
{
    private const TABLES = ['riders', 'fresh_market_sellers', 'vendor_stores'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name) || Schema::hasColumn($name, 'training_required')) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) {
                $table->boolean('training_required')->default(true);
            });

            $query = DB::table($name);

            // ใบสมัครที่ยังไม่ผ่านการอนุมัติ = ยังเป็นรายใหม่ ต้องสอบ
            if ($name === 'riders') {
                $query->where(fn ($q) => $q->whereIn('status', ['approved', 'suspended'])->orWhereNotNull('approved_at'));
            } elseif ($name === 'vendor_stores') {
                $query->where(fn ($q) => $q->whereIn('status', ['active', 'suspended'])->orWhere('is_active', true));
            }

            $query->update(['training_required' => false]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'training_required')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropColumn('training_required');
                });
            }
        }
    }
};
