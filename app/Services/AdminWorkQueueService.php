<?php

namespace App\Services;

use App\Http\Controllers\Api\Admin\Approvals\ApprovalsSummaryController;
use App\Http\Controllers\Api\Admin\OpsSummaryController;
use App\Http\Controllers\Api\Admin\WorkAlertsController;
use App\Models\KycVerification;
use App\Models\OwnerPayout;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\ShopOrderCase;
use App\Models\StoreVatRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * คิวงานที่รอแอดมิน (ถอนเงิน / สลิปเติมเงิน / บัญชีรับเงิน / KYC / Ticket / ร้านปฏิเสธออเดอร์ / ถอนรายได้บอท)
 *
 * แหล่งเดียวของเงื่อนไข "งานค้าง" — ใช้ทั้งหน้าแดชบอร์ดและตัวเลขใน sidebar
 * เงื่อนไขต้องตรงกับหน้าคิวจริงของแต่ละเรื่อง ไม่งั้นตัวเลขกับรายการจะไม่เท่ากัน
 */
class AdminWorkQueueService
{
    /** คิวที่หน้าจริงบังคับสิทธิ์ approve_withdrawals — คนไม่มีสิทธิ์เห็นแค่จำนวน */
    public const RESTRICTED = ['topup_slips', 'payout_accounts', 'store_vat_requests', 'owner_payouts'];

    public const BADGE_KEY = 'admin:work-queue:badges';

    /** อายุแคช (วินาที) — สั้นพอให้งานที่ระบบเคลียร์เอง (AI/ตรวจสลิปอัตโนมัติ) ลดเลขทันรอบโพลของกระดิ่ง */
    private const BADGE_TTL = 15;

    /**
     * query ของแต่ละคิว (ยังไม่ดึงข้อมูล)
     *
     * @return array<string, Builder>
     */
    public function queries(): array
    {
        return [
            'withdrawals' => WithdrawalRequest::pending(),
            'topup_slips' => PaymentTransaction::where('type', 'wallet_topup')
                ->where('payment_method', PaymentGatewayService::BANK_SLIP_METHOD)
                ->whereIn('status', ['pending', 'processing']),
            'payout_accounts' => PaymentMethod::pendingVerification(),
            'store_vat_requests' => StoreVatRequest::pending(),
            'kyc' => KycVerification::pending(),
            'tickets' => Ticket::awaitingStaff(),
            'shop_order_cases' => ShopOrderCase::query()->awaitingDecision(),
            'owner_payouts' => OwnerPayout::where('status', 'processing'),
        ];
    }

    /**
     * จำนวนงานค้างแบบสด (หน้าแดชบอร์ด)
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        return array_map(fn (Builder $q) => $q->count(), $this->queries());
    }

    /**
     * จำนวนงานค้างสำหรับป้ายใน sidebar — แคชสั้นๆ เพราะถูกเรียกทุกหน้า
     *
     * แอดมินกดทำรายการใดๆ = ล้างแคชทันที (forgetBadges จาก middleware admin.counts) → หน้าถัดไปเลขตรงเลย
     * แคชหรือฐานข้อมูลมีปัญหา = ไม่โชว์ป้าย (เมนูต้องไม่ทำให้ทั้งหน้า 500)
     *
     * @return array<string, int>
     */
    public function badgeCounts(): array
    {
        try {
            return Cache::remember(self::BADGE_KEY, self::BADGE_TTL, fn () => $this->counts());
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * แอดมินเพิ่งทำรายการ → ตัวเลขที่จำไว้ใช้ไม่ได้แล้ว (sidebar + หน้าสรุปของแอปแอดมิน)
     *
     * แคชมีปัญหาต้องไม่ทำให้รายการที่ทำสำเร็จแล้วกลายเป็น error
     */
    public function forgetBadges(): void
    {
        try {
            foreach ([self::BADGE_KEY, OpsSummaryController::CACHE_KEY, ApprovalsSummaryController::CACHE_KEY, WorkAlertsController::TASKS_CACHE_KEY] as $key) {
                Cache::forget($key);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * รายการตัวอย่างต้นคิว (เก่าสุดก่อน = มาก่อนได้ตรวจก่อน เรียงเหมือนหน้าคิวจริง)
     *
     * คิวที่ต้องมีสิทธิ์ approve_withdrawals จะไม่ถูกดึงให้คนที่ไม่มีสิทธิ์ (null = ไม่มีสิทธิ์ดู)
     *
     * @return array<string, \Illuminate\Support\Collection|null>
     */
    public function previews(User $viewer, int $limit = 8): array
    {
        $allowed = $viewer->hasPermission('approve_withdrawals');
        $with = [
            'withdrawals' => ['user:id,name,email', 'paymentMethod'],
            'topup_slips' => ['user:id,name,email'],
            'payout_accounts' => ['user:id,name,email'],
            'store_vat_requests' => ['store:id,store_name'],
            'kyc' => ['user:id,name,email'],
            'tickets' => ['user:id,name,email', 'category'],
            'shop_order_cases' => ['vendorStore:id,store_name', 'freshMarketSeller:id,shop_name'],
            'owner_payouts' => ['owner:id,name'],
        ];
        $orderBy = ['payout_accounts' => 'verification_submitted_at', 'shop_order_cases' => 'opened_at'];

        $rows = [];
        foreach ($this->queries() as $key => $query) {
            $rows[$key] = in_array($key, self::RESTRICTED, true) && ! $allowed
                ? null
                : $query->with($with[$key])->orderBy($orderBy[$key] ?? 'created_at')->limit($limit)->get();
        }

        return $rows;
    }
}
