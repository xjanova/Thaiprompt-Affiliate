<?php

namespace App\Services\Sourcing;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingPurchase;
use App\Models\Sourcing\SourcingWorker;
use App\Models\User;
use App\Services\RiderNotificationService;
use App\Services\Shop\SellerOrderService;
use App\Support\Carriers;
use App\Support\SourcingSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * ลูกค้าจ่ายแล้ว → เข้าคิวสั่งซื้อที่ต้นทาง
 *
 * เงินของลูกค้าเข้าก่อนเสมอ คิวนี้จึงมีเฉพาะออเดอร์ที่จ่ายแล้ว · ตรวจราคาต้นทางซ้ำทันทีที่มีออเดอร์
 * ทุนขึ้นเกินที่ยอมรับหรือของหมด = ให้คนตัดสินใจก่อนสั่ง
 */
class SourcingPurchases
{
    /** สร้างคิวให้ออเดอร์ที่จ่ายแล้ว (เรียกซ้ำได้ ไม่เกิดรายการซ้ำ) */
    public function createForOrder(Order $order): int
    {
        $order = Order::with('items')->find($order->id);
        if (! $order || $order->payment_status !== 'paid' || in_array($order->status, ['cancelled', 'refunded'], true)) {
            return 0;
        }

        $made = 0;
        foreach ($order->items as $item) {
            $product = Product::withTrashed()->find($item->product_id);
            if (! $product || blank($product->external_platform) || $product->is_affiliate) {
                continue;
            }
            $source = SourcedProduct::where('product_id', $product->parent_product_id ?: $product->id)->first();
            if (! $source || SourcingPurchase::where('order_item_id', $item->id)->exists()) {
                continue;
            }
            $attributes = is_array($stored = $product->getAttribute('attributes')) ? $stored : [];
            $purchase = SourcingPurchase::firstOrCreate(['order_item_id' => $item->id], [
                'order_id' => $order->id,
                'product_id' => $source->product_id,
                'platform' => $source->platform,
                'item_id' => $source->item_id,
                'sku_id' => $attributes['source_sku'] ?? null,
                'variant_label' => $product->variant_label,
                'url' => $source->url,
                'quantity' => (int) $item->quantity,
                'expected_cost' => (float) ($product->cost_price ?? $source->cost),
            ]);
            $made++;
            if ($problem = self::addressProblem($order)) {
                $this->mark($purchase->refresh(), $problem, null);
            }
            app(SourcingPlanner::class)->refresh($source, SourcingJob::PRIORITY_PURCHASE);
        }

        if ($made > 0) {
            $blocked = SourcingWorker::where('is_active', true)->exists() && ! SourcingWorker::anyReady();
            app(RiderNotificationService::class)->notifyAdmins(
                'มีออเดอร์ที่ต้องสั่งซื้อจาก Lazada',
                "ออเดอร์ {$order->order_number} จ่ายเงินแล้ว รอสั่งซื้อ {$made} รายการ".($blocked ? ' (เครื่องตรวจราคาพักหรือออฟไลน์อยู่ กรุณาดูราคาที่ Lazada เอง)' : ''),
                ['order_id' => $order->id], route('admin.lazada-hub.sourcing.purchases'), 'sourcing_alert'
            );
        }

        return $made;
    }

    /** ตาข่ายกันหลุด: ออเดอร์จ่ายแล้วที่ยังไม่มีคิว (เช่นตอนสร้างคิวฐานข้อมูลสะดุด) */
    public function reconcile(): int
    {
        $ids = OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('sourced_products as s', fn ($j) => $j->on('s.product_id', '=', DB::raw('COALESCE(products.parent_product_id, products.id)')))
            ->leftJoin('sourcing_purchases as p', 'p.order_item_id', '=', 'order_items.id')
            ->whereNull('p.id')->where('orders.payment_status', 'paid')->whereNotIn('orders.status', ['cancelled', 'refunded', 'delivered', 'completed'])
            ->where('orders.created_at', '>', now()->subDays(30))
            ->distinct()->limit(50)->pluck('orders.id');

        return (int) Order::whereIn('id', $ids)->get()->sum(fn (Order $o) => $this->createForOrder($o));
    }

