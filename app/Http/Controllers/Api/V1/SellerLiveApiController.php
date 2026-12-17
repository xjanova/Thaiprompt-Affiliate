<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\LiveRestreamDestination;
use App\Models\LiveSession;
use App\Models\LiveSessionOutput;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Live\LiveCommentService;
use App\Services\Live\LivePresenter;
use App\Services\Live\LiveRestreamService;
use App\Services\Live\LiveSessionService;
use App\Services\Live\LiveSettings;
use App\Services\Live\LiveViewerService;
use App\Services\Seller\SellerPanelGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * API ไลฟ์สดฝั่งผู้ขายในแอป — ผู้ขายเริ่มไลฟ์จากแอปเท่านั้น (เจ้าของสั่ง 2026-12-16)
 *
 * ทุก endpoint ผ่าน SellerPanelGate (ด่านเดียวกับหลังร้าน) และจำกัดเฉพาะไลฟ์ของร้านตัวเอง
 * ⚠️ คีย์ส่งภาพ (stream key / WHIP URL) ส่งกลับเฉพาะ prepare() ให้เจ้าของไลฟ์ — ห้ามใส่ใน endpoint อื่น
 */
class SellerLiveApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(
        private readonly SellerPanelGate $gate,
        private readonly LiveSettings $settings,
        private readonly LiveSessionService $sessions,
        private readonly LiveRestreamService $restream,
        private readonly LiveCommentService $comments,
        private readonly LiveViewerService $viewers,
        private readonly LivePresenter $presenter,
    ) {}

    /**
     * รายการไลฟ์ของร้าน + ค่าตั้งที่แอปต้องใช้วาดหน้า
     */
    public function index(Request $request): JsonResponse
    {
        [$user, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $sessions = LiveSession::with('store')
            ->where('store_id', $store->id)
            ->orderByRaw("CASE status WHEN 'live' THEN 0 WHEN 'scheduled' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return $this->ok([
            'enabled' => $this->settings->enabled(),
            'allowed' => $this->settings->storeAllowed($store),
            'max_duration_minutes' => $this->settings->maxDurationMinutes(),
            'sessions' => $sessions->map(fn (LiveSession $s) => $this->presenter->card($s))->all(),
            'restream' => $this->restream->billingInfo($store, $user),
        ], 'ดึงรายการไลฟ์สำเร็จ');
    }

    /**
     * สร้างไลฟ์ (ยังไม่ออกอากาศ)
     */
    public function store(Request $request): JsonResponse
    {
        [$user, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, $this->sessionRules(true), $this->sessionMessages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        // สินค้าตัวใดไม่ผ่าน = ไม่สร้างไลฟ์เลย (ไม่ทิ้งไลฟ์ครึ่งๆ กลางๆ ให้ร้านงง)
        $session = DB::transaction(function () use ($store, $user, $data) {
            $session = $this->sessions->create($store, $user, $data);

            foreach ((array) ($data['products'] ?? []) as $row) {
                $this->sessions->saveProduct($session, (int) $row['product_id'], $row);
            }

            return $session;
        });

        return $this->ok($this->presenter->forSeller($session->fresh('store')), 'สร้างไลฟ์แล้ว', 201);
    }

    /**
     * ข้อมูลหน้าควบคุมไลฟ์ (แอปถามซ้ำระหว่างไลฟ์ — นับเป็นสัญญาณว่าผู้ไลฟ์ยังอยู่)
     */
    public function show(Request $request, int $id): JsonResponse
    {
        [$user, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $session = $this->sessions->findForStore($store, $id);
        // สัญญาณชีพของผู้ไลฟ์ — ไม่นับเมื่อแอดมินปิดระบบ (ไม่ให้แอปต่ออายุไลฟ์ที่ต้องถูกจบ)
        if ($this->settings->enabled()) {
            $this->viewers->heartbeat($session, 'host:'.$session->user_id, (int) $user->id, 'app');
        }

        return $this->ok($this->presenter->forSeller($session) + [
            'comments' => $this->comments->since($session, (int) $request->query('after', 0), 50),
        ]);
    }

    /**
     * แก้รายละเอียดไลฟ์
     */
    public function update(Request $request, int $id): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, $this->sessionRules(false), $this->sessionMessages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $session = $this->sessions->update($this->sessions->findForStore($store, $id), $data);

        return $this->ok($this->presenter->forSeller($session), 'บันทึกแล้ว');
    }

    /**
     * เพิ่ม/แก้สินค้าในไลฟ์ (ราคาไลฟ์ + โควตา)
     */
    public function saveProduct(Request $request, int $id): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'product_id' => 'required|integer|min:1',
            'live_price' => 'nullable|numeric|min:0.01|max:9999999',
            'quota' => 'nullable|integer|min:1|max:1000000',
            'per_buyer_limit' => 'nullable|integer|min:1|max:999',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ], [
            'product_id.required' => 'กรุณาเลือกสินค้า',
            'live_price.numeric' => 'ราคาไลฟ์ต้องเป็นตัวเลข',
            'live_price.min' => 'ราคาไลฟ์ต้องมากกว่า 0',
            'quota.min' => 'จำนวนต้องอย่างน้อย 1',
            'per_buyer_limit.min' => 'จำกัดต่อคนต้องอย่างน้อย 1',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $session = $this->sessions->findForStore($store, $id);
        $this->sessions->saveProduct($session, (int) $data['product_id'], $data);

        return $this->ok(['products' => $this->presenter->products($session, true)], 'บันทึกสินค้าในไลฟ์แล้ว');
    }

    public function removeProduct(Request $request, int $id, int $productId): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $session = $this->sessions->findForStore($store, $id);
        $this->sessions->removeProduct($session, $productId);

        return $this->ok(['products' => $this->presenter->products($session->refresh(), true)], 'นำสินค้าออกจากไลฟ์แล้ว');
    }

    /**
     * ปักหมุดสินค้า (product_id ว่าง = เลิกปัก)
     */
    public function pin(Request $request, int $id): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $productId = $request->filled('product_id') ? (int) $request->input('product_id') : null;
        $session = $this->sessions->pin($this->sessions->findForStore($store, $id), $productId);

        return $this->ok(['pinned_product_id' => $session->pinned_product_id ? (int) $session->pinned_product_id : null], $productId ? 'ปักหมุดสินค้าแล้ว' : 'เลิกปักหมุดแล้ว');
    }

    /**
     * เตรียมช่องส่งภาพ — คืนข้อมูลลับสำหรับส่งภาพ (เฉพาะเจ้าของไลฟ์)
     */
    public function prepare(Request $request, int $id): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $session = $this->sessions->prepare($this->sessions->findForStore($store, $id));

        return $this->ok([
            'session' => $this->presenter->forSeller($session),
            'ingest' => $this->sessions->ingestFor($session),
            // หน้าส่งภาพในแอป (WebView) สำหรับโหมด WebRTC — ลิงก์มีลายเซ็นและหมดอายุใน 30 นาที
            'broadcast_url' => $session->ingest_mode === LiveSession::INGEST_WHIP
                ? URL::temporarySignedRoute('live.broadcast', now()->addMinutes(30), ['session' => $session->id])
                : null,
        ], 'พร้อมส่งภาพแล้ว')->header('Cache-Control', 'no-store');
    }

    /**
     * เริ่มออกอากาศ (เลือกปลายทางส่งต่อได้)
     */
    public function start(Request $request, int $id): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'destination_ids' => 'nullable|array|max:10',
            'destination_ids.*' => 'integer|min:1',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $session = $this->sessions->start($this->sessions->findForStore($store, $id), (array) ($data['destination_ids'] ?? []));

        return $this->ok($this->presenter->forSeller($session->fresh('store')), 'เริ่มไลฟ์แล้ว');
    }

    public function end(Request $request, int $id): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $session = $this->sessions->end($this->sessions->findForStore($store, $id), 'host');

        return $this->ok($this->presenter->forSeller($session->fresh('store')), 'จบไลฟ์แล้ว');
    }

    // =====================================================
    // คอมเมนต์
    // =====================================================

    public function hideComment(Request $request, int $id, int $commentId): JsonResponse
    {
        [$user, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $this->comments->hide($this->sessions->findForStore($store, $id), $commentId, $user);

        return $this->ok(['id' => $commentId], 'ซ่อนคอมเมนต์แล้ว');
    }

    public function ban(Request $request, int $id): JsonResponse
    {
        [$user, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'user_id' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:255',
        ], ['user_id.required' => 'กรุณาระบุผู้ใช้']);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $this->comments->ban($this->sessions->findForStore($store, $id), (int) $data['user_id'], $user, $data['reason'] ?? null);

        return $this->ok(['user_id' => (int) $data['user_id']], 'ระงับการคอมเมนต์ของผู้ใช้นี้แล้ว');
    }

    public function unban(Request $request, int $userId): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $this->comments->unban((int) $store->id, $userId);

        return $this->ok(['user_id' => $userId], 'ยกเลิกการระงับแล้ว');
    }

    // =====================================================
    // ส่งต่อไปแพลตฟอร์มอื่น
    // =====================================================

    /**
     * ปลายทางที่บันทึกไว้ + ข้อมูลค่าบริการ
     */
    public function restream(Request $request): JsonResponse
    {
        [$user, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        return $this->ok([
            'billing' => $this->restream->billingInfo($store, $user),
            'platform_default_urls' => LiveRestreamService::PLATFORM_DEFAULT_URLS,
            'destinations' => $this->restream->destinations($store)->map(fn (LiveRestreamDestination $d) => $this->destination($d))->all(),
        ]);
    }

    public function saveDestination(Request $request, ?int $destinationId = null): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'platform' => 'nullable|string|max:20',
            'label' => 'nullable|string|max:100',
            'rtmp_url' => 'nullable|string|max:500',
            'stream_key' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $existing = null;
        if ($destinationId !== null) {
            $existing = LiveRestreamDestination::where('store_id', $store->id)->whereKey($destinationId)->first();
            if (! $existing) {
                return $this->fail('LIVE_NOT_FOUND', 'ไม่พบปลายทางนี้', 404);
            }
        }

        $destination = $this->restream->saveDestination($store, $data, $existing);

        return $this->ok($this->destination($destination), 'บันทึกปลายทางแล้ว', $existing ? 200 : 201);
    }

    public function deleteDestination(Request $request, int $destinationId): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $this->restream->deleteDestination($store, $destinationId);

        return $this->ok(['id' => $destinationId], 'ลบปลายทางแล้ว');
    }

    /**
     * ซื้อแพ็กส่งต่อด้วยกระเป๋าเงิน
     */
    public function buyPass(Request $request): JsonResponse
    {
        [$user, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $this->restream->buyPass($store, $user);

        return $this->ok(['billing' => $this->restream->billingInfo($store, $user)], 'ซื้อแพ็กส่งต่อไลฟ์แล้ว', 201);
    }

    /**
     * เริ่มส่งต่อเพิ่มระหว่างไลฟ์
     */
    public function addOutput(Request $request, int $id): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, ['destination_id' => 'required|integer|min:1'], [
            'destination_id.required' => 'กรุณาเลือกปลายทาง',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $session = $this->sessions->findForStore($store, $id);
        if (! $session->isLive()) {
            return $this->fail('LIVE_INVALID_STATE', 'เริ่มส่งต่อได้เมื่อไลฟ์กำลังออกอากาศ', 409);
        }

        $outputs = $this->restream->startOutputs($session, [(int) $data['destination_id']]);
        if ($outputs->isEmpty()) {
            return $this->fail('LIVE_NOT_FOUND', 'ไม่พบปลายทางนี้ หรือกำลังส่งต่ออยู่แล้ว', 422);
        }

        return $this->ok($this->presenter->output($outputs->first()), 'เริ่มส่งต่อแล้ว', 201);
    }

    public function stopOutput(Request $request, int $id, int $outputId): JsonResponse
    {
        [, $store, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $session = $this->sessions->findForStore($store, $id);
        $output = LiveSessionOutput::where('live_session_id', $session->id)->whereKey($outputId)->first();
        if (! $output) {
            return $this->fail('LIVE_NOT_FOUND', 'ไม่พบการส่งต่อนี้', 404);
        }

        return $this->ok($this->presenter->output($this->restream->stopOutput($output, 'manual')), 'หยุดส่งต่อแล้ว');
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ผ่านด่านหลังร้าน + ต้องมีร้าน
     *
     * @return array{0: ?User, 1: ?VendorStore, 2: ?JsonResponse}
     */
    private function seller(Request $request): array
    {
        $user = $request->user();
        $result = $this->gate->check($user, true);

        if (! $result['ok']) {
            return [null, null, $this->denied($result)];
        }

        return [$user, $result['store'], null];
    }

    /**
     * @return array<string, mixed>
     */
    private function destination(LiveRestreamDestination $destination): array
    {
        return [
            'id' => (int) $destination->id,
            'platform' => (string) $destination->platform,
            'label' => (string) $destination->label,
            'rtmp_url' => (string) $destination->rtmp_url,
            // ไม่ส่งคีย์จริงกลับ — แสดงแค่ 4 ตัวท้ายให้ร้านจำได้ว่าคีย์ไหน
            'stream_key_masked' => $destination->maskedKey(),
            'is_active' => (bool) $destination->is_active,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sessionRules(bool $creating): array
    {
        return [
            'title' => ($creating ? 'required' : 'sometimes|required').'|string|max:150',
            'description' => 'nullable|string|max:1000',
            'cover_image' => 'nullable|string|max:500',
            'scheduled_at' => 'nullable|date',
            'ingest_mode' => 'nullable|in:rtmps,whip',
            'comments_enabled' => 'nullable|boolean',
            'products' => 'nullable|array|max:'.LiveSessionService::MAX_PRODUCTS,
            'products.*.product_id' => 'required|integer|min:1',
            'products.*.live_price' => 'nullable|numeric|min:0.01|max:9999999',
            'products.*.quota' => 'nullable|integer|min:1|max:1000000',
            'products.*.per_buyer_limit' => 'nullable|integer|min:1|max:999',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sessionMessages(): array
    {
        return [
            'title.required' => 'กรุณาตั้งชื่อไลฟ์',
            'title.max' => 'ชื่อไลฟ์ต้องไม่เกิน 150 ตัวอักษร',
            'description.max' => 'รายละเอียดต้องไม่เกิน 1,000 ตัวอักษร',
            'scheduled_at.date' => 'วันเวลาไลฟ์ไม่ถูกต้อง',
            'ingest_mode.in' => 'โหมดส่งภาพไม่ถูกต้อง',
            'products.max' => 'ใส่สินค้าในไลฟ์ได้สูงสุด '.LiveSessionService::MAX_PRODUCTS.' รายการ',
            'products.*.product_id.required' => 'กรุณาเลือกสินค้า',
            'products.*.live_price.min' => 'ราคาไลฟ์ต้องมากกว่า 0',
        ];
    }
}
