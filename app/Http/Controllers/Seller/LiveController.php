<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\LiveException;
use App\Http\Controllers\Controller;
use App\Models\LiveComment;
use App\Models\LiveCommentBan;
use App\Models\LiveRestreamDestination;
use App\Models\LiveSession;
use App\Models\LiveSessionOutput;
use App\Models\Product;
use App\Services\Live\LiveCommentService;
use App\Services\Live\LivePresenter;
use App\Services\Live\LiveRestreamService;
use App\Services\Live\LiveSessionService;
use App\Services\Live\LiveSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * หลังร้าน: ไลฟ์สดขายของ (เว็บ)
 *
 * เว็บใช้ "เตรียมไลฟ์และดูผล" — ตั้งเวลา เลือกสินค้า ตั้งราคาไลฟ์ ดูแลคอมเมนต์ ดูรายงาน ตั้งปลายทางส่งต่อ
 * การเริ่มออกอากาศทำจากแอปเท่านั้น (เจ้าของสั่ง 2026-12-16) จึงไม่มีปุ่มเริ่มไลฟ์และไม่แสดงคีย์ส่งภาพที่นี่
 *
 * ข้อผิดพลาดทางธุรกิจ (LiveException) เด้งกลับหน้าเดิมพร้อมข้อความเอง (ดู LiveException::render)
 */
class LiveController extends Controller
{
    use \App\Http\Controllers\Seller\Concerns\ResolvesSellerStore;

    public function __construct(
        private readonly LiveSettings $settings,
        private readonly LiveSessionService $sessions,
        private readonly LiveRestreamService $restream,
        private readonly LiveCommentService $comments,
        private readonly LivePresenter $presenter,
    ) {}

    /**
     * รายการไลฟ์ของร้าน
     */
    public function index(Request $request): View
    {
        $store = $this->requireStore($request);

        $sessions = LiveSession::where('store_id', $store->id)
            ->orderByRaw("CASE status WHEN 'live' THEN 0 WHEN 'scheduled' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->paginate(20);

        $base = LiveSession::where('store_id', $store->id);

        return view('seller.live.index', [
            'sessions' => $sessions,
            'stats' => [
                'total' => (clone $base)->count(),
                'scheduled' => (clone $base)->where('status', LiveSession::STATUS_SCHEDULED)->count(),
                'ended' => (clone $base)->where('status', LiveSession::STATUS_ENDED)->count(),
                'sales' => round((float) DB::table('orders')
                    ->whereIn('live_session_id', (clone $base)->select('id'))
                    ->whereNotIn('status', ['cancelled', 'refunded'])
                    ->sum('total_amount'), 2),
            ],
            'liveEnabled' => $this->settings->enabled(),
            'storeAllowed' => $this->settings->storeAllowed($store),
            'maxDuration' => $this->settings->maxDurationMinutes(),
            'pageTitle' => 'ไลฟ์สดขายของ',
        ]);
    }

    /**
     * ฟอร์มสร้างไลฟ์
     */
    public function create(Request $request): View
    {
        $this->requireStore($request);

        return view('seller.live.create', [
            'liveEnabled' => $this->settings->enabled(),
            'pageTitle' => 'สร้างไลฟ์ใหม่',
        ]);
    }

    /**
     * บันทึกไลฟ์ใหม่ (ยังไม่ออกอากาศ)
     */
    public function store(Request $request): RedirectResponse
    {
        $store = $this->requireStore($request);
        $data = $request->validate($this->sessionRules(), $this->sessionMessages());
        $data['comments_enabled'] = $request->boolean('comments_enabled');

        $session = $this->sessions->create($store, $request->user(), $data);

        return redirect()
            ->route('seller.live.show', $session->id)
            ->with('success', 'สร้างไลฟ์แล้ว เลือกสินค้าที่จะขายในไลฟ์ได้เลย');
    }

    /**
     * หน้าจัดการไลฟ์: รายละเอียด สินค้า คอมเมนต์ รายงาน
     */
    public function show(Request $request, int $session): View
    {
        $store = $this->requireStore($request);
        $live = $this->find($request, $session);

        $rawPrices = $live->products()->pluck('live_price', 'product_id')
            ->map(fn ($price) => $price !== null ? (float) $price : null)
            ->all();
        $listed = array_keys($rawPrices);

        return view('seller.live.show', [
            'live' => $live,
            'products' => $this->presenter->products($live, true),
            'report' => $this->presenter->report($live),
            'rawPrices' => $rawPrices,
            'outputs' => $live->outputs()->orderBy('id')->get()->map(fn (LiveSessionOutput $o) => $this->presenter->output($o))->all(),
            // สินค้าของร้านที่ยังไม่อยู่ในไลฟ์ (ให้เลือกเพิ่ม)
            'candidates' => $live->isFinished() ? collect() : Product::where('store_id', $store->id)
                ->where('is_active', true)
                ->whereNotIn('id', $listed)
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'price']),
            'comments' => LiveComment::with('user:id,name')
                ->where('live_session_id', $live->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
            'bans' => LiveCommentBan::with('user:id,name')->where('store_id', $store->id)->latest('id')->limit(50)->get(),
            'maxProducts' => LiveSessionService::MAX_PRODUCTS,
            'pageTitle' => $live->title,
        ]);
    }

