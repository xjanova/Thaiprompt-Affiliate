<?php

namespace App\Services\Live;

use App\Models\LiveSession;
use App\Models\LiveSessionOutput;
use App\Models\LiveSessionProduct;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Shop\ShopPresenter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * แปลงข้อมูลไลฟ์เป็นรูปแบบที่หน้าเว็บ/แอปใช้
 *
 * ⚠️ ทุกเมธอดในคลาสนี้เป็นข้อมูลสาธารณะ ยกเว้น forSeller() — ห้ามใส่คีย์ส่งภาพหรือข้อมูลผู้ซื้อในเมธอดสาธารณะ
 */
class LivePresenter
{
    public function __construct(
        private readonly LiveViewerService $viewers,
        private readonly LiveSettings $settings,
    ) {}

    /**
     * การ์ดไลฟ์ (หน้ารวม / รายการในแอป)
     *
     * @return array<string, mixed>
     */
    public function card(LiveSession $session): array
    {
        $store = $session->store;

        return [
            'id' => (int) $session->id,
            'title' => (string) $session->title,
            'description' => $session->description,
            'status' => (string) $session->status,
            'cover_image' => $this->cover($session),
            'scheduled_at' => $session->scheduled_at?->toIso8601String(),
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'viewer_count' => (int) $session->viewer_count,
            'likes_count' => (int) $session->likes_count,
            'comments_enabled' => (bool) $session->comments_enabled,
            'store' => $store ? [
                'id' => (int) $store->id,
                'name' => (string) $store->store_name,
                'slug' => (string) $store->store_slug,
                'logo' => $store->logo_url,
            ] : null,
            'url' => route('live.show', $session->id),
        ];
    }

