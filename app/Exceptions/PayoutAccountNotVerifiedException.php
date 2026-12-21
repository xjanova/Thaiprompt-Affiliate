<?php

namespace App\Exceptions;

use Exception;

/**
 * 🏦 ถอนเงินไม่ได้เพราะบัญชีรับเงินยังไม่ผ่านการยืนยันจากแอดมิน
 *
 * สืบทอด Exception ธรรมดา — ผู้เรียกเดิมที่ catch Exception แล้วโชว์ getMessage() ทำงานเหมือนเดิม
 * API ของแอปใช้ instanceof แยกเป็นรหัส BANK_NOT_VERIFIED + ส่งสถานะบัญชีกลับไปให้แอปพาไปหน้าส่งรูป
 */
class PayoutAccountNotVerifiedException extends Exception
{
    /**
     * @param  string  $state  verified | pending | rejected | needs_proof | missing
     */
    public function __construct(
        string $message,
        public readonly string $state = 'pending',
        public readonly ?int $paymentMethodId = null,
        public readonly ?string $rejectionReason = null
    ) {
        parent::__construct($message);
    }
}
