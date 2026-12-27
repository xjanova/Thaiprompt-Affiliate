<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ฟอร์มสินค้าบนเว็บ: ตรวจรูปหลักก่อนส่งจริง (รูปที่เลือกไว้ไม่หาย) แล้วให้ร้านเลือกเปลี่ยนรูปหรือยืนยัน
 */
trait ChecksProductPhoto
{
    /** ร้านกดยืนยันใช้รูปที่ AI ไม่ให้ผ่าน (รอแอดมินอนุมัติ) */
    protected function photoConfirmed(Request $request): bool
    {
        return $request->boolean('confirm_photo_review');
    }

    /** คำขอตรวจอย่างเดียว ไม่บันทึก */
    protected function photoCheckOnly(Request $request): bool
    {
        return $request->boolean('photo_check_only');
    }

    /** @param  array<string, mixed>|null  $denied */
    protected function photoCheckReply(?array $denied): JsonResponse
    {
        return $denied === null
            ? response()->json(['success' => true])
            : response()->json([
                'success' => false,
                'code' => $denied['code'],
                'message' => $denied['message'],
                'can_confirm' => (bool) ($denied['can_confirm'] ?? false),
                'photo_issue' => $denied['photo_issue'] ?? null,
            ], $denied['status']);
    }
}
