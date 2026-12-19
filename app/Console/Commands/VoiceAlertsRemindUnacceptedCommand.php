<?php

namespace App\Console\Commands;

use App\Services\VoiceAlerts\OrderVoiceAlertService;
use Illuminate\Console\Command;

/**
 * 🔊 ตามร้านที่ยังไม่กดรับออเดอร์ ด้วยเสียงน้องพร้อม (ทุกนาที)
 *
 * ร้านค้า: เตือนนาทีที่ 2 / 5 / 9 → ใกล้หมดเวลา (deadline − 3) เตือนด่วน + บอกผู้ซื้อว่ากำลังตามร้าน
 *          → ครบ voice_alerts.accept_deadline_minutes (15) แจ้งผู้ซื้อให้เลือกรอต่อ/ยกเลิก (ไม่ยกเลิกเอง)
 * ตลาดสด: เหมือนกันแต่ใช้ fresh_market.pending_expiry_minutes และไม่มีขั้นครบเวลา (sweep ยกเลิก + คืนเงินเอง)
 * รอบละขั้นเดียวต่อออเดอร์ กันซ้ำด้วยแคช — รันซ้ำ/พร้อมกันไม่เด้งซ้ำ
 *
 * Usage: php artisan voice-alerts:remind-unaccepted [--limit=200]
 */
class VoiceAlertsRemindUnacceptedCommand extends Command
{
    protected $signature = 'voice-alerts:remind-unaccepted {--limit=200 : จำนวนออเดอร์สูงสุดต่อรอบ (ต่อประเภท)}';

    protected $description = 'เตือนร้านที่ยังไม่กดรับออเดอร์เป็นระยะ และแจ้งผู้ซื้อเมื่อใกล้/ครบเวลา (เสียงน้องพร้อม)';

    public function handle(OrderVoiceAlertService $alerts): int
    {
        $stats = $alerts->remindUnacceptedOrders(max(1, (int) $this->option('limit')));

        $this->info("shop={$stats['shop']} fresh_market={$stats['fresh_market']}");

        return self::SUCCESS;
    }
}
