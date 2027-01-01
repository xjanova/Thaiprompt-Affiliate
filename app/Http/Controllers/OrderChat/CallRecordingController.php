<?php

namespace App\Http\Controllers\OrderChat;

use App\Http\Controllers\Controller;
use App\Services\OrderChat\CallRecordingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * 🎙️ รับเสียงสายจากหน้าโทร (เว็บและเครื่องโทรในแอป)
 *
 * หน้าเครื่องโทรของแอปไม่มีการล็อกอิน สิทธิ์จึงอยู่ในลิงก์ลงชื่ออายุสั้นที่ผูกกับผู้ใช้
 */
class CallRecordingController extends Controller
{
    use RespondsToOrderChat;

    /**
     * POST /api/v1/order-chat/recordings?u&n&t (ลงชื่อ) — body = เสียงดิบ 1 ชิ้น
     */
    public function store(Request $request, CallRecordingService $recordings): JsonResponse|Response
    {
        return $this->guard(function () use ($request, $recordings) {
            $recording = $recordings->append(
                (int) $request->query('u'),
                (string) $request->query('n'),
                (int) $request->query('t'),
                max(0, (int) $request->header('X-Rec-Seq', '0')),
                (string) $request->getContent(),
                $request->header('X-Rec-Last') === '1'
            );

            return $this->ok(['next' => $recording->next_seq]);
        });
    }
}
