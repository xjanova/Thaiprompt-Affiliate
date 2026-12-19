<?php

namespace App\Services;

use App\Helpers\MlmRetentionHelper;
use App\Models\MlmCommission;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPoolBonusPeriod;
use App\Models\MlmPoolBonusShare;
use App\Models\Order;
use App\Models\Rank;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * MlmPoolBonusService - จัดการ Pool Bonus (All Sale Bonus)
 *
 * Pool Bonus คือโบนัสที่หักจากยอดขายรวมของระบบ
 * แล้วแบ่งให้สมาชิกที่มีคุณสมบัติตามจำนวน shares
 *
 * Features:
 * - รอบการคำนวณ: รายวัน/รายสัปดาห์/รายเดือน
 * - คุณสมบัติ: active member, มียอด PV ขั้นต่ำ, rank ขั้นต่ำ
 * - Shares: ตาม rank หรือ performance
 * - Rank Shares: rank สูงได้ shares มากกว่า
 */
class MlmPoolBonusService
{
    /**
     * สร้าง period ใหม่สำหรับรอบถัดไป
     *
     * @param  string  $periodType  daily/weekly/monthly
     */
    public function createPeriod(?string $periodType = null, ?Carbon $at = null): MlmPoolBonusPeriod
    {
        $periodType = $periodType ?? MlmGlobalSetting::get('pool_bonus_period_type', 'weekly');

        // คำนวณ start/end ตาม period type (รอบที่มีเวลา $at อยู่ข้างใน — ไม่ส่ง = รอบปัจจุบัน)
        $dates = $this->calculatePeriodDates($periodType, $at);

        // ตรวจสอบว่ามี period นี้อยู่แล้วหรือไม่
        $existing = MlmPoolBonusPeriod::where('period_type', $periodType)
            ->where('period_start', $dates['start'])
            ->first();

        if ($existing) {
            return $existing;
        }

        $poolPercentage = MlmGlobalSetting::get('pool_bonus_percentage', 5);

        return MlmPoolBonusPeriod::create([
            'period_type' => $periodType,
            'period_start' => $dates['start'],
            'period_end' => $dates['end'],
            'pool_percentage' => $poolPercentage,
            'status' => 'pending',
        ]);
    }

    /**
     * คำนวณวันที่ start/end ของ period
     *
     * @return array ['start' => Carbon, 'end' => Carbon]
     */
    protected function calculatePeriodDates(string $periodType, ?Carbon $at = null): array
    {
        $now = $at ? $at->copy() : Carbon::now();

        return match ($periodType) {
            'daily' => [
                'start' => $now->copy()->startOfDay(),
                'end' => $now->copy()->endOfDay(),
            ],
            'weekly' => [
                'start' => $now->copy()->startOfWeek(),
                'end' => $now->copy()->endOfWeek(),
            ],
            'monthly' => [
                'start' => $now->copy()->startOfMonth(),
                'end' => $now->copy()->endOfMonth(),
            ],
            default => [
                'start' => $now->copy()->startOfWeek(),
                'end' => $now->copy()->endOfWeek(),
            ],
        };
    }

    /**
     * คำนวณยอดขายรวมในช่วง period
     *
     * @return array ['total_sales' => float, 'total_pv' => float]
     */
    public function calculatePeriodSales(MlmPoolBonusPeriod $period): array
    {
        // ดึงยอดขายจาก Orders ที่ paid ในช่วง period
        // แก้ Bug: ใช้ payment_status แทน status (Order model ใช้ payment_status สำหรับสถานะการชำระเงิน)
        // 🧭 2026-12-19: ยอดขาย = ยอดที่ผู้ซื้อจ่ายไม่รวม VAT ผู้ซื้อ (Order::mlmSalesAmount) — เดิม SUM(total_amount)
        //    นับ VAT 7% ที่ต้องนำส่งสรรพากรเข้ากองปันผลด้วย · ออเดอร์เก่า tax_amount = 0 ได้ยอดเท่าเดิม
        //    การย้อนตอนคืนเงิน (MlmCommissionClawbackService::reversePoolBonusShare) ใช้ฐานเดียวกัน
        $sales = Order::where('payment_status', 'paid')
            ->whereBetween('paid_at', [$period->period_start, $period->period_end])
            ->selectRaw('COALESCE(SUM('.Order::mlmSalesAmountSql().'), 0) as total_sales')
            ->first();

        // ดึงยอด PV จาก commissions
        $pv = MlmCommission::whereBetween('created_at', [$period->period_start, $period->period_end])
            ->selectRaw('COALESCE(SUM(pv_amount), 0) as total_pv')
            ->first();

        return [
            'total_sales' => (float) ($sales->total_sales ?? 0),
            'total_pv' => (float) ($pv->total_pv ?? 0),
        ];
    }

