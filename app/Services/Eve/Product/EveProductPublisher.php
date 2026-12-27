<?php

namespace App\Services\Eve\Product;

use App\Exceptions\EveProductException;
use App\Models\EveProductDraft;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\MlmProductPv;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\FreshMarketOptionService;
use App\Services\FreshMarketService;
use App\Services\ProductSafety\ProductContentGuard;
use App\Services\Seller\ProductVariantService;
use App\Services\Seller\SellerProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * บันทึกร่างของน้อง Eve เป็นสินค้าจริง ผ่านบริการเดียวกับหน้าเพิ่มสินค้าของแต่ละตลาด
 * (ราคาออนไลน์ + GP, ตัวเลือก, PV, slug, ด่านตรวจสินค้าผิดกฎหมาย ใช้ของเดิมทั้งหมด)
 */
class EveProductPublisher
{
    /** จำนวนที่ใส่ให้สินค้าออนไลน์แบบไม่นับสต็อก (ระบบต้องการค่ามากกว่า 0 เพื่อขึ้นว่ามีของ) */
    private const UNTRACKED_STOCK = 1;

    public function __construct(
        private readonly SellerProductService $products,
        private readonly ProductVariantService $variants,
        private readonly FreshMarketService $fresh,
        private readonly FreshMarketOptionService $freshOptions,
        private readonly ProductOptionPlanner $planner,
        private readonly ProductPricing $pricing,
        private readonly ProductPhotoStudio $studio,
    ) {}

    /**
     * ด่านตรวจสินค้าเดิมของระบบ (รูปตรงกับสินค้า / ของผิดกฎหมาย) — ต้องเรียกก่อนเปิด transaction
     *
     * แสง/ความชัดไม่ตัดสินที่นี่ (Eve แต่งรูปให้เอง) ยกเว้นตอนร้านเลือกรูปต้นฉบับเป็นรูปหลัก
     *
     * @param  string  $photoPath  รูปบนดิสก์ส่วนตัวที่จะตรวจ
     *
     * @throws EveProductException
     */
    public function assertAllowed(EveProductDraft $draft, string $photoPath, bool $judgeQuality = false): void
    {
        $photo = $this->studio->asUpload($photoPath);

        if ($draft->isFresh()) {
            $denied = app(ProductContentGuard::class)->inspect((int) $draft->user_id, 'eve', [
                'name' => $draft->field('name'),
                'description' => $this->description($draft),
                'options' => ProductContentGuard::optionText($this->planner->freshGroups($this->addons($draft))),
                'category' => \App\Models\FreshMarketCategory::whereKey($draft->field('category_id'))->value('name'),
            ], $photo, $judgeQuality);
        } else {
            $denied = $this->products->contentDenied((int) $draft->user_id, 'eve', [
                'name' => $draft->field('name'),
                'description' => $this->description($draft),
                'category_id' => $draft->field('category_id'),
            ], $photo, null, $this->shopVariants($draft, 1)['payload'] ?? null);
        }

        if ($denied !== null && ! $judgeQuality && $denied['code'] === ProductContentGuard::CODE_IMAGE_LOW_QUALITY) {
            return;
        }

        if ($denied !== null) {
            // ใน Eve ไม่มีปุ่มยืนยันใช้รูปที่ไม่ผ่าน → บอกปัญหาของรูปอย่างเดียว
            $message = $denied['can_confirm'] ? $denied['photo_issue'].' กรุณาใช้รูปอื่นค่ะ' : $denied['message'];

            throw new EveProductException($denied['code'], $message, $denied['status']);
        }
    }

    /**
     * สร้างสินค้า — เรียกภายใน transaction ที่ล็อกร่างไว้แล้ว (ล้มเหลว = ย้อนทั้งหมด)
     *
     * @return array{product_id: ?int, listing_id: ?int}
     */
    public function publish(EveProductDraft $draft, User $user): array
    {
        return $draft->isFresh()
            ? ['product_id' => null, 'listing_id' => $this->publishFresh($draft)->id]
            : ['product_id' => $this->publishShop($draft, $user)->id, 'listing_id' => null];
    }

