<?php

namespace App\Exceptions;

use Exception;

/**
 * เปลี่ยนบทบาท/สิทธิ์ไม่ได้ตามกติกา — ข้อความไทยแสดงให้แอดมินเห็นได้ตรง ๆ
 */
class AccountAccessException extends Exception
{
    public const CHANGED = 'มีคนแก้บทบาทหรือสิทธิ์นี้ระหว่างที่คุณเปิดดู โหลดใหม่แล้วตรวจอีกครั้ง';
}
