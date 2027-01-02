<?php

namespace App\Services\Shop;

use App\Exceptions\RiderSocialException;
use App\Exceptions\ShopException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\ShippingAddress;
use App\Models\ShopCheckoutIdempotencyKey;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Payment\PaymentService;
use App\Services\Pricing\PricingEngine;
use App\Services\Rider\RiderSocialService;
use App\Services\WalletService;
use App\Support\Shop\PaymentMethod;
use App\Support\TransactionGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * เส้นทางสร้างออเดอร์เส้นเดียวของแอปมือถือ (SHOP-01/02/03/06/08/09/21, G6)
 *
 * ลำดับ:
 *  1. ล็อกกันกดซ้ำ (ต่อผู้ใช้) + Idempotency-Key (ส่งซ้ำได้ผลเดิม 10 นาที)
 *  2. ใน transaction เดียว: ล็อกตะกร้า → ล็อกสินค้า → ตรวจสินค้า/สต็อก/ที่อยู่/ไรเดอร์/คูปอง
 *     → สร้างออเดอร์แยกตามร้าน (order_items ใช้ PricingEngine::itemSnapshot = GP ณ เวลาซื้อ)
 *     → wallet: ตัดสต็อก + หักเงิน (WalletService::deductForService, ล็อกวอลเลต) + ตั้งจ่ายแล้ว
 *     → cod: 🚫 ปฏิเสธตั้งแต่ต้น (2026-12-17 ยกเลิกเก็บเงินปลายทาง — ต้องเติมเงินเข้ากระเป๋าก่อน)
 *     → promptpay: ยังไม่ตัดสต็อก (ตัดตอนระบบยืนยันเงินเข้า) สถานะรอชำระ
 *     → บันทึกการใช้คูปอง → ล้างตะกร้า
 *  3. หลัง commit: promptpay สร้าง QR ผ่าน PaymentService (ระบบ SMS Checker ยืนยันเงินเข้าเอง) · แจ้งร้าน/ผู้ซื้อ
 *
 * ❗ ออเดอร์ที่ยังไม่จ่ายเป็น pending เสมอ (ไม่ใช่ processing) — ยกเลิกแล้วไม่ถูกคืนเงิน
 */
class ShopCheckoutService
{
    /** อายุผลลัพธ์ที่เก็บไว้ตอบ Idempotency-Key ซ้ำ (วินาที) */
    private const IDEMPOTENCY_TTL = 600;

    public function __construct(
        private readonly ShopCartService $carts,
        private readonly CouponService $coupons,
        private readonly WalletService $wallets,
        private readonly PricingEngine $pricing,
        private readonly ShopOrderNotifier $notifier,
        private readonly \App\Services\Sourcing\SourcingOrderCheck $sourceCheck,
    ) {}

    /** ช่องทางที่สั่งซื้อ (บันทึกใน metadata ของรายการเงิน) */
    private string $source = 'mobile_app';

    /**
     * สั่งซื้อจากตะกร้าในระบบ
     *
     * $lineSource = แหล่งรายการอื่นแทนตะกร้าแอป (เช่นตะกร้าเว็บผ่าน WebCartLines::lockedSource)
     * ถูกเรียกภายใน transaction และต้องคืน [รายการที่ล็อกแล้ว, ฟังก์ชันล้างตะกร้า]
     *
     * @param  array{address_id?: int|null, payment_method: string, delivery_method?: string|null, coupon_code?: string|null, note?: string|null, source?: string|null}  $input
     * @param  (callable(): array{0: \Illuminate\Support\Collection<int, CartItem>, 1: callable(): void})|null  $lineSource
     * @return array<string, mixed> ข้อมูลตอบกลับ (orders + payment)
     *
     * @throws ShopException
     */
    public function checkout(User $user, array $input, ?string $idempotencyKey = null, ?callable $lineSource = null): array
    {
        $this->source = in_array($input['source'] ?? null, ['web', 'pos'], true) ? $input['source'] : 'mobile_app';

        $paymentMethod = PaymentMethod::normalize((string) ($input['payment_method'] ?? ''));

        // 💵 เงินสดได้เฉพาะรับเองที่ร้าน (ร้านต้องเปิดไว้ — ตรวจทีละร้านใน createOrders) · ของที่ต้องส่งต้องจ่ายก่อนเสมอ
        $cashAtShop = $paymentMethod === PaymentMethod::COD
            && $this->source !== 'pos'
            && Order::normalizeDeliveryMethod($input['delivery_method'] ?? null) === Order::DELIVERY_PICKUP;
        if ($paymentMethod === PaymentMethod::COD && ! $cashAtShop) {
            throw ShopException::make(ShopException::COD_NOT_AVAILABLE, PaymentMethod::COD_DISABLED_MESSAGE, 422);
        }

        // 💳 บัตร/โอนธนาคาร: เฉพาะหน้าเว็บ (แอปไม่มีหน้าจ่ายของวิธีเหล่านี้)
        $allowedMethods = $this->source === 'web'
            ? [...PaymentMethod::APP_CHECKOUT_VALUES, ...PaymentMethod::WEB_CHECKOUT_VALUES]
            : PaymentMethod::APP_CHECKOUT_VALUES;
        if (! $cashAtShop && ! in_array($paymentMethod, $allowedMethods, true)) {
            throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'วิธีชำระเงินนี้ยังไม่รองรับในแอป', 422);
        }

        $deliveryMethod = Order::normalizeDeliveryMethod($input['delivery_method'] ?? null);
        // 📦 (2026-12-30) ร้าน e-commerce ไม่มีส่งด้วยไรเดอร์แล้ว — แอปรุ่นเก่าที่ยังส่งมาได้ข้อความชัดเจน ไม่สร้างออเดอร์ ไม่ตัดเงิน
        if ($deliveryMethod === Order::DELIVERY_RIDER && $this->source !== 'pos') {
            throw ShopException::make(ShopException::RIDER_NOT_AVAILABLE, ExpressDeliveryService::RIDER_REPLACED_MESSAGE, 422);
        }
        $input['preferred_rider_id'] = $this->preferredRiderFor($user, $input, $deliveryMethod); // ไรเดอร์รอบ 2: ล็อกเรียกไรเดอร์

        // 🔁 (2026-11-28) Idempotency-Key: cache = ทางลัด · ตาราง shop_checkout_idempotency_keys = ตัวจริง
        //    (แถวถูกเขียนใน transaction เดียวกับออเดอร์ — cache หาย/หมดอายุ ส่งซ้ำก็ได้ออเดอร์เดิม ไม่ตัดเงินซ้ำ)
        $keyHash = $this->idempotencyHash($idempotencyKey);
        $idemKey = $keyHash !== null ? 'shop:checkout:idem:'.$user->id.':'.$keyHash : null;
        if ($idemKey !== null && ($cached = Cache::get($idemKey)) !== null) {
            return $cached;
        }
        // ก่อนได้ล็อก: ตอบเฉพาะผลที่บันทึกครบแล้ว (คำขอแรกอาจยังสร้าง QR อยู่ — ประกอบใหม่ตอนนี้จะได้ผลไม่ครบ)
        if ($keyHash !== null && ($replay = $this->replayFromDatabase($user, $keyHash, false)) !== null) {
            return $replay;
        }