    private function publishShop(EveProductDraft $draft, User $user): Product
    {
        $price = $this->storePrice($draft);
        $tracked = ! $draft->field('made_to_order');
        $quantity = $tracked ? (int) $draft->field('quantity') : self::UNTRACKED_STOCK;

        $product = $this->products->create($user, [
            'name' => $draft->field('name'),
            'category_id' => $draft->field('category_id'),
            'description' => $this->description($draft),
            'store_price' => $price,
            'cost_price' => $draft->field('cost'),
            'stock_quantity' => $quantity,
            'track_inventory' => $tracked,
        ], $this->studio->asUpload($draft->studio_path), [$this->studio->asUpload($draft->photo_path)]);

        try {
            return DB::transaction(function () use ($draft, $product, $price, $tracked, $quantity) {
                // PV ต้องบันทึกก่อนสร้างตัวเลือก (ตัวเลือกคัดลอก PV จากสินค้าหลัก) — แผนเดียวกับที่ checkout อ่าน
                $pv = $this->pricing->usesPv($draft) ? (float) ($draft->field('pv') ?? 0) : 0.0;
                if ($pv > 0) {
                    MlmProductPv::create([
                        'product_id' => $product->id,
                        'mlm_plan_id' => $this->pricing->pvPlanId(),
                        'pv_value' => $pv,
                        'use_global_rate' => true,
                        'show_pv_on_product_page' => true,
                        'show_commission_preview' => true,
                    ]);
                }

                $plan = $this->planner->shopVariants($this->addons($draft), $price, $quantity);
                if ($plan !== null) {
                    $payload = $plan['payload'];
                    if (! $tracked) {
                        $payload['rows'] = array_map(fn ($row) => ['stock' => self::UNTRACKED_STOCK] + $row, $payload['rows']);
                    }
                    $this->variants->sync($product, $this->variants->parsePayload(json_encode($payload, JSON_UNESCAPED_UNICODE), $price));
                }

                return $product;
            });
        } catch (Throwable $e) {
            // create() เก็บรูปลงดิสก์ไปแล้ว — แถวสินค้าย้อนกลับเอง แต่ไฟล์ต้องลบเอง
            $this->deletePublic([$product->getRawOriginal('main_image_url'), ...ProductImage::where('product_id', $product->id)->pluck('image_url')->all()]);

            throw $e;
        }
    }

    private function publishFresh(EveProductDraft $draft): FreshMarketListing
    {
        $seller = FreshMarketSeller::whereKey($draft->shop_id)->where('user_id', $draft->user_id)->firstOrFail();
        $stored = [];
        try {
            foreach ([$draft->studio_path, $draft->photo_path] as $path) {
                $target = FreshMarketOptionService::LISTING_IMAGE_DIR.'/'.Str::random(40).'.webp';
                Storage::disk('public')->put($target, Storage::disk(ProductPhotoStudio::DISK)->get($path));
                $stored[] = $target;
            }
            $urls = array_map(fn ($p) => '/storage/'.$p, $stored);
            $tracked = ! $draft->field('made_to_order');

            $listing = $this->fresh->createListing($seller, [
                'title' => $draft->field('name'),
                'description' => $this->description($draft),
                'category_id' => $draft->field('category_id'),
                'price' => $this->storePrice($draft),
                'unit' => $draft->field('unit') ?: 'ชิ้น',
                'track_stock' => $tracked,
                'quantity_available' => $tracked ? (int) $draft->field('quantity') : null,
                'images' => $urls,
                'main_image_url' => $urls[0],
                'created_via' => 'web',
            ]);

            $groups = $this->planner->freshGroups($this->addons($draft));
            if ($groups !== []) {
                $this->freshOptions->syncGroups($listing, $groups);
            }

            return $listing;
        } catch (Throwable $e) {
            $this->deletePublic($stored);

            throw $e;
        }
    }

