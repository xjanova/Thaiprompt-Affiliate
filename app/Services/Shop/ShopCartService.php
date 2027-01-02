<?php

namespace App\Services\Shop;

use App\Exceptions\RiderJobException;
use App\Exceptions\ShopException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\DeliveryFeeCalculator;
use App\Services\Live\LiveOfferService;
use App\Services\Pricing\PricingEngine;
use App\Services\ShippingService;
use App\Services\TpixPay\TpixPriceService;
use App\Support\Shop\PaymentMethod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ตะกร้าสินค้าฝั่ง server ของแอป (SHOP-03 — ตะกร้าใน DB เป็นแหล่งข้อมูลเดียว)
 *
 * - ราคา/ค่าส่ง/ส่วนลดคำนวณที่ server ทั้งหมด แอปแสดงตามที่ได้รับเท่านั้น
 * - แบ่งตะกร้าเป็นกลุ่มตามร้าน (1 ร้าน = 1 ออเดอร์ตอน checkout) เพื่อให้ร้านเห็นเฉพาะของตัวเอง
 *   และส่งด้วยไรเดอร์ได้ (ไรเดอร์ 1 งาน = รับของ 1 ร้าน)
 * - ค่าส่งพัสดุ = ShippingService (สูตรเดียวกับเว็บ) · ค่าส่งไรเดอร์ = DeliveryFeeCalculator (ระยะทางจริง)
 */
class ShopCartService
{
    /** จำนวนสูงสุดต่อ 1 รายการในตะกร้า */
    public const MAX_LINE_QUANTITY = 99;

    /** จำนวนรายการสูงสุดในตะกร้า (กันตะกร้าบวมจนคำนวณช้า) */
    public const MAX_LINES = 50;

    /** เหตุผลที่ปิดเก็บเงินปลายทางกับไรเดอร์ (สัญญากลางไรเดอร์รอบ 2 — ข้อความเดียวกันทั้งร้านค้าและตลาดไทยพร้อม) */
    public const COD_PREPAID_REASON = 'ส่งด้วยไรเดอร์ต้องชำระก่อน เงินพักไว้ปลอดภัยจนคุณได้รับของ';

    private ?ExpressDeliveryService $express = null;

    public function __construct(
        private readonly ShippingService $shipping,
        private readonly DeliveryFeeCalculator $deliveryFees,
        private readonly CouponService $coupons,
    ) {}

    // =====================================================
    // แก้ไขตะกร้า
    // =====================================================

    /**
     * ตะกร้าของผู้ใช้ (สร้างให้ถ้ายังไม่มี)
     */
    public function cartFor(User $user): Cart
    {
        $cart = Cart::where('user_id', $user->id)->orderBy('id')->first();

        if ($cart) {
            return $cart;
        }

        try {
            return Cart::create(['user_id' => $user->id, 'session_id' => null]);
        } catch (\Illuminate\Database\QueryException $e) {
            // สร้างพร้อมกัน 2 คำขอ → unique(user_id, deleted_at) ไม่ได้กันเพราะ NULL — อ่านอีกครั้ง
            $existing = Cart::where('user_id', $user->id)->orderBy('id')->first();
            if ($existing) {
                return $existing;
            }

            throw $e;
        }
    }

