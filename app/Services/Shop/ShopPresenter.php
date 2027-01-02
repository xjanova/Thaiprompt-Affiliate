<?php

namespace App\Services\Shop;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\RiderJob;
use App\Models\VendorStore;
use App\Support\Shop\PaymentMethod;
use Illuminate\Support\Str;

/**
 * รูปแบบ JSON ของระบบร้านค้าสำหรับแอปมือถือ (ตัวเดียวที่ API ร้านค้าใช้)
 *
 * กติกา:
 * - ตัวเลขเป็น number จริง (float/int) ไม่ใช่ string ทศนิยม
 * - 🚫 ไม่ส่ง PV / อัตราคอมมิชชั่น / ค่าคอมโดยประมาณ ให้แอป (SHOP-16 นโยบาย Google Play)
 * - 🚫 ไม่มีข้อมูลสมมติ (เรตติ้ง/รีวิว/อัตราตอบกลับปลอม) — ไม่มีข้อมูลจริงให้เป็น 0/null (SHOP-17)
 */
class ShopPresenter
{
    /**
     * แปลง path รูปเป็น URL เต็ม
     */
    public static function imageUrl(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        if (str_starts_with($path, '/')) {
            return url($path);
        }

        if (str_starts_with($path, 'storage/') || str_starts_with($path, 'images/')) {
            return url('/'.$path);
        }

        return url('/storage/'.ltrim($path, '/'));
    }

    /**
     * สินค้า (รายการ) — shape เดียวกับ /mobile/premium-store/products เดิม (ตัด PV/คอมมิชชั่นออก)
     *
     * @return array<string, mixed>
     */
    public static function product(Product $product, ?VendorStore $store = null, ?bool $priceFrom = null): array
    {
        $price = round((float) $product->price, 2);
        $compare = $product->shown_compare_at_price;
        $onSale = $compare !== null && $compare > $price;
        $stock = $product->track_inventory ? max(0, (int) $product->stock_quantity) : null;
        $inStock = $product->isInStock();
        $store = $store ?? ($product->relationLoaded('store') ? $product->getRelation('store') : null);

        $images = self::productImages($product);

        return [
            'id' => (int) $product->id,
            'name' => (string) $product->name,
            'slug' => (string) $product->slug,
            'description' => $product->short_description ?: Str::limit(strip_tags((string) $product->description), 160),
            'image' => $images[0] ?? null,
            'images' => $images,
            'price' => $price,
            // true = ตัวเลือกราคาไม่เท่ากัน ราคานี้เป็นราคาเริ่มต้น (เหมือนการ์ดสินค้าบนเว็บ)
            'price_from' => $priceFrom ?? $product->hasPriceRange(),
            'original_price' => $onSale ? $compare : null,
            // ค่าเดิมที่แอปอ่าน: ราคาขายหลังลด (มีเมื่อมีราคาก่อนลด) — คงไว้ให้แอปรุ่นเก่า
            'discount_price' => $onSale ? $price : null,
            'discount_percent' => $onSale && $compare > 0 ? (int) round(($compare - $price) / $compare * 100) : null,
            'category' => $product->relationLoaded('category') ? $product->category?->name : null,
            'category_id' => $product->category_id ? (int) $product->category_id : null,
            'categoryId' => $product->category_id ? (int) $product->category_id : null,
            'rating' => round((float) ($product->rating_average ?? 0), 2),
            'review_count' => (int) ($product->rating_count ?? 0),
            'sales_count' => (int) ($product->sales_count ?? 0),
            'is_featured' => (bool) $product->is_featured,
            'stock_status' => (string) ($product->stock_status ?? 'in_stock'),
            'stock' => $stock,
            'in_stock' => $inStock,
            'brand' => $product->brand,
            'is_virtual' => (bool) $product->is_virtual,
            'is_affiliate' => (bool) $product->is_affiliate,
            'affiliate_url' => $product->is_affiliate ? $product->affiliate_url : null,
            'external_platform' => $product->is_affiliate ? $product->external_platform : null,
            'can_add_to_cart' => ! $product->is_affiliate && $inStock,
            'seller_id' => (int) $product->seller_id,
            'store' => $store instanceof VendorStore ? self::storeBrief($store) : null,
            // 🪙 ราคาเป็นเหรียญ TPIX (price_tpix, tpix) — คีย์เพิ่มต่อท้าย แอปรุ่นเก่าไม่อ่านก็ไม่พัง
            ...self::productTpix($product, $price),
        ];
    }

