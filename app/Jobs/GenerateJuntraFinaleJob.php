<?php

namespace App\Jobs;

use App\Services\Fortune\JuntraFinaleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * 🌟 (2026-11-30) สร้างบทสรุปสุดท้าย (Grand Finale) ที่เว็บจันทราขอ — นอกเวลา HTTP
 *
 * AI เขียนบทสรุป ~6000 token ใช้เวลาเกิน timeout HTTP (~60 วิ) ได้ → เว็บได้ 202 แล้วมาถามผลทีหลัง
 *
 * ⚠️ คิว tpix-default = คิวที่มี worker จริงบน prod (ชื่อใหม่ = ไม่มีใครกิน งานค้างเงียบ)
 * ⚠️ $tries = 1: redis retry_after = 90 วิ แต่งานนี้อาจนานกว่านั้น — งานถูกหยิบซ้ำเมื่อไหร่
 *    worker ตัวที่สองจะ mark ล้มแทนการรันซ้ำ (ไม่เรียก AI ซ้ำ ไม่เผาเงินซ้ำ)
 *    + JuntraFinaleService::generate จองแถวแบบ atomic อีกชั้น
 * ⚠️ ไม่มี failed() — ถ้าตัวที่สองเรียก failed() ระหว่างตัวแรกยังคิดอยู่ จะทับผลเป็น failed ผิด ๆ
 *    งานที่ตายกลางทางจริง = แถวค้าง pending → GET ถือว่าล้มเมื่อเกิน JuntraFinale::STALE_AFTER_MINUTES
 */
class GenerateJuntraFinaleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** AI + fallback ข้ามคีย์ (บทสรุปยาว) — เผื่อเหมือนงาน Deep */
    public int $timeout = 300;

    public function __construct(public int $finaleId)
    {
        $this->onQueue('tpix-default');
    }

    public function handle(JuntraFinaleService $service): void
    {
        $service->generate($this->finaleId);
    }
}
