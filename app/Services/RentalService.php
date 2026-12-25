<?php

namespace App\Services;

use App\Models\BotRental;
use App\Models\OwnerEarning;
use App\Models\OwnerPayout;
use App\Models\User;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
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

    /** ยอดขั้นต่ำต่อคำขอถอนหนึ่งครั้ง (บาท) */
    public const MIN_PAYOUT = 100;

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

        return [
            'total_gross' => $totalGross,
            'total_commission' => $totalCommission,
            'total_net' => $totalNet,
            'commission_rate' => $totalGross > 0 ? ($totalCommission / $totalGross) * 100 : 0,
        ];
    }

    /**
     * ยอดเงินของเจ้าของบอท (บาท)
     *
     * available = รายได้สุทธิทั้งหมด หักคำขอถอนที่รอโอนและโอนแล้ว (คำขอที่ยกเลิกคืนยอดให้เอง)
     *
     * @return array{available: float, processing: float, paid: float}
     */
    public function getOwnerBalance(User $owner): array
    {
        $earned = (float) OwnerEarning::forOwner($owner->id)->pending()->sum('net_amount');
        $payouts = OwnerPayout::where('owner_id', $owner->id)
            ->groupBy('status')
            ->selectRaw('status, SUM(amount) as total')
            ->pluck('total', 'status');
        $processing = (float) ($payouts['processing'] ?? 0);
        $paid = (float) ($payouts['paid'] ?? 0);

        return [
            // รายได้เก็บทศนิยม 4 ตำแหน่ง เศษที่ไม่ถึงสตางค์ปัดลง จะได้ไม่ถอนเกินรายได้จริง
            'available' => max(0.0, floor(round(($earned - $processing - $paid) * 100, 2)) / 100),
            'processing' => $processing,
            'paid' => $paid,
        ];
    }

    /**
     * ส่งคำขอถอนรายได้ของเจ้าของบอท
     *
     * @param  string  $requestKey  รหัสประจำฟอร์ม ส่งซ้ำด้วยรหัสเดิมได้คำขอเดิมกลับไป (wasRecentlyCreated = false)
     * @param  string  $method  bank_transfer หรือ promptpay
     * @param  array{bank_name: ?string, account_number: string, account_name: string}  $account  บัญชีปลายทาง
     * @return OwnerPayout|null null = ยอดถอนได้ไม่พอ ไม่มีอะไรเปลี่ยน
     */
    public function requestPayout(User $owner, string $requestKey, float $amount, string $method, array $account): ?OwnerPayout
    {
        return DB::transaction(function () use ($owner, $requestKey, $amount, $method, $account) {
            // ล็อกแถวเจ้าของก่อนอ่านยอด คำขอที่ส่งมาพร้อมกันต้องต่อคิว รอบหลังจึงเห็นยอดที่หักรอบแรกแล้ว
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();

            $sent = OwnerPayout::where('owner_id', $owner->id)->where('request_key', $requestKey)->first();
            if ($sent) {
                return $sent;
            }
            if ($amount > $this->getOwnerBalance($owner)['available']) {
                return null;
            }

            return OwnerPayout::create($account + [
                'owner_id' => $owner->id,
                'request_key' => $requestKey,
                'amount' => $amount,
                'status' => 'processing',
                'payout_method' => $method,
            ]);
        }, TransactionGuard::ATTEMPTS);
    }
}
