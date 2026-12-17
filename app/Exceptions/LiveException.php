<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * ข้อผิดพลาดทางธุรกิจของระบบไลฟ์สด — ไม่ใช่บั๊ก
 *
 * รูปแบบเดียวกับ ShopException: errorCode ให้แอปแยกกรณี + ข้อความไทยที่แสดงผู้ใช้ได้ทันที + HTTP status
 */
class LiveException extends RuntimeException
{
    public const LIVE_DISABLED = 'LIVE_DISABLED';

    public const LIVE_NOT_ALLOWED = 'LIVE_NOT_ALLOWED';

    public const LIVE_NOT_CONFIGURED = 'LIVE_NOT_CONFIGURED';

    public const LIVE_NOT_FOUND = 'LIVE_NOT_FOUND';

    public const LIVE_INVALID_STATE = 'LIVE_INVALID_STATE';

    public const LIVE_ALREADY_RUNNING = 'LIVE_ALREADY_RUNNING';

    public const LIVE_PROVIDER_ERROR = 'LIVE_PROVIDER_ERROR';

    public const PRODUCT_NOT_ALLOWED = 'PRODUCT_NOT_ALLOWED';

    public const COMMENT_BLOCKED = 'COMMENT_BLOCKED';

    public const COMMENT_TOO_FAST = 'COMMENT_TOO_FAST';

    public const RESTREAM_DISABLED = 'RESTREAM_DISABLED';

    public const RESTREAM_NOT_SUPPORTED = 'RESTREAM_NOT_SUPPORTED';

    public const RESTREAM_LIMIT = 'RESTREAM_LIMIT';

    public const RESTREAM_PASS_REQUIRED = 'RESTREAM_PASS_REQUIRED';

    public const INSUFFICIENT_BALANCE = 'INSUFFICIENT_BALANCE';

    public const VALIDATION_ERROR = 'VALIDATION_ERROR';

    /**
     * @param  array<string, mixed>  $context  ข้อมูลประกอบที่ส่งกลับใน data ได้ (ห้ามใส่ข้อมูลลับ)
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