    /** รายการที่รอสั่งซื้อตรวจราคาซ้ำทุก 2 ชั่วโมงจนกว่าจะสั่ง ราคากลับมาปกติ = พร้อมสั่งเอง */
    public function recheckOpen(): int
    {
        $productIds = SourcingPurchase::open()->where(fn ($q) => $q->whereNull('cost_checked_at')->orWhere('cost_checked_at', '<', now()->subHours(2)))
            ->groupBy('product_id')->orderByRaw('MIN(id)')->limit(20)->pluck('product_id');
        $planner = app(SourcingPlanner::class);
        $sources = SourcedProduct::whereIn('product_id', $productIds)->get()->reject(fn ($s) => $planner->askedSince($s, now()->subHours(2)));
        $sources->each(fn (SourcedProduct $s) => $planner->refresh($s, SourcingJob::PRIORITY_PURCHASE));

        return $sources->count();
    }

    /** แอดมินกดตรวจราคาตอนนี้ · false = สินค้าต้นทางไม่อยู่ในระบบแล้ว */
    public function recheck(SourcingPurchase $purchase): bool
    {
        $source = SourcedProduct::where('product_id', $purchase->product_id)->first();
        if (! $source) {
            return false;
        }
        app(SourcingPlanner::class)->refresh($source, SourcingJob::PRIORITY_PURCHASE);

        return true;
    }

    /** ที่อยู่ขาดส่วนไหน = สั่งไปก็ส่งไม่ถึง · null = ครบ */
    private static function addressProblem(?Order $order): ?string
    {
        $to = SourcingPurchase::recipient($order);
        $missing = array_keys(array_filter([
            'ชื่อผู้รับ' => $to['name'] === '',
            'เบอร์โทร' => strlen((string) preg_replace('/\D/', '', $to['phone'])) < 9,
            'ที่อยู่' => $to['address'] === '',
        ]));

        return $missing === [] ? null : 'ข้อมูลจัดส่งไม่ครบ ขาด'.implode(' ', $missing).' กรุณาถามลูกค้าก่อนสั่ง';
    }

    public function orderCancelled(Order $order): void
    {
        SourcingPurchase::where('order_id', $order->id)
            ->whereNull('placing_at')->where(fn ($q) => $q->where('status', SourcingPurchase::WAITING)
            ->orWhere(fn ($w) => $w->where('status', SourcingPurchase::ATTENTION)->whereNull('external_order_no')))
            ->update(['status' => SourcingPurchase::CANCELLED, 'note' => 'ลูกค้ายกเลิกหรือได้เงินคืนก่อนสั่งซื้อ']);

        $ordered = SourcingPurchase::where('order_id', $order->id)
            // เครื่องกดสั่งไปแล้วแต่ยังไม่รู้ผล ก็ต้องให้คนไปดูที่ต้นทางเหมือนกัน
            ->where(fn ($q) => $q->where('status', SourcingPurchase::ORDERED)
                ->orWhere(fn ($w) => $w->where('status', SourcingPurchase::ATTENTION)->whereNotNull('placing_at')))
            ->update(['status' => SourcingPurchase::ATTENTION, 'note' => 'ออเดอร์ของลูกค้าถูกยกเลิกแล้ว กรุณายกเลิกคำสั่งซื้อที่ Lazada ด้วย']);
        if ($ordered > 0) {
            app(RiderNotificationService::class)->notifyAdmins('ต้องยกเลิกคำสั่งซื้อที่ Lazada',
                "ออเดอร์ {$order->order_number} ถูกยกเลิกหลังสั่งซื้อที่ต้นทางไปแล้ว",
                ['order_id' => $order->id], route('admin.lazada-hub.sourcing.purchases'), 'sourcing_alert');
        }
    }

