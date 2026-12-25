<?php

namespace App\Http\Controllers\Api\Chatbot;

use App\Http\Controllers\Controller;
use App\Models\ChatbotPlatformIntegration;
use App\Services\Chatbot\BotLineResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

/**
 * 🤖 รับ webhook จากแพลตฟอร์มแชทที่สมาชิกต่อกับบอทของตัวเอง (ตอนนี้มีเฉพาะ LINE)
 *
 * คนละตัวกับ /api/webhook/line ซึ่งเป็น LINE OA หลักของเว็บ
 */
class ChatbotWebhookController extends Controller
{
    /**
     * ตรวจลายเซ็นแล้วตอบ 200 ให้ LINE ทันที ส่วนการคิดคำตอบทำหลังส่ง response
     * (ถ้าให้ LINE รอ AI จนหมดเวลา LINE จะถือว่าส่งไม่สำเร็จแล้วส่ง event เดิมมาซ้ำ)
     */
    public function handle(Request $request, BotLineResponder $responder, string $platform, string $integration_id): JsonResponse
    {
        abort_unless($platform === 'line', 404);

        $receivedAt = microtime(true);
        $body = $request->getContent();
        $line = ChatbotPlatformIntegration::byPlatform('line')->find($integration_id);

        // ไม่พบการเชื่อมต่อกับลายเซ็นผิด ตอบเหมือนกัน
        if (! $line?->isValidLineSignature($body, $request->header('X-Line-Signature'))) {
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        $events = json_decode($body, true)['events'] ?? null;

        // ปุ่ม Verify ใน LINE Developers ส่ง events ว่างมาและต้องได้ 200
        // บอทที่ตอบไม่ได้ก็ตอบ 200 เพื่อไม่ให้ LINE ส่ง event เดิมมาซ้ำ
        if (is_array($events) && $events !== [] && $responder->canAnswer($line)) {
            defer(function () use ($responder, $line, $events, $receivedAt) {
                foreach ($events as $event) {
                    if (is_array($event)) {
                        $responder->handle($line, $event, $receivedAt);
                    }
                }
            });
        }

        return response()->json(['success' => true]);
    }
}
