<?php

namespace App\Services;

use App\Models\BotRental;
use App\Models\OwnerEarning;
use App\Models\OwnerPayout;
use App\Models\User;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;
use App\Support\TransactionGuard;
use DomainException;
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

    public const KYC_REQUIRED_MESSAGE = 'กรุณายืนยันตัวตน (KYC) ให้ผ่านก่อนถอนเงิน';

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
     * ต้องผ่าน KYC และหักภาษีอัตราหลักทุกครั้ง กติกาเดียวกับการถอนเงินจากกระเป๋า (เจ้าของสั่ง 2026-12-25)
     *
     * @param  string  $requestKey  รหัสประจำฟอร์ม ส่งซ้ำด้วยรหัสเดิมได้คำขอเดิมกลับไป (wasRecentlyCreated = false)
     * @param  string  $method  bank_transfer หรือ promptpay
     * @param  array{bank_name: ?string, account_number: string, account_name: string}  $account  บัญชีปลายทาง
     *
     * @throws DomainException ยังไม่ผ่าน KYC หรือยอดถอนได้ไม่พอ (ข้อความไทยแสดงได้เลย) ไม่มีอะไรเปลี่ยน
     */
    public function requestPayout(User $owner, string $requestKey, float $amount, string $method, array $account): OwnerPayout
    {
        if (! $owner->isKycVerified()) {
            throw new DomainException(self::KYC_REQUIRED_MESSAGE);
        }

        return DB::transaction(function () use ($owner, $requestKey, $amount, $method, $account) {
            // ล็อกแถวเจ้าของก่อนอ่านยอด คำขอที่ส่งมาพร้อมกันต้องต่อคิว รอบหลังจึงเห็นยอดที่หักรอบแรกแล้ว
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();

            $sent = OwnerPayout::where('owner_id', $owner->id)->where('request_key', $requestKey)->first();
            if ($sent) {
                return $sent;
            }
            if ($amount > $this->getOwnerBalance($owner)['available']) {
                throw new DomainException('จำนวนเงินที่ขอถอนมากกว่ายอดที่ถอนได้');
            }

            return OwnerPayout::create($account + [
                'owner_id' => $owner->id,
                'request_key' => $requestKey,
                'amount' => $amount,
                'tax' => app(WithdrawalTaxService::class)->quoteForSource(WalletIncomeSource::GENERAL, $amount)->tax,
                'status' => 'processing',
                'payout_method' => $method,
            ]);
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * แอดมินโอนเงินให้เจ้าของบอทแล้ว
     *
     * @throws DomainException คำขอถูกตัดสินไปแล้ว หรือเป็นคำขอของแอดมินคนนั้นเอง
     */
    public function markPayoutPaid(OwnerPayout $payout, User $admin): OwnerPayout
    {
        if ((int) $payout->owner_id === (int) $admin->id) {
            throw new DomainException('เป็นคำขอของคุณเอง ต้องให้แอดมินคนอื่นโอน');
        }

        return $this->reviewPayout($payout, $admin, ['status' => 'paid']);
    }

    /**
     * ยกเลิกคำขอ ยอดกลับไปถอนได้เอง (getOwnerBalance ไม่นับคำขอที่ยกเลิก)
     *
     * @throws DomainException คำขอถูกตัดสินไปแล้ว
     */
    public function cancelPayout(OwnerPayout $payout, User $admin, string $reason): OwnerPayout
    {
        return $this->reviewPayout($payout, $admin, ['status' => 'cancelled', 'cancel_reason' => $reason]);
    }

    /**
     * ตัดสินคำขอที่รอโอน ทำได้ครั้งเดียว แล้วแจ้งเจ้าของบอท
     */
    private function reviewPayout(OwnerPayout $payout, User $admin, array $result): OwnerPayout
    {
        return DB::transaction(function () use ($payout, $admin, $result) {
            // ล็อกแล้วอ่านสถานะใหม่ สองคนกดพร้อมกันคนหลังต้องเห็นผลของคนแรก
            $payout = OwnerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($payout->status !== 'processing') {
                throw new DomainException('คำขอ #'.$payout->id.' ตัดสินไปแล้ว สถานะตอนนี้คือ '.OwnerPayout::STATUSES[$payout->status]);
            }

            $payout->update($result + ['reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            // แจ้งไม่สำเร็จต้องไม่ทำให้แอดมินเห็นว่าโอนไม่สำเร็จ สถานะจริงดูได้ที่หน้าประวัติการจ่ายเงิน
            NotificationService::sendAfterCommit(fn () => rescue(fn () => app(NotificationService::class)->notifyOwnerPayoutReviewed($payout)));

            return $payout;
        }, TransactionGuard::ATTEMPTS);
    }
}
