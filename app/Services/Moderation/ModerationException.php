<?php

namespace App\Services\Moderation;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * ข้อผิดพลาดทางธุรกิจของระบบบล็อก/รายงาน/แบน — ไม่ใช่บั๊ก
 *
 * errorCode (UPPER_SNAKE ให้แอปแยกกรณี) + ข้อความไทยที่แสดงผู้ใช้ได้ทันที + HTTP status
 */
class ModerationException extends RuntimeException
{
    public const INVALID_ROLE = 'INVALID_ROLE';

    public const INVALID_CATEGORY = 'INVALID_CATEGORY';

    public const INVALID_SOURCE = 'INVALID_SOURCE';

    public const NOT_A_PARTY = 'NOT_A_PARTY';

    public const SELF_ACTION = 'SELF_ACTION';

    public const ALREADY_REPORTED = 'ALREADY_REPORTED';

    public const REPORT_WINDOW_CLOSED = 'REPORT_WINDOW_CLOSED';

    public const RATE_LIMITED = 'RATE_LIMITED';

    public const TARGET_NOT_FOUND = 'TARGET_NOT_FOUND';

    public const BLOCK_LIMIT = 'BLOCK_LIMIT';

    public const INVALID_STATUS = 'INVALID_STATUS';

    public const ALREADY_BANNED = 'ALREADY_BANNED';

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
    ) {
        parent::__construct($message);
    }

    public static function make(string $code, string $message, int $status = 422): self
    {
        return new self($code, $message, $status);
    }

    /**
     * JSON ตามรูปแบบ API กลาง {success:false, code, message}
     */
    public function toJsonResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'data' => null,
        ], $this->httpStatus);
    }
}
