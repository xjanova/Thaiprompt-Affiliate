<?php

namespace App\Http\Controllers;

use App\Exceptions\ShopException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\ShippingAddress;
use App\Models\ShoppingCart;
use App\Models\UniquePaymentAmount;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CashbackService;
use App\Services\Ekyc\EkycGate;
use App\Services\Live\LiveOfferService;
use App\Services\Payment\OrderStripeService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PromptPayProvider;
use App\Services\Pricing\PricingEngine;
use App\Services\ShippingService;
use App\Services\Shop\ShopCartService;
use App\Services\Shop\ShopCheckoutService;
use App\Services\Shop\ShopOrderNotifier;
use App\Services\Shop\WebCartLines;
use App\Services\Wallet\WalletTopupPackageService;
use App\Services\WalletService;
use App\Support\Shop\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CheckoutController extends Controller
{
    /**
     * กุญแจล็อก "ผู้ใช้คนนี้กำลังสั่งซื้ออยู่" — ต้องตรงกับที่ ShopCheckoutService::checkout() ใช้
     * (ทุกเส้นทาง checkout ถือล็อกเดียวกัน ผู้ใช้คนเดียวสั่งซ้อนกันไม่ได้)
     */
    private const USER_CHECKOUT_LOCK = 'shop:checkout:user:';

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
        // 🪪 ยังไม่ยืนยันตัวตน → แสดงแถบ "ยืนยันตัวตนในแอป" ตั้งแต่เปิดหน้า (กดสั่งซื้อจะถูกกันที่ process)
        if (EkycGate::buyerBlocked(auth()->user())) {
            session()->now(EkycGate::FLASH_KEY, true);
        }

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
            $shippingFee = $shippingResult['total_shipping'];
        }
        // ยอดสำรองก่อนได้ใบเสนอราคา (หน้าเว็บโหลด quote จริงทับอีกที) — รวม VAT ผู้ซื้อแล้ว
        $vatBase = round((float) $subtotal + (float) $shippingFee, 2);
        $total = round($vatBase + app(PricingEngine::class)->buyerVat($vatBase), 2);

        // Calculate cashback preview (ฐานก่อน VAT — VAT เป็นภาษีนำส่ง ไม่ใช่ยอดซื้อ)
        $cashbackPreview = $this->cashbackService->getCashbackPreview($cartItems, $vatBase);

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
        $wallet = Wallet::where('user_id', auth()->id())->first();
        $walletBalance = $wallet ? $wallet->balance : 0;

        // 🛵 (2026-09-26) ส่งด้วยไรเดอร์ / เก็บเงินปลายทาง / คูปอง — คิดด้วยกฎชุดเดียวกับแอป (ShopCartService)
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
            'delivery_method' => ['nullable', 'in:parcel,rider,pickup'],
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
     * ปักหมุดตำแหน่งให้ที่อยู่จัดส่ง (JSON) — ต้องมีพิกัดก่อนเลือกส่งด้วยไรเดอร์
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
     * สั่งซื้อด้วยกฎเดียวกับแอป (กระเป๋าเงิน / พร้อมเพย์ / TPIX — ไม่มีเก็บเงินปลายทางแล้ว)
     *
     * - แยกออเดอร์ตามร้าน · ส่งด้วยไรเดอร์ (ต้องปักหมุดที่อยู่) · คูปองตรวจกับตารางจริง
     * - กระเป๋าเงิน = หักเงินทันทีใน transaction เดียวกับการสร้างออเดอร์
     * - idempotency_key จากฟอร์ม (สร้างใหม่ทุกครั้งที่เปิดหน้า) กันกดส่งซ้ำ
     */
    private function processWithShopCheckout(Request $request, string $paymentMethod)
    {
        $validated = $request->validate([
            'shipping_address_id' => ['nullable', 'integer'],
            'delivery_method' => ['nullable', 'in:parcel,rider,pickup'],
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
            default => redirect()->route('checkout.processing', $firstOrderId)
                ->with('success', 'สร้างคำสั่งซื้อแล้ว กรุณาสแกน QR เพื่อชำระเงิน'.$splitNote),
        };
    }

    /**
     * Process checkout and create order
     */
    public function process(Request $request)
    {
        // 🪪 (2026-10-13) ผู้ซื้อต้องยืนยันตัวตน (AI eKYC ในแอป) ก่อนสั่งซื้อทุกช่องทาง — ครอบทั้งเส้นแอป (กระเป๋า/พร้อมเพย์/COD)
        //    และเส้นเดิม (บัตรเครดิต/โอนธนาคาร) · ShopCheckoutService กันซ้ำอีกชั้น
        if (EkycGate::buyerBlocked($request->user())) {
            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key']))
                ->with('error', EkycGate::buyerWebMessage())
                ->with(EkycGate::FLASH_KEY, true);
        }

        // 🛵 (2026-09-26) กระเป๋าเงิน / พร้อมเพย์ / TPIX → เส้นทางเดียวกับแอป (ไรเดอร์ + คูปอง + แยกออเดอร์ตามร้าน)
        //    บัตรเครดิต / โอนธนาคาร ยังใช้เส้นทางเดิมด้านล่าง (ส่งพัสดุเท่านั้น ไม่มีคูปอง)
        $normalizedMethod = PaymentMethod::normalize((string) $request->input('payment_method', ''));

        // 🚫 (2026-12-17) ยกเลิกเก็บเงินปลายทางทุกช่องทาง — ผู้ซื้อต้องเติมเงินเข้ากระเป๋าก่อนสั่ง
        if ($normalizedMethod === PaymentMethod::COD) {
            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key']))
                ->with('error', PaymentMethod::COD_DISABLED_MESSAGE)
                ->with('checkout_error_code', ShopException::COD_NOT_AVAILABLE);
        }

        if ($normalizedMethod !== null && in_array($normalizedMethod, PaymentMethod::APP_CHECKOUT_VALUES, true)) {
            return $this->processWithShopCheckout($request, $normalizedMethod);
        }

        $cartItems = ShoppingCart::with(['product.seller'])
            ->where('user_id', auth()->id())
            ->get();

        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'ตะกร้าสินค้าของคุณว่างเปล่า');
        }

        if (in_array($request->input('delivery_method'), ['rider', 'pickup'], true) || filled($request->input('coupon_code'))) {
            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key']))
                ->with('error', 'ส่งด้วยไรเดอร์ รับที่ร้าน และคูปองส่วนลด ใช้ได้เมื่อชำระด้วยกระเป๋าเงิน พร้อมเพย์ หรือ TPIX');
        }

        // ✅ ตรวจสอบว่ามีสินค้าที่ต้องส่งหรือไม่
        $hasPhysicalProducts = $cartItems->contains(function ($item) {
            return ! $item->product->is_virtual;
        });

        // ✅ Validation: shipping_address_id required เฉพาะเมื่อมีสินค้าที่ต้องส่ง
        // 🚫 (2026-12-17) ไม่รับ cod / cash_on_delivery อีกแล้ว (ถูกปฏิเสธตั้งแต่ต้นเมธอด — กันซ้ำที่ validator อีกชั้น)
        $validationRules = [
            'payment_method' => 'required|in:wallet,promptpay,bank_transfer,credit_card,paysolutions',
            'customer_notes' => 'nullable|string|max:1000',
            'expected_total' => 'nullable|numeric|min:0|max:99999999',
        ];

        if ($hasPhysicalProducts) {
            $validationRules['shipping_address_id'] = [
                'required',
                \Illuminate\Validation\Rule::exists('shipping_addresses', 'id')
                    ->where('user_id', auth()->id())
                    ->whereNull('deleted_at'),
            ];
        }

        $request->validate($validationRules);

        $paymentMethod = PaymentMethod::normalize($request->payment_method);

        // Check stock availability again
        foreach ($cartItems as $item) {
            if (! $item->isAvailable() || ! $item->hasEnoughStock()) {
                return redirect()->route('cart.index')->with('error', 'มีสินค้าบางรายการหมดสต็อกหรือไม่พร้อมจำหน่าย');
            }
        }

        // 🔒 (2026-12-17) ล็อกต่อผู้ใช้ตัวเดียวกับเส้นทางกระเป๋าเงิน/พร้อมเพย์/COD (ShopCheckoutService)
        //    เดิมเส้นทางนี้ไม่ถือล็อก → ผู้ซื้อคนเดียวส่งสองคำขอพร้อมกัน (สองแท็บ / แอป + เว็บ) คำขอที่สองเริ่ม transaction
        //    ก่อนคำขอแรก commit จึงไม่เห็นของที่เพิ่งสั่ง ได้ราคาไลฟ์เกินสิทธิ์ต่อคน และกดซ้ำได้ออเดอร์ซ้ำ
        $checkoutLock = Cache::lock(self::USER_CHECKOUT_LOCK.auth()->id(), 30);
        if (! $checkoutLock->get()) {
            return redirect()->route('checkout.index')
                ->withInput($request->except(['idempotency_key', 'expected_total']))
                ->with('error', 'กำลังดำเนินการสั่งซื้ออยู่ กรุณารอสักครู่')
                ->with('checkout_error_code', ShopException::CHECKOUT_IN_PROGRESS);
        }

        DB::beginTransaction();

        try {
            // 🏪 ร้านของออเดอร์ (เมื่อสินค้าทั้งหมดมาจากร้านเดียว) — ให้หน้าร้าน/สถิติร้านนับออเดอร์ได้ (SELLER-09)
            $storeIds = $cartItems->map(fn ($item) => $item->product->resolveStore()?->id)->unique()->values();
            $storeId = $storeIds->count() === 1 ? $storeIds->first() : null;

            // ✅ Get shipping address (เฉพาะสินค้าที่ต้องส่ง, ตรวจสอบ user_id ด้วย)
            $shippingAddress = $hasPhysicalProducts && $request->shipping_address_id
                ? ShippingAddress::where('user_id', auth()->id())
                    ->findOrFail($request->shipping_address_id)
                : null;

            // 🧾 (2026-12-17) ยอดของเส้นทางนี้ต้องเท่ากับที่หน้า /checkout แสดง (ใบเสนอราคาของ ShopCartService::quoteLines)
            //    เดิมคิดค่าส่ง + VAT รวมทั้งตะกร้าครั้งเดียว แต่หน้าเว็บคิดแยกร้าน → ตะกร้าหลายร้านถูกเก็บไม่ตรงกับที่เห็น
            //    (เกณฑ์ส่งฟรีตรวจคนละระดับ · VAT ปัดเศษคนละจุด) และด่าน expected_total ด้านล่างจะปฏิเสธวนไม่จบ
            //    → แบ่งกลุ่มตามร้านด้วยตัวเดียวกับหน้าเว็บ (ราคาต่อแถวรวมราคาไลฟ์ · ค่าส่งพัสดุต่อร้าน) แล้วคิด VAT ต่อร้าน
            //    สูตรเดียวกับ ShopCheckoutService แบบไม่มีคูปอง · ตะกร้าร้านเดียวได้ยอดเท่าเดิมทุกสตางค์ · ยังสร้างออเดอร์ใบเดียว
            $buyer = $request->user();
            $lines = app(WebCartLines::class)->forUser($buyer);

            // ต้องเป็นแถวชุดเดียวกับที่ตรวจสต็อกไว้ด้านบน (อีกแท็บแก้ตะกร้า หรือคำขอก่อนหน้าสั่งไปแล้ว = ให้ตรวจตะกร้าใหม่)
            $rowsChecked = $cartItems->mapWithKeys(fn ($item) => [(int) $item->id => max(1, (int) $item->quantity)])->all();
            $rowsNow = $lines->mapWithKeys(fn ($line) => [(int) $line->id => (int) $line->quantity])->all();
            ksort($rowsChecked);
            ksort($rowsNow);
            if ($rowsChecked !== $rowsNow || $lines->contains(fn ($line) => ! $line->product || $line->product->trashed())) {
                throw ShopException::make(
                    ShopException::CART_ITEM_NOT_FOUND,
                    'ตะกร้าสินค้ามีการเปลี่ยนแปลง กรุณาตรวจสอบแล้วสั่งซื้ออีกครั้ง',
                    409
                );
            }

            $groups = app(ShopCartService::class)->buildGroups($lines, $shippingAddress, Order::DELIVERY_PARCEL, $buyer);

            // Calculate totals — ต่อร้าน: (ยอดสินค้า + ค่าส่ง) แล้วบวก VAT ผู้ซื้อ (เจ้าของสั่ง 2026-12-16) · ออเดอร์ = ผลรวมทุกร้าน
            // ✅ Virtual products ไม่มีค่าส่ง (ShippingService คิดตามสินค้าของแต่ละร้าน)
            $pricingEngine = app(PricingEngine::class);
            $unitPrices = [];
            $lineChannels = [];
            $subtotal = 0.0;
            $shippingFee = 0.0;
            $buyerVat = 0.0;
            $total = 0.0;
            foreach ($groups as $group) {
                $taxable = round((float) $group['subtotal'] + (float) $group['shipping_fee'], 2);
                $groupVat = $pricingEngine->buyerVat($taxable);

                $subtotal += (float) $group['subtotal'];
                $shippingFee += (float) $group['shipping_fee'];
                $buyerVat += $groupVat;
                $total += round($taxable + $groupVat, 2);

                foreach ($group['lines'] as $line) {
                    $unitPrices[(int) $line['line_key']] = (float) $line['unit_price'];
                    $lineChannels[(int) $line['line_key']] = (string) ($group['price_channel'] ?? PricingEngine::CHANNEL_ONLINE);
                }
            }
            $subtotal = round($subtotal, 2);
            $shippingFee = round($shippingFee, 2);
            $buyerVat = round($buyerVat, 2);
            $total = round($total, 2);

            // ยอดที่ผู้ซื้อเห็นตอนกดยืนยัน (กติกาเดียวกับ ShopCheckoutService): คิดได้มากกว่านั้น = ไม่สร้างออเดอร์
            if ($request->filled('expected_total') && is_numeric($request->input('expected_total'))) {
                $expectedTotal = round(max(0.0, (float) $request->input('expected_total')), 2);
                if ($total > $expectedTotal + 0.004) {
                    throw ShopException::make(
                        ShopException::PRICE_CHANGED,
                        'ยอดชำระเปลี่ยนเป็น ฿'.number_format($total, 2).' (ยอดที่ยืนยันไว้ ฿'.number_format($expectedTotal, 2).')',
                        409,
                        ['total' => $total, 'expected_total' => $expectedTotal]
                    );
                }
            }

            // 🔴 ไลฟ์สด: จองโควตาราคาไลฟ์ในธุรกรรมนี้ (ล็อกแถว + ตรวจซ้ำ — ตัวเดียวกับ ShopCheckoutService)
            //    ราคาที่เพิ่งคิดใช้ไม่ได้แล้ว = ShopException PRICE_CHANGED · ล้มทีหลัง = rollback โควตากลับเอง
            $liveMap = app(LiveOfferService::class)->reserve($groups, $buyer);

            $platformCommission = 0;
            $sellerEarning = 0;

            // Calculate cashback (ใช้ getCashbackPreview เพราะยังไม่มี Order)
            // ⚠️ แก้ไข: calculateOrderCashback รับ Order object ไม่ใช่ cartItems
            $cashbackPreview = $this->cashbackService->getCashbackPreview($cartItems, round($total - $buyerVat, 2));
            $cashbackAmount = $cashbackPreview['total_cashback'];

            // Create order (don't decrease stock yet - will be done after payment)
            $order = Order::create([
                'user_id' => auth()->id(),
                'store_id' => $storeId,
                // ✅ Virtual products ไม่ต้องมี shipping address
                'shipping_address_id' => $shippingAddress ? $request->shipping_address_id : null,
                'status' => 'pending',
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'delivery_method' => Order::DELIVERY_PARCEL,
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'tax_amount' => $buyerVat,
                'vat_percentage' => $pricingEngine->buyerVatRate(),
                'total_amount' => $total,
                'cashback_amount' => $cashbackAmount,
                'cashback_processed' => false,
                'customer_notes' => $request->customer_notes,
                // ✅ Virtual products ไม่ต้องมี shipping address snapshot
                'shipping_address_snapshot' => $shippingAddress ? $shippingAddress->toSnapshot() : null,
            ]);

            // Create order items
            // 💰 (2026-09-25) GP/รายได้ร้าน ณ เวลาซื้อจาก PricingEngine (อัตรา GP ที่แอดมิน/แพ็กเกจกำหนด)
            //    ไม่ใช้ products.commission_rate ที่ผู้ขายกรอกเองอีกต่อไป
            $pricing = app(PricingEngine::class);
            foreach ($cartItems as $cartItem) {
                $product = $cartItem->product;
                // ราคาต่อหน่วยคิดใหม่ที่ server (buildGroups) · เส้นทางนี้ส่งพัสดุเท่านั้น = ช่องทางออนไลน์
                $snapshot = $pricing->itemSnapshot(
                    $product,
                    (int) $cartItem->quantity,
                    $unitPrices[(int) $cartItem->id],
                    $lineChannels[(int) $cartItem->id] ?? PricingEngine::CHANNEL_ONLINE
                );

                OrderItem::create(array_merge($snapshot, [
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'seller_id' => $product->seller_id ?? \App\Models\Product::getOfficialSellerId(),
                    'product_name' => $product->name,
                    'product_sku' => $product->sku ?: 'PRD-'.$product->id,
                    'product_image' => $product->main_image_url,
                    'product_attributes' => $cartItem->selected_attributes,
                    'status' => 'pending',
                    // 🔴 ไลฟ์สด: บรรทัดที่ได้ราคาไลฟ์ (ยกเลิกออเดอร์ → คืนโควตา)
                    'live_session_product_id' => $liveMap['items'][(int) $cartItem->id] ?? null,
                ]));

                $platformCommission += (float) $snapshot['commission_amount'];
                $sellerEarning += (float) $snapshot['seller_earning'];
            }

            // Update order commission
            $order->update([
                'platform_commission' => round($platformCommission, 2),
                'seller_earning' => round($sellerEarning, 2),
            ]);

            // 🔴 ไลฟ์สด: ออเดอร์นี้เกิดระหว่างไลฟ์ของร้าน (นับยอดขายต่อไลฟ์ — แบบเดียวกับ ShopCheckoutService)
            if ($liveMap['sessions'] !== []) {
                $order->forceFill(['live_session_id' => array_values($liveMap['sessions'])[0]])->save();
            }

            // Create payment transaction
            $paymentTransaction = $this->paymentService->createOrderPayment(
                $order,
                PaymentMethod::providerKey($paymentMethod)
            );

            // Clear cart
            ShoppingCart::where('user_id', auth()->id())->delete();

            DB::commit();

            // แจ้งผู้ซื้อ (กล่องแจ้งเตือน) + ร้าน (เมื่อออเดอร์พร้อมให้ร้านทำ: จ่ายแล้ว/COD)
            // ออเดอร์ที่รอชำระ ร้านจะได้แจ้งเตือนตอนระบบยืนยันเงินเข้า (Order::updated → ShopOrderNotifier)
            app(ShopOrderNotifier::class)->orderPlaced($order->fresh(['items']));

            // Redirect to payment page
            return redirect()->route('checkout.payment', $order->id);

        } catch (ShopException $e) {
            DB::rollBack();

            // ราคาเปลี่ยน → กลับหน้าชำระเงินให้เห็นยอดใหม่ก่อนกดอีกครั้ง (ไม่ส่ง expected_total เดิมกลับไป)
            if ($e->errorCode === ShopException::PRICE_CHANGED) {
                return redirect()->route('checkout.index')
                    ->withInput($request->except(['idempotency_key', 'expected_total']))
                    ->with('error', $e->getMessage())
                    ->with('checkout_error_code', $e->errorCode)
                    ->with('checkout_error_context', $e->context);
            }

            return redirect()->route('cart.index')->with('error', $e->getMessage());
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::error('Web checkout failed', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'ไม่สามารถสร้างคำสั่งซื้อได้ กรุณาลองใหม่อีกครั้ง');
        } finally {
            $checkoutLock->release();
        }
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

        // 🪙 TPIX → หน้าจ่ายเหรียญ (ใช้ใบที่ยังเปิดอยู่ หรือออกใบใหม่ตามราคาปัจจุบัน)
        if (PaymentMethod::normalize((string) $order->payment_method) === PaymentMethod::TPIX) {
            return $this->redirectToTpix($order);
        }

        // Get payment transaction
        $transaction = $order->paymentTransaction;

        // ถ้าไม่มี transaction แต่ order ยังรอชำระอยู่ → สร้าง transaction ใหม่
        if (! $transaction) {
            if ($order->canRetryPayment()) {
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

        // Get wallet balance if payment method is wallet
        $walletBalance = 0;
        if ($order->payment_method === 'wallet') {
            $wallet = Wallet::where('user_id', auth()->id())->first();
            $walletBalance = $wallet ? $wallet->balance : 0;
        }

        return view('shop.payment', compact('order', 'transaction', 'walletBalance'));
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

        $transaction = $order->paymentTransaction;

        if (! $transaction) {
            return back()->with('error', 'ไม่พบรายการชำระเงิน');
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

        // 🪙 TPIX มีหน้าจ่ายของตัวเอง
        if (PaymentMethod::normalize((string) $order->payment_method) === PaymentMethod::TPIX) {
            return $this->redirectToTpix($order);
        }

        $transaction = $order->paymentTransaction;

        if (! $transaction) {
            return redirect()->route('orders.show', $order->id)
                ->with('error', 'ไม่พบรายการชำระเงิน');
        }

        // ถ้า transaction หมดอายุ หรือ failed → สร้างใหม่อัตโนมัติ
        if ($transaction->isExpired() || $transaction->status === 'failed') {
            if ($order->canRetryPayment()) {
                if ($transaction->status !== 'failed') {
                    $transaction->markAsFailed('หมดอายุ - สร้างรายการใหม่อัตโนมัติ');
                }
                $transaction = $this->paymentService->createOrderPayment(
                    $order,
                    PaymentMethod::providerKey((string) $order->payment_method)
                );
                // Process payment ใหม่เพื่อสร้าง unique amount + QR Code
                $result = $this->paymentService->processPayment($transaction, []);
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

        return view('shop.order-success', compact('order'));
    }

    /**
     * คำนวณ PV ที่ลูกค้าจะได้รับ
     *
     * @param  \Illuminate\Support\Collection  $cartItems
     */
    /**
     * แก้ Bug PV-3: ใช้สูตรเดียวกับ OrderDistributionService.calculateTotalPvFromOrder()
     * pv_value เป็น percentage (เช่น 10 = 10% ของราคาสินค้า)
     * ไม่ fallback ใช้ price เพราะสินค้าที่ไม่มี PV = ไม่มี commission
     */
    private function calculatePvPreview($cartItems): array
    {
        $totalPv = 0;
        $breakdown = [];

        foreach ($cartItems as $item) {
            $product = $item->product;
            $quantity = $item->quantity;

            // ดึง PV percentage จาก product (เช่น 10 หมายถึง 10%)
            $pvPercentage = (float) ($product->pv_value ?? 0);

            if ($pvPercentage > 0) {
                // คำนวณ PV = (ราคาสินค้า × จำนวน / 100) × PV%
                // ตรงกับสูตร OrderDistributionService: ($item->total / 100) * $pvPercentage
                $itemTotal = $product->price * $quantity;
                $itemPv = ($itemTotal / 100) * $pvPercentage;
                $totalPv += $itemPv;

                $breakdown[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'pv_percentage' => $pvPercentage,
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