    /**
     * สถานะที่หน้าดูถามซ้ำ (แคช 2 วินาทีต่อไลฟ์ — คนดูพันคนถามพร้อมกันก็อ่านฐานข้อมูลชุดเดียว)
     *
     * @return array<string, mixed>
     */
    public function state(LiveSession $session): array
    {
        return Cache::remember(LiveRealtime::stateCacheKey((int) $session->id), 2, function () use ($session) {
            $fresh = LiveSession::with('store')->find($session->id) ?? $session;
            $this->viewers->refreshCount($fresh);

            return [
                'id' => (int) $fresh->id,
                'status' => (string) $fresh->status,
                'title' => (string) $fresh->title,
                'viewer_count' => (int) $fresh->viewer_count,
                'likes_count' => (int) $fresh->likes_count,
                'comments_enabled' => (bool) $fresh->comments_enabled,
                'pinned_product_id' => $fresh->pinned_product_id ? (int) $fresh->pinned_product_id : null,
                'playback' => $this->playback($fresh),
                'products' => $this->products($fresh),
                'server_time' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * ที่อยู่สำหรับเล่นวิดีโอ (สาธารณะ — ไม่มีคีย์ส่งภาพ)
     *
     * @return array{player_url: ?string, hls_url: ?string, whep_url: ?string, mode: string}
     */
    public function playback(LiveSession $session): array
    {
        $visible = $session->isLive() || ($session->status === LiveSession::STATUS_ENDED && $session->supportsRestream());

        return [
            'mode' => (string) $session->ingest_mode,
            'player_url' => $visible ? $session->playerUrl() : null,
            'hls_url' => $visible ? $session->hlsUrl() : null,
            'whep_url' => $session->isLive() && ! $session->supportsRestream() ? $session->cf_whep_url : null,
        ];
    }

    /**
     * สินค้าในไลฟ์พร้อมราคาและจำนวนคงเหลือ
     *
     * ฝั่งลูกค้า (ค่าเริ่มต้น): live_price มีค่าเฉพาะตอนที่ตะกร้าคิดราคาไลฟ์ให้จริง
     * ฝั่งผู้ขาย ($forSeller): live_price = ราคาที่ร้านตั้งเสมอ และมี live_price_active บอกว่าตอนนี้มีผลหรือไม่
     *
     * @return array<int, array<string, mixed>>
     */
    public function products(LiveSession $session, bool $forSeller = false): array
    {
        $listings = LiveSessionProduct::with(['product' => fn ($q) => $q->withTrashed()])
            ->where('live_session_id', $session->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $selling = $this->settings->sessionSelling($session);

        $out = [];
        foreach ($listings as $listing) {
            $product = $listing->product;
            if (! $product || $product->trashed()) {
                continue;
            }

            $normal = round((float) $product->price, 2);
            $offer = $listing->effectiveLivePrice($normal);
            // ราคาไลฟ์มีค่าเฉพาะตอนที่ตะกร้าคิดราคาไลฟ์ให้จริง (เงื่อนไขเดียวกับ LiveOfferService)
            $livePrice = $selling ? $offer : null;
            $raw = $listing->live_price !== null ? round((float) $listing->live_price, 2) : null;
            // ไลฟ์ที่นัดไว้: บอกราคาล่วงหน้าด้วยคีย์แยก (ยังซื้อราคานี้ไม่ได้จนกว่าจะเริ่มไลฟ์)
            $upcomingPrice = $session->isScheduled() ? $offer : null;
            $remaining = $listing->remainingQuota();
            if ($livePrice !== null && $remaining === 0) {
                $livePrice = null; // โควตาราคาไลฟ์หมดแล้ว → กลับเป็นราคาปกติ
            }
            // ผู้ขายต้องเห็นราคาที่ตัวเองตั้งเสมอ (ไลฟ์ยังไม่เริ่ม/ปิดระบบ/โควตาหมดก็ตาม) + ธงว่าตอนนี้มีผลกับลูกค้าหรือไม่
            $active = $livePrice !== null;
            $shownPrice = $forSeller ? $raw : $livePrice;

            $stock = $product->track_inventory ? max(0, (int) $product->stock_quantity) : null;
            $buyable = $product->purchaseBlockReason() === null && $product->isInStock();

            $out[] = [
                'id' => (int) $product->id,
                'listing_id' => (int) $listing->id,
                'name' => (string) $product->name,
                'image' => ShopPresenter::productImages($product)[0] ?? null,
                'price' => $normal,
                'live_price' => $shownPrice,
                'upcoming_live_price' => $upcomingPrice,
                'discount_percent' => $shownPrice !== null && $normal > 0 && $shownPrice < $normal ? (int) round((1 - $shownPrice / $normal) * 100) : 0,
                'quota' => $listing->quota,
                'quota_remaining' => $remaining,
                'sold_qty' => (int) $listing->sold_qty,
                'per_buyer_limit' => $listing->per_buyer_limit,
                'stock' => $stock,
                'is_buyable' => $buyable,
                'is_pinned' => (int) $session->pinned_product_id === (int) $product->id,
            ] + ($forSeller ? ['live_price_active' => $active] : []) + [
                'url' => $product->slug ? route('shop.show', $product->slug) : null,
            ];
        }

        return $out;
    }

    /**
     * ข้อมูลสำหรับเจ้าของไลฟ์ (หน้าควบคุม) — รวมรายงานและการส่งต่อ
     *
     * @return array<string, mixed>
     */
    public function forSeller(LiveSession $session): array
    {
        return $this->card($session) + [
            'ingest_mode' => (string) $session->ingest_mode,
            'is_prepared' => (bool) $session->cf_input_uid,
            'supports_restream' => $session->supportsRestream(),
            'pinned_product_id' => $session->pinned_product_id ? (int) $session->pinned_product_id : null,
            'ended_reason' => $session->ended_reason,
            'playback' => $this->playback($session),
            // ฝั่งผู้ขาย: live_price = ราคาที่ร้านตั้ง (ค่าดิบ) + live_price_active
            'products' => $this->products($session, true),
            'outputs' => $session->outputs()->orderBy('id')->get()->map(fn (LiveSessionOutput $o) => $this->output($o))->all(),
            'report' => $this->report($session),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function output(LiveSessionOutput $output): array
    {
        return [
            'id' => (int) $output->id,
            'destination_id' => $output->destination_id ? (int) $output->destination_id : null,
            'platform' => (string) $output->platform,
            'label' => (string) $output->label,
            'status' => (string) $output->status,
            'stop_reason' => $output->stop_reason,
            'error' => $output->error,
            'billing_mode' => (string) $output->billing_mode,
            'rate_per_minute' => round((float) $output->rate_per_minute, 2),
            'billed_minutes' => (int) $output->billed_minutes,
            'fee_amount' => round((float) $output->fee_amount, 2),
            'started_at' => $output->started_at?->toIso8601String(),
            'stopped_at' => $output->stopped_at?->toIso8601String(),
        ];
    }

    /**
     * รายงานของไลฟ์: ยอดขาย คนดู อัตราที่คนดูกลายเป็นผู้ซื้อ
     *
     * @return array<string, mixed>
     */
    public function report(LiveSession $session): array
    {
        // ยอดขาย = เงินที่จ่ายแล้วหักที่คืน · ออเดอร์ที่ยังไม่จ่ายแยกไว้ต่างหาก (หลายใบหมดเวลาโดยไม่จ่าย)
        $orders = Order::where('live_session_id', $session->id)->whereNotIn('status', ['cancelled', 'refunded']);
        $paid = fn () => (clone $orders)->where('payment_status', 'paid');

        $ordersCount = $paid()->count();
        $sales = round((float) $paid()->sum(DB::raw('total_amount - LEAST(COALESCE(refunded_amount, 0), total_amount)')), 2);
        $waiting = (clone $orders)->where('payment_status', '!=', 'paid');
        $buyers = $paid()->distinct()->count('user_id');
        $units = (int) OrderItem::whereIn('order_id', $paid()->select('id'))->sum(DB::raw('GREATEST(CAST(quantity AS SIGNED) - CAST(COALESCE(refunded_quantity, 0) AS SIGNED), 0)'));

        $viewers = (int) $session->total_viewers;
        $seconds = $session->started_at
            ? max(0, ($session->ended_at ?? now())->getTimestamp() - $session->started_at->getTimestamp())
            : 0;

        return [
            'orders_count' => $ordersCount,
            'sales_amount' => $sales,
            // แอปรุ่นเดิมอ่านช่องนี้ เก็บไว้ให้ตรงกัน
            'paid_sales_amount' => $sales,
            'waiting_orders_count' => (clone $waiting)->count(),
            'waiting_sales_amount' => round((float) (clone $waiting)->sum('total_amount'), 2),
            'units_sold' => $units,
            'buyers_count' => $buyers,
            'total_viewers' => $viewers,
            'peak_viewers' => (int) $session->peak_viewers,
            'likes_count' => (int) $session->likes_count,
            'comments_count' => (int) $session->comments_count,
            // ผู้ซื้อ ÷ คนดูทั้งหมด (คนดูที่ไม่ล็อกอินนับเป็นคนดู แต่ซื้อไม่ได้จนกว่าจะล็อกอิน)
            'conversion_rate' => $viewers > 0 ? round(min(100, $buyers / $viewers * 100), 1) : 0.0,
            'duration_minutes' => (int) floor($seconds / 60),
            'restream_fee' => round((float) LiveSessionOutput::where('live_session_id', $session->id)->sum('fee_amount'), 2),
        ];
    }

    /**
     * ภาพปก: ที่ร้านตั้ง → รูปสินค้าตัวแรก → โลโก้ร้าน
     */
    private function cover(LiveSession $session): ?string
    {
        if ($session->cover_image) {
            return ShopPresenter::imageUrl($session->cover_image);
        }

        $first = LiveSessionProduct::with('product')->where('live_session_id', $session->id)->orderBy('sort_order')->orderBy('id')->first();
        if ($first?->product) {
            $image = ShopPresenter::productImages($first->product)[0] ?? null;
            if ($image) {
                return $image;
            }
        }

        return $session->store?->logo_url;
    }
}
