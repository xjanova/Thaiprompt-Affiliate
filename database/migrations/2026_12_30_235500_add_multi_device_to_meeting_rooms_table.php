<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สวิตช์ของหัวห้อง: ไอดีเดียวเข้าห้องพร้อมกันได้หลายเครื่อง (ค่าเริ่มต้น = ได้)
     */
    public function up(): void
    {
        Schema::table('meeting_rooms', function (Blueprint $table) {
            if (! Schema::hasColumn('meeting_rooms', 'multi_device')) {
                $table->boolean('multi_device')->default(true)->after('locked');
            }
        });
    }

    /**
     * ลบสวิตช์เข้าหลายเครื่อง
     */
    public function down(): void
    {
        Schema::table('meeting_rooms', function (Blueprint $table) {
            if (Schema::hasColumn('meeting_rooms', 'multi_device')) {
                $table->dropColumn('multi_device');
            }
        });
    }
};
