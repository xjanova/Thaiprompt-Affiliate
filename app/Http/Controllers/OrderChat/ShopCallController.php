<?php

namespace App\Http\Controllers\OrderChat;

use App\Http\Controllers\Controller;
use App\Models\FreshMarketSeller;
use App\Models\ShopInquiry;
use App\Services\OrderChat\OrderCallService;
use App\Services\OrderChat\OrderChatSettings;
use App\Services\OrderChat\ShopCallReach;
use App\Services\OrderChat\ShopInquiryCallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * 📞 ลูกค้าโทรสอบถามร้านตอนร้านเปิด (ยังไม่มีออเดอร์) — ใช้ร่วมกันทั้งแอป (Sanctum) และหน้าเว็บ (session + CSRF)
 *
 * {shopType} = fresh-market (ตลาดไทยพร้อม) | store (ร้าน e-commerce) · {shop} = id ของร้าน
 * หลังเริ่มสายแล้ว ทั้งสองฝ่ายใช้เส้น /order-chat/calls/{call}/* ชุดเดียวกับสายของออเดอร์ (OrderChatController)
 */
class ShopCallController extends Controller
{
    use RespondsToOrderChat;

    public function __construct(private readonly ShopInquiryCallService $shopCalls) {}

    /**
     * GET shop-calls/{shopType}/{shop} — โทรได้ไหมตอนนี้ + เหตุผลที่โทรไม่ได้
     */
    public function status(Request $request, string $shopType, int $shop): JsonResponse
    {
        return $this->ok($this->shopCalls->status(ShopInquiry::findShop($shopType, $shop), $request->user()));
    }

    /**
     * GET shop-calls/{shopType}/{shop}/ice-servers
     */
    public function iceServers(Request $request, string $shopType, int $shop): JsonResponse|Response
    {
        return $this->guard(fn () => $this->ok($this->shopCalls->iceServers($request->user(), $shopType, $shop)));
    }

    /**
     * POST shop-calls/{shopType}/{shop}/calls {offer_sdp}
     */
    public function start(Request $request, OrderCallService $calls, string $shopType, int $shop): JsonResponse|Response
    {
        return $this->guard(function () use ($request, $calls, $shopType, $shop) {
            [$call, $context] = $this->shopCalls->start($request->user(), $shopType, $shop, (string) $request->input('offer_sdp', ''));

            return $this->ok($calls->present($call, $context, $request->user()), 'กำลังเรียกสาย', 201);
        });
    }

    /**
     * GET shop-calls/listen?web=1 — สายสอบถามที่กำลังเรียกเข้าร้านของฉัน (null = ไม่มี) · web=1 = หน้าเว็บร้านเปิดอยู่
     */
    public function listen(Request $request): JsonResponse|Response
    {
        return $this->guard(fn () => $this->ok($this->shopCalls->listen($request->user(), $request->boolean('web')))
            ->header('Cache-Control', 'no-store'));
    }

    /**
     * GET shop-calls/recent — รายการสายสอบถามที่โทรเข้าร้านของฉัน
     */
    public function recent(Request $request): JsonResponse
    {
        return $this->ok(['calls' => $this->shopCalls->recentFor($request->user())]);
    }

    /**
     * POST shop-calls/calls/{call}/block — ร้านบล็อกคนที่โทรสายนี้
     */
    public function block(Request $request, int $call): JsonResponse|Response
    {
        return $this->guard(function () use ($request, $call) {
            $this->shopCalls->blockCaller($request->user(), $call);

            return $this->ok(null, 'บล็อกแล้ว ลูกค้าคนนี้จะโทรหาและสั่งของจากร้านคุณไม่ได้');
        });
    }

    // =====================================================
    // หน้าเว็บ
    // =====================================================

    /**
     * GET /order-chat/shop-calls/{shopType}/{shop}/continue — กลับหน้าร้านหลังล็อกอิน (ปุ่มโทรหาร้านของผู้เยี่ยมชม)
     */
    public function continueToShop(string $shopType, int $shop): RedirectResponse
    {
        $model = ShopInquiry::findShop($shopType, $shop);
        abort_if($model === null, 404);

        return $model instanceof FreshMarketSeller
            ? redirect()->route('taladsod.seller', $model->id)
            : redirect()->route('store.show', ['slug' => $model->store_slug]);
    }

    /**
     * GET /seller/calls — รายการสายของร้าน e-commerce
     */
    public function page(Request $request): View
    {
        return $this->callsPage($request, []);
    }

    /**
     * GET /taladsod/seller/calls — หน้าเดียวกันในธีมร้านตลาดไทยพร้อม
     */
    public function freshMarketPage(Request $request): View|RedirectResponse
    {
        $seller = FreshMarketSeller::query()->where('user_id', $request->user()->id)->first();
        if (! $seller) {
            return redirect()->route('taladsod.register-seller');
        }

        return $this->callsPage($request, ['layout' => 'layouts.user-nova', 'seller' => $seller]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function callsPage(Request $request, array $extra): View
    {
        return view('seller.calls.index', $extra + [
            'pageTitle' => 'สายจากลูกค้า',
            'calls' => $this->shopCalls->recentFor($request->user()),
            'appReady' => ShopCallReach::callDevices((int) $request->user()->id)->isNotEmpty(),
            'enabled' => app(OrderChatSettings::class)->shopCallsEnabled(),
        ]);
    }
}
