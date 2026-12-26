<?php

namespace Tests\Feature\RiderR2;

use App\Services\RiderJobService;
use Illuminate\Support\Facades\DB;

/**
 * ลำดับล็อกเดียวกันทั้งระบบ: ออเดอร์ → งาน (ไล่ตรวจ 2026-12-20)
 *
 * ยกเลิกออเดอร์ล็อกออเดอร์ก่อนแล้วค่อยล็อกงาน · ถ้าไรเดอร์เปลี่ยนสถานะโดยล็อกงานก่อนแล้วค่อยแตะออเดอร์
 * สองฝั่งกดพร้อมกัน → MySQL ตัดฝั่งหนึ่งทิ้ง (deadlock) ผู้ใช้เห็น error · เทสต์นี้ยืนยันว่าแถวออเดอร์ถูกล็อกก่อนแถวงาน
 */
class RiderLockOrderTest extends HandoverTestCase
{
    /**
     * @return array<int, string> ตารางที่ถูก SELECT ... FOR UPDATE ตามลำดับ
     */
    private function lockedTables(callable $run): array
    {
        $tables = [];
        DB::listen(function ($query) use (&$tables) {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'for update') && preg_match('/from `([a-z_]+)`/', $sql, $m)) {
                $tables[] = $m[1];
            }
        });

        $run();

        return $tables;
    }

    private function assertOrderLockedBeforeJob(array $tables): void
    {
        $orderAt = array_search('orders', $tables, true);
        $jobAt = array_search('rider_jobs', $tables, true);

        $this->assertNotFalse($orderAt, 'ต้องล็อกแถวออเดอร์');
        $this->assertNotFalse($jobAt, 'ต้องล็อกแถวงาน');
        $this->assertLessThan($jobAt, $orderAt, 'ต้องล็อกออเดอร์ก่อนงาน: '.implode(' → ', $tables));
    }

    public function test_rider_status_change_locks_order_before_job(): void
    {
        [$order] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider, 'accepted', ['picked_up_at' => null]);

        $tables = $this->lockedTables(fn () => app(RiderJobService::class)->markPickingUp($job->fresh(), $rider));

        $this->assertSame('picking_up', $job->fresh()->status);
        $this->assertOrderLockedBeforeJob($tables);
    }

    public function test_no_rider_auto_cancel_locks_order_before_job(): void
    {
        [$order] = $this->makeDeferredShopOrder();
        $rider = $this->makeRider();
        $job = $this->makeHandoverJob($order, $rider, 'pending', ['rider_id' => null, 'picked_up_at' => null, 'accepted_at' => null]);

        $tables = $this->lockedTables(fn () => $order->fresh()->riderCancelForNoRider($job->fresh(), 'หาไรเดอร์ไม่ได้'));

        $this->assertOrderLockedBeforeJob($tables);
    }
}