    /**
     * ดึงสมาชิกที่มีคุณสมบัติรับ Pool Bonus
     *
     * เงื่อนไข:
     * 1. สถานะ active
     * 2. มี PV ส่วนตัวขั้นต่ำในรอบนี้
     * 3. มี rank ขั้นต่ำ (ถ้าตั้งค่าไว้)
     */
    public function getQualifiedMembers(MlmPoolBonusPeriod $period): \Illuminate\Support\Collection
    {
        $minPersonalPv = MlmGlobalSetting::get('pool_bonus_min_personal_pv', 0);
        $minTeamPv = MlmGlobalSetting::get('pool_bonus_min_team_pv', 0);
        $minRankLevel = MlmGlobalSetting::get('pool_bonus_min_rank_level', 0);
        $requireActive = MlmGlobalSetting::get('pool_bonus_require_active', true);

        // Query สมาชิกที่ qualify
        // User ไม่มี relation 'rank' (eager load เดิมทำให้คำนวณล้มทุกครั้ง) — ใช้ currentRank
        $query = MlmMember::with(['user', 'user.currentRank'])
            ->where('status', 'active');

        if ($requireActive) {
            $query->where('is_qualified', true);
        }

        $members = $query->get();

        // Filter ตามเงื่อนไข (รวม volume retention check)
        return $members->filter(function ($member) use ($period, $minPersonalPv, $minTeamPv, $minRankLevel) {
            // ตรวจสอบ volume retention ก่อน (ใช้ MlmRetentionHelper เดียวกับ commission services)
            if (! MlmRetentionHelper::isMemberActive($member)) {
                return false;
            }

            // คำนวณ PV ส่วนตัวในรอบนี้
            $personalPv = $this->getMemberPersonalPv($member, $period);

            if ($personalPv < $minPersonalPv) {
                return false;
            }

            // คำนวณ PV ทีมในรอบนี้
            $teamPv = $this->getMemberTeamPv($member, $period);

            if ($teamPv < $minTeamPv) {
                return false;
            }

            // ตรวจสอบ rank
            // แก้ Bug #9: ใช้ currentRank แทน rank (User model ไม่มี rank relationship)
            if ($minRankLevel > 0) {
                $userRank = $member->user->currentRank ?? null;
                if (! $userRank || $userRank->level < $minRankLevel) {
                    return false;
                }
            }

            // เก็บค่าไว้ใช้ต่อ
            $member->calculated_personal_pv = $personalPv;
            $member->calculated_team_pv = $teamPv;

            return true;
        });
    }

    /**
     * ดึง PV ส่วนตัวของสมาชิกในรอบนี้
     *
     * แก้ Bug: ใช้ MlmPvTransaction ที่ transaction_type = 'purchase' (PV จากการซื้อจริง)
     * แทน MlmCommission.pv_amount (ซึ่งเป็น PV ที่ได้รับจากการเป็น upline ไม่ใช่ PV ส่วนตัว)
     *
     * ตรงกับ logic ใน MlmRetentionHelper::isMemberActive() ที่ใช้ MlmPvTransaction เช่นกัน
     */
    protected function getMemberPersonalPv(MlmMember $member, MlmPoolBonusPeriod $period): float
    {
        return (float) \App\Models\MlmPvTransaction::where('mlm_member_id', $member->id)
            ->where('transaction_type', 'purchase')
            ->whereBetween('created_at', [$period->period_start, $period->period_end])
            ->sum('pv_amount');
    }

