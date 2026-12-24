<?php

namespace App\Services\Kyc;

/**
 * รูป KYC มีพิกเซลเกินที่ระบบเปิดได้อย่างปลอดภัย — ข้อความเป็นภาษาไทย แสดงให้สมาชิกเห็นได้ตรงๆ
 */
class KycImageTooLargeException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('รูปมีความละเอียดสูงเกินไป ระบบเปิดไม่ได้ กรุณาตั้งกล้องให้ถ่ายไม่เกิน 12 ล้านพิกเซล หรือย่อรูปก่อน แล้วส่งใหม่อีกครั้ง');
    }
}
