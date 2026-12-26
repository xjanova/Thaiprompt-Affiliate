<?php

namespace App\Events\Gifts;

use App\Models\GiftSend;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * มีการส่งทิป/สติ๊กเกอร์สำเร็จแล้ว (ยิงหลังเงินเข้าแล้ว — หลัง DB commit)
 *
 * GiftService แจ้งผู้รับ (กล่องแจ้งเตือนในแอป + Expo push) และแจ้งห้องไลฟ์เองแล้ว
 * อีเวนต์นี้มีไว้ให้ระบบอื่นต่อยอด (เช่น อันดับผู้สนับสนุน สถิติ) โดยไม่ต้องแก้ GiftService
 * ⚠️ ผู้ฟังห้ามส่งข้อความ LINE (push มีโควตา) และห้ามโยน exception กลับ
 */
class GiftSent
{
    use Dispatchable;

    public function __construct(public readonly GiftSend $gift) {}
}
