<?php

namespace App\Console\Commands;

use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingWorker;
use App\Services\RiderNotificationService;
use App\Services\Sourcing\SourcingBuyer;
use App\Services\Sourcing\SourcingPlanner;
use App\Services\Sourcing\SourcingPurchases;
use App\Services\Sourcing\SourcingTracking;
use Illuminate\Console\Command;

/**
 * วางแผนงานหาสินค้าเข้าร้านทางการ (ทุก 10 นาที)
 */
class SourcingPlan extends Command
{
    protected $signature = 'sourcing:plan';

    protected $description = 'เติมงานค้นสินค้าให้ครบจำนวนต่อวัน ตรวจราคาตามรอบ เช็กพัสดุ และเก็บออเดอร์ที่ยังไม่เข้าคิวสั่งซื้อ';

    public function handle(SourcingPlanner $planner, SourcingPurchases $purchases, SourcingBuyer $buyer, SourcingTracking $tracking): int
    {
        $missed = $purchases->reconcile();

        if (! SourcingWorker::where('is_active', true)->whereNotNull('last_seen_at')->exists()) {
            $this->info("ยังไม่มีเครื่อง Chrome ที่เชื่อมต่อ (เก็บออเดอร์เข้าคิว {$missed} รายการ)");

            return self::SUCCESS;
        }
        $this->alertOffline();
        $purchases->recheckOpen();
        $done = $planner->run();
        $buyer->plan();
        $tracked = $tracking->plan();

        // ประวัติงานที่จบแล้วไม่ต้องเก็บนาน
        SourcingJob::whereNotNull('finished_at')->where('finished_at', '<', now()->subDays(14))->limit(5000)->delete();

        $this->info("ค้น {$done['searches']} · ตรวจราคา {$done['refreshes']} · เช็กพัสดุ {$tracked} · เก็บออเดอร์ {$missed}");

        return self::SUCCESS;
    }

    /** เครื่องเงียบเกิน 15 นาที แจ้งแอดมินครั้งเดียวจนกว่าจะกลับมา */
    private function alertOffline(): void
    {
        $silent = SourcingWorker::where('is_active', true)->whereNull('alerted_at')->where('last_seen_at', '<', now()->subMinutes(15))->get();
        foreach ($silent as $worker) {
            $worker->update(['alerted_at' => now()]);
            app(RiderNotificationService::class)->notifyAdmins('เครื่องหาสินค้าไม่ตอบสนอง',
                "เครื่อง {$worker->name} เงียบไปตั้งแต่ {$worker->last_seen_at->timezone('Asia/Bangkok')->format('H:i')} น. กรุณาตรวจว่า Chrome ยังเปิดอยู่",
                [], route('admin.lazada-hub.sourcing.index'), 'sourcing_alert');
        }
    }
}
