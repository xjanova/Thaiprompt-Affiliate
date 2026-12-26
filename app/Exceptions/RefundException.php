<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * ข้อผิดพลาดทางธุรกิจของระบบคืนเงิน (ข้อความภาษาไทยแสดงผู้ใช้ได้ทันที)
 *
 * โยนเมื่อคำขอไม่ผ่านกติกา (เกินยอดที่จ่าย / ไม่มีสิทธิ์ / ยังไม่ได้รับชำระ ฯลฯ) ก่อนเงินขยับ
 * — ทุกจุดที่โยนอยู่ใน transaction → โยนแล้วไม่มีเงินขยับเลย
 *
 * @example
 * throw RefundException::make('OVER_CAP', 'ยอดคืนเกินยอดที่ผู้ซื้อจ่าย', 422);
 */
class RefundException extends RuntimeException
{
    public function __construct(
        string $message,
        protected string $errorCode = 'REFUND_ERROR',
        protected int $httpStatus = 422
    ) {
        parent::__construct($message);
    }

    public static function make(string $errorCode, string $message, int $httpStatus = 422): self
    {
        return new self($message, $errorCode, $httpStatus);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
