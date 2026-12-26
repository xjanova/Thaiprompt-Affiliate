<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * อีเมลลิงก์ตั้งรหัสผ่านใหม่ (ภาษาไทย) — ข้อ 13 เจ้าของตัดสิน 2026-12-19 "เพิ่มลืมรหัสผ่าน"
 *
 * ลิงก์ไปหน้า password.reset (มี token + อีเมล) · หมดอายุตาม config auth.passwords.users.expire (นาที)
 */
class ResetPasswordThai extends ResetPassword
{
    /**
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $url = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        $brand = config('mail.brand.name', 'Thaiprompt');

        return (new MailMessage)
            ->subject('ตั้งรหัสผ่านใหม่ - '.$brand)
            ->greeting('สวัสดีค่ะ')
            ->line('เราได้รับคำขอตั้งรหัสผ่านใหม่สำหรับบัญชีของคุณ')
            ->action('ตั้งรหัสผ่านใหม่', $url)
            ->line('ลิงก์นี้ใช้ได้ภายใน '.$minutes.' นาที')
            ->line('ถ้าคุณไม่ได้ขอตั้งรหัสผ่านใหม่ ไม่ต้องทำอะไร รหัสผ่านเดิมยังใช้ได้ตามปกติ')
            ->salutation('ทีมงาน '.$brand);
    }
}