    /**
     * สินค้าหลายชิ้นสำหรับหน้ารายการในแอป (อ่านช่วงราคาของตัวเลือกครั้งเดียวทั้งหน้า)
     *
     * @param  iterable<Product>  $products
     * @return array<int, array<string, mixed>>
     */
    public static function products(iterable $products, ?VendorStore $store = null): array
    {
        $products = collect($products);
        $ranges = Product::optionPriceRanges(
            $products->filter(fn (Product $p) => $p->hasVariantOptions())->map(fn (Product $p) => (int) $p->id)->values()->all()
        );

        return $products->map(function (Product $p) use ($ranges, $store) {
            [$low, $high] = $ranges[(int) $p->id] ?? [0, 0];

            return self::product($p, $store, $high > $low);
        })->values()->all();
    }

    /**
     * ฟิลด์ราคา TPIX ของสินค้า (ราคาคงที่ใช้เฉพาะ Official Shop — TpixPriceService กรองให้)
     *
     * สินค้า affiliate ซื้อและจ่ายที่แพลตฟอร์มนอก → ไม่มีราคา TPIX (null) เหมือนหน้าเว็บ
     *
     * @return array{price_tpix: string|null, tpix: array<string, mixed>|null}
     */
    public static function productTpix(Product $product, float|int|string|null $price = null): array
    {
        // สินค้า Lazada (affiliate/ดึงเข้ามาขาย) ไม่แสดงราคา TPIX
        if (\App\Services\TpixPay\TpixPriceService::isExternalProduct($product)) {
            return ['price_tpix' => null, 'tpix' => null];
        }

        return app(\App\Services\TpixPay\TpixPriceService::class)->apiFieldsForProduct($product, $price);
    }

    /**
     * รูปสินค้าทั้งหมด (รูปหลักก่อน) เป็น URL เต็ม ไม่ซ้ำ
     *
     * @return array<int, string>
     */
    public static function productImages(Product $product): array
    {
        $urls = [];

        if ($product->main_image_url) {
            $urls[] = self::imageUrl($product->main_image_url);
        }

        foreach ((array) ($product->image_urls ?? []) as $path) {
            if (is_string($path)) {
                $urls[] = self::imageUrl($path);
            }
        }

        if ($product->relationLoaded('images')) {
            foreach ($product->images as $image) {
                $urls[] = self::imageUrl($image->image_url);
            }
        }

        return array_values(array_unique(array_filter($urls)));
    }

    /**
     * ร้านค้าแบบย่อ (แนบในสินค้า/ออเดอร์)
     *
     * @return array<string, mixed>
     */
    public static function storeBrief(VendorStore $store): array
    {
        return [
            'id' => (int) $store->id,
            'name' => (string) $store->store_name,
            'slug' => (string) $store->store_slug,
            'logo' => self::imageUrl($store->store_logo),
            'is_verified' => (bool) $store->is_verified,
            // 📦 (2026-12-30) ร้านค้าไม่ส่งด้วยไรเดอร์แล้ว — คงคีย์ไว้ให้แอปรุ่นเก่า (false เสมอ) · แอปใหม่อ่าน express_delivery
            'rider_delivery' => false,
            'express_delivery' => app(ExpressDeliveryService::class)->offeredBy($store),
        ];
    }

