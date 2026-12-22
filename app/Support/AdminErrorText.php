<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * แปลง exception เป็นข้อความที่แสดงบนหน้าหลังบ้านได้
 *
 * ข้อความไทยที่โค้ดของเราโยนเอง (เช่น "ยอดเงินไม่พอ") แสดงตามเดิม
 * ข้อความดิบจากฐานข้อมูล/HTTP/PHP อาจมี SQL, path หรือคีย์ปน จึงเก็บลง log แล้วแสดงข้อความกลางแทน
 */
class AdminErrorText
{
    /**
     * @param  string  $prefix  บอกว่ากำลังทำอะไรไม่สำเร็จ เช่น 'ไม่สามารถลบบัตรได้'
     */
    public static function from(Throwable $e, string $prefix = 'ทำรายการไม่สำเร็จ'): string
    {
        $message = trim($e->getMessage());

        if (! $e instanceof \PDOException && ! $e instanceof \Error && preg_match('/\p{Thai}/u', $message)) {
            return $prefix === 'ทำรายการไม่สำเร็จ' ? $message : $prefix.': '.$message;
        }

        // SafeLog ตัดคีย์/โทเคนที่อาจติดมากับ URL ออกก่อนลง log
        Log::error('admin: '.$prefix.' — '.SafeLog::exceptionMessage($e), ['at' => $e->getFile().':'.$e->getLine(), 'type' => $e::class]);

        return $prefix.' กรุณาลองใหม่ (รายละเอียดอยู่ใน log)';
    }
}
