<?php

namespace App\Mail;

use App\Models\User;
use App\Support\ContactInfo;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * แจ้งเจ้าของบัญชีว่ามีการเปลี่ยน PIN กระเป๋าเงิน หรือบัญชี LINE ที่ใช้เข้าสู่ระบบ
 */
class AccountSecurityNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $title,
        public string $notice,
        public string $changedAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title.' - '.config('mail.brand.name', 'Thaiprompt'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.account.security-notice',
            with: [
                'userName' => $this->user->name,
                'supportEmail' => ContactInfo::supportEmail(),
                'profileUrl' => route('user.profile'),
            ],
        );
    }
}
