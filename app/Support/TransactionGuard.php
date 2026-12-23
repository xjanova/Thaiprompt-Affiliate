<?php

namespace App\Support;

use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\DB;

/**
 * 🔒 (2026-12-22) กันเงินผิดเมื่อฐานข้อมูลชนล็อก (deadlock / lock wait timeout)
 *
 * MySQL ย้อน transaction "ทั้งก้อน" เมื่อ deadlock — ไม่ใช่แค่ savepoint ชั้นใน
 * โค้ดเงินหลายจุดจับ \Throwable แล้วทำงานต่อ (ตั้งใจให้งานรองล้มได้โดยไม่กระทบงานหลัก)
 * แต่ถ้าสิ่งที่จับได้คือ deadlock งานที่ทำไปแล้วหายหมด และคำสั่งที่เหลือจะเขียนแบบ autocommit
 * = คืนเงินแล้วแต่ลูกค้าไม่ได้เงิน / แบ่งกำไรครึ่งเดียว / หักเงินร้านเดียวจากสองร้าน
 *
 * วิธีใช้: ใส่เป็นบรรทัดแรกใน catch ที่อยู่ระหว่าง transaction ก่อน log แล้วไปต่อ
 */
final class TransactionGuard
{
    /** จำนวนรอบที่ transaction เงินชั้นนอกสุดลองใหม่เมื่อชนล็อก (ชั้นในลองเองไม่ได้ ต้องเริ่มใหม่ทั้งก้อน) */
    public const ATTEMPTS = 3;

    /**
     * โยน exception ต่อ ถ้าเป็นการชนล็อกขณะยังอยู่ใน transaction (งานก่อนหน้าหายไปแล้ว ห้ามทำต่อ)
     *
     * ไม่มี transaction เปิดอยู่ = งานที่ล้มย้อนตัวเองครบแล้ว → ไม่โยน ผู้เรียก log แล้วไปต่อได้ปลอดภัย
     *
     * @throws \Throwable
     */
    public static function rethrowIfAborted(\Throwable $e): void
    {
        if (DB::transactionLevel() > 0 && self::isConcurrencyError($e)) {
            throw $e;
        }
    }

    /**
     * exception นี้ (หรือสาเหตุที่ห่อไว้ข้างใน) เกิดจากการชนล็อกหรือไม่
     */
    public static function isConcurrencyError(\Throwable $e): bool
    {
        $detector = new class
        {
            use DetectsConcurrencyErrors;

            public function check(\Throwable $e): bool
            {
                return $this->causedByConcurrencyError($e);
            }
        };

        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($detector->check($current)) {
                return true;
            }
        }

        return false;
    }
}
