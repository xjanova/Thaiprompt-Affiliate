<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ผูกรายการสั่งซื้อกับเครื่อง Chrome ที่เตรียมไว้ เพราะแต่ละเครื่องใช้บัญชีและวิธีจ่ายของ Lazada คนละชุดได้
 *
 * ไม่ใช้ foreign key: ยกเลิกเครื่องแล้วรายการเก่าต้องยังอยู่ครบ
 */
return new class extends Migration
{
    /** ตาราง => [คอลัมน์ใหม่, วางต่อจาก] */
    private const COLUMNS = [
        'sourcing_purchases' => ['worker_id', 'payment_method'],
        'sourcing_jobs' => ['for_worker_id', 'worker_id'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => [$column, $after]) {
            if (! Schema::hasColumn($name, $column)) {
                Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger($column)->nullable()->after($after));
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => [$column]) {
            if (Schema::hasColumn($name, $column)) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
