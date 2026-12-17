<?php

use App\Models\Setting;
use App\Services\GpSplitService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ขยายผังบริหารสายงาน (แบ่ง GP) จาก 5 ชั้นเป็น 20 ชั้น (เจ้าของสั่ง 2026-12-17)
 *
 * อัปเฉพาะเมื่อค่าตั้งยังเป็นตาราง 5 ชั้นเดิม (5/3/2/1/1) ที่ migration แรกตั้งให้ หรือยังไม่มีค่าตั้ง
 * ถ้าแอดมินแก้ตารางเองแล้ว → ไม่ทับ (เขียน log ไว้ให้รู้)
 * ไม่จ่ายเกิน: ตัวเลขต่อชั้นเป็นสัดส่วน ระบบหารด้วยผลรวมเสมอ → ทั้งผังรวมกันไม่เกินก้อนค่าบริหารสายงาน
 */
return new class extends Migration
{
    /**
     * ตั้งตาราง 20 ชั้นค่าเริ่มต้น
     */
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $current = Setting::get(GpSplitService::KEY_MANAGEMENT_LEVELS);
        $weights = array_column(GpSplitService::normalizeLevels($current ?? []), 'percentage');

        if ($current !== null && ! $this->sameWeights($weights, GpSplitService::LEGACY_MANAGEMENT_WEIGHTS)) {
            Log::info('GpSplit: management levels were customised, not expanded to 20', ['weights' => $weights]);

            return;
        }

        Setting::set(
            GpSplitService::KEY_MANAGEMENT_LEVELS,
            json_encode(GpSplitService::defaultLevels()),
            'json',
            'gp_split'
        );
    }

    /**
     * คืนเป็นตาราง 5 ชั้นเดิม เฉพาะเมื่อยังเป็นตาราง 20 ชั้นค่าเริ่มต้น (ไม่ทับที่แอดมินแก้ภายหลัง)
     */
    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $weights = array_column(GpSplitService::normalizeLevels(Setting::get(GpSplitService::KEY_MANAGEMENT_LEVELS, [])), 'percentage');
        if (! $this->sameWeights($weights, GpSplitService::DEFAULT_MANAGEMENT_WEIGHTS)) {
            return;
        }

        Setting::set(
            GpSplitService::KEY_MANAGEMENT_LEVELS,
            json_encode(GpSplitService::weightsToLevels(GpSplitService::LEGACY_MANAGEMENT_WEIGHTS)),
            'json',
            'gp_split'
        );
    }

    /**
     * เทียบตารางสัดส่วนสองชุด (ทศนิยมคลาดได้เล็กน้อย)
     *
     * @param  array<int, int|float>  $a
     * @param  array<int, int|float>  $b
     */
    private function sameWeights(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach (array_values($a) as $i => $w) {
            if (abs((float) $w - (float) $b[$i]) > 0.0001) {
                return false;
            }
        }

        return true;
    }
};
