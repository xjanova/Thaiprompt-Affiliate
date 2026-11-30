<?php

namespace App\Http\Controllers\Api\Juntra\Server;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateJuntraFinaleJob;
use App\Models\JuntraFinale;
use App\Services\Fortune\JuntraFinaleService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

/**
 * 🌟 (2026-11-30) บทสรุปสุดท้าย (Grand Finale) ของห้องดูดวงเว็บจันทรา
 *
 * บอสอนุมัติ: เว็บใช้ prompt ชุดเดียวกับบอท FB (prompt อยู่ที่ Thaiprompt ที่เดียว) — เริ่มจาก Celtic 10 ใบ
 *   ชุดไพ่อื่นต้องรอบอสอนุมัติ prompt ก่อน → 422 finale_unsupported
 *
 * POST /api/v1/juntra/server/fortune/finale
 *   202 {data:{finale_id, status:'pending'}} → สร้างในคิว (GenerateJuntraFinaleJob)
 *   ยิงซ้ำ (client, user_ref, reading_ref) เดิม = แถวเดิม ไม่เรียก AI ซ้ำ:
 *     pending → 202 · ready → 200 พร้อมผล · failed → สร้างใหม่ได้อีก (รวมไม่เกิน JuntraFinale::MAX_ATTEMPTS รอบ)
 *     200 + status failed = จบถาวร (AI ล้ม/สั้นเกิน/ครบรอบแล้ว) — เว็บขอโทษลูกค้าได้เลย
 *   503 {message, reason_code:'queue_unavailable'} = ส่งงานเข้าคิวไม่ได้ชั่วคราว (redis/คิวสะดุด)
 *     ยังไม่ได้เรียก AI (attempts ไม่เพิ่ม) → เว็บยิง POST ห้องเดิมซ้ำ = ได้ finale_id เดิมเข้าคิวใหม่ (202)
 *     เกิดได้ทั้งตอนสร้างแถวใหม่และตอนยิงซ้ำแถวที่ล้มแล้วส่งเข้าคิวใหม่ไม่ได้อีก
 *   422 finale_unsupported (ชุดไพ่ยังไม่อนุมัติ) · 422 card_unknown (ไพ่ไม่อยู่ในคลังของบอท) · 422 validation
 * GET  /api/v1/juntra/server/fortune/finale/{finale_id}
 *   200 {data:{finale_id, status:'pending'|'ready'|'failed', summary, message, ai_provider, ai_model, tokens_used}}
 *   finale_id สุ่ม 128 บิต · อ่านได้เฉพาะ client ที่สร้าง (client อื่น = 404 เหมือนไม่มี)
 *
 * ไม่คิดเงินลูกค้า (เว็บคิดเอง) — token/ต้นทุนบันทึกผ่านคีย์พูลของ FortuneAIService แบบเดียวกับ tarot/interpret
 */
class FinaleController extends Controller
{
    /** จำนวนคู่ถาม-ตอบสูงสุดที่รับ */
    private const MAX_QA = 30;

    /** เว็บควรรอกี่วินาทีก่อนถามผลอีกครั้ง (คำแนะนำ — ไม่บังคับ) */
    private const POLL_AFTER_SECONDS = 5;

    public function store(Request $request, JuntraFinaleService $service): JsonResponse
    {
        $base = $request->validate([
            'user_ref' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,64}$/'],
            'reading_ref' => ['required', 'string', 'regex:/^[A-Za-z0-9_.:-]{1,128}$/'],
            'spread_key' => 'required|string|max:32',
            'reason' => 'required|string|in:customer_said_done,time_expired',
        ]);

        // ชุดไพ่ที่ยังไม่อนุมัติ prompt บทสรุป — ตอบก่อนตรวจไพ่ (ไพ่ชุดอื่นไม่ใช่ 10 ใบ)
        if (! JuntraFinaleService::spreadEnabled($base['spread_key'])) {
            return response()->json([
                'message' => 'บทสรุปสุดท้ายของไพ่ชุดนี้ยังไม่เปิดให้บริการ',
                'reason_code' => 'finale_unsupported',
            ], 422);
        }

