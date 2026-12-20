<?php

namespace App\Http\Controllers\OrderChat;

use App\Http\Controllers\Controller;
use App\Models\OrderCall;
use App\Services\Moderation\ModerationException;
use App\Services\Moderation\PartyCatalog;
use App\Services\OrderChat\OrderCallService;
use App\Services\OrderChat\OrderChatException;
use App\Services\OrderChat\OrderChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ — ใช้ร่วมกันทั้งแอป (/api/v1/order-chat/* · Sanctum)
 * และหน้าเว็บ (/order-chat/* · session + CSRF)
 *
 * {type} = shop | fresh-market · {order} = id ของออเดอร์
 * ผู้ใช้ที่ไม่ใช่ผู้ร่วมห้อง = 404 ORDER_CHAT_NOT_FOUND (ไม่บอกว่ามีออเดอร์นี้อยู่)
 * รูปแบบคำตอบ: { success, message, data } · ผิดพลาด { success:false, code, message, data }
 */
class OrderChatController extends Controller
{
    public function __construct(
        private readonly OrderChatService $chat,
        private readonly OrderCallService $calls,
    ) {}

    // =====================================================
    // ห้องแชท
    // =====================================================

    /**
     * GET {type}/{order} — ข้อมูลห้อง + ข้อความล่าสุด + สายที่ค้างอยู่
     */
    public function show(Request $request, string $type, int $order): JsonResponse
    {
        return $this->guard(function () use ($request, $type, $order) {
            $user = $request->user();
            $context = $this->chat->open($user, $type, $order);
            $active = $this->calls->activeInConversation($context, $user);
            $data = $this->chat->present($context, $user);
            $data['active_call'] = $active ? $this->calls->present($active, $context, $user) : null;

            return $this->ok($data, 'โหลดห้องแชทสำเร็จ');
        });
    }

    /**
     * GET {type}/{order}/badge — ป้ายบนหน้าออเดอร์ (ไม่สร้างห้อง · ไม่ใช่ผู้ร่วมห้อง = available false)
     */
    public function badge(Request $request, string $type, int $order): JsonResponse
    {
        $user = $request->user();
        $data = $this->chat->badge($user, $type, $order);

        // สายที่กำลังเรียกเข้าหาฉัน (ออเดอร์ไหนก็ได้) — หน้าออเดอร์โชว์จอรับสายได้แม้ยังไม่เปิดแชท
        $data['incoming_call'] = null;
        if ($data['available']) {
            try {
                $incoming = $this->calls->incomingFor($user);
                if ($incoming) {
                    [$call, $context] = $this->calls->load($user, (int) $incoming->id, false);
                    $data['incoming_call'] = $call->isActive() ? $this->calls->present($call, $context, $user) : null;
                }
            } catch (OrderChatException) {
                $data['incoming_call'] = null;
            }
        }

        return $this->ok($data);
    }

    /**
     * GET {type}/{order}/messages?before_id= — ข้อความเก่ากว่า
     */
    public function older(Request $request, string $type, int $order): JsonResponse
    {
        return $this->guard(function () use ($request, $type, $order) {
            $context = $this->chat->open($request->user(), $type, $order);

            return $this->ok($this->chat->older($context, $request->user(), (int) $request->query('before_id', 0)));
        });
    }

    /**
     * GET {type}/{order}/poll?after_id= — ของใหม่ (ETag: ไม่มีอะไรเปลี่ยน = 304)
     */
    public function poll(Request $request, string $type, int $order): JsonResponse|Response
    {
        return $this->guard(function () use ($request, $type, $order) {
            $user = $request->user();
            $context = $this->chat->open($user, $type, $order);
            $afterId = (int) $request->query('after_id', 0);

            $active = $this->calls->activeInConversation($context, $user);
            $etag = '"'.$this->chat->version($context, $afterId, $active).'"';

            // ยังต้องจดว่ากำลังดูหน้าแชท (ไม่ส่ง push ซ้ำ) แม้ตอบ 304
            \App\Services\OrderChat\OrderChatNotifier::markViewing((int) $context->conversation->id, (int) $user->id);

            if ($request->headers->get('If-None-Match') === $etag) {
                return response('', 304)->header('ETag', $etag);
            }

            $data = $this->chat->poll($context, $user, $afterId);
            $data['active_call'] = $active ? $this->calls->present($active, $context, $user, (int) $request->query('candidate_after', 0)) : null;

            return $this->ok($data)->header('ETag', $etag)->header('Cache-Control', 'no-cache, private');
        });
    }

    /**
     * POST {type}/{order}/messages — ส่งข้อความ (multipart ถ้ามีไฟล์)
     * type = text | quick | image | voice | location · body · client_uuid · latitude/longitude · duration_ms · file
     */
    public function send(Request $request, string $type, int $order): JsonResponse
    {
        return $this->guard(function () use ($request, $type, $order) {
            $user = $request->user();
            $context = $this->chat->open($user, $type, $order);

            $file = $request->file('file');
            $message = $this->chat->send($context, $user, [
                'type' => (string) $request->input('type', 'text'),
                'body' => $request->input('body'),
                'client_uuid' => $request->input('client_uuid'),
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'duration_ms' => $request->input('duration_ms'),
            ], is_array($file) ? null : $file);

            return $this->ok(
                $this->chat->presentMessage($context, $message, (int) $user->id, 0),
                'ส่งข้อความแล้ว',
                $message->wasRecentlyCreated ? 201 : 200
            );
        });
    }

    /**
     * POST {type}/{order}/read {last_message_id}
     */
    public function read(Request $request, string $type, int $order): JsonResponse
    {
        return $this->guard(function () use ($request, $type, $order) {
            $context = $this->chat->open($request->user(), $type, $order);
            $pointer = $this->chat->markRead($context, $request->user(), (int) $request->input('last_message_id', 0));

            return $this->ok([
                'last_read_message_id' => $pointer,
                'unread' => $this->chat->unreadCount($context->conversation, (int) $request->user()->id),
            ]);
        });
    }

    /**
     * POST {type}/{order}/messages/{message}/report {category, detail?, also_block?}
     * → ระบบรายงานกลาง (แอดมินตัดสินในหน้ารายงาน · ข้อความถูกแนบเป็นหลักฐาน)
     */
    public function report(Request $request, string $type, int $order, int $message): JsonResponse
    {
        return $this->guard(function () use ($request, $type, $order, $message) {
            $context = $this->chat->open($request->user(), $type, $order);
            $report = $this->chat->report(
                $context,
                $request->user(),
                $message,
                (string) $request->input('category', ''),
                $request->filled('detail') ? (string) $request->input('detail') : null,
                $request->boolean('also_block'),
            );

            return $this->ok(['report_id' => (int) $report->id, 'status' => $report->status], 'ส่งรายงานแล้ว ทีมงานจะตรวจสอบโดยเร็ว', 201);
        });
    }

    /**
     * GET {type}/{order}/report-categories?role= — หมวดรายงานของบทบาทผู้ส่งข้อความ
     */
    public function reportCategories(Request $request): JsonResponse
    {
        $role = (string) $request->query('role', '');

        return $this->ok(['categories' => PartyCatalog::isRole($role) ? PartyCatalog::categoriesFor($role) : []]);
    }

    // =====================================================
    // โทร
    // =====================================================

    /**
     * GET {type}/{order}/ice-servers
     */
    public function iceServers(Request $request, string $type, int $order): JsonResponse
    {
        return $this->guard(function () use ($request, $type, $order) {
            $this->chat->open($request->user(), $type, $order);

            return $this->ok($this->calls->iceServersFor($request->user()));
        });
    }

    /**
     * POST {type}/{order}/calls {callee_user_id, offer_sdp}
     */
    public function startCall(Request $request, string $type, int $order): JsonResponse
    {
        return $this->guard(function () use ($request, $type, $order) {
            $user = $request->user();
            $context = $this->chat->open($user, $type, $order);
            $call = $this->calls->start($context, $user, (int) $request->input('callee_user_id', 0), (string) $request->input('offer_sdp', ''));

            return $this->ok($this->calls->present($call, $context, $user), 'กำลังเรียกสาย', 201);
        });
    }

    /**
     * GET calls/incoming — สายที่กำลังเรียกเข้าหาฉัน (null = ไม่มี)
     */
    public function incoming(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            $user = $request->user();
            $call = $this->calls->incomingFor($user);
            if (! $call) {
                return $this->ok(null);
            }
            [$call, $context] = $this->calls->load($user, (int) $call->id, false);

            return $this->ok($call->isActive() ? $this->calls->present($call, $context, $user) : null);
        });
    }

    /**
     * GET calls/{call}?candidate_after= — สถานะสาย + SDP/candidate ของอีกฝั่ง (= heartbeat)
     */
    public function showCall(Request $request, int $call): JsonResponse
    {
        return $this->guard(function () use ($request, $call) {
            $user = $request->user();
            [$model, $context] = $this->calls->load($user, $call);

            return $this->ok($this->calls->present($model, $context, $user, (int) $request->query('candidate_after', 0)));
        });
    }

    /**
     * POST calls/{call}/accept {answer_sdp}
     */
    public function accept(Request $request, int $call): JsonResponse
    {
        return $this->guard(function () use ($request, $call) {
            $user = $request->user();
            $model = $this->calls->accept($user, $call, (string) $request->input('answer_sdp', ''));
            if ($model->status !== OrderCall::STATUS_ACCEPTED) {
                throw OrderChatException::make(OrderChatException::CALL_INVALID_STATE, 'สายนี้จบไปแล้ว', 409, ['status' => $model->status]);
            }
            [$model, $context] = $this->calls->load($user, $call);

            return $this->ok($this->calls->present($model, $context, $user), 'รับสายแล้ว');
        });
    }

    /**
     * POST calls/{call}/decline
     */
    public function decline(Request $request, int $call): JsonResponse
    {
        return $this->guard(fn () => $this->callResult($request, $this->calls->decline($request->user(), $call), 'ปฏิเสธสายแล้ว'));
    }

    /**
     * POST calls/{call}/hangup {reason?: hangup|failed}
     */
    public function hangup(Request $request, int $call): JsonResponse
    {
        return $this->guard(fn () => $this->callResult(
            $request,
            $this->calls->hangup($request->user(), $call, $request->input('reason') === 'failed'),
            'วางสายแล้ว'
        ));
    }

    /**
     * POST calls/{call}/candidates {candidates: RTCIceCandidateInit[]}
     */
    public function candidates(Request $request, int $call): JsonResponse
    {
        return $this->guard(function () use ($request, $call) {
            $list = $request->input('candidates', []);
            $added = $this->calls->addCandidates($request->user(), $call, is_array($list) ? $list : []);

            return $this->ok(['added' => $added]);
        });
    }

    // =====================================================
    // ภายใน
    // =====================================================

    private function callResult(Request $request, OrderCall $call, string $message): JsonResponse
    {
        [$model, $context] = $this->calls->load($request->user(), (int) $call->id, false);

        return $this->ok($this->calls->present($model, $context, $request->user()), $message);
    }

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
