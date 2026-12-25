<?php

namespace App\Console\Commands;

use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Shop\ShopMorningReport;
use Illuminate\Console\Command;
use Throwable;

/**
 * ☀️ ส่งรายงานเช้าให้เจ้าของร้าน e-commerce และร้านตลาดไทยพร้อม (วันละครั้งต่อคน รันซ้ำได้)
 *
 * @example php artisan shop:morning-report
 */
class ShopMorningReportCommand extends Command
{
    protected $signature = 'shop:morning-report';

    protected $description = 'ร้าน e-commerce / ตลาดไทยพร้อม: ส่งรายงานเช้า (ยอดเมื่อวาน ออเดอร์รอจัดการ ของหมด) เข้าเว็บและแอป';

    public function handle(ShopMorningReport $reports): int
    {
        $sent = 0;
        $failed = 0;

        $owners = User::query()
            ->whereNull('blocked_at')
            ->where(fn ($q) => $q
                ->whereIn('id', VendorStore::query()->where('is_active', true)->select('user_id'))
                ->orWhereIn('id', FreshMarketSeller::query()->where('is_active', true)->where('is_suspended', false)->select('user_id')));

        foreach ($owners->lazyById(200) as $owner) {
            try {
                $sent += $reports->sendTo($owner) ? 1 : 0;
            } catch (Throwable $e) {
                // ร้านเดียวพัง ร้านอื่นต้องได้รายงานต่อ
                $failed++;
                report($e);
            }
        }

        $this->info("ส่งรายงานเช้า {$sent} คน".($failed > 0 ? " ไม่สำเร็จ {$failed} คน" : ''));

        return $failed > 0 && $sent === 0 ? self::FAILURE : self::SUCCESS;
    }
}
