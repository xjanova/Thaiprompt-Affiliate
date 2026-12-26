<?php

namespace App\Services\Live;

use App\Exceptions\ShopException;
use App\Models\LiveSession;
use App\Models\LiveSessionProduct;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ราคาไลฟ์ + โควตาของสินค้าในไลฟ์ — จุดเดียวที่ตะกร้าและ checkout ทุกเส้นทางใช้ถามราคา
 *
 * กติกา:
 *   - ราคาไลฟ์ใช้ได้เฉพาะตอนไลฟ์นั้น "ขายได้อยู่" (LiveSettings::sessionSelling: ระบบเปิด + กำลังออกอากาศ + ยังไม่เกินเวลาสูงสุด)
 *     และอ่านจากฐานข้อมูลเสมอ (ไม่รับราคาจากผู้ซื้อ)
 *   - สิทธิ์ราคาไลฟ์ของสินค้า 1 ตัว = min(โควตาที่เหลือ, จำกัดต่อคน − ที่ผู้ซื้อคนนี้ซื้อไปแล้ว) คิดรวมทั้งตะกร้า
 *     ไล่แถวตาม line key จากน้อยไปมาก: แถวที่จำนวนทั้งแถวยังอยู่ในสิทธิ์ → ราคาไลฟ์ แล้วหักสิทธิ์
 *     แถวที่เกินสิทธิ์ → ราคาปกติทั้งแถว (order_items 1 แถวมีราคาต่อชิ้นเดียว) — ยังสั่งซื้อได้เสมอ
 *   - ตอนสั่งซื้อ: ล็อกแถวแล้วจัดสรรซ้ำด้วยตัวเดียวกัน ผลไม่ตรงกับที่ผู้ซื้อเห็น = ไม่สร้างออเดอร์ (PRICE_CHANGED)
 *     โหลดตะกร้าใหม่จะเห็นราคาล่าสุดและสั่งต่อได้
 *   - ยกเลิกออเดอร์ = คืนโควตา
 */
class LiveOfferService
{
    public function __construct(private readonly LiveSettings $settings) {}

    /**
     * สินค้าที่อยู่ในไลฟ์ซึ่งขายราคาไลฟ์ได้อยู่ (คีย์ = product_id · ถ้าอยู่หลายไลฟ์ใช้ไลฟ์ล่าสุด)
     *
     * @param  array<int, int|string|null>  $productIds
     * @return array<int, LiveSessionProduct>
     */
    public function listingsFor(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === [] || ! $this->settings->enabled()) {
            return [];
        }

        $rows = LiveSessionProduct::query()
            ->select('live_session_products.*')
            ->join('live_sessions', 'live_sessions.id', '=', 'live_session_products.live_session_id')
            ->where('live_sessions.status', LiveSession::STATUS_LIVE)
            ->where('live_sessions.started_at', '>', $this->settings->sellingCutoff())
            ->whereIn('live_session_products.product_id', $ids)
            ->orderBy('live_session_products.live_session_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->product_id] = $row;
        }

