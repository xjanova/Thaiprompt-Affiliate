<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เพิ่มเพดานโอนอัตโนมัติรวมต่อวัน (ว่าง = ไม่โอนอัตโนมัติ รอแอดมินกดเอง)
     */
    public function up(): void
    {
        if (! Schema::hasTable('bank_payout_settings') || Schema::hasColumn('bank_payout_settings', 'max_auto_daily_amount')) {
            return;
        }

        Schema::table('bank_payout_settings', function (Blueprint $table) {
            $table->decimal('max_auto_daily_amount', 15, 2)->nullable()->after('max_auto_amount');
        });
    }

    /**
     * ลบคอลัมน์ที่เพิ่มเข้าไป
     */
    public function down(): void
    {
        if (Schema::hasColumn('bank_payout_settings', 'max_auto_daily_amount')) {
            Schema::table('bank_payout_settings', function (Blueprint $table) {
                $table->dropColumn('max_auto_daily_amount');
            });
        }
    }
};
