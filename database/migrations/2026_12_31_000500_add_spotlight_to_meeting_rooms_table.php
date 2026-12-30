<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สวิตช์ของหัวห้อง: จอใหญ่ตามคนที่กำลังพูด (ค่าเริ่มต้น = ปิด เห็นทุกคนเท่ากัน)
     */
    public function up(): void
    {
        Schema::table('meeting_rooms', function (Blueprint $table) {
            if (! Schema::hasColumn('meeting_rooms', 'spotlight')) {
                $table->boolean('spotlight')->default(false)->after('multi_device');
            }
        });
    }

    /**
     * ลบสวิตช์สปอตไลต์
     */
    public function down(): void
    {
        Schema::table('meeting_rooms', function (Blueprint $table) {
            if (Schema::hasColumn('meeting_rooms', 'spotlight')) {
                $table->dropColumn('spotlight');
            }
        });
    }
};