    /**
     * ได้ราคาล่าสุดของต้นทางแล้ว → เทียบกับทุนตอนขาย
     *
     * @param  array<string, mixed>  $item
     */
    public function priceChecked(SourcedProduct $source, array $item): void
    {
        $skus = collect($item['skus'])->keyBy('sku_id');
        $tolerance = 1 + SourcingSettings::get('cost_tolerance_percent') / 100;
        $pricing = app(SourcingPricing::class);

        foreach ($this->openFor($source) as $purchase) {
            $sku = $skus->get($purchase->sku_id);
            $cost = $sku ? $pricing->base($sku['price'], $sku['shipping']) : null;
            $problem = self::addressProblem($purchase->order) ?? match (true) {
                $sku === null => 'ไม่พบตัวเลือกนี้ที่ต้นทางแล้ว',
                $sku['stock'] < $purchase->quantity => 'ต้นทางมีของไม่พอ (สั่งได้ '.$sku['stock'].' ชิ้นต่อครั้ง)',
                $cost > $purchase->expected_cost * $tolerance => 'ทุนขึ้นจาก '.number_format($purchase->expected_cost, 2).' เป็น '.number_format($cost, 2).' บาทต่อชิ้น',
                default => null,
            };
            $this->mark($purchase, $problem, $cost);
        }
    }

    public function sourceGone(SourcedProduct $source): void
    {
        foreach ($this->openFor($source) as $purchase) {
            $this->mark($purchase, 'หน้าสินค้าที่ต้นทางเปิดไม่ได้แล้ว', null);
        }
    }

    /**
     * แอดมินสั่งซื้อที่ต้นทางแล้ว
     *
     * @throws ValidationException สถานะเปลี่ยนไปแล้ว / เลขคำสั่งซื้อเป็นของลูกค้าคนอื่น
     */
    public function markOrdered(SourcingPurchase $purchase, string $orderNo, ?float $cost, ?int $adminId): void
    {
        $orderNo = trim($orderNo);
        // คำสั่งซื้อหนึ่งส่งได้ที่อยู่เดียว เลขเดียวกันคนละออเดอร์ = คัดลอกเลขผิด
        $other = SourcingPurchase::with('order')->where('platform', $purchase->platform)->where('external_order_no', $orderNo)
            ->where('order_id', '!=', $purchase->order_id)->first();
        if ($other) {
            throw ValidationException::withMessages(['external_order_no' => 'เลขคำสั่งซื้อนี้บันทึกไว้กับออเดอร์ '.($other->order?->order_number ?? '#'.$other->order_id).' แล้ว กรุณาตรวจเลขอีกครั้ง']);
        }
        $this->transition($purchase, [SourcingPurchase::WAITING, SourcingPurchase::ATTENTION], [
            'status' => SourcingPurchase::ORDERED, 'external_order_no' => $orderNo, 'actual_cost' => $cost,
            'ordered_at' => now(), 'handled_by' => $adminId, 'note' => null,
            // เครื่องไม่ได้เป็นคนกดสั่ง = ไม่รู้ว่าสั่งจากบัญชีไหน
            'worker_id' => DB::raw('CASE WHEN placing_at IS NULL THEN NULL ELSE worker_id END'),
        ]);
    }

