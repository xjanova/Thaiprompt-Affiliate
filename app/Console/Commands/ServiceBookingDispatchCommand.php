<?php

namespace App\Console\Commands;

use App\Services\ServiceBookingService;
use Illuminate\Console\Command;

/**
 * รอบหาช่างสำหรับงานบริการ (ทุกนาที)
 *
 * - ช่างไม่ตอบเกินเวลา → นับเป็นปฏิเสธ แล้วส่งงานให้ช่างคนถัดไป
 * - งานที่จ่ายแล้วแต่ยังไม่มีช่าง / ช่างปฏิเสธ → หาช่างใหม่
 * - หาไม่ได้นานเกินกำหนด หรือเลยเวลานัด → ยกเลิกโดยระบบ + คืนเงินลูกค้า
 */
class ServiceBookingDispatchCommand extends Command
{
    protected $signature = 'service-bookings:dispatch {--give-up=30 : นาทีที่หาช่างไม่ได้แล้วยกเลิก+คืนเงิน (งานด่วน/ใกล้เวลานัด)}';

    protected $description = 'หาช่างให้งานบริการที่ยังไม่มีคนรับ และคืนเงินงานที่หาช่างไม่ได้';

    public function handle(ServiceBookingService $service): int
    {
        $stats = $service->dispatchPendingBookings(max(5, (int) $this->option('give-up')));

        $this->info(sprintf(
            'หมดเวลาตอบ %d · มอบหมายใหม่ %d · ยกเลิก+คืนเงิน %d',
            $stats['expired'],
            $stats['assigned'],
            $stats['cancelled']
        ));

        return self::SUCCESS;
    }
}
