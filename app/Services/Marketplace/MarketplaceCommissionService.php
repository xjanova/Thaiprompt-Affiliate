<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceCommission;
use App\Models\MarketplaceOrder;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Services\MlmUnilevelService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MarketplaceCommissionService
{
    /**
     * Calculate and create commissions for an order
     */
    public function calculateCommissions(MarketplaceOrder $order): array
    {
        if (! $order->affiliateUser) {
            Log::warning("Order {$order->id} has no affiliate user");

            return [];
        }

        DB::beginTransaction();

        try {
            // 🔒 ล็อกแถวออเดอร์แล้วเช็กสถานะซ้ำในธุรกรรม → คำนวณซ้ำ/พร้อมกันไม่สร้างคอมมิชชั่นซ้ำ
            $lockedOrder = MarketplaceOrder::whereKey($order->id)->lockForUpdate()->first();
            if (! $lockedOrder || $lockedOrder->commission_status !== 'pending') {
                DB::rollBack();
                Log::warning("Order {$order->id} is not pending commission calculation", [
                    'current_status' => $lockedOrder->commission_status ?? null,
                ]);

                return [];
            }
            $order->setRawAttributes($lockedOrder->getAttributes(), true);

            $commissions = [];

            // 1. Calculate Direct Commission (for the user who shared the link)
            $directCommission = $this->calculateDirectCommission($order);
            if ($directCommission) {
                $commissions[] = $directCommission;
            }

            // 2. Calculate MLM Commissions (for upline sponsors)
            $mlmCommissions = $this->calculateMlmCommissions($order);
            $commissions = array_merge($commissions, $mlmCommissions);

            // Update order status
            $order->update([
                'commission_status' => 'calculated',
                'commission_calculated_at' => now(),
            ]);

            DB::commit();

            Log::info("Commissions calculated for order {$order->id}", [
                'total_commissions' => count($commissions),
                'total_amount' => array_sum(array_column($commissions, 'commission_amount')),
            ]);

            return $commissions;
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Failed to calculate commissions for order {$order->id}: {$e->getMessage()}");

            return [];
        }
    }

    /**
     * Calculate direct commission for the affiliate user
     */
    private function calculateDirectCommission(MarketplaceOrder $order): ?MarketplaceCommission
    {
        $commissionRate = $order->commission_rate ?? $order->account->commission_rate ?? $order->platform->default_commission_rate;

        if ($commissionRate <= 0) {
            return null;
        }

        $commissionAmount = ($order->total_amount * $commissionRate) / 100;
        $platformFee = $order->platform_fee ?? 0;
        $netCommission = $commissionAmount - $platformFee;

        return MarketplaceCommission::create([
            'user_id' => $order->affiliate_user_id,
            'order_id' => $order->id,
            'affiliate_link_id' => $order->affiliate_link_id,
            'platform_id' => $order->platform_id,
            'commission_type' => 'direct',
            'order_amount' => $order->total_amount,
            'commission_rate' => $commissionRate,
            'commission_amount' => $commissionAmount,
            'platform_fee' => $platformFee,
            'net_commission' => $netCommission,
            'currency' => $order->currency,
            'status' => 'pending',
        ]);
    }

    /**
     * Calculate MLM commissions for upline members
     */
    private function calculateMlmCommissions(MarketplaceOrder $order): array
    {
        $commissions = [];

        // Get the affiliate user's MLM membership
        $mlmMember = MlmMember::where('user_id', $order->affiliate_user_id)
            ->where('status', 'active')
            ->first();

        if (! $mlmMember) {
            return [];
        }

        $mlmPlan = $mlmMember->mlmPlan;

        if (! $mlmPlan) {
            return [];
        }

        // Calculate Unilevel Commissions
        if ($mlmPlan->type === 'unilevel' || $mlmPlan->type === 'hybrid') {
            $unilevelCommissions = $this->calculateUnilevelCommissions($order, $mlmMember, $mlmPlan);
            $commissions = array_merge($commissions, $unilevelCommissions);
        }

        // Calculate Binary Commissions (if applicable)
        if ($mlmPlan->type === 'binary' || $mlmPlan->type === 'hybrid') {
            // Binary commissions are typically calculated based on PV
            // For marketplace orders, we can treat the order amount as PV
            // This would be handled by the existing MLM system
        }

        return $commissions;
    }

    /**
     * Calculate unilevel commissions
     * ใช้ค่าจาก Global Settings แทน per-plan settings
     *
     * ⚠️ (2026-11-22 audit) ตั้งใจไม่เรียก MlmUnilevelService::calculateUnilevelCommissions — กติกาต่างกันจริง:
     *   - ที่นี่: ฐาน = ยอดออเดอร์ marketplace (total_amount, บาท) × % ของชั้น · เขียนแถว marketplace_commissions
     *     (status pending รอแอดมินอนุมัติ/จ่ายผ่าน approveCommission/payCommission) · สายแนะนำหยุดที่ผู้แนะนำที่ไม่ active
     *   - MlmUnilevelService: ฐาน = PV × commission_per_pv · rank multiplier · compression · เช็กรักษายอด (retention)
     *     · เขียนแถว mlm_commissions ของ Order ภายใน
     *   ส่งต่อไปใช้ engine กลางจะเปลี่ยนยอดจ่ายของคอมนอกระบบ (Lazada/Shopee) — ต้องให้เจ้าของตัดสินก่อน
     *   พฤติกรรมปัจจุบันถูกตรึงด้วย tests/Feature/AuditFixes/MarketplaceUnilevelRulesTest
     *
     * ⚠️ ข้อสังเกต: calculateMlmCommissions อ่าน $mlmMember->mlmPlan ซึ่งไม่ใช่ relation ของ MlmMember (ชื่อจริงคือ plan())
     *   → ได้ null เสมอ → ขั้น unilevel นี้ "ไม่เคยถูกเรียก" บน prod (ไม่มีคอม mlm_unilevel ของ marketplace เลย)
     *   ตั้งใจยังไม่แก้ชื่อ relation: แก้แล้ว = เริ่มสร้างคอมที่ไม่เคยจ่ายมาก่อน (เปลี่ยนยอดจ่าย) ต้องให้เจ้าของตัดสิน
     */
    private function calculateUnilevelCommissions(MarketplaceOrder $order, MlmMember $member, MlmPlan $plan): array
    {
        $commissions = [];
        // ใช้ Global Settings แทน per-plan settings
        $levels = MlmGlobalSetting::get('unilevel_levels', []);
        $maxDepth = MlmGlobalSetting::get('unilevel_max_depth', 10);

        // Get upline path
        $uplinePath = $this->getUnilevelUplinePath($member, $maxDepth);

        foreach ($uplinePath as $level => $uplineMember) {
            $levelNumber = $level + 1; // Level starts from 1

            if ($levelNumber > $maxDepth) {
                break;
            }

            // แก้ Bug #12: unilevel_levels เก็บเป็น array of objects [{percentage: X}]
            // ไม่ใช่ string key format level_N → ใช้ array index ให้ตรงกับ MlmUnilevelService
            $levelConfig = $levels[$level] ?? null;
            $commissionPercentage = is_array($levelConfig) ? ($levelConfig['percentage'] ?? 0) : (is_numeric($levelConfig) ? $levelConfig : 0);

            if ($commissionPercentage <= 0) {
                continue;
            }

            $commissionAmount = ($order->total_amount * $commissionPercentage) / 100;

            $commissions[] = MarketplaceCommission::create([
                'user_id' => $uplineMember->user_id,
                'order_id' => $order->id,
                'affiliate_link_id' => $order->affiliate_link_id,
                'platform_id' => $order->platform_id,
                'commission_type' => 'mlm_unilevel',
                'mlm_level' => $levelNumber,
                'mlm_sponsor_id' => $level === 0 ? $order->affiliate_user_id : $uplinePath[$level - 1]->user_id,
                'order_amount' => $order->total_amount,
                'commission_rate' => $commissionPercentage,
                'commission_amount' => $commissionAmount,
                'platform_fee' => 0,
                'net_commission' => $commissionAmount,
                'currency' => $order->currency,
                'status' => 'pending',
            ]);
        }

        return $commissions;
    }

    /**
     * Get unilevel upline path
     */
    private function getUnilevelUplinePath(MlmMember $member, int $maxDepth): array
    {
        $upline = [];
        $currentMember = $member;
        $depth = 0;

        while ($currentMember->unilevel_sponsor_id && $depth < $maxDepth) {
            // แก้ Bug #13: unilevel_sponsor_id เป็น MlmMember ID ไม่ใช่ user_id
            $sponsor = MlmMember::where('id', $currentMember->unilevel_sponsor_id)
                ->where('status', 'active')
                ->first();

            if (! $sponsor) {
                break;
            }

            $upline[] = $sponsor;
            $currentMember = $sponsor;
            $depth++;
        }

        return $upline;
    }

    /**
     * Approve commission and add to wallet
     */
    public function approveCommission(MarketplaceCommission $commission, ?int $approvedBy = null): bool
    {
        if ($commission->status !== 'pending') {
            return false;
        }

        DB::beginTransaction();

        try {
            $commission->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $approvedBy ?? auth()->id(),
            ]);

            DB::commit();

            Log::info("Commission {$commission->id} approved", [
                'user_id' => $commission->user_id,
                'amount' => $commission->net_commission,
            ]);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Failed to approve commission {$commission->id}: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Pay commission to user wallet
     */
    public function payCommission(MarketplaceCommission $commission): bool
    {
        DB::beginTransaction();

        try {
            // 🔒 ล็อกแถวคอมมิชชั่นแล้วเช็กสถานะซ้ำในธุรกรรม → จ่ายซ้ำ/พร้อมกันไม่เครดิตสองรอบ
            $locked = MarketplaceCommission::whereKey($commission->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'approved') {
                DB::rollBack();

                return false;
            }
            $commission->setRawAttributes($locked->getAttributes(), true);

            // กันซ้ำอีกชั้น: เคยมีธุรกรรมกระเป๋าของคอมมิชชั่นนี้แล้ว → ไม่เครดิตซ้ำ
            $alreadyCredited = \App\Models\WalletTransaction::where('reference_type', MarketplaceCommission::class)
                ->where('reference_id', $commission->id)
                ->exists();
            if ($alreadyCredited) {
                DB::rollBack();
                Log::warning("Commission {$commission->id} already has a wallet transaction — skip");

                return false;
            }

            $user = $commission->user;
            $wallet = $user->wallet;

            if (! $wallet) {
                throw new \Exception("User {$user->id} has no wallet");
            }

            // 🔒 ล็อกกระเป๋าแล้วอ่านยอดล่าสุด (balance_before/after ต้องไม่เพี้ยนเมื่อมีรายการพร้อมกัน)
            $wallet = \App\Models\Wallet::whereKey($wallet->id)->lockForUpdate()->first();

            // Create wallet transaction
            $transaction = $wallet->transactions()->create([
                'user_id' => $user->id,
                'type' => 'commission', // enum wallet_transactions.type ไม่มีค่า 'credit' (เดิม insert ล้มทุกครั้งใน strict mode)
                'amount' => $commission->net_commission,
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance + $commission->net_commission,
                'currency' => $commission->currency,
                'reference_type' => MarketplaceCommission::class,
                'reference_id' => $commission->id,
                'status' => 'completed',
                'metadata' => [
                    'source' => 'marketplace_commission',
                    'platform' => $commission->platform->slug,
                    'order_id' => $commission->order_id,
                ],
                'completed_at' => now(),
            ]);

            // Update wallet balance
            $wallet->increment('balance', $commission->net_commission);
            $wallet->increment('total_income', $commission->net_commission);
            $wallet->update(['last_transaction_at' => now()]);

            // Update commission status
            $commission->update([
                'status' => 'paid',
                'paid_at' => now(),
                'wallet_transaction_id' => $transaction->id,
            ]);

            DB::commit();

            Log::info("Commission {$commission->id} paid to wallet", [
                'user_id' => $user->id,
                'amount' => $commission->net_commission,
                'wallet_balance' => $wallet->balance,
            ]);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Failed to pay commission {$commission->id}: {$e->getMessage()}");

            return false;
        }
    }
}
