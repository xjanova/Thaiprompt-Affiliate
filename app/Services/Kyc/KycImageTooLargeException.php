<?php

namespace App\Services\Kyc;

use App\Services\Media\ImageTooLargeException;

/**
 * รูป KYC มีพิกเซลเกินที่ระบบเปิดได้อย่างปลอดภัย — ข้อความเป็นภาษาไทย แสดงให้สมาชิกเห็นได้ตรงๆ
 */
class KycImageTooLargeException extends ImageTooLargeException
{
    //
}
