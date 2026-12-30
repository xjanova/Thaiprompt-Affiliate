<?php

namespace App\Services\Qr;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\MlmMember;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\ReferralShareService;
use Illuminate\Support\Str;

/**
 * สินค้า ร้าน และลิงก์ชวนของสมาชิก ที่นำมาทำ QR ได้
 *
 * กติกา: คืนเฉพาะของเจ้าของที่ล็อกอินอยู่เสมอ (ห้ามรับ user id จาก request)
 * และลิงก์ที่คืนสร้างจากเส้นทางของระบบเท่านั้น
 */
class QrSourceService
{
    /** สินค้าร้าน e-commerce */
    public const PRODUCT = 'product';

    /** สินค้าร้านตลาดไทยพร้อม */
    public const LISTING = 'listing';

    /** หน้าร้าน e-commerce */
    public const STORE = 'store';

    /** หน้าร้านตลาดไทยพร้อม */
    public const MARKET = 'market';

    /** ลิงก์ชวนเพื่อนสมัคร */
    public const REFERRAL = 'referral';

    public const PER_PAGE = 12;

    public function __construct(private readonly ReferralShareService $referral) {}

    /**
     * ลิงก์หน้าร้านและลิงก์ชวนของสมาชิกคนนี้ (เฉพาะที่เปิดใช้ได้จริง)
     *
     * @return array<int, array{type: string, id: int, format: string, label: string, hint: string, url: string, live: bool, image: ?string}>
     */
    public function linksFor(User $user): array
    {
        $links = [];

        foreach ([self::STORE, self::MARKET, self::REFERRAL] as $type) {
            $link = $this->resolve($user, $type, null);
            if ($link !== null) {
                $links[] = $link;
            }
        }

        return $links;
    }

    /**
     * ร้านของสมาชิกที่ทำป้ายไวนิลหน้าร้านได้ — QR บนป้ายต้องใช้ได้ตลอดอายุป้าย
     *
     * @return array<int, array{key: string, kind: string, name: string, url: string, live: bool, hint: string}>
     */
    public function shopSignsFor(User $user): array
    {
        $signs = [];
        $rows = [
            [self::STORE, 'ร้าน e-commerce', $this->storeRow(VendorStore::currentFor($user))],
            [self::MARKET, 'ร้านตลาดไทยพร้อม', $this->marketRow($this->marketSeller($user))],
        ];

        foreach ($rows as [$key, $kind, $row]) {
            if ($row === null) {
                continue;
            }
            $signs[] = [
                'key' => $key,
                'kind' => $kind,
                'name' => $row['label'],
                'url' => $row['url'],
                'live' => $row['live'],
                'hint' => $row['hint'],
            ];
        }

        return $signs;
    }

    /**
     * ร้านไหนของสมาชิกมีสินค้าให้เลือกบ้าง (ใช้เปิด/ปิดแท็บ)
     *
     * @return array{product: int, listing: int}
     */
    public function countsFor(User $user): array
    {
        $seller = $this->marketSeller($user);

        return [
            self::PRODUCT => $this->onlineProducts($user)->count(),
            self::LISTING => $seller ? FreshMarketListing::where('seller_id', $seller->id)->count() : 0,
        ];
    }

