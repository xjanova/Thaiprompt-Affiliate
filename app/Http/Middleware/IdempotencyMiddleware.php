<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency Middleware
 *
 * Prevents duplicate payment processing by tracking idempotency keys.
 * Clients should send an 'Idempotency-Key' header with their requests.
 */
class IdempotencyMiddleware
{
    /**
     * Handle an incoming request
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only apply to POST requests (payment creation)
        if ($request->method() !== 'POST') {
            return $next($request);
        }

        // Get idempotency key from header
        $idempotencyKey = $request->header('Idempotency-Key');
        $autoKey = ! $idempotencyKey;

        if ($autoKey) {
            // If no key provided, generate one based on request data
            // This is a fallback, but clients should provide their own key
            $idempotencyKey = $this->generateIdempotencyKey($request);
        }

        // ผูก key กับผู้ใช้เสมอ — กันคนอื่นส่ง key ซ้ำแล้วได้ response ของเราไป
        $owner = $request->user()?->id ?? 'guest';
        $cacheKey = "idempotency:{$owner}:{$idempotencyKey}";

        // Check if this request was already processed
        if ($replay = $this->replay($cacheKey)) {
            return $replay;
        }

        // Lock to prevent concurrent requests with same key
        $lock = Cache::lock("lock:{$cacheKey}", 60);

        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'code' => 'DUPLICATE_REQUEST',
                'message' => 'รายการนี้กำลังดำเนินการอยู่ กรุณารอสักครู่',
            ], 409); // Conflict
        }

        try {
            // 🐛 แก้ 2026-12-22: ตรวจซ้ำหลังได้ล็อก — คำขอแรกอาจเพิ่งเสร็จระหว่างที่เรากำลังขอล็อก
            //    เดิมตรวจครั้งเดียวก่อนล็อก คำขอที่สองจึงวิ่งผ่านไปทำรายการซ้ำได้
            if ($replay = $this->replay($cacheKey)) {
                return $replay;
            }

            // Process the request
            $response = $next($request);

            // Cache successful responses for 24 hours
            // (key ที่ระบบสร้างเองจำแค่ 60 วินาที — นานกว่านั้นถือว่าลูกค้าตั้งใจทำรายการใหม่)
            if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                Cache::put($cacheKey, [
                    'data' => $response->getData(true),
                    'status' => $response->getStatusCode(),
                ], $autoKey ? now()->addSeconds(60) : now()->addDay());
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    /**
     * คำตอบเดิมของ key นี้ (null = ยังไม่เคยทำสำเร็จ)
     */
    private function replay(string $cacheKey): ?Response
    {
        $cached = Cache::get($cacheKey);

        return is_array($cached)
            ? response()->json($cached['data'], $cached['status'])->header('X-Idempotent-Replay', 'true')
            : null;
    }

    /**
     * Generate idempotency key from request data
     */
    private function generateIdempotencyKey(Request $request): string
    {
        $user = $request->user();
        $userId = $user ? $user->id : $request->ip();

        // Create hash from user ID, route, and relevant payment data
        $data = [
            'user_id' => $userId,
            'route' => $request->path(),
            'amount' => $request->input('amount'),
            'payment_method' => $request->input('payment_method'),
            // 🐛 (2026-10-29) เดิมไม่มีผู้รับใน key — โอน QR ยอดเท่ากันให้ 2 คนในนาทีเดียว
            //    รายการที่ 2 ได้ response เก่าของรายการแรก (ขึ้น "สำเร็จ" แต่เงินไม่ได้โอนจริง)
            'to' => $request->input('wallet_address'),
            // 🐛 แก้ 2026-12-22: เดิมใส่นาทีของนาฬิกาไว้ใน key — กดซ้ำคร่อมนาที (12:00:59 → 12:01:00) ได้ key ใหม่ = โอนซ้ำ
            //    ตอนนี้นับ 60 วินาทีจากรายการแรกด้วยอายุ cache แทน
        ];

        return 'auto-'.hash('sha256', json_encode($data));
    }
}
