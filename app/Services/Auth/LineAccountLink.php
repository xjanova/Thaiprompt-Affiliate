<?php

namespace App\Services\Auth;

use App\Models\LineLoginLog;
use App\Models\User;
use App\Services\LineTokenService;
use App\Services\Security\AccountSecurityNotice;
use App\Support\AccountEmail;

/**
 * ยกเลิกบัญชี LINE ที่ใช้เข้าสู่ระบบ และแจ้งเจ้าของเมื่อ LINE ของบัญชีเปลี่ยน
 *
 * ⚠️ ผู้เรียกต้องยืนยันตัวเจ้าของก่อน (OwnerConfirmationService) — ไม่มีการตรวจซ้ำที่นี่
 */
class LineAccountLink
{
    public function __construct(
        private readonly LineTokenService $tokens,
        private readonly AccountSecurityNotice $notice,
    ) {}

    /**
     * เหตุผลที่ยกเลิกไม่ได้ (null = ยกเลิกได้)
     */
    public function unlinkBlocked(User $user): ?string
    {
        if (! $user->line_user_id) {
            return 'บัญชี LINE ไม่ได้เชื่อมต่ออยู่';
        }

        // 🔒 แก้ 2026-12-18: บัญชีที่สมัครด้วย LINE ได้อีเมลที่ระบบตั้งให้ (…@line.user / line_…@line.local) กับรหัสผ่านสุ่ม
        //    ที่เจ้าของไม่เคยรู้ — ยกเลิกเชื่อมต่อ LINE แล้วไม่เหลือทางเข้าสู่ระบบเลย (รีเซ็ตรหัสผ่านทางอีเมลก็ไม่ได้)
        //    ยอมให้ยกเลิกเมื่อมีอีเมลจริง หรือยังเข้าด้วย Google / Facebook ที่ผูกไว้ได้
        if (! AccountEmail::isDeliverable($user->email) && ! $user->google_id && ! $user->facebook_user_id) {
            return 'บัญชีนี้เข้าสู่ระบบด้วย LINE เท่านั้น กรุณาเปลี่ยนเป็นอีเมลจริงของคุณในหน้าโปรไฟล์ก่อน แล้วค่อยยกเลิกการเชื่อมต่อ LINE';
        }

        return null;
    }

    public function unlink(User $user): void
    {
        LineLoginLog::logAction($user->line_user_id, 'unlink', $user->id);

        $this->tokens->revokeAccessToken($user);

        $user->update([
            'line_user_id' => null,
            'line_display_name' => null,
            'line_picture_url' => null,
            'line_linked_at' => null,
            'line_verified' => false,
        ]);

        $this->notice->send($user, 'ยกเลิกการเชื่อมต่อ LINE แล้ว', 'บัญชีของคุณเลิกใช้ LINE เข้าสู่ระบบ');
    }

    /**
     * @param  bool  $replaced  true = มี LINE เดิมอยู่แล้วและถูกแทนที่
     */
    public function notifyLinked(User $user, bool $replaced): void
    {
        $name = $user->line_display_name ?: 'ไม่ทราบชื่อ';

        $replaced
            ? $this->notice->send($user, 'เปลี่ยนบัญชี LINE ที่ใช้เข้าสู่ระบบแล้ว', "บัญชีของคุณเปลี่ยนไปใช้ LINE ชื่อ {$name} เข้าสู่ระบบ")
            : $this->notice->send($user, 'เชื่อมต่อ LINE กับบัญชีแล้ว', "LINE ชื่อ {$name} ใช้เข้าสู่ระบบบัญชีของคุณได้");
    }
}
