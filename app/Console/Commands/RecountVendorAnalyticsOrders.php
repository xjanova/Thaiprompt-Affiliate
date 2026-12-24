<?php

namespace App\Console\Commands;

use App\Models\VendorAnalytics;
use App\Models\VendorStore;
use App\Services\VendorAnalyticsService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * นับจำนวนออเดอร์ในสถิติร้านย้อนหลังใหม่ (เดิมนับจำนวนบรรทัดสินค้าเป็นจำนวนออเดอร์)
 *
 * แก้เฉพาะ orders_count / avg_order_value / conversion_rate ของแถวที่มีอยู่ — ไม่แตะยอดเข้าชม
 * (ข้อมูลเข้าชมเก่าถูกลบตามอายุการเก็บ ถ้าคำนวณใหม่ทั้งแถวจะกลายเป็น 0) และไม่แตะยอดขายที่เก็บไว้
 * วันที่ผ่านไปแล้วนับออเดอร์ที่จ่ายในวันนั้น (คืนเงินทีหลังไม่ลดจำนวน) · ยอดขายไม่ตรงกับออเดอร์ที่พบ = ข้าม ไม่เดา
 * ค่าเริ่มต้น = แค่แสดงว่าจะเปลี่ยนกี่แถว ใส่ --apply จึงบันทึกจริง
 */
class RecountVendorAnalyticsOrders extends Command
{
    /** @var string */
    protected $signature = 'analytics:recount-vendor-orders
                            {--days=365 : ย้อนหลังกี่วัน}
                            {--store= : เฉพาะร้าน id นี้}
                            {--apply : บันทึกจริง (ไม่ใส่ = ดูผลอย่างเดียว)}';

    /** @var string */
    protected $description = 'นับจำนวนออเดอร์ในสถิติร้านย้อนหลังใหม่ (ค่าเริ่มต้นดูผลอย่างเดียว)';

    public function handle(VendorAnalyticsService $service): int
    {
        $apply = (bool) $this->option('apply');
        $from = now()->subDays(max(1, (int) $this->option('days')))->toDateString();
        $checked = 0;
        $changed = 0;
        $skipped = 0;

        VendorAnalytics::query()
            ->where('date', '>=', $from)
            ->when($this->option('store'), fn ($q, $id) => $q->where('store_id', (int) $id))
            ->chunkById(200, function ($rows) use ($service, $apply, &$checked, &$changed, &$skipped) {
                $stores = VendorStore::withTrashed()->whereIn('id', $rows->pluck('store_id')->unique())->get()->keyBy('id');

                foreach ($rows as $row) {
                    $store = $stores->get($row->store_id);
                    if (! $store) {
                        continue;
                    }

                    $checked++;
                    $day = Carbon::parse($row->date);
                    $before = (int) $row->orders_count;
                    [$start, $end] = [$day->copy()->startOfDay(), $day->copy()->endOfDay()];
                    // แถวของวันนี้ยังเดินอยู่ → ใช้กติกาเดียวกับหน้าจอสด
                    $orders = $day->isToday()
                        ? $service->countOrders($store, $start, $end)
                        : $service->countPastOrders($store, $start, $end, $row);

                    if ($orders === null) {
                        $skipped++;
                        $this->line("ร้าน {$row->store_id} วันที่ {$day->toDateString()}: ข้าม ยอดขายที่เก็บไว้ไม่ตรงกับออเดอร์ที่พบ");

                        continue;
                    }

                    $service->fillOrderCounts($row, $orders);

                    if ((int) $row->orders_count === $before) {
                        continue;
                    }

                    $changed++;
                    $this->line("ร้าน {$row->store_id} วันที่ {$day->toDateString()}: {$before} → {$row->orders_count} ออเดอร์");
                    if ($apply) {
                        $row->save();
                    }
                }
            });

        $this->info("ตรวจ {$checked} แถว ข้าม {$skipped} แถว ต้องแก้ {$changed} แถว".($apply ? ' (บันทึกแล้ว)' : ' (ยังไม่บันทึก ใส่ --apply เพื่อบันทึก)'));

        return self::SUCCESS;
    }
}
