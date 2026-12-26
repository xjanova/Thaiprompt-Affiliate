<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * unique index กันจ่ายคอมซ้ำ (1 บิล + 1 ผู้รับ + 1 ชั้น = 1 แถว) เป็น backstop ที่ DB
     *
     * - tarot_commissions: ไม่เคยมี unique เลย (TarotCommissionService ไม่มีด่านกันเรียกซ้ำจนถึง 2026-11-22)
     * - fortune_commissions: ตารางสร้างพร้อม fc_reading_user_level_unique แต่ migration สร้างตารางข้ามทั้งไฟล์
     *   ถ้าตารางมีอยู่ก่อน (hasTable) → ฐานที่สร้างตารางเองก่อนหน้านั้นอาจไม่มี index · FortuneCommissionService อ้างว่ามี
     *
     * ⚠️ มีแถวซ้ำอยู่ก่อน → log รายการแล้ว "ข้าม" ตารางนั้น (ไม่ลบข้อมูล ไม่ทำ deploy พัง) — ซ่อมข้อมูลแล้ว migrate ใหม่
     */
    private const TARGETS = [
        'tarot_commissions' => [['tarot_reading_id', 'user_id', 'level'], 'tc_reading_user_level_unique'],
        'fortune_commissions' => [['fortune_reading_id', 'user_id', 'level'], 'fc_reading_user_level_unique'],
    ];

    public function up(): void
    {
        foreach (self::TARGETS as $table => [$columns, $index]) {
            if (! Schema::hasTable($table) || Schema::hasIndex($table, $index)) {
                continue;
            }

            $duplicates = DB::table($table)
                ->select(array_merge($columns, [DB::raw('COUNT(*) as cnt')]))
                ->groupBy($columns)
                ->havingRaw('COUNT(*) > 1')
                ->limit(200)
                ->get();

            if ($duplicates->isNotEmpty()) {
                Log::error("พบคอมมิชชันซ้ำใน {$table} — ข้ามการสร้าง unique index {$index} (ต้องตรวจ/ซ่อมข้อมูลก่อน)", [
                    'duplicates' => $duplicates->map(fn ($d) => (array) $d)->all(),
                ]);

                continue;
            }

            Schema::table($table, function (Blueprint $t) use ($columns, $index) {
                $t->unique($columns, $index);
            });
        }
    }

    /**
     * ลบเฉพาะ index ของ tarot (fortune สร้างมากับตารางตั้งแต่แรก ไม่ถอดออก)
     */
    public function down(): void
    {
        if (Schema::hasTable('tarot_commissions') && Schema::hasIndex('tarot_commissions', 'tc_reading_user_level_unique')) {
            Schema::table('tarot_commissions', function (Blueprint $t) {
                $t->dropUnique('tc_reading_user_level_unique');
            });
        }
    }
};
