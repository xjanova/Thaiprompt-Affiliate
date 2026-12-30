<?php

namespace App\Http\Controllers\OrderChat;

use App\Services\Moderation\ModerationException;
use App\Services\OrderChat\OrderChatException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * รูปแบบคำตอบ JSON ของแชท/โทร: { success, message, data } · ผิดพลาด { success:false, code, message, data }
 */
trait RespondsToOrderChat
{
    /**
     * @param  callable(): (JsonResponse|Response)  $fn
     */
    private function guard(callable $fn): JsonResponse|Response
    {
        try {
            return $fn();
        } catch (OrderChatException $e) {
            return response()->json([
                'success' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
                'data' => $e->data ?: null,
            ], $e->status);
        } catch (ModerationException $e) {
            return response()->json([
                'success' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $e->httpStatus);
        }
    }

    private function ok(mixed $data, string $message = '', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }
}
