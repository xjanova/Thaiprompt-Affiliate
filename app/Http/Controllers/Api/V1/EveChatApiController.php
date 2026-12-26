<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EveAssistantController;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Eve\EveActor;
use App\Services\Eve\EveAppMode;
use App\Services\Eve\EveConfig;
use App\Services\NotificationService;
use App\Services\TicketService;
use App\Support\SafeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * น้อง Eve สำหรับแอปมือถือ — เรียกสมองตัวเดียวกับเว็บ แล้วแต่งผลให้แอปใช้ (ดู EveAppMode)
 */
class EveChatApiController extends Controller
{
    /** เหตุผลที่เลือกได้ในแผ่นรายงานของแอป */
    public const REPORT_REASONS = [
        'wrong' => 'ข้อมูลไม่ถูกต้อง',
        'offensive' => 'หยาบคายหรือทำให้ไม่สบายใจ',
        'dangerous' => 'อันตรายหรือผิดกฎหมาย',
        'privacy' => 'เปิดเผยข้อมูลส่วนตัว',
        'other' => 'เรื่องอื่น',
    ];

    private const REPORT_CATEGORY = 'รายงานคำตอบน้อง Eve';

    public function __construct(private readonly EveAppMode $app) {}

    /** ปุ่มไหนใช้ได้ตอนนี้ (แอดมินเปิดปิดได้) + เหตุผลที่รายงานได้ */
    public function status(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => [
            'name' => (string) EveConfig::get('assistant_name'),
            'photo' => (bool) EveConfig::get('photo_chat_enabled'),
            'voice' => (bool) EveConfig::get('voice_chat_enabled'),
            'member' => $request->user() !== null,
            'report_reasons' => collect(self::REPORT_REASONS)->map(fn (string $label, string $code) => ['code' => $code, 'label' => $label])->values(),
        ]]);
    }

    public function chat(Request $request): JsonResponse
    {
        return $this->forApp($request, $this->eve('chat'));
    }

    public function photo(Request $request): JsonResponse
    {
        return $this->forApp($request, $this->eve('photo'));
    }

    public function voice(): JsonResponse
    {
        return $this->eve('voice');
    }

    /** ความจำเดียวกับเว็บ — ตัดช่วงที่คุยเรื่องที่แอปไม่แสดง (ข้อมูลเดิมยังอยู่ครบบนเว็บ) */
    public function memory(): JsonResponse
    {
        $response = $this->eve('memory');
        $body = $response->getData(true);
        $turns = [];
        foreach ($body['data']['turns'] ?? [] as $turn) {
            if (! $this->app->mentionsHidden((string) $turn['content'])) {
                $turns[] = ['role' => $turn['role'], 'content' => $turn['content']];
            } elseif ($turn['role'] === 'assistant' && $turns !== [] && end($turns)['role'] === 'user') {
                array_pop($turns);   // คำถามที่ไม่มีคำตอบแล้วไม่ต้องค้างไว้
            }
        }
        unset($body['data']['summary']);
        $body['data']['turns'] = $turns;

        return $response->setData($body);
    }

    public function forgetMemory(): JsonResponse
    {
        return $this->eve('forgetMemory');
    }

    /**
     * รายงานคำตอบ: สมาชิก → ตั๋วช่วยเหลือ (ทีมงานตอบกลับได้) · ผู้เยี่ยมชม → แจ้งเตือนแอดมิน
     */
    public function report(Request $request, TicketService $tickets, NotificationService $notifications): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(self::REPORT_REASONS))],
            'reply' => 'required|string|max:2000',
            'question' => 'nullable|string|max:500',
            'detail' => 'nullable|string|max:500',
        ]);

        $reason = self::REPORT_REASONS[$data['reason']];
        $text = implode("\n\n", array_filter([
            'เหตุผล: '.$reason,
            filled($data['detail'] ?? null) ? 'รายละเอียด: '.$data['detail'] : null,
            filled($data['question'] ?? null) ? 'ข้อความที่ถาม: '.$data['question'] : null,
            'คำตอบของน้อง Eve: '.$data['reply'],
        ]));

        try {
            if ($user = $request->user()) {
                $tickets->createTicket([
                    'user_id' => $user->id,
                    'category_id' => TicketCategory::query()->firstOrCreate(['name' => self::REPORT_CATEGORY], [
                        'icon' => 'fa-solid fa-flag', 'description' => 'คำตอบของน้อง Eve ที่ผู้ใช้แอปรายงาน', 'color' => '#EF4444', 'sort_order' => 91, 'is_active' => true,
                    ])->id,
                    'subject' => self::REPORT_CATEGORY.': '.$reason,
                    'description' => $text,
                    'priority' => $data['reason'] === 'wrong' ? 'medium' : 'high',
                    'tags' => ['eve_report', $data['reason']],
                ]);
            } else {
                $url = Route::has('admin.eve.settings.index') ? route('admin.eve.settings.index') : null;
                foreach (User::query()->where('is_super_admin', true)->orWhere('role', 'admin')->get() as $admin) {
                    $notifications->create($admin, 'system', self::REPORT_CATEGORY, $text, ['reason' => $data['reason']], $url);
                }
            }
        } catch (Throwable $e) {
            Log::error('Eve report failed', ['error' => SafeLog::withoutUserData($e)]);

            return response()->json(['success' => false, 'code' => 'REPORT_FAILED', 'message' => 'ส่งรายงานไม่สำเร็จค่ะ ลองใหม่อีกครั้งนะคะ'], 500);
        }

        return response()->json(['success' => true, 'message' => 'ขอบคุณที่แจ้งค่ะ ทีมงานจะตรวจคำตอบนี้นะคะ', 'data' => null]);
    }

    private function eve(string $method): JsonResponse
    {
        return app()->call([app(EveAssistantController::class), $method]);
    }

    /** ด่านสุดท้ายก่อนถึงจอแอป: คำที่แอปต้องไม่แสดง และปุ่มที่แอปเปิดได้ */
    private function forApp(Request $request, JsonResponse $response): JsonResponse
    {
        $body = $response->getData(true);
        if (($body['success'] ?? false) !== true) {
            return $response;
        }

        $actor = EveActor::fromRequest($request);
        if (! $actor->isAdmin() && $this->app->mentionsHidden((string) $body['data']['reply'])) {
            $body['data'] = array_merge($body['data'], $this->app->onWebsite($actor), ['products' => [], 'search' => null, 'choices' => []]);
        }
        $body['data']['choices'] = array_values(array_filter(
            $body['data']['choices'] ?? [],
            fn (array $choice) => ! $this->app->mentionsHidden($choice['label'].' '.$choice['text'])
        ));
        $body['data']['actions'] = $this->app->actions($body['data']['actions'] ?? []);
        unset($body['data']['tours'], $body['data']['product_draft'], $body['data']['upgraded'], $body['data']['zone']);

        return $response->setData($body);
    }
}