    /**
     * รายการสินค้าของร้าน แบ่งหน้า + ค้นหา
     *
     * @return array{items: array<int, array<string, mixed>>, page: int, last_page: int, total: int}
     */
    public function products(User $user, string $type, string $keyword = '', int $page = 1): array
    {
        $keyword = trim(Str::limit($keyword, 80, ''));
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        if ($type === self::LISTING) {
            $seller = $this->marketSeller($user);
            $query = FreshMarketListing::query()->where('seller_id', $seller?->id ?? 0)
                ->when($keyword !== '', fn ($q) => $q->where('title', 'like', $like))
                ->with('seller');
        } else {
            $query = $this->onlineProducts($user)->with('images')
                ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)));
        }

        $rows = $query->latest('id')->paginate(self::PER_PAGE, ['*'], 'page', max(1, $page));

        return [
            'items' => collect($rows->items())->map(fn ($row) => $row instanceof FreshMarketListing ? $this->listingRow($row) : $this->productRow($row))->values()->all(),
            'page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),
            'total' => $rows->total(),
        ];
    }

    /**
     * ของชิ้นเดียวของสมาชิกคนนี้ — ไม่ใช่เจ้าของหรือไม่มีอยู่ = null
     *
     * @return array{type: string, id: int, format: string, label: string, hint: string, url: string, live: bool, image: ?string}|null
     */
    public function resolve(User $user, string $type, ?int $id): ?array
    {
        return match ($type) {
            self::PRODUCT => ($p = $this->onlineProducts($user)->with('images')->find($id)) ? $this->productRow($p) : null,
            self::LISTING => $this->ownListing($user, $id),
            self::STORE => $this->storeRow(VendorStore::currentFor($user)),
            self::MARKET => $this->marketRow($this->marketSeller($user)),
            self::REFERRAL => $this->referralRow($user),
            default => null,
        };
    }

    /**
     * ปลายทางปัจจุบันของ QR ที่ผูกกับสินค้า/ร้าน ตอนมีคนสแกน
     *
     * @return array{url: ?string, label: ?string, fallback: ?string} url = null เมื่อปิดขายหรือลบแล้ว · fallback = หน้าร้านที่ยังเปิดอยู่
     */
    public function destination(User $owner, string $type, ?int $id): array
    {
        $row = $this->resolve($owner, $type, $id);
        $shop = match ($type) {
            self::PRODUCT => $this->storeRow(VendorStore::currentFor($owner)),
            self::LISTING => $this->marketRow($this->marketSeller($owner)),
            default => null,
        };

        // ตอนสแกนรู้ปลายทางปัจจุบันอยู่แล้ว พาไปหน้าจริงเลย ไม่ต้องวนผ่าน /s/{id} อีกทอด
        return [
            'url' => $row !== null && $row['live'] ? ($row['page'] ?? $row['url']) : null,
            'label' => $row['label'] ?? null,
            'fallback' => $shop !== null && $shop['live'] ? ($shop['page'] ?? $shop['url']) : null,
        ];
    }

    /**
     * รหัสสมาชิกที่ใช้ผูกสายงานให้คนที่สแกน (null = เจ้าของยังไม่อยู่ในสายงานหรือถูกระงับ)
     */
    public function memberCode(User $owner): ?string
    {
        if ($owner->isSuspended()) {
            return null;
        }

        $member = MlmMember::where('user_id', $owner->id)->first();

        return $member && $member->member_code && $member->canSponsorNewMembers() ? (string) $member->member_code : null;
    }

    /** สินค้าหลักของร้าน e-commerce (แถวตัวเลือกสี/ขนาดไม่มีหน้าของตัวเอง) */
    private function onlineProducts(User $user)
    {
        return Product::query()->where('seller_id', $user->id)->whereNull('parent_product_id');
    }

    private function marketSeller(User $user): ?FreshMarketSeller
    {
        return FreshMarketSeller::where('user_id', $user->id)->latest('id')->first();
    }

    private function ownListing(User $user, ?int $id): ?array
    {
        $seller = $this->marketSeller($user);
        $listing = $seller ? FreshMarketListing::with('seller')->where('seller_id', $seller->id)->find($id) : null;

        return $listing ? $this->listingRow($listing) : null;
    }

    private function productRow(Product $product): array
    {
        // เงื่อนไขเดียวกับ Product::scopePublicVisible() คิดจากแถวที่โหลดมาแล้ว จะได้ไม่ยิงฐานข้อมูลทีละสินค้า
        $live = $product->is_active && ! $product->is_hidden && ! $product->is_blocked
            && $product->published_at !== null && $product->published_at->lte(now());

        return [
            'type' => self::PRODUCT,
            'id' => (int) $product->id,
            'format' => 'product',
            'label' => (string) $product->name,
            'hint' => $live ? 'เปิดขายอยู่' : 'ยังไม่เปิดขาย ลูกค้าจะเปิดหน้าสินค้าไม่ได้',
            'price' => (float) $product->price,
            'unit' => null,
            'code' => $product->barcode ?: $product->sku,
            'image' => $product->primary_image,
            'url' => route('shop.show', $product->slug ?: $product->id),
            'live' => $live,
        ];
    }

    private function listingRow(FreshMarketListing $listing): array
    {
        $live = $listing->sellerIsVisible() && in_array($listing->status, ['active', 'sold_out'], true);

        return [
            'type' => self::LISTING,
            'id' => (int) $listing->id,
            'format' => 'product',
            'label' => (string) $listing->title,
            'hint' => $live ? 'เปิดขายอยู่' : 'ยังไม่เปิดขาย ลูกค้าจะเปิดหน้าสินค้าไม่ได้',
            // ราคาเดียวกับหน้าที่ลูกค้าเปิดหลังสแกน (store_price คือราคาก่อนรวมค่า GP)
            'price' => (float) $listing->price,
            'unit' => $listing->unit,
            'code' => null,
            'image' => $listing->primary_image,
            'url' => route('taladsod.listing', $listing->slug),
            'live' => $live,
        ];
    }

    private function storeRow(?VendorStore $store): ?array
    {
        if ($store === null || ! $store->store_slug) {
            return null;
        }
        $live = ! $store->isBlockedFromSelling() && ! $store->isPendingApproval();

        return [
            'type' => self::STORE,
            'id' => (int) $store->id,
            'format' => 'shop',
            'label' => (string) $store->store_name,
            'hint' => $live ? 'หน้าร้าน e-commerce' : 'ร้าน e-commerce ยังไม่เปิดให้ลูกค้าเข้า',
            'image' => $store->logo_url,
            // url = สิ่งที่ฝังลง QR ต้องใช้ได้ตลอดอายุป้าย: เลขร้านไม่เปลี่ยน ส่วน slug ใน page เปลี่ยนเมื่อแก้ชื่อร้าน
            'url' => route('qr.shop', $store->id),
            'page' => route('store.show', $store->store_slug),
            'live' => $live,
        ];
    }

    private function marketRow(?FreshMarketSeller $seller): ?array
    {
        if ($seller === null) {
            return null;
        }
        $live = $seller->isVisibleToBuyers();

        return [
            'type' => self::MARKET,
            'id' => (int) $seller->id,
            'format' => 'shop',
            'label' => (string) ($seller->shop_name ?: 'ร้านตลาดไทยพร้อม'),
            'hint' => $live ? 'หน้าร้านตลาดไทยพร้อม' : 'ร้านตลาดไทยพร้อมยังไม่เปิดให้ลูกค้าเข้า',
            'image' => $seller->shop_image ?: null,
            'url' => route('taladsod.seller', $seller->id),
            'live' => $live,
        ];
    }

    private function referralRow(User $user): ?array
    {
        $code = $this->memberCode($user);
        $url = $this->referral->linkFor($code);

        return $code === null || $url === null ? null : [
            'type' => self::REFERRAL,
            'id' => (int) $user->id,
            'format' => 'referral',
            'label' => 'ลิงก์ชวนเพื่อนของฉัน',
            'hint' => 'คนที่สมัครผ่านลิงก์นี้อยู่ในสายงานของคุณ',
            'image' => null,
            'url' => $url,
            'live' => true,
        ];
    }
}