    /**
     * ร้านเลือกรูปหลักเองหลังทำเสร็จ: รูปที่ AI ทำ (studio) หรือรูปต้นฉบับ (original) — รูปที่ไม่ได้เลือกยังอยู่ในสินค้า
     */
    public function useMainPhoto(EveProductDraft $draft, string $kind): void
    {
        $data = $draft->data ?? [];
        if (($data['main_photo'] ?? 'studio') === $kind) {
            return;
        }
        if ($kind === 'original') {
            $this->assertAllowed($draft, (string) $draft->photo_path, true);
        }

        if ($draft->isFresh()) {
            $listing = FreshMarketListing::whereKey($draft->listing_id)->first();
            $images = array_values((array) ($listing?->images ?? []));
            // ร้านแก้รูปเองในหน้าแก้ไขไปแล้ว = ไม่รู้ว่ารูปไหนเป็นรูปไหน ไม่สลับให้
            if ($listing === null || count($images) !== 2) {
                throw $this->photoChanged();
            }
            $listing->update(['images' => array_reverse($images), 'main_image_url' => $images[1]]);
        } else {
            $product = Product::whereKey($draft->product_id)->where('seller_id', $draft->user_id)->first();
            $gallery = $product ? ProductImage::where('product_id', $product->id)->pluck('id')->all() : [];
            if ($product === null || count($gallery) !== 1 || ! $this->products->setMainImage($product, (int) $gallery[0])['ok']) {
                throw $this->photoChanged();
            }
            $this->variants->propagate($product);
        }

        $data['main_photo'] = $kind;
        $draft->forceFill(['data' => $data])->save();
    }

    /**
     * @return array{payload: array<string, mixed>, count: int, each: int, partial: bool}|null
     */
    public function shopVariants(EveProductDraft $draft, float $price): ?array
    {
        return $this->planner->shopVariants($this->addons($draft), $price, (int) ($draft->field('quantity') ?? 0));
    }

    public function editUrl(EveProductDraft $draft): ?string
    {
        return match (true) {
            $draft->product_id !== null => route('seller.products.edit', $draft->product_id),
            $draft->listing_id !== null => route('taladsod.listing.edit', $draft->listing_id),
            default => null,
        };
    }

    private function storePrice(EveProductDraft $draft): float
    {
        return (float) ($this->pricing->quote($draft)['store_price'] ?? throw new EveProductException('PRICE_MISSING', 'ยังคิดราคาขายไม่ได้ค่ะ กรุณาใส่ราคาขายเอง'));
    }

    /** ร้าน e-commerce ไม่มีช่องหน่วยขาย → บอกไว้ในรายละเอียด */
    private function description(EveProductDraft $draft): ?string
    {
        $text = trim((string) $draft->field('description'));
        $unit = (string) $draft->field('unit');
        if (! $draft->isFresh() && $unit !== '') {
            $text = trim($text."\n".'หน่วยขาย: '.$unit);
        }

        return $text !== '' ? $text : null;
    }

    private function addons(EveProductDraft $draft): array
    {
        return array_values((array) ($draft->field('addons') ?? []));
    }

    /** @param array<int, ?string> $paths */
    private function deletePublic(array $paths): void
    {
        try {
            Storage::disk('public')->delete(array_values(array_filter($paths)));
        } catch (Throwable $e) {
            Log::warning('Eve product: orphan image cleanup failed', ['error' => $e->getMessage()]);
        }
    }

    private function photoChanged(): EveProductException
    {
        return new EveProductException('PHOTO_CHANGED', 'รูปของสินค้านี้ถูกแก้ไปแล้วค่ะ เลือกรูปหลักได้ในหน้าแก้ไขสินค้า', 409);
    }
}
