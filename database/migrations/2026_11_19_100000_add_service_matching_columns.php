<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เติมคอลัมน์ที่ระบบจับคู่ช่างกับงานบริการใช้อยู่แล้วแต่ไม่เคยมีในตาราง
     *
     * - service_areas.radius_km : รัศมีของพื้นที่ (โค้ดหาช่างอ้างถึง แต่ตารางไม่มี → SQL พังทุกครั้งที่ลูกค้ามีพิกัด)
     * - service_providers.service_all_areas : ช่างที่รับงานทุกพื้นที่ (ใช้รัศมี max_distance_km จากตำแหน่งช่างแทน)
     *
     * ⚠️ เป็น ALTER TABLE → ห้ามใช้ hasTable()+return เช็คทีละคอลัมน์แทน
     */
    public function up(): void
    {
        if (Schema::hasTable('service_areas') && ! Schema::hasColumn('service_areas', 'radius_km')) {
            Schema::table('service_areas', function (Blueprint $table) {
                $table->decimal('radius_km', 6, 2)->default(15)->after('center_longitude')
                    ->comment('รัศมีพื้นที่ให้บริการ (กม.) นับจากจุดศูนย์กลาง');
            });
        }

        if (Schema::hasTable('service_providers') && ! Schema::hasColumn('service_providers', 'service_all_areas')) {
            Schema::table('service_providers', function (Blueprint $table) {
                $table->boolean('service_all_areas')->default(false)->after('max_distance_km')
                    ->comment('รับงานทุกพื้นที่ภายในรัศมี max_distance_km จากตำแหน่งช่าง');
            });
        }
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        if (Schema::hasColumn('service_areas', 'radius_km')) {
            Schema::table('service_areas', fn (Blueprint $table) => $table->dropColumn('radius_km'));
        }

        if (Schema::hasColumn('service_providers', 'service_all_areas')) {
            Schema::table('service_providers', fn (Blueprint $table) => $table->dropColumn('service_all_areas'));
        }
    }
};
