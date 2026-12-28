<?php

namespace App\Console\Commands;

use App\Models\Rider;
use App\Models\RiderVehicleRequest;
use App\Services\Rider\VehicleRequestService;
use App\Services\RiderAccountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * อนุมัติไรเดอร์จักรยาน/เดินเท้าอัตโนมัติ (ทุก 5 นาที)
 *
 * เก็บตกสิ่งที่อนุมัติทันทีไม่ได้: ใบสมัครที่ KYC เพิ่งผ่าน และคำขอเปลี่ยนรถที่ไรเดอร์เพิ่งส่งงานค้างเสร็จ
 *
 * Usage: php artisan rider:auto-approve
 */
class RiderAutoApproveCommand extends Command
{
    protected $signature = 'rider:auto-approve';

    protected $description = 'อนุมัติไรเดอร์จักรยาน/เดินเท้าที่เงื่อนไขครบแล้วอัตโนมัติ';

    public function handle(RiderAccountService $accounts, VehicleRequestService $requests): int
    {
        $riders = 0;
        $vehicles = 0;

        Rider::query()
            ->where('status', 'pending')
            ->whereIn('vehicle_type', RiderAccountService::NO_DOCUMENT_VEHICLES)
            ->whereNull('rejected_at')
            ->whereNull('suspended_at')
            ->chunkById(100, function ($rows) use ($accounts, &$riders) {
                foreach ($rows as $rider) {
                    $riders += $this->attempt(fn () => $accounts->autoApprove($rider)->status === 'approved', ['rider_id' => $rider->id]);
                }
            });

        RiderVehicleRequest::pending()
            ->whereIn('requested->vehicle_type', RiderAccountService::NO_DOCUMENT_VEHICLES)
            ->chunkById(100, function ($rows) use ($requests, &$vehicles) {
                foreach ($rows as $row) {
                    $vehicles += $this->attempt(fn () => $requests->autoApprove($row), ['request_id' => $row->id]);
                }
            });

        $this->info("riders={$riders} vehicles={$vehicles}");

        return self::SUCCESS;
    }

    /**
     * รายการเดียวพังต้องไม่หยุดรายการที่เหลือ
     *
     * @param  array<string, int>  $context
     */
    private function attempt(callable $approve, array $context): int
    {
        try {
            return $approve() ? 1 : 0;
        } catch (\Throwable $e) {
            Log::error('Rider: auto approve failed', $context + ['error' => $e->getMessage()]);

            return 0;
        }
    }
}
