<?php

namespace App\Services\Media;

use Illuminate\Validation\ValidationException;

/**
 * รูปมีพิกเซลเกินที่ระบบเปิดได้อย่างปลอดภัย — ข้อความเป็นภาษาไทย แสดงให้ผู้ใช้เห็นได้ตรงๆ
 */
class ImageTooLargeException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('รูปมีความละเอียดสูงเกินไป ระบบเปิดไม่ได้ กรุณาตั้งกล้องให้ถ่ายไม่เกิน 12 ล้านพิกเซล หรือย่อรูปก่อน แล้วส่งใหม่อีกครั้ง');
    }

    /**
     * แปลงเป็น error ของฟอร์ม (422) — ผู้ใช้แก้เองได้ ไม่ใช่ระบบล้ม
     */
    public function toValidation(string $field = 'image'): ValidationException
    {
        return ValidationException::withMessages([$field => $this->getMessage()]);
    }
}
