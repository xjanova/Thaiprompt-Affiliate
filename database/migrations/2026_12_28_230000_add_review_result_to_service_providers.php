<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ผลตรวจใบสมัครผู้รับงานช่างและบริการ
 *
 * หน้าแอดมินบันทึกเหตุผลที่ไม่อนุมัติกับวันที่อนุมัติอยู่แล้ว แต่ตารางไม่มีสองคอลัมน์นี้ ค่าจึงหายเงียบ ๆ
 * ผู้สมัครไม่เคยรู้ว่าต้องแก้อะไร
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_providers', 'rejection_reason')) {
            Schema::table('service_providers', function (Blueprint $table) {
                $table->text('rejection_reason')->nullable()->after('verification_status');
            });
        }

        if (! Schema::hasColumn('service_providers', 'verified_at')) {
            Schema::table('service_providers', function (Blueprint $table) {
                $table->timestamp('verified_at')->nullable()->after('rejection_reason');
            });
        }
    }

    public function down(): void
    {
        foreach (['verified_at', 'rejection_reason'] as $column) {
            if (Schema::hasColumn('service_providers', $column)) {
                Schema::table('service_providers', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
