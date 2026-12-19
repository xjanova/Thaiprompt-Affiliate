<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmGlobalSetting;
use App\Models\Rank;
use App\Services\ConsumerTreeReadService;
use App\Services\GpSplitService;
use App\Services\MlmTeamTransferService;
use App\Services\OverpayProtectionService;
use Illuminate\Http\Request;

class MlmGlobalSettingController extends Controller
{
    public function index()
    {
        $settings = MlmGlobalSetting::where('is_visible', true)
            ->orderBy('group')
            ->orderBy('sort_order')
            ->get()
            ->groupBy('group');

        // Calculate current commission percentage for overpay warning
        $currentCommissionPercentage = $this->calculateTotalCommissionPercentage();

        // (2026-12-18) ส่งค่าตั้งจริงมากับหน้า — เดิมหน้าโหลดผ่าน AJAX ทีหลัง ถ้ากดบันทึกก่อนโหลดเสร็จ
        // ค่าเริ่มต้นในหน้า (เช่น binary_enabled = true) จะถูกเขียนทับของจริง
        $initial = MlmGlobalSetting::getAll();

        return view('admin.mlm.settings.index', [
            'settings' => $settings,
            'currentCommissionPercentage' => $currentCommissionPercentage,
            'initial' => $initial,
            'binaryOn' => filter_var($initial['binary_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'maxCommissionPercentage' => (float) ($initial['max_commission_percentage'] ?? 40),
            'consumerLevels' => \App\Services\ConsumerTreeReadService::MAX_LEVELS,
        ]);
    }

    /**
     * Calculate total commission percentage for overpay warning
     */
    protected function calculateTotalCommissionPercentage(): float
    {
        $unilevelLevels = MlmGlobalSetting::get('unilevel_levels', []);
        $binaryMatchPercentage = MlmGlobalSetting::get('binary_match_percentage', 0);

        $unilevelTotal = 0;
        if (is_array($unilevelLevels)) {
            foreach ($unilevelLevels as $level) {
                $unilevelTotal += $level['percentage'] ?? 0;
            }
        }

        // Estimate binary (assuming 50% weak leg)
        $binaryEstimate = $binaryMatchPercentage * 0.5;

        return $unilevelTotal + $binaryEstimate;
    }

    /**
     * Get settings for AJAX
     */
    public function getSettings(Request $request)
    {
        $group = $request->get('group');

        if ($group) {
            $settings = MlmGlobalSetting::getByGroup($group);
        } else {
            $settings = MlmGlobalSetting::getAll();
        }

        return response()->json([
            'success' => true,
            'settings' => $settings,
        ]);
    }

    /**
     * หน้าเครื่องคิดเลขแผนปัจจุบัน
     *
     * แผนปัจจุบัน: คอม PV ผังผู้บริโภค 5 ชั้น (ตัวคูณยศของผู้รับ) + แบ่งค่า GP ของออเดอร์
     * (แพลตฟอร์ม / CEO / คีย์แมน / ผังผู้บริหาร 20 ชั้น) — Binary เป็นระบบเดิม ไม่อยู่ในเครื่องคิดเลขนี้
     */
    public function calculator(ConsumerTreeReadService $consumerTree, GpSplitService $gpSplit)
    {
        $gpConfig = $gpSplit->config();

        return view('admin.mlm.calculator', [
            'consumerRates' => $consumerTree->rates(),
            'maxConsumerLevels' => ConsumerTreeReadService::MAX_LEVELS,
            'unilevelEnabled' => (bool) MlmGlobalSetting::get('unilevel_enabled', true),
            'commissionPerPv' => (float) MlmGlobalSetting::get('commission_per_pv', 1),
            'globalPvRate' => (float) MlmGlobalSetting::get('global_pv_rate', 1),
            'maxRankMultiplier' => (float) MlmGlobalSetting::get('max_rank_bonus_multiplier', 5.0),
            'ranks' => Rank::query()
                ->where('is_active', true)
                ->orderBy('level')
                ->get(['id', 'name', 'level', 'bonus_multiplier']),
            'gpConfig' => $gpConfig,
            'gpConfigErrors' => GpSplitService::validateConfig($gpConfig),
        ]);
    }

    /**
     * คำนวณตัวอย่างตามแผนปัจจุบัน (อ่านอย่างเดียว ไม่บันทึกอะไร)
     *
     * - คอม PV ผังผู้บริโภค: ชั้น 1–5 ตาม ConsumerTreeReadService::rates()
     *   สูตรเดียวกับ engine: PV × % ÷ 100 × commission_per_pv × ตัวคูณยศของผู้รับ (เพดาน max_rank_bonus_multiplier)
     *   → เพดานต่อชั้น (ถ้าตั้ง) → ปัดลงเป็นสตางค์
     * - แบ่งค่า GP: คิดเป็นสตางค์ ปัดลง เศษตกแพลตฟอร์ม เหมือน GpSplitService::plan()
     *   ชั้นผังผู้บริหาร = สัดส่วนของก้อนค่าบริหารสายงาน (หารด้วยผลรวม) · ชั้นที่ไม่มีคนจริง → กระเป๋ากลาง
     */
    public function previewCalculation(Request $request, ConsumerTreeReadService $consumerTree, GpSplitService $gpSplit)
    {
        $validated = $request->validate([
            'sales_amount' => 'required|numeric|min:0|max:100000000',
            'pv' => 'nullable|numeric|min:0|max:100000000',
            'gp_amount' => 'nullable|numeric|min:0|max:100000000',
            'rank_multiplier' => 'nullable|numeric|min:0|max:100',
            'downline_counts' => 'nullable|array|max:'.ConsumerTreeReadService::MAX_LEVELS,
            'downline_counts.*' => 'nullable|integer|min:0|max:10000000',
        ]);

        $salesAmount = (float) $validated['sales_amount'];
        $pvRate = (float) MlmGlobalSetting::get('global_pv_rate', 1);
        // ไม่กรอก PV → ใช้อัตรากลาง (เหมือนสินค้าที่ไม่ได้ตั้ง PV เอง)
        $pv = isset($validated['pv']) && $validated['pv'] !== null ? (float) $validated['pv'] : $salesAmount * $pvRate;
        $commissionPerPv = (float) MlmGlobalSetting::get('commission_per_pv', 1);
        $unilevelEnabled = (bool) MlmGlobalSetting::get('unilevel_enabled', true);

        // ตัวคูณยศของผู้รับ — engine จำกัดไม่เกิน max_rank_bonus_multiplier
        $maxMultiplier = (float) MlmGlobalSetting::get('max_rank_bonus_multiplier', 5.0);
        $requestedMultiplier = isset($validated['rank_multiplier']) && $validated['rank_multiplier'] !== null
            ? (float) $validated['rank_multiplier']
            : 1.0;
        $multiplier = $requestedMultiplier > 0 ? min($requestedMultiplier, $maxMultiplier) : 1.0;
        $maxPerLevel = MlmGlobalSetting::positiveCap('unilevel_max_commission_per_level');
        $counts = array_values($validated['downline_counts'] ?? []);

        // ═══ คอม PV ผังผู้บริโภค 5 ชั้น ═══
        $consumerLevels = [];
        $consumerPerSale = 0.0;
        $consumerTeamTotal = 0.0;
        $percentSum = 0.0;
        foreach ($consumerTree->rates() as $rate) {
            $level = (int) $rate['level'];
            $pct = (float) $rate['percentage'];
            $base = $pv * $pct / 100 * $commissionPerPv;
            $amount = $base * $multiplier;
            $capped = false;
            if ($maxPerLevel !== null && $amount > $maxPerLevel) {
                $amount = $maxPerLevel;
                $capped = true;
            }
            // ปัดลงเป็นสตางค์เหมือน engine
            $amount = $unilevelEnabled ? max(0.0, floor(round($amount * 100, 6)) / 100) : 0.0;
            $count = isset($counts[$level - 1]) && $counts[$level - 1] !== null ? (int) $counts[$level - 1] : null;

            $consumerLevels[] = [
                'level' => $level,
                'percentage' => $pct,
                'base_amount' => round($base, 2),
                'amount' => $amount,
                'capped' => $capped,
                'downline_count' => $count,
                // ถ้ากรอกจำนวนคนในชั้น: สมมติว่าทุกคนในชั้นนั้นซื้อยอดนี้ 1 ครั้ง → ผู้รับได้เท่าไร
                'level_total' => $count !== null ? round($amount * $count, 2) : null,
            ];
            $consumerPerSale += $amount;
            $percentSum += $pct;
            if ($count !== null) {
                $consumerTeamTotal += $amount * $count;
            }
        }

        // งบรวมสูงสุดต่อออเดอร์ = PV × commission_per_pv × max_commission_percentage (OverpayProtectionService)
        $maxCommissionPercentage = (float) MlmGlobalSetting::get('max_commission_percentage', 40);
        $pvPool = $pv * $commissionPerPv;
        $percentOfPool = $pvPool > 0 ? $consumerPerSale / $pvPool * 100 : 0.0;

        // ═══ แบ่งค่า GP ═══
        $gp = isset($validated['gp_amount']) && $validated['gp_amount'] !== null ? (float) $validated['gp_amount'] : 0.0;
        $gpBreakdown = $this->gpBreakdown($gpSplit->config(), $gp);

        return response()->json([
            'success' => true,
            'sales_amount' => round($salesAmount, 2),
            'pv' => round($pv, 2),
            'pv_rate' => $pvRate,
            'commission_per_pv' => $commissionPerPv,
            'unilevel_enabled' => $unilevelEnabled,
            'rank_multiplier' => $multiplier,
            'rank_multiplier_capped' => $requestedMultiplier > $maxMultiplier,
            'max_rank_multiplier' => $maxMultiplier,
            'max_per_level' => $maxPerLevel,
            'consumer' => [
                'max_levels' => ConsumerTreeReadService::MAX_LEVELS,
                'levels' => $consumerLevels,
                'percent_sum' => round($percentSum, 4),
                'per_sale_total' => round($consumerPerSale, 2),
                'team_total' => $counts !== [] ? round($consumerTeamTotal, 2) : null,
                'pv_pool' => round($pvPool, 2),
                'percent_of_pool' => round($percentOfPool, 2),
                'max_commission_percentage' => $maxCommissionPercentage,
                'is_over_budget' => $percentOfPool > $maxCommissionPercentage,
            ],
            'gp' => $gpBreakdown,
        ]);
    }

    /**
     * แบ่งก้อน GP ตามค่าตั้งปัจจุบัน — เลขคณิตเดียวกับ GpSplitService::plan() (สตางค์ ปัดลง เศษตกแพลตฟอร์ม)
     * แต่ไม่ไล่ผังจริง: แสดงยอดต่อชั้นเมื่อทุกชั้นมีผู้รับ (ชั้นที่ไม่มีคนจริง → กระเป๋ากลาง)
     *
     * @param  array<string, mixed>  $config  GpSplitService::config()
     * @return array<string, mixed>
     */
    protected function gpBreakdown(array $config, float $gp): array
    {
        $cents = (int) round(max(0.0, $gp) * 100);
        $share = fn (float $pct, int $base) => (int) floor($base * $pct / 100 + 1e-9);

        $ceoCents = $share((float) $config['ceo_percent'], $cents);
        $keymenCents = $share((float) $config['keymen_percent'], $cents);
        $mgmtCents = $share((float) $config['management_percent'], $cents);
        $platformCents = $cents - $ceoCents - $keymenCents - $mgmtCents;

        // คีย์แมนแบ่งเท่ากัน เศษสตางค์ตกแพลตฟอร์ม
        $keymenCount = count($config['keymen_user_ids']);
        $keymanEachCents = $keymenCount > 0 ? intdiv($keymenCents, $keymenCount) : 0;
        if ($keymenCount > 0) {
            $platformCents += $keymenCents - $keymanEachCents * $keymenCount;
        }

        $weightSum = array_sum(array_column($config['management_levels'], 'percentage'));
        $levels = [];
        $mgmtAllocated = 0;
        foreach ($config['management_levels'] as $row) {
            $levelCents = $weightSum > 0
                ? (int) floor($mgmtCents * (float) $row['percentage'] / $weightSum + 1e-9)
                : 0;
            $mgmtAllocated += $levelCents;
            $levels[] = [
                'level' => (int) $row['level'],
                'weight' => (float) $row['percentage'],
                'percent_of_gp' => $weightSum > 0 ? round((float) $config['management_percent'] * (float) $row['percentage'] / $weightSum, 4) : 0.0,
                'amount' => $levelCents / 100,
            ];
        }

        return [
            'enabled' => (bool) $config['enabled'],
            'errors' => GpSplitService::validateConfig($config),
            'gp' => $cents / 100,
            'platform' => ['percent' => (float) $config['platform_percent'], 'amount' => $platformCents / 100],
            'ceo' => [
                'percent' => (float) $config['ceo_percent'],
                'amount' => $ceoCents / 100,
                'assigned' => $config['ceo_user_id'] !== null,
            ],
            'keymen' => [
                'percent' => (float) $config['keymen_percent'],
                'amount' => $keymenCents / 100,
                'count' => $keymenCount,
                'each' => $keymanEachCents / 100,
            ],
            'management' => [
                'percent' => (float) $config['management_percent'],
                'amount' => $mgmtCents / 100,
                'max_levels' => GpSplitService::MAX_LEVELS,
                'levels' => $levels,
                // เศษสตางค์จากการหารชั้น → กระเป๋ากลาง
                'rounding_to_central' => ($mgmtCents - $mgmtAllocated) / 100,
            ],
        ];
    }

    /**
     * Update placement strategy and MLM system toggles
     *
     * สำหรับ Theme Customizer - MLM Tab
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function updatePlacement(Request $request)
    {
        // รับค่าจากหน้าตั้งค่า MLM + Theme Customizer MLM Tab
        // รองรับ 'left_to_right' เป็น alias ของ 'left_first' (ค่าที่ MlmBinaryService รู้จักจริง)
        $validated = $request->validate([
            'auto_placement_type' => 'required|in:left_first,right_first,left_to_right,balanced,weak_leg,strong_leg,fill_level,fill_by_level,manual',
            'auto_placement' => 'required|boolean',
            'binary_enabled' => 'required|boolean',
            'unilevel_enabled' => 'required|boolean',
            'genealogy_enabled' => 'nullable|boolean',
            'binary_match_commission' => 'nullable|numeric|min:0|max:100',
            'binary_pair_commission' => 'nullable|numeric|min:0|max:100000',
            'global_pv_rate' => 'nullable|numeric|min:0.01|max:1000',
            // ผังผู้บริโภคจ่ายคอม PV ลึกสุด 5 ชั้น (ConsumerTreeReadService::MAX_LEVELS)
            'unilevel_levels' => 'nullable|integer|min:1|max:'.ConsumerTreeReadService::MAX_LEVELS,
            'unilevel_max_width' => 'nullable|integer|min:0|max:100',
            'unilevel_percentages' => 'nullable|string',
            'direct_referral_commission' => 'nullable|numeric|min:0|max:100',
            'direct_referral_bonus_type' => 'nullable|in:fixed,percentage',
            'direct_referral_bonus_amount' => 'nullable|numeric|min:0|max:100000',
            'commission_per_pv' => 'nullable|numeric|min:0|max:1000',
            'volume_retention_enabled' => 'nullable|boolean',
            'volume_retention_monthly_pv' => 'nullable|numeric|min:0|max:1000000',
            'volume_retention_grace_days' => 'nullable|integer|min:0|max:90',
            // ข้อ 13 (2026-12-19): ค่าธรรมเนียมย้ายทีม (บาท) — ใช้กับคำขอที่สร้างหลังบันทึก
            'team_transfer_fee' => 'nullable|numeric|min:0|max:100000',
        ]);

        // (2026-12-18) ตรวจทุกอย่างให้ผ่านก่อน แล้วค่อยเขียน — เดิมเขียนสวิตช์ไบนารี/ยูนิเลเวลไปก่อน
        // แล้วค่อยตอบ 422 ทำให้หน้าบอก "บันทึกไม่สำเร็จ" ทั้งที่สวิตช์ถูกเปลี่ยนไปแล้ว

        // ⚠️ Smart Overpay Protection: ตรวจสอบ commission_per_pv ก่อนบันทึก
        if (isset($validated['commission_per_pv'])) {
            $cpvResult = OverpayProtectionService::validateCommissionPerPv((float) $validated['commission_per_pv']);
            if (! $cpvResult['is_valid']) {
                return response()->json([
                    'success' => false,
                    'error' => $cpvResult['message'],
                ], 422);
            }
        }

        // แปลง unilevel_percentages เป็น array of {level, percentage}
        // รองรับทั้ง JSON array string "[5,3,2,1,1]" (จาก JSON.stringify ฝั่ง UI)
        // และ comma-separated "5,3,2,1,1" (จาก Theme Customizer เดิม)
        $parsedLevels = null;
        if (isset($validated['unilevel_percentages'])) {
            $parsedLevels = $this->parseUnilevelPercentages($validated['unilevel_percentages']);

            if ($parsedLevels === null) {
                return response()->json([
                    'success' => false,
                    'error' => 'รูปแบบเปอร์เซ็นต์ Unilevel ไม่ถูกต้อง',
                ], 422);
            }

            // ตัดชั้นที่เกิน 5 ทิ้ง — engine ไม่จ่ายเกินชั้น 5 อยู่แล้ว ไม่เก็บค่าที่ไม่มีผลไว้ให้สับสน
            $parsedLevels = array_slice($parsedLevels, 0, ConsumerTreeReadService::MAX_LEVELS);

            // ⚠️ ตรวจสอบว่าจะ overpay หรือไม่
            $levelResult = OverpayProtectionService::validateLevelConfiguration(
                $parsedLevels,
                isset($validated['commission_per_pv']) ? (float) $validated['commission_per_pv'] : null
            );

            if (! $levelResult['is_valid']) {
                return response()->json([
                    'success' => false,
                    'error' => $levelResult['message'],
                    'validation' => $levelResult,
                ], 422);
            }
        }

        try {
            return $this->writePlacementSettings($validated, $parsedLevels);
        } catch (\InvalidArgumentException $e) {
            // MlmGlobalSetting::set ปฏิเสธค่าสำคัญที่ผิด (เช่น อัตรา PV ต่ำเกิน) — ตอบเป็นข้อความไทยแทน 500
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * เขียนค่าตั้ง MLM หลังตรวจผ่านแล้ว (แยกจาก updatePlacement ให้ตรวจครบก่อนเขียนเสมอ)
     *
     * @param  array  $validated  ค่าที่ผ่าน validation แล้ว
     * @param  array|null  $parsedLevels  อัตราต่อชั้น [{level, percentage}] หรือ null ถ้าไม่ได้ส่งมา
     */
    private function writePlacementSettings(array $validated, ?array $parsedLevels): \Illuminate\Http\JsonResponse
    {
        // อัพเดทการตั้งค่า 3 ระบบหลัก
        // ใช้ key ที่ MlmBinaryService อ่านจริง: auto_placement_strategy / auto_placement_enabled
        $strategy = $validated['auto_placement_type'] === 'left_to_right'
            ? 'left_first'
            : $validated['auto_placement_type'];
        MlmGlobalSetting::set('auto_placement_strategy', $strategy);
        MlmGlobalSetting::set('auto_placement_enabled', $validated['auto_placement']);
        MlmGlobalSetting::set('binary_enabled', $validated['binary_enabled']);
        MlmGlobalSetting::set('unilevel_enabled', $validated['unilevel_enabled']);

        // อัพเดท Genealogy (ผังสายเลือด) enabled
        if (isset($validated['genealogy_enabled'])) {
            MlmGlobalSetting::set('genealogy_enabled', $validated['genealogy_enabled']);
        }

        // ═══ บันทึก unilevel_levels ═══
        // 🚨 CRITICAL: engine (MlmCommissionService/MlmUnilevelService/MlmPvService) อ่าน
        //    unilevel_levels เป็น array [{level, percentage}] เท่านั้น
        //    ห้ามบันทึกเป็นตัวเลขจำนวนชั้น (int) เด็ดขาด — จะทำให้คอมมิชชั่น Unilevel เป็น 0 ทั้งระบบ
        $levelCount = $validated['unilevel_levels'] ?? null;
        if ($parsedLevels !== null) {
            // ปรับจำนวนชั้นตามที่แอดมินเลือก (ตัดส่วนเกิน / เติม 0% ให้ครบ)
            if ($levelCount !== null) {
                $parsedLevels = array_slice($parsedLevels, 0, $levelCount);
                while (count($parsedLevels) < $levelCount) {
                    $parsedLevels[] = ['level' => count($parsedLevels) + 1, 'percentage' => 0.0];
                }
            }
            MlmGlobalSetting::set('unilevel_levels', $parsedLevels);
            MlmGlobalSetting::set('unilevel_percentages', $validated['unilevel_percentages']);
        } elseif ($levelCount !== null) {
            // มีแต่จำนวนชั้น ไม่มีเปอร์เซ็นต์ → ปรับความยาว array ปัจจุบัน (ห้ามทับด้วย int!)
            $current = MlmGlobalSetting::get('unilevel_levels', []);
            $current = is_array($current) ? array_values($current) : [];
            $levels = array_slice($current, 0, $levelCount);
            while (count($levels) < $levelCount) {
                $levels[] = ['level' => count($levels) + 1, 'percentage' => 0.0];
            }
            MlmGlobalSetting::set('unilevel_levels', $levels);
        }

        // ═══ ค่าคอมมิชชั่น Binary ═══
        // binary_pair_commission (บาท/คู่) = คีย์ที่ MlmBinaryService ใช้จ่ายจริง
        if (isset($validated['binary_pair_commission'])) {
            MlmGlobalSetting::set('binary_pair_commission', $validated['binary_pair_commission']);
        }
        // binary_match_percentage = ใช้โดย overpay estimate + legacy engine (slider % ใน UI)
        if (isset($validated['binary_match_commission'])) {
            MlmGlobalSetting::set('binary_match_percentage', $validated['binary_match_commission']);
            MlmGlobalSetting::set('binary_match_commission', $validated['binary_match_commission']);
        }

        // ═══ อัตราแปลงยอดขายเป็น PV (คีย์ที่ engine ใช้จริงทุกจุด) ═══
        if (isset($validated['global_pv_rate'])) {
            MlmGlobalSetting::set('global_pv_rate', $validated['global_pv_rate']);
        }

        if (isset($validated['unilevel_max_width'])) {
            MlmGlobalSetting::set('unilevel_max_width', $validated['unilevel_max_width']);
        }

        // ═══ ค่าแนะนำตรง — wire เข้าคีย์ที่ MlmReferralBonusService ใช้จริง ═══
        if (isset($validated['direct_referral_bonus_type'])) {
            MlmGlobalSetting::set('direct_referral_bonus_type', $validated['direct_referral_bonus_type']);
        }
        if (isset($validated['direct_referral_bonus_amount'])) {
            MlmGlobalSetting::set('direct_referral_bonus_amount', $validated['direct_referral_bonus_amount']);
        }
        if (isset($validated['direct_referral_commission'])) {
            // slider % ใน UI → คีย์จริงคือ direct_referral_bonus_percentage
            MlmGlobalSetting::set('direct_referral_bonus_percentage', $validated['direct_referral_commission']);
            MlmGlobalSetting::set('direct_referral_commission', $validated['direct_referral_commission']);
        }
        if (isset($validated['genealogy_enabled'])) {
            // เปิด/ปิดค่าแนะนำตรงให้สอดคล้องกับ toggle ผังสายเลือด
            MlmGlobalSetting::set('direct_referral_bonus_enabled', $validated['genealogy_enabled']);
        }

        if (isset($validated['commission_per_pv'])) {
            MlmGlobalSetting::set('commission_per_pv', $validated['commission_per_pv']);
        }

        // ═══ ระบบรักษายอด (Volume Retention) — คีย์ที่ MlmRetentionHelper ใช้จริง ═══
        // เดิมฟิลด์พวกนี้ถูก validation ตัดทิ้งเงียบๆ ทำให้การ์ดรักษายอดใน UI ไม่มีผลจริง
        if (array_key_exists('volume_retention_enabled', $validated) && $validated['volume_retention_enabled'] !== null) {
            MlmGlobalSetting::set('volume_retention_enabled', (bool) $validated['volume_retention_enabled']);
        }
        if (isset($validated['volume_retention_monthly_pv'])) {
            MlmGlobalSetting::set('volume_retention_monthly_pv', $validated['volume_retention_monthly_pv']);
        }
        if (isset($validated['volume_retention_grace_days'])) {
            MlmGlobalSetting::set('volume_retention_grace_days', $validated['volume_retention_grace_days']);
        }
        if (isset($validated['team_transfer_fee'])) {
            MlmGlobalSetting::set(MlmTeamTransferService::SETTING_TRANSFER_FEE, round((float) $validated['team_transfer_fee'], 2));
        }

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่าสายงานเรียบร้อย',
            'settings' => $validated,
        ]);
    }

    /**
     * แปลง string เปอร์เซ็นต์ Unilevel เป็น array [{level, percentage}]
     *
     * รองรับ 2 รูปแบบ:
     * - JSON array string: "[5,3,2,1,1]"
     * - Comma-separated: "5,3,2,1,1"
     *
     * @param  string  $raw  ค่าดิบจาก request
     * @return array|null null ถ้า parse ไม่ได้
     */
    protected function parseUnilevelPercentages(string $raw): ?array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return null;
        }

        if (str_starts_with($raw, '[')) {
            $values = json_decode($raw, true);
            if (! is_array($values)) {
                return null;
            }
        } else {
            $values = array_map('trim', explode(',', $raw));
        }

        $levels = [];
        foreach (array_values($values) as $i => $pct) {
            if (! is_numeric($pct)) {
                return null;
            }
            $levels[] = ['level' => $i + 1, 'percentage' => max(0.0, (float) $pct)];
        }

        return $levels === [] ? null : $levels;
    }
}
