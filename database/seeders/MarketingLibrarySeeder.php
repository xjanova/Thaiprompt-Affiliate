<?php

namespace Database\Seeders;

use App\Services\MarketingLibraryService;
use Illuminate\Database\Seeder;

/**
 * ใส่คลิปชุดแรกของช่องไทยพร้อมในคลังสื่อการตลาด (รันซ้ำได้ ไม่ทับรายการเดิม)
 *
 * เอกสารไม่ได้ seed เพราะไฟล์ไม่อยู่ใน git (repo เป็นสาธารณะ) ใช้ php artisan marketing:library-import แทน
 */
class MarketingLibrarySeeder extends Seeder
{
    public function run(): void
    {
        $added = app(MarketingLibraryService::class)->seedClips();
        $this->command?->info("🎬 คลังสื่อการตลาด: เพิ่มคลิป {$added} รายการ");
    }
}