    /**
     * แก้รายละเอียดไลฟ์
     */
    public function update(Request $request, int $session): RedirectResponse
    {
        $live = $this->find($request, $session);
        $data = $request->validate($this->sessionRules(), $this->sessionMessages());
        $data['comments_enabled'] = $request->boolean('comments_enabled');

        $this->sessions->update($live, $data);

        return back()->with('success', 'บันทึกรายละเอียดไลฟ์แล้ว');
    }

    /**
     * เพิ่ม/แก้สินค้าในไลฟ์ (ราคาไลฟ์ + โควตา)
     */
    public function saveProduct(Request $request, int $session): RedirectResponse
    {
        $live = $this->find($request, $session);

        $data = $request->validate([
            'product_id' => 'required|integer|min:1',
            'live_price' => 'nullable|numeric|min:0.01|max:9999999',
            'quota' => 'nullable|integer|min:1|max:1000000',
            'per_buyer_limit' => 'nullable|integer|min:1|max:999',
        ], [
            'product_id.required' => 'กรุณาเลือกสินค้า',
            'live_price.numeric' => 'ราคาไลฟ์ต้องเป็นตัวเลข',
            'live_price.min' => 'ราคาไลฟ์ต้องมากกว่า 0',
            'quota.integer' => 'จำนวนราคาไลฟ์ต้องเป็นจำนวนเต็ม',
            'quota.min' => 'จำนวนต้องอย่างน้อย 1',
            'per_buyer_limit.min' => 'จำกัดต่อคนต้องอย่างน้อย 1',
        ]);

        $this->sessions->saveProduct($live, (int) $data['product_id'], $data);

        return back()->with('success', 'บันทึกสินค้าในไลฟ์แล้ว');
    }

    public function removeProduct(Request $request, int $session, int $product): RedirectResponse
    {
        $this->sessions->removeProduct($this->find($request, $session), $product);

        return back()->with('success', 'นำสินค้าออกจากไลฟ์แล้ว');
    }

    /**
     * ปักหมุดสินค้า (ไม่ส่ง product_id = เลิกปัก)
     */
    public function pin(Request $request, int $session): RedirectResponse
    {
        $productId = $request->filled('product_id') ? (int) $request->input('product_id') : null;
        $this->sessions->pin($this->find($request, $session), $productId);

        return back()->with('success', $productId ? 'ปักหมุดสินค้าแล้ว' : 'เลิกปักหมุดแล้ว');
    }

    /**
     * จบไลฟ์ที่กำลังออกอากาศ / ยกเลิกไลฟ์ที่ตั้งเวลาไว้
     */
    public function end(Request $request, int $session): RedirectResponse
    {
        $live = $this->find($request, $session);
        $wasLive = $live->isLive();

        $this->sessions->end($live, 'host');

        return redirect()
            ->route('seller.live.show', $live->id)
            ->with('success', $wasLive ? 'จบไลฟ์แล้ว' : 'ยกเลิกไลฟ์แล้ว');
    }

