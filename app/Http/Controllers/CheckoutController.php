<?php

namespace App\Http\Controllers;

use App\Exceptions\ShopException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\ShippingAddress;
use App\Models\ShoppingCart;
use App\Models\UniquePaymentAmount;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CashbackService;
use App\Services\Live\LiveOfferService;
use App\Services\Payment\DirectPaymentWallet;
use App\Services\Payment\OrderStripeService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PromptPayProvider;
use App\Services\Pricing\PricingEngine;
use App\Services\ShippingService;
use App\Services\Shop\ShopCartService;
use App\Services\Shop\ShopCheckoutService;
use App\Services\Shop\WebCartLines;
use App\Services\Wallet\WalletTopupPackageService;
use App\Services\WalletService;
use App\Support\Shop\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CheckoutController extends Controller
{
    protected CashbackService $cashbackService;

    protected PaymentService $paymentService;

    public function __construct()
    {
        $this->middleware('auth');
        $this->cashbackService = new CashbackService(new WalletService);
        $this->paymentService = new PaymentService;
    }

    /**
     * Show checkout page
     */
    public function index()
    {
        $cartItems = ShoppingCart::with(['product.category', 'product.seller'])
            ->where('user_id', auth()->id())
            ->get();

        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'ตะกร้าสินค้าของคุณว่างเปล่า');
        }

        // Check stock availability
        foreach ($cartItems as $item) {
            if (! $item->isAvailable() || ! $item->hasEnoughStock()) {
                return redirect()->route('cart.index')->with('error', 'มีสินค้าบางรายการหมดสต็อกหรือไม่พร้อมจำหน่าย');
            }
        }

        // ✅ ตรวจสอบว่ามี virtual products หรือไม่
        $hasVirtualProducts = $cartItems->contains(function ($item) {
            return $item->product->is_virtual;
        });
        $hasPhysicalProducts = $cartItems->contains(function ($item) {
            return ! $item->product->is_virtual;
        });

        // Get user's shipping addresses (เฉพาะเมื่อมีสินค้าที่ต้องส่ง)
        $addresses = $hasPhysicalProducts
            ? ShippingAddress::where('user_id', auth()->id())->orderBy('is_default', 'desc')->get()
            : collect();

        // Calculate totals — 🔴 ไลฟ์สด: ใช้ราคาต่อแถวจากตัวจัดสรรเดียวกับใบเสนอราคา (ไม่โชว์ราคาปกติแวบก่อน quote โหลด)
        $subtotal = $this->liveAwareSubtotal($cartItems, $this->liveLinePrices($cartItems));
        // ✅ Virtual products ไม่มีค่าส่ง - ใช้ ShippingService คำนวณตามสินค้า
        $shippingFee = 0;
        if ($hasPhysicalProducts) {
            $shippingService = new ShippingService;
            $shippingResult = $shippingService->calculateForCart($cartItems);
            // ค่าส่งของร้านที่จด VAT รวม VAT แล้ว เหมือนราคาสินค้า
            $products = $cartItems->pluck('product')->filter()->keyBy('id');
            foreach ($shippingResult['breakdown'] as $row) {
                $shippingFee += $products->has($row['product_id'])
                    ? $shippingService->buyerFee($products->get($row['product_id']), (float) $row['shipping_fee'])
                    : (float) $row['shipping_fee'];
            }
        }
        // ยอดสำรองก่อนได้ใบเสนอราคา (หน้าเว็บโหลด quote จริงทับอีกที) — ไม่มี VAT บวกเพิ่มตอนชำระ
        $total = round((float) $subtotal + (float) $shippingFee, 2);

        // Calculate cashback preview (ตัวคิดเงินคืนถอด VAT ในราคาออกเอง)
        $cashbackPreview = $this->cashbackService->getCashbackPreview($cartItems, $total);

        // Calculate PV and earnings preview
        $pvPreview = $this->calculatePvPreview($cartItems);

        // Calculate earnings summary (สำหรับลูกค้า - เฉพาะสิ่งที่จะได้รับ)
        $earningsSummary = [
            'cashback_total' => $cashbackPreview['total_cashback'] ?? 0,
            'pv_total' => $pvPreview['total_pv'],
            'pv_breakdown' => $pvPreview['breakdown'],
        ];

        // Get available payment methods
        $paymentMethods = $this->paymentService->getAvailablePaymentMethods();

        // Get user wallet balance for wallet payment
        $wallet = Wallet::personal()->where('user_id', auth()->id())->first();
        $walletBalance = $wallet ? $wallet->balance : 0;

        // 📦 (2026-09-26) ส่งของด่วน / รับที่ร้าน / คูปอง — คิดด้วยกฎชุดเดียวกับแอป (ShopCartService)
        //    หน้าเว็บขอยอดใหม่ผ่าน checkout.quote ทุกครั้งที่เปลี่ยนที่อยู่/วิธีส่ง/คูปอง
        $defaultAddress = $addresses->first();
        $quote = $this->webQuote(auth()->user(), [
            'address_id' => old('shipping_address_id', $defaultAddress?->id),
            'delivery_method' => old('delivery_method', 'parcel'),
            'coupon_code' => old('coupon_code'),
        ]);
        $promptpayEnabled = collect($paymentMethods)->contains(
            fn ($m) => ($m['id'] ?? null) === PaymentMethod::PROMPTPAY && ($m['enabled'] ?? false)
        );

        return view('shop.checkout', compact(
            'cartItems',
            'addresses',
            'hasPhysicalProducts',
            'subtotal',
            'shippingFee',
            'total',
            'cashbackPreview',
            'pvPreview',
            'earningsSummary',
            'paymentMethods',
            'walletBalance',
            'quote',
            'promptpayEnabled'
        ));
    }

    /**
     * ยอดของตะกร้าเว็บตามที่อยู่/วิธีส่ง/คูปองที่เลือก (JSON — หน้า checkout เรียกทุกครั้งที่เปลี่ยนตัวเลือก)
     *
     * ตอบ {success, message, data} โดย data = รูปแบบเดียวกับ GET /api/v1/cart (ไม่มี cart_id)
     */
    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'address_id' => ['nullable', 'integer'],
            'delivery_method' => ['nullable', 'in:'.implode(',', Order::DELIVERY_METHODS)],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ]);

        $quote = $this->webQuote($request->user(), [
            'address_id' => $validated['address_id'] ?? null,
            'delivery_method' => $validated['delivery_method'] ?? 'parcel',
            'coupon_code' => $validated['coupon_code'] ?? null,
        ]);

        if ($quote === []) {
            return response()->json([
                'success' => false,
                'code' => 'QUOTE_FAILED',
                'message' => 'คำนวณยอดไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'คำนวณยอดเรียบร้อย',
            'data' => $quote,
        ]);
    }

    /**
     * ปักหมุดตำแหน่งให้ที่อยู่จัดส่ง (JSON) — ต้องมีพิกัดก่อนเลือกส่งของด่วน
     */
    public function saveAddressLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'address_id' => ['required', 'integer'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'latitude.*' => 'ตำแหน่งไม่ถูกต้อง กรุณาปักหมุดใหม่',
            'longitude.*' => 'ตำแหน่งไม่ถูกต้อง กรุณาปักหมุดใหม่',
        ]);

        $lat = round((float) $validated['latitude'], 7);
        $lng = round((float) $validated['longitude'], 7);

        if (abs($lat) < 0.0001 && abs($lng) < 0.0001) {
            return response()->json([
                'success' => false,
                'code' => 'INVALID_LOCATION',
                'message' => 'ตำแหน่งไม่ถูกต้อง กรุณาปักหมุดใหม่',
            ], 422);
        }

        $address = ShippingAddress::where('user_id', $request->user()->id)->find((int) $validated['address_id']);
        if (! $address) {
            return response()->json([
                'success' => false,
                'code' => 'ADDRESS_NOT_FOUND',
                'message' => 'ไม่พบที่อยู่จัดส่งนี้',
            ], 404);
        }

        $address->forceFill(['latitude' => $lat, 'longitude' => $lng])->save();

        return response()->json([
            'success' => true,
            'message' => 'บันทึกตำแหน่งเรียบร้อยแล้ว',
            'data' => [
                'address_id' => (int) $address->id,
                'has_location' => $address->hasLocation(),
                'latitude' => (float) $address->latitude,
                'longitude' => (float) $address->longitude,
            ],
        ]);
    }

    /**
     * คิดยอดตะกร้าเว็บด้วย ShopCartService (ล้มเหลว = [] แล้วให้หน้าใช้ยอดเดิม)
     *
     * @param  array{address_id?: mixed, delivery_method?: string|null, coupon_code?: string|null}  $opts
     * @return array<string, mixed>
     */
    private function webQuote(User $user, array $opts): array
    {
        try {
            return app(ShopCartService::class)->quoteLines(
                $user,
                app(WebCartLines::class)->forUser($user),
                [
                    'address_id' => is_numeric($opts['address_id'] ?? null) ? (int) $opts['address_id'] : null,
                    'delivery_method' => \App\Models\Order::normalizeDeliveryMethod($opts['delivery_method'] ?? null),
                    'coupon_code' => is_string($opts['coupon_code'] ?? null) ? trim($opts['coupon_code']) : null,
                    'check_source' => true,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Web checkout quote failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * สั่งซื้อด้วยกฎเดียวกับแอป (กระเป๋าเงิน / พร้อมเพย์ / TPIX / บัตร / โอนธนาคาร — ไม่มีเก็บเงินปลายทางแล้ว)
     *
     * - แยกออเดอร์ตามร้าน · ส่งของด่วน (ต้องปักหมุดที่อยู่) · คูปองตรวจกับตารางจริง
     * - กระเป๋าเงิน = หักเงินทันทีใน transaction เดียวกับการสร้างออเดอร์
     * - idempotency_key จากฟอร์ม (สร้างใหม่ทุกครั้งที่เปิดหน้า) กันกดส่งซ้ำ
     */
    private function processWithShopCheckout(Request $request, string $paymentMethod)
    {
        $validated = $request->validate([
            'shipping_address_id' => ['nullable', 'integer'],
            'delivery_method' => ['nullable', 'in:'.implode(',', Order::DELIVERY_METHODS)],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            // ยอดที่ผู้ซื้อเห็นบนหน้าชำระเงิน (ฟอร์มผูกกับใบเสนอราคาล่าสุด) — ว่าง = ไม่ตรวจ
            'expected_total' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด (ตรวจสิทธิ์ + ว่างตอนนี้ที่ ShopCheckoutService)
            'preferred_rider_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();
        $webCart = app(WebCartLines::class);

        try {
            $result = app(ShopCheckoutService::class)->checkout(
                $user,
                [
                    'address_id' => $validated['shipping_address_id'] ?? null,
                    'payment_method' => $paymentMethod,
                    'delivery_method' => $validated['delivery_method'] ?? 'parcel',
                    'coupon_code' => $validated['coupon_code'] ?? null,
                    'note' => $validated['customer_notes'] ?? null,
                    'source' => 'web',
                    // 🔴 ราคาเปลี่ยนตั้งแต่ผู้ซื้อเปิดหน้านี้ (เช่น ราคาไลฟ์หมดโควตา/ไลฟ์จบ) → PRICE_CHANGED เด้งกลับให้เห็นยอดใหม่ก่อน
                    'expected_total' => $validated['expected_total'] ?? null,
                    'preferred_rider_id' => $validated['preferred_rider_id'] ?? null,
                ],
                $validated['idempotency_key'] ?? null,
                fn () => $webCart->lockedSource($user)
            );
        } catch (ShopException $e) {
            if ($e->errorCode === ShopException::CART_EMPTY) {
                return redirect()->route('cart.index')->with('error', 'ตะกร้าสินค้าของคุณว่างเปล่า');
            }

            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key', 'expected_total']))
                ->with('error', $e->getMessage())
                ->with('checkout_error_code', $e->errorCode)
                ->with('checkout_error_context', $e->context);
        } catch (\Throwable $e) {
            Log::error('Web checkout (shop service) failed', [
                'user_id' => $user->id,
                'payment_method' => $paymentMethod,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key']))
                ->with('error', 'ไม่สามารถสร้างคำสั่งซื้อได้ กรุณาลองใหม่อีกครั้ง');
        }

        $orderIds = array_values(array_filter((array) ($result['order_ids'] ?? [])));
        $firstOrderId = $orderIds[0] ?? null;

        if (! $firstOrderId) {
            return redirect()->route('orders.index')->with('success', 'สั่งซื้อเรียบร้อยแล้ว');
        }

        // กดสั่งซ้ำจากหน้าเดิม (ปุ่มย้อนกลับ) = ได้ออเดอร์ชุดเดิม → ถ้าเลือกวิธีชำระอื่น หรือมีใบที่ปิดไปแล้ว ต้องบอกตามจริง
        // ห้ามบอกว่าจ่ายแล้ว/ให้สแกน QR
        $placed = Order::whereIn('id', $orderIds)->where('user_id', $user->id)->orderBy('id')->get();
        $sameMethod = $placed->every(fn (Order $o) => (PaymentMethod::normalize((string) $o->payment_method) ?? $paymentMethod) === $paymentMethod);
        $stillToPay = $placed->first(fn (Order $o) => $o->canRetryPayment());
        if (! $sameMethod || $placed->contains(fn (Order $o) => $this->isClosedOrder($o))) {
            return $this->redirectRepeatedCheckout($placed, $stillToPay);
        }

        // จ่ายใบแรกไปแล้วแต่ยังมีร้านอื่นค้างจ่าย → พาไปใบที่ยังจ่ายได้
        if ($paymentMethod !== PaymentMethod::TPIX && $stillToPay) {
            $firstOrderId = $stillToPay->id;
        }

        $splitNote = count($orderIds) > 1
            ? ' (แยกเป็น '.count($orderIds).' คำสั่งซื้อตามร้านค้า)'
            : '';

        // 🪙 TPIX → หน้าจ่ายเหรียญของออเดอร์แรก (ออเดอร์ถัดไปมีลิงก์ต่อในหน้าจ่าย) · ออกยอดไม่สำเร็จ → หน้าคำสั่งซื้อ
        if ($paymentMethod === PaymentMethod::TPIX) {
            $firstPayment = collect((array) ($result['payments'] ?? []))->first();
            $reference = $firstPayment['tpix']['reference'] ?? null;

            return $reference
                ? redirect()->route('tpix-pay.show', $reference)->with('success', 'สร้างคำสั่งซื้อแล้ว กรุณาโอนเหรียญ TPIX ตามยอดด้านล่าง'.$splitNote)
                : redirect()->route('orders.show', $firstOrderId)->with('error', $firstPayment['message'] ?? 'ออกยอดชำระด้วย TPIX ไม่สำเร็จ กรุณากดชำระใหม่');
        }

        return match ($paymentMethod) {
            PaymentMethod::WALLET => redirect()->route('checkout.success', $firstOrderId)
                ->with('success', 'ชำระเงินด้วยกระเป๋าเงินสำเร็จ'.$splitNote),
            PaymentMethod::COD => redirect()->route('checkout.success', $firstOrderId)
                ->with('success', 'สั่งซื้อสำเร็จ จ่ายเงินสดที่ร้านตอนไปรับของ'.$splitNote),
            // 💳 บัตร/โอนธนาคาร: หน้าชำระเงินของออเดอร์แรกสร้างบิลให้เอง (ร้านอื่นมีปุ่มจ่ายต่อในหน้าเดียวกัน)
            PaymentMethod::CREDIT_CARD, PaymentMethod::BANK_TRANSFER, PaymentMethod::PAYSOLUTIONS => redirect()->route('checkout.payment', $firstOrderId)
                ->with('success', 'สร้างคำสั่งซื้อแล้ว กรุณาชำระเงิน'.$splitNote),
            default => redirect()->route('checkout.processing', $firstOrderId)
                ->with('success', 'สร้างคำสั่งซื้อแล้ว กรุณาสแกน QR เพื่อชำระเงิน'.$splitNote),
        };
    }

    /**
     * ออเดอร์ที่ยกเลิก/คืนเงินไปแล้ว (จ่ายต่อไม่ได้ และห้ามขึ้นหน้า "สั่งซื้อสำเร็จ")
     */
    private function isClosedOrder(Order $order): bool
    {
        return in_array($order->status, ['cancelled', 'refunded'], true) || $order->payment_status === 'refunded';
    }

    /**
     * กดสั่งซ้ำจากหน้าเดิมแล้วได้ออเดอร์ชุดเดิมกลับมา → บอกสถานะจริงของทั้งชุด (ตะกร้าหลายร้าน = หลายใบ สถานะต่างกันได้)
     *
     * @param  \Illuminate\Support\Collection<int, Order>  $placed
     */
    private function redirectRepeatedCheckout($placed, ?Order $stillToPay)
    {
        if ($stillToPay) {
            $label = PaymentMethod::labelTh((string) $stillToPay->payment_method);

            return redirect()->route('orders.show', $stillToPay->id)
                ->with('info', "คุณสั่งซื้อรายการนี้ไว้แล้วโดยเลือกชำระด้วย{$label} ชำระต่อได้จากหน้านี้ หรือยกเลิกแล้วสั่งใหม่หากต้องการเปลี่ยนวิธีชำระ");
        }

        $closed = $placed->filter(fn (Order $o) => $this->isClosedOrder($o))->count();
        if ($closed > 0 && $closed < $placed->count()) {
            return redirect()->route('orders.index')
                ->with('info', 'คุณสั่งซื้อรายการนี้ไว้แล้ว ระบบไม่ได้สั่งซ้ำ บางร้านถูกยกเลิกไปแล้ว ดูสถานะของแต่ละคำสั่งซื้อได้จากหน้านี้');
        }

        $first = $placed->first();
        $label = PaymentMethod::labelTh((string) $first->payment_method);

        return redirect()->route('orders.show', $first->id)->with('info', $first->payment_status === 'paid' && $closed === 0
            ? "คุณสั่งซื้อรายการนี้และชำระด้วย{$label}ไปแล้ว ระบบไม่ได้สั่งซ้ำ"
            : 'คำสั่งซื้อนี้ถูกสร้างไว้แล้วและปิดไปแล้ว ระบบไม่ได้สั่งซ้ำ กรุณาเลือกสินค้าแล้วสั่งใหม่');
    }

    /**
     * Process checkout and create order
     */
    public function process(Request $request)
    {
        // 🛵 (2026-09-26) ทุกวิธีชำระใช้เส้นทางเดียวกับแอป (ShopCheckoutService: แยกออเดอร์ตามร้าน ตรวจร้านปิด/ถูกแบน ราคาไลฟ์)
        //    (2026-12-22) บัตรเครดิต / โอนธนาคาร เลิกใช้โค้ดสร้างออเดอร์ชุดเก่าแล้ว — ยังส่งพัสดุเท่านั้น ไม่มีคูปอง
        $normalizedMethod = PaymentMethod::normalize((string) $request->input('payment_method', ''));

        // 💵 เงินสดได้เฉพาะรับเองที่ร้าน (ร้านเปิดรับไว้ — ShopCheckoutService ตรวจทีละร้าน) · ของที่ต้องส่งต้องจ่ายก่อน
        $cashAtShop = $normalizedMethod === PaymentMethod::COD && $request->input('delivery_method') === Order::DELIVERY_PICKUP;
        if ($normalizedMethod === PaymentMethod::COD && ! $cashAtShop) {
            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key']))
                ->with('error', PaymentMethod::COD_DISABLED_MESSAGE)
                ->with('checkout_error_code', ShopException::COD_NOT_AVAILABLE);
        }

        $webOnlyMethod = in_array($normalizedMethod, PaymentMethod::WEB_CHECKOUT_VALUES, true);

        if (! $cashAtShop && ! $webOnlyMethod && ! in_array($normalizedMethod, PaymentMethod::APP_CHECKOUT_VALUES, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_method' => 'กรุณาเลือกวิธีชำระเงินที่รองรับ',
            ])->redirectTo(route('checkout.index'));
        }

        // 💳 บัตร/โอนธนาคาร: ส่งพัสดุเท่านั้น ไม่ร่วมคูปอง
        if ($webOnlyMethod && (in_array($request->input('delivery_method'), [Order::DELIVERY_EXPRESS, Order::DELIVERY_PICKUP], true) || filled($request->input('coupon_code')))) {
            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key']))
                ->with('error', 'ส่งของด่วน รับที่ร้าน และคูปองส่วนลด ใช้ได้เมื่อชำระด้วยกระเป๋าเงิน พร้อมเพย์ หรือ TPIX');
        }

        return $this->processWithShopCheckout($request, $normalizedMethod);
    }

    /**
     * ราคาต่อแถวของตะกร้าเว็บ (รวมราคาไลฟ์) — ตัวจัดสรรเดียวกับ ShopCartService::buildGroups
     *
     * @param  \Illuminate\Support\Collection<int, ShoppingCart>  $cartItems
     * @return array<int, array{unit_price: float, normal_price: float, is_live_price: bool, listing: ?\App\Models\LiveSessionProduct}> คีย์ = id แถวตะกร้า
     */
    private function liveLinePrices($cartItems): array
    {
        $carts = app(ShopCartService::class);
        $engine = app(PricingEngine::class);
        $lines = [];
        foreach ($cartItems as $item) {
            if ($item->product) {
                $lines[] = [
                    'key' => (int) $item->id,
                    'product' => $item->product,
                    'quantity' => (int) $item->quantity,
                    // ราคาออนไลน์คิดใหม่ที่ server (ค่าเริ่มต้นของหน้า = ส่งพัสดุ) — สูตรเดียวกับ buildGroups
                    'normal_price' => $carts->unitPriceForChannel($item->product, PricingEngine::CHANNEL_ONLINE, $engine),
                ];
            }
        }

        return app(LiveOfferService::class)->priceLines($lines, auth()->user());
    }

    /**
     * ยอดรวมสินค้าจากราคาต่อแถว (แถวที่ไม่มีราคาจากตัวจัดสรร = ราคาปกติ × จำนวน)
     *
     * @param  \Illuminate\Support\Collection<int, ShoppingCart>  $cartItems
     * @param  array<int, array{unit_price: float}>  $livePrices
     */
    private function liveAwareSubtotal($cartItems, array $livePrices): float
    {
        $sum = 0.0;
        foreach ($cartItems as $item) {
            $unit = $livePrices[(int) $item->id]['unit_price'] ?? (float) ($item->product->price ?? 0);
            $sum += $unit * (int) $item->quantity;
        }

        return round($sum, 2);
    }

    /**
     * Show payment page
     */
    public function payment($orderId)
    {
        $order = Order::with(['items.product', 'shippingAddress', 'paymentTransaction'])
            ->where('id', $orderId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // Check if order is already paid
        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order->id);
        }

        // 🔒 (2026-12-22) ออเดอร์ที่ยกเลิก/คืนเงินแล้วห้ามแสดงปุ่มจ่าย
        if (in_array($order->status, ['cancelled', 'refunded'], true)) {
            return $this->redirectClosedOrder($order);
        }

        // 🧾 แนบสลิปไว้แล้วรอตรวจ → หน้าผลตรวจ (ห้ามออกยอดใหม่ให้โอนซ้ำ)
        if ($this->paymentGateways()->orderSlipBill($order, true)) {
            return redirect()->route('checkout.slip', $order->id);
        }

        // 🪙 TPIX → หน้าจ่ายเหรียญ (ใช้ใบที่ยังเปิดอยู่ หรือออกใบใหม่ตามราคาปัจจุบัน)
        if (PaymentMethod::normalize((string) $order->payment_method) === PaymentMethod::TPIX) {
            return $this->redirectToTpix($order);
        }

        // Get payment transaction
        $transaction = $order->paymentTransaction;

        // ถ้าไม่มี transaction แต่ order ยังรอชำระอยู่ → สร้าง transaction ใหม่
        if (! $transaction) {
            if ($order->canRetryPayment()) {
                if ($soldOut = $order->paymentStockProblem()) {
                    return redirect()->route('orders.show', $order->id)->with('error', $soldOut);
                }

                $transaction = $this->paymentService->createOrderPayment(
                    $order,
                    PaymentMethod::providerKey((string) $order->payment_method)
                );
            } else {
                return redirect()->route('orders.show', $order->id)
                    ->with('error', 'ไม่พบรายการชำระเงิน');
            }
        }

        // ถ้า transaction หมดอายุ หรือถูกปิดไปแล้ว → สร้าง transaction ใหม่อัตโนมัติ
        if ($transaction->isExpired() || in_array($transaction->status, ['failed', 'cancelled'], true)) {
            if ($order->canRetryPayment()) {
                if ($soldOut = $order->paymentStockProblem()) {
                    return redirect()->route('orders.show', $order->id)->with('error', $soldOut);
                }

                if (! in_array($transaction->status, ['failed', 'cancelled'], true)) {
                    $transaction->markAsFailed('หมดอายุ - สร้างรายการใหม่อัตโนมัติ');
                }

                // สร้าง transaction ใหม่
                $transaction = $this->paymentService->createOrderPayment(
                    $order,
                    PaymentMethod::providerKey((string) $order->payment_method)
                );
            } else {
                return redirect()->route('orders.show', $order->id)
                    ->with('error', 'รายการชำระเงินหมดอายุ กรุณาติดต่อเจ้าหน้าที่');
            }
        }

        $walletBalance = $this->personalBalance();
        $payMethods = $this->payableMethods($order);
        // โอนเข้าบัญชีของร้านโดยตรง = เงินไม่ผ่านกระเป๋า
        $throughWallet = array_values(array_filter($payMethods, fn (string $method) => DirectPaymentWallet::appliesTo($method, $transaction->store_id)));
        $lastSlipBill = $this->paymentGateways()->orderSlipBill($order);

        return view('shop.payment', compact('order', 'transaction', 'walletBalance', 'payMethods', 'throughWallet', 'lastSlipBill'));
    }

    /** ยอดในกระเป๋าส่วนตัว (ใบเดียวที่ใช้ซื้อของได้) */
    private function personalBalance(): float
    {
        return round((float) Wallet::personal()->where('user_id', auth()->id())->value('balance'), 2);
    }

    private function paymentGateways(): \App\Services\PaymentGatewayService
    {
        return app(\App\Services\PaymentGatewayService::class);
    }

    /**
     * ยอดนี้อยู่ในช่วงที่วิธีจ่ายรับไหม — ไม่ให้เลือกวิธีที่กดแล้วขึ้นว่า "ขั้นต่ำ 100 บาท"
     */
    private function withinAmountLimits(string $method, float $amount): bool
    {
        [$min, $max] = app(\App\Services\Shop\ShopCheckoutService::class)->paymentAmountLimits($method);

        return ($min === null || $amount >= $min) && ($max === null || $amount <= $max);
    }

    /**
     * วิธีจ่ายที่เปลี่ยนมาใช้กับออเดอร์นี้ได้ (กฎเดียวกับหน้าสั่งซื้อ) — กระเป๋าเงินขึ้นก่อนเสมอ
     *
     * บัตร/โอนธนาคาร = ส่งพัสดุเท่านั้น ไม่ร่วมคูปอง · วิธีที่ออเดอร์เลือกไว้เดิมอยู่ในรายการเสมอ
     *
     * @return array<int, string>
     */
    private function payableMethods(Order $order): array
    {
        $open = collect($this->paymentService->getAvailablePaymentMethods())
            ->filter(fn ($m) => $m['enabled'] ?? false)
            ->map(fn ($m) => PaymentMethod::normalize((string) ($m['id'] ?? '')))
            ->all();
        $parcelWithoutCoupon = ! $order->isRiderDelivery() && ! Order::usesPickupCode($order->delivery_method)
            && $order->shipping_address_id && (float) $order->discount_amount <= 0;

        $methods = array_filter(
            [PaymentMethod::WALLET, PaymentMethod::PROMPTPAY, PaymentMethod::BANK_TRANSFER, PaymentMethod::CREDIT_CARD],
            fn (string $method) => in_array($method, $open, true)
                && ($parcelWithoutCoupon || ! in_array($method, PaymentMethod::WEB_CHECKOUT_VALUES, true))
                && $this->withinAmountLimits($method, (float) $order->total_amount)
        );

        return array_values(array_unique([...$methods, PaymentMethod::normalize((string) $order->payment_method)]));
    }

    /**
     * Process payment
     */
    public function processPayment(Request $request, $orderId)
    {
        $order = Order::with('paymentTransaction')
            ->where('id', $orderId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // Check if order is already paid
        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order->id);
        }

        // 🔒 (2026-12-22) แท็บเก่าที่ค้างอยู่กดจ่ายออเดอร์ที่ยกเลิกแล้วไม่ได้
        if (in_array($order->status, ['cancelled', 'refunded'], true)) {
            return $this->redirectClosedOrder($order);
        }

        // 🧾 แนบสลิปไว้แล้วรอตรวจ → ไม่ให้จ่ายซ้ำจากแท็บเก่า
        if ($this->paymentGateways()->orderSlipBill($order, true)) {
            return redirect()->route('checkout.slip', $order->id);
        }

        $transaction = $order->paymentTransaction;

        if (! $transaction) {
            return back()->with('error', 'ไม่พบรายการชำระเงิน');
        }

        // 📦 ของหมดระหว่างที่ยังไม่จ่าย → ไม่พาไปจ่ายเงินซื้อของที่ไม่มี
        if ($order->canRetryPayment() && ($soldOut = $order->paymentStockProblem())) {
            return redirect()->route('orders.show', $order->id)->with('error', $soldOut);
        }

        // 🔁 (2026-12-29) เปลี่ยนวิธีจ่ายจากหน้านี้ได้เลย ไม่ต้องยกเลิกแล้วสั่งใหม่
        $chosen = PaymentMethod::normalize((string) $request->input('payment_method', ''));
        if ($chosen && $chosen !== PaymentMethod::normalize((string) $order->payment_method)) {
            if (! $order->canRetryPayment() || ! in_array($chosen, $this->payableMethods($order), true)) {
                return redirect()->route('checkout.payment', $order->id)->with('error', 'วิธีชำระเงินนี้ใช้กับคำสั่งซื้อนี้ไม่ได้ กรุณาเลือกวิธีอื่น');
            }
            // เงินไม่พอ = ยังไม่แตะบิลเดิม (QR ที่เปิดค้างอยู่ยังจ่ายได้)
            if ($chosen === PaymentMethod::WALLET && $this->personalBalance() + 0.0001 < (float) $order->total_amount) {
                return redirect()->route('checkout.payment', $order->id)->with('error', 'ยอดเงินในกระเป๋าไม่พอ กรุณาเติมเงินก่อนชำระ');
            }

            $order->suppressStatusNotification = true;
            $order->update(['payment_method' => $chosen]);
            $transaction = $this->paymentService->createOrderPayment($order, PaymentMethod::providerKey($chosen));
        }

        // 💳 บัตรเครดิต/เดบิต → ใช้ Stripe Checkout (บัญชีเดียวกับดูดวง)
        //    redirect ไปหน้าจ่ายของ Stripe (hosted, PCI-safe) แล้วกลับมาที่ stripe.return
        if ($order->payment_method === 'credit_card') {
            // บิลหมดเวลา/ถูกปิดแล้ว → กลับไปหน้าชำระเงินซึ่งออกบิลใหม่ให้
            if ($transaction->isExpired() || ! in_array($transaction->status, ['pending', 'processing'], true)) {
                return redirect()->route('checkout.payment', $order->id)
                    ->with('info', 'รายการชำระเงินเดิมหมดเวลาแล้ว ระบบออกรายการใหม่ให้ กรุณากดชำระอีกครั้ง');
            }

            $stripe = app(OrderStripeService::class);

            if (! $stripe->isEnabled()) {
                return back()->with('error', 'การชำระด้วยบัตรยังไม่พร้อมใช้งาน กรุณาเลือกวิธีชำระเงินอื่น');
            }

            $session = $stripe->createCheckoutSession($order, $transaction);

            if (! ($session['success'] ?? false)) {
                return back()->with('error', $session['error'] ?? 'ไม่สามารถเริ่มการชำระด้วยบัตรได้ กรุณาลองใหม่');
            }

            return redirect()->away($session['url']);
        }

        // Process payment based on method
        try {
            $result = $this->paymentService->processPayment($transaction, $request->all());

            if ($result['success']) {
                // If payment completed immediately (e.g., wallet)
                if ($result['transaction']->status === 'completed') {
                    // Process cashback
                    if ($order->cashback_amount > 0) {
                        try {
                            $this->cashbackService->processOrderCashback($order);
                        } catch (\Exception $e) {
                            \Log::error('Failed to process cashback: '.$e->getMessage());
                        }
                    }

                    // ✅ ถ้าเป็น Wallet Topup Package - เพิ่มยอดเข้า Wallet
                    $this->processWalletTopupIfApplicable($order);

                    return redirect()->route('checkout.success', $order->id)
                        ->with('success', 'ชำระเงินสำเร็จ');
                }

                // For async payments (PromptPay, Bank Transfer, etc.)
                // ใช้ Post/Redirect/Get pattern เพื่อป้องกันการ POST ซ้ำเมื่อ refresh
                // ทศนิยมจะไม่เปลี่ยนเมื่อ refresh เพราะไม่สร้าง transaction ใหม่
                return redirect()->route('checkout.processing', $order->id);
            }

            return back()->with('error', $result['message'] ?? 'การชำระเงินล้มเหลว');

        } catch (\Exception $e) {
            \Log::error('Payment processing failed: '.$e->getMessage());

            // ไม่ส่งข้อความ exception ดิบให้ลูกค้า (อาจมีรายละเอียดระบบ/SQL) — บันทึก log แล้วแจ้งข้อความไทย
            return back()->with('error', 'ไม่สามารถดำเนินการชำระเงินได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * ออเดอร์ที่จ่ายไม่ได้แล้ว → หน้ารายละเอียดออเดอร์ พร้อมบอกเหตุผล
     */
    private function redirectClosedOrder(Order $order)
    {
        return redirect()->route('orders.show', $order->id)
            ->with('error', in_array($order->status, ['cancelled', 'refunded'], true)
                ? 'คำสั่งซื้อนี้ถูกยกเลิกไปแล้ว ชำระเงินไม่ได้'
                : 'คำสั่งซื้อนี้ไม่ได้รอชำระเงินแล้ว');
    }

    /**
     * 🪙 ออเดอร์ที่เลือกจ่าย TPIX → หน้าจ่ายเหรียญ
     */
    private function redirectToTpix(Order $order)
    {
        $result = app(\App\Services\TpixPay\TpixPaymentService::class)->openQuoteForOrder($order, 'web');

        return $result['reference']
            ? redirect()->route('tpix-pay.show', $result['reference'])
            : redirect()->route('orders.show', $order->id)->with('error', $result['error']);
    }

    /**
     * Show payment processing page (GET - for PRG pattern)
     * ใช้ข้อมูล transaction ที่สร้างไว้แล้ว ไม่สร้างทศนิยมใหม่
     * เมื่อ refresh หน้า ยอดทศนิยมจะเหมือนเดิม
     */
    public function paymentProcessing($orderId)
    {
        $order = Order::with(['items.product', 'shippingAddress', 'paymentTransaction'])
            ->where('id', $orderId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // ถ้าชำระแล้ว → redirect ไปหน้า success
        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order->id);
        }

        // 🔒 (2026-12-22) ยกเลิกไปแล้ว → ห้ามแสดง QR/ยอดโอนค้างไว้ให้จ่ายต่อ
        if (in_array($order->status, ['cancelled', 'refunded'], true)) {
            return $this->redirectClosedOrder($order);
        }

        // 🧾 แนบสลิปไว้แล้วรอตรวจ → หน้าผลตรวจ (ห้ามออกยอดใหม่ให้โอนซ้ำ)
        if ($this->paymentGateways()->orderSlipBill($order, true)) {
            return redirect()->route('checkout.slip', $order->id);
        }

        // 🪙 TPIX มีหน้าจ่ายของตัวเอง
        if (PaymentMethod::normalize((string) $order->payment_method) === PaymentMethod::TPIX) {
            return $this->redirectToTpix($order);
        }

        $transaction = $order->paymentTransaction;

        if (! $transaction) {
            return redirect()->route('orders.show', $order->id)
                ->with('error', 'ไม่พบรายการชำระเงิน');
        }

        // ถ้า transaction หมดอายุ หรือถูกปิดไปแล้ว → สร้างใหม่อัตโนมัติ (ห้ามโชว์ QR ของบิลที่ปิดแล้ว)
        if ($transaction->isExpired() || in_array($transaction->status, ['failed', 'cancelled'], true)) {
            if ($order->canRetryPayment()) {
                if ($soldOut = $order->paymentStockProblem()) {
                    return redirect()->route('orders.show', $order->id)->with('error', $soldOut);
                }

                if (! in_array($transaction->status, ['failed', 'cancelled'], true)) {
                    $transaction->markAsFailed('หมดอายุ - สร้างรายการใหม่อัตโนมัติ');
                }
                $transaction = $this->paymentService->createOrderPayment(
                    $order,
                    PaymentMethod::providerKey((string) $order->payment_method)
                );
                // Process payment ใหม่เพื่อสร้าง unique amount + QR Code
                $result = $this->paymentService->processPayment($transaction, []);
                // ออกบิลใหม่ไม่ได้ (เช่นยอดเกินเพดานของช่องทาง) → บอกเหตุผล ห้ามแสดง QR ของบิลที่ใช้ไม่ได้
                if (! $result['success']) {
                    // แสดงเฉพาะข้อความไทยที่ระบบเขียนเอง (ข้อความ exception ดิบอาจมีรายละเอียดระบบ/SQL)
                    $reason = (string) ($result['message'] ?? '');

                    return redirect()->route('orders.show', $order->id)->with('error', 'ออกรายการชำระเงินใหม่ไม่สำเร็จ '
                        .(preg_match('/^\p{Thai}/u', $reason) ? $reason : 'กรุณาลองใหม่อีกครั้งหรือติดต่อเจ้าหน้าที่'));
                }
                $transaction = $result['transaction'];
            } else {
                return redirect()->route('orders.show', $order->id)
                    ->with('error', 'รายการชำระเงินหมดอายุ กรุณาติดต่อเจ้าหน้าที่');
            }
        }

        // ⚡ Backward compatibility: ถ้า transaction ยังไม่มี unique amount (สร้างก่อน fix)
        // ให้สร้าง unique amount ให้ทันที (เฉพาะ promptpay/bank_transfer)
        if (in_array($transaction->payment_method, ['promptpay', 'bank_transfer'])) {
            $metadata = $transaction->metadata ?? [];
            if (empty($metadata['unique_amount_id']) && config('smschecker.enabled', true)) {
                \Log::info('SMS Checker: Transaction #'.$transaction->id.' ยังไม่มี unique amount - กำลังสร้างให้');
                try {
                    $uniqueAmount = UniquePaymentAmount::generate(
                        $transaction->amount,
                        $transaction->id,
                        $transaction->type ?? 'order',
                        config('smschecker.unique_amount_expiry', 60)
                    );

                    if ($uniqueAmount) {
                        $metadata['original_amount'] = $transaction->amount;
                        $metadata['unique_amount_id'] = $uniqueAmount->id;
                        $metadata['decimal_suffix'] = $uniqueAmount->decimal_suffix;

                        $transaction->update([
                            'amount' => $uniqueAmount->unique_amount,
                            'metadata' => $metadata,
                        ]);

                        $transaction = $transaction->fresh();

                        \Log::info('SMS Checker: สร้าง unique amount สำเร็จ (backward compat)', [
                            'transaction_id' => $transaction->id,
                            'original_amount' => $metadata['original_amount'],
                            'unique_amount' => $uniqueAmount->unique_amount,
                            'suffix' => $uniqueAmount->decimal_suffix,
                        ]);
                    }
                } catch (\Exception $e) {
                    \Log::error('SMS Checker: backward compat unique amount failed: '.$e->getMessage());
                }
            }
        }

        // สร้าง paymentData จาก transaction ที่มีอยู่แล้ว (ไม่สร้างใหม่)
        $paymentData = [
            'qr_code' => $transaction->promptpay_qr_code,
            'qr_code_image' => $transaction->promptpay_qr_code,
            'ref_no' => $transaction->promptpay_ref_no,
            'gateway' => $transaction->gateway,
            'gateway_transaction_id' => $transaction->gateway_transaction_id,
        ];

        // ดึงข้อมูล PromptPay account สำหรับแสดงในหน้าชำระเงิน
        $promptpayInfo = [];
        if ($order->payment_method === 'promptpay') {
            try {
                $promptpayProvider = app(PromptPayProvider::class);
                $promptpayInfo = $promptpayProvider->getAccountInfo();

                // ✅ ถ้ายังไม่มี QR image (transaction เก่าที่สร้างก่อน fix) → สร้างใหม่ทันที
                if (empty($paymentData['qr_code_image']) || ! str_starts_with($paymentData['qr_code_image'] ?? '', 'data:image/')) {
                    $qrImage = $promptpayProvider->generateQrDataUri((float) $transaction->amount);
                    if (! empty($qrImage)) {
                        $paymentData['qr_code'] = $qrImage;
                        $paymentData['qr_code_image'] = $qrImage;

                        // บันทึกลง DB เพื่อไม่ต้องสร้างใหม่ทุกครั้ง
                        $transaction->update(['promptpay_qr_code' => $qrImage]);
                    }
                }
            } catch (\Exception $e) {
                \Log::warning('PromptPay info loading failed: '.$e->getMessage());
            }
        }

        return view('shop.payment-processing', [
            'order' => $order,
            'transaction' => $transaction,
            'paymentData' => $paymentData,
            'promptpayInfo' => $promptpayInfo,
        ]);
    }

    /**
     * 💳 กลับมาจากหน้าจ่ายบัตรของ Stripe (success_url)
     * ยืนยันการจ่ายแบบ synchronous (retrieve session) แล้ว complete order ทันที
     */
    public function stripeReturn(Request $request, $orderId)
    {
        $order = Order::where('id', $orderId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order->id)->with('success', 'ชำระเงินสำเร็จ');
        }

        $sessionId = $request->query('session_id');
        $cardCharged = false;
        $cardReturned = false;
        if ($sessionId) {
            try {
                $stripe = app(OrderStripeService::class);
                $session = $stripe->retrieveSession($sessionId);

                // ตรวจว่า session นี้เป็นของออเดอร์นี้จริง ก่อน complete (กันสลับ)
                if ($session && (string) ($session['metadata']['order_id'] ?? '') === (string) $order->id) {
                    $stripe->completeOrderFromSession($session);

                    // เงินก้อนของหน้าจ่ายนี้ถูกคืนเข้ากระเป๋าแล้วจริงไหม (ไม่ดูแค่ว่าออเดอร์เคยมีเงินคืน)
                    $cardCharged = ($session['payment_status'] ?? null) === 'paid';
                    $cardReturned = $cardCharged && filled($session['payment_intent'] ?? null)
                        && PaymentTransaction::whereKey((int) ($session['metadata']['transaction_id'] ?? 0))
                            ->where('order_id', $order->id)
                            ->where('status', 'refunded')
                            ->where('metadata->stripe_payment_intent_id', $session['payment_intent'])
                            ->exists();
                }
            } catch (\Exception $e) {
                \Log::error('Stripe return verify failed: '.$e->getMessage());
            }
        }

        $order->refresh();

        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order->id)->with('success', 'ชำระเงินสำเร็จ');
        }

        // 💳 (2026-12-22) จ่ายบัตรหลังออเดอร์ถูกยกเลิก → เงินคืนเข้ากระเป๋าแล้ว ห้ามบอกว่า "กำลังตรวจสอบ"
        if (in_array($order->status, ['cancelled', 'refunded'], true)) {
            return redirect()->route('orders.show', $order->id)
                ->with('info', match (true) {
                    $cardReturned => 'คำสั่งซื้อนี้ถูกยกเลิกไปแล้ว ระบบคืนเงินที่จ่ายด้วยบัตรเข้ากระเป๋าเงินของคุณให้เต็มจำนวน',
                    $cardCharged => 'คำสั่งซื้อนี้ถูกยกเลิกไปแล้ว แต่มีเงินจากบัตรเข้ามา เจ้าหน้าที่ได้รับแจ้งแล้วและจะตรวจสอบเพื่อคืนเงินให้คุณ',
                    default => 'คำสั่งซื้อนี้ถูกยกเลิกไปแล้ว ถ้าบัตรถูกตัดเงิน ระบบจะตรวจพบภายในไม่กี่นาทีและแจ้งให้คุณทราบ',
                });
        }

        // ยังไม่ยืนยัน (async / ปิดแท็บ) → ระบบ webhook+poll จะตามอัปเดตให้
        return redirect()->route('orders.show', $order->id)
            ->with('info', 'ระบบกำลังตรวจสอบการชำระเงิน สถานะจะอัปเดตให้อัตโนมัติเมื่อยืนยันสำเร็จ');
    }

    /**
     * 💳 ยกเลิกการจ่ายบัตร (cancel_url) → กลับมาหน้าชำระเงิน
     */
    public function stripeCancel(Request $request, $orderId)
    {
        $order = Order::where('id', $orderId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        if (! $order->canRetryPayment()) {
            return $order->payment_status === 'paid'
                ? redirect()->route('checkout.success', $order->id)
                : $this->redirectClosedOrder($order);
        }

        return redirect()->route('checkout.payment', $order->id)
            ->with('error', 'ยกเลิกการชำระด้วยบัตรแล้ว — ลองใหม่อีกครั้ง หรือเลือกวิธีชำระเงินอื่นได้');
    }

    /**
     * Show order success page
     */
    public function success($orderId)
    {
        $order = Order::with(['items.product', 'shippingAddress'])
            ->where('id', $orderId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // ออเดอร์ที่ยกเลิก/คืนเงินไปแล้ว ห้ามขึ้น "สั่งซื้อสำเร็จ" (เปิดหน้าเดิมซ้ำ/บุ๊กมาร์กไว้)
        if ($this->isClosedOrder($order)) {
            return redirect()->route('orders.show', $order->id)->with('info', 'คำสั่งซื้อนี้ถูกยกเลิกไปแล้ว');
        }

        // 👛 เงินเข้ากระเป๋าก่อนแล้วค่อยหัก → บอกให้เห็นว่าเข้าเท่าไร หักเท่าไร เหลือเท่าไร
        $walletFlow = PaymentTransaction::where('order_id', $order->id)
            ->where('type', 'order_payment')
            ->where('status', 'completed')
            ->latest('id')
            ->first()?->metadata['wallet_flow'] ?? null;

        return view('shop.order-success', compact('order', 'walletFlow'));
    }

    /**
     * 🧾 (2026-12-29) หน้าแนบสลิปของออเดอร์ และผลตรวจ
     *
     * ใช้เมื่อโอนแล้วระบบยังไม่เห็นเงินเข้า · ออเดอร์ที่หมดเวลา/ถูกยกเลิกไปแล้วก็แนบได้ เงินเข้ากระเป๋าลูกค้า
     */
    public function slip($orderId)
    {
        $order = Order::where('id', $orderId)->where('user_id', auth()->id())->firstOrFail();
        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order->id);
        }

        $slipBill = $this->paymentGateways()->orderSlipBill($order);
        $reviewing = $slipBill && in_array($slipBill->status, ['pending', 'processing'], true);
        $bills = $reviewing ? collect() : $this->paymentGateways()->orderBillsForSlip($order);

        if (! $slipBill && $bills->isEmpty()) {
            return redirect()->route('orders.show', $order->id)
                ->with('error', 'คำสั่งซื้อนี้ไม่มีรายการโอนที่แนบสลิปได้ ถ้าโอนแล้ว กรุณาแจ้งฝ่ายสนับสนุนพร้อมสลิป');
        }

        return view('shop.payment-slip', compact('order', 'slipBill', 'reviewing', 'bills'));
    }

    /**
     * รับสลิปของออเดอร์ → เข้าคิวตรวจชุดเดียวกับสลิปเติมเงิน
     */
    public function attachSlip(Request $request, $orderId)
    {
        $order = Order::where('id', $orderId)->where('user_id', auth()->id())->firstOrFail();

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'slip' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
            'bill' => ['nullable', 'string', 'max:100'],
        ], [
            'slip.required' => 'กรุณาเลือกรูปสลิป',
            'slip.uploaded' => 'อัปโหลดรูปไม่สำเร็จ รูปต้องไม่เกิน 5MB',
            'slip.image' => 'ไฟล์สลิปต้องเป็นรูปภาพ',
            'slip.mimes' => 'รองรับเฉพาะรูป JPG หรือ PNG',
            'slip.max' => 'รูปสลิปต้องไม่เกิน 5MB',
        ]);
        if ($validator->fails()) {
            return redirect()->route('checkout.slip', $order->id)->withErrors($validator)->withInput($request->only('bill'));
        }

        try {
            $this->paymentGateways()->attachSlipToOrder($order, $request->file('slip'), $request->input('bill'));
        } catch (\Exception $e) {
            // เงินเข้าเองระหว่างที่ลูกค้ากำลังเลือกรูป = ข่าวดี ไม่ใช่ข้อผิดพลาด
            return $order->fresh()->payment_status === 'paid'
                ? redirect()->route('checkout.success', $order->id)->with('success', 'ได้รับเงินแล้ว ไม่ต้องแนบสลิป')
                : redirect()->route('checkout.slip', $order->id)->with('error', $e->getMessage());
        }

        return redirect()->route('checkout.slip', $order->id);
    }

    /**
     * คำนวณ PV ที่ลูกค้าจะได้รับ
     *
     * @param  \Illuminate\Support\Collection  $cartItems
     */
    /**
     * PV ที่จะได้จากตะกร้านี้ — ใช้ตัวอ่าน PV เดียวกับตอนสร้างออเดอร์ (คะแนนต่อชิ้น ไม่ใช่ % ของราคา)
     */
    private function calculatePvPreview($cartItems): array
    {
        $totalPv = 0;
        $breakdown = [];

        foreach ($cartItems as $item) {
            $product = $item->product;
            $quantity = $item->quantity;

            $perUnit = (float) (app(\App\Services\Pricing\PricingEngine::class)->pvInfoForProduct($product)['pv'] ?? 0);

            if ($perUnit > 0) {
                $itemTotal = $product->price * $quantity;
                $itemPv = $perUnit * $quantity;
                $totalPv += $itemPv;

                $breakdown[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'item_total' => $itemTotal,
                    'quantity' => $quantity,
                    'total_pv' => round($itemPv, 2),
                ];
            }
        }

        return [
            'total_pv' => round($totalPv, 2),
            'breakdown' => $breakdown,
        ];
    }

    /**
     * คำนวณค่าจัดส่ง (Fallback สำหรับกรณีที่ไม่มี cart items)
     *
     * @param  float  $subtotal  ยอดรวมสินค้า
     * @return float ค่าจัดส่ง
     */
    private function calculateShippingFee($subtotal)
    {
        // ใช้ค่าเริ่มต้นจาก ShippingService
        if ($subtotal >= ShippingService::DEFAULT_FREE_SHIPPING_THRESHOLD) {
            return 0;
        }

        return ShippingService::DEFAULT_SHIPPING_FEE;
    }

    /**
     * ประมวลผล Wallet Topup Package (เพิ่มยอดเข้า Wallet)
     */
    private function processWalletTopupIfApplicable(Order $order): void
    {
        try {
            // กติกาเงิน (กันเติมซ้ำ/ประเภทรายการ/ยอดที่จ่ายจริง) อยู่ที่ service เดียว
            app(WalletTopupPackageService::class)->creditForOrder($order);
        } catch (\Throwable $e) {
            // ออเดอร์จ่ายสำเร็จแล้ว ไม่ทำให้หน้าชำระเงินล้ม — แต่ต้องดังพอให้ตามแก้ (ลูกค้าจ่ายแล้วเงินยังไม่เข้า)
            \Log::critical('[Wallet Topup] ลูกค้าจ่ายแล้วแต่เติมเงินเข้ากระเป๋าไม่สำเร็จ', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