    /**
     * เพิ่มสินค้าลงตะกร้า (สินค้า+ตัวเลือกเดียวกันรวมเป็นแถวเดียว)
     *
     * @param  array<string, mixed>|null  $attributes  ตัวเลือกสินค้า เช่น {"สี":"แดง"}
     *
     * @throws ShopException PRODUCT_NOT_FOUND|PRODUCT_UNAVAILABLE|AFFILIATE_PRODUCT|OUT_OF_STOCK
     */
    public function addItem(User $user, int $productId, int $quantity, ?array $attributes = null): CartItem
    {
        $quantity = max(1, min(self::MAX_LINE_QUANTITY, $quantity));
        $canonical = $this->canonicalAttributes($attributes);
        $cart = $this->cartFor($user);

        return DB::transaction(function () use ($user, $cart, $productId, $quantity, $canonical) {
            Cart::whereKey($cart->id)->lockForUpdate()->first();

            $product = Product::whereKey($productId)->lockForUpdate()->first();
            if (! $product) {
                throw ShopException::make(ShopException::PRODUCT_NOT_FOUND, 'ไม่พบสินค้านี้', 404);
            }

            $this->assertPurchasable($product);

            // 🚫 ของร้านตัวเอง → บอกตั้งแต่หยิบใส่ตะกร้า (หน้าสั่งซื้อตรวจซ้ำอีกครั้ง)
            if (in_array((int) $user->id, [(int) $product->seller_id, (int) ($product->resolveStore()?->user_id ?? 0)], true)) {
                throw ShopException::make(ShopException::SELF_PURCHASE, 'ไม่สามารถสั่งซื้อสินค้าของร้านตัวเองได้', 403, ['product_id' => (int) $product->id]);
            }

            $lines = CartItem::where('cart_id', $cart->id)->get();

            if ($lines->count() >= self::MAX_LINES && ! $lines->contains(fn ($l) => (int) $l->product_id === (int) $product->id)) {
                throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'ตะกร้ามีสินค้าครบ '.self::MAX_LINES.' รายการแล้ว กรุณาสั่งซื้อหรือลบบางรายการก่อน', 422);
            }

            $existing = $lines->first(function (CartItem $line) use ($product, $canonical) {
                return (int) $line->product_id === (int) $product->id
                    && $this->canonicalAttributes($line->getAttribute('attributes')) === $canonical;
            });

            $newLineQty = min(self::MAX_LINE_QUANTITY, ($existing ? (int) $existing->quantity : 0) + $quantity);
            $otherLinesQty = (int) $lines
                ->filter(fn ($l) => (int) $l->product_id === (int) $product->id && (! $existing || $l->id !== $existing->id))
                ->sum('quantity');

            $this->assertStock($product, $otherLinesQty + $newLineQty);

            $price = round((float) $product->price, 2);
            $decoded = $canonical !== null ? json_decode($canonical, true) : null;

            if ($existing) {
                $existing->update(['quantity' => $newLineQty, 'price' => $price]);

                return $existing->fresh();
            }

            return CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'quantity' => $newLineQty,
                'price' => $price,
                'attributes' => $decoded,
            ]);
        });
    }

    /**
     * ตั้งจำนวนของรายการในตะกร้า (0 = ลบ)
     *
     * @throws ShopException CART_ITEM_NOT_FOUND|OUT_OF_STOCK|PRODUCT_UNAVAILABLE
     */
    public function updateItem(User $user, int $itemId, int $quantity): void
    {
        $quantity = max(0, min(self::MAX_LINE_QUANTITY, $quantity));

        DB::transaction(function () use ($user, $itemId, $quantity) {
            $item = $this->ownedItem($user, $itemId, true);

            if ($quantity === 0) {
                $item->forceDelete();

                return;
            }

            $product = Product::whereKey($item->product_id)->lockForUpdate()->first();
            if (! $product) {
                $item->forceDelete();
                throw ShopException::make(ShopException::PRODUCT_NOT_FOUND, 'สินค้านี้ถูกลบแล้ว จึงนำออกจากตะกร้าให้', 404);
            }

            // ลดจำนวนได้เสมอ (ให้ผู้ใช้ปรับให้พอดีสต็อก) · เพิ่มจำนวนต้องผ่านการตรวจ
            if ($quantity > (int) $item->quantity) {
                $this->assertPurchasable($product);

                $otherQty = (int) CartItem::where('cart_id', $item->cart_id)
                    ->where('product_id', $item->product_id)
                    ->where('id', '!=', $item->id)
                    ->sum('quantity');

                $this->assertStock($product, $otherQty + $quantity);
            }

            $item->update(['quantity' => $quantity, 'price' => round((float) $product->price, 2)]);
        });
    }

    /**
     * ลบรายการออกจากตะกร้า
     *
     * @throws ShopException CART_ITEM_NOT_FOUND
     */
    public function removeItem(User $user, int $itemId): void
    {
        $this->ownedItem($user, $itemId)->forceDelete();
    }

    /**
     * ล้างตะกร้า (ลบจริง — soft delete หลายแถวพร้อมกันชน unique(cart_id, product_id, deleted_at))
     */
    public function clear(User $user): int
    {
        $cart = Cart::where('user_id', $user->id)->first();
        if (! $cart) {
            return 0;
        }

        return CartItem::withTrashed()->where('cart_id', $cart->id)->forceDelete();
    }

    // =====================================================
    // คำนวณตะกร้า
    // =====================================================

    /**
     * รายการในตะกร้าพร้อมสินค้า (รวมสินค้าที่ถูกลบ เพื่อแจ้งผู้ใช้ว่าไม่พร้อมขาย)
     *
     * @return Collection<int, CartItem>
     */
    public function lines(Cart $cart, bool $lock = false): Collection
    {
        $query = CartItem::where('cart_id', $cart->id)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        $items = $query->get();
        if ($items->isEmpty()) {
            return $items;
        }

        $productQuery = Product::withTrashed()
            ->with(['store', 'category'])
            ->whereIn('id', $items->pluck('product_id')->unique()->all())
            ->orderBy('id');
        if ($lock) {
            $productQuery->lockForUpdate();
        }
        $products = $productQuery->get()->keyBy('id');

        return $items->each(fn (CartItem $item) => $item->setRelation('product', $products->get($item->product_id)));
    }

    /**
     * เหตุผลที่รายการนี้สั่งไม่ได้ (null = สั่งได้)
     *
     * @param  int  $productTotalQty  จำนวนรวมของสินค้านี้ทุกแถวในตะกร้า
     */
    public function lineBlockReason(CartItem $item, int $productTotalQty): ?string
    {
        $product = $item->product;
        if (! $product) {
            return 'สินค้านี้ถูกลบแล้ว';
        }

        $reason = $product->purchaseBlockReason();
        if ($reason !== null) {
            return $reason;
        }

        if (! $product->isInStock()) {
            return 'สินค้าหมด';
        }

        if ($product->track_inventory && $productTotalQty > (int) $product->stock_quantity) {
            return 'สินค้าเหลือ '.max(0, (int) $product->stock_quantity).' ชิ้น กรุณาลดจำนวน';
        }

        return null;
    }

    /**
     * ช่องทางราคาของกลุ่มร้าน (เจ้าของสั่ง 2026-12-19)
     *
     * รับที่ร้าน (กลุ่มที่มีของต้องรับ) = ราคาร้าน ไม่มี GP · อื่น ๆ (พัสดุ/ไรเดอร์/ดิจิทัลล้วน) = ราคาออนไลน์
     * ต้องตรงกับ delivery_method ที่ applyDelivery() ตั้งให้กลุ่ม (pickup เฉพาะกลุ่มที่มีของต้องรับ)
     */
    public static function priceChannelFor(string $deliveryMethod, bool $hasPhysical): string
    {
        return $deliveryMethod === Order::DELIVERY_PICKUP && $hasPhysical
            ? PricingEngine::CHANNEL_PICKUP
            : PricingEngine::CHANNEL_ONLINE;
    }

    /**
     * ราคาต่อหน่วยตามช่องทาง — คิดที่ server เสมอ ไม่เชื่อราคาจากแอป/ฟอร์ม/ราคาที่จำไว้ในตะกร้า
     *
     * - รับที่ร้าน: ราคาร้าน (products.store_price)
     * - ออนไลน์: ราคาร้าน × (1 + GP ปัจจุบัน) — ร้านได้ราคาร้านเต็มแม้ price ยังซิงก์ไม่ทัน
     * - ร้านจด VAT (2026-12-25): ทั้งสองช่องทางรวม VAT ในราคาแล้ว ไม่บวกเพิ่มตอนชำระ · ร้านไม่จด VAT ไม่มี VAT
     *   ข้อมูลเก่าที่ไม่มี store_price / สินค้า affiliate = price เดิม (ไม่บวกซ้ำบนราคาที่ลูกค้าเห็นอยู่แล้ว)
     *
     * @param  PricingEngine|null  $engine  ส่ง instance เดิมมาเมื่อคิดหลายแถว (memo ค่าตั้ง)
     */
    public function unitPriceForChannel(Product $product, string $channel, ?PricingEngine $engine = null): float
    {
        return ($engine ?? app(PricingEngine::class))->productUnitPrice($product, $channel);
    }

    /**
     * แบ่งรายการที่สั่งได้เป็นกลุ่มตามร้าน พร้อมค่าส่งตามวิธีจัดส่ง
     *
     * ราคาต่อหน่วยตามช่องทางของกลุ่ม (รับที่ร้าน = ราคาร้าน · ส่ง = ราคาออนไลน์) แล้วจึงใช้ราคาไลฟ์ถ้าถูกกว่า
     * แต่ละกลุ่มมี price_channel · แต่ละบรรทัดมี normal_price (ราคาปกติของช่องทาง) และ pickup_unit_price
     *
     * @param  Collection<int, CartItem>  $lines  เฉพาะรายการที่สั่งได้
     * @param  User|null  $buyer  ผู้ซื้อ (ใช้นับสิทธิ์ราคาไลฟ์ต่อคน — ไม่ส่ง = ไม่หักที่เคยซื้อ)
     * @param  bool  $pos  รายการจากเครื่อง POS (ส่งด้วยไรเดอร์ได้ · เว็บและแอปใช้ส่งของด่วนแทน)
     * @return array<int, array<string, mixed>>
     */
    public function buildGroups(Collection $lines, ?ShippingAddress $address, string $deliveryMethod, ?User $buyer = null, bool $pos = false): array
    {
        $groups = [];
        $groupOfLine = [];
        $engine = app(PricingEngine::class);

        // 1) แบ่งกลุ่มตามร้านก่อน → รู้ว่ากลุ่มมีของต้องรับไหม (ช่องทางราคา) ก่อนคิดราคา
        foreach ($lines as $item) {
            $product = $item->product;
            $store = $product->resolveStore();
            $key = $store ? 'store:'.$store->id : 'seller:'.(int) $product->seller_id;

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'store_id' => $store ? (int) $store->id : null,
                    'store' => $store,
                    'store_name' => $store ? (string) $store->store_name : 'ร้านค้าทางการ',
                    'seller_id' => (int) $product->seller_id,
                    'lines' => [],
                    'subtotal' => 0.0,
                    'has_physical' => false,
                    // 🧾 VAT ที่รวมอยู่ในราคาของร้านนี้ (%) · ร้านไม่จด VAT = 0 → ไม่คิดและไม่แสดง VAT
                    'vat_rate' => $engine->productVatRate($product),
                ];
            }

            $groups[$key]['has_physical'] = $groups[$key]['has_physical'] || ! $product->is_virtual;
            $groupOfLine[(int) $item->id] = $key;
        }

        foreach ($groups as $key => $group) {
            $groups[$key]['price_channel'] = self::priceChannelFor($deliveryMethod, (bool) $group['has_physical']);
        }

        // 2) ราคาปกติตามช่องทาง (คิดใหม่ที่ server) แล้วจัดสรรราคาไลฟ์บนฐานนั้น
        // 🔴 ไลฟ์สด (2026-12-17): สินค้าในไลฟ์ที่ขายได้อยู่ ได้ราคาไลฟ์ตามสิทธิ์ (โควตา + จำกัดต่อคน คิดรวมทั้งตะกร้า)
        $prices = [];
        $liveInput = [];
        foreach ($lines as $item) {
            $id = (int) $item->id;
            $channel = $groups[$groupOfLine[$id]]['price_channel'];
            $pickup = $this->unitPriceForChannel($item->product, PricingEngine::CHANNEL_PICKUP, $engine);
            $normal = $channel === PricingEngine::CHANNEL_PICKUP
                ? $pickup
                : $this->unitPriceForChannel($item->product, PricingEngine::CHANNEL_ONLINE, $engine);

            $prices[$id] = ['normal' => $normal, 'pickup' => $pickup];
            $liveInput[] = ['key' => $id, 'product' => $item->product, 'quantity' => (int) $item->quantity, 'normal_price' => $normal];
        }

        $livePrices = $liveInput === [] ? [] : app(LiveOfferService::class)->priceLines($liveInput, $buyer);

        foreach ($lines as $item) {
            $id = (int) $item->id;
            $key = $groupOfLine[$id];
            $qty = (int) $item->quantity;
            $live = $livePrices[$id];
            $unitPrice = $live['unit_price'];

            $groups[$key]['lines'][] = [
                'line_key' => $id,
                'cart_item' => $item,
                'product' => $item->product,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $qty, 2),
                'live_listing' => $live['listing'],
                'is_live_price' => $live['is_live_price'],
                // ราคาปกติของช่องทางกลุ่ม (ฐานของราคาไลฟ์ — ตอนจองโควตาตรวจซ้ำด้วยฐานเดียวกัน)
                'normal_price' => $prices[$id]['normal'],
                // ราคารับที่ร้าน (ให้แอปแสดงเมื่อผู้ซื้อสลับไปรับที่ร้าน)
                'pickup_unit_price' => $prices[$id]['pickup'],
            ];
            $groups[$key]['subtotal'] = round($groups[$key]['subtotal'] + $unitPrice * $qty, 2);
        }

        foreach ($groups as $key => $group) {
            $groups[$key] = $this->applyDelivery($group, $address, $deliveryMethod, $pos);
        }

        return array_values($groups);
    }

    /**
     * ค่าส่ง + ความพร้อมของไรเดอร์/COD ของกลุ่มร้าน
     *
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private function applyDelivery(array $group, ?ShippingAddress $address, string $deliveryMethod, bool $pos): array
    {
        /** @var VendorStore|null $store */
        $store = $group['store'];

        // ความพร้อมของไรเดอร์ (คำนวณเสมอเพื่อให้แอปแสดงตัวเลือกได้)
        // fee = ที่ผู้ซื้อจ่ายจริง (buyer_fee) · fee_full = ค่าส่งเต็ม · ร้านเติมโบนัส/ออกค่าส่งให้ได้ (ไรเดอร์รอบ 2)
        // subsidy_capped / bonus_capped = ร้านออกค่าส่ง/โบนัสได้ไม่เต็มที่ตั้งไว้ เพราะเกินรายได้ของร้านจากออเดอร์นี้ (C1)
        $rider = [
            'available' => false, 'reason' => null, 'fee' => null, 'distance_km' => null, 'estimated_minutes' => null,
            'fee_full' => null, 'distance_source' => null, 'route_polyline' => null, 'rider_earnings' => null,
            'shop_bonus' => null, 'shop_subsidy' => null, 'rider_total' => null, 'surcharge' => null,
            'free_delivery' => DeliveryFeeCalculator::storeFreeDelivery($store),
            'subsidy_capped' => false, 'bonus_capped' => false,
            // ⏱️ (2026-12-23) ช่วงเวลาที่ลูกค้าจะได้ของ (นาที) = เตรียมของ + ไรเดอร์ไปร้าน + วิ่งส่ง
            'prep_minutes' => null, 'rider_to_shop_minutes' => null, 'eta_min_minutes' => null, 'eta_max_minutes' => null,
        ];

        // 🏬 ของที่ส่งตรงจาก Lazada ไม่ได้อยู่ที่ร้าน → ไม่มีของให้ไรเดอร์หรือลูกค้ามารับ ส่งเป็นพัสดุอย่างเดียว
        $fromOutside = collect($group['lines'])->contains(fn ($line) => TpixPriceService::isExternalProduct($line['product']));

        if (! $group['has_physical']) {
            $rider['reason'] = 'สินค้าดิจิทัลไม่ต้องจัดส่ง';
        } elseif ($fromOutside) {
            $rider['reason'] = 'สินค้าจาก Lazada ส่งเป็นพัสดุถึงบ้านเท่านั้น';
        } elseif (! $pos) {
            // 📦 (2026-12-30) ร้าน e-commerce ส่งด่วนด้วยงานเรียกคนส่งของ ไม่ใช้สูตรค่าส่งอาหารของไรเดอร์
            $rider['reason'] = 'ร้านค้าเปลี่ยนเป็น "ส่งของด่วน" แล้ว';
        } elseif (! $store || ! $store->canUseRiderDelivery()) {
            $rider['reason'] = 'ร้านนี้ยังไม่เปิดส่งด้วยไรเดอร์';
        } elseif (! $address) {
            $rider['reason'] = 'กรุณาเลือกที่อยู่จัดส่ง';
        } elseif (! $address->hasLocation()) {
            $rider['reason'] = 'ที่อยู่นี้ยังไม่ได้ปักหมุดตำแหน่ง';
        } else {
            try {
                $quote = $this->deliveryFees->quote(
                    (float) $store->pickup_latitude,
                    (float) $store->pickup_longitude,
                    (float) $address->latitude,
                    (float) $address->longitude,
                    $store
                );

                $rider['distance_km'] = (float) $quote['distance_km'];
                $rider['estimated_minutes'] = (int) $quote['estimated_duration_minutes'];
                foreach (['prep_minutes', 'rider_to_shop_minutes', 'eta_min_minutes', 'eta_max_minutes'] as $etaKey) {
                    $rider[$etaKey] = isset($quote[$etaKey]) ? (int) $quote[$etaKey] : null;
                }
                $rider['distance_source'] = $quote['distance_source'];
                $rider['route_polyline'] = $quote['route_polyline'];

                if ($quote['within_service_area']) {
                    // เพดาน: ค่าส่งที่ร้านออก + โบนัส ≤ รายได้สุทธิของร้านจากออเดอร์นี้ (ส่วนเกินผู้ซื้อจ่าย/ตัดโบนัส)
                    if ((float) $quote['shop_subsidy'] > 0 || (float) $quote['shop_bonus'] > 0) {
                        $quote = DeliveryFeeCalculator::capShopCosts($quote, $this->expectedShopNet($group));
                    }

                    $rider['available'] = true;
                    $rider['fee'] = round((float) $quote['buyer_fee'], 2);
                    $rider['fee_full'] = round((float) $quote['total_fee'], 2);
                    $rider['rider_earnings'] = round((float) $quote['rider_earnings'], 2);
                    $rider['shop_bonus'] = round((float) $quote['shop_bonus'], 2);
                    $rider['shop_subsidy'] = round((float) $quote['shop_subsidy'], 2);
                    $rider['rider_total'] = round((float) $quote['rider_total'], 2);
                    $rider['surcharge'] = round((float) $quote['surcharge'], 2);
                    $rider['free_delivery'] = (bool) $quote['free_delivery'];
                    $rider['subsidy_capped'] = (bool) ($quote['subsidy_capped'] ?? false);
                    $rider['bonus_capped'] = (bool) ($quote['bonus_capped'] ?? false);
                } else {
                    $rider['reason'] = 'ที่อยู่อยู่นอกพื้นที่ส่งของไรเดอร์ (ไม่เกิน '.number_format((float) $quote['max_distance_km'], 0).' กม.)';
                }
            } catch (RiderJobException $e) {
                $rider['reason'] = $e->getMessage();
            } catch (\Throwable $e) {
                Log::warning('ShopCart: rider quote failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);
                $rider['reason'] = 'คำนวณค่าส่งไรเดอร์ไม่ได้ในขณะนี้';
            }
        }

        // ค่าส่งพัสดุ (สูตรเดียวกับเว็บ)
        $parcelFee = 0.0;
        if ($group['has_physical']) {
            $shippingItems = collect($group['lines'])->map(fn ($line) => (object) [
                'product' => $line['product'],
                'quantity' => $line['quantity'],
            ]);
            $parcelFee = round((float) ($this->shipping->calculateForCart($shippingItems)['total_shipping'] ?? 0), 2);
        }

        // 🏪 รับที่ร้าน (คำนวณเสมอเพื่อให้แอปแสดงตัวเลือกได้) — ไม่มีค่าส่ง ผู้ซื้อไปรับเองตามที่อยู่ร้าน
        $pickup = ['available' => false, 'reason' => null, 'point' => null, 'cash' => false];
        if (! $group['has_physical']) {
            $pickup['reason'] = 'สินค้าดิจิทัลไม่ต้องรับที่ร้าน';
        } elseif ($fromOutside) {
            $pickup['reason'] = 'สินค้าจาก Lazada ส่งเป็นพัสดุถึงบ้านเท่านั้น';
        } elseif (! $store || ! $store->canOfferStorePickup()) {
            $pickup['reason'] = 'ร้านนี้ยังไม่เปิดให้รับสินค้าที่ร้าน';
        } else {
            $pickup['available'] = true;
            $pickup['point'] = $store->storePickupPoint();
            $pickup['cash'] = $store->acceptsPickupCash();
        }

        // ของดิจิทัลล้วนไม่มีวิธีส่ง = parcel เสมอ
        $method = $group['has_physical'] ? $deliveryMethod : Order::DELIVERY_PARCEL;

        $group['delivery_method'] = $method;
        $group['shipping_fee'] = $this->feeWithVat($group, match ($method) {
            Order::DELIVERY_RIDER => (float) ($rider['fee'] ?? 0),
            // 📦 ส่งของด่วน: ออเดอร์ไม่มีค่าส่ง ผู้ซื้อจ่ายค่าเรียกและค่าวิ่งตอนเรียกคนส่ง
            Order::DELIVERY_PICKUP, Order::DELIVERY_EXPRESS => 0.0,
            default => $parcelFee,
        });
        $group['parcel_fee'] = $this->feeWithVat($group, $parcelFee);
        // ยอดใน rider เป็นยอดก่อน VAT (ฐานแบ่งเงินไรเดอร์/ร้าน) — ที่ส่งให้ผู้ซื้อเห็นใช้ riderForBuyer()
        $group['rider'] = $rider;
        $group['pickup'] = $pickup;
        $group['express'] = $this->express()->quote($store, (bool) $group['has_physical'], $fromOutside, $address);
        $group['cod'] = $this->codFor($group);

        return $group;
    }

    /** ตัวเดียวตลอดคำขอ (จำผลตรวจหมวดและคนส่งในย่านร้านไว้) */
    private function express(): ExpressDeliveryService
    {
        return $this->express ??= app(ExpressDeliveryService::class);
    }

    /**
     * 🧾 ค่าส่งที่ผู้ซื้อเห็นและจ่าย — ร้านจด VAT รวม VAT แล้ว (ค่าส่ง 40 → 42.80) · ร้านไม่จด VAT เท่าเดิม
     *
     * @param  array<string, mixed>  $group
     */
    private function feeWithVat(array $group, float $fee): float
    {
        return app(PricingEngine::class)->priceWithVat($fee, (float) ($group['vat_rate'] ?? 0));
    }

    /**
     * ข้อมูลไรเดอร์ของกลุ่มสำหรับแสดงให้ผู้ซื้อ — ค่าส่งและส่วนที่ร้านออกให้เป็นยอดรวม VAT เหมือนค่าส่งที่จ่ายจริง
     *
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private function riderForBuyer(array $group): array
    {
        $rider = $group['rider'];

        if ((float) ($group['vat_rate'] ?? 0) > 0) {
            foreach (['fee', 'fee_full', 'surcharge'] as $key) {
                if ($rider[$key] !== null) {
                    $rider[$key] = $this->feeWithVat($group, (float) $rider[$key]);
                }
            }
            if ($rider['fee'] !== null && $rider['fee_full'] !== null) {
                // ค่าส่งเต็ม = ที่ผู้ซื้อจ่าย + ที่ร้านออก ลงตัวทุกสตางค์
                $rider['shop_subsidy'] = round(max(0.0, $rider['fee_full'] - $rider['fee']), 2);
            }
        }

        return $rider;
    }

    /**
     * 🧾 VAT ที่รวมอยู่ในยอดชำระของกลุ่มร้านนี้ (ร้านไม่จด VAT = 0) — ใช้ทั้งใบเสนอราคาและตอนสร้างออเดอร์
     *
     * คิดทีละบรรทัดหลังหักส่วนลด + ค่าส่งที่จ่ายจริง เพราะระบบแบ่งเงินถอด VAT ทีละบรรทัดเหมือนกัน
     * → เงินร้าน + GP + ค่าส่ง + VAT รวมกันเท่ายอดที่ลูกค้าจ่ายทุกสตางค์
     *
     * @param  array<string, mixed>  $group  ผลจาก buildGroups()
     * @param  array<int|string, float>  $lineDiscounts  line_key => ส่วนลดคูปองของร้าน
     */
    public function vatIncludedIn(array $group, array $lineDiscounts = [], float $shippingDiscount = 0.0): float
    {
        $rate = (float) ($group['vat_rate'] ?? 0);
        if ($rate <= 0) {
            return 0.0;
        }

        $engine = app(PricingEngine::class);
        $vat = $engine->vatInPrice(round((float) $group['shipping_fee'] - $shippingDiscount, 2), $rate);
        foreach ($group['lines'] as $line) {
            $vat += $engine->vatInPrice(round((float) $line['line_total'] - (float) ($lineDiscounts[$line['line_key']] ?? 0), 2), $rate);
        }

        return round($vat, 2);
    }

    /**
     * COD ของกลุ่มร้าน — 💵 (เจ้าของสั่ง 2027-01-02) จ่ายเงินสดได้เฉพาะเลือกรับเองที่ร้าน และร้านเปิดรับเงินสดไว้
     *
     * ของที่ต้องจัดส่งทุกแบบยังต้องจ่ายก่อน (2026-12-17) · คงโครง cod {available, reason, limit} เดิมไว้ให้แอป
     *
     * @param  array<string, mixed>  $group  ต้องมี delivery_method + pickup แล้ว
     * @return array{available: bool, reason: ?string, limit: float}
     */
    private function codFor(array $group): array
    {
        if (($group['delivery_method'] ?? null) !== Order::DELIVERY_PICKUP) {
            return ['available' => false, 'reason' => PaymentMethod::COD_DISABLED_MESSAGE, 'limit' => 0.0];
        }

        $cash = ! empty($group['pickup']['cash']);

        return ['available' => $cash, 'reason' => $cash ? null : PaymentMethod::PICKUP_CASH_UNAVAILABLE, 'limit' => 0.0];
    }

    /**
     * รายได้สุทธิที่ร้านคาดว่าจะได้จากกลุ่มนี้ (ฐานของเพดานต้นทุนไรเดอร์ — C1)
     *
     * สูตรเดียวกับตอนแบ่งเงิน (OrderDistributionService::computeItem): ต่อบรรทัด = ยอดหลังส่วนลดร้าน − VAT ในราคา − GP − ค่าแนะนำ
     * ตามอัตราปัจจุบันของ PricingEngine และช่องทางของกลุ่ม (price_channel) · รวมแล้วไม่ติดลบ
     *
     * @param  array<string, mixed>  $group
     * @param  array<int|string, float>  $lineDiscounts  line_key => ส่วนลดของร้าน (คูปองร้าน)
     */
    public function expectedShopNet(array $group, array $lineDiscounts = []): float
    {
        $engine = app(PricingEngine::class);
        $channel = (string) ($group['price_channel'] ?? PricingEngine::CHANNEL_ONLINE);
        $net = 0.0;

        foreach ($group['lines'] as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $qty = max(1, (int) $line['quantity']);
            $lineNet = round(max(0.0, (float) $line['line_total'] - (float) ($lineDiscounts[$line['line_key']] ?? 0)), 2);

            try {
                // ตามช่องทางของกลุ่ม (GP บวกบนราคาร้าน · รับที่ร้าน GP 0) — ตรงกับ snapshot ตอนสั่งซื้อ
                $opts = $engine->channelOptions($engine->optionsForProduct($product), $channel);
                // คิดทั้งบรรทัดเป็นก้อนเดียว → PV ต้องเป็นยอดรวมของบรรทัด (เหมือน computeItem)
                $opts['pv'] = max(0.0, (float) ($opts['pv'] ?? 0)) * $qty;
                unset($opts['cost_per_unit']);
                $net += $engine->breakdown($lineNet, 1, $opts)->seller_net;
            } catch (\Throwable $e) {
                // คำนวณไม่ได้ = ไม่ให้ร้านออกค่าไรเดอร์จากบรรทัดนี้ (ปลอดภัยไว้ก่อน แพลตฟอร์มไม่ต้องรับภาระ)
                Log::warning('ShopCart: expected shop net failed', ['product_id' => $product->id ?? null, 'error' => $e->getMessage()]);
            }
        }

        return round(max(0.0, $net), 2);
    }

    /**
     * คูปองของร้านลดยอดสินค้า → รายได้ร้านลดลง → จำกัดค่าส่งที่ร้านออก/โบนัสไรเดอร์ใหม่ (C1)
     *
     * เรียกหลัง CouponService::evaluate ทั้งตอนคำนวณตะกร้าและตอนสั่งซื้อ (ตัวเลขที่แสดง = ที่เก็บจริง)
     * ลดได้อย่างเดียว ไม่เพิ่มกลับ · ส่วนลดค่าส่งของคูปองร้านนับเป็นต้นทุนร้านก้อนเดียวกัน
     *
     * @param  array<int, array<string, mixed>>  $groups  ผลจาก buildGroups()
     * @param  array<string, mixed>|null  $coupon  ผลจาก CouponService::evaluate()
     * @return array<int, array<string, mixed>>
     */
    public function applyCouponToRiderCosts(array $groups, ?array $coupon): array
    {
        if ($coupon === null) {
            return $groups;
        }

        foreach ($groups as $i => $group) {
            $rider = $group['rider'] ?? null;

            if (($group['key'] ?? null) !== ($coupon['group_key'] ?? null)
                || ($group['delivery_method'] ?? null) !== 'rider'
                || ! is_array($rider) || empty($rider['available'])
                || ((float) $rider['shop_subsidy'] <= 0 && (float) $rider['shop_bonus'] <= 0)) {
                continue;
            }

            $shippingDiscount = min((float) ($coupon['shipping_discount'] ?? 0), (float) $group['shipping_fee']);
            $capped = DeliveryFeeCalculator::capShopCosts([
                'total_fee' => $rider['fee_full'],
                'rider_earnings' => $rider['rider_earnings'],
                'shop_subsidy' => $rider['shop_subsidy'],
                'shop_bonus' => $rider['shop_bonus'],
                'free_delivery' => $rider['free_delivery'],
                'subsidy_capped' => $rider['subsidy_capped'] ?? false,
                'bonus_capped' => $rider['bonus_capped'] ?? false,
            ], $this->expectedShopNet($group, (array) ($coupon['line_discounts'] ?? [])), $shippingDiscount);

            $rider['fee'] = round((float) $capped['buyer_fee'], 2);
            $rider['shop_subsidy'] = round((float) $capped['shop_subsidy'], 2);
            $rider['shop_bonus'] = round((float) $capped['shop_bonus'], 2);
            $rider['rider_total'] = round((float) $capped['rider_total'], 2);
            $rider['free_delivery'] = (bool) $capped['free_delivery'];
            $rider['subsidy_capped'] = (bool) $capped['subsidy_capped'];
            $rider['bonus_capped'] = (bool) $capped['bonus_capped'];

            $group['rider'] = $rider;
            $group['shipping_fee'] = $this->feeWithVat($group, (float) $rider['fee']);
            $group['cod'] = $this->codFor($group);
            $groups[$i] = $group;
        }

        return $groups;
    }

    /**
     * ตะกร้าพร้อมยอดรวมทั้งหมด (GET /cart, POST /cart/promo)
     *
     * @param  array{address_id?: int|null, delivery_method?: string|null, coupon_code?: string|null}  $opts
     * @return array<string, mixed>
     */
    public function quote(User $user, array $opts = []): array
    {
        $cart = $this->cartFor($user);

        return ['cart_id' => (int) $cart->id] + $this->quoteLines($user, $this->lines($cart), $opts);
    }

    /**
     * ยอดรวมของรายการชุดใดก็ได้ (ตะกร้าแอป หรือตะกร้าเว็บที่แปลงผ่าน WebCartLines)
     *
     * รูปแบบผลลัพธ์เหมือน quote() ทุกคีย์ ยกเว้นไม่มี cart_id
     * check_source = ลูกค้าอยู่หน้าชำระเงิน ให้เริ่มเช็กของที่ Lazada ทันที
     *
     * @param  Collection<int, CartItem>  $lines  รายการ (มี relation product แล้ว)
     * @param  array{address_id?: int|null, delivery_method?: string|null, coupon_code?: string|null, check_source?: bool, pos?: bool}  $opts
     * @return array<string, mixed>
     */
    public function quoteLines(User $user, Collection $lines, array $opts = []): array
    {
        \App\Services\Sourcing\SourcingPlanner::checkCart($lines->pluck('product'));
        $deliveryMethod = Order::normalizeDeliveryMethod($opts['delivery_method'] ?? null);
        $pos = (bool) ($opts['pos'] ?? false);
        // แอปรุ่นเก่ายังเลือกไรเดอร์มาได้ → คิดยอดแบบพัสดุ (rider.available = false พร้อมเหตุผล · กดสั่งจริงระบบไม่รับ)
        if ($deliveryMethod === Order::DELIVERY_RIDER && ! $pos) {
            $deliveryMethod = Order::DELIVERY_PARCEL;
        }

        $address = null;
        if (! empty($opts['address_id'])) {
            $address = ShippingAddress::where('user_id', $user->id)->find((int) $opts['address_id']);
        }
        if (! $address) {
            $address = ShippingAddress::where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first();
        }

        $qtyByProduct = $lines->groupBy('product_id')->map(fn ($rows) => (int) $rows->sum('quantity'));

        // รายการที่สั่งได้ (รู้ก่อนคิดราคา — สิทธิ์ราคาไลฟ์จัดสรรให้เฉพาะแถวที่สั่งได้ เหมือนที่ buildGroups คิด)
        $reasons = [];
        $available = collect();
        foreach ($lines as $item) {
            $reasons[(int) $item->id] = $this->lineBlockReason($item, (int) ($qtyByProduct[$item->product_id] ?? 0));
            if ($reasons[(int) $item->id] === null) {
                $available->push($item);
            }
        }

        // 🔴 ไลฟ์สด + 🏪 ราคาตามช่องทาง: ราคาที่แสดงในตะกร้า = ราคาที่ buildGroups คิด (ตัวเดียวกับตอนสั่งซื้อ)
        $groups = $this->buildGroups($available, $address, $deliveryMethod, $user, $pos);
        $groupLines = [];
        foreach ($groups as $group) {
            foreach ($group['lines'] as $line) {
                $groupLines[(int) $line['line_key']] = $line + ['price_channel' => $group['price_channel']];
            }
        }

        $engine = app(PricingEngine::class);
        $itemsOut = [];
        foreach ($lines as $item) {
            $reason = $reasons[(int) $item->id];
            $product = $item->product;
            $priced = $groupLines[(int) $item->id] ?? null;

            $store = $product?->resolveStore();
            $compare = null;
            $isLivePrice = false;

            if ($priced !== null) {
                $channel = $priced['price_channel'];
                $unitPrice = (float) $priced['unit_price'];
                $pickupPrice = (float) $priced['pickup_unit_price'];
                $compare = $engine->compareAtPriceForProduct($product, $channel);
                if (! empty($priced['is_live_price'])) {
                    $isLivePrice = true;
                    $compare = max((float) $compare, (float) $priced['normal_price']);
                }
            } elseif ($product) {
                // สั่งไม่ได้ (ไม่อยู่ในกลุ่ม) — แสดงราคาตามวิธีรับที่เลือก
                $channel = self::priceChannelFor($deliveryMethod, ! $product->is_virtual);
                $unitPrice = $this->unitPriceForChannel($product, $channel, $engine);
                $pickupPrice = $this->unitPriceForChannel($product, PricingEngine::CHANNEL_PICKUP, $engine);
                $compare = $engine->compareAtPriceForProduct($product, $channel);
            } else {
                $channel = PricingEngine::CHANNEL_ONLINE;
                $unitPrice = round((float) $item->price, 2);
                $pickupPrice = null;
            }

            $itemsOut[] = [
                'id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'name' => $product?->name ?? 'สินค้าที่ถูกลบ',
                'image' => $product ? (ShopPresenter::productImages($product)[0] ?? null) : null,
                'unit_price' => $unitPrice,
                'original_price' => $compare !== null && $compare > $unitPrice ? $compare : null,
                'quantity' => (int) $item->quantity,
                'line_total' => round($unitPrice * (int) $item->quantity, 2),
                'attributes' => $item->getAttribute('attributes'),
                'stock' => $product && $product->track_inventory ? max(0, (int) $product->stock_quantity) : null,
                'max_quantity' => $product && $product->track_inventory
                    ? max(0, min(self::MAX_LINE_QUANTITY, (int) $product->stock_quantity))
                    : self::MAX_LINE_QUANTITY,
                'is_available' => $reason === null,
                'unavailable_reason' => $reason,
                'store' => $store ? ['id' => (int) $store->id, 'name' => (string) $store->store_name] : null,
                'is_live_price' => $isLivePrice,
                // 🪙 ยอดบรรทัดเป็นเหรียญ TPIX (โดยประมาณ ณ ราคาตลาดตอนนี้ — ยอดจริงออกตอนชำระเงิน) · คีย์เพิ่มต่อท้าย
                ...$this->lineTpix($product, (float) $unitPrice, (int) $item->quantity),
                // 🏪 (2026-12-19) คีย์ใหม่ต่อท้าย แอปรุ่นเก่าไม่อ่าน: online = ส่งพัสดุ/ไรเดอร์ · pickup = รับที่ร้าน (ราคาร้าน)
                'price_channel' => $channel,
                'pickup_unit_price' => $pickupPrice,
            ];
        }

        $coupon = null;
        $couponError = null;
        if (! empty($opts['coupon_code']) && $groups !== []) {
            try {
                $couponModel = $this->coupons->findUsable((string) $opts['coupon_code'], $user);
                $coupon = $this->coupons->evaluate($couponModel, $groups);
                // ไรเดอร์รอบ 2 (C1): คูปองร้านลดรายได้ร้าน → จำกัดค่าส่งที่ร้านออก/โบนัสใหม่ (สูตรเดียวกับตอนสั่งซื้อ)
                $groups = $this->applyCouponToRiderCosts($groups, $coupon);
            } catch (ShopException $e) {
                $couponError = ['code' => $e->errorCode, 'message' => $e->getMessage()];
            }
        }

        // 🧾 VAT (2026-12-25): ร้านจด VAT รวมในราคาและค่าส่งแล้ว ไม่บวกเพิ่ม · ร้านไม่จด VAT ไม่มี VAT
        //    vat_included = ยอดที่รวมอยู่ (แสดงเป็นหมายเหตุ) · คีย์ vat เดิมแปลว่า "บวกเพิ่ม" แอปรุ่นเก่าวาดเป็นบรรทัด +VAT → 0 เสมอ
        $vatRate = 0.0;

        $storesOut = [];
        $subtotal = 0.0;
        $shippingTotal = 0.0;
        $discountTotal = 0.0;
        $vatTotal = 0.0;
        foreach ($groups as $group) {
            $discount = ($coupon && $coupon['group_key'] === $group['key']) ? (float) $coupon['total_discount'] : 0.0;
            $total = round(max(0.0, $group['subtotal'] + $group['shipping_fee'] - $discount), 2);
            $vatIncluded = $discount > 0
                ? $this->vatIncludedIn($group, (array) ($coupon['line_discounts'] ?? []), (float) ($coupon['shipping_discount'] ?? 0))
                : $this->vatIncludedIn($group);
            $vatRate = max($vatRate, (float) $group['vat_rate']);

            $subtotal += $group['subtotal'];
            $shippingTotal += $group['shipping_fee'];
            $discountTotal += $discount;
            $vatTotal += $vatIncluded;

            $storesOut[] = [
                'key' => $group['key'],
                'store_id' => $group['store_id'],
                'store_name' => $group['store_name'],
                'items_count' => array_sum(array_column($group['lines'], 'quantity')),
                'subtotal' => round($group['subtotal'], 2),
                'delivery_method' => $group['delivery_method'],
                'shipping_fee' => round($group['shipping_fee'], 2),
                'parcel_fee' => round($group['parcel_fee'], 2),
                'discount' => round($discount, 2),
                'vat' => 0.0,
                'total' => $total,
                'rider' => $this->riderForBuyer($group),
                // 🏪 รับที่ร้าน {available, reason, point: {store_name, address, latitude, longitude, phone}} · คีย์ใหม่ แอปรุ่นเก่าไม่อ่าน
                'pickup' => $group['pickup'],
                // 📦 (2026-12-30) ส่งของด่วน {available, reason, call_fee, note} · คีย์ใหม่ แอปรุ่นเก่าไม่อ่าน
                'express' => $group['express'],
                // 🏪 (2026-12-19) ช่องทางราคาของร้านนี้ + ยอดสินค้าถ้ารับที่ร้าน (ราคาร้าน ก่อนส่วนลด/VAT) · คีย์ใหม่ต่อท้าย
                'price_channel' => $group['price_channel'],
                'pickup_subtotal' => round(array_sum(array_map(
                    fn ($line) => min((float) $line['pickup_unit_price'], (float) $line['unit_price']) * (int) $line['quantity'],
                    $group['lines']
                )), 2),
                'cod' => $group['cod'],
                // มีสินค้าที่ต้องจัดส่ง (ไม่ใช่ดิจิทัลล้วน) → แอปบังคับให้มีที่อยู่ที่ผู้ซื้อเลือกบนจอก่อนสั่ง
                'has_physical' => (bool) $group['has_physical'],
                // 🧾 (2026-12-25) VAT ที่รวมอยู่ใน total แล้ว · ร้านไม่จด VAT = 0 ทั้งคู่ (จอไม่ต้องแสดงอะไรเรื่อง VAT)
                'vat_rate' => (float) $group['vat_rate'],
                'vat_included' => $vatIncluded,
            ];
        }

        $subtotal = round($subtotal, 2);
        $threshold = (float) ShippingService::DEFAULT_FREE_SHIPPING_THRESHOLD;
        $vatTotal = round($vatTotal, 2);
        // รวมจากยอดต่อร้าน → ตรงกับผลรวม total_amount ของออเดอร์ที่จะสร้างทุกสตางค์
        $grandTotal = round(array_sum(array_column($storesOut, 'total')), 2);
        // 🪙 ยอดรวมเป็นเหรียญ TPIX โดยประมาณ (แปลงจากยอดบาท) — ยอดเหรียญจริงออกตอนเลือกจ่ายด้วย TPIX
        // ตะกร้าที่มีสินค้า Lazada จ่ายด้วย TPIX ไม่ได้ → ไม่แสดงยอดรวม TPIX
        $hasExternal = $lines->contains(fn ($item) => TpixPriceService::isExternalProduct($item->product ?? null));
        $grandTotalTpix = $hasExternal
            ? ['price_tpix' => null, 'tpix' => null]
            : app(TpixPriceService::class)->apiFields($grandTotal);

        return [
            'items' => $itemsOut,
            'stores' => $storesOut,
            'address' => $address ? [
                'id' => (int) $address->id,
                'recipient_name' => $address->recipient_name,
                'full_address' => $address->full_address,
                'has_location' => $address->hasLocation(),
            ] : null,
            'delivery_method' => $deliveryMethod,
            'coupon' => $coupon ? [
                'code' => $coupon['code'],
                'store_id' => $coupon['store_id'],
                'discount_type' => $coupon['discount_type'],
                'discount' => round((float) $coupon['total_discount'], 2),
            ] : null,
            'coupon_error' => $couponError,
            // 🏬 ของจาก Lazada เช็กกับต้นทางแล้วหรือยัง {state: ready|checking|offline|failed, message, pending} · คีย์ใหม่ แอปรุ่นเก่าไม่อ่าน
            'source_check' => rescue(
                fn () => app(\App\Services\Sourcing\SourcingOrderCheck::class)->status($user, $available->pluck('product'), (bool) ($opts['check_source'] ?? false)),
                ['state' => 'ready', 'message' => null, 'pending' => 0]
            ),
            'summary' => [
                'items_count' => (int) $lines->sum('quantity'),
                'available_items_count' => (int) $available->sum('quantity'),
                'unavailable_count' => count($itemsOut) - $available->count(),
                'subtotal' => $subtotal,
                'shipping_fee' => round($shippingTotal, 2),
                'discount' => round($discountTotal, 2),
                // vat = ยอดบวกเพิ่ม (0 เสมอตั้งแต่ 2026-12-25) · vat_included = VAT ที่รวมอยู่ใน grand_total แล้ว (เฉพาะร้านจด VAT)
                'vat_rate' => $vatRate,
                'vat' => 0.0,
                'vat_included' => $vatTotal,
                'grand_total' => $grandTotal,
                'grand_total_tpix' => $grandTotalTpix['price_tpix'],
                'tpix' => $grandTotalTpix['tpix'],
                // false = ตะกร้านี้จ่ายด้วย TPIX ไม่ได้ (มีสินค้า Lazada) — แอปซ่อนตัวเลือก/ยอด TPIX
                'tpix_payable' => ! $hasExternal,
                'free_shipping_threshold' => $threshold,
                'amount_to_free_shipping' => round(max(0.0, $threshold - $subtotal), 2),
                'rider_available' => $groups !== [] && collect($groups)->every(fn ($g) => ! $g['has_physical'] || $g['rider']['available']),
                // 🏪 ทุกร้านที่มีของต้องรับเปิดให้รับที่ร้าน (และมีของต้องรับอย่างน้อย 1 ร้าน)
                'pickup_available' => collect($groups)->contains(fn ($g) => $g['has_physical'])
                    && collect($groups)->every(fn ($g) => ! $g['has_physical'] || $g['pickup']['available']),
                // 📦 ทุกร้านที่มีของต้องส่งเลือกส่งของด่วนได้ + ค่าเรียกคนส่งต่อหนึ่งร้าน
                'express_available' => collect($groups)->contains(fn ($g) => $g['has_physical'])
                    && collect($groups)->every(fn ($g) => ! $g['has_physical'] || $g['express']['available']),
                'express_call_fee' => $this->express()->callFee(),
                // 💵 เงินสดที่ร้าน: true เฉพาะเลือกรับที่ร้าน และทุกร้านในตะกร้ารับเงินสด
                'cod_available' => $groups !== [] && collect($groups)->every(fn ($g) => $g['cod']['available']),
            ],
        ];
    }

    /**
     * ราคาเหรียญ TPIX ของบรรทัดตะกร้า (โดยประมาณ ณ ราคาตลาดตอนนี้ — ยอดจริงออกตอนชำระเงิน)
     *
     *   tpix             ป้ายราคา "ต่อชิ้น" (รูปแบบเดียวกับข้อมูลสินค้า — แอปคูณจำนวนเองตอนปรับจำนวนในตะกร้า)
     *   line_total_tpix  ยอดทั้งบรรทัด (ราคา × จำนวน)
     * ราคาคงที่ใช้เฉพาะ Official Shop (fixedPriceFor กรองให้)
     *
     * @return array{line_total_tpix: string|null, tpix: array<string, mixed>|null}
     */
    private function lineTpix(?Product $product, float $unitPrice, int $quantity): array
    {
        if (! $product || TpixPriceService::isExternalProduct($product)) {
            return ['line_total_tpix' => null, 'tpix' => null];
        }

        $prices = app(TpixPriceService::class);
        $fixed = TpixPriceService::fixedPriceFor($product);
        $qty = max(1, $quantity);

        $unit = $prices->apiFields($unitPrice, $fixed);
        $line = $prices->apiFields(round($unitPrice * $qty, 2), $fixed !== null ? bcmul($fixed, (string) $qty, 8) : null);

        return ['line_total_tpix' => $line['price_tpix'], 'tpix' => $unit['tpix']];
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ตรวจว่าสินค้าสั่งซื้อได้
     *
     * @throws ShopException
     */
    public function assertPurchasable(Product $product): void
    {
        if ($product->is_affiliate) {
            throw ShopException::make(
                ShopException::AFFILIATE_PRODUCT,
                'สินค้านี้ต้องสั่งซื้อที่ร้านต้นทาง',
                422,
                ['product_id' => (int) $product->id, 'affiliate_url' => $product->affiliate_url]
            );
        }

        $reason = $product->purchaseBlockReason();
        if ($reason !== null) {
            throw ShopException::make(ShopException::PRODUCT_UNAVAILABLE, $reason, 409, ['product_id' => (int) $product->id]);
        }
    }

    /**
     * ตรวจสต็อกกับจำนวนรวมที่ต้องการ
     *
     * @throws ShopException OUT_OF_STOCK
     */
    public function assertStock(Product $product, int $totalQty): void
    {
        if (! $product->isInStock()) {
            throw ShopException::make(ShopException::OUT_OF_STOCK, "สินค้า '{$product->name}' หมดแล้ว", 409, [
                'product_id' => (int) $product->id,
                'available' => 0,
            ]);
        }

        if ($product->track_inventory && $totalQty > (int) $product->stock_quantity) {
            $left = max(0, (int) $product->stock_quantity);

            throw ShopException::make(ShopException::OUT_OF_STOCK, "สินค้า '{$product->name}' เหลือ {$left} ชิ้น", 409, [
                'product_id' => (int) $product->id,
                'available' => $left,
            ]);
        }
    }

    /**
     * รายการในตะกร้าของผู้ใช้คนนี้เท่านั้น (กัน IDOR)
     *
     * @throws ShopException CART_ITEM_NOT_FOUND
     */
    private function ownedItem(User $user, int $itemId, bool $lock = false): CartItem
    {
        $query = CartItem::whereKey($itemId)
            ->whereHas('cart', fn ($q) => $q->where('user_id', $user->id));

        if ($lock) {
            $query->lockForUpdate();
        }

        $item = $query->first();
        if (! $item) {
            throw ShopException::make(ShopException::CART_ITEM_NOT_FOUND, 'ไม่พบรายการสินค้านี้ในตะกร้า', 404);
        }

        return $item;
    }

    /**
     * ตัวเลือกสินค้าในรูป JSON ที่เทียบกันได้ (เรียง key) — ว่าง = null
     *
     * @param  mixed  $attributes
     */
    public function canonicalAttributes($attributes): ?string
    {
        if (is_string($attributes)) {
            $decoded = json_decode($attributes, true);
            $attributes = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($attributes) || $attributes === []) {
            return null;
        }

        $sort = function (array $value) use (&$sort): array {
            ksort($value);
            foreach ($value as $k => $v) {
                if (is_array($v)) {
                    $value[$k] = $sort($v);
                }
            }

            return $value;
        };

        return json_encode($sort($attributes), JSON_UNESCAPED_UNICODE);
    }
}
