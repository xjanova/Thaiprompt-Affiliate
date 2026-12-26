<?php

namespace App\Http\Controllers;

use App\Models\LiveSession;
use App\Models\VendorStore;
use App\Services\Live\LiveCommentService;
use App\Services\Live\LiveSettings;
use App\Services\Live\LiveViewerService;
use App\Services\Live\LiveWatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * หน้าไลฟ์สดบนเว็บ — ดูและสั่งซื้อได้อย่างเดียว (เริ่มไลฟ์ทำจากแอปเท่านั้น เจ้าของสั่ง 2026-12-16)
 *
 * สั่งซื้อ: ปุ่มใส่ตะกร้าเรียก POST /cart/add เดิม ราคาไลฟ์คิดที่เซิร์ฟเวอร์ตอนชำระเงิน
 * ข้อผิดพลาดทางธุรกิจ (LiveException) แปลงเป็น JSON / หน้า 404 เอง
 */
class LiveController extends Controller
{
    public function __construct(
        private readonly LiveWatchService $watch,
        private readonly LiveCommentService $comments,
        private readonly LiveViewerService $viewers,
        private readonly LiveSettings $settings,
    ) {}

    /**
     * หน้ารวมไลฟ์
     */
    public function index(): View
    {
        return view('live.index', [
            'listing' => $this->watch->listing(),
            'liveEnabled' => $this->settings->enabled(),
        ]);
    }

    /**
     * หน้าดูไลฟ์
     */
    public function show(Request $request, int $session): View
    {
        $live = $this->findOr404($session);

        return view('live.show', [
            'live' => $live,
            'detail' => $this->watch->detail($live, $request),
        ]);
    }

    /**
     * สถานะ + คอมเมนต์ใหม่ (หน้าดูถามซ้ำทุก 3 วินาที)
     */
    public function state(Request $request, int $session): JsonResponse
    {
        $live = $this->watch->findVisible($session);

        return response()->json(['success' => true, 'data' => $this->watch->poll($live, $request, (int) $request->query('after', 0))])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * ส่งคอมเมนต์ (ต้องล็อกอิน)
     */
    public function comment(Request $request, int $session): JsonResponse
    {
        $data = $request->validate(['body' => 'required|string|max:1000'], [
            'body.required' => 'กรุณาพิมพ์ข้อความ',
            'body.max' => 'ข้อความยาวเกินไป',
        ]);

        $live = $this->watch->findVisible($session);

        return response()->json([
            'success' => true,
            'data' => $this->comments->post($live, $request->user(), (string) $data['body']),
        ], 201);
    }

    /**
     * กดหัวใจ (ไม่ต้องล็อกอิน)
     */
    public function like(Request $request, int $session): JsonResponse
    {
        $live = $this->watch->findVisible($session);
        $likes = $this->viewers->like($live, $this->viewers->viewerKey($request), (int) $request->input('count', 1));

        return response()->json(['success' => true, 'data' => ['likes_count' => $likes]]);
    }

    /**
     * เปิด/ปิดแจ้งเตือนเมื่อร้านนี้ไลฟ์ (ต้องล็อกอิน)
     */
    public function notify(Request $request, int $store): JsonResponse
    {
        $vendor = VendorStore::whereKey($store)->where('is_active', true)->first();
        if (! $vendor) {
            return response()->json(['success' => false, 'code' => 'STORE_NOT_FOUND', 'message' => 'ไม่พบร้านค้านี้'], 404);
        }

        $result = $this->watch->setNotify($request->user(), $vendor, $request->boolean('enabled', true));

        return response()->json([
            'success' => true,
            'data' => $result,
            'message' => $result['notify_live'] ? 'จะแจ้งเตือนเมื่อร้านนี้ไลฟ์' : 'ปิดแจ้งเตือนไลฟ์ของร้านนี้แล้ว',
        ]);
    }

    /**
     * หน้าส่งภาพสำหรับ WebView ในแอป (โหมด WebRTC) — เข้าได้ด้วยลิงก์มีลายเซ็นที่ API ออกให้เจ้าของไลฟ์เท่านั้น
     * ⚠️ หน้านี้มี URL ส่งภาพ (ความลับ) จึงห้ามแคชและห้ามถูกจัดทำดัชนี
     */
    public function broadcast(int $session)
    {
        $live = LiveSession::with('store')->findOrFail($session);

        abort_if($live->isFinished(), 410, 'ไลฟ์นี้จบแล้ว');
        abort_unless($live->ingest_mode === LiveSession::INGEST_WHIP && $live->cf_whip_url, 404);

        // ลิงก์สัญญาณชีพ (มีลายเซ็น อายุ = เวลาไลฟ์สูงสุด + 30 นาที) — หน้าส่งภาพเรียกทุก 30 วิ ระหว่างส่งภาพ
        $pingUrl = URL::temporarySignedRoute(
            'live.broadcast.ping',
            now()->addMinutes($this->settings->maxDurationMinutes() + 30),
            ['session' => $live->id]
        );

        return response()
            ->view('live.broadcast', ['live' => $live, 'whipUrl' => $live->cf_whip_url, 'pingUrl' => $pingUrl])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * สัญญาณชีพจากหน้าส่งภาพ (ลิงก์มีลายเซ็น) — live:tick ใช้ตัดสินว่าผู้ไลฟ์โหมดกล้องในแอปยังอยู่
     */
    public function broadcastPing(int $session): JsonResponse
    {
        $live = LiveSession::find($session);

        // ไลฟ์จบแล้ว / ปิดระบบ = บอกหน้าส่งภาพให้หยุด (ไม่ต่ออายุไลฟ์ที่ต้องถูกจบ)
        if (! $live || $live->isFinished() || ! $this->settings->enabled()) {
            return response()->json(['success' => true, 'data' => ['active' => false]])->header('Cache-Control', 'no-store');
        }

        $this->viewers->heartbeat($live, 'host:'.$live->user_id, (int) $live->user_id, 'web');

        return response()->json(['success' => true, 'data' => ['active' => true]])->header('Cache-Control', 'no-store');
    }

    private function findOr404(int $sessionId): LiveSession
    {
        try {
            return $this->watch->findVisible($sessionId);
        } catch (\App\Exceptions\LiveException) {
            abort(404);
        }
    }
}
