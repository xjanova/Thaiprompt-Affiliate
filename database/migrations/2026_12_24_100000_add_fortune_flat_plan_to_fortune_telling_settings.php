<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 💰 (2026-12-24) แผนค่าแนะนำอัตราเดียวทุกช่องทาง
     *
     * เจ้าของสั่ง: บิล 99 บาทขึ้นไป สายตรง 20 บาท ชั้นสอง 2 บาททุกบิล · บิลต่ำกว่า 99 ไม่ปัน
     *   ใช้กับบิลใหม่ตั้งแต่ขึ้นระบบ → เปิดให้แถวตั้งค่าที่มีอยู่ทันที (ค่าแนะนำที่จ่ายไปแล้วไม่ถูกแตะ)
     */
    public function up(): void
    {
        $isNew = ! Schema::hasColumn('fortune_telling_settings', 'fortune_flat_plan_enabled');

        Schema::table('fortune_telling_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('fortune_telling_settings', 'fortune_flat_plan_enabled')) {
                $table->boolean('fortune_flat_plan_enabled')->default(false);
            }
            foreach (['fortune_flat_min_bill' => 99, 'fortune_flat_l1_amount' => 20, 'fortune_flat_l2_amount' => 2] as $column => $default) {
                if (! Schema::hasColumn('fortune_telling_settings', $column)) {
                    $table->decimal($column, 10, 2)->default($default);
                }
            }
        });

        // เปิดครั้งเดียวตอนสร้างคอลัมน์ — รันซ้ำแล้วไม่ทับค่าที่แอดมินปิดไว้
        if ($isNew) {
            DB::table('fortune_telling_settings')->update(['fortune_flat_plan_enabled' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('fortune_telling_settings', function (Blueprint $table) {
            foreach (['fortune_flat_plan_enabled', 'fortune_flat_min_bill', 'fortune_flat_l1_amount', 'fortune_flat_l2_amount'] as $column) {
                if (Schema::hasColumn('fortune_telling_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
