<?php

namespace App\Services\Security;

use App\Mail\AccountSecurityNoticeMail;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\AccountEmail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 🔔 แจ้งเจ้าของบัญชีเมื่อมีการเปลี่ยนเรื่องความปลอดภัย (PIN, LINE ที่ใช้เข้าสู่ระบบ)
 *
 * ส่งเข้ากระดิ่งกับแอปมือถือ และอีเมลของบัญชีถ้ามีอีเมลจริง · ไม่ส่ง LINE push (โควต้า 300 ครั้งต่อเดือน — .claude/LINE_MESSAGING_RULES.md)
 *
 * ส่งไม่สำเร็จไม่ทำให้รายการหลักล้ม
 */
class AccountSecurityNotice
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function send(User $user, string $title, string $message): void
    {
        $time = now()->timezone('Asia/Bangkok')->format('d/m/Y H:i').' น.';

        try {
            $this->notifications->create($user, 'security', '🔐 '.$title,
                $message.' เมื่อ '.$time.' ถ้าไม่ใช่คุณ กรุณาติดต่อทีมงานทันที', ['type' => 'security'], priority: 'high', isImportant: true);
        } catch (\Throwable $e) {
            Log::warning('Security notice (app) failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        if (! AccountEmail::isDeliverable($user->email)) {
            return;
        }

        try {
            Mail::to($user->email)->send(new AccountSecurityNoticeMail($user, $title, $message, $time));
        } catch (\Throwable $e) {
            Log::warning('Security notice (email) failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
