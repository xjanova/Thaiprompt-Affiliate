<?php

use App\Models\FortuneTellingSetting;
use App\Models\Setting;
use App\Services\GpSplitService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * คืนค่าตาราง % ต่อชั้นของผังผู้บริหาร (แบ่ง GP) เป็นค่าเริ่มต้น 20 ชั้น
 * เมื่อค่าที่เก็บยังเป็น "ตารางผังผู้บริโภค" ที่ migration 2026_12_16_120000 คัดลอกมาให้ตอนแรก
 *
 * ปัญหา: migration แรกตั้ง gp_split.management_levels จาก unilevel_levels (ผังผู้บริโภค)
 *    แล้ว 2026_12_17_090000 ขยายเป็น 20 ชั้นเฉพาะเมื่อตารางเป็น 5/3/2/1/1 พอดี
 *    → เครื่องที่ผังผู้บริโภคเป็นค่าอื่น ยังใช้ตารางผู้บริโภคกับผังผู้บริหารอยู่
 *
 * คืนค่าเฉพาะเมื่อ (ทั้งหมด):
 *  - ค่าที่เก็บ = ตารางผังผู้บริโภคปัจจุบัน (unilevel_levels หรือ unilevel_percentages)
 *  - ไม่มีประวัติแอดมินแก้ key นี้ (accounting_activity_logs action setting.updated ของแถว settings นี้)
 * แอดมินเคยแก้เอง / ค่าไม่ตรง → ไม่ทับ (เขียน log ไว้)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $row = DB::table('settings')->where('key', GpSplitService::KEY_MANAGEMENT_LEVELS)->first();
        if (! $row) {
            // ยังไม่เคยตั้ง → GpSplitService::config() ใช้ค่าเริ่มต้น 20 ชั้นอยู่แล้ว
            return;
        }

        $stored = GpSplitService::normalizeLevels(is_string($row->value) ? json_decode($row->value, true) : $row->value);
        if ($this->same($stored, GpSplitService::defaultLevels())) {
            return;
        }

        // แอดมินเคยบันทึก key นี้ผ่านหน้าแบ่ง GP → ถือว่าตั้งใจ ไม่ทับ
        if (Schema::hasTable('accounting_activity_logs')
            && DB::table('accounting_activity_logs')
                ->where('loggable_type', Setting::class)
                ->where('loggable_id', $row->id)
                ->where('action', 'setting.updated')
                ->exists()) {
            return;
        }

        $matched = false;
        foreach ($this->consumerTables() as $consumer) {
            if ($consumer !== [] && $this->same($stored, $consumer)) {
                $matched = true;
                break;
            }
        }

        if (! $matched) {
            Log::info('GpSplit: management levels differ from consumer table, not reset', ['levels' => $stored]);

            return;
        }

        Setting::set(
            GpSplitService::KEY_MANAGEMENT_LEVELS,
            json_encode(GpSplitService::defaultLevels()),
            'json',
            'gp_split'
        );
        Log::info('GpSplit: management levels reset from consumer table to 20-level default', ['old' => $stored]);
    }

    /**
     * ไม่ย้อน (ค่าเดิมเป็นค่าที่คัดลอกผิดมา)
     */
    public function down(): void
    {
        //
    }

    /**
     * ตารางผังผู้บริโภคที่ migration แรกอาจคัดลอกมา (อ่านตรงจากตาราง ไม่ผ่าน cache)
     *
     * @return array<int, array<int, array{level: int, percentage: float}>>
     */
    private function consumerTables(): array
    {
        $tables = [];

        try {
            if (Schema::hasTable('mlm_global_settings')) {
                $raw = DB::table('mlm_global_settings')->where('key', 'unilevel_levels')->value('value');
                if (is_string($raw)) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $tables[] = GpSplitService::normalizeLevels($this->validRows($decoded));
                    }
                }
            }
        } catch (\Throwable) {
            // อ่านไม่ได้ → ข้าม
        }

        try {
            if (method_exists(FortuneTellingSetting::class, 'resolveUnilevelLevels')) {
                $tables[] = GpSplitService::normalizeLevels($this->validRows((array) FortuneTellingSetting::resolveUnilevelLevels()));
            }
        } catch (\Throwable) {
            // อ่านไม่ได้ → ข้าม
        }

        return $tables;
    }

    /**
     * แถว {level, percentage} ที่ใช้ได้ (กติกาเดียวกับ rowsToLevels ของ migration แรก)
     *
     * @return array<int, array{level: int, percentage: float}>
     */
    private function validRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (is_array($row) && isset($row['level'], $row['percentage']) && is_numeric($row['percentage'])
                && (int) $row['level'] >= 1 && (int) $row['level'] <= GpSplitService::MAX_LEVELS) {
                $out[] = ['level' => (int) $row['level'], 'percentage' => (float) $row['percentage']];
            }
        }

        return $out;
    }

    /**
     * เทียบตาราง [{level, percentage}] สองชุด (ทศนิยมคลาดได้เล็กน้อย)
     */
    private function same(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach (array_values($a) as $i => $row) {
            $other = array_values($b)[$i];
            if ((int) $row['level'] !== (int) $other['level'] || abs((float) $row['percentage'] - (float) $other['percentage']) > 0.0001) {
                return false;
            }
        }

        return true;
    }
};