    /**
     * ร้านค้า (หน้ารายละเอียดร้าน) — ตัวเลขจากฐานข้อมูลจริงเท่านั้น
     *
     * @return array<string, mixed>
     */
    public static function store(VendorStore $store, ?int $productCount = null): array
    {
        return [
            'id' => (string) $store->id,
            'store_id' => (int) $store->id,
            'name' => (string) $store->store_name,
            'slug' => (string) $store->store_slug,
            'description' => $store->store_description,
            'logo' => self::imageUrl($store->store_logo),
            'banner' => self::imageUrl($store->store_banner),
            'rating' => round((float) ($store->rating_average ?? 0), 2),
            'ratingCount' => (int) ($store->rating_count ?? 0),
            'rating_count' => (int) ($store->rating_count ?? 0),
            'isOfficial' => (bool) $store->is_verified,
            'is_verified' => (bool) $store->is_verified,
            'isFeatured' => (bool) $store->is_featured_home,
            'productCount' => $productCount ?? (int) ($store->total_products ?? 0),
            'product_count' => $productCount ?? (int) ($store->total_products ?? 0),
            'followerCount' => (int) ($store->followers_count ?? 0),
            'follower_count' => (int) ($store->followers_count ?? 0),
            'joinedAt' => $store->created_at?->format('Y-m-d'),
            // 🕘 (2026-11-19) ร้านพัก/นอกเวลา → แอปขึ้นป้าย "ร้านปิดอยู่" ก่อนลูกค้าหยิบใส่ตะกร้า
            'is_open' => $store->orderBlockReason() === null,
            'closed_reason' => $store->orderBlockReason(),
            'opening_hours' => \App\Support\Shop\StoreHours::normalize($store->opening_hours),
            'rider_delivery' => false,
            'express_delivery' => app(ExpressDeliveryService::class)->offeredBy($store),
            // 🚫 (2026-12-17) ยกเลิกเก็บเงินปลายทางทุกช่องทาง — คงคีย์ไว้ให้แอปรุ่นเก่า (false เสมอ ไม่โฆษณา COD บนหน้าร้าน)
            'cod_available' => false,
            // 🪪 (2026-10-04) เจ้าของร้านยืนยันตัวตนแล้ว (ป้ายทองข้างชื่อร้านในแอป) — คนละเรื่องกับ is_verified ของร้าน
            'owner_verified' => \App\Services\Ekyc\EkycService::badge($store->user),
            // 🎓 (2026-10-13) เจ้าของร้านผ่านการอบรมผู้ขาย (ตรากลมกรมท่าขอบทอง ข้างป้ายยืนยันตัวตน) — ยังไม่ผ่าน = null
            'training_badge' => \App\Services\Classroom\TrainingBadge::for((int) $store->user_id, 'seller'),
        ];
    }

    /**
     * ข้อมูลแบ่งหน้า — มีทั้ง snake_case (มาตรฐานใหม่) และ camelCase (แอปรุ่นเดิมอ่าน)
     *
     * @return array<string, mixed>
     */
    public static function pagination($paginator): array
    {
        return [
            'total' => (int) $paginator->total(),
            'current_page' => (int) $paginator->currentPage(),
            'last_page' => (int) $paginator->lastPage(),
            'per_page' => (int) $paginator->perPage(),
            'has_more' => (bool) $paginator->hasMorePages(),
            'currentPage' => (int) $paginator->currentPage(),
            'lastPage' => (int) $paginator->lastPage(),
            'perPage' => (int) $paginator->perPage(),
            'hasMore' => (bool) $paginator->hasMorePages(),
        ];
    }

    // =====================================================
    // ออเดอร์ (ฝั่งผู้ซื้อ)
    // =====================================================

    /**
     * สถานะเงินของออเดอร์ — 💵 บิลเงินสดที่ร้านบอกตามจริงว่าจ่ายกับร้านแล้วหรือยัง (ระบบไม่ถือเงิน สถานะในฐานข้อมูลคงเป็น pending)
     */
    public static function orderPaymentLabel(Order $order): string
    {
        if (! $order->isCashAtShop() || $order->payment_status !== 'pending' || in_array($order->status, ['cancelled', 'refunded'], true)) {
            return self::paymentStatusLabel($order->payment_status);
        }

        return $order->store_picked_up_at !== null ? 'จ่ายเงินสดที่ร้านแล้ว' : 'จ่ายเงินสดตอนรับของที่ร้าน';
    }

    /**
     * ป้ายสถานะภาษาไทย
     */
    public static function statusLabel(Order $order): string
    {
        return $order->status_label;
    }