    // =====================================================
    // คอมเมนต์
    // =====================================================

    public function hideComment(Request $request, int $session, int $comment): RedirectResponse
    {
        $this->comments->hide($this->find($request, $session), $comment, $request->user());

        return back()->with('success', 'ซ่อนคอมเมนต์แล้ว');
    }

    public function ban(Request $request, int $session): RedirectResponse
    {
        $data = $request->validate(['user_id' => 'required|integer|min:1'], ['user_id.required' => 'กรุณาระบุผู้ใช้']);

        $this->comments->ban($this->find($request, $session), (int) $data['user_id'], $request->user());

        return back()->with('success', 'ระงับการคอมเมนต์ของผู้ใช้นี้แล้ว');
    }

    public function unban(Request $request, int $user): RedirectResponse
    {
        $this->comments->unban((int) $this->requireStore($request)->id, $user);

        return back()->with('success', 'ยกเลิกการระงับแล้ว');
    }

    // =====================================================
    // ส่งต่อไปแพลตฟอร์มอื่น
    // =====================================================

    /**
     * ปลายทางส่งต่อ + ค่าบริการ
     */
    public function restream(Request $request): View
    {
        $store = $this->requireStore($request);

        return view('seller.live.restream', [
            'billing' => $this->restream->billingInfo($store, $request->user()),
            'destinations' => $this->restream->destinations($store),
            'defaultUrls' => LiveRestreamService::PLATFORM_DEFAULT_URLS,
            'pageTitle' => 'ส่งต่อไลฟ์ไปแพลตฟอร์มอื่น',
        ]);
    }

    public function saveDestination(Request $request, ?int $destination = null): RedirectResponse
    {
        $store = $this->requireStore($request);

        $data = $request->validate([
            'platform' => 'nullable|string|max:20',
            'label' => 'nullable|string|max:100',
            'rtmp_url' => 'nullable|string|max:500',
            'stream_key' => 'nullable|string|max:500',
        ], [
            'label.max' => 'ชื่อปลายทางต้องไม่เกิน 100 ตัวอักษร',
            'rtmp_url.max' => 'ที่อยู่เซิร์ฟเวอร์ยาวเกินไป',
            'stream_key.max' => 'คีย์สตรีมยาวเกินไป',
        ]);
        $data['is_active'] = $destination === null ? true : $request->boolean('is_active');

        $existing = null;
        if ($destination !== null) {
            $existing = LiveRestreamDestination::where('store_id', $store->id)->whereKey($destination)->first();
            abort_if(! $existing, 404, 'ไม่พบปลายทางนี้');
        }

        $this->restream->saveDestination($store, $data, $existing);

        return back()->with('success', 'บันทึกปลายทางแล้ว');
    }

    public function deleteDestination(Request $request, int $destination): RedirectResponse
    {
        $this->restream->deleteDestination($this->requireStore($request), $destination);

        return back()->with('success', 'ลบปลายทางแล้ว');
    }

    /**
     * ซื้อแพ็กส่งต่อด้วยกระเป๋าเงิน
     */
    public function buyPass(Request $request): RedirectResponse
    {
        $this->restream->buyPass($this->requireStore($request), $request->user());

        return back()->with('success', 'ซื้อแพ็กส่งต่อไลฟ์แล้ว');
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ไลฟ์ของร้านตัวเองเท่านั้น — ไม่พบ/ไม่ใช่ของร้าน = 404
     */
    private function find(Request $request, int $sessionId): LiveSession
    {
        try {
            return $this->sessions->findForStore($this->requireStore($request), $sessionId);
        } catch (LiveException $e) {
            abort(404, 'ไม่พบไลฟ์นี้');
        }
    }

    /**
     * @return array<string, string>
     */
    private function sessionRules(): array
    {
        return [
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'scheduled_at' => 'nullable|date',
            'ingest_mode' => 'nullable|in:rtmps,whip',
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
        ];
    }
}