    /**
     * ดึง PV ทีมของสมาชิกในรอบนี้
     *
     * แก้ Bug: ใช้ MlmPvTransaction ที่ transaction_type = 'purchase' (PV จากการซื้อจริง)
     * แทน MlmCommission.pv_amount เพื่อความถูกต้อง
     */
    protected function getMemberTeamPv(MlmMember $member, MlmPoolBonusPeriod $period): float
    {
        // ดึง downline ทั้งหมด (รองรับทั้ง path ที่ขึ้นต้นด้วย member id และที่อยู่กลางทาง)
        $downlineIds = MlmMember::where(function ($q) use ($member) {
            $q->where('unilevel_path', 'like', $member->id.'/%')
                ->orWhere('unilevel_path', 'like', '%/'.$member->id.'/%')
                ->orWhere('unilevel_sponsor_id', $member->id);
        })
            ->pluck('id')
            ->toArray();

        if (empty($downlineIds)) {
            return 0;
        }

        return (float) \App\Models\MlmPvTransaction::whereIn('mlm_member_id', $downlineIds)
            ->where('transaction_type', 'purchase')
            ->whereBetween('created_at', [$period->period_start, $period->period_end])
            ->sum('pv_amount');
    }

    /**
     * คำนวณจำนวน shares ของสมาชิก
     *
     * Shares ขึ้นอยู่กับ:
     * 1. Rank ของสมาชิก (rank สูง = shares มาก)
     * 2. ค่า pool_bonus_share_mode
     */
    public function calculateMemberShares(MlmMember $member): int
    {
        $shareMode = MlmGlobalSetting::get('pool_bonus_share_mode', 'rank_based');
        $baseShares = MlmGlobalSetting::get('pool_bonus_base_shares', 1);

        switch ($shareMode) {
            case 'equal':
                // ทุกคนได้เท่ากัน
                return $baseShares;

            case 'rank_based':
                // ตาม rank (ใช้ pool_bonus_shares จาก setting หรือ rank level)
                $rankShares = $this->getRankSharesConfig();
                // แก้ Bug #9: ใช้ currentRank แทน rank
                $userRank = $member->user->currentRank ?? null;

                if ($userRank && isset($rankShares[$userRank->id])) {
                    return (int) $rankShares[$userRank->id];
                }

                // ถ้าไม่มี config ให้ใช้ rank level เป็น shares
                return $userRank ? max(1, $userRank->level) : $baseShares;

            case 'pv_based':
                // ตาม PV ที่ทำได้ (ทุก X PV = 1 share)
                $pvPerShare = MlmGlobalSetting::get('pool_bonus_pv_per_share', 100);
                $personalPv = $member->calculated_personal_pv ?? $member->total_pv;

                return max($baseShares, (int) floor($personalPv / $pvPerShare));

            default:
                return $baseShares;
        }
    }

    /**
     * ดึง config shares ตาม rank
     *
     * @return array [rank_id => shares]
     */
    protected function getRankSharesConfig(): array
    {
        $config = MlmGlobalSetting::get('pool_bonus_rank_shares', []);

        if (is_string($config)) {
            $config = json_decode($config, true) ?? [];
        }

        return $config;
    }

