<?php

namespace App\Services;

use App\Models\BotRental;
use App\Models\OwnerEarning;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class RentalService
{
    /**
     * 🔒 (2026-12-25) เจ้าของสั่งปิดการเช่าบอทไว้ก่อน ทุกทางเข้า (เว็บ, API, ต่ออายุ) ตอบข้อความนี้
     *
     * จะเปิดอีกครั้งต้องรับเงินให้สำเร็จก่อน แล้วค่อยสร้างการเช่าและรายได้เจ้าของบอทใน transaction เดียวกัน
     * (แบบเดียวกับ VendorSubscriptionService::payWithWallet)
     */
    public const CLOSED_MESSAGE = 'ตอนนี้ยังไม่เปิดให้เช่าหรือต่ออายุบอท';

    /**
     * Cancel rental
     */
    public function cancelRental(BotRental $rental, string $reason = ''): array
    {
        try {
            $rental->update([
                'status' => 'cancelled',
                'cancellation_reason' => $reason,
                'cancelled_at' => now(),
                'end_date' => now(),
            ]);

            Log::info('Rental cancelled', [
                'rental_id' => $rental->id,
                'reason' => $reason,
            ]);

            return [
                'success' => true,
                'message' => 'Rental cancelled successfully',
            ];
        } catch (\Exception $e) {
            Log::error('Rental cancellation failed', [
                'rental_id' => $rental->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => 'Failed to cancel rental: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Get owner earnings summary
     *
     * @param  string|null  $month  Format: YYYY-MM
     */
    public function getOwnerEarningsSummary(User $owner, ?string $month = null): array
    {
        $query = OwnerEarning::forOwner($owner->id);

        if ($month) {
            $query->forMonth($month);
        }

        $totalGross = $query->sum('gross_amount');
        $totalCommission = $query->sum('commission');
        $totalNet = $query->sum('net_amount');

        $pendingPayout = $query->where('payout_status', 'pending')->sum('net_amount');
        $paidOut = $query->where('payout_status', 'paid')->sum('net_amount');

        return [
            'total_gross' => $totalGross,
            'total_commission' => $totalCommission,
            'total_net' => $totalNet,
            'pending_payout' => $pendingPayout,
            'paid_out' => $paidOut,
            'commission_rate' => $totalGross > 0 ? ($totalCommission / $totalGross) * 100 : 0,
        ];
    }
}
