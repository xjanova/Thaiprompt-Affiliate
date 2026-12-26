<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * น้อง Eve ลงสินค้าให้ไม่ได้ — ข้อความเป็นภาษาไทย ส่งให้ร้านเห็นได้เลย (ห้ามใส่รายละเอียดภายใน)
 */
class EveProductException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $data  ข้อมูลเสริมให้หน้าเว็บ เช่น ยอดที่ขาด ลิงก์เติมเงิน
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $data = [],
    ) {
        parent::__construct($message);
    }
}