        $data = $request->validate([
            'qa_minutes' => 'nullable|integer|min:1|max:600|required_if:reason,time_expired',
            // ผู้พยากรณ์ของห้อง — บทสรุปใช้ชื่อแบรนด์เดียวกับบอท (เก็บไว้ดูใน log เท่านั้น)
            'persona' => 'nullable|string|max:32',
            'cards' => 'required|array|size:'.JuntraFinaleService::CELTIC_CARD_COUNT,
            'cards.*' => 'required|array',
            'cards.*.position' => 'required|integer|between:1,'.JuntraFinaleService::CELTIC_CARD_COUNT.'|distinct',
            'cards.*.name_en' => 'nullable|string|max:128',
            'cards.*.card_name_en' => 'nullable|string|max:128',
            'cards.*.name_th' => 'nullable|string|max:128',
            'cards.*.card_name_th' => 'nullable|string|max:128',
            'cards.*.reversed' => 'nullable|boolean',
            'cards.*.is_reversed' => 'nullable|boolean',
            'qa' => 'required|array|min:1|max:'.self::MAX_QA,
            'qa.*' => 'required|array',
            // ตัวสร้าง prompt ตัดเอง q 500 / a 1500 ตัว — ที่นี่แค่กัน payload ยักษ์
            'qa.*.q' => 'required|string|max:4000',
            'qa.*.a' => 'nullable|string|max:20000',
            'birth_date' => 'nullable|date_format:Y-m-d|before:today|after:1900-01-01',
            'birth_time' => 'nullable|date_format:H:i',
            'customer_name' => 'nullable|string|max:80',
        ]);

        $clientId = $this->clientId($request);

        $existing = $this->findOwn($clientId, $base['user_ref'], $base['reading_ref']);
        if ($existing !== null) {
            return $this->respondExisting($existing);
        }

        $resolved = $service->resolveCelticCards($data['cards']);
        if (! empty($resolved['unknown'])) {
            Log::warning('JuntraFinale: ไพ่จากเว็บจับเข้าคลังไพ่ของบอทไม่ได้', [
                'positions' => $resolved['unknown'],
                'names' => collect($data['cards'])
                    ->whereIn('position', $resolved['unknown'])
                    ->map(fn ($c) => ($c['name_en'] ?? $c['card_name_en'] ?? '').' / '.($c['name_th'] ?? $c['card_name_th'] ?? ''))
                    ->values()->all(),
            ]);

            return response()->json([
                'message' => 'ไพ่บางใบไม่พบในคลังไพ่ของแม่หมอ',
                'reason_code' => 'card_unknown',
                'positions' => $resolved['unknown'],
            ], 422);
        }

        try {
            $finale = JuntraFinale::query()->create([
                'public_id' => JuntraFinale::newPublicId(),
                'client_id' => $clientId,
                'user_ref' => $base['user_ref'],
                'reading_ref' => $base['reading_ref'],
                'spread_key' => $base['spread_key'],
                'reason' => $base['reason'],
                'status' => JuntraFinale::STATUS_PENDING,
                'payload' => [
                    'cards' => $resolved['cards'],
                    'qa' => array_map(fn ($p) => ['q' => (string) $p['q'], 'a' => $p['a'] ?? null], array_values($data['qa'])),
                    'qa_minutes' => isset($data['qa_minutes']) ? (int) $data['qa_minutes'] : null,
                    'birth_date' => $data['birth_date'] ?? null,
                    'birth_time' => $data['birth_time'] ?? null,
                    'customer_name' => $data['customer_name'] ?? null,
                    'persona' => $data['persona'] ?? null,
                ],
            ]);
        } catch (QueryException $e) {
            // สองคำขอพร้อมกันของห้องเดียวกัน — ตัวที่แพ้ unique ได้แถวของตัวที่ชนะ
            $existing = $this->findOwn($clientId, $base['user_ref'], $base['reading_ref']);
            if ($existing !== null) {
                return $this->respondExisting($existing);
            }

            throw $e;
        }

        if (! $this->enqueue($finale)) {
            return $this->queueUnavailable();
        }