        return $map;
    }

    /**
     * คิดราคาทุกแถวของตะกร้าพร้อมกัน (ตัวจัดสรรสิทธิ์ราคาไลฟ์ตัวเดียวของระบบ)
     *
     * @param  array<int, array{key: int, product: Product, quantity: int, normal_price?: float|null}>  $lines
     *                                                                                                     normal_price = ราคาปกติตามช่องทางของแถว (รับที่ร้าน = ราคาร้าน)
     *                                                                                                     ไม่ส่ง = products.price (ราคาออนไลน์)
     * @param  array<int, LiveSessionProduct>|null  $listings  product_id => listing (ไม่ส่ง = อ่านไลฟ์ที่ขายได้อยู่ตอนนี้)
     * @return array<int, array{unit_price: float, normal_price: float, is_live_price: bool, listing: ?LiveSessionProduct}> คีย์ = line key
     */
    public function priceLines(array $lines, ?User $user, ?array $listings = null): array
    {
        $listings ??= $this->listingsFor(array_map(fn ($line) => (int) $line['product']->id, $lines));

        usort($lines, fn ($a, $b) => (int) $a['key'] <=> (int) $b['key']);

        /** @var array<int, int|null> $budget สิทธิ์ราคาไลฟ์ที่เหลือต่อ listing (null = ไม่จำกัด) */
        $budget = [];
        $out = [];

        foreach ($lines as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $qty = max(0, (int) $line['quantity']);
            // ราคาปกติของช่องทาง (2026-12-19): รับที่ร้าน = ราคาร้าน · ออนไลน์ = ราคาร้าน + GP — ราคาไลฟ์ใช้เมื่อถูกกว่าเท่านั้น
            $normal = round((float) ($line['normal_price'] ?? $product->price), 2);
            $listing = $listings[(int) $product->id] ?? null;

            $row = ['unit_price' => $normal, 'normal_price' => $normal, 'is_live_price' => false, 'listing' => $listing];
            $livePrice = $listing?->effectiveLivePrice($normal);

            if ($listing && $livePrice !== null && $qty > 0) {
                $id = (int) $listing->id;
                if (! array_key_exists($id, $budget)) {
                    $budget[$id] = $this->allowance($listing, $user);
                }

                if ($budget[$id] === null || $qty <= $budget[$id]) {
                    $row['unit_price'] = $livePrice;
                    $row['is_live_price'] = true;
                    if ($budget[$id] !== null) {
                        $budget[$id] -= $qty;
                    }
                }
            }

            $out[(int) $line['key']] = $row;
        }

        return $out;
    }

    /**
     * จองโควตาของทุกบรรทัดที่เป็นสินค้าในไลฟ์ (เรียกใน transaction ของ checkout หลังล็อกตะกร้าแล้ว)
     *
     * @param  array<int, array<string, mixed>>  $groups  ผลจาก ShopCartService::buildGroups
     * @return array{sessions: array<int, int>, items: array<int, int>}
     *
     * @throws ShopException PRICE_CHANGED เมื่อราคาที่ผู้ซื้อเห็นไม่ตรงกับผลจัดสรรล่าสุด
     */
    public function reserve(array $groups, User $user): array
    {
        $lines = [];
        foreach ($groups as $group) {
            foreach ($group['lines'] as $line) {
                $lines[] = [
                    'key' => (int) $line['line_key'],
                    'product' => $line['product'],
                    'quantity' => (int) $line['quantity'],
                    // ราคาปกติตามช่องทางที่คิดไว้ — ตรวจซ้ำด้วยฐานเดียวกัน (ไม่งั้นแถวรับที่ร้านเด้ง PRICE_CHANGED)
                    'normal_price' => isset($line['normal_price']) ? (float) $line['normal_price'] : null,
                    'unit_price' => (float) $line['unit_price'],
                    'is_live_price' => ! empty($line['is_live_price']),
                    'listing' => $line['live_listing'] ?? null,
                ];
            }
        }

        return $this->reserveLines($lines, $user);
    }

    /**
     * จองโควตาจากรายการแถวตรงๆ (เส้นทาง checkout เดิมของเว็บเรียกตัวนี้) — ต้องอยู่ใน DB transaction
     *
     * @param  array<int, array{key: int, product: Product, quantity: int, unit_price: float, is_live_price: bool, listing: ?LiveSessionProduct}>  $lines
     *                                                                                                                                                     ราคาที่คิดให้ผู้ซื้อไปแล้ว (ผลจาก priceLines)
     * @return array{sessions: array<int, int>, items: array<int, int>}
     *                                                                  sessions: line key => live_sessions.id (นับเป็นยอดขายของไลฟ์)
     *                                                                  items: line key => live_session_products.id (ได้ราคาไลฟ์ กินโควตา)
     *
     * @throws ShopException PRICE_CHANGED
     */
    public function reserveLines(array $lines, User $user): array
    {
        $map = ['sessions' => [], 'items' => []];

        $wanted = array_values(array_filter($lines, fn ($line) => ! empty($line['listing'])));
        if ($wanted === []) {
            return $map;
        }

        // ล็อกทุกแถวเรียงตาม id เสมอ กัน deadlock ระหว่างผู้ซื้อหลายคนที่มีสินค้าชุดเดียวกัน
        $listingIds = array_values(array_unique(array_map(fn ($line) => (int) $line['listing']->id, $wanted)));
        sort($listingIds);

        $locked = LiveSessionProduct::whereIn('id', $listingIds)->orderBy('id')->lockForUpdate()->get();
        $sessions = LiveSession::whereIn('id', $locked->pluck('live_session_id')->unique()->all())->get()->keyBy('id');

        // เหลือเฉพาะ listing ของไลฟ์ที่ยังขายได้อยู่ (เงื่อนไขเดียวกับ listingsFor)
        $selling = [];
        foreach ($locked as $listing) {
            $session = $sessions->get($listing->live_session_id);
            if ($session && $this->settings->sessionSelling($session)) {
                $selling[(int) $listing->product_id] = $listing;
            }
        }

        // จัดสรรซ้ำด้วยค่าล่าสุดหลังล็อก (sold_qty + ที่ผู้ซื้อคนนี้ซื้อไปแล้ว)
        $fresh = $this->priceLines($wanted, $user, $selling);

        foreach ($wanted as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $key = (int) $line['key'];
            $now = $fresh[$key];

            if ($now['is_live_price'] !== (bool) $line['is_live_price'] || abs($now['unit_price'] - (float) $line['unit_price']) > 0.004) {
                throw ShopException::make(
                    ShopException::PRICE_CHANGED,
                    'ราคาของ "'.$product->name.'" เปลี่ยนแล้ว (ราคาไลฟ์หมดโควตา ครบสิทธิ์ต่อคน หรือไลฟ์จบ) กรุณาตรวจยอดอีกครั้ง',
                    409,
                    ['product_id' => (int) $product->id]
                );
            }

            $listing = $now['listing'];
            if (! $listing) {
                continue; // ไลฟ์จบไปแล้วและแถวนี้เป็นราคาปกติอยู่แล้ว — แค่ไม่นับเป็นยอดขายของไลฟ์
            }

            $map['sessions'][$key] = (int) $listing->live_session_id;

            // โควตานับเฉพาะชิ้นที่ขายราคาไลฟ์ — ซื้อราคาปกติไม่กินโควตา (แต่ยังนับเป็นยอดขายของไลฟ์)
            if ($now['is_live_price']) {
                $listing->sold_qty = (int) $listing->sold_qty + (int) $line['quantity'];
                $listing->save();
                $map['items'][$key] = (int) $listing->id;
            }
        }

        return $map;
    }

    /**
     * คืนโควตาเมื่อออเดอร์ถูกยกเลิก/คืนเงิน (เรียกซ้ำได้ — บรรทัดที่คืนแล้วถูกปลดการผูก)
     */
    public function releaseOrder(Order $order): void
    {
        $items = OrderItem::where('order_id', $order->id)->whereNotNull('live_session_product_id')->get();
        if ($items->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($items) {
            foreach ($items->sortBy('live_session_product_id') as $item) {
                $claimed = OrderItem::whereKey($item->id)
                    ->whereNotNull('live_session_product_id')
                    ->update(['live_session_product_id' => null]);

                if ($claimed !== 1) {
                    continue; // คำขออื่นคืนไปแล้ว
                }

                $listing = LiveSessionProduct::whereKey($item->live_session_product_id)->lockForUpdate()->first();
                if ($listing) {
                    $listing->sold_qty = max(0, (int) $listing->sold_qty - (int) $item->quantity);
                    $listing->save();
                }
            }
        });
    }

    /**
     * จำนวนที่ผู้ซื้อคนนี้สั่งสินค้าในไลฟ์นี้ไปแล้ว (ไม่นับออเดอร์ที่ยกเลิก เพราะถูกปลดการผูกแล้ว)
     */
    private function boughtBy(User $user, LiveSessionProduct $listing): int
    {
        return (int) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.user_id', $user->id)
            ->where('order_items.live_session_product_id', $listing->id)
            ->sum('order_items.quantity');
    }

    /**
     * สิทธิ์ราคาไลฟ์ที่ผู้ซื้อคนนี้ยังใช้ได้กับสินค้านี้ (null = ไม่จำกัด)
     * = min(โควตาที่เหลือ, จำกัดต่อคน − ที่ซื้อไปแล้ว) · ผู้ที่ยังไม่ล็อกอินคิดจากจำกัดต่อคนเต็มจำนวน
     */
    private function allowance(LiveSessionProduct $listing, ?User $user): ?int
    {
        $left = $listing->remainingQuota();

        if ($listing->per_buyer_limit !== null) {
            $personal = max(0, (int) $listing->per_buyer_limit - ($user ? $this->boughtBy($user, $listing) : 0));
            $left = $left === null ? $personal : min($left, $personal);
        }

        return $left;
    }
}
