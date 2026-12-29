<?php

namespace App\Http\Controllers\Api\Sourcing;

use App\Http\Controllers\Controller;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingWorker;
use App\Services\Sourcing\SourcingBuyer;
use App\Services\Sourcing\SourcingException;
use App\Services\Sourcing\SourcingQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ช่องทางของส่วนขยาย Chrome (Thaiprompt Sourcing) — ยืนยันตัวด้วยโทเคนของเครื่อง
 */
class SourcingWorkerController extends Controller
{
    /** รองานได้นานสุดต่อคำขอ (ส่วนขยายตัดที่ 24 วินาที) */
    private const MAX_WAIT = 15;

    public function __construct(private readonly SourcingQueue $queue) {}

    public function hello(Request $request): JsonResponse
    {
        $data = $request->validate(['version' => 'nullable|string|max:30', 'browser' => 'nullable|string|max:300', 'works' => 'nullable|boolean', 'payment' => 'nullable|string|max:20']);
        $worker = $this->worker($request);
        if (! $worker) {
            return $this->denied();
        }
        if ($data['works'] ?? true) {
            $worker->payment = $data['payment'] ?? $worker->payment;
            $this->seen($request, $worker, $data['version'] ?? null);
        } else {
            // ใช้เลือกสินค้าอย่างเดียว ไม่รับงาน: ต้องไม่นับว่าออนไลน์ และไม่แจ้งเตือนว่าเครื่องเงียบ
            $worker->update(['version' => $data['version'] ?? $worker->version, 'last_seen_at' => null, 'alerted_at' => null]);
        }

        return response()->json(['ok' => true, 'worker' => ['name' => $worker->name], 'config' => SourcingQueue::config()]);
    }

    public function claim(Request $request): JsonResponse
    {
        $data = $request->validate([
            'wait' => 'nullable|integer|min:0|max:60',
            'version' => 'nullable|string|max:30',
            'state' => 'nullable|array',
            'state.captcha' => 'nullable|boolean',
            'state.captcha_url' => 'nullable|string|max:2000',
            'state.captcha_trial' => 'nullable|boolean',
            'state.captcha_tries' => 'nullable|integer|min:0|max:100',
            'state.captcha_retry_in' => 'nullable|integer|min:0|max:172800',
            'state.payment' => 'nullable|string|max:20',
            'state.addresses' => 'nullable|integer|min:0|max:255',
        ]);
        $worker = $this->worker($request);
        if (! $worker) {
            return $this->denied();
        }

        $state = $data['state'] ?? [];
        $captcha = (bool) ($state['captcha'] ?? false);
        $this->queue->markCaptcha($worker, $captcha, $state['captcha_url'] ?? null, $state['captcha_tries'] ?? null, $state['captcha_retry_in'] ?? null);
        $worker->fill(['payment' => $state['payment'] ?? $worker->payment, 'addresses_left' => $state['addresses'] ?? 0]);
        $this->seen($request, $worker, $data['version'] ?? null);

        $job = null;
        // ติดหน้ายืนยันอยู่ แต่พักครบเวลาแล้ว: ให้งานเดียวไปลองดูว่าเปิดหน้าได้หรือยัง
        if (! $captcha || ($state['captcha_trial'] ?? false)) {
            $this->queue->releaseExpired();
            $until = microtime(true) + min(self::MAX_WAIT, (int) ($data['wait'] ?? 0));
            while (! ($job = $this->next($worker, $captcha)) && microtime(true) < $until) {
                usleep(1_000_000);
            }
        }

        return response()->json([
            'job' => $job ? [
                'id' => $job->public_id, 'type' => $job->type, 'platform' => $job->platform, 'payload' => $job->payload,
                'lease' => $job->lease, 'lease_seconds' => SourcingQueue::leaseSeconds($job),
            ] : null,
            'config' => SourcingQueue::config(),
        ]);
    }

    public function result(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'lease' => 'required|string|max:60',
            'ok' => 'required|boolean',
            'data' => 'nullable|array',
            'error_code' => 'nullable|string|max:40',
            'error_message' => 'nullable|string|max:2000',
        ]);
        $worker = $this->worker($request);
        if (! $worker) {
            return $this->denied();
        }
        $this->seen($request, $worker, null);
        // รหัสยืมไม่ตรง = ส่งซ้ำหรือช้าเกิน ตอบ ok ให้ส่วนขยายไปทำงานต่อไป ไม่ส่งซ้ำวนไป
        $this->queue->finish($worker, $id, $data['lease'], (bool) $data['ok'], $data['data'] ?? null, $data['error_code'] ?? null, $data['error_message'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** ก่อนกดสั่งซื้อจริง: เว็บตรวจเพดานเงินและการอนุมัติเป็นด่านสุดท้าย */
    public function confirm(Request $request, string $id, SourcingBuyer $buyer): JsonResponse
    {
        $data = $request->validate([
            'lease' => 'required|string|max:60',
            'total' => 'required|numeric|min:0|max:10000000',
            'balance' => 'nullable|numeric|min:0|max:100000000',
            'payment' => 'required|string|max:30',
            'quantity' => 'required|integer|min:1|max:100000',
        ]);
        $worker = $this->worker($request);
        if (! $worker) {
            return $this->denied();
        }
        $reason = $buyer->allow($worker, $id, $data['lease'], [
            'total' => (float) $data['total'], 'balance' => isset($data['balance']) ? (float) $data['balance'] : null,
            'payment' => $data['payment'], 'quantity' => (int) $data['quantity'],
        ]);

        return response()->json(['go' => $reason === null, 'reason' => $reason]);
    }

    /** งานถัดไป · งานสั่งซื้อเติมที่อยู่ลูกค้าให้ตรงนี้ ไม่บันทึกลงตารางงาน */
    private function next(SourcingWorker $worker, bool $trial): ?SourcingJob
    {
        $job = $this->queue->claim($worker, $trial);
        if ($job?->type !== SourcingJob::ORDER) {
            return $job;
        }
        try {
            $job->payload = app(SourcingBuyer::class)->payload($job);

            return $job;
        } catch (SourcingException $e) {
            $job->update(['status' => 'failed', 'error_code' => 'stale', 'error_message' => $e->getMessage(), 'finished_at' => now()]);

            return null;
        }
    }

    private function worker(Request $request): ?SourcingWorker
    {
        return SourcingWorker::findByToken($request->bearerToken());
    }

    private function seen(Request $request, SourcingWorker $worker, ?string $version): void
    {
        $worker->fill([
            'last_seen_at' => now(), 'last_ip' => $request->ip(), 'alerted_at' => null,
        ] + ($version ? ['version' => $version] : []))->save();
    }

    private function denied(): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => 'โทเคนไม่ถูกต้องหรือถูกยกเลิกแล้ว'], 401);
    }
}
