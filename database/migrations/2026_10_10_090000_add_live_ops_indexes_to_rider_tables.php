<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /** งานที่แตะล่าสุด — ภาพรวมศูนย์ปฏิบัติการสดกรอง "งานที่จบใน 30 นาที" + "สถิติวันนี้" ด้วยคอลัมน์นี้ */
    private const JOBS_UPDATED = 'rider_jobs_updated_at_idx';

    /** ไรเดอร์ที่ส่งตำแหน่งมาภายใน 24 ชม. — เดิมไม่มี index ทำให้สแกนตาราง riders ทุกครั้งที่จอ poll */
    private const RIDERS_PING = 'riders_last_location_update_idx';

    /**
     * 🛰️ index สำหรับจอศูนย์ปฏิบัติการสด (GET /api/admin/live-ops/snapshot ทุก 3–5 วินาที)
     *
     * ปลอดภัย: ตารางไม่มี → ข้าม · index มีแล้ว → ข้าม (SafeMigration::safeAddIndex เช็คให้)
     * เพิ่มเฉพาะ index ไม่แตะนิยามคอลัมน์เวลา (ไม่มีกับดัก ON UPDATE ของ MariaDB)
     */
    public function up(): void
    {
        if (Schema::hasTable('rider_jobs')) {
            $this->safeAddIndex('rider_jobs', 'updated_at', self::JOBS_UPDATED);
        }

        if (Schema::hasTable('riders')) {
            $this->safeAddIndex('riders', 'last_location_update', self::RIDERS_PING);
        }
    }

    /**
     * ลบ index ที่เพิ่ม
     */
    public function down(): void
    {
        if (Schema::hasTable('rider_jobs')) {
            $this->safeDropIndex('rider_jobs', self::JOBS_UPDATED);
        }

        if (Schema::hasTable('riders')) {
            $this->safeDropIndex('riders', self::RIDERS_PING);
        }
    }
};
