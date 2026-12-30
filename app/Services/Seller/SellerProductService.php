<?php

namespace App\Services\Seller;

use App\Exceptions\ShopException;
use App\Http\Controllers\Seller\ProductController;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\ImageUploadService;
use App\Services\Pricing\OnlinePriceSync;
use App\Services\Pricing\PricingEngine;
use App\Services\ProductSafety\ProductContentGuard;
use App\Services\ProductSafety\ProductPhotoReviewService;
use App\Services\Shop\ShopPresenter;
use App\Support\Shop\ShopVatNote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * จัดการสินค้าของผู้ขายจากแอป (/api/v1/seller/products/*)
 *
 * กติกาเดียวกับหลังร้านเว็บ (Seller\ProductController):
 *   - ผู้ขายเห็น/แก้ได้เฉพาะสินค้า seller_id = ตัวเอง
 *   - GP มาจาก PricingEngine เท่านั้น (ไม่รับ commission_rate จากผู้ขาย) — commission_rate เป็นค่าแสดงผล
 *   - ราคาที่ผู้ขายกรอก = ราคาร้าน (store_price) · price = ราคาออนไลน์ (ราคาร้าน + GP) ซิงก์ด้วย OnlinePriceSync
 *     แอปรุ่นเก่าส่งแค่ price → ถือเป็นราคาร้าน (resolveStorePrice) — เจ้าของสั่ง 2026-12-19
 *   - ค่าส่งต่อชิ้นไม่เกิน ProductController::MAX_SHIPPING_FEE · รูป JPG/PNG/WebP/GIF ไม่เกิน 5MB
 *   - ลบ = soft delete
 *
 * ต่างจากเว็บโดยตั้งใจ (ปลอดภัยกว่า):
 *   - สินค้าที่ทีมงานระงับ (is_blocked) → อ่านอย่างเดียว · สินค้ามีตัวเลือกย่อย (variants) → แก้บนเว็บ
 *   - ไม่รับ PV / เงินคืนลูกค้า จากแอป (ฟีเจอร์เฉพาะเว็บ) → คงค่าเดิม
 *   - ลบสินค้า/รูป ไม่ลบไฟล์รูปที่ออเดอร์เก่ายังอ้างอิงอยู่ (ประวัติคำสั่งซื้อยังเห็นรูป)
 */
class SellerProductService
{
    /** ราคาสูงสุดที่รับ (กันค่าเกินคอลัมน์ decimal(10,2) จน SQL error) — เท่ากับหน้าวางแผนราคา */
    public const MAX_PRICE = 10000000;

    /**
     * เพดาน PV ที่ร้านตั้งเองได้ = % ของราคาสินค้า (เจ้าของตัดสิน 2026-12-19 ข้อ 7: 10%)
     * ยศคิดจาก PV แล้ว — ไม่มีเพดานร้านตั้ง PV สูงเพื่อดันยศได้ · แอดมินตั้ง PV ผ่านหลังบ้านได้ตามเดิม (ไม่ติดเพดานนี้)
     */
    public const MAX_SELLER_PV_PERCENT = 10.0;

    /**
     * PV สูงสุดที่ร้านตั้งได้สำหรับราคานี้ (ต่อชิ้น ปัดลง 2 ตำแหน่ง)
     */
    public static function maxSellerPv(float $price): float
    {
        return floor(max(0.0, $price) * self::MAX_SELLER_PV_PERCENT) / 100;
    }

    /**
     * กฎตรวจ pv_value ของร้าน: ไม่ติดลบ และไม่เกิน MAX_SELLER_PV_PERCENT ของราคาที่ส่งมาในฟอร์มเดียวกัน
     *
     * @return array<int, mixed>
     */
    public static function sellerPvRules(mixed $price): array
    {
        return [
            'nullable',
            'numeric',
            'min:0',
            function (string $attribute, mixed $value, \Closure $fail) use ($price): void {
                if (! is_numeric($value) || ! is_numeric($price)) {
                    return; // ตัวเลขผิดรูปให้กฎ numeric/price แจ้งเอง
                }
                $max = self::maxSellerPv((float) $price);
                if ((float) $value > $max + 1e-9) {
                    $fail('PV ตั้งได้ไม่เกิน '.rtrim(rtrim(number_format(self::MAX_SELLER_PV_PERCENT, 2), '0'), '.').'% ของราคาสินค้า (ราคานี้ตั้งได้สูงสุด '.number_format($max, 2).' PV)');
                }
            },
        ];
    }

    /** รูปเพิ่มเติมสูงสุดต่อสินค้า (ไม่นับรูปหลัก) — เท่ากับฟอร์มเว็บ */
    public const MAX_GALLERY_IMAGES = 10;

    /** ขนาดรูปสูงสุด (KB) */
    public const MAX_IMAGE_KB = 5120;

    /**
     * รายละเอียดสินค้ายาวสุด (ไบต์) — products.description เป็น TEXT (65,535 ไบต์)
     * ภาษาไทย 3 ไบต์/ตัวใน utf8mb4 → นับเป็นไบต์ ไม่ใช่ตัวอักษร (ไม่งั้น DB strict ตอบ "Data too long" เป็น 500)
     */
    public const MAX_DESCRIPTION_BYTES = 65000;

    /** ชนิดไฟล์รูปที่รับ (ตรงกับ accept ของฟอร์มเว็บ) */
    public const IMAGE_MIMES = 'jpeg,jpg,png,webp,gif';

    /** ตัวกรองรายการสินค้า */
    public const FILTERS = ['all', 'active', 'hidden', 'out_of_stock', 'low_stock', 'blocked'];

    public const SHIPPING_METHODS = [
        'store_default' => 'ใช้ค่าเริ่มต้นของร้าน',
        'free' => 'ส่งฟรี',
        'flat_rate' => 'ตั้งค่าส่งเอง: ชิ้นแรก + ชิ้นถัดไป',
        'weight_based' => 'คิดตามน้ำหนัก',
    ];

    public function __construct(
        private readonly ImageUploadService $images,
        private readonly PricingEngine $pricing,
    ) {}

    // =====================================================
    // Validation
    // =====================================================

    /**
     * กฎตรวจข้อมูลสินค้า (ชุดเดียวกับเว็บ + เพดานกันค่าล้นคอลัมน์)
     *
     * @return array<string, mixed>
     */
    public function rules(?Product $product = null): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'category_id' => 'required|integer|exists:product_categories,id',
            // ราคาที่ร้านกรอก = ราคาร้าน (store_price) · แอปรุ่นเก่าส่งแค่ price → ถือเป็นราคาร้าน (ดู resolveStorePrice)
            'store_price' => 'nullable|required_without:price|numeric|min:0|max:'.self::MAX_PRICE,
            'price' => 'nullable|required_without:store_price|numeric|min:0|max:'.self::MAX_PRICE,
            'compare_at_price' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
            'cost_price' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
            'stock_quantity' => 'required|integer|min:0|max:1000000',
            'description' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && strlen($value) > self::MAX_DESCRIPTION_BYTES) {
                        $fail('รายละเอียดสินค้ายาวเกินไป (ภาษาไทยได้ประมาณ 21,000 ตัวอักษร) กรุณาตัดให้สั้นลง');
                    }
                },
            ],
            'short_description' => 'nullable|string|max:500',
            'brand' => 'nullable|string|max:100',
            'weight' => 'nullable|numeric|min:0|max:999999',
            'dimensions' => 'nullable|string|max:100',
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product?->id)],
            'track_inventory' => 'nullable|boolean',
            'shipping_method' => 'nullable|in:'.implode(',', array_keys(self::SHIPPING_METHODS)),
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:'.ProductController::MAX_SHIPPING_FEE, \App\Services\ShippingService::minimumFeeRule('ค่าส่งชิ้นแรก')],
            // ค่าส่งชิ้นถัดไปชิ้นละ (ค่าส่งเหมา) — null/0 = คิดครั้งเดียวต่อรายการ
            'shipping_fee_additional' => 'nullable|numeric|min:0|max:'.ProductController::MAX_SHIPPING_FEE,
            'shipping_weight_kg' => 'nullable|numeric|min:0|max:99999',
            'free_shipping_min_amount' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
            // 🎨 ตัวเลือกสินค้า (สี/ขนาด) เป็น JSON — ตรวจละเอียดใน ProductVariantService::parsePayload
            //    ไม่ส่งคีย์ = ไม่แตะตัวเลือกเดิม (แอปรุ่นเก่า)
            'variants_json' => 'nullable|string|max:200000',
        ];

        if ($product === null) {
            $rules += [
                'main_image' => 'nullable|image|mimes:'.self::IMAGE_MIMES.'|max:'.self::MAX_IMAGE_KB,
                'images' => 'nullable|array|max:'.self::MAX_GALLERY_IMAGES,
                'images.*' => 'image|mimes:'.self::IMAGE_MIMES.'|max:'.self::MAX_IMAGE_KB,
            ];
        } else {
            // สต็อกที่ผู้ขายเห็นตอนเปิดหน้าแก้ไข (ไม่บังคับ) — ชื่อเดียวกับ endpoint ปรับสต็อก · ดู update()
            $rules['expected_stock_quantity'] = 'nullable|integer';
            // 🛡️ (2026-12-23) ยืนยันลบตัวเลือกทั้งหมด — แอปส่ง true หลังผู้ขายกดยืนยันเท่านั้น
            //    ไม่ส่งมา = ห้ามลบตัวเลือกเดิม (แอปรุ่นที่ติดตั้งไปแล้วส่ง enabled=false ทั้งที่ร้านไม่ได้ปิด)
            $rules['remove_variants'] = 'nullable|boolean';
        }

        return $rules;
    }

    /**
     * กฎตรวจการอัปโหลดรูปเพิ่ม
     *
     * @return array<string, string>
     */
    public function imageRules(): array
    {
        return [
            'images' => 'required|array|min:1|max:'.self::MAX_GALLERY_IMAGES,
            'images.*' => 'image|mimes:'.self::IMAGE_MIMES.'|max:'.self::MAX_IMAGE_KB,
        ];
    }

    /**
     * ข้อความ validation ภาษาไทย
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxShip = number_format(ProductController::MAX_SHIPPING_FEE);

        return [
            'name.required' => 'กรุณากรอกชื่อสินค้า',
            'name.max' => 'ชื่อสินค้าต้องไม่เกิน 255 ตัวอักษร',
            'category_id.required' => 'กรุณาเลือกหมวดหมู่สินค้า',
            'category_id.integer' => 'หมวดหมู่สินค้าไม่ถูกต้อง',
            'category_id.exists' => 'ไม่พบหมวดหมู่ที่เลือก',
            'price.required' => 'กรุณากรอกราคาขาย',
            'price.required_without' => 'กรุณากรอกราคาร้าน',
            'price.numeric' => 'ราคาขายต้องเป็นตัวเลข',
            'price.min' => 'ราคาขายต้องไม่ติดลบ',
            'price.max' => 'ราคาขายสูงเกินไป',
            'store_price.required_without' => 'กรุณากรอกราคาร้าน',
            'store_price.numeric' => 'ราคาร้านต้องเป็นตัวเลข',
            'store_price.min' => 'ราคาร้านต้องไม่ติดลบ',
            'store_price.max' => 'ราคาร้านสูงเกินไป',
            'compare_at_price.numeric' => 'ราคาก่อนลดต้องเป็นตัวเลข',
            'compare_at_price.min' => 'ราคาก่อนลดต้องไม่ติดลบ',
            'compare_at_price.max' => 'ราคาก่อนลดสูงเกินไป',
            'cost_price.numeric' => 'ต้นทุนต้องเป็นตัวเลข',
            'cost_price.min' => 'ต้นทุนต้องไม่ติดลบ',
            'cost_price.max' => 'ต้นทุนสูงเกินไป',
            'stock_quantity.required' => 'กรุณากรอกจำนวนในสต็อก',
            'stock_quantity.integer' => 'จำนวนในสต็อกต้องเป็นจำนวนเต็ม',
            'stock_quantity.min' => 'จำนวนในสต็อกต้องไม่ติดลบ',
            'stock_quantity.max' => 'จำนวนในสต็อกมากเกินไป',
            'expected_stock_quantity.integer' => 'สต็อกเดิมต้องเป็นจำนวนเต็ม',
            'short_description.max' => 'คำอธิบายสั้นต้องไม่เกิน 500 ตัวอักษร',
            'brand.max' => 'ชื่อแบรนด์ต้องไม่เกิน 100 ตัวอักษร',
            'weight.numeric' => 'น้ำหนักต้องเป็นตัวเลข',
            'weight.min' => 'น้ำหนักต้องไม่ติดลบ',
            'weight.max' => 'น้ำหนักมากเกินไป',
            'dimensions.max' => 'ขนาดสินค้าต้องไม่เกิน 100 ตัวอักษร',
            'sku.unique' => 'รหัสสินค้า (SKU) นี้ถูกใช้แล้ว',
            'sku.max' => 'รหัสสินค้า (SKU) ต้องไม่เกิน 100 ตัวอักษร',
            'track_inventory.boolean' => 'ค่าการติดตามสต็อกไม่ถูกต้อง',
            'shipping_method.in' => 'วิธีคิดค่าจัดส่งไม่ถูกต้อง',
            'shipping_fee.numeric' => 'ค่าส่งต้องเป็นตัวเลข',
            'shipping_fee.min' => 'ค่าส่งต้องไม่ติดลบ',
            'shipping_fee.max' => "ค่าส่งต่อชิ้นต้องไม่เกิน ฿{$maxShip}",
            'shipping_fee_additional.numeric' => 'ค่าส่งชิ้นถัดไปต้องเป็นตัวเลข',
            'shipping_fee_additional.min' => 'ค่าส่งชิ้นถัดไปต้องไม่ติดลบ',
            'shipping_fee_additional.max' => "ค่าส่งชิ้นถัดไปต้องไม่เกิน ฿{$maxShip}",
            'shipping_weight_kg.numeric' => 'น้ำหนักจัดส่งต้องเป็นตัวเลข',
            'shipping_weight_kg.min' => 'น้ำหนักจัดส่งต้องไม่ติดลบ',
            'shipping_weight_kg.max' => 'น้ำหนักจัดส่งมากเกินไป',
            'free_shipping_min_amount.numeric' => 'ยอดส่งฟรีต้องเป็นตัวเลข',
            'free_shipping_min_amount.min' => 'ยอดส่งฟรีต้องไม่ติดลบ',
            'main_image.image' => 'รูปหลักต้องเป็นไฟล์รูปภาพ',
            'main_image.mimes' => 'รูปหลักต้องเป็น JPG, PNG, WebP หรือ GIF',
            'main_image.max' => 'รูปหลักต้องไม่เกิน 5MB',
            'images.required' => 'กรุณาเลือกรูปสินค้า',
            'images.array' => 'รูปสินค้าไม่ถูกต้อง',
            'images.max' => 'รูปเพิ่มเติมได้สูงสุด '.self::MAX_GALLERY_IMAGES.' รูป',
            'images.*.image' => 'ไฟล์ต้องเป็นรูปภาพ',
            'images.*.mimes' => 'รูปต้องเป็น JPG, PNG, WebP หรือ GIF',
            'images.*.max' => 'รูปต้องไม่เกิน 5MB ต่อรูป',
            'is_active.required' => 'กรุณาระบุสถานะการขาย',
            'is_active.boolean' => 'สถานะการขายไม่ถูกต้อง',
            'image_id.required' => 'กรุณาเลือกรูป',
            'image_id.integer' => 'รูปไม่ถูกต้อง',
            'order.required' => 'กรุณาส่งลำดับรูป',
            'order.array' => 'ลำดับรูปไม่ถูกต้อง',
            'order.*.integer' => 'ลำดับรูปไม่ถูกต้อง',
        ];
    }

    // =====================================================
    // อ่านข้อมูล
    // =====================================================

    /**
     * สินค้าของผู้ขายคนนี้ (สินค้าคนอื่น / ไม่มี = null → ตอบ 404 เหมือนไม่มีอยู่ กัน IDOR)
     */
    public function findOwned(User $seller, int $productId): ?Product
    {
        return Product::with(['images', 'category:id,name'])
            ->where('seller_id', $seller->id)
            ->whereKey($productId)
            ->first();
    }

    /**
     * query รายการสินค้าตามตัวกรอง/คำค้น
     */
    public function listQuery(User $seller, string $filter, ?string $search): Builder
    {
        // แถวตัวเลือก (สี/ขนาด) อยู่ใต้สินค้าหลัก ไม่แสดงเป็นสินค้าแยก
        $query = Product::query()
            ->with(['category:id,name', 'images'])
            ->where('seller_id', $seller->id)
            ->whereNull('parent_product_id');

        if ($search !== null && trim($search) !== '') {
            // escape ตัว wildcard ของ LIKE — คำค้นเป็นข้อความธรรมดาเสมอ
            $term = '%'.addcslashes(trim($search), '\\%_').'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('name', 'like', $term)->orWhere('sku', 'like', $term);
            });
        }

        $this->applyFilter($query, $filter);

        return $query->latest('id');
    }

    /**
     * จำนวนสินค้าแต่ละตัวกรอง (ตัวเลขบนแท็บ)
     *
     * @return array<string, int>
     */
    public function counts(User $seller): array
    {
        $counts = [];
        foreach (self::FILTERS as $filter) {
            $query = Product::query()->where('seller_id', $seller->id)->whereNull('parent_product_id');
            $this->applyFilter($query, $filter);
            $counts[$filter] = (int) $query->count();
        }

        return $counts;
    }

    private function applyFilter(Builder $query, string $filter): void
    {
        match ($filter) {
            'active' => $query->where('is_active', true)->where('is_blocked', false),
            'hidden' => $query->where('is_active', false),
            'out_of_stock' => $query->outOfStock(),
            'low_stock' => $query->lowStock(),
            'blocked' => $query->where('is_blocked', true),
            default => null,
        };
    }

    /**
     * ข้อมูลประกอบฟอร์มสินค้า: หมวดหมู่ + GP/VAT (อ่านอย่างเดียว) + เพดานต่างๆ
     *
     * @return array<string, mixed>
     */
    public function formMeta(User $seller, ?Product $product = null): array
    {
        $store = VendorStore::currentFor($seller);
        $subject = $product ?? (new Product)->forceFill([
            'seller_id' => $seller->id,
            'store_id' => $store?->id,
        ]);

        try {
            $gpInfo = $this->pricing->gpRateInfoForProduct($subject);
        } catch (\Throwable $e) {
            Log::warning('Seller product meta: GP info unavailable', ['error' => $e->getMessage()]);
            $gpInfo = ['rate' => null, 'source' => 'unknown', 'label_th' => 'อัตรา GP ตามที่แพลตฟอร์มกำหนด', 'clamped' => false];
        }

        $categories = ProductCategory::forSellers()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->map(fn (ProductCategory $c) => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'parent_id' => $c->parent_id !== null ? (int) $c->parent_id : null,
            ])
            ->values();

        return [
            'categories' => $categories,
            'gp' => [
                'rate' => $gpInfo['rate'] !== null ? round((float) $gpInfo['rate'], 2) : null,
                'label' => (string) ($gpInfo['label_th'] ?? ''),
                'source' => (string) ($gpInfo['source'] ?? 'unknown'),
                // แอปรุ่นเก่าอ่านคีย์นี้: true = ตอนนี้ฟรีค่า GP (เดือนแรกของร้านนี้ หรือแคมเปญทั้งระบบ)
                'promo_active' => PricingEngine::isFreeGpSource($gpInfo['source'] ?? null),
            ] + $this->storeGpPayload($store),
            'vat_registered' => $this->safe(fn () => $this->pricing->storeVatRegistered($store), false),
            // true = ราคาที่ลูกค้าเห็นของร้านนี้รวม VAT แล้ว ไม่หักจากเงินร้าน (ร้านไม่จด VAT = false → แอปรุ่นเก่าขึ้น "ร้านไม่ได้จด VAT")
            'buyer_vat_enabled' => $this->safe(fn () => $this->pricing->shopVatRate($store) > 0, false),
            // ข้อความอธิบายผลของ VAT / หัก ณ ที่จ่าย กับร้านนี้ (แอปแสดงตามนี้)
            'vat_note' => $this->safe(fn () => implode(' — ', ShopVatNote::for($this->pricing->shopVatRegistered($store))), ''),
            'shipping_methods' => collect(self::SHIPPING_METHODS)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'limits' => [
                'max_price' => self::MAX_PRICE,
                'max_shipping_fee' => ProductController::MAX_SHIPPING_FEE,
                'max_gallery_images' => self::MAX_GALLERY_IMAGES,
                'max_image_mb' => (int) (self::MAX_IMAGE_KB / 1024),
                'image_types' => ['jpg', 'png', 'webp', 'gif'],
            ],
        ];
    }

    /**
     * สถานะค่า GP ของร้าน (gp_free, gp_free_until, gp_rate_after, gp_note ...) สำหรับแอป — อ่านไม่ได้ = ไม่ส่งช่องเหล่านี้
     *
     * gp_rate ไม่ส่งซ้ำ: อัตราของสินค้าอาจต่างจากของร้าน (แอดมินตั้งรายสินค้า) ให้ใช้ rate / gp_rate ของสินค้า
     *
     * @return array<string, mixed>
     */
    private function storeGpPayload(?VendorStore $store): array
    {
        return $this->safe(function () use ($store) {
            $payload = PricingEngine::gpStatePayload($this->pricing->gpStateForStore($store));
            unset($payload['gp_rate']);

            return $payload;
        }, []);
    }

    /**
     * คำนวณเงินที่ร้านได้รับจากราคาร้าน (PricingEngine ชุดเดียวกับตอนแบ่งเงินจริง)
     *
     * $price = ราคาร้าน (ราคารับที่ร้าน/ขายหน้าร้าน) — แอปรุ่นเก่าส่ง price มาก็ถือเป็นราคาร้าน
     * คีย์เดิม (unit_price, gp_amount, seller_net, ...) = ช่องทางออนไลน์ (ราคาร้าน + GP) ให้แอปรุ่นเก่าแสดงต่อได้
     * คีย์ใหม่: store_price, online_price, channel_preview (ทุกช่องทาง: ลูกค้าจ่าย / ร้านได้จริง)
     *
     * @return array<string, mixed>
     */
    public function quote(User $seller, float $price, ?float $cost, ?Product $product): array
    {
        $store = VendorStore::currentFor($seller);
        $subject = $product ?? (new Product)->forceFill([
            'seller_id' => $seller->id,
            'store_id' => $store?->id,
            'pv_value' => 0,
        ]);

        // ไม่กรอกต้นทุน = ไม่คำนวณกำไร (ไม่ใช้ต้นทุนเดิมของสินค้าแทน)
        $overrides = ['cost_per_unit' => $cost !== null && $cost > 0 ? $cost : null];

        $priced = $this->storePriceQuote($subject, $price, $overrides);
        $breakdown = $priced['online'];
        $gpInfo = $this->pricing->gpRateInfoForProduct($subject);
        $data = $breakdown->toArray();

        return [
            'store_price' => $priced['store_price'],
            'online_price' => $priced['online_price'],
            'channel_preview' => $priced['channels'],
            'unit_price' => (float) $data['unit_price'],
            'gp_rate' => (float) $data['gp_rate'],
            'gp_amount' => (float) $data['gp_amount'],
            'vat_amount' => (float) $data['vat_amount'],
            'payment_fee' => (float) $data['payment_fee'],
            'seller_net' => (float) $data['seller_net'],
            'profit' => $data['profit'] !== null ? (float) $data['profit'] : null,
            'margin_percent' => $data['margin_percent'] !== null ? (float) $data['margin_percent'] : null,
            'is_loss' => (bool) $data['is_loss'],
            // บรรทัดรายการหัก/ผลลัพธ์ (ข้อความภาษาไทยจาก PricingEngine) — ไม่รวมบรรทัด info
            'lines' => collect($data['lines'] ?? [])
                ->filter(fn ($line) => is_array($line) && ($line['kind'] ?? '') !== 'info')
                ->map(fn (array $line) => [
                    'key' => (string) ($line['key'] ?? ''),
                    'label' => (string) ($line['label_th'] ?? ''),
                    'amount' => (float) ($line['amount'] ?? 0),
                    'kind' => (string) ($line['kind'] ?? ''),
                ])
                ->values(),
            'warnings' => collect($data['warnings'] ?? [])
                ->map(fn ($w) => is_array($w) ? (string) ($w['message'] ?? '') : (string) $w)
                ->filter()
                ->values(),
            'gp_label' => (string) ($gpInfo['label_th'] ?? ''),
            'gp_promo_active' => PricingEngine::isFreeGpSource($gpInfo['source'] ?? null),
        ] + $this->storeGpPayload($store);
    }

    // =====================================================
    // ราคาร้าน ↔ ราคาออนไลน์ (เจ้าของสั่ง 2026-12-19)
    // =====================================================

    /**
     * คำนวณจากราคาร้าน: ราคาออนไลน์ + การแบ่งเงินช่องทางออนไลน์ + ตัวอย่างทุกช่องทาง (ใช้ร่วมกันเว็บ/แอป/หน้าวางแผนราคา)
     *
     * @param  Product  $subject  สินค้าจริงหรือสินค้าร่างของร้าน (ใช้หาอัตรา GP / PV)
     * @param  array<string, mixed>  $overrides  ตัวเลือก breakdown เพิ่มเติม เช่น cost_per_unit, pv
     * @return array{store_price: float, online_price: float, gp_rate: float, online: \App\Services\Pricing\PriceBreakdown, channels: array<string, array<string, mixed>>}
     */
    public function storePriceQuote(Product $subject, float $storePrice, array $overrides = []): array
    {
        $opts = $this->pricing->optionsForProduct($subject, $overrides);
        $gpRate = (float) ($opts['gp_rate'] ?? 0);
        // ปัดสตางค์แบบเดียวกับ engine (onlinePrice() ปัดราคาออนไลน์ให้เอง) · ร้านจด VAT ราคาออนไลน์รวม VAT แล้ว
        $store = round(max(0.0, $storePrice), 2);
        $online = $this->pricing->onlinePrice($store, $gpRate, $this->pricing->productVatRate($subject));

        $breakdown = $this->pricing->breakdown(
            $online,
            1,
            $this->pricing->channelOptions($opts, PricingEngine::CHANNEL_ONLINE)
        );

        $previewOpts = $opts;
        unset($previewOpts['gp_rate']);

        return [
            'store_price' => $store,
            'online_price' => $online,
            'gp_rate' => $gpRate,
            'online' => $breakdown,
            'channels' => $this->pricing->channelPreview($store, $gpRate, false, $previewOpts),
        ];
    }

    /**
     * ราคาร้านที่จะบันทึก จากข้อมูลที่ผ่าน validation แล้ว
     *
     * - ส่ง store_price มา → ใช้ค่านั้น
     * - ส่งแค่ price (แอป/ฟอร์มรุ่นเก่า) → ถือเป็นราคาร้าน
     *   ยกเว้นตอนแก้ไขแล้ว price = ราคาออนไลน์ปัจจุบัน (แอปเก่าโชว์ price แล้วส่งกลับมาเหมือนเดิม = ผู้ขายไม่ได้แก้ราคา)
     *   → คงราคาร้านเดิม กันราคาบวก GP ซ้อนทุกครั้งที่กดบันทึก
     *
     * @param  array<string, mixed>  $data
     */
    public function resolveStorePrice(array $data, ?Product $product = null): float
    {
        if (isset($data['store_price']) && is_numeric($data['store_price'])) {
            return round(max(0.0, (float) $data['store_price']), 2);
        }

        $price = round(max(0.0, (float) ($data['price'] ?? 0)), 2);

        if ($product !== null
            && is_numeric($product->getAttribute('store_price'))
            && abs($price - (float) $product->getAttribute('price')) < 0.005) {
            return round((float) $product->getAttribute('store_price'), 2);
        }

        return $price;
    }

    /**
     * ตั้ง products.price = ราคาออนไลน์ (ราคาร้าน + GP ปัจจุบัน) หลังบันทึก store_price
     * อ่าน GP ไม่ได้ → คง price เดิม (= ราคาร้านที่เพิ่งบันทึก) และ log ไว้ ไม่ทำให้การบันทึกสินค้าล้ม
     */
    public function syncOnlinePrice(Product $product): void
    {
        try {
            app(OnlinePriceSync::class)->syncProduct($product);
        } catch (\Throwable $e) {
            Log::warning('Seller product: sync online price failed', [
                'product_id' => $product->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ตัวอย่างทุกช่องทางของสินค้าที่บันทึกแล้ว (ราคาร้านปัจจุบัน + ต้นทุนที่บันทึกไว้)
     *
     * @return array<string, array<string, mixed>>|null
     */
    public function channelPreviewFor(Product $product): ?array
    {
        return $this->safe(function () use ($product) {
            $cost = $product->getAttribute('cost_price');

            return $this->storePriceQuote(
                $product,
                $this->pricing->storePriceOf($product),
                ['cost_per_unit' => is_numeric($cost) && (float) $cost > 0 ? (float) $cost : null]
            )['channels'];
        }, null);
    }

    // =====================================================
    // สร้าง / แก้ไข / ลบ
    // =====================================================

    /**
     * สร้างสินค้าใหม่ (ตรรกะเดียวกับ ProductController::store บนเว็บ)
     *
     * @param  array<string, mixed>  $data  ค่าที่ผ่าน rules() แล้ว
     * @param  array<int, UploadedFile>  $gallery
     *
     * @throws \Throwable บันทึกไม่สำเร็จ (ลบไฟล์ที่อัปโหลดไปแล้วให้ก่อนโยนต่อ)
     */
    public function create(User $seller, array $data, ?UploadedFile $mainImage, array $gallery, ?array $variants = null): Product
    {
        $uploaded = [];

        try {
            return DB::transaction(function () use ($seller, $data, $mainImage, $gallery, $variants, &$uploaded) {
                // ไม่มีรูปหลักแต่มีรูปเพิ่มเติม → ใช้รูปแรกเป็นรูปหลัก
                if (! $mainImage && count($gallery) > 0) {
                    $mainImage = array_shift($gallery);
                }

                $mainPath = null;
                if ($mainImage) {
                    $mainPath = $this->images->uploadImage($mainImage, 'products', 1200, 1200, 90);
                    $uploaded[] = $mainPath;
                }

                $stock = (int) $data['stock_quantity'];
                $method = $data['shipping_method'] ?? 'store_default';
                $storePrice = $this->resolveStorePrice($data);

                $product = Product::create([
                    'seller_id' => $seller->id,
                    // ผูกร้าน (หน้าร้านแอป/POS ค้นด้วย store_id) + slug ไม่ซ้ำ (ชื่อไทยได้)
                    // 🐛 แก้ 2026-12-18: ใช้ "ร้านปัจจุบัน" (แถวล่าสุด) ตัวเดียวกับ SellerPanelGate — เดิมผูกกับแถวร้านเก่าสุด
                    'store_id' => VendorStore::currentFor($seller)?->id,
                    'category_id' => (int) $data['category_id'],
                    'name' => trim((string) $data['name']),
                    'slug' => Product::generateUniqueSlug(trim((string) $data['name'])),
                    'sku' => ! empty($data['sku']) ? trim((string) $data['sku']) : 'PRD-'.strtoupper(Str::random(8)),
                    'description' => $data['description'] ?? null,
                    'short_description' => $data['short_description'] ?? null,
                    // ราคาร้าน = ที่ผู้ขายกรอก · price (ราคาออนไลน์) ตั้งชั่วคราวเท่าราคาร้าน แล้วซิงก์ + GP ด้านล่าง
                    'store_price' => $storePrice,
                    'price' => $storePrice,
                    'compare_at_price' => $this->money($data['compare_at_price'] ?? null),
                    'cost_price' => $this->money($data['cost_price'] ?? null),
                    'stock_quantity' => $stock,
                    'track_inventory' => array_key_exists('track_inventory', $data) && $data['track_inventory'] !== null
                        ? (bool) $data['track_inventory']
                        : true,
                    'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock',
                    'brand' => $data['brand'] ?? null,
                    'weight' => $data['weight'] ?? null,
                    'dimensions' => $data['dimensions'] ?? null,
                    'customer_cashback' => 0,
                    'cashback_percentage' => 0,
                    'main_image_url' => $mainPath,
                    'shipping_method' => $method,
                    // products.shipping_fee เป็น NOT NULL DEFAULT 0
                    'shipping_fee' => isset($data['shipping_fee']) ? round((float) $data['shipping_fee'], 2) : 0,
                    'shipping_fee_additional' => $this->money($data['shipping_fee_additional'] ?? null),
                    'shipping_weight_kg' => $data['shipping_weight_kg'] ?? null,
                    'free_shipping_min_amount' => $this->money($data['free_shipping_min_amount'] ?? null),
                    'is_active' => true,
                    'published_at' => now(),
                ]);

                $sort = 1;
                foreach ($gallery as $file) {
                    $path = $this->images->uploadImage($file, 'products', 1200, 1200, 85);
                    $uploaded[] = $path;
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_url' => $path,
                        'sort_order' => $sort++,
                    ]);
                }

                $this->syncDisplayedGpRate($product);
                $this->syncOnlinePrice($product);

                // ตัวเลือกสินค้า: สร้างแถวตัวเลือก + สต็อกรวม/ราคาต่ำสุดของสินค้าหลัก
                if ($variants !== null && $variants['enabled']) {
                    app(ProductVariantService::class)->sync($product, $variants);
                }

                return $product;
            });
        } catch (\Throwable $e) {
            // ลบไฟล์ที่อัปโหลดไปก่อนบันทึกไม่สำเร็จ (ไม่ให้ไฟล์กำพร้าค้างใน storage)
            foreach ($uploaded as $path) {
                $this->images->deleteImage($path);
            }

            throw $e;
        }
    }

    /**
     * 🛡️ ด่าน AI ก่อนบันทึก (เว็บ + แอป): ข้อความ + รูปหลักรูปเดียว — null = บันทึกได้
     *
     * ได้ can_confirm = true และผู้ขายยืนยันใช้รูปนี้ → บันทึกได้ แต่ต้องส่งผลนี้ให้ ProductPhotoReviewService::settle()
     *
     * แก้สินค้าเดิมโดยไม่เปลี่ยนชื่อ/รายละเอียด/ตัวเลือก/รูป (เช่น แก้ราคา สต็อก) = ไม่เรียก AI
     * เรียกก่อนเปิด transaction เสมอ (รอ AI หลายวินาที)
     *
     * @param  array<string, mixed>  $data
     * @param  UploadedFile|string|null  $newMain  รูปที่จะขึ้นเป็นรูปหลัก (null = รูปหลักไม่เปลี่ยน)
     * @param  array<string, mixed>|null  $variants  ผลจาก parsePayload (null = ไม่แตะตัวเลือก)
     * @return array{code: string, message: string, status: int, can_confirm: bool, photo_issue: string|null}|null
     */
    public function contentDenied(int $userId, string $channel, array $data, UploadedFile|string|null $newMain, ?Product $existing = null, ?array $variants = null): ?array
    {
        $optionText = fn (mixed $options) => collect(is_array($options) ? $options : [])
            ->map(fn ($g) => ($g['name'] ?? '').': '.implode(', ', (array) ($g['values'] ?? [])))
            ->implode(' | ');
        $clean = fn (mixed $v) => trim((string) preg_replace('/\s+/u', ' ', (string) $v));

        $before = [];
        $after = [];
        foreach (['name', 'short_description', 'description', 'brand'] as $field) {
            $before[$field] = $clean($existing?->getAttribute($field));
            $after[$field] = array_key_exists($field, $data) ? $clean($data[$field]) : $before[$field];
        }
        $before['options'] = $clean($optionText($existing?->variant_options));
        $after['options'] = $variants === null ? $before['options'] : $clean($optionText($variants['options'] ?? []));

        if ($existing !== null && $newMain === null && $before === $after) {
            return null;
        }

        // แก้แค่ข้อความ → เทียบกับรูปหลักเดิมด้วย (กันเปลี่ยนชื่อเป็นสินค้าอื่นหลังผ่านการตรวจ)
        $image = $newMain ?? $existing?->getRawOriginal('main_image_url');

        $after['category'] = ProductCategory::whereKey($data['category_id'] ?? $existing?->category_id)->value('name');

        $denied = app(ProductContentGuard::class)->inspect($userId, $channel, $after, $image, $newMain !== null || $existing === null || $existing->photoHeld());

        // รูปนี้กับชื่อนี้แอดมินอนุมัติไปแล้ว
        if ($existing !== null && is_string($image) && ($denied['can_confirm'] ?? false)
            && app(ProductPhotoReviewService::class)->isApproved($existing, $image, $after['name'])) {
            return null;
        }

        return $denied;
    }

    /**
     * รูปที่จะขึ้นเป็นรูปหลักหลังบันทึก: ไฟล์รูปหลักใหม่ หรือรูปเพิ่มเติมรูปแรกเมื่อสินค้ายังไม่มีรูปหลัก (null = ไม่เปลี่ยน)
     *
     * @param  array<int, UploadedFile>  $gallery
     */
    public static function incomingMain(mixed $main, array $gallery, ?Product $existing = null): ?UploadedFile
    {
        if ($main instanceof UploadedFile) {
            return $main;
        }

        return filled($existing?->getRawOriginal('main_image_url')) ? null : ($gallery[0] ?? null);
    }

    /** รูปที่จะขึ้นแทนเมื่อลบรูปหลัก (image_id 0) หรือเมื่อตั้งรูปเพิ่มเติมเป็นรูปหลัก */
    public function galleryPath(Product $product, ?int $imageId = null): ?string
    {
        return ProductImage::where('product_id', $product->id)
            ->when($imageId !== null, fn ($q) => $q->whereKey($imageId))
            ->orderBy('sort_order')->orderBy('id')->first()?->image_url;
    }

    /**
     * แก้ไขข้อมูลสินค้า (ไม่รวมรูป — รูปมี endpoint แยก) ตรรกะเดียวกับ ProductController::update
     *
     * 🐛 แก้ 2026-12-18: กันเขียนทับสต็อกตอนแก้ไขทั้งฟอร์ม (เดิมกันเฉพาะ setStock)
     *    ส่ง expected_stock_quantity (สต็อกที่เห็นตอนเปิดหน้า) มาด้วย:
     *      - stock_quantity = ค่าเดิม → ผู้ขายไม่ได้แก้สต็อก → ไม่เขียนสต็อกเลย (ยอดที่ขายไประหว่างนั้นไม่หายกลับมา)
     *      - แก้สต็อก แต่สต็อกจริง (ล็อกแถว) ไม่ตรงค่าเดิม → โยน ShopException STOCK_CHANGED (409) ไม่บันทึกอะไร
     *    ไม่ส่งมา (แอปรุ่นเก่า) → เขียนสต็อกตามเดิม
     *
     * @param  array<string, mixed>  $data  ค่าที่ผ่าน rules($product) แล้ว
     *
     * @throws ShopException สต็อกเปลี่ยนไประหว่างแก้ไข (STOCK_CHANGED)
     */
    public function update(Product $product, array $data, ?array $variants = null): Product
    {
        return DB::transaction(function () use ($product, $data, $variants) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $name = trim((string) $data['name']);
            $stock = (int) $data['stock_quantity'];
            $current = (int) $locked->stock_quantity;
            $expected = isset($data['expected_stock_quantity']) ? (int) $data['expected_stock_quantity'] : null;
            $storePrice = $this->resolveStorePrice($data, $locked);

            $stockFields = [
                'stock_quantity' => $stock,
                'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock',
            ];

            // มีตัวเลือก = สต็อกสินค้าหลักคือผลรวมของตัวเลือก (คำนวณใหม่หลังบันทึก)
            if (($variants['enabled'] ?? $locked->hasVariantOptions()) === true) {
                $stockFields = [];
            } elseif ($expected !== null) {
                if ($stock === $expected) {
                    $stockFields = [];
                } elseif ($current !== $expected) {
                    throw ShopException::make(
                        'STOCK_CHANGED',
                        'สต็อกเปลี่ยนไปแล้ว (ตอนนี้เหลือ '.number_format($current).' ชิ้น) กรุณาตรวจสอบแล้วบันทึกอีกครั้ง',
                        409,
                        ['stock_quantity' => $current],
                    );
                }
            }

            $locked->update(array_merge([
                'category_id' => (int) $data['category_id'],
                'name' => $name,
                // สร้าง slug ใหม่เฉพาะเมื่อเปลี่ยนชื่อ (SELLER-18)
                'slug' => $name !== $locked->name || blank($locked->slug)
                    ? Product::generateUniqueSlug($name, $locked->id)
                    : $locked->slug,
                'sku' => ! empty($data['sku']) ? trim((string) $data['sku']) : $locked->sku,
                'description' => $data['description'] ?? null,
                'short_description' => $data['short_description'] ?? null,
                // ราคาร้าน (price = ราคาออนไลน์ ซิงก์ด้านล่าง) — ไม่เปลี่ยนราคาร้าน = ไม่แตะ price
                'store_price' => $storePrice,
                'compare_at_price' => $this->money($data['compare_at_price'] ?? null),
                'cost_price' => $this->money($data['cost_price'] ?? null),
                'track_inventory' => array_key_exists('track_inventory', $data) && $data['track_inventory'] !== null
                    ? (bool) $data['track_inventory']
                    : true,
                'brand' => $data['brand'] ?? null,
                'weight' => $data['weight'] ?? null,
                'dimensions' => $data['dimensions'] ?? null,
                // เงินคืนลูกค้า/PV เป็นฟีเจอร์เฉพาะเว็บ → คงค่าเดิม (ไม่แตะ)
                'shipping_method' => $data['shipping_method'] ?? $locked->shipping_method ?? 'store_default',
                'shipping_fee' => isset($data['shipping_fee']) ? round((float) $data['shipping_fee'], 2) : $locked->shipping_fee,
                'shipping_fee_additional' => array_key_exists('shipping_fee_additional', $data)
                    ? $this->money($data['shipping_fee_additional'])
                    : $locked->shipping_fee_additional,
                // ส่งคีย์มาเป็น null = ล้างค่า (ไม่ส่งคีย์ = คงค่าเดิม)
                'shipping_weight_kg' => array_key_exists('shipping_weight_kg', $data) ? $data['shipping_weight_kg'] : $locked->shipping_weight_kg,
                'free_shipping_min_amount' => array_key_exists('free_shipping_min_amount', $data)
                    ? $this->money($data['free_shipping_min_amount'])
                    : $locked->free_shipping_min_amount,
            ], $stockFields));

            $this->syncDisplayedGpRate($locked);
            $this->syncOnlinePrice($locked);

            // ตัวเลือกสินค้า: บันทึกตาราง หรือส่งค่าใหม่ของสินค้าหลักไปทุกตัวเลือก
            $variantService = app(ProductVariantService::class);
            if ($variants !== null) {
                $variantService->sync($locked->refresh(), $variants);
            } elseif ($locked->hasVariantOptions()) {
                $variantService->propagate($locked);
                $variantService->refreshParent($locked);
            }

            return $locked;
        });
    }

    /**
     * เปิด/ปิดการขาย (ตั้งค่าตรงๆ ไม่ใช่สลับ — กดซ้ำ/ส่งซ้ำได้ผลเหมือนเดิม)
     */
    public function setActive(Product $product, bool $active): Product
    {
        $product->forceFill(['is_active' => $active])->save();

        return $product;
    }

    /**
     * ตั้งจำนวนสต็อก (ตรงกับ ProductController::updateStock)
     *
     * 🔒 (2026-11-28) ล็อกแถวสินค้าใน transaction + ตรวจค่าก่อนหน้า
     *    เดิมเขียนทับจาก instance ที่อ่านไว้ก่อน → ระหว่างผู้ขายเปิดหน้าแก้สต็อก มีคนซื้อ (ตัดสต็อก) แล้วผู้ขายกดบันทึก
     *    = ยอดที่ขายไปหายกลับมา (ขายเกินของจริง)
     *
     * @param  int|null  $expectedQuantity  สต็อกที่ผู้ขายเห็นก่อนแก้ (null = แอปรุ่นเก่าไม่ส่ง → ตั้งค่าใต้ล็อกโดยไม่ตรวจ)
     * @return array{ok: bool, product: Product, code?: string, message?: string, current?: int}
     */
    public function setStock(Product $product, int $quantity, ?int $expectedQuantity = null): array
    {
        return DB::transaction(function () use ($product, $quantity, $expectedQuantity) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $current = (int) $locked->stock_quantity;

            // สต็อกเปลี่ยนไปหลังผู้ขายเปิดหน้า (มีคนซื้อ/คืนสต็อก/แก้จากอีกเครื่อง) → ไม่เขียนทับ ให้ดูค่าใหม่ก่อน
            if ($expectedQuantity !== null && $current !== $expectedQuantity) {
                return [
                    'ok' => false,
                    'product' => $locked,
                    'code' => 'STOCK_CHANGED',
                    'message' => 'สต็อกเปลี่ยนไปแล้ว (ตอนนี้เหลือ '.number_format($current).' ชิ้น) กรุณาตรวจสอบแล้วบันทึกอีกครั้ง',
                    'current' => $current,
                ];
            }

            $locked->forceFill([
                'stock_quantity' => $quantity,
                'stock_status' => $quantity > 0 ? 'in_stock' : 'out_of_stock',
            ])->save();

            $product->setRawAttributes($locked->getAttributes(), true);

            return ['ok' => true, 'product' => $locked];
        });
    }

    /**
     * ลบสินค้า (soft delete) — ไม่ลบไฟล์รูป (ออเดอร์เก่า/กู้คืนยังใช้ได้)
     */
    public function delete(Product $product): void
    {
        // ลบสินค้าหลัก = ลบตัวเลือก (สี/ขนาด) ทั้งหมดด้วย (กู้คืนได้ ออเดอร์เก่ายังอ้างอิงได้)
        app(ProductVariantService::class)->deleteChildren($product);
        $product->delete();
    }

    // =====================================================
    // รูปสินค้า
    // =====================================================

    /**
     * เพิ่มรูป (รูปแรกกลายเป็นรูปหลักถ้าสินค้ายังไม่มีรูปหลัก)
     *
     * @param  array<int, UploadedFile>  $files
     * @return array{ok: bool, code?: string, message?: string}
     */
    public function addImages(Product $product, array $files): array
    {
        $uploaded = [];

        try {
            return DB::transaction(function () use ($product, $files, &$uploaded) {
                $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
                $galleryCount = ProductImage::where('product_id', $locked->id)->count();
                $hasMain = filled($locked->getRawOriginal('main_image_url'));
                $newGallery = count($files) - ($hasMain ? 0 : 1);

                if ($galleryCount + max(0, $newGallery) > self::MAX_GALLERY_IMAGES) {
                    return [
                        'ok' => false,
                        'code' => 'TOO_MANY_IMAGES',
                        'message' => 'รูปเพิ่มเติมได้สูงสุด '.self::MAX_GALLERY_IMAGES.' รูป (ไม่รวมรูปหลัก) ลบรูปเก่าก่อนนะ',
                    ];
                }

                $sort = (int) (ProductImage::where('product_id', $locked->id)->max('sort_order') ?? 0);
                foreach ($files as $file) {
                    if (! $hasMain) {
                        $path = $this->images->uploadImage($file, 'products', 1200, 1200, 90);
                        $uploaded[] = $path;
                        $locked->forceFill(['main_image_url' => $path])->save();
                        $hasMain = true;

                        continue;
                    }

                    $path = $this->images->uploadImage($file, 'products', 1200, 1200, 85);
                    $uploaded[] = $path;
                    ProductImage::create([
                        'product_id' => $locked->id,
                        'image_url' => $path,
                        'sort_order' => ++$sort,
                    ]);
                }

                return ['ok' => true];
            });
        } catch (\Throwable $e) {
            foreach ($uploaded as $path) {
                $this->images->deleteImage($path);
            }

            throw $e;
        }
    }

    /**
     * ลบรูป — image_id 0 = รูปหลัก (ต้องมีรูปอื่นขึ้นมาแทน สินค้าจะได้ไม่ไร้รูป)
     *
     * @return array{ok: bool, status?: int, code?: string, message?: string}
     */
    public function deleteImage(Product $product, int $imageId): array
    {
        $removedPath = DB::transaction(function () use ($product, $imageId) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($imageId === 0) {
                $mainPath = $locked->getRawOriginal('main_image_url');
                if (blank($mainPath)) {
                    return ['error' => ['status' => 404, 'code' => 'IMAGE_NOT_FOUND', 'message' => 'ไม่พบรูปนี้ในสินค้า']];
                }

                $next = ProductImage::where('product_id', $locked->id)->orderBy('sort_order')->orderBy('id')->first();
                if (! $next) {
                    return ['error' => [
                        'status' => 422,
                        'code' => 'MAIN_IMAGE_REQUIRED',
                        'message' => 'สินค้าต้องมีรูปหลักอย่างน้อย 1 รูป เพิ่มรูปใหม่ก่อนแล้วค่อยลบรูปนี้',
                    ]];
                }

                // เลื่อนรูปถัดไปขึ้นเป็นรูปหลัก
                $locked->forceFill(['main_image_url' => $next->image_url])->save();
                $next->delete();

                return ['path' => $mainPath];
            }

            $image = ProductImage::where('product_id', $locked->id)->whereKey($imageId)->first();
            if (! $image) {
                return ['error' => ['status' => 404, 'code' => 'IMAGE_NOT_FOUND', 'message' => 'ไม่พบรูปนี้ในสินค้า']];
            }

            $path = $image->image_url;
            $image->delete();

            return ['path' => $path];
        });

        if (isset($removedPath['error'])) {
            return ['ok' => false] + $removedPath['error'];
        }

        $this->deleteFileIfUnused($removedPath['path'] ?? null);

        return ['ok' => true];
    }

    /**
     * ตั้งรูปเพิ่มเติมเป็นรูปหลัก — สลับตำแหน่งกับรูปหลักเดิม (รูปหลักเดิมไปอยู่ลำดับของรูปที่เลือก)
     *
     * @return array{ok: bool, status?: int, code?: string, message?: string}
     */
    public function setMainImage(Product $product, int $imageId): array
    {
        return DB::transaction(function () use ($product, $imageId) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $image = ProductImage::where('product_id', $locked->id)->whereKey($imageId)->first();

            if (! $image) {
                return ['ok' => false, 'status' => 404, 'code' => 'IMAGE_NOT_FOUND', 'message' => 'ไม่พบรูปนี้ในสินค้า'];
            }

            $oldMain = $locked->getRawOriginal('main_image_url');
            $locked->forceFill(['main_image_url' => $image->image_url])->save();

            if (filled($oldMain)) {
                $image->forceFill(['image_url' => $oldMain])->save();
            } else {
                $image->delete();
            }

            return ['ok' => true];
        });
    }

    /**
     * เรียงลำดับรูปเพิ่มเติมใหม่ — ต้องส่ง id ครบทุกรูปของสินค้า (กันลำดับหาย/ใส่ id ของสินค้าอื่น)
     *
     * @param  array<int, int>  $order
     * @return array{ok: bool, status?: int, code?: string, message?: string}
     */
    public function reorderImages(Product $product, array $order): array
    {
        return DB::transaction(function () use ($product, $order) {
            Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $ids = ProductImage::where('product_id', $product->id)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $given = collect($order)->map(fn ($id) => (int) $id);

            if ($given->unique()->count() !== $given->count() || $given->sort()->values()->all() !== $ids) {
                return ['ok' => false, 'status' => 409, 'code' => 'IMAGE_ORDER_MISMATCH', 'message' => 'รายการรูปเปลี่ยนไปแล้ว รีเฟรชแล้วลองใหม่นะ'];
            }

            foreach ($given->values() as $index => $id) {
                ProductImage::whereKey($id)->where('product_id', $product->id)->update(['sort_order' => $index + 1]);
            }

            return ['ok' => true];
        });
    }

    // =====================================================
    // แสดงผล
    // =====================================================

    /**
     * สินค้าที่แก้จากแอปไม่ได้ + เหตุผล (null = แก้ได้)
     *
     * @return array{code: string, message: string}|null
     */
    public function readOnlyReason(Product $product): ?array
    {
        if ($product->is_blocked) {
            return [
                'code' => 'PRODUCT_BLOCKED',
                'message' => trim('สินค้านี้ถูกระงับโดยทีมงาน แก้ไขไม่ได้'
                    .($product->block_reason ? ' · เหตุผล: '.$product->block_reason : '')),
            ];
        }

        // แถวตัวเลือก (สี/ขนาด) แก้ที่สินค้าหลัก · สินค้าหลักที่มีตัวเลือกแก้ในแอปได้แล้ว (2026-12-20)
        // has_variants แบบเก่าที่ไม่มีตารางตัวเลือก (ข้อมูลนำเข้า) ยังให้แก้บนเว็บ
        if ($product->parent_product_id || ($product->has_variants && ! $product->hasVariantOptions())) {
            return [
                'code' => 'VARIANTS_WEB_ONLY',
                'message' => 'สินค้านี้มีตัวเลือกย่อย (สี/ขนาด) แก้ไขได้บนเว็บไซต์เท่านั้น',
            ];
        }

        return null;
    }

    /**
     * ข้อมูลสินค้าสำหรับแอป
     *
     * @return array<string, mixed>
     */
    public function present(Product $product, bool $detail = false): array
    {
        $readOnly = $this->readOnlyReason($product);
        $mainPath = $product->getRawOriginal('main_image_url');
        $gallery = $product->relationLoaded('images') ? $product->images : $product->images()->get();
        $mainUrl = ShopPresenter::imageUrl($mainPath) ?? ShopPresenter::imageUrl($gallery->first()?->image_url);
        $stock = (int) $product->stock_quantity;
        $track = (bool) $product->track_inventory;
        $threshold = (int) ($product->low_stock_threshold ?? 0);

        $storePrice = $this->safe(fn () => $this->pricing->storePriceOf($product), (float) $product->price);
        $data = [
            'id' => (int) $product->id,
            'name' => (string) $product->name,
            'sku' => $product->sku,
            // price = ราคาร้านที่ผู้ขายตั้ง — แอปรุ่นเก่าเติมฟอร์มแก้ไขจาก price แล้วส่งกลับเป็นราคาร้าน
            // (ถ้าส่งราคาออนไลน์ ราคาร้านจะงอกขึ้น GP% ทุกครั้งที่กดบันทึก) · online_price = ราคาที่ลูกค้าเห็น
            'price' => $storePrice,
            'store_price' => $storePrice,
            'online_price' => (float) $product->price,
            'compare_at_price' => $product->compare_at_price !== null ? (float) $product->compare_at_price : null,
            'stock_quantity' => $stock,
            'track_inventory' => $track,
            'stock_status' => $product->stock_status,
            'is_out_of_stock' => $track && $stock <= 0,
            'is_low_stock' => $track && $stock > 0 && $stock <= $threshold,
            'is_active' => (bool) $product->is_active,
            'is_hidden' => (bool) $product->is_hidden,
            'is_blocked' => (bool) $product->is_blocked,
            'block_reason' => $product->is_blocked ? $product->block_reason : null,
            // 📷 รูปหลักรอแอดมินอนุมัติ / ไม่อนุมัติ (null = ปกติ)
            'photo_review_status' => $product->photoReviewStatus(),
            'photo_review_message' => $product->photoReviewMessage(),
            'is_public_approved' => (bool) $product->is_public_approved,
            'has_variants' => (bool) $product->has_variants || (bool) $product->parent_product_id,
            'read_only' => $readOnly !== null,
            'read_only_code' => $readOnly['code'] ?? null,
            'read_only_reason' => $readOnly['message'] ?? null,
            'main_image' => $mainUrl,
            'image_count' => (filled($mainPath) ? 1 : 0) + $gallery->count(),
            'category' => $product->category ? ['id' => (int) $product->category->id, 'name' => (string) $product->category->name] : null,
            'sales_count' => (int) ($product->sales_count ?? 0),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];

        if (! $detail) {
            return $data;
        }

        $images = [];
        if (filled($mainPath)) {
            $images[] = ['id' => 0, 'url' => ShopPresenter::imageUrl($mainPath), 'is_main' => true];
        }
        foreach ($gallery as $img) {
            $url = ShopPresenter::imageUrl($img->image_url);
            if ($url) {
                $images[] = ['id' => (int) $img->id, 'url' => $url, 'is_main' => false];
            }
        }

        return $data + [
            'category_id' => $product->category_id !== null ? (int) $product->category_id : null,
            'cost_price' => $product->cost_price !== null ? (float) $product->cost_price : null,
            'short_description' => $product->short_description,
            'description' => $product->description,
            'brand' => $product->brand,
            'weight' => $product->weight !== null ? (float) $product->weight : null,
            'dimensions' => $product->dimensions,
            'shipping_method' => $product->shipping_method ?: 'store_default',
            'shipping_fee' => (float) ($product->shipping_fee ?? 0),
            'shipping_fee_additional' => $product->shipping_fee_additional !== null ? (float) $product->shipping_fee_additional : null,
            'shipping_weight_kg' => $product->shipping_weight_kg !== null ? (float) $product->shipping_weight_kg : null,
            'free_shipping_min_amount' => $product->free_shipping_min_amount !== null ? (float) $product->free_shipping_min_amount : null,
            'low_stock_threshold' => $threshold,
            // อัตราจริงตอนนี้ (ไม่ใช้ products.commission_rate ที่บันทึกไว้ตอนแก้สินค้าครั้งล่าสุด — ร้านหมดเดือนฟรีแล้วค่านั้นเก่า)
            'gp_rate' => $this->safe(fn () => round($this->pricing->gpRateForProduct($product), 2), null),
            // ลูกค้าจ่าย / ร้านได้จริง ทุกช่องทาง (ออนไลน์ · รับที่ร้าน · POS) จากราคาร้านปัจจุบัน
            'channel_preview' => $this->channelPreviewFor($product),
            'view_count' => (int) ($product->view_count ?? 0),
            'images' => $images,
            'web_edit_path' => '/seller/products/'.$product->id.'/edit',
            'created_at' => $product->created_at?->toIso8601String(),
            // 🎨 ตัวเลือกสินค้า (สี/ขนาด) สำหรับตัวแก้ไขในแอป — ส่งกลับมาเป็น variants_json รูปเดียวกัน
            'options' => app(ProductVariantService::class)->editorState($product),
        ];
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * เขียนอัตรา GP ที่แพลตฟอร์มคิดจริงลง products.commission_rate (ค่าแสดงผลเท่านั้น — ตรงกับเว็บ)
     */
    private function syncDisplayedGpRate(Product $product): void
    {
        try {
            $rate = $this->pricing->gpRateForProduct($product);
            $product->forceFill(['commission_rate' => round($rate, 2)])->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning('Seller product (app): sync displayed GP rate failed', [
                'product_id' => $product->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ลบไฟล์รูปเมื่อไม่มีสินค้า/รูปสินค้า/ออเดอร์ไหนอ้างอิงแล้ว (order_items.product_image เก็บ path รูปหลัก ณ ตอนซื้อ)
     */
    public function deleteFileIfUnused(?string $path): void
    {
        if ($path === null || $path === '' || filter_var($path, FILTER_VALIDATE_URL)) {
            return;
        }

        try {
            $inUse = Product::withTrashed()->where('main_image_url', $path)->exists()
                || ProductImage::where('image_url', $path)->exists()
                || OrderItem::where('product_image', $path)
                    ->orWhere('product_image', 'like', '%/'.addcslashes($path, '\\%_'))
                    ->exists();

            if (! $inUse) {
                $this->images->deleteImage($path);
            }
        } catch (\Throwable $e) {
            Log::warning('Seller product (app): image cleanup failed', ['error' => $e->getMessage()]);
        }
    }

    private function money(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : round((float) $value, 2);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $fn
     * @param  T  $fallback
     * @return T
     */
    private function safe(callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return $fallback;
        }
    }
}
