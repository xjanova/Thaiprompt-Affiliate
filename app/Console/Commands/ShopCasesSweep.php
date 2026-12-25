<?php

namespace App\Console\Commands;

use App\Services\Shop\ShopOrderCaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * ออเดอร์ที่จ่ายเงินแล้วแต่ร้านปฏิเสธ/ไม่กดรับ (2026-12-23)
 *
 * 1) ร้าน e-commerce: จ่ายแล้วแต่ร้านไม่กดรับเกิน shop_cases.not_accepted_minutes (60 นาทีที่ร้านเปิด)
 *    → เปิดเรื่องให้ร้านชี้แจง (ไม่ยกเลิกออเดอร์) — ตลาดไทยพร้อมเปิดเรื่องตอน fresh-market:sweep-orders ยกเลิกให้อยู่แล้ว
 * 2) ร้านไม่ชี้แจงครบ 24 ชม. → เข้าคิวแอดมิน
 * 3) แจ้งแอดมินว่ามีเรื่องใหม่ รวมเป็นข้อความเดียวต่อรอบ
 *
 * รันซ้ำ/ชนกันได้ปลอดภัย: 1 ออเดอร์ 1 ร้าน มีเรื่อง "ไม่กดรับ" ได้เรื่องเดียว (unique) · ล็อกออเดอร์แล้วตรวจสถานะซ้ำก่อนเปิด
 *
 * @example php artisan shop-cases:sweep --limit=200
 */
class ShopCasesSweep extends Command
{
    protected $signature = 'shop-cases:sweep {--limit=200 : เปิดเรื่องใหม่สูงสุดกี่เรื่องต่อรอบ}';

    protected $description = 'เปิดเรื่องออเดอร์ที่จ่ายแล้วแต่ร้านไม่กดรับ และส่งเรื่องที่ครบกำหนดชี้แจงให้แอดมินพิจารณา';

    public function handle(ShopOrderCaseService $cases): int
    {
        $steps = [
            'เปิดเรื่องที่ร้านไม่กดรับ' => fn () => $cases->openNotAccepted(max(1, (int) $this->option('limit'))),
            'ครบเวลาชี้แจง ส่งให้แอดมิน' => fn () => $cases->escalateOverdue(),
            'แจ้งแอดมินเรื่องใหม่' => fn () => $cases->notifyAdminsOfNew(),
        ];

        $ok = true;
        foreach ($steps as $label => $step) {
            // ขั้นไหนพังไม่ให้ขั้นถัดไปหยุดตาม (รอบหน้าลองใหม่เอง)
            try {
                $this->info($label.': '.$step().' เรื่อง');
            } catch (\Throwable $e) {
                $ok = false;
                Log::error('shop-cases:sweep ล้มเหลว', ['step' => $label, 'error' => $e->getMessage()]);
                $this->error($label.': ไม่สำเร็จ');
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
