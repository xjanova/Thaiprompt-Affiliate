<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * ข้อผิดพลาดทางธุรกิจของระบบทิป/สติ๊กเกอร์ของขวัญ — ไม่ใช่บั๊ก
 *
 * รูปแบบเดียวกับ LiveException: errorCode ให้แอปแยกกรณี + ข้อความไทยแสดงผู้ใช้ได้ทันที + HTTP status
 */
class GiftException extends RuntimeException
{
    public const GIFTS_DISABLED = 'GIFTS_DISABLED';

    public const NOT_ELIGIBLE = 'NOT_ELIGIBLE';

    public const INSUFFICIENT_BALANCE = 'INSUFFICIENT_BALANCE';

    public const LIMIT_EXCEEDED = 'LIMIT_EXCEEDED';

    public const VALIDATION_ERROR = 'VALIDATION_ERROR';

    public const TOO_FAST = 'TOO_FAST';

    public const WALLET_INACTIVE = 'WALLET_INACTIVE';

    /**
     * @param  array<string, mixed>  $context  ข้อมูลประกอบ (ห้ามใส่ข้อมูลลับ/ยอดเงินของคนอื่น)
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public static function make(string $code, string $message, int $status = 422, array $context = []): self
    {
        return new self($code, $message, $status, $context);
    }

    /**
     * JSON ตามรูปแบบ API กลาง {success:false, code, message, data?}
     */
    public function toJsonResponse(): JsonResponse
    {
        $payload = [
            'success' => false,
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ];

        if ($this->context !== []) {
            $payload['data'] = $this->context;
        }

        return response()->json($payload, $this->httpStatus);
    }

    /**
     * Laravel เรียกอัตโนมัติเมื่อไม่มีใคร catch — API ได้ JSON, เว็บได้ redirect back พร้อมข้อความ
     */
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return $this->toJsonResponse();
        }

        return back()->withInput()->with('error', $this->getMessage());
    }
}
