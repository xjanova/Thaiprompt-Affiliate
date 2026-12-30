<?php

namespace App\Services\OrderChat;

use RuntimeException;

/**
 * ข้อผิดพลาดของแชท/โทรออเดอร์ — มีรหัส (UPPER_SNAKE) + ข้อความไทยพร้อมแสดง + HTTP status
 */
class OrderChatException extends RuntimeException
{
    public const NOT_FOUND = 'ORDER_CHAT_NOT_FOUND';

    public const NOT_PARTICIPANT = 'NOT_A_PARTICIPANT';

    public const DISABLED = 'ORDER_CHAT_DISABLED';

    public const NOT_AVAILABLE = 'ORDER_CHAT_NOT_AVAILABLE';

    public const READ_ONLY = 'ORDER_CHAT_READ_ONLY';

    public const RATE_LIMITED = 'RATE_LIMITED';

    public const INVALID_MESSAGE = 'INVALID_MESSAGE';

    public const INVALID_MEDIA = 'INVALID_MEDIA';

    public const MEDIA_FAILED = 'MEDIA_UPLOAD_FAILED';

    public const CALLS_DISABLED = 'CALLS_DISABLED';

    public const CALL_BUSY = 'CALL_BUSY';

    public const CALL_BLOCKED = 'CALL_BLOCKED';

    /** ออเดอร์จบแล้ว (ส่งถึง/ยกเลิก) — โทรได้เฉพาะตอนออเดอร์เปิดอยู่ */
    public const CALL_ORDER_CLOSED = 'CALL_ORDER_CLOSED';

    /** รับสายจากอีกเครื่องไปแล้ว (เครื่องแรกที่กดรับได้สาย) */
    public const CALL_TAKEN = 'CALL_TAKEN';

    /** สายสอบถามร้าน: ร้านปิดอยู่ */
    public const SHOP_CLOSED = 'SHOP_CLOSED';

    /** สายสอบถามร้าน: ร้านไม่มีแอปหรือหน้าเว็บที่รับสายได้ตอนนี้ */
    public const SHOP_UNREACHABLE = 'SHOP_UNREACHABLE';

    /** สายสอบถามร้าน: ร้านนี้ไม่มีบริการโทรสอบถาม (ร้านของตัวเอง / ร้านลิงก์ / ไม่เปิดเผย) */
    public const SHOP_CALL_NOT_AVAILABLE = 'SHOP_CALL_NOT_AVAILABLE';

    public const CALL_NOT_FOUND = 'CALL_NOT_FOUND';

    public const CALL_INVALID_STATE = 'CALL_INVALID_STATE';

    public const INVALID_CALLEE = 'INVALID_CALLEE';

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $data = [],
    ) {
        parent::__construct($message);
    }

    public static function make(string $code, string $message, int $status = 422, array $data = []): self
    {
        return new self($code, $message, $status, $data);
    }
}