    /**
     * ได้เลขพัสดุแล้ว — ส่งครบทุกรายการของออเดอร์เมื่อไร แจ้งส่งให้ลูกค้าเมื่อนั้น
     *
     * @param  int|null  $adminId  null = เครื่องเช็กเจอเลขพัสดุเอง
     * @return bool แจ้งส่งออเดอร์ของลูกค้าให้แล้วหรือยัง
     *
     * @throws ValidationException
     */
    public function markShipped(SourcingPurchase $purchase, string $tracking, string $carrier, ?int $adminId): bool
    {
        $this->transition($purchase, [SourcingPurchase::ORDERED], [
            'status' => SourcingPurchase::SHIPPED, 'tracking_number' => $tracking, 'carrier' => $carrier,
            'shipped_at' => now(),
        ] + ($adminId ? ['handled_by' => $adminId] : []));

        $order = Order::with('items')->find($purchase->order_id);
        $seller = User::find(Product::findOfficialSellerId());
        if (! $order || ! $seller) {
            return false;
        }
        $official = $order->items->where('seller_id', $seller->id)->pluck('id');
        // รายการที่แอดมินปิดเอง (คืนเงินแล้ว) ไม่ต้องรอ
        $settled = SourcingPurchase::whereIn('order_item_id', $official)
            ->whereIn('status', [SourcingPurchase::SHIPPED, SourcingPurchase::CANCELLED])->count();
        if ($settled < $official->count()) {
            return false; // ยังมีของชิ้นอื่นในออเดอร์ที่ไม่ได้ส่ง
        }

        try {
            app(SellerOrderService::class)->perform($order, $seller, 'ship',
                ['tracking_number' => $tracking, 'provider' => $carrier, 'shipping_provider_id' => Carriers::provider($carrier)?->id]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Sourcing: แจ้งส่งออเดอร์ไม่สำเร็จ', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            if ($adminId === null) {
                app(RiderNotificationService::class)->notifyAdmins('มีเลขพัสดุแล้ว แต่แจ้งส่งให้ลูกค้าไม่ได้',
                    "ออเดอร์ {$order->order_number} ได้เลขพัสดุ {$tracking} ({$carrier}) กรุณาตรวจสถานะออเดอร์แล้วแจ้งส่งเอง",
                    ['order_id' => $order->id], route('admin.lazada-hub.sourcing.purchases', ['status' => SourcingPurchase::SHIPPED]), 'sourcing_alert');
            }

            return false;
        }
    }

    /**
     * แอดมินปิดรายการเอง (จัดการคืนเงินหรือแก้ปัญหาทางอื่นแล้ว)
     *
     * @throws ValidationException
     */
    public function close(SourcingPurchase $purchase, int $adminId): void
    {
        $this->transition($purchase, [SourcingPurchase::ATTENTION], [
            'status' => SourcingPurchase::CANCELLED, 'handled_by' => $adminId,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, SourcingPurchase> */
    private function openFor(SourcedProduct $source)
    {
        return SourcingPurchase::open()->with('order')->where('product_id', $source->product_id)->get();
    }

    private function mark(SourcingPurchase $purchase, ?string $problem, ?float $cost): void
    {
        $isNew = $problem !== null && $purchase->status !== SourcingPurchase::ATTENTION;
        SourcingPurchase::whereKey($purchase->id)->whereNull('placing_at')->whereIn('status', [SourcingPurchase::WAITING, SourcingPurchase::ATTENTION])->update([
            'status' => $problem ? SourcingPurchase::ATTENTION : SourcingPurchase::WAITING,
            'note' => $problem,
            'current_cost' => $cost,
            'cost_checked_at' => $cost === null ? $purchase->cost_checked_at : now(),
        ]);
        if ($isNew) {
            app(RiderNotificationService::class)->notifyAdmins('ออเดอร์ที่ต้องสั่งจาก Lazada มีปัญหา', $problem,
                ['order_id' => $purchase->order_id], route('admin.lazada-hub.sourcing.purchases'), 'sourcing_alert');
        }
    }

    /**
     * @param  array<int, string>  $from
     * @param  array<string, mixed>  $values
     */
    private function transition(SourcingPurchase $purchase, array $from, array $values): void
    {
        // เงื่อนไขสถานะอยู่ในคำสั่งเดียวกัน กดซ้ำหรือสองคนกดพร้อมกันจึงสำเร็จคนเดียว
        if (SourcingPurchase::whereKey($purchase->id)->whereIn('status', $from)->update($values) !== 1) {
            throw ValidationException::withMessages(['purchase' => 'รายการนี้เปลี่ยนสถานะไปแล้ว กรุณารีเฟรชหน้า']);
        }
    }
}
