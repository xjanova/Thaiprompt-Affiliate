<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เก็บที่มาของภาษีในคำขอถอนเงิน
     *
     * - tax_platform_share = ภาษีส่วนที่แพลตฟอร์มออกให้ (ไม่ได้หักจากผู้ถอน)
     * - tax_breakdown = ยอดถอนแยกตามที่มาของเงิน พร้อมอัตราและภาษีแต่ละส่วน
     *
     * คำขอเก่าไม่มีรายละเอียดนี้ (0 / null) — ยอดภาษีเดิมในคำขอไม่ถูกแตะ
     */
    public function up(): void
    {
        if (! Schema::hasTable('withdrawal_requests')) {
            return;
        }

        Schema::table('withdrawal_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('withdrawal_requests', 'tax_platform_share')) {
                $table->decimal('tax_platform_share', 20, 2)->default(0)->after('tax');
            }
            if (! Schema::hasColumn('withdrawal_requests', 'tax_breakdown')) {
                $table->json('tax_breakdown')->nullable()->after('net_amount');
            }
        });
    }

    /**
     * ลบคอลัมน์ที่เพิ่มเข้าไป
     */
    public function down(): void
    {
        if (! Schema::hasTable('withdrawal_requests')) {
            return;
        }

        Schema::table('withdrawal_requests', function (Blueprint $table) {
            foreach (['tax_platform_share', 'tax_breakdown'] as $column) {
                if (Schema::hasColumn('withdrawal_requests', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
