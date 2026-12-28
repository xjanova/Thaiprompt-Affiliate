<?php

namespace Database\Seeders;

use App\Services\Sourcing\SourcingCategories;
use Illuminate\Database\Seeder;

/**
 * คำค้นตั้งต้นต่อหมวด สำหรับหาสินค้าเข้าร้านทางการ (มีคำค้นอยู่แล้ว = ข้าม)
 */
class SourcingKeywordSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('ใส่คำค้นตั้งต้น '.SourcingCategories::seedKeywords().' คำ');
    }
}
