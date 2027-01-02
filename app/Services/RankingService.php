<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Rank;
use App\Models\RankPromotion;
use App\Models\RankSetting;
use App\Models\User;
use App\Models\UserRankProgress;
use App\Support\BoardVisibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RankingService
{
    /**
     * Check and process auto promotions for all eligible users
     */
    public function processAutoPromotions(): array
    {
        $settings = RankSetting::get();

        if (! $settings->enable_ranking_system || ! $settings->enable_auto_promotion) {
            return ['success' => false, 'message' => 'Auto promotion is disabled'];
        }

        $promoted = [];
        $pending = 0;
        $skipped = 0;
        // แก้ Bug #18: รวม users ที่ยังไม่มี rank (unranked) ด้วย เพื่อให้เลื่อนขั้นได้เป็น rank แรก
        // 🛡️ 2026-12-18: ข้ามบัญชีที่ถูกระงับ (users.blocked_at) และสมาชิก MLM ที่ไม่ active · ทำทีละชุด ไม่โหลดผู้ใช้ทั้งระบบเข้าหน่วยความจำ
        User::query()
            ->whereNull('blocked_at')
            ->where(function ($q) {
                $q->whereNotNull('current_rank_id')
                    ->orWhereHas('mlmMembers', function ($mq) {
                        $mq->where('status', 'active');
                    });
            })
            ->chunkById(200, function ($users) use (&$promoted, &$pending, &$skipped) {
                foreach ($users as $user) {
                    if (! $this->isEligibleForAutoPromotion($user)) {
                        $skipped++;

                        continue;
                    }

                    try {
                        $result = $this->checkAndPromoteUser($user);
                    } catch (\Throwable $e) {
                        // ผู้ใช้คนหนึ่งพัง ไม่ลากคนอื่น
                        Log::error('Auto promotion failed for user', [
                            'user_id' => $user->id,
                            'error' => $e->getMessage(),
                        ]);

                        continue;
                    }

                    if ($result['promoted'] ?? false) {
                        $promoted[] = $result;
                    } elseif ($result['pending_approval'] ?? false) {
                        $pending++;
                    }
                }
            });

        return [
            'success' => true,
            'count' => count($promoted),
            'pending' => $pending,
            'skipped' => $skipped,
            'promotions' => $promoted,
        ];
    }

    /**
     * เลื่อนยศอัตโนมัติได้เฉพาะบัญชีที่ไม่ถูกระงับ และ (ถ้าเป็นสมาชิก MLM) สถานะสมาชิกต้อง active
     */
    public function isEligibleForAutoPromotion(User $user): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        $member = $user->mlmMembers()->first();

        return ! $member || $member->status === 'active';
    }

    /**
     * Check and promote a specific user
     */
    public function checkAndPromoteUser(User $user): array
    {
        $settings = RankSetting::get();

        // แก้ Bug #18: ถ้า user ไม่มี rank → ใช้ default rank (rank แรก) เป็นเป้าหมาย
        if (! $user->currentRank) {
            $nextRank = Rank::where('is_default', true)->first()
                ?? Rank::orderBy('level')->first();

            if (! $nextRank) {
                return ['promoted' => false, 'reason' => 'No ranks configured in system'];
            }
        } else {
            $nextRank = $user->currentRank->next_rank;
        }
        if (! $nextRank) {
            return ['promoted' => false, 'reason' => 'User is at highest rank'];
        }

        // 🛡️ 2026-12-18: มีคำขอเลื่อนขั้นไปยศนี้รออนุมัติอยู่แล้ว → ไม่สร้างซ้ำ (เดิมรันทุกครั้งได้แถว pending เพิ่มทุกรอบ)
        $hasPending = RankPromotion::where('user_id', $user->id)
            ->where('to_rank_id', $nextRank->id)
            ->where('status', 'pending')
            ->exists();
        if ($hasPending) {
            return ['promoted' => false, 'reason' => 'Pending promotion already exists'];
        }

        $eligibility = $nextRank->checkUserEligibility($user);

        if (! $eligibility['eligible']) {
            return [
                'promoted' => false,
                'reason' => 'Requirements not met',
                'eligibility' => $eligibility,
            ];
        }

        // Create promotion request
        $promotion = new RankPromotion([
            'user_id' => $user->id,
            'from_rank_id' => $user->current_rank_id,
            'to_rank_id' => $nextRank->id,
            'promotion_type' => 'auto',
            'requirements_snapshot' => $eligibility['requirements'],
        ]);

        // แก้ Bug #16: ครอบ promotion flow ด้วย DB::transaction เพื่อ atomicity
        if ($settings->enable_manual_approval) {
            $promotion->status = 'pending';
            $promotion->save();

            // Notify admins
            $this->notifyAdminsForApproval($promotion);

            return [
                'promoted' => false,
                'pending_approval' => true,
                'promotion' => $promotion,
            ];
        } else {
            return DB::transaction(function () use ($promotion, $user, $nextRank) {
                $promotion->status = 'approved';
                $promotion->approved_at = now();
                $promotion->save();
                $promotion->activate();

                // Apply bonuses
                $this->applyRankBonuses($user, $nextRank);

                // Notify user
                $this->notifyUserPromotion($user, $nextRank);

                return [
                    'promoted' => true,
                    'promotion' => $promotion,
                    'rank' => $nextRank,
                ];
            });
        }
    }

    /**
     * Calculate and update rank points for a user
     *
     * ใช้ข้อมูลจาก MLM system
     */
    public function calculateRankPoints(User $user): int
    {
        $settings = RankSetting::get();
        $earningService = new \App\Services\UnifiedEarningService;

        $points = 0;

        // ใช้ unified earnings และ referrals จาก MLM system
        $totalReferrals = $earningService->getTotalReferrals($user);
        $totalEarnings = $earningService->getTotalEarnings($user);

        // Points from referrals (MLM)
        $points += $totalReferrals * $settings->points_per_referral;

        // Points from sales (MLM)
        $points += floor($totalEarnings * $settings->points_per_sale);

        // Points from active months
        $monthsActive = $user->created_at->diffInMonths(now());
        $points += $monthsActive * $settings->points_per_active_month;

        $user->rank_points = $points;
        $user->save();

        return $points;
    }

    /**
     * Update progress tracking for a user
     */
    public function updateUserProgress(User $user): void
    {
        $currentRank = $user->currentRank;

        if (! $currentRank) {
            // Get default rank and create progress
            $defaultRank = Rank::where('is_default', true)->first();
            if ($defaultRank) {
                $this->updateProgressForRank($user, $defaultRank);
            }

            return;
        }

        // Update progress for next rank
        $nextRank = $currentRank->next_rank;
        if ($nextRank) {
            $this->updateProgressForRank($user, $nextRank);
        }
    }

    /**
     * Update progress for a specific rank
     */
    private function updateProgressForRank(User $user, Rank $rank): void
    {
        $progress = UserRankProgress::firstOrCreate([
            'user_id' => $user->id,
            'target_rank_id' => $rank->id,
        ]);

        $progress->calculate();
    }

    /**
     * Request manual promotion
     */
    public function requestManualPromotion(User $user, Rank $targetRank): RankPromotion
    {
        $eligibility = $targetRank->checkUserEligibility($user);

        $promotion = RankPromotion::create([
            'user_id' => $user->id,
            'from_rank_id' => $user->current_rank_id,
            'to_rank_id' => $targetRank->id,
            'promotion_type' => 'manual',
            'status' => 'pending',
            'requirements_snapshot' => $eligibility['requirements'],
        ]);

        $this->notifyAdminsForApproval($promotion);

        return $promotion;
    }

    /**
     * Request rank purchase
     */
    public function requestRankPurchase(User $user, Rank $targetRank, float $amount, array $paymentInfo): RankPromotion
    {
        $settings = RankSetting::get();

        if (! $settings->enable_rank_purchase) {
            throw new \Exception('Rank purchase is disabled');
        }

        $promotion = RankPromotion::create([
            'user_id' => $user->id,
            'from_rank_id' => $user->current_rank_id,
            'to_rank_id' => $targetRank->id,
            'promotion_type' => 'purchase',
            'status' => $settings->purchase_requires_approval ? 'pending' : 'approved',
            'purchase_amount' => $amount,
            'payment_method' => $paymentInfo['method'] ?? null,
            'transaction_id' => $paymentInfo['transaction_id'] ?? null,
        ]);

        if ($settings->purchase_requires_approval) {
            $this->notifyAdminsForApproval($promotion);
        } else {
            $promotion->activate();
            $this->applyRankBonuses($user, $targetRank);
            $this->notifyUserPromotion($user, $targetRank);
        }

        return $promotion;
    }

    /**
     * Apply rank bonuses to user
     *
     * public: หน้าอนุมัติเลื่อนยศของแอดมินเรียกหลังอนุมัติสำเร็จด้วย (เหมือนตอนเลื่อนอัตโนมัติ/ซื้อยศ)
     * โบนัสที่เป็นเงินจะกลายเป็นคำขอรอแอดมินอนุมัติ (RankBonusPayoutService) เรียกซ้ำได้ไม่เกิดคำขอซ้ำ
     */
    public function applyRankBonuses(User $user, Rank $rank): void
    {
        $bonuses = $rank->activeBonuses()->where('auto_apply', true)->get();

        foreach ($bonuses as $bonus) {
            try {
                $bonus->applyToUser($user);
                Log::info("Applied bonus {$bonus->id} to user {$user->id}");
            } catch (\Exception $e) {
                Log::error('Failed to apply bonus: '.$e->getMessage());
            }
        }
    }

    /**
     * Notify user about promotion
     */
    private function notifyUserPromotion(User $user, Rank $rank): void
    {
        Notification::create([
            'user_id' => $user->id,
            'type' => 'rank_promotion',
            'title' => __('Congratulations! Rank Promotion'),
            'title_th' => 'ยินดีด้วย! คุณได้รับการเลื่อนระดับ',
            'message' => __('You have been promoted to :rank', ['rank' => $rank->name]),
            'message_th' => "คุณได้เลื่อนขั้นเป็น {$rank->name_th}",
            'data' => json_encode([
                'rank_id' => $rank->id,
                'rank_name' => $rank->name,
                'rank_level' => $rank->level,
            ]),
        ]);
    }

    /**
     * Notify admins for approval
     */
    private function notifyAdminsForApproval(RankPromotion $promotion): void
    {
        $settings = RankSetting::get();
        $adminIds = $settings->approval_admins ?? [];

        if (empty($adminIds)) {
            // Notify all super admins
            $admins = User::where('is_super_admin', true)->get();
        } else {
            $admins = User::whereIn('id', $adminIds)->get();
        }

        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type' => 'rank_approval_needed',
                'title' => __('Rank Promotion Approval Required'),
                'title_th' => 'ต้องการอนุมัติการเลื่อนระดับ',
                'message' => __('User :name requests promotion to :rank', [
                    'name' => $promotion->user->name,
                    'rank' => $promotion->toRank->name,
                ]),
                'message_th' => "{$promotion->user->name} ขอเลื่อนระดับเป็น {$promotion->toRank->name_th}",
                'data' => json_encode([
                    'promotion_id' => $promotion->id,
                    'user_id' => $promotion->user_id,
                ]),
            ]);
        }
    }

    /**
     * Get leaderboard
     */
    public function getLeaderboard(int $limit = 100): array
    {
        return BoardVisibility::exclude(User::with(['currentRank', 'mlmMembers']), 'id')
            ->whereNotNull('current_rank_id')
            ->orderByDesc('rank_points')
            ->orderBy('rank_updated_at')
            ->limit($limit)
            ->get()
            ->map(function ($user, $index) {
                // คำนวณรายได้จาก MLM commissions
                $totalEarnings = $user->mlmCommissions()
                    ->whereIn('status', ['approved', 'paid'])
                    ->sum('commission_amount');

                return [
                    'rank_position' => $index + 1,
                    'user' => $user,
                    'rank' => $user->currentRank,
                    'points' => $user->rank_points,
                    'earnings' => $totalEarnings ?? 0,
                ];
            })
            ->toArray();
    }
}
