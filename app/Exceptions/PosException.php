<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * เหตุผลที่ทำรายการขายหน้าร้าน (POS) ต่อไม่ได้ — ไม่ใช่บั๊ก
 *
 * ทุกตัวมี errorCode ให้หน้าจอแยกกรณี ข้อความไทยที่แสดงให้แคชเชียร์อ่านได้ทันที และ HTTP status
 */
class PosException extends RuntimeException
{
    /** ราคาในระบบไม่ตรงกับยอดที่หน้าจอแสดง — ยังไม่บันทึกบิล */
    public const PRICE_CHANGED = 'PRICE_CHANGED';

    public const PAYMENT_SHORT = 'PAYMENT_SHORT';

    /** จ่ายด้วย QR/บัตร/โอน แต่แคชเชียร์ยังไม่ยืนยันว่าได้รับเงินแล้ว */
    public const PAYMENT_NOT_CONFIRMED = 'PAYMENT_NOT_CONFIRMED';

    public const DISCOUNT_NOT_ALLOWED = 'DISCOUNT_NOT_ALLOWED';

    public const DISCOUNT_TOO_HIGH = 'DISCOUNT_TOO_HIGH';

    public const INSUFFICIENT_STOCK = 'INSUFFICIENT_STOCK';

    /** สินค้ามีตัวเลือก (สี/ขนาด) ต้องขายที่ตัวเลือก ไม่ใช่สินค้าหลัก */
    public const OPTION_REQUIRED = 'OPTION_REQUIRED';

    public const NOT_YOUR_STORE = 'NOT_YOUR_STORE';

    /** ร้านถูกระงับหรือปิดใช้งาน */
    public const STORE_SUSPENDED = 'STORE_SUSPENDED';

    public const SESSION_CLOSED = 'SESSION_CLOSED';

    /** กะนี้เปิดโดยบัญชีอื่นของร้าน */
    public const SESSION_NOT_YOURS = 'SESSION_NOT_YOURS';

    public const STAFF_NOT_ALLOWED = 'STAFF_NOT_ALLOWED';

    /** ไม่มีพนักงานลงเวลา — เจ้าของร้านต้องใส่ PIN กระเป๋าเงินที่ถูกต้อง */
    public const OWNER_PIN_REQUIRED = 'OWNER_PIN_REQUIRED';

    public const NOT_REFUNDABLE = 'NOT_REFUNDABLE';

    /** คืนเงินสดต้องมีกะที่เปิดอยู่ (เงินออกจากลิ้นชักของกะนั้น) */
    public const NO_OPEN_SESSION = 'NO_OPEN_SESSION';

    public const CASH_NOT_ENOUGH = 'CASH_NOT_ENOUGH';

    /**
     * @param  array<string, mixed>  $extra  ข้อมูลเพิ่มที่หน้าจอใช้ เช่น ยอดใหม่
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public function toResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ] + $this->extra, $this->status);
    }
}