    public static function paymentStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'รอชำระเงิน',
            'paid' => 'ชำระเงินแล้ว',
            'failed' => 'ชำระเงินไม่สำเร็จ',
            'refunded' => 'คืนเงินแล้ว',
            default => (string) $status,
        };
    }

    /**
     * ที่อยู่จัดส่งจาก snapshot (รองรับทั้งคีย์ของ shipping_addresses และคีย์แบบเก่า)
     *
     * @return array<string, mixed>|null
     */
    public static function shipping(Order $order): ?array
    {
        $snap = is_array($order->shipping_address_snapshot) ? $order->shipping_address_snapshot : null;
        if (! $snap) {
            return null;
        }

        $lat = $snap['latitude'] ?? null;
        $lng = $snap['longitude'] ?? null;

        return [
            'name' => $snap['recipient_name'] ?? ($snap['name'] ?? null),
            'phone' => $snap['phone_number'] ?? ($snap['phone'] ?? null),
            'address' => $snap['address_line_1'] ?? ($snap['address'] ?? null),
            'address_line_2' => $snap['address_line_2'] ?? null,
            'subdistrict' => $snap['sub_district'] ?? ($snap['subdistrict'] ?? null),
            'district' => $snap['district'] ?? null,
            'province' => $snap['province'] ?? null,
            'postal_code' => $snap['postal_code'] ?? null,
            'full_address' => $snap['full_address'] ?? null,
            'latitude' => is_numeric($lat) ? (float) $lat : null,
            'longitude' => is_numeric($lng) ? (float) $lng : null,
            'notes' => $snap['notes'] ?? null,
        ];
    }

    /**
     * รายการสินค้าในออเดอร์
     *
     * @return array<string, mixed>
     */
    public static function orderItem(OrderItem $item): array
    {
        return [
            'id' => (int) $item->id,
            'product_id' => (int) $item->product_id,
            'product_name' => (string) $item->product_name,
            // ตัวเลือกที่ลูกค้าซื้อ เช่น "แดง / L" (null = สินค้าไม่มีตัวเลือก)
            'variant_label' => self::variantLabel($item),
            'product_image' => self::imageUrl($item->product_image),
            'attributes' => $item->product_attributes,
            'quantity' => (int) $item->quantity,
            'price' => round((float) $item->unit_price, 2),
            'unit_price' => round((float) $item->unit_price, 2),
            'subtotal' => round((float) $item->subtotal, 2),
            'discount' => round((float) $item->discount_amount, 2),
            'total' => round((float) $item->total, 2),
            // 💸 คืนเงินบางส่วน (2026-10-10)
            'refunded_quantity' => (int) ($item->getAttribute('refunded_quantity') ?? 0),
            'refunded_amount' => round((float) ($item->getAttribute('refunded_amount') ?? 0), 2),
            'status' => (string) $item->status,
            'can_review' => in_array($item->status, ['delivered', 'completed'], true)
                ? ($item->relationLoaded('reviews') ? $item->reviews->isEmpty() : ! $item->hasReview())
                : false,
        ];
    }

    /**
     * ตัวเลือกสินค้าของรายการในออเดอร์ (ร้านต้องหยิบให้ถูกแบบ)
     *
     * แถวตัวเลือกตั้งชื่อเป็น "ชื่อสินค้าหลัก (ตัวเลือก)" ตอนสั่งซื้อ → ยึดชื่อที่ล็อกไว้ในออเดอร์ก่อน
     * (ร้านแก้ชื่อตัวเลือกทีหลังไม่กระทบออเดอร์เก่า) อ่านจากชื่อไม่ได้จึงใช้ค่าปัจจุบันของสินค้า
     */
    public static function variantLabel(OrderItem $item): ?string
    {
        if (! $item->product_id) {
            return null;
        }

        $product = $item->relationLoaded('product') && $item->product
            ? $item->product
            : Product::withTrashed()->find($item->product_id, ['id', 'parent_product_id', 'variant_label']);

        if (! $product || ! $product->isVariant()) {
            return null;
        }

        $label = trim((string) $product->variant_label);
        $name = trim((string) $item->product_name);

        if ($label !== '' && str_ends_with($name, '('.$label.')')) {
            return $label;
        }

        // ชื่อตัวเลือกถูกแก้หลังสั่งซื้อ → เอาวงเล็บสุดท้ายจากชื่อที่ล็อกไว้ในออเดอร์
        if (preg_match('/\(([^()]+)\)$/u', $name, $m)) {
            return trim($m[1]);
        }

        return $label !== '' ? $label : null;
    }

    /**
     * ยอดคืนเงินของออเดอร์ที่คืนเงินแล้ว (ผู้ซื้อต้องรู้ว่าได้คืนเท่าไร และถูกหักค่าวิ่งไรเดอร์เท่าไร)
     *
     * refunded_amount = เงินที่เข้ากระเป๋าผู้ซื้อจริง (อ่านจากธุรกรรมคืนเงินของออเดอร์) · null = ยังไม่คืน หรือคืนนอกระบบกระเป๋า
     *
     * @return array{refunded_amount: float|null, withheld_rider_fee: float}
     */
    public static function refundSummary(Order $order): array
    {
        $isFull = $order->payment_status === 'refunded';
        if (! $isFull && ! $order->getAttribute('refund_status')) {
            return ['refunded_amount' => null, 'withheld_rider_fee' => 0.0];
        }

        // รวมทุกครั้งที่คืน: คืนเต็มจำนวน/ส่วนที่เหลือ + คืนบางรายการ + คืนค่าส่ง
        $refund = \App\Models\WalletTransaction::query()
            ->whereIn('reference_type', ['Order', \App\Services\Refunds\ShopRefundService::REF_REFUND, \App\Services\Refunds\ShopRefundService::REF_REFUND_DELIVERY])
            ->where('reference_id', $order->id)
            ->where('user_id', $order->user_id)
            ->where('type', 'refund')
            ->sum('amount');

        if ($refund <= 0) {
            return ['refunded_amount' => null, 'withheld_rider_fee' => 0.0];
        }

        $refunded = round((float) $refund, 2);

        // ส่วนต่างของออเดอร์ไรเดอร์ = ค่าวิ่งที่หักไว้ (ออเดอร์แบบอื่นไม่มีค่าวิ่งให้หัก)
        $withheld = $isFull && $order->isRiderDelivery()
            ? round(max(0.0, (float) $order->total_amount
                - app(\App\Services\Wallet\WalletTopupPackageService::class)->creditedAmount($order)
                - $refunded), 2)
            : 0.0;

        return ['refunded_amount' => $refunded, 'withheld_rider_fee' => $withheld];
    }

    /**
     * สรุปงานไรเดอร์ของออเดอร์ (สำหรับการ์ด "ไรเดอร์กำลังมา")
     *
     * @return array<string, mixed>|null
     */
    public static function riderSummary(Order $order): ?array
    {
        if (! $order->isRiderDelivery()) {
            return null;
        }

        /** @var RiderJob|null $job */
        $job = RiderJob::forSource($order)->latest('id')->first();
        if (! $job) {
            return ['status' => 'not_requested', 'status_label' => 'รอร้านเรียกไรเดอร์'];
        }

        $rider = $job->rider;
        $active = in_array($job->status, RiderJob::ACTIVE_STATUSES, true);

        return [
            'job_id' => (int) $job->id,
            'job_number' => $job->job_number ?? null,
            'status' => (string) $job->status,
            'status_label' => $job->status_text ?? $job->status,
            'rider' => $rider && $active ? [
                'name' => $rider->full_name ?? $rider->user?->name,
                'vehicle_type' => $rider->vehicle_type,
                'vehicle_plate' => $rider->vehicle_plate,
                'phone' => $rider->phone ?? null,
                // 📊 (2026-12-27) อัตรานำส่งสำเร็จ 6 เดือน
                'delivery_stats' => app(\App\Services\Rider\RiderDeliveryStats::class)->for((int) $rider->id),
                // 🪪 ป้ายทอง "ยืนยันตัวตนแล้ว"
                'verified' => \App\Services\Ekyc\EkycService::badge($rider->user),
                // 🎓 ป้าย "ผ่านการอบรมไรเดอร์" (ยังไม่ผ่าน = null)
                'training_badge' => \App\Services\Classroom\TrainingBadge::for((int) $rider->user_id, 'rider'),
            ] : null,
            // หน้าติดตามไรเดอร์แบบสด (เว็บ /taladsod/track/{token}) — มีเฉพาะระหว่างงานยังไม่จบ
            'tracking_url' => $active ? $job->tracking_url : null,
            // ⏱️ (2026-12-23) เวลาถึงโดยประมาณ eta_minutes + eta_target (pickup = ถึงร้าน · dropoff = ถึงจุดส่ง · บอกไม่ได้ = null)
            ...\App\Support\RiderEta::forJob($job),
            'delivered_at' => $job->delivered_at?->toISOString(),
        ];
    }

    /**
     * 🏪 ข้อมูลรับที่ร้านสำหรับผู้ซื้อ
     *
     * code / qr_payload ส่งเฉพาะ: ผู้ที่ล็อกอินเป็นเจ้าของออเดอร์ + จ่ายเงินแล้ว + ยังไม่ได้รับของ/ยกเลิก
     * qr_payload = "tp-pickup:{order_id}:{code}" — แอปร้านสแกนแล้วส่งข้อความนี้ทั้งก้อนเป็น code ได้เลย
     *
     * @return array<string, mixed>|null
     */
    public static function buyerPickup(Order $order): ?array
    {
        if (! $order->isStorePickup()) {
            return null;
        }

        $store = $order->resolveStore();
        $open = ($order->isPaid() || $order->isCashAtShop()) && $order->store_picked_up_at === null
            && ! in_array($order->status, Order::TERMINAL_STATUSES, true);
        $showCode = $open && (int) auth()->id() === (int) $order->user_id && (string) $order->pickup_code !== '';

        return [
            'point' => $store ? $store->storePickupPoint() : null,
            'status' => self::pickupStatus($order),
            'status_label' => self::pickupStatusLabel($order),
            'ready_at' => $order->pickup_ready_at?->toISOString(),
            'picked_up_at' => $order->store_picked_up_at?->toISOString(),
            'code' => $showCode ? (string) $order->pickup_code : null,
            'qr_payload' => $showCode ? 'tp-pickup:'.$order->id.':'.$order->pickup_code : null,
        ];
    }

    /**
     * 🏪 ข้อมูลรับที่ร้านสำหรับร้าน (ไม่มีรหัสของผู้ซื้อเด็ดขาด)
     *
     * @return array<string, mixed>|null
     */
    public static function sellerPickup(Order $order): ?array
    {
        if (! $order->isStorePickup()) {
            return null;
        }

        return [
            'status' => self::pickupStatus($order),
            'status_label' => self::pickupStatusLabel($order),
            'ready_at' => $order->pickup_ready_at?->toISOString(),
            'picked_up_at' => $order->store_picked_up_at?->toISOString(),
            // กรอกรหัสผิดครบ 5 ครั้ง → ล็อกถึงเวลานี้
            'code_locked_until' => $order->pickup_code_locked_until?->isFuture() ? $order->pickup_code_locked_until->toISOString() : null,
        ];
    }

    /**
     * 🏪 สถานะรับที่ร้าน: awaiting_payment | preparing | ready | picked_up | cancelled
     */
    private static function pickupStatus(Order $order): string
    {
        if ($order->store_picked_up_at !== null) {
            return 'picked_up';
        }
        if (in_array($order->status, ['cancelled', 'refunded'], true)) {
            return 'cancelled';
        }
        if (! $order->isPaid() && ! $order->isCashAtShop()) {
            return 'awaiting_payment';
        }

        return $order->pickup_ready_at !== null ? 'ready' : 'preparing';
    }

    private static function pickupStatusLabel(Order $order): string
    {
        return match (self::pickupStatus($order)) {
            'picked_up' => 'รับสินค้าที่ร้านแล้ว',
            'cancelled' => 'ยกเลิกแล้ว',
            'awaiting_payment' => 'รอชำระเงิน',
            'ready' => 'พร้อมให้รับที่ร้าน',
            default => 'ร้านกำลังเตรียมสินค้า',
        };
    }

    /**
     * ออเดอร์ฉบับเต็มสำหรับผู้ซื้อ
     *
     * @return array<string, mixed>
     */
    public static function order(Order $order): array
    {
        $order->loadMissing(['items', 'store']);
        $canCancel = $order->canBeCancelled();

        return [
            'id' => (int) $order->id,
            'order_number' => (string) $order->order_number,
            'checkout_group' => $order->checkout_group,
            'status' => (string) $order->status,
            'status_label' => $order->status_label,
            'payment_status' => (string) $order->payment_status,
            'payment_status_label' => self::orderPaymentLabel($order),
            'payment_method' => $order->payment_method,
            'payment_method_label' => PaymentMethod::labelTh($order->payment_method),
            'delivery_method' => $order->delivery_method ?? Order::DELIVERY_PARCEL,
            'store' => $order->store ? self::storeBrief($order->store) : null,
            'subtotal' => round((float) $order->subtotal, 2),
            'shipping_fee' => round((float) $order->shipping_fee, 2),
            'discount' => round((float) $order->discount_amount, 2),
            // vat = VAT ที่บวกเพิ่มตอนชำระ (เฉพาะออเดอร์ก่อน 2026-12-25 · แอปรุ่นเก่าแสดงเป็นแถวบวกเพิ่ม)
            // vat_included = VAT ที่อยู่ในราคาสินค้าและค่าส่งแล้ว (ร้านจด VAT) · ร้านไม่จด VAT = 0 ทั้งคู่
            'vat' => $order->addedVatAmount(),
            'vat_included' => $order->includedVatAmount(),
            'vat_rate' => round((float) $order->vat_percentage, 2),
            'total_amount' => round((float) $order->total_amount, 2),
            // คืนเงินแล้ว: refunded_amount = ยอดที่เข้ากระเป๋าจริง · withheld_rider_fee = ค่าวิ่งไรเดอร์ที่หักไว้
            ...self::refundSummary($order),
            // 💸 คืนเงินบางส่วน: สถานะ (null|partial|full)
            'refund_status' => $order->getAttribute('refund_status'),
            'partially_refunded' => $order->getAttribute('refund_status') === 'partial',
            'currency' => 'THB',
            'shipping' => self::shipping($order),
            'items' => $order->items->map(fn (OrderItem $item) => self::orderItem($item))->values()->all(),
            'note' => $order->customer_notes,
            'tracking_number' => $order->tracking_number,
            'shipping_provider' => $order->shipping_provider,
            'tracking_url' => $order->tracking_url,
            'rider' => self::riderSummary($order),
            // 🏪 รับที่ร้าน: ที่อยู่ร้าน + รหัส/QR ที่ผู้ซื้อยื่นให้ร้าน (null = ไม่ได้เลือกรับที่ร้าน)
            'pickup' => self::buyerPickup($order),
            // 📦 ส่งของด่วน: ขั้นตอน + ปุ่มเรียกคนส่ง + รหัสที่ยื่นให้ร้าน (null = ไม่ได้เลือกส่งของด่วน)
            'express' => app(ExpressDeliveryService::class)->forBuyer($order),
            'can_cancel' => $canCancel,
            // กติกาตัดเวลา (2026-10-13): ชื่อเดียวกับออเดอร์ตลาดไทยพร้อม — แอปแสดงปุ่ม + เหตุผล (หาไรเดอร์ไม่ได้เกินเวลา)
            'buyer_can_cancel' => $canCancel,
            'buyer_cancel_note' => $order->buyerCancelNote($canCancel),
            'can_pay' => $order->canRetryPayment() && ! $order->isCod(),
            'can_confirm_received' => $order->canConfirmReceived(),
            'cancellation_reason' => $order->cancellation_reason,
            'created_at' => $order->created_at?->toISOString(),
            'paid_at' => $order->paid_at?->toISOString(),
            'shipped_at' => $order->shipped_at?->toISOString(),
            'delivered_at' => $order->delivered_at?->toISOString(),
            'cancelled_at' => $order->cancelled_at?->toISOString(),
            // 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด (null = ไม่ได้ล็อก) + ปุ่มไรเดอร์คนโปรดหลังส่งถึง
            'customer_rider_lock' => app(\App\Services\Rider\CustomerRiderLockService::class)->presentFor($order, 'buyer'),
            'favorite_rider' => auth()->user() ? app(\App\Services\Rider\CustomerRiderLockService::class)->deliveredRiderFor($order, auth()->user()) : null,
        ];
    }

    /**
     * ออเดอร์แบบย่อ (รายการ)
     *
     * @return array<string, mixed>
     */
    public static function orderSummary(Order $order): array
    {
        $first = $order->relationLoaded('items') ? $order->items->first() : $order->items()->first();

        return [
            'id' => (int) $order->id,
            'order_number' => (string) $order->order_number,
            'status' => (string) $order->status,
            'status_label' => $order->status_label,
            'payment_status' => (string) $order->payment_status,
            'payment_method' => $order->payment_method,
            'delivery_method' => $order->delivery_method ?? Order::DELIVERY_PARCEL,
            'total_amount' => round((float) $order->total_amount, 2),
            'refunded_amount' => round((float) ($order->getAttribute('refunded_amount') ?? 0), 2),
            'refund_status' => $order->getAttribute('refund_status'),
            'items_count' => (int) ($order->items_count ?? $order->items()->count()),
            'first_item' => $first ? [
                'product_name' => (string) $first->product_name,
                'product_image' => self::imageUrl($first->product_image),
            ] : null,
            'has_unread_messages' => (bool) $order->has_unread_messages,
            'last_message_at' => $order->last_message_at?->toISOString(),
            'created_at' => $order->created_at?->toISOString(),
        ];
    }

    /**
     * ข้อมูลการชำระเงินของรายการชำระ (QR พร้อมเพย์ / บัญชีโอน / redirect)
     *
     * @param  array<string, mixed>  $paymentData  ผลจาก provider->process() (ถ้ามี)
     * @return array<string, mixed>
     */
    public static function payment(PaymentTransaction $transaction, array $paymentData = []): array
    {
        $response = [
            'transaction_id' => (string) $transaction->transaction_id,
            'order_id' => $transaction->order_id ? (int) $transaction->order_id : null,
            'status' => (string) $transaction->status,
            'amount' => round((float) $transaction->amount, 2),
            'currency' => $transaction->currency ?? 'THB',
            'payment_method' => $transaction->payment_method,
            'expired_at' => $transaction->expired_at?->toISOString(),
        ];

        $gatewayResponse = $paymentData['response'] ?? (is_array($transaction->gateway_response) ? $transaction->gateway_response : []);

        $qr = $paymentData['qr_code'] ?? $transaction->promptpay_qr_code;
        if ($qr) {
            $response['qr_code'] = $qr;
            $response['qr_code_url'] = $paymentData['qr_code_url'] ?? null;
            $response['ref_no'] = $paymentData['ref_no'] ?? $transaction->promptpay_ref_no;
        }

        if (! empty($gatewayResponse['promptpay_name'])) {
            $response['promptpay'] = [
                'account_name' => $gatewayResponse['promptpay_name'],
                'promptpay_id' => $gatewayResponse['promptpay_id'] ?? null,
            ];
        }

        if (isset($paymentData['approval_url'])) {
            $response['redirect_url'] = $paymentData['approval_url'];
            $response['redirect_required'] = true;
        } elseif (isset($paymentData['authorize_uri'])) {
            $response['redirect_url'] = $paymentData['authorize_uri'];
            $response['redirect_required'] = true;
        } elseif (! empty($gatewayResponse['redirect_required'])) {
            $response['redirect_required'] = true;
        }

        if (isset($paymentData['client_secret'])) {
            $response['client_secret'] = $paymentData['client_secret'];
        }

        if (isset($gatewayResponse['deep_link'])) {
            $response['deep_link'] = $gatewayResponse['deep_link'];
        }

        // 🪙 (2026-10-13) เหรียญ TPIX — ยอดเหรียญตรงตัว กระเป๋ารับเงิน QR และลิงก์หน้าจ่าย (แอปเปิด pay_url ได้เลย)
        if ($transaction->payment_method === 'tpix') {
            $response['tpix'] = \App\Services\TpixPay\TpixPaymentPresenter::forTransaction($transaction, $paymentData);
            if (! empty($response['tpix']['pay_url'])) {
                $response['redirect_url'] = $response['tpix']['pay_url'];
            }
        }

        if ($transaction->payment_method === 'bank_transfer' && isset($gatewayResponse['bank_name'])) {
            $response['bank_info'] = [
                'bank_name' => $gatewayResponse['bank_name'],
                'bank_code' => $gatewayResponse['bank_code'] ?? null,
                'account_number' => $gatewayResponse['account_number'] ?? null,
                'account_name' => $gatewayResponse['account_name'] ?? null,
                'branch' => $gatewayResponse['branch'] ?? null,
                'ref_no' => $gatewayResponse['ref_no'] ?? null,
                'instructions' => $gatewayResponse['instructions'] ?? null,
            ];
        }

        if ($transaction->gateway_transaction_id) {
            $response['gateway_transaction_id'] = $transaction->gateway_transaction_id;
        }

        return $response;
    }
}
