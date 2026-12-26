<?php

namespace App\Observers;

use App\Jobs\NotifyTpixKycChanged;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * users.kyc_status เปลี่ยน → แจ้งแอปพันธมิตร (ตอนนี้: TPIX TRADE).
 *
 * เกาะที่ users ไม่ใช่ kyc_verifications — ทุกทางที่ตัดสินผล (แอดมินเว็บ, คิว eKYC ในแอปแอดมิน,
 * AI อนุมัติเอง, LINE) จบที่คอลัมน์นี้เสมอ และเป็นค่าเดียวกับที่ /api/oauth/kyc ตอบ
 * (KycVerificationObserver ข้ามแถว eKYC จึงใช้แทนไม่ได้)
 *
 * dispatch หลัง commit — adminDecide / submitFace ทำใน transaction ถ้าแจ้งก่อน commit
 * TPIX จะถามกลับมาแล้วเจอผลเก่า
 */
class UserKycStatusObserver
{
    public function updated(User $user): void
    {
        if (! $user->wasChanged('kyc_status') || ! NotifyTpixKycChanged::enabled()) {
            return;
        }

        try {
            NotifyTpixKycChanged::dispatch((int) $user->id)->afterCommit();
        } catch (Throwable $e) {
            // แจ้งพันธมิตรไม่ได้ต้องไม่ทำให้การอนุมัติ KYC ล้ม — TPIX ถามเองเป็นระยะอยู่แล้ว
            Log::warning('TPIX KYC webhook dispatch failed', ['user_id' => $user->id, 'error' => class_basename($e)]);
        }
    }
}