    /**
     * คำนวณและกระจาย Pool Bonus สำหรับ period
     *
     * @return array ผลลัพธ์การคำนวณ
     */
    public function calculateAndDistribute(MlmPoolBonusPeriod $period): array
    {
        if (! MlmGlobalSetting::get('pool_bonus_enabled', false)) {
            return [
                'success' => false,
                'message' => 'Pool Bonus is disabled',
            ];
        }

        DB::beginTransaction();

        try {
            // 🔒 ล็อกแถว period แล้วเช็กสถานะในธุรกรรม — คำนวณได้เฉพาะรอบ pending (ยังไม่จ่าย)
            // คำนวณซ้ำได้ (รอบ pending ที่คำนวณแล้ว) แต่ต้องไม่สร้าง shares ซ้ำ
            $locked = MlmPoolBonusPeriod::whereKey($period->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                DB::rollBack();

                return [
                    'success' => false,
                    'message' => 'Period status ไม่ถูกต้อง: '.($locked->status ?? 'ไม่พบ period'),
                ];
            }
            $period->setRawAttributes($locked->getAttributes(), true);

            // ส่วนแบ่งที่จ่ายไปแล้ว = ห้ามคำนวณทับ
            $alreadyPaid = $period->shares()->withTrashed()->where('status', 'paid')->exists()
                || MlmCommission::whereIn('source_type', [MlmPoolBonusPeriod::class, 'MlmPoolBonusPeriod'])
                    ->where('source_id', $period->id)
                    ->exists();
            if ($alreadyPaid) {
                DB::rollBack();

                return [
                    'success' => false,
                    'message' => 'Period นี้มีการจ่าย Pool Bonus ไปแล้ว คำนวณซ้ำไม่ได้',
                ];
            }

            // คำนวณซ้ำ: ล้าง shares เดิม (ยังไม่จ่าย) ก่อนสร้างใหม่ → ไม่มีส่วนแบ่งซ้ำ
            $period->shares()->withTrashed()->forceDelete();

            $period->startCalculation();

            // 1. คำนวณยอดขายรวม
            $salesData = $this->calculatePeriodSales($period);
            $poolPercentage = $period->pool_percentage;
            $poolAmount = ($salesData['total_sales'] * $poolPercentage) / 100;

            // 2. ดึงสมาชิกที่ qualify
            $qualifiedMembers = $this->getQualifiedMembers($period);
            $qualifiedCount = $qualifiedMembers->count();

            if ($qualifiedCount === 0 || $poolAmount <= 0) {
                $period->update([
                    'total_sales' => $salesData['total_sales'],
                    'total_pv' => $salesData['total_pv'],
                    'pool_amount' => $poolAmount,
                    'qualified_members_count' => 0,
                    'amount_per_share' => 0,
                    'total_shares' => 0,
                    'status' => 'pending',
                    'calculated_at' => now(),
                    'calculation_details' => null,
                    'notes' => $qualifiedCount === 0 ? 'ไม่มีสมาชิกที่ qualify' : 'ยอด pool = 0',
                ]);

                DB::commit();

                return [
                    'success' => true,
                    'message' => $qualifiedCount === 0 ? 'ไม่มีสมาชิกที่ qualify' : 'ยอด pool = 0',
                    'qualified_count' => 0,
                    'pool_amount' => $poolAmount,
                ];
            }

            // 3. คำนวณ total shares
            $totalShares = 0;
            $memberSharesData = [];

            foreach ($qualifiedMembers as $member) {
                $shares = $this->calculateMemberShares($member);
                $totalShares += $shares;

                $memberSharesData[] = [
                    'member' => $member,
                    'shares' => $shares,
                    'personal_pv' => $member->calculated_personal_pv ?? 0,
                    'team_pv' => $member->calculated_team_pv ?? 0,
                ];
            }

            // Edge case: ถ้าทุกคนได้ 0 shares (เช่น rank_based mode แต่ไม่มี rank)
            if ($totalShares === 0) {
                $period->update([
                    'total_sales' => $salesData['total_sales'],
                    'total_pv' => $salesData['total_pv'],
                    'pool_amount' => $poolAmount,
                    'qualified_members_count' => $qualifiedCount,
                    'amount_per_share' => 0,
                    'total_shares' => 0,
                    'status' => 'pending',
                    'calculated_at' => now(),
                    'calculation_details' => null,
                    'notes' => 'สมาชิก qualify แต่ total shares = 0',
                ]);

                DB::commit();

                return [
                    'success' => true,
                    'message' => 'สมาชิก qualify แต่ total shares = 0',
                    'qualified_count' => $qualifiedCount,
                    'pool_amount' => $poolAmount,
                ];
            }

            // 4. คำนวณ amount per share (แสดงผล — ปัดลง ไม่ให้ดูเหมือนจ่ายเกินกอง)
            //    ยอดจริงต่อคนมาจาก allocateBySatang: เดิมปัดปกติต่อหุ้นแล้วคูณ → คนก่อนหน้ารวมกันเกินกองได้
            //    และคนสุดท้ายรับ "ส่วนที่เหลือ" ซึ่งอาจน้อยกว่าสิทธิ์มากหรือติดลบ
            $amountPerShare = floor(round($poolAmount / $totalShares * 100, 6)) / 100;
            $allocations = self::allocateBySatang($poolAmount, array_column($memberSharesData, 'shares'));

            // 5. อัพเดท period
            $period->update([
                'total_sales' => $salesData['total_sales'],
                'total_pv' => $salesData['total_pv'],
                'pool_amount' => $poolAmount,
                'qualified_members_count' => $qualifiedCount,
                'amount_per_share' => $amountPerShare,
                'total_shares' => $totalShares,
                'notes' => null,
            ]);

            // 6. สร้าง shares สำหรับแต่ละสมาชิก (ยอดต่อคนตามสัดส่วนหุ้น ปัดลงเป็นสตางค์ + เศษสตางค์ตามเศษที่มากสุด)
            $createdShares = [];

            foreach ($memberSharesData as $index => $data) {
                $member = $data['member'];
                $shares = $data['shares'];
                $totalAmount = $allocations[$index];

                $share = MlmPoolBonusShare::create([
                    'pool_period_id' => $period->id,
                    'mlm_member_id' => $member->id,
                    'user_id' => $member->user_id,
                    'shares' => $shares,
                    'share_amount' => $amountPerShare,
                    'total_amount' => $totalAmount,
                    'qualification_reason' => 'qualified',
                    'rank_id' => $member->user->current_rank_id,
                    'personal_pv' => $data['personal_pv'],
                    'team_pv' => $data['team_pv'],
                    'status' => 'pending',
                ]);

                $createdShares[] = $share;
            }

            // 7. บันทึกรายละเอียดการคำนวณ
            $period->finishCalculation([
                'total_sales' => $salesData['total_sales'],
                'total_pv' => $salesData['total_pv'],
                'pool_percentage' => $poolPercentage,
                'pool_amount' => $poolAmount,
                'qualified_count' => $qualifiedCount,
                'total_shares' => $totalShares,
                'amount_per_share' => $amountPerShare,
                'calculated_at' => now()->toISOString(),
            ]);

            DB::commit();

            Log::info('Pool Bonus calculated successfully', [
                'period_id' => $period->id,
                'pool_amount' => $poolAmount,
                'qualified_count' => $qualifiedCount,
                'total_shares' => $totalShares,
            ]);

            return [
                'success' => true,
                'message' => 'คำนวณ Pool Bonus สำเร็จ',
                'period_id' => $period->id,
                'pool_amount' => $poolAmount,
                'qualified_count' => $qualifiedCount,
                'total_shares' => $totalShares,
                'amount_per_share' => $amountPerShare,
                'shares_created' => count($createdShares),
            ];

        } catch (\Throwable $e) {
            DB::rollBack();

            // rollback คืนสถานะใน DB แล้ว — คืนค่าใน instance ด้วย (ไม่ค้าง 'calculating' ในหน่วยความจำ)
            $restored = MlmPoolBonusPeriod::find($period->id);
            if ($restored) {
                $period->setRawAttributes($restored->getAttributes(), true);
            }

            Log::error('Pool Bonus calculation failed', [
                'period_id' => $period->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด: '.$e->getMessage(),
            ];
        }
    }

    /**
     * อนุมัติและจ่าย Pool Bonus
     */
    public function approveAndPay(MlmPoolBonusPeriod $period): array
    {
        $commissionIds = [];
        $approvedTotal = 0.0;

        DB::beginTransaction();

        try {
            // 🔒 ล็อกแถว period แล้วเช็กสถานะซ้ำในธุรกรรม → เรียกพร้อมกันจ่ายได้ครั้งเดียว
            $locked = MlmPoolBonusPeriod::whereKey($period->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                DB::rollBack();

                return [
                    'success' => false,
                    'message' => 'Period status ไม่ถูกต้อง: '.($locked->status ?? 'ไม่พบ period'),
                ];
            }
            // รอบที่ยังไม่เคยคำนวณ (calculated_at ว่าง) ห้ามปิดเป็น distributed — ไม่งั้นจะคำนวณ/จ่ายไม่ได้อีกเลย
            if ($locked->calculated_at === null) {
                DB::rollBack();

                return [
                    'success' => false,
                    'message' => 'Period นี้ยังไม่ได้คำนวณ Pool Bonus',
                ];
            }
            $period->setRawAttributes($locked->getAttributes(), true);

            $shares = $period->shares()->where('status', 'pending')->lockForUpdate()->get();

            foreach ($shares as $share) {
                // สร้าง commission record
                $commission = MlmCommission::create([
                    'mlm_member_id' => $share->mlm_member_id,
                    'mlm_plan_id' => $share->member->mlm_plan_id ?? 1,
                    'user_id' => $share->user_id,
                    'from_member_id' => null,
                    'source_type' => 'App\\Models\\MlmPoolBonusPeriod',
                    'source_id' => $period->id,
                    'type' => 'pool_bonus',
                    'level' => null,
                    'pv_amount' => $share->personal_pv,
                    'sales_amount' => 0,
                    'commission_amount' => $share->total_amount,
                    'percentage' => $period->pool_percentage,
                    'status' => 'approved',
                    'approved_at' => now(),
                    'notes' => sprintf(
                        'Pool Bonus รอบ %s - %s (%d shares × %.2f บาท)',
                        $period->period_start->format('d/m/Y'),
                        $period->period_end->format('d/m/Y'),
                        $share->shares,
                        $share->share_amount
                    ),
                ]);

                // share = approved + ผูกคอม (ยังไม่ใช่ paid จนกว่าเงินเข้ากระเป๋าจริง)
                $share->update([
                    'status' => 'approved',
                    'mlm_commission_id' => $commission->id,
                ]);

                $commissionIds[] = $commission->id;
                $approvedTotal += (float) $share->total_amount;
            }

            // อัพเดท period (ปิดรอบ — เรียกซ้ำจะติดด่าน status !== 'pending' ไม่สร้างคอมซ้ำ)
            $period->markAsDistributed([
                'approved_count' => count($commissionIds),
                'approved_total' => $approvedTotal,
                'distributed_at' => now()->toISOString(),
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Pool Bonus distribution failed', [
                'period_id' => $period->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด: '.$e->getMessage(),
            ];
        }

        // 🐛 แก้ 2026-12-18: เดิมสร้างคอม approved + ติด share ว่า paid แต่ไม่เคยโอนเงินเข้ากระเป๋า
        //    ตอนนี้จ่ายผ่าน MlmCalculationService::payApprovedCommissions (ล็อกแถว/หักกองทุน MLM/ฝากผ่าน WalletService)
        //    หลัง commit — share จะเป็น paid เฉพาะเมื่อคอมของมันถูกจ่ายจริง ที่จ่ายไม่ได้ค้าง approved ให้แอดมินจ่ายต่อ
        $calculation = app(MlmCalculationService::class);
        if ($commissionIds !== []) {
            $calculation->payApprovedCommissions($commissionIds);
        }
        $result = $this->syncPaidShares($period);
        $blocked = $calculation->getLastPayoutBlocked();

        $fresh = MlmPoolBonusPeriod::find($period->id);
        if ($fresh) {
            $fresh->update(['distribution_summary' => array_merge((array) $fresh->distribution_summary, $result)]);
            $period->setRawAttributes($fresh->getAttributes(), true);
        }

        Log::info('Pool Bonus distributed', [
            'period_id' => $period->id,
            'approved_count' => count($commissionIds),
            'paid_count' => $result['paid_count'],
            'total_paid' => $result['total_paid'],
            'blocked' => $blocked,
        ]);

        return [
            'success' => true,
            'message' => $blocked === []
                ? 'จ่าย Pool Bonus สำเร็จ'
                : 'อนุมัติ Pool Bonus แล้ว แต่จ่ายเข้ากระเป๋าไม่ได้ '.count($blocked).' รายการ (ดูเหตุผลที่หน้าคอมมิชชัน)',
            'paid_count' => $result['paid_count'],
            'total_paid' => $result['total_paid'],
            'blocked' => $blocked,
        ];
    }

    /**
     * ปรับสถานะ share ของรอบ: share ที่ approved และคอมที่ผูกไว้ถูกจ่ายแล้ว → paid
     * เรียกซ้ำได้ (เช่น หลังแอดมินจ่ายคอมที่ค้างจากหน้าคอมมิชชัน)
     *
     * @return array{paid_count:int, total_paid:float} ยอดรวม share ที่ paid ทั้งรอบ
     */
    public function syncPaidShares(MlmPoolBonusPeriod $period): array
    {
        $paidCommissionIds = MlmCommission::whereIn(
            'id',
            $period->shares()->where('status', 'approved')->whereNotNull('mlm_commission_id')->pluck('mlm_commission_id')
        )->where('status', 'paid')->pluck('id');

        if ($paidCommissionIds->isNotEmpty()) {
            $period->shares()
                ->where('status', 'approved')
                ->whereIn('mlm_commission_id', $paidCommissionIds)
                ->update(['status' => 'paid', 'updated_at' => now()]);
        }

        $paid = $period->shares()->where('status', 'paid');

        return [
            'paid_count' => (clone $paid)->count(),
            'total_paid' => round((float) (clone $paid)->sum('total_amount'), 2),
        ];
    }

    /**
     * ดึงสรุป Pool Bonus
     */
    public function getSummary(int $limit = 10): array
    {
        $periods = MlmPoolBonusPeriod::with(['shares' => function ($q) {
            $q->where('status', 'paid')->limit(5);
        }])
            ->orderBy('period_start', 'desc')
            ->limit($limit)
            ->get();

        $totals = MlmPoolBonusPeriod::where('status', 'distributed')
            ->selectRaw('
                SUM(pool_amount) as total_pool,
                SUM(qualified_members_count) as total_members,
                COUNT(*) as total_periods
            ')
            ->first();

        return [
            'periods' => $periods,
            'totals' => [
                'total_pool' => (float) ($totals->total_pool ?? 0),
                'total_members' => (int) ($totals->total_members ?? 0),
                'total_periods' => (int) ($totals->total_periods ?? 0),
            ],
        ];
    }

    /**
     * รัน Pool Bonus อัตโนมัติ (สำหรับ cron job)
     *
     * 🛡️ audit: เดิมสร้างรอบ "ปัจจุบัน" (ยังขายอยู่) แล้วคำนวณ+จ่ายจากยอดขายครึ่งรอบ → ปิดรอบเป็น distributed
     *    ยอดที่เข้ามาหลังจากนั้นจึงไม่ได้แบ่งเลย ตอนนี้ทำเฉพาะ "รอบล่าสุดที่จบแล้ว" (period_end < now)
     *    - เรียกซ้ำได้ทุกวัน: รอบที่คำนวณแล้วไม่คำนวณใหม่ · รอบที่จ่ายแล้ว (ไม่ใช่ pending) ข้าม
     *    - approveAndPay ล็อกแถวรอบ + เช็ก pending ในธุรกรรม → จ่ายรอบเดียวได้ครั้งเดียว
     */
    public function runAutoPoolBonus(): array
    {
        if (! MlmGlobalSetting::get('pool_bonus_enabled', false)) {
            return ['success' => false, 'message' => 'Pool Bonus is disabled'];
        }

        if (! MlmGlobalSetting::get('pool_bonus_auto_distribute', false)) {
            return ['success' => false, 'message' => 'Auto distribute is disabled'];
        }

        $periodType = (string) MlmGlobalSetting::get('pool_bonus_period_type', 'weekly');
        $period = $this->createPeriod($periodType, $this->previousPeriodMoment($periodType));

        // กันพลาดอีกชั้น: รอบที่ยังไม่จบห้ามคำนวณ/จ่ายอัตโนมัติ
        if (! $period->period_end || $period->period_end->greaterThanOrEqualTo(now())) {
            return ['success' => false, 'message' => 'รอบนี้ยังไม่สิ้นสุด — ยังไม่คำนวณ Pool Bonus'];
        }

        if ($period->status !== 'pending') {
            return [
                'success' => true,
                'skipped' => true,
                'period_id' => $period->id,
                'message' => "รอบ #{$period->id} ประมวลผลแล้ว (สถานะ {$period->status}) — ไม่ทำซ้ำ",
            ];
        }

        $calcResult = null;
        if ($period->calculated_at === null) {
            $calcResult = $this->calculateAndDistribute($period);

            if (! $calcResult['success']) {
                return $calcResult;
            }
            $period->refresh();
        }

        // จ่ายอัตโนมัติถ้าเปิดไว้ (approveAndPay กันจ่ายซ้ำด้วย lock + สถานะ pending)
        if (MlmGlobalSetting::get('pool_bonus_auto_pay', false)) {
            return $this->approveAndPay($period);
        }

        return $calcResult ?? [
            'success' => true,
            'period_id' => $period->id,
            'message' => "รอบ #{$period->id} คำนวณแล้ว รอแอดมินอนุมัติจ่าย",
        ];
    }

    /**
     * เวลาหนึ่งจุดที่อยู่ใน "รอบก่อนหน้า" (รอบล่าสุดที่จบแล้ว) ของประเภทรอบนั้น
     */
    protected function previousPeriodMoment(string $periodType): Carbon
    {
        $now = Carbon::now();

        return match ($periodType) {
            'daily' => $now->copy()->startOfDay()->subDay(),
            'monthly' => $now->copy()->startOfMonth()->subMonthNoOverflow(),
            default => $now->copy()->startOfWeek()->subWeek(),
        };
    }

    /**
     * แบ่งเงินกองตามน้ำหนัก (หุ้น) เป็นสตางค์: ทุกคนได้ส่วนที่ปัดลง แล้วเศษสตางค์ที่เหลือไปให้คนที่มีเศษมากสุดก่อน
     *
     * ผลรวมเท่ากับกองพอดี ไม่มีใครได้เกินสัดส่วนเกิน 1 สตางค์ และไม่มีใครติดลบ (largest remainder)
     *
     * @param  array<int, int|float>  $weights
     * @return array<int, float> ยอดเป็นบาท เรียงตาม $weights
     */
    public static function allocateBySatang(float $pool, array $weights): array
    {
        $weights = array_values($weights);
        $poolSatang = (int) round(max(0.0, $pool) * 100);
        $totalWeight = array_sum(array_map(fn ($w) => max(0, (float) $w), $weights));

        if ($weights === [] || $totalWeight <= 0 || $poolSatang === 0) {
            return array_fill(0, count($weights), 0.0);
        }

        $base = [];
        $fractions = [];
        foreach ($weights as $i => $w) {
            $exact = $poolSatang * max(0, (float) $w) / $totalWeight;
            $base[$i] = (int) floor(round($exact, 6));
            $fractions[$i] = $exact - $base[$i];
        }

        $left = $poolSatang - array_sum($base);
        if ($left > 0) {
            $order = array_keys($fractions);
            usort($order, fn ($a, $b) => $fractions[$b] <=> $fractions[$a] ?: $a <=> $b);
            foreach ($order as $i) {
                if ($left <= 0) {
                    break;
                }
                if ((float) $weights[$i] <= 0) {
                    continue;
                }
                $base[$i]++;
                $left--;
            }
        }

        return array_map(fn (int $satang) => $satang / 100.0, $base);
    }
}
