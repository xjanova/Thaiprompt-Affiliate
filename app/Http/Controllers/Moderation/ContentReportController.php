<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Services\Moderation\ContentReportService;
use App\Services\Moderation\ModerationException;
use App\Support\SafeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * รายงานเนื้อหาที่ผู้ใช้สร้างจากแอป (Sanctum) — /api/v1/moderation/content-reports
 *
 * เหตุผลที่เลือกได้มาจากที่นี่ที่เดียว แอปดึงไปแสดงทุกครั้งที่เปิดแผ่นรายงาน
 */
class ContentReportController extends Controller
{
    public function __construct(private readonly ContentReportService $reports) {}

    public function reasons(): JsonResponse
    {
        return $this->ok([
            'reasons' => collect(ContentReportService::REASONS)
                ->map(fn (string $label, string $code) => ['code' => $code, 'label' => $label])
                ->values(),
        ], 'ดึงหัวข้อรายงานสำเร็จ');
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'content_type' => ['required', Rule::in(array_keys(ContentReportService::TYPES))],
            'content_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(array_keys(ContentReportService::REASONS))],
            'detail' => ['nullable', 'string', 'max:'.ContentReportService::MAX_DETAIL_LENGTH],
            'also_block' => ['nullable', 'boolean'],
        ], [
            'content_type.*' => 'ไม่พบเนื้อหาที่ต้องการรายงาน',
            'content_id.*' => 'ไม่พบเนื้อหาที่ต้องการรายงาน',
            'reason.*' => 'กรุณาเลือกเหตุผลที่รายงาน',
            'detail.max' => 'รายละเอียดยาวเกินไป (ไม่เกิน '.ContentReportService::MAX_DETAIL_LENGTH.' ตัวอักษร)',
        ]);
        if ($validator->fails()) {
            return $this->error('VALIDATION_ERROR', $validator->errors()->first(), 422);
        }

        try {
            $result = $this->reports->report(
                $request->user(),
                (string) $request->input('content_type'),
                (int) $request->input('content_id'),
                (string) $request->input('reason'),
                $request->input('detail'),
                $request->boolean('also_block'),
            );
        } catch (ModerationException $e) {
            return $e->toJsonResponse();
        } catch (Throwable $e) {
            Log::error('Content report failed', ['user_id' => $request->user()->id, 'error' => SafeLog::withoutUserData($e)]);

            return $this->error('REPORT_FAILED', 'ส่งรายงานไม่สำเร็จ ลองใหม่อีกครั้งนะ', 500);
        }

        return $this->ok($result, 'ขอบคุณที่แจ้ง ทีมงานจะตรวจสอบเนื้อหานี้', 201);
    }

    private function ok(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'code' => $code, 'message' => $message, 'data' => null], $status);
    }
}
