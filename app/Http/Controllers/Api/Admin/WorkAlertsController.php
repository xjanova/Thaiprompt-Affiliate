<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminPushToken;
use App\Models\AdminWorkAlert;
use App\Services\AdminApp\WorkAlerts\WorkAlertCatalog;
use App\Services\AdminApp\WorkAlerts\WorkAlertEngine;
use App\Services\AdminApp\WorkAlerts\WorkAlertPusher;
use App\Support\SafeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * 🚨 Admin Mobile API: เสียงเตือนงานด่วน — ดูงานที่กำลังเตือน · กดจัดการ (หยุดทุกเครื่อง) · ทดสอบเสียง
 */
class WorkAlertsController extends Controller
{
    public const TASKS_CACHE_KEY = 'admin_app:tasks';

    /**
     * GET /api/admin/ops/tasks — "ต้องจัดการตอนนี้" ทุกคิวในคำขอเดียว (หน้าแรกของแอป)
     *
     * - ส่งเฉพาะคิวที่แอดมินคนนี้ตัดสินได้และมีงานค้าง · งานด่วนก่อน แล้วเรียงตามรอนานสุด
     * - คิวที่อ่านไม่ได้อยู่ใน degraded (ห้ามแปลว่า "ไม่มีงาน") · ตัวเลขทุกคิว cache 20 วินาที ใช้ร่วมกันทุกคน
     */
    public function tasks(Request $request, WorkAlertCatalog $catalog): JsonResponse
    {
        $user = $request->user();
        $box = Cache::remember(self::TASKS_CACHE_KEY, 20, fn () => $this->readTasks($catalog));
        $claimed = AdminWorkAlert::query()->active()->whereNotNull('claimed_at')->with('claimer:id,name')->get()->keyBy('type');

        $tasks = [];
        $degraded = [];
        foreach (WorkAlertCatalog::TYPES + WorkAlertCatalog::QUIET_TYPES as $type => $def) {
            $level = isset(WorkAlertCatalog::TYPES[$type])
                ? WorkAlertCatalog::levelFor($type, $user)
                : (isset($def['permission']) && ! $user->hasPermission($def['permission']) ? WorkAlertCatalog::LEVEL_NONE : 'quiet');
            if ($level === WorkAlertCatalog::LEVEL_NONE) {
                continue;
            }
            $row = $box['queues'][$type];
            if ($row === null) {
                $degraded[] = $def['label'];
            } elseif ($row['count'] > 0) {
                $tasks[] = [
                    'type' => $type, 'label' => $def['label'], 'hint' => $def['hint'], 'level' => $level,
                    'claimed_by' => $claimed->get($type)?->claimer?->name,
                    'oldest_minutes' => $row['oldest'] === null ? null : max(0, intdiv(now()->getTimestamp() - $row['oldest'], 60)),
                ] + array_diff_key($row, ['oldest' => 1]);
            }
        }
        $rank = [WorkAlertCatalog::LEVEL_ALARM => 0, WorkAlertCatalog::LEVEL_NOTICE => 1, 'quiet' => 2];
        usort($tasks, fn (array $a, array $b) => [$rank[$a['level']], -($a['oldest_minutes'] ?? 0)] <=> [$rank[$b['level']], -($b['oldest_minutes'] ?? 0)]);

        return response()->json(['success' => true, 'data' => [
            'tasks' => $tasks,
            'total' => array_sum(array_column($tasks, 'count')),
            'degraded' => $degraded,
            'computed_at' => $box['at'],
        ]], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return array{at: string, queues: array<string, array{count: int, amount: float|null, route: string, oldest: int|null}|null>}
     */
    private function readTasks(WorkAlertCatalog $catalog): array
    {
        $queues = [];
        foreach (WorkAlertCatalog::TYPES + WorkAlertCatalog::QUIET_TYPES as $type => $def) {
            try {
                $box = $catalog->read($type, now());
                $queues[$type] = [
                    'count' => $box['count'],
                    'amount' => $box['amount'],
                    'route' => isset(WorkAlertCatalog::TYPES[$type]) ? WorkAlertCatalog::routeFor($type, $box['items']) : $def['route'],
                    'oldest' => $box['oldest']?->getTimestamp(),
                ];
            } catch (\Throwable $e) {
                $queues[$type] = null;
                Log::warning('AdminApp ops/tasks: คิวหนึ่งอ่านไม่ได้', ['type' => $type, 'error' => SafeLog::exceptionMessage($e)]);
            }
        }

        return ['at' => now()->toIso8601String(), 'queues' => $queues];
    }

    /**
     * GET /api/admin/ops/alerts
     *
     * types = ชนิดงานที่แอดมินคนนี้ได้รับ (หน้าตั้งค่าเสียงเตือน) · active = การเตือนที่งานยังไม่หมด
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $levels = [];
        foreach (array_keys(WorkAlertCatalog::TYPES) as $type) {
            $level = WorkAlertCatalog::levelFor($type, $user);
            if ($level !== WorkAlertCatalog::LEVEL_NONE) {
                $levels[$type] = $level;
            }
        }

        $active = AdminWorkAlert::query()->active()
            ->with('claimer:id,name')
            ->whereIn('type', array_keys($levels))
            ->orderByDesc('last_sent_at')
            ->get();

        return response()->json(['success' => true, 'data' => [
            'types' => array_map(fn (string $type, string $level) => [
                'type' => $type,
                'label' => WorkAlertCatalog::TYPES[$type]['label'],
                'hint' => WorkAlertCatalog::TYPES[$type]['hint'],
                'level' => $level,
            ], array_keys($levels), $levels),
            'active' => $active->map(fn (AdminWorkAlert $a) => [
                'alert_id' => $a->alert_uid,
                'type' => $a->type,
                'level' => $levels[$a->type],
                'title' => $a->title,
                'body' => $a->body,
                'route' => $a->route,
                'count' => $a->item_count,
                'ring' => $a->ring_count,
                'claimed_by' => $a->claimer?->name,
                'claimed_at' => $a->claimed_at?->toIso8601String(),
                'started_at' => $a->started_at?->toIso8601String(),
                'last_sent_at' => $a->last_sent_at?->toIso8601String(),
                // แอปที่เปิดอยู่แต่ไม่ได้รับ push ใช้ค่านี้ตัดสินว่ายังควรดังไหม
                'should_ring' => $levels[$a->type] === WorkAlertCatalog::LEVEL_ALARM
                    && $a->claimed_at === null
                    && $a->last_sent_at?->gt(now()->subMinutes(WorkAlertEngine::FRESH_MINUTES)),
            ])->values(),
            'server_time' => now()->toIso8601String(),
        ]]);
    }

    /**
     * POST /api/admin/ops/alerts/{type}/claim  body: { alert_id? }
     *
     * กดซ้ำ / สองคนกดพร้อมกัน / งานหมดไปแล้ว = สำเร็จเหมือนกัน (state บอกว่าเกิดอะไรขึ้น)
     */
    public function claim(Request $request, string $type, WorkAlertEngine $engine, WorkAlertPusher $pusher): JsonResponse
    {
        $data = $request->validate(['alert_id' => 'nullable|string|max:40']);
        $user = $request->user();

        if (WorkAlertCatalog::levelFor($type, $user) === WorkAlertCatalog::LEVEL_NONE) {
            return response()->json(['success' => false, 'message' => 'ไม่พบงานชนิดนี้', 'error_code' => 'UNKNOWN_ALERT'], 404);
        }

        $result = $engine->claim($type, $data['alert_id'] ?? null, $user, DevicesController::currentAccessTokenId($request));

        if ($result['events'] !== []) {
            Log::info('AdminApp: กดรับงานจากเสียงเตือน', ['admin_id' => $user->id, 'type' => $type]);
            // ส่งหลังตอบแอปแล้ว — คนกดไม่ต้องรอ FCM ของเครื่องอื่น
            app()->terminating(function () use ($pusher, $result) {
                if ($pusher->enabled()) {
                    $pusher->deliver($result['events']);
                }
            });
        }

        return response()->json([
            'success' => true,
            'data' => ['state' => $result['state'], 'claimed_by' => $result['by']],
            'message' => match ($result['state']) {
                'claimed' => 'รับงานแล้ว เครื่องอื่นหยุดดังแล้ว',
                'already' => ($result['by'] ?? 'แอดมินอีกคน').' กดรับงานนี้ไว้แล้ว',
                default => 'งานนี้จัดการเสร็จแล้ว',
            },
        ]);
    }

    /**
     * POST /api/admin/devices/test-alarm  body: { delay_seconds?: 0–15 }
     *
     * ส่งเสียงเตือนทดสอบผ่าน FCM จริงเข้าเครื่องที่กด — หน่วงได้เพื่อให้ล็อกจอ/ปิดแอปก่อนดัง
     */
    public function testAlarm(Request $request, WorkAlertPusher $pusher): JsonResponse
    {
        $data = $request->validate(['delay_seconds' => 'nullable|integer|min:0|max:15']);
        $delay = (int) ($data['delay_seconds'] ?? 0);

        if (! $pusher->enabled()) {
            return $this->testRefused('PUSH_DISABLED', 'เซิร์ฟเวอร์ปิดการแจ้งเตือนอยู่ จึงทดสอบผ่านเซิร์ฟเวอร์ไม่ได้');
        }

        $tokenId = DevicesController::currentAccessTokenId($request);
        $row = $tokenId === null ? null : AdminPushToken::query()
            ->where('user_id', $request->user()->id)
            ->where('access_token_id', $tokenId)
            ->latest('updated_at')
            ->first();

        if ($row === null || ! $pusher->canRing($row)) {
            return $this->testRefused('DEVICE_NOT_REGISTERED', 'เครื่องนี้ยังไม่ได้ลงทะเบียนรับแจ้งเตือน เปิดสิทธิ์แจ้งเตือนแล้วลองใหม่');
        }

        // หน่วงหลังตอบแอปแล้ว (จำกัดครั้งต่อนาทีที่ route) — ไม่พึ่งคิวเพราะต้องดังตรงเวลาที่บอกผู้ใช้
        app()->terminating(function () use ($pusher, $row, $delay) {
            if ($delay > 0) {
                Sleep::for($delay)->seconds();
            }
            $pusher->sendTest($row);
        });

        return response()->json([
            'success' => true,
            'data' => ['delay_seconds' => $delay],
            'message' => $delay > 0 ? "เสียงเตือนจะดังในอีกราว {$delay} วินาที" : 'ส่งเสียงเตือนทดสอบแล้ว',
        ]);
    }

    private function testRefused(string $code, string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'error_code' => $code], 409);
    }
}