        if ($paymentMethod === PaymentMethod::PROMPTPAY && ! $this->isPromptPayAvailable()) {
            throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'ชำระด้วยพร้อมเพย์ยังไม่พร้อมใช้งาน กรุณาเลือกวิธีอื่น', 422);
        }

        // 🪙 (2026-10-13) เหรียญ TPIX: ต้องเปิดรับ + รู้ราคาจริงก่อนสร้างออเดอร์ (ไม่งั้นได้ออเดอร์ที่ออกยอดเหรียญไม่ได้)
        if ($paymentMethod === PaymentMethod::TPIX) {
            if (! app(\App\Services\TpixPay\TpixPaySettings::class)->paymentsEnabled()) {
                throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'ยังไม่เปิดรับชำระด้วยเหรียญ TPIX กรุณาเลือกวิธีอื่น', 422);
            }
            if (app(\App\Services\TpixPay\TpixPriceService::class)->spot() === null) {
                throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'ยังดึงราคา TPIX จริงไม่ได้ในขณะนี้ กรุณาลองใหม่อีกครั้งหรือเลือกวิธีอื่น', 422);
            }
        }

        $lock = Cache::lock('shop:checkout:user:'.$user->id, 30);
        if (! $lock->get()) {
            throw ShopException::make(ShopException::CHECKOUT_IN_PROGRESS, 'กำลังดำเนินการสั่งซื้ออยู่ กรุณารอสักครู่', 409);
        }

        try {
            // ตรวจซ้ำหลังได้ล็อก — คำขอแรกอาจเพิ่ง commit ระหว่างที่คำขอนี้รอ
            if ($keyHash !== null && ($replay = $this->replayFromDatabase($user, $keyHash)) !== null) {
                return $replay;
            }

            $checkoutGroup = (string) Str::uuid();

            try {
                $orders = DB::transaction(function () use ($user, $input, $paymentMethod, $deliveryMethod, $lineSource, $keyHash, $checkoutGroup) {
                    // จองคีย์เป็นอย่างแรกใน transaction: คำขอซ้ำที่หลุดล็อกมาจะรอ unique index จนคำขอแรก commit แล้วชน
                    // (ล้มทีหลัง = rollback แถวนี้ไปด้วย ลองใหม่ด้วยคีย์เดิมได้)
                    if ($keyHash !== null) {
                        ShopCheckoutIdempotencyKey::create([
                            'user_id' => $user->id,
                            'key_hash' => $keyHash,
                            'checkout_group' => $checkoutGroup,
                        ]);
                    }

                    return $this->createOrders($user, $input, $paymentMethod, $deliveryMethod, $checkoutGroup, $lineSource);
                }, TransactionGuard::ATTEMPTS);
            } catch (UniqueConstraintViolationException $e) {
                // คีย์นี้ถูกใช้สร้างออเดอร์ไปแล้ว → ตอบผลเดิม
                $replay = $keyHash !== null ? $this->replayFromDatabase($user, $keyHash) : null;
                if ($replay === null) {
                    throw $e;
                }

                return $replay;
            } catch (ShopException $e) {
                if ($e->errorCode !== ShopException::SOURCE_CHECKING) {
                    throw $e;
                }
                // สั่งให้เครื่องเริ่มเช็กหลัง transaction ย้อนกลับแล้ว ไม่งั้นงานเช็กหายไปด้วย
                $check = $this->sourceCheck->status($user, \App\Models\Product::whereKey($e->context['product_ids'])->get(), true);

                throw ShopException::make(ShopException::SOURCE_CHECKING, $check['message'] ?? $e->getMessage(), 409, ['state' => $check['state']]);
            }

            $payments = [];
            if ($paymentMethod === PaymentMethod::PROMPTPAY) {
                foreach ($orders as $order) {
                    $payments[] = $this->startPromptPay($order);
                }
            } elseif ($paymentMethod === PaymentMethod::TPIX) {
                foreach ($orders as $order) {
                    $payments[] = $this->startTpix($order);
                }
            }

            foreach ($orders as $order) {
                $this->notifier->orderPlaced($order);
            }

            $result = $this->presentResult($user, $orders, $paymentMethod, $payments);

            if ($idemKey !== null) {
                Cache::put($idemKey, $result, self::IDEMPOTENCY_TTL);
                $this->rememberResponse($user, (string) $keyHash, $result);
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * ยอดต่ำสุด/สูงสุดต่อออเดอร์ของวิธีชำระที่ออกบิลให้จ่ายทีหลัง (null = ไม่จำกัด / ตรวจที่จุดอื่น)
     *
     * @return array{0: float|int|null, 1: float|int|null}
     */
    public function paymentAmountLimits(string $paymentMethod): array
    {
        return match ($paymentMethod) {
            PaymentMethod::CREDIT_CARD => [\App\Services\Payment\OrderStripeService::MIN_ORDER_BAHT, null],
            PaymentMethod::PROMPTPAY, PaymentMethod::BANK_TRANSFER, PaymentMethod::PAYSOLUTIONS => app(\App\Services\Payment\PaymentService::class)
                ->getProvider(PaymentMethod::providerKey($paymentMethod))->amountLimits(),
            default => [null, null],
        };
    }

    /**
     * สร้างออเดอร์ทั้งหมด (อยู่ใน transaction ของผู้เรียก)
     *
     * @return array<int, Order>
     */
    private function createOrders(User $user, array $input, string $paymentMethod, string $deliveryMethod, string $checkoutGroup, ?callable $lineSource = null): array
    {
        // 1) ล็อกตะกร้า + รายการ + สินค้า (กดสั่งพร้อมกัน 2 ครั้ง → ครั้งที่สองเห็นตะกร้าว่าง)
        if ($lineSource !== null) {
            // ตะกร้าจากแหล่งอื่น (หน้าเว็บ) — แหล่งล็อกแถวให้เองและบอกวิธีล้างตะกร้า
            [$lines, $clearCart] = $lineSource();
        } else {
            $cart = Cart::where('user_id', $user->id)->orderBy('id')->lockForUpdate()->first();
            if (! $cart) {
                throw ShopException::make(ShopException::CART_EMPTY, 'ไม่มีสินค้าในตะกร้า', 409);
            }

            $lines = $this->carts->lines($cart, true);
            $clearCart = fn () => CartItem::withTrashed()->where('cart_id', $cart->id)->forceDelete();
        }

        if ($lines->isEmpty()) {
            throw ShopException::make(ShopException::CART_EMPTY, 'ไม่มีสินค้าในตะกร้า', 409);
        }

        // 2) สินค้าทุกชิ้นต้องสั่งได้และสต็อกพอ (ตรวจหลังล็อกแล้ว)
        $qtyByProduct = $lines->groupBy('product_id')->map(fn ($rows) => (int) $rows->sum('quantity'));
        foreach ($lines as $item) {
            $product = $item->product;
            if (! $product) {
                throw ShopException::make(ShopException::PRODUCT_UNAVAILABLE, 'มีสินค้าในตะกร้าที่ถูกลบแล้ว กรุณานำออกก่อนสั่งซื้อ', 409, [
                    'cart_item_id' => (int) $item->id,
                ]);
            }

            $this->carts->assertPurchasable($product);
            $this->carts->assertStock($product, (int) $qtyByProduct[$item->product_id]);
        }

        // 3) ที่อยู่จัดส่ง (บังคับเมื่อมีสินค้าที่ต้องส่ง · 🏪 รับที่ร้าน = ไม่ต้องมีที่อยู่ ไม่บันทึกที่อยู่ลงออเดอร์)
        $hasPhysical = $lines->contains(fn (CartItem $item) => ! $item->product->is_virtual);
        $address = null;
        if ($deliveryMethod === Order::DELIVERY_PICKUP) {
            // ไม่ใช้ที่อยู่ — ไม่สร้างที่อยู่สำรองจากโปรไฟล์ด้วย
        } elseif (! empty($input['address_id'])) {
            $address = ShippingAddress::where('user_id', $user->id)->find((int) $input['address_id']);
            if (! $address) {
                throw ShopException::make(ShopException::ADDRESS_NOT_FOUND, 'ไม่พบที่อยู่จัดส่งนี้', 404);
            }
        } elseif ($hasPhysical) {
            // แอปรุ่นก่อนไม่ส่ง address_id (ใช้ที่อยู่ในโปรไฟล์) → ใช้ที่อยู่หลักของผู้ใช้ / สร้างจากโปรไฟล์
            $address = $this->fallbackAddress($user);
        }
        if ($hasPhysical && ! $address && $deliveryMethod !== Order::DELIVERY_PICKUP) {
            throw ShopException::make(ShopException::ADDRESS_REQUIRED, 'กรุณาเลือกที่อยู่จัดส่ง', 422);
        }
        if (in_array($deliveryMethod, [Order::DELIVERY_RIDER, Order::DELIVERY_EXPRESS], true) && $hasPhysical && ! $address->hasLocation()) {
            $name = $deliveryMethod === Order::DELIVERY_EXPRESS ? ExpressDeliveryService::NAME : 'ส่งด้วยไรเดอร์';
            throw ShopException::make(ShopException::ADDRESS_LOCATION_REQUIRED, $name.'ต้องปักหมุดตำแหน่งที่อยู่ก่อน', 422, [
                'address_id' => (int) $address->id,
            ]);
        }

        // 4) แบ่งตามร้าน + ค่าส่ง
        $groups = $this->carts->buildGroups($lines, $address, $deliveryMethod, $user, $this->source === 'pos');

        // 🕘 (2026-11-19) ร้านพัก/นอกเวลาเปิด → สั่งไม่ได้ (บอกชื่อร้าน + เวลาเปิดครั้งถัดไป)
        $storeIds = collect($groups)->pluck('store_id')->filter()->unique()->all();
        $storesById = $storeIds ? \App\Models\VendorStore::whereIn('id', $storeIds)->get()->keyBy('id') : collect();

        foreach ($groups as $group) {
            $groupStore = $storesById->get($group['store_id'] ?? null);
            // 🚫 (2026-12-23) ซื้อของร้านตัวเองไม่ได้ (กติกาเดียวกับตลาดไทยพร้อม) — ไม่งั้นย้ายเงินในกระเป๋าเป็น "ยอดขายร้าน"
            //    เพื่อเลี่ยงภาษีตอนถอน และปั้นยอดขายร้านได้
            if (in_array((int) $user->id, [(int) ($group['seller_id'] ?? 0), (int) ($groupStore?->user_id ?? 0)], true)) {
                throw ShopException::make(ShopException::SELF_PURCHASE, "ร้าน {$group['store_name']} เป็นร้านของคุณเอง สั่งซื้อไม่ได้ กรุณานำสินค้าออกจากตะกร้า", 403, ['store_id' => $group['store_id']]);
            }
            // 🚩 (2026-12-19) ผู้ซื้อ/ร้านถูกแบนบทบาท หรือบล็อกกันอยู่ → สั่งไม่ได้
            if ($groupStore && ($partyReason = app(\App\Services\Moderation\PartyModerationService::class)->orderBlockReason((int) $user->id, (int) $groupStore->user_id))) {
                throw ShopException::make('PARTY_BLOCKED', "ร้าน {$group['store_name']}: {$partyReason}", 403, ['store_id' => $group['store_id']]);
            }

            if ($groupStore && ($reason = $groupStore->orderBlockReason())) {
                throw ShopException::make(
                    ShopException::STORE_CLOSED,
                    "ร้าน {$group['store_name']}: {$reason}",
                    422,
                    ['store_id' => $group['store_id']]
                );
            }

            if ($deliveryMethod === 'rider' && $group['has_physical'] && ! $group['rider']['available']) {
                throw ShopException::make(
                    ShopException::RIDER_NOT_AVAILABLE,
                    "ร้าน {$group['store_name']}: ".($group['rider']['reason'] ?? 'ส่งด้วยไรเดอร์ไม่ได้'),
                    422,
                    ['store_id' => $group['store_id']]
                );
            }

            // 📦 ส่งของด่วน: ทุกร้านในตะกร้าต้องเปิดไว้ และมีคนส่งของในย่านร้าน
            if ($deliveryMethod === Order::DELIVERY_EXPRESS && $group['has_physical'] && ! $group['express']['available']) {
                throw ShopException::make(
                    ShopException::EXPRESS_NOT_AVAILABLE,
                    "ร้าน {$group['store_name']}: {$group['express']['reason']}",
                    422,
                    ['store_id' => $group['store_id']]
                );
            }

            // 🏪 รับที่ร้าน: ทุกร้านในตะกร้าต้องเปิดให้รับที่ร้าน (ไม่งั้นผู้ซื้อต้องเลือกวิธีอื่น)
            if ($deliveryMethod === Order::DELIVERY_PICKUP && $group['has_physical'] && empty($group['pickup']['available'])) {
                throw ShopException::make(
                    ShopException::STORE_PICKUP_NOT_AVAILABLE,
                    "ร้าน {$group['store_name']}: ".($group['pickup']['reason'] ?? 'รับสินค้าที่ร้านไม่ได้'),
                    422,
                    ['store_id' => $group['store_id']]
                );
            }

            // 💵 เงินสดที่ร้าน: ทุกร้านในตะกร้าต้องเปิดรับเงินสดไว้
            if ($paymentMethod === PaymentMethod::COD && ! $group['cod']['available']) {
                throw ShopException::make(
                    ShopException::COD_NOT_AVAILABLE,
                    "ร้าน {$group['store_name']}: ".($group['cod']['reason'] ?? PaymentMethod::PICKUP_CASH_UNAVAILABLE),
                    422,
                    ['store_id' => $group['store_id']]
                );
            }
        }

        // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด: ล็อกได้ทีละร้าน และไรเดอร์ต้องว่างกับร้านนั้นตอนนี้
        //    (ออนไลน์ ไม่ติดงาน ไม่ถูกร้านแบน/ไม่บล็อกกัน อยู่ในระยะส่งของร้าน) — ไม่ผ่าน = 422 ยังไม่สร้างออเดอร์ ไม่ตัดเงิน
        if (! empty($input['preferred_rider_id'])) {
            $lockGroups = array_values(array_filter($groups, fn ($g) => ! empty($g['has_physical'])));
            if (count($lockGroups) !== 1) {
                throw ShopException::make(RiderSocialService::LOCK_NOT_ALLOWED, 'ล็อกไรเดอร์คนโปรดได้เมื่อสั่งจากร้านเดียวต่อครั้ง กรุณาแยกสั่งทีละร้าน', 422);
            }

            $lockStore = $storesById->get($lockGroups[0]['store_id'] ?? null);
            if ($lockStore) {
                try {
                    app(\App\Services\Rider\CustomerRiderLockService::class)->assertLockableNow($user, (int) $input['preferred_rider_id'], $lockStore);
                } catch (RiderSocialException $e) {
                    throw ShopException::make($e->errorCode, $e->getMessage(), $e->httpStatus, $e->data);
                }
            }
        }

        // 5) คูปอง (ตรวจกับตาราง coupons จริง)
        $coupon = null;
        if (! empty($input['coupon_code'])) {
            $couponModel = $this->coupons->findUsable((string) $input['coupon_code'], $user, true);
            $coupon = $this->coupons->evaluate($couponModel, $groups);
            // ไรเดอร์รอบ 2 (C1): คูปองร้านลดรายได้ร้าน → จำกัดค่าส่งที่ร้านออก/โบนัสใหม่ (ค่าที่ล็อกบนออเดอร์ = ที่จำกัดแล้ว)
            $groups = $this->carts->applyCouponToRiderCosts($groups, $coupon);
        }

        // 6) ยอดรวมแต่ละร้าน
        $plans = [];
        $grandTotal = 0.0;
        foreach ($groups as $group) {
            $isCouponGroup = $coupon !== null && $coupon['group_key'] === $group['key'];
            $productDiscount = $isCouponGroup ? (float) $coupon['product_discount'] : 0.0;
            $shippingDiscount = $isCouponGroup ? min((float) $coupon['shipping_discount'], (float) $group['shipping_fee']) : 0.0;
            // 🧾 VAT (เจ้าของสั่ง 2026-12-25): ร้านจด VAT รวมในราคาและค่าส่งแล้ว ไม่บวกเพิ่ม · ร้านไม่จด VAT = 0
            //    สูตรเดียวกับ ShopCartService::quoteLines
            $total = round(max(0.0, $group['subtotal'] + $group['shipping_fee'] - $productDiscount - $shippingDiscount), 2);
            $vat = $this->carts->vatIncludedIn($group, $isCouponGroup ? $coupon['line_discounts'] : [], $shippingDiscount);

            $plans[] = [
                'group' => $group,
                'product_discount' => round($productDiscount, 2),
                'shipping_discount' => round($shippingDiscount, 2),
                'vat' => $vat,
                'total' => $total,
                'line_discounts' => $isCouponGroup ? $coupon['line_discounts'] : [],
            ];
            $grandTotal += $total;
        }
        $grandTotal = round($grandTotal, 2);

        // 💳 บัตร/โอนธนาคาร/พร้อมเพย์จ่ายแยกทีละร้าน: ร้านไหนยอดต่ำ/สูงกว่าที่ช่องทางนั้นรับ = จ่ายไม่ได้ → บอกก่อนสร้างออเดอร์
        [$min, $max] = $this->paymentAmountLimits($paymentMethod);
        foreach ($plans as $plan) {
            $total = (float) $plan['total'];
            $problem = match (true) {
                $min !== null && $total < $min => 'ต่ำกว่าขั้นต่ำของการชำระด้วย'.PaymentMethod::labelTh($paymentMethod)." ({$min} บาท)",
                $max !== null && $total > $max => 'เกินยอดสูงสุดของการชำระด้วย'.PaymentMethod::labelTh($paymentMethod)." ({$max} บาท)",
                default => null,
            };
            if ($problem !== null) {
                throw ShopException::make(
                    ShopException::PAYMENT_METHOD_UNAVAILABLE,
                    "ร้าน {$plan['group']['store_name']}: ยอด ฿".number_format($total, 2)." {$problem} กรุณาเลือกวิธีชำระอื่น",
                    422
                );
            }
        }

        // 💰 (2026-11-13) ยอดที่ผู้ซื้อเห็นตอนกดยืนยัน (แอปส่ง expected_total) — คิดได้มากกว่านั้น = ไม่สั่ง ไม่ตัดเงิน
        //    เดิมเปิดหน้าชำระค้างข้ามชั่วโมงเร่งด่วน / ร้านปิดส่งฟรี / ร้านแก้ราคา แล้วกดยืนยัน = กระเป๋าถูกตัดยอดใหม่ที่ไม่เคยเห็น
        //    ถูกลงไม่ขวาง (ผู้ซื้อได้ประโยชน์) · ไม่ส่งมา (แอปรุ่นเก่า/เว็บ) = ไม่ตรวจ
        if (isset($input['expected_total']) && is_numeric($input['expected_total'])) {
            $expected = round(max(0.0, (float) $input['expected_total']), 2);
            if ($grandTotal > $expected + 0.004) {
                throw ShopException::make(
                    ShopException::PRICE_CHANGED,
                    'ยอดชำระเปลี่ยนเป็น ฿'.number_format($grandTotal, 2).' (ยอดที่ยืนยันไว้ ฿'.number_format($expected, 2).')',
                    409,
                    ['total' => $grandTotal, 'expected_total' => $expected]
                );
            }
        }

        // 🔴 ไลฟ์สด (2026-12-17): จองโควตาราคาไลฟ์ (ล็อกแถว + ตรวจซ้ำ) — ราคาไลฟ์ใช้ไม่ได้แล้ว = ไม่สั่ง ไม่ตัดเงิน
        //    ล้มทีหลัง = transaction rollback โควตากลับเอง
        $liveMap = app(\App\Services\Live\LiveOfferService::class)->reserve($groups, $user);
        foreach ($plans as $i => $plan) {
            $plans[$i]['live'] = $liveMap;
        }

        // 🪙 TPIX: เพดานต่อรายการ/ต่อวัน ตรวจก่อนสร้างออเดอร์ (ออเดอร์แยกตามร้าน = ใบเสนอยอดละร้าน)
        if ($paymentMethod === PaymentMethod::TPIX) {
            // สินค้า Lazada ต้องใช้เงินบาทซื้อจาก Lazada มาส่ง → จ่ายด้วย TPIX ไม่ได้ (เจ้าของสั่ง 2026-10-13)
            if ($lines->contains(fn (CartItem $item) => \App\Services\TpixPay\TpixPriceService::isExternalProduct($item->product))) {
                throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'สินค้าจาก Lazada ชำระด้วยเหรียญ TPIX ไม่ได้ กรุณาเลือกวิธีชำระอื่น', 422);
            }

            $tpix = app(\App\Services\TpixPay\TpixPaymentService::class);
            try {
                foreach ($plans as $plan) {
                    $tpix->assertWithinLimits(0, (float) $plan['total']);
                }
                $tpix->assertWithinLimits((int) $user->id, $grandTotal);
            } catch (\App\Services\TpixPay\TpixPayException $e) {
                throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, $e->getMessage(), 422);
            }
        }

        // 7) วอลเลต: ล็อกแล้วตรวจยอดก่อนสร้างอะไร
        $wallet = null;
        if ($paymentMethod === PaymentMethod::WALLET) {
            $wallet = $this->wallets->getOrCreateWallet($user);
            $wallet = Wallet::whereKey($wallet->id)->lockForUpdate()->first();

            if (! $wallet || ! $wallet->isActive()) {
                throw ShopException::make(ShopException::WALLET_INACTIVE, 'กระเป๋าเงินของคุณใช้งานไม่ได้ในขณะนี้ กรุณาติดต่อเจ้าหน้าที่', 403);
            }

            $balance = round((float) $wallet->balance, 2);
            if ($balance < $grandTotal) {
                throw ShopException::make(ShopException::INSUFFICIENT_BALANCE, 'ยอดเงินในกระเป๋าไม่เพียงพอ', 422, [
                    'required' => $grandTotal,
                    'available' => $balance,
                    'shortfall' => round($grandTotal - $balance, 2),
                ]);
            }
        }

        // 🏬 ของจาก Lazada: ต้องเพิ่งเช็กกับ Lazada แล้วว่ามีของ ถึงจะรับเงิน (เจ้าของสั่ง 2026-12-30)
        $unchecked = $this->sourceCheck->waiting($lines->pluck('product'));
        if ($unchecked->isNotEmpty()) {
            throw ShopException::make(ShopException::SOURCE_CHECKING, 'ร้านต้นทางยังมีของ กดสั่งซื้ออีกครั้งได้เลย', 409, [
                'product_ids' => $unchecked->pluck('product_id')->all(),
            ]);
        }

        // 8) สร้างออเดอร์ทีละร้าน (checkout_group มาจากผู้เรียก — ผูกกับ Idempotency-Key ที่จองไว้)
        $orders = [];

        foreach ($plans as $plan) {
            $order = $this->createOrder($user, $plan, $address, $paymentMethod, $checkoutGroup, $input['note'] ?? null);
            $this->applyPreferredRider($order, $input['preferred_rider_id'] ?? null); // ไรเดอร์รอบ 2: ล็อกเรียกไรเดอร์
            \App\Support\Rider\ClientAppBuild::stamp($order, $input['client_app_build'] ?? null); // ไรเดอร์รอบ 2: build แอปที่สั่ง (ตัดสินการสแกนส่งมอบ)

            if ($coupon !== null && $coupon['group_key'] === $plan['group']['key']) {
                $this->coupons->recordUsage(
                    (int) $coupon['coupon_id'],
                    $user,
                    $order,
                    round($plan['product_discount'] + $plan['shipping_discount'], 2)
                );
            }

            if ($paymentMethod === PaymentMethod::WALLET) {
                $order->deductStockOnce(true);
                $this->chargeWallet($wallet, $order);
                $wallet = Wallet::whereKey($wallet->id)->lockForUpdate()->first();
            } elseif ($paymentMethod === PaymentMethod::COD) {
                // 💵 ไม่มีจังหวะ "เงินเข้า" ให้ตัดสต็อกทีหลัง → กันของไว้ตั้งแต่สั่ง (ยกเลิก = คืนสต็อก)
                $order->deductStockOnce(true);
            }

            $orders[] = $order;
        }

        // 9) ล้างตะกร้า (ตะกร้าแอป: ลบจริง กันชน unique ของ soft delete · ตะกร้าเว็บ: ลบแถวที่สั่ง)
        $clearCart();

        return $orders;
    }

    /**
     * ที่อยู่สำรองเมื่อแอปไม่ได้ส่ง address_id มา (แอปรุ่นก่อนใช้ที่อยู่ในโปรไฟล์)
     *
     * 1) ที่อยู่หลัก (is_default) หรือที่อยู่ล่าสุดของผู้ใช้
     * 2) ยังไม่มีสักที่ → สร้างที่อยู่หลักจากโปรไฟล์ (ต้องมีที่อยู่ จังหวัด รหัสไปรษณีย์ และเบอร์โทรครบ)
     * ไม่พอทั้งสองทาง → null (ผู้เรียกตอบ ADDRESS_REQUIRED)
     */
    private function fallbackAddress(User $user): ?ShippingAddress
    {
        $existing = ShippingAddress::where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $line = trim((string) ($user->address ?? ''));
        $province = trim((string) ($user->state ?? ''));
        $postal = trim((string) ($user->postal_code ?? ''));
        $phone = (string) preg_replace('/[^0-9+]/', '', (string) ($user->phone ?? ''));

        if ($line === '' || $province === '' || $postal === '' || $phone === '') {
            return null;
        }

        $name = trim((string) $user->name);

        return ShippingAddress::create([
            'user_id' => $user->id,
            'recipient_name' => mb_substr($name !== '' ? $name : 'ผู้รับ', 0, 255),
            'phone_number' => mb_substr($phone, 0, 20),
            'address_line_1' => mb_substr($line, 0, 255),
            'district' => trim((string) ($user->city ?? '')) !== '' ? mb_substr(trim((string) $user->city), 0, 255) : null,
            'province' => mb_substr($province, 0, 255),
            'postal_code' => mb_substr($postal, 0, 10),
            'country' => 'Thailand',
            'is_default' => true,
            'notes' => 'สร้างจากที่อยู่ในโปรไฟล์ตอนสั่งซื้อ',
        ]);
    }

    /**
     * สร้างออเดอร์ 1 ร้าน + รายการสินค้า (snapshot GP/ราคา ณ เวลาซื้อ)
     *
     * @param  array<string, mixed>  $plan
     */
    private function createOrder(User $user, array $plan, ?ShippingAddress $address, string $paymentMethod, string $checkoutGroup, ?string $note): Order
    {
        $group = $plan['group'];
        $productDiscount = (float) $plan['product_discount'];
        $shippingDiscount = (float) $plan['shipping_discount'];

        $order = Order::create([
            'user_id' => $user->id,
            'checkout_group' => $checkoutGroup,
            'store_id' => $group['store_id'],
            'shipping_address_id' => $group['has_physical'] && $address ? $address->id : null,
            'shipping_address_snapshot' => $group['has_physical'] && $address ? $address->toSnapshot() : null,
            'status' => 'pending',
            'payment_method' => $paymentMethod,
            'payment_status' => 'pending',
            'delivery_method' => $group['delivery_method'],
            'subtotal' => round($group['subtotal'], 2),
            'discount_amount' => round($productDiscount + $shippingDiscount, 2),
            // แยกชนิดส่วนลด + ผู้ออกเงิน → ระบบแบ่งเงินรู้ว่าร้านรับภาระ (คูปองร้าน) ไม่ลงเป็นรายจ่ายแพลตฟอร์ม
            'product_discount' => round($productDiscount, 2),
            'shipping_discount' => round($shippingDiscount, 2),
            'discount_funded_by' => ($productDiscount + $shippingDiscount) > 0 ? 'store' : null,
            'shipping_fee' => round((float) $group['shipping_fee'], 2),
            // ไรเดอร์รอบ 2: ล็อกโบนัสไรเดอร์ที่ร้านจ่าย + ค่าส่งที่ร้านออกแทน (ส่งฟรี) ณ ตอนสั่ง — ค่าที่จำกัดเพดานแล้ว (C1)
            'rider_bonus_amount' => $group['delivery_method'] === 'rider' ? round((float) ($group['rider']['shop_bonus'] ?? 0), 2) : 0,
            'delivery_subsidy_amount' => $group['delivery_method'] === 'rider' ? round((float) ($group['rider']['shop_subsidy'] ?? 0), 2) : 0,
            // 🧾 VAT ที่รวมอยู่ในราคาสินค้าและค่าส่งแล้ว (ร้านไม่จด VAT = 0) — ระบบแบ่งเงินส่งเข้ากระเป๋า vat
            'tax_amount' => round((float) ($plan['vat'] ?? 0), 2),
            'vat_percentage' => (float) $group['vat_rate'],
            'vat_included' => (float) $group['vat_rate'] > 0,
            'total_amount' => round((float) $plan['total'], 2),
            'customer_notes' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
            'cashback_amount' => 0,
            'cashback_processed' => false,
            // 🏪 รับที่ร้าน/ส่งของด่วน: รหัส 6 หลักที่ยื่นให้ร้านตอนรับของ (เห็นเฉพาะผู้ซื้อ และคนส่งที่รับงาน)
            'pickup_code' => Order::usesPickupCode($group['delivery_method']) ? Order::newPickupCode() : null,
        ] + $this->deferredSettlementFields($group));

        $platformCommission = 0.0;
        $sellerEarning = 0.0;
        $officialSellerId = null;
        $liveSessionId = null;
        // 🏪 ช่องทางราคาของกลุ่ม (2026-12-19): รับที่ร้าน = ราคาร้าน GP 0 · ส่ง = ราคาออนไลน์ GP บวกบนราคาร้าน
        $channel = (string) ($group['price_channel'] ?? PricingEngine::CHANNEL_ONLINE);

        foreach ($group['lines'] as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $qty = (int) $line['quantity'];
            $unitPrice = (float) $line['unit_price'];
            $lineDiscount = round((float) ($plan['line_discounts'][$line['line_key']] ?? 0), 2);

            $snapshot = $this->pricing->itemSnapshot($product, $qty, $unitPrice, $channel);

            if ($lineDiscount > 0) {
                // ส่วนลดของร้าน → คิด GP และรายได้ร้านจากยอดหลังลด (ร้านเป็นผู้ออกส่วนลด) · ช่องทางเดียวกับ snapshot
                $netLine = round(max(0.0, $snapshot['subtotal'] - $lineDiscount), 2);
                $pvPerUnit = (float) ($this->pricing->pvInfoForProduct($product)['pv'] ?? 0);
                $breakdown = $this->pricing->breakdown(
                    $netLine,
                    1,
                    $this->pricing->channelOptions(
                        $this->pricing->optionsForProduct($product, ['pv' => $pvPerUnit * $qty]),
                        $channel
                    )
                );

                $snapshot['discount_amount'] = $lineDiscount;
                $snapshot['total'] = $netLine;
                $snapshot['commission_amount'] = $breakdown->gp_amount;
                $snapshot['seller_earning'] = max(0.0, $breakdown->seller_net);
            }

            if ($product->seller_id) {
                $sellerId = (int) $product->seller_id;
            } else {
                $officialSellerId ??= Product::getOfficialSellerId();
                $sellerId = $officialSellerId;
            }

            OrderItem::create(array_merge($snapshot, [
                'order_id' => $order->id,
                'product_id' => $product->id,
                'seller_id' => $sellerId,
                'product_name' => mb_substr((string) $product->name, 0, 255),
                'product_sku' => (string) ($product->sku ?: 'PRD-'.$product->id),
                'product_image' => $product->main_image_url,
                'product_attributes' => $line['cart_item']->getAttribute('attributes'),
                'status' => 'pending',
                // 🔴 ไลฟ์สด: บรรทัดที่ได้ราคาไลฟ์ (ยกเลิกออเดอร์ → คืนโควตา)
                'live_session_product_id' => $plan['live']['items'][$line['line_key']] ?? null,
            ]));

            $liveSessionId ??= $plan['live']['sessions'][$line['line_key']] ?? null;

            $platformCommission += (float) $snapshot['commission_amount'];
            $sellerEarning += (float) $snapshot['seller_earning'];
        }

        $order->forceFill([
            'platform_commission' => round($platformCommission, 2),
            'seller_earning' => round($sellerEarning, 2),
        ]);
        if ($liveSessionId !== null) {
            // 🔴 ไลฟ์สด: ออเดอร์นี้เกิดระหว่างไลฟ์ของร้าน (นับยอดขายต่อไลฟ์)
            $order->forceFill(['live_session_id' => $liveSessionId]);
        }
        $order->suppressStatusNotification = true;
        $order->save();

        return $order;
    }

    /**
     * ไรเดอร์รอบ 2 (เลน money): ออเดอร์ส่งด้วยไรเดอร์ = เงินพัก — ไม่แบ่งให้ใครจนส่งมอบสำเร็จ
     * (โบนัสไรเดอร์/ค่าส่งที่ร้านออก ถูกล็อกบนออเดอร์โดยเลน pricing — การแบ่งเงินอ่านจากออเดอร์)
     *
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private function deferredSettlementFields(array $group): array
    {
        if (($group['delivery_method'] ?? null) !== 'rider' || empty($group['has_physical'])) {
            return [];
        }

        return ['settlement_deferred' => true];
    }

    /**
     * หักวอลเลตของผู้ซื้อ 1 ออเดอร์ แล้วตั้งออเดอร์เป็นจ่ายแล้ว (อยู่ใน transaction checkout)
     *
     * idempotent: มีรายการหักของออเดอร์นี้แล้ว → ไม่หักซ้ำ
     */
    private function chargeWallet(Wallet $wallet, Order $order): void
    {
        $existing = WalletTransaction::where('reference_type', 'order')
            ->where('reference_id', $order->id)
            ->where('type', 'fee')
            ->where('status', 'completed')
            ->first();

        $amount = round((float) $order->total_amount, 2);

        if (! $existing && $amount > 0) {
            try {
                $existing = $this->wallets->deductForService(
                    $wallet,
                    $amount,
                    "ชำระคำสั่งซื้อ #{$order->order_number}",
                    'order',
                    $order->id,
                    [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'checkout_group' => $order->checkout_group,
                        'source' => $this->source,
                    ]
                );
            } catch (\Throwable $e) {
                Log::warning('Shop checkout: wallet debit failed', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);

                $message = $e->getMessage();
                if (str_contains($message, 'Insufficient') || str_contains($message, 'ไม่เพียงพอ')) {
                    throw ShopException::make(ShopException::INSUFFICIENT_BALANCE, 'ยอดเงินในกระเป๋าไม่เพียงพอ', 422, [
                        'required' => $amount,
                        'available' => round((float) Wallet::whereKey($wallet->id)->value('balance'), 2),
                    ]);
                }

                if (str_contains($message, 'not active')) {
                    throw ShopException::make(ShopException::WALLET_INACTIVE, 'กระเป๋าเงินของคุณใช้งานไม่ได้ในขณะนี้ กรุณาติดต่อเจ้าหน้าที่', 403);
                }

                throw $e;
            }
        }

        // ตั้งจ่ายแล้วเป็นขั้นสุดท้าย → OrderObserver แบ่งเงินร้าน/เงินคืน (ภายใน transaction เดียวกัน)
        $order->forceFill([
            'payment_status' => 'paid',
            'status' => 'paid',
            'paid_at' => now(),
            'payment_reference' => $existing ? 'WALLET-'.$existing->transaction_id : 'WALLET-FREE',
        ]);
        $order->suppressStatusNotification = true;
        $order->save();
    }

    /**
     * เริ่มการชำระพร้อมเพย์ของออเดอร์ (หลัง commit) — ล้มเหลวไม่ทำให้ checkout ล้ม แอปกดชำระใหม่ได้
     *
     * @return array<string, mixed>
     */
    private function startPromptPay(Order $order): array
    {
        try {
            $paymentService = app(PaymentService::class);
            $transaction = $paymentService->createOrderPayment($order, PaymentMethod::PROMPTPAY, [
                'metadata' => ['source' => $this->source, 'checkout_group' => $order->checkout_group],
            ]);
            $result = $paymentService->processPayment($transaction, []);

            if (! ($result['success'] ?? false)) {
                Log::warning('Shop checkout: promptpay init failed', [
                    'order_id' => $order->id,
                    'message' => $result['message'] ?? null,
                ]);

                return [
                    'order_id' => (int) $order->id,
                    'status' => 'error',
                    'message' => 'สร้าง QR พร้อมเพย์ไม่สำเร็จ กรุณากดชำระเงินอีกครั้งจากหน้าคำสั่งซื้อ',
                ];
            }

            return ShopPresenter::payment($result['transaction'], $result['data'] ?? []);
        } catch (\Throwable $e) {
            Log::error('Shop checkout: promptpay exception', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return [
                'order_id' => (int) $order->id,
                'status' => 'error',
                'message' => 'สร้าง QR พร้อมเพย์ไม่สำเร็จ กรุณากดชำระเงินอีกครั้งจากหน้าคำสั่งซื้อ',
            ];
        }
    }

    /**
     * 🪙 ออกใบเสนอยอดเหรียญ TPIX ของออเดอร์ (หลัง commit) — ล้มเหลวไม่ทำให้ checkout ล้ม กดชำระใหม่ได้จากหน้าคำสั่งซื้อ
     *
     * @return array<string, mixed>
     */
    private function startTpix(Order $order): array
    {
        try {
            $paymentService = app(PaymentService::class);
            $transaction = $paymentService->createOrderPayment($order, PaymentMethod::TPIX, [
                'metadata' => ['source' => $this->source, 'checkout_group' => $order->checkout_group],
            ]);
            $result = $paymentService->processPayment($transaction, []);

            if (! ($result['success'] ?? false)) {
                $message = (string) ($result['message'] ?? '');
                Log::warning('Shop checkout: tpix quote failed', ['order_id' => $order->id, 'message' => $message]);

                return [
                    'order_id' => (int) $order->id,
                    'payment_method' => PaymentMethod::TPIX,
                    'status' => 'error',
                    'message' => str_contains($message, 'TPIX')
                        ? $message
                        : 'ออกยอดชำระด้วย TPIX ไม่สำเร็จ กรุณากดชำระเงินอีกครั้งจากหน้าคำสั่งซื้อ',
                ];
            }

            return ShopPresenter::payment($result['transaction'], $result['data'] ?? []);
        } catch (\Throwable $e) {
            Log::error('Shop checkout: tpix exception', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return [
                'order_id' => (int) $order->id,
                'payment_method' => PaymentMethod::TPIX,
                'status' => 'error',
                'message' => 'ออกยอดชำระด้วย TPIX ไม่สำเร็จ กรุณากดชำระเงินอีกครั้งจากหน้าคำสั่งซื้อ',
            ];
        }
    }

    /**
     * @param  array<int, Order>  $orders
     * @param  array<int, array<string, mixed>>  $payments
     * @return array<string, mixed>
     */
    private function presentResult(User $user, array $orders, string $paymentMethod, array $payments): array
    {
        $ordersOut = [];
        $total = 0.0;
        foreach ($orders as $order) {
            $fresh = $order->fresh(['items', 'store']) ?? $order;
            $ordersOut[] = ShopPresenter::order($fresh);
            $total += (float) $fresh->total_amount;
        }

        $result = [
            'checkout_id' => $orders[0]->checkout_group ?? null,
            'orders' => $ordersOut,
            'order_ids' => array_map(fn (Order $o) => (int) $o->id, $orders),
            'total_amount' => round($total, 2),
            // คีย์แบบเดิมสำหรับแอปรุ่นก่อน (อ่าน data.orderId / data.orderNumber / data.total) — ออเดอร์แรกของการสั่ง
            'orderId' => isset($orders[0]) ? (int) $orders[0]->id : null,
            'orderNumber' => $orders[0]->order_number ?? null,
            'total' => round($total, 2),
            'payment_method' => $paymentMethod,
            'payment_status' => match ($paymentMethod) {
                PaymentMethod::WALLET => 'paid',
                PaymentMethod::COD => 'cod',
                default => 'pending',
            },
            'payments' => $payments,
        ];

        if ($paymentMethod === PaymentMethod::WALLET) {
            $result['wallet_balance'] = round((float) (Wallet::personal()->where('user_id', $user->id)->value('balance') ?? 0), 2);
        }

        return $result;
    }

    /**
     * พร้อมเพย์เปิดใช้งานอยู่หรือไม่ (ตามรายการวิธีชำระของระบบ)
     */
    private function isPromptPayAvailable(): bool
    {
        try {
            foreach (app(PaymentService::class)->getAvailablePaymentMethods() as $method) {
                if (($method['id'] ?? null) === PaymentMethod::PROMPTPAY) {
                    return (bool) ($method['enabled'] ?? false);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Shop checkout: read payment methods failed', ['error' => $e->getMessage()]);
        }

        return false;
    }

    /**
     * ไรเดอร์รอบ 2 (social): ไรเดอร์ที่ผู้ซื้อล็อกเรียก (null = ไม่ได้ขอ)
     * ต้องส่งด้วยไรเดอร์ + ให้หัวใจไรเดอร์คนนั้นครบ rider.lock_min_hearts → ไม่ผ่าน 422 RIDER_LOCK_NOT_ALLOWED
     *
     * @throws ShopException
     */
    private function preferredRiderFor(User $user, array $input, string $deliveryMethod): ?int
    {
        try {
            return app(RiderSocialService::class)->resolveCheckoutLock($user, $input['preferred_rider_id'] ?? null, $deliveryMethod === 'rider');
        } catch (RiderSocialException $e) {
            throw ShopException::make($e->errorCode, $e->getMessage(), $e->httpStatus, $e->data);
        }
    }

    /**
     * ไรเดอร์รอบ 2 (social): บันทึกไรเดอร์ที่ล็อกเรียกลงออเดอร์ที่ส่งด้วยไรเดอร์ (ตอนร้านเรียกไรเดอร์ → ข้อเสนอเฉพาะคนนั้นก่อน)
     */
    private function applyPreferredRider(Order $order, ?int $riderId): void
    {
        if ($riderId === null || $order->delivery_method !== 'rider' || ! $order->shipping_address_id) {
            return;
        }

        $order->forceFill(['preferred_rider_id' => $riderId]);
        // 💛 (2026-12-20) เก็บว่าใครล็อก + เมื่อไร (แอดมิน/ร้านเห็น)
        app(\App\Services\Rider\CustomerRiderLockService::class)->stampCheckoutLock($order, (int) $order->user_id);
        $order->saveQuietly();
    }

    /**
     * sha256 ของ Idempotency-Key (null = ไม่ได้ส่ง/ว่าง/ยาวเกิน 100 → ไม่ใช้ idempotency)
     */
    private function idempotencyHash(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        $key = trim($key);
        if ($key === '' || strlen($key) > 100) {
            return null;
        }

        return hash('sha256', $key);
    }

    /**
     * ผลของการสั่งซื้อเดิมที่ใช้คีย์นี้ (จากตาราง) — null = คีย์นี้ยังไม่เคยสร้างออเดอร์
     *
     * มีผลตอบกลับที่บันทึกไว้ → คืนตามนั้น
     * ไม่มี (เช่นโปรเซสตายหลัง commit ก่อนบันทึก) → ประกอบใหม่จากออเดอร์ของ checkout_group เดิม
     *
     * @return array<string, mixed>|null
     *
     * @throws ShopException ORDER_NOT_FOUND เมื่อคีย์ถูกใช้แล้วแต่ไม่พบออเดอร์ (ห้ามสร้างใหม่ทับ)
     */
    private function replayFromDatabase(User $user, string $keyHash, bool $allowRebuild = true): ?array
    {
        $row = ShopCheckoutIdempotencyKey::where('user_id', $user->id)->where('key_hash', $keyHash)->first();
        if (! $row) {
            return null;
        }

        if (($saved = $row->decodedResponse()) !== null) {
            return $saved;
        }

        if (! $allowRebuild) {
            return null;
        }

        $orders = Order::withTrashed()
            ->where('user_id', $user->id)
            ->where('checkout_group', $row->checkout_group)
            ->orderBy('id')
            ->get()
            ->all();

        if ($orders === []) {
            throw ShopException::make(
                ShopException::ORDER_NOT_FOUND,
                'คำสั่งซื้อนี้ถูกส่งไปแล้ว กรุณาตรวจสอบที่หน้าคำสั่งซื้อของฉัน',
                409
            );
        }

        $paymentMethod = PaymentMethod::normalize((string) $orders[0]->payment_method);
        $payments = [];
        if (in_array($paymentMethod, [PaymentMethod::PROMPTPAY, PaymentMethod::TPIX], true)) {
            foreach ($orders as $order) {
                $payments[] = $this->existingPayment($order, $paymentMethod);
            }
        }

        // ไม่บันทึกผลที่ประกอบใหม่ — ครั้งหน้าประกอบจากสถานะล่าสุดอีกรอบ (เช่น ผู้ซื้อกดชำระใหม่แล้ว)
        return $this->presentResult($user, $orders, $paymentMethod, $payments);
    }

    /**
     * รายการชำระที่ยังรอจ่ายของออเดอร์ (ใช้ตอบคำขอซ้ำ — ไม่สร้าง QR ใหม่)
     *
     * @return array<string, mixed>
     */
    private function existingPayment(Order $order, string $paymentMethod): array
    {
        $transaction = PaymentTransaction::where('type', 'order_payment')
            ->where('order_id', $order->id)
            ->whereIn('status', ['pending', 'processing', 'completed'])
            ->latest('id')
            ->first();

        if ($transaction) {
            return ShopPresenter::payment($transaction);
        }

        return [
            'order_id' => (int) $order->id,
            'payment_method' => $paymentMethod,
            'status' => 'error',
            'message' => 'ยังไม่มีรายการชำระเงิน กรุณากดชำระเงินอีกครั้งจากหน้าคำสั่งซื้อ',
        ];
    }

    /**
     * บันทึกผลตอบกลับลงแถวของคีย์ (หลัง commit) — บันทึกไม่ได้ไม่ทำให้การสั่งซื้อล้ม (ประกอบใหม่จากออเดอร์ได้)
     *
     * @param  array<string, mixed>  $result
     */
    private function rememberResponse(User $user, string $keyHash, array $result): void
    {
        try {
            ShopCheckoutIdempotencyKey::where('user_id', $user->id)
                ->where('key_hash', $keyHash)
                ->whereNull('response')
                ->update(['response' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)]);
        } catch (\Throwable $e) {
            Log::warning('Shop checkout: save idempotent response failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
