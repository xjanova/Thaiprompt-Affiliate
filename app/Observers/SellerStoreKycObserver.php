<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Seller\SellerApplicationService;
use Illuminate\Support\Facades\DB;

/**
 * users.kyc_status เปลี่ยนเป็น approved → อนุมัติคำขอเปิดร้านที่ค้างอยู่ทันที
 *
 * เกาะที่ users เพราะทุกทางที่ตัดสินผล KYC (แอดมินเว็บ, แอปแอดมิน, AI eKYC) จบที่คอลัมน์นี้
 * ทำหลัง commit — การอนุมัติร้านล้มต้องไม่ย้อนผล KYC
 */
class SellerStoreKycObserver
{
    public function updated(User $user): void
    {
        if (! $user->wasChanged('kyc_status') || $user->kyc_status !== 'approved') {
            return;
        }

        $userId = (int) $user->id;

        DB::afterCommit(fn () => app(SellerApplicationService::class)->approvePendingStoreAfterKyc($userId));
    }
}