        return $this->respond($finale->fresh() ?? $finale);
    }

    public function show(Request $request, string $finale): JsonResponse
    {
        $row = JuntraFinale::query()
            ->where('public_id', $finale)
            ->where('client_id', $this->clientId($request))
            ->first();

        if ($row === null) {
            return response()->json([
                'message' => 'ไม่พบบทสรุปนี้',
                'reason_code' => 'finale_not_found',
            ], 404);
        }

        $row = $this->expireIfStale($row);

        return response()->json(['data' => $this->apiData($row)]);
    }

    /**
     * ห้องเดิมยิงซ้ำ — คืนแถวเดิม · ล้มแล้วและยังไม่ครบรอบ = ส่งเข้าคิวใหม่ (แถวเดิม finale_id เดิม)
     */
    private function respondExisting(JuntraFinale $finale): JsonResponse
    {
        $finale = $this->expireIfStale($finale);

        if ($finale->status === JuntraFinale::STATUS_FAILED && $finale->attempts < JuntraFinale::MAX_ATTEMPTS) {
            $requeued = JuntraFinale::query()
                ->whereKey($finale->id)
                ->where('status', JuntraFinale::STATUS_FAILED)
                ->update([
                    'status' => JuntraFinale::STATUS_PENDING,
                    'started_at' => null,
                    'finished_at' => null,
                    'error_code' => null,
                    'updated_at' => now(),
                ]);

            if ($requeued === 1 && ! $this->enqueue($finale)) {
                return $this->queueUnavailable();
            }

            $finale = $finale->fresh() ?? $finale;
        }

        return $this->respond($finale);
    }

    /**
     * ส่งงานเข้าคิว — ส่งไม่ได้ (redis/คิวสะดุด) = แถวเป็น failed ทันที (queue_unavailable) แล้วคืน false
     *
     * ไม่ปล่อยแถวค้าง pending ที่ไม่มีงานในคิว (เว็บจะรอเปล่าจนกว่าจะ stale 15 นาที)
     * attempts ไม่เพิ่ม (ยังไม่ได้เรียก AI) → ผู้เรียกตอบ 503 · เว็บนับ 5xx เป็น "ลองใหม่"
     *   (failed ใน 200 เว็บถือว่าจบถาวรแล้วขอโทษลูกค้าทันที — ห้ามใช้กับกรณีที่ยังลองใหม่ได้)
     *   ยิงซ้ำ = respondExisting ส่งเข้าคิวใหม่ได้ทันที (แถวเดิม finale_id เดิม)
     * เงื่อนไข pending + started_at null: คิว sync หยิบไปทำแล้วค่อยล้มทีหลัง = ห้ามทับผล
     *   → กรณีนั้นงานถึงมือ worker แล้ว คืน true ให้ตอบตามสถานะจริงของแถว
     *
     * @return bool งานถึงคิว/worker แล้ว (false = แถวเป็น failed/queue_unavailable ต้องตอบ 503)
     */
    private function enqueue(JuntraFinale $finale): bool
    {
        try {
            Bus::dispatch(new GenerateJuntraFinaleJob($finale->id));

            return true;
        } catch (\Throwable $e) {
            $marked = JuntraFinale::query()
                ->whereKey($finale->id)
                ->where('status', JuntraFinale::STATUS_PENDING)
                ->whereNull('started_at')
                ->update([
                    'status' => JuntraFinale::STATUS_FAILED,
                    'error_code' => 'queue_unavailable',
                    'finished_at' => now(),
                    'updated_at' => now(),
                ]);

            Log::error('JuntraFinale: ส่งงานเข้าคิวไม่ได้', [
                'finale_id' => $finale->id,
                'marked_queue_unavailable' => $marked === 1,
                'error' => $e->getMessage(),
            ]);

            return $marked === 0;
        }
    }

    /** คิวใช้ไม่ได้ชั่วคราว — 503 ให้เว็บยิง POST ห้องเดิมซ้ำ (แถว failed/queue_unavailable ถูกส่งเข้าคิวใหม่) */
    private function queueUnavailable(): JsonResponse
    {
        return response()->json([
            'message' => 'ระบบคิวบทสรุปไม่ว่างชั่วคราว กรุณาลองใหม่อีกครั้ง',
            'reason_code' => 'queue_unavailable',
        ], 503);
    }

    /** ค้าง pending นานเกิน = คิวตาย → ถือว่าล้ม (เว็บยิงใหม่ได้) */
    private function expireIfStale(JuntraFinale $finale): JuntraFinale
    {
        if (! $finale->isStale()) {
            return $finale;
        }

        JuntraFinale::query()
            ->whereKey($finale->id)
            ->where('status', JuntraFinale::STATUS_PENDING)
            ->where('updated_at', '<', now()->subMinutes(JuntraFinale::STALE_AFTER_MINUTES))
            ->update([
                'status' => JuntraFinale::STATUS_FAILED,
                'error_code' => 'stale',
                'finished_at' => now(),
                'updated_at' => now(),
            ]);

        Log::warning('JuntraFinale: ค้างในคิวนานเกิน — ถือว่าล้ม', ['finale_id' => $finale->id]);

        return $finale->fresh() ?? $finale;
    }

    private function respond(JuntraFinale $finale): JsonResponse
    {
        $pending = $finale->status === JuntraFinale::STATUS_PENDING;

        return response()->json(['data' => $this->apiData($finale)], $pending ? 202 : 200);
    }

    /** @return array<string,mixed> */
    private function apiData(JuntraFinale $finale): array
    {
        $data = $finale->toApiData();
        if ($finale->status === JuntraFinale::STATUS_PENDING) {
            $data['poll_after_seconds'] = self::POLL_AFTER_SECONDS;
        }

        return $data;
    }

    private function findOwn(string $clientId, string $userRef, string $readingRef): ?JuntraFinale
    {
        return JuntraFinale::query()
            ->where('client_id', $clientId)
            ->where('user_ref', $userRef)
            ->where('reading_ref', $readingRef)
            ->first();
    }

    /** Passport client ที่ด่าน juntra.server ยืนยันแล้ว (AuthenticateJuntraServer ตั้งให้เสมอ) */
    private function clientId(Request $request): string
    {
        $id = (string) $request->attributes->get('juntra_client_id', '');
        abort_if($id === '', 401, 'Unauthenticated.');

        return $id;
    }
}
