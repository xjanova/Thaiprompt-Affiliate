<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Concerns\ChecksProductPhoto;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Services\ImageUploadService;
use App\Services\Pricing\PricingEngine;
use App\Services\ProductSafety\ProductContentGuard;
use App\Services\ProductSafety\ProductPhotoReviewService;
use App\Services\Seller\ProductVariantService;
use App\Services\Seller\SellerProductService;
use App\Services\ShippingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    use ChecksProductPhoto;

    /**
     * เพดานค่าส่งต่อสินค้าที่ผู้ขายตั้งเองได้ (บาท) — กันตั้งค่าส่งสูงผิดปกติ (เช่น 10,000 บาท)
     * ร่วมกับคูปองส่งฟรีเพื่อดึงเงินจากระบบ (รีวิว Wave-1) · ค่าส่งเกินนี้ให้แอดมินตั้งแทน
     */
    public const MAX_SHIPPING_FEE = 5000;

    protected ImageUploadService $imageUploadService;

    public function __construct(ImageUploadService $imageUploadService)
    {
        $this->imageUploadService = $imageUploadService;
    }

    /**
     * Display all seller's products
     */
    public function index(Request $request)
    {
        // แถวตัวเลือก (สี/ขนาด) แก้ในหน้าสินค้าหลัก ไม่แสดงเป็นสินค้าแยก
        $query = Product::with(['category'])
            ->where('seller_id', auth()->id())
            ->whereNull('parent_product_id');

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        // Status filter
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        // Stock filter
        if ($request->filled('stock')) {
            if ($request->stock === 'in_stock') {
                $query->inStock();
            } elseif ($request->stock === 'low_stock') {
                $query->lowStock();
            } elseif ($request->stock === 'out_of_stock') {
                $query->outOfStock();
            }
        }

        $products = $query->latest()->paginate(20);

        // Statistics
        $own = fn () => Product::where('seller_id', auth()->id())->whereNull('parent_product_id');
        $stats = [
            'total' => $own()->count(),
            'active' => $own()->where('is_active', true)->count(),
            'out_of_stock' => $own()->outOfStock()->count(),
            'low_stock' => $own()->lowStock()->count(),
        ];

        return view('seller.products.index', compact('products', 'stats'));
    }

    /**
     * Show create product form
     */
    public function create()
    {
        $categories = ProductCategory::forSellers()->orderBy('name')->get();

        return view('seller.products.create', array_merge(
            compact('categories'),
            $this->pricingContext(null),
            ['variantEditor' => app(ProductVariantService::class)->editorState(null)]
        ));
    }

    /**
     * Store new product
     */
    public function store(Request $request)
    {
        $request->validate(array_merge($this->priceRules($request), [
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:product_categories,id',
            'compare_at_price' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            'cost_price' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            'stock_quantity' => 'required|integer|min:0|max:1000000',
            'description' => 'nullable|string',
            'short_description' => 'nullable|string|max:500',
            'brand' => 'nullable|string|max:100',
            'weight' => 'nullable|numeric|min:0|max:999999',
            'dimensions' => 'nullable|string|max:100',
            'sku' => 'nullable|string|unique:products,sku',
            'track_inventory' => 'boolean',
            // 🔒 (2026-09-25) audit G8/SELLER-05: ไม่รับ commission_rate จากผู้ขายแล้ว —
            //    อัตรา GP มาจากแพลตฟอร์ม (PricingEngine) เท่านั้น
            'customer_cashback' => 'nullable|numeric|min:0',
            'cashback_percentage' => 'nullable|numeric|min:0|max:100',
            'main_image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            // Shipping validation
            'shipping_method' => 'nullable|in:free,flat_rate,weight_based,store_default',
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_SHIPPING_FEE, ShippingService::minimumFeeRule('ค่าส่งชิ้นแรก')],
            'shipping_fee_additional' => 'nullable|numeric|min:0|max:'.self::MAX_SHIPPING_FEE,
            'shipping_weight_kg' => 'nullable|numeric|min:0|max:99999',
            'free_shipping_min_amount' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            // ช่อง "ส่งฟรีเมื่อซื้อครบ" ของแบบคิดตามน้ำหนัก — เดิมใช้ค่าโดยไม่ตรวจ
            'free_shipping_min_amount_weight' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
        ]), $this->priceMessages());

        $products = app(SellerProductService::class);
        // ราคาที่ผู้ขายกรอก = ราคาร้าน (ฟอร์มเก่าส่ง price มา = ราคาร้านเช่นกัน)
        $storePrice = $products->resolveStorePrice($request->only(['store_price', 'price']));
        // ตัวเลือกสินค้า (สี/ขนาด) — ตรวจก่อนเริ่มบันทึก
        $variantService = app(ProductVariantService::class);
        $variants = $variantService->parsePayload($request->input('variants_json'), $storePrice);

        // 🛡️ AI ตรวจรูป/สินค้าผิดกฎหมาย ก่อนเก็บไฟล์และก่อนเปิด transaction
        $denied = $products->contentDenied((int) auth()->id(), 'web', $request->all(), $this->incomingMain($request), null, $variants);
        if ($blocked = $this->photoBlocked($request, $denied)) {
            return $blocked;
        }

        DB::beginTransaction();

        try {
            // Handle main image upload with optimization
            $mainImageUrl = null;
            if ($request->hasFile('main_image')) {
                $mainImageUrl = $this->imageUploadService->uploadImage(
                    $request->file('main_image'),
                    'products',
                    1200,
                    1200,
                    90
                );
            }

            // Create product
            $product = Product::create([
                'seller_id' => auth()->id(),
                // 🏪 (2026-09-25) SELLER-09/18: ผูกร้าน (หน้าร้านแอป/POS ค้นด้วย store_id) + slug ไม่ซ้ำ (ชื่อไทยได้)
                // 🐛 แก้ 2026-12-18: ใช้ "ร้านปัจจุบัน" (แถวล่าสุด) ตัวเดียวกับด่าน has.vendor.store — เดิมผูกกับแถวร้านเก่าสุด
                'store_id' => \App\Models\VendorStore::currentFor((int) auth()->id())?->id,
                'category_id' => $request->category_id,
                'name' => $request->name,
                'slug' => Product::generateUniqueSlug((string) $request->name),
                'sku' => $request->sku ?: 'PRD-'.strtoupper(Str::random(8)),
                'description' => $request->description,
                'short_description' => $request->short_description,
                // price (ราคาออนไลน์) ตั้งชั่วคราวเท่าราคาร้าน แล้วซิงก์ + GP หลังผูกร้าน (syncOnlinePrice)
                'store_price' => $storePrice,
                'price' => $storePrice,
                'compare_at_price' => $request->compare_at_price,
                'cost_price' => $request->cost_price,
                'stock_quantity' => $request->stock_quantity,
                'track_inventory' => $request->track_inventory ?? true,
                'stock_status' => $request->stock_quantity > 0 ? 'in_stock' : 'out_of_stock',
                'brand' => $request->brand,
                'weight' => $request->weight,
                'dimensions' => $request->dimensions,
                'customer_cashback' => $request->customer_cashback ?? 0,
                'cashback_percentage' => $request->cashback_percentage ?? 0,
                'main_image_url' => $mainImageUrl,
                'is_active' => true,
                'published_at' => now(),
            ] + $this->shippingFields($request, null));

            // commission_rate เก็บเป็น "ค่าแสดงผล" = อัตรา GP ที่แพลตฟอร์มคิดจริง ณ ตอนนี้
            // (เงินจริงคิดจาก PricingEngine ตอนแบ่งเงินเสมอ ไม่อ่านคอลัมน์นี้)
            $this->syncDisplayedGpRate($product);
            // ราคาออนไลน์ = ราคาร้าน + GP ปัจจุบัน (ทุกหน้าที่แสดงราคา/ตะกร้าอ่าน price)
            $products->syncOnlinePrice($product);

            // Create PV for default MLM plan if specified
            if ($request->filled('pv_value') && $request->pv_value > 0) {
                // 🐛 Fix 2026-07-24: เก็บที่ default plan (settings/is_default) ให้ตรงกับ
                // ที่ checkout อ่าน (default_mlm_plan_id) — เดิมเก็บที่ first-active plan
                // ซึ่งอาจคนละตัว → PV ที่ผู้ขายตั้งถูกมองข้าม
                $defaultPlanId = (int) \App\Models\MlmGlobalSetting::get('default_mlm_plan_id', 0)
                    ?: \App\Models\MlmPlan::where('is_default', true)->value('id')
                    ?: \App\Models\MlmPlan::where('is_active', true)->value('id');

                if ($defaultPlanId) {
                    \App\Models\MlmProductPv::create([
                        'product_id' => $product->id,
                        'mlm_plan_id' => $defaultPlanId,
                        'pv_value' => $request->pv_value,
                        'use_global_rate' => true,
                        'show_pv_on_product_page' => true,
                        'show_commission_preview' => true,
                    ]);
                }
            }

            // ตัวเลือกสินค้า: สร้างแถวตัวเลือก + สต็อกรวม/ราคาต่ำสุดของสินค้าหลัก (หลังบันทึก PV เพื่อส่ง PV ต่อ)
            if ($variants['enabled']) {
                $variantService->sync($product, $variants);
            }

            // Handle additional images with optimization
            if ($request->hasFile('images')) {
                $sortOrder = 1;
                foreach ($request->file('images') as $image) {
                    $imageUrl = $this->imageUploadService->uploadImage(
                        $image,
                        'products',
                        1200,
                        1200,
                        85
                    );
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_url' => $imageUrl,
                        'sort_order' => $sortOrder++,
                    ]);
                }
            }

            $held = app(ProductPhotoReviewService::class)->settle($product, $denied, (int) auth()->id());

            DB::commit();

            return redirect()->route('seller.products.index')
                ->with('success', $held ? 'บันทึกสินค้าแล้ว รอแอดมินอนุมัติรูปหลักก่อนขึ้นขาย' : 'เพิ่มสินค้าเรียบร้อยแล้ว');

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            if (! empty($mainImageUrl)) {
                try {
                    $this->imageUploadService->deleteImage($mainImageUrl);
                } catch (\Throwable $cleanupError) {
                    \Illuminate\Support\Facades\Log::warning('Seller product create: orphan image cleanup failed', ['error' => $cleanupError->getMessage()]);
                }
            }

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            // ลบรูปหลักที่อัปโหลดไปก่อนบันทึกไม่สำเร็จ (ไม่ให้ไฟล์กำพร้าค้างใน storage)
            if (! empty($mainImageUrl)) {
                try {
                    $this->imageUploadService->deleteImage($mainImageUrl);
                } catch (\Throwable $cleanupError) {
                    \Illuminate\Support\Facades\Log::warning('Seller product create: orphan image cleanup failed', ['error' => $cleanupError->getMessage()]);
                }
            }

            // 🔒 (2026-09-25) ไม่ส่งข้อความ exception ดิบให้ผู้ใช้ (อาจมี SQL/พาธไฟล์) — log ไว้ แล้วตอบภาษาไทย
            \Illuminate\Support\Facades\Log::error('Seller product create failed', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return back()->withInput()->with('error', 'บันทึกสินค้าไม่สำเร็จ กรุณาตรวจสอบข้อมูลและรูปภาพ แล้วลองใหม่อีกครั้ง');
        }
    }

    /**
     * Show edit product form
     */
    public function edit($id)
    {
        $product = Product::with('images')
            ->where('id', $id)
            ->where('seller_id', auth()->id())
            ->firstOrFail();

        // แถวตัวเลือก → แก้ที่สินค้าหลัก
        if ($product->parent_product_id) {
            return redirect()->route('seller.products.edit', $product->parent_product_id);
        }

        $categories = ProductCategory::forSellers()->orderBy('name')->get();

        return view('seller.products.edit', array_merge(
            compact('product', 'categories'),
            $this->pricingContext($product),
            ['variantEditor' => app(ProductVariantService::class)->editorState($product)]
        ));
    }

    /**
     * Update product
     */
    public function update(Request $request, $id)
    {
        $product = Product::where('id', $id)
            ->where('seller_id', auth()->id())
            ->whereNull('parent_product_id')
            ->firstOrFail();

        $request->validate(array_merge($this->priceRules($request), [
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:product_categories,id',
            'compare_at_price' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            'cost_price' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            'stock_quantity' => 'required|integer|min:0|max:1000000',
            'description' => 'nullable|string',
            'short_description' => 'nullable|string|max:500',
            'brand' => 'nullable|string|max:100',
            'weight' => 'nullable|numeric|min:0|max:999999',
            'dimensions' => 'nullable|string|max:100',
            'sku' => 'nullable|string|unique:products,sku,'.$product->id,
            'track_inventory' => 'boolean',
            'customer_cashback' => 'nullable|numeric|min:0',
            'cashback_percentage' => 'nullable|numeric|min:0|max:100',
            'main_image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            // Shipping validation
            'shipping_method' => 'nullable|in:free,flat_rate,weight_based,store_default',
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_SHIPPING_FEE, ShippingService::minimumFeeRule('ค่าส่งชิ้นแรก')],
            'shipping_fee_additional' => 'nullable|numeric|min:0|max:'.self::MAX_SHIPPING_FEE,
            'shipping_weight_kg' => 'nullable|numeric|min:0|max:99999',
            'free_shipping_min_amount' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            // ช่อง "ส่งฟรีเมื่อซื้อครบ" ของแบบคิดตามน้ำหนัก — เดิมใช้ค่าโดยไม่ตรวจ
            'free_shipping_min_amount_weight' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            // สต็อกที่ฟอร์มโหลดมาตอนเปิดหน้า (ช่องซ่อน) — ใช้กันเขียนทับยอดที่ขายไประหว่างแก้ไข
            'original_stock_quantity' => 'nullable|integer',
        ]), $this->priceMessages());

        $products = app(SellerProductService::class);
        // ราคาร้าน — ฟอร์ม/สคริปต์เก่าส่ง price = ราคาออนไลน์เดิมกลับมา (ไม่ได้แก้ราคา) → คงราคาร้านเดิม
        $storePrice = $products->resolveStorePrice($request->only(['store_price', 'price']), $product);
        // ตัวเลือกสินค้า (สี/ขนาด) — ฟอร์มเก่าที่ไม่มีช่องนี้ = ไม่แตะตัวเลือกเดิม
        $variantService = app(ProductVariantService::class);
        $variants = $request->has('variants_json')
            ? $variantService->parsePayload($request->input('variants_json'), $storePrice)
            : null;

        // 🛡️ AI ตรวจเฉพาะเมื่อชื่อ/รายละเอียด/ตัวเลือก/รูปเปลี่ยน (แก้ราคา สต็อก ไม่ต้องรอ)
        $denied = $products->contentDenied((int) auth()->id(), 'web', $request->all(), $this->incomingMain($request, $product), $product, $variants);
        if ($blocked = $this->photoBlocked($request, $denied)) {
            return $blocked;
        }

        DB::beginTransaction();

        try {
            // 🐛 แก้ 2026-12-18: กันเขียนทับสต็อก (ผู้ขายเปิดฟอร์มตอนสต็อก 10 → ขายไป 3 → กดบันทึก = สต็อกกลับเป็น 10)
            //   ฟอร์มส่ง original_stock_quantity มาด้วย:
            //     - สต็อกที่ส่งมา = ค่าเดิมตอนเปิดหน้า → ผู้ขายไม่ได้แก้สต็อก → ไม่เขียนสต็อกเลย
            //     - ผู้ขายแก้สต็อก แต่สต็อกจริง (ล็อกแถว) ไม่ตรงกับค่าเดิม → ไม่บันทึก ให้ตรวจใหม่
            //   ไม่ส่งมา (ฟอร์ม/สคริปต์เก่า) → ทำงานแบบเดิม
            $stockFields = [
                'stock_quantity' => $request->stock_quantity,
                'stock_status' => $request->stock_quantity > 0 ? 'in_stock' : 'out_of_stock',
            ];

            // มีตัวเลือก = สต็อกสินค้าหลักคือผลรวมของตัวเลือก (คำนวณใหม่หลังบันทึก) ไม่เขียนจากช่องนี้
            if (($variants['enabled'] ?? $product->hasVariantOptions()) === true) {
                $stockFields = [];
            } elseif ($request->filled('original_stock_quantity')) {
                $originalStock = (int) $request->original_stock_quantity;
                $currentStock = (int) Product::whereKey($product->id)->lockForUpdate()->value('stock_quantity');

                if ((int) $request->stock_quantity === $originalStock) {
                    $stockFields = [];
                } elseif ($currentStock !== $originalStock) {
                    DB::rollBack();

                    return back()
                        ->withInput($request->except(['stock_quantity', 'original_stock_quantity']))
                        ->with('error', 'สต็อกเปลี่ยนระหว่างที่แก้ไข (ตอนนี้เหลือ '.number_format($currentStock).' ชิ้น) กรุณาตรวจสอบจำนวนสต็อกแล้วบันทึกอีกครั้ง');
                }
            }

            // Handle main image upload
            if ($request->hasFile('main_image')) {
                // อัปโหลดรูปใหม่ให้ผ่านก่อน แล้วค่อยลบรูปเดิม
                $oldMainImage = $product->getRawOriginal('main_image_url');
                $product->main_image_url = $this->imageUploadService->uploadImage(
                    $request->file('main_image'),
                    'products',
                    1200,
                    1200,
                    90
                );
            }

            // Update product
            $product->update(array_merge([
                'category_id' => $request->category_id,
                'name' => $request->name,
                // 🔗 (2026-09-25) SELLER-18: สร้าง slug ใหม่เฉพาะเมื่อเปลี่ยนชื่อ (Str::slug ชื่อไทย = ค่าว่าง → ชน unique)
                'slug' => $request->name !== $product->name || blank($product->slug)
                    ? Product::generateUniqueSlug((string) $request->name, $product->id)
                    : $product->slug,
                'sku' => $request->sku ?: $product->sku,
                'description' => $request->description,
                'short_description' => $request->short_description,
                // ราคาร้าน (price = ราคาออนไลน์ ซิงก์ด้านล่าง)
                'store_price' => $storePrice,
                'compare_at_price' => $request->compare_at_price,
                'cost_price' => $request->cost_price,
                'track_inventory' => $request->track_inventory ?? true,
                'brand' => $request->brand,
                'weight' => $request->weight,
                'dimensions' => $request->dimensions,
                'customer_cashback' => $request->customer_cashback ?? 0,
                'cashback_percentage' => $request->cashback_percentage ?? 0,
            ], $stockFields, $this->shippingFields($request, $product)));

            // อัปเดตค่าแสดงผล GP ให้ตรงกับอัตราที่แพลตฟอร์มคิดจริง
            $this->syncDisplayedGpRate($product);
            // ราคาออนไลน์ = ราคาร้าน + GP ปัจจุบัน
            $products->syncOnlinePrice($product);

            // Update or create PV for default MLM plan if specified
            // 🐛 Fix 2026-07-24: ใช้ default plan (settings/is_default) ให้ตรงกับที่ checkout
            // อ่าน — เดิมใช้ first-active plan ซึ่งอาจคนละตัว → PV ที่ตั้งถูกมองข้าม
            $pvPlanId = (int) \App\Models\MlmGlobalSetting::get('default_mlm_plan_id', 0)
                ?: \App\Models\MlmPlan::where('is_default', true)->value('id')
                ?: \App\Models\MlmPlan::where('is_active', true)->value('id');

            if ($request->filled('pv_value')) {
                if ($pvPlanId) {
                    // ใช้ resolver — เจอแถวเดิมแม้เก็บไว้ใต้ plan อื่น (ข้อมูลเก่าก่อน fix)
                    $existingPv = \App\Models\MlmProductPv::resolveForProduct($product->id, $pvPlanId);

                    if ($existingPv) {
                        // Update existing PV
                        $existingPv->update([
                            'pv_value' => $request->pv_value,
                        ]);
                    } else {
                        // Create new PV
                        \App\Models\MlmProductPv::create([
                            'product_id' => $product->id,
                            'mlm_plan_id' => $pvPlanId,
                            'pv_value' => $request->pv_value,
                            'use_global_rate' => true,
                            'show_pv_on_product_page' => true,
                            'show_commission_preview' => true,
                        ]);
                    }
                }
            } elseif ($request->has('pv_value') && $request->pv_value == 0) {
                // Delete PV if value is 0 (resolver — ลบเจอแม้เก็บไว้ใต้ plan อื่น)
                $existingPv = \App\Models\MlmProductPv::resolveForProduct($product->id, $pvPlanId ?: null);
                if ($existingPv) {
                    $existingPv->delete();
                }
            }

            // ตัวเลือกสินค้า: บันทึกตาราง หรือส่งค่าใหม่ของสินค้าหลัก (ชื่อ/หมวด/ค่าส่ง/PV) ไปทุกตัวเลือก
            if ($variants !== null) {
                $variantService->sync($product->refresh(), $variants);
            } elseif ($product->hasVariantOptions()) {
                $variantService->propagate($product);
                $variantService->refreshParent($product);
            }

            // Handle deleted images
            if ($request->filled('deleted_images')) {
                $deletedIds = explode(',', $request->input('deleted_images'));
                $imagesToDelete = ProductImage::whereIn('id', $deletedIds)
                    ->where('product_id', $product->id)
                    ->get();

                foreach ($imagesToDelete as $img) {
                    $this->imageUploadService->deleteImage($img->image_url);
                    $img->delete();
                }
            }

            // Handle additional images
            if ($request->hasFile('images')) {
                $sortOrder = $product->images()->max('sort_order') ?? 0;
                $sortOrder++;
                foreach ($request->file('images') as $image) {
                    $imageUrl = $this->imageUploadService->uploadImage(
                        $image,
                        'products',
                        1200,
                        1200,
                        85
                    );
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_url' => $imageUrl,
                        'sort_order' => $sortOrder++,
                    ]);
                }
            }

            $held = app(ProductPhotoReviewService::class)->settle($product, $denied, (int) auth()->id());

            DB::commit();

            // 🐛 (2026-12-25) เดิมส่ง URL จาก accessor เข้า deleteImage() ไฟล์เก่าจึงไม่เคยถูกลบ · ออเดอร์เก่ายังใช้รูปอยู่ = ไม่ลบ
            app(SellerProductService::class)->deleteFileIfUnused($oldMainImage ?? null);

            return redirect()->route('seller.products.index')
                ->with('success', $held ? 'บันทึกสินค้าแล้ว สินค้ายังไม่ขึ้นขาย: '.$product->photoReviewMessage() : 'อัพเดตสินค้าเรียบร้อยแล้ว');

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            \Illuminate\Support\Facades\Log::error('Seller product update failed', [
                'user_id' => auth()->id(),
                'product_id' => $product->id,
                'error' => $e->getMessage(),
            ]);

            return back()->withInput()->with('error', 'บันทึกการแก้ไขสินค้าไม่สำเร็จ กรุณาตรวจสอบข้อมูลและรูปภาพ แล้วลองใหม่อีกครั้ง');
        }
    }

    /**
     * Delete product
     */
    public function destroy($id)
    {
        $product = Product::where('id', $id)
            ->where('seller_id', auth()->id())
            ->firstOrFail();

        // แถวตัวเลือกลบที่ตารางตัวเลือกในหน้าแก้ไขสินค้าหลัก
        abort_if($product->parent_product_id, 404);
        app(ProductVariantService::class)->deleteChildren($product);

        // 🐛 แก้ 2026-12-18: ไม่ลบไฟล์รูปแล้ว — ลบสินค้าเป็น soft delete ประวัติคำสั่งซื้อ/การกู้คืนยังใช้รูปเดิม
        //    (ตรงกับ SellerProductService::delete ของแอป) · เดิมลบรูปหลัก+รูปเพิ่มเติมทิ้ง → ออเดอร์เก่ารูปหาย
        $product->delete();

        return redirect()->route('seller.products.index')
            ->with('success', 'ลบสินค้าเรียบร้อยแล้ว');
    }

    /**
     * Toggle product status
     */
    public function toggleStatus($id)
    {
        $product = Product::where('id', $id)
            ->where('seller_id', auth()->id())
            ->firstOrFail();

        if ($product->photoHeld()) {
            return back()->with('error', $product->photoReviewMessage());
        }

        $product->is_active = ! $product->is_active;
        $product->save();

        $status = $product->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน';

        return back()->with('success', $status.'สินค้าเรียบร้อยแล้ว');
    }

    /**
     * Delete product image
     */
    public function deleteImage($productId, $imageId)
    {
        $product = Product::where('id', $productId)
            ->where('seller_id', auth()->id())
            ->firstOrFail();

        $image = ProductImage::where('id', $imageId)
            ->where('product_id', $product->id)
            ->firstOrFail();

        // Delete file using service
        $this->imageUploadService->deleteImage($image->image_url);

        // Delete record
        $image->delete();

        return response()->json([
            'success' => true,
            'message' => 'ลบรูปภาพเรียบร้อยแล้ว',
        ]);
    }

    /**
     * Update stock quantity
     */
    public function updateStock(Request $request, $id)
    {
        $request->validate([
            'stock_quantity' => 'required|integer|min:0|max:1000000',
            // สต็อกที่ผู้ขายเห็นก่อนแก้ (ไม่บังคับ) — ชื่อเดียวกับ API แอป · รับ original_stock_quantity ด้วย
            'expected_stock_quantity' => 'nullable|integer',
            'original_stock_quantity' => 'nullable|integer',
        ]);

        $product = Product::where('id', $id)
            ->where('seller_id', auth()->id())
            ->firstOrFail();

        // สินค้ามีตัวเลือก: สต็อกรวมคำนวณจากตัวเลือก แก้รายตัวเลือกในหน้าแก้ไขสินค้า
        if ($product->hasVariantOptions() || $product->parent_product_id) {
            return response()->json([
                'success' => false,
                'code' => 'HAS_VARIANTS',
                'message' => 'สินค้านี้มีตัวเลือก กรุณาแก้สต็อกของแต่ละตัวเลือกในหน้าแก้ไขสินค้า',
            ], 422);
        }

        // 🐛 แก้ 2026-12-18: เขียนสต็อกใต้ล็อกแถว + ตรวจค่าก่อนหน้า (เหมือน SellerProductService::setStock)
        //    เดิมเขียนทับจาก instance ที่อ่านไว้ก่อน → มีคนซื้อระหว่างผู้ขายแก้สต็อก = ยอดที่ขายไปหายกลับมา (ขายเกิน)
        $expected = $request->input('expected_stock_quantity', $request->input('original_stock_quantity'));
        $quantity = (int) $request->stock_quantity;

        $currentStock = DB::transaction(function () use ($product, $quantity, $expected) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $current = (int) $locked->stock_quantity;

            if ($expected !== null && $current !== (int) $expected) {
                return $current;
            }

            $locked->stock_quantity = $quantity;
            $locked->stock_status = $quantity > 0 ? 'in_stock' : 'out_of_stock';
            $locked->save();

            return null;
        });

        if ($currentStock !== null) {
            return response()->json([
                'success' => false,
                'code' => 'STOCK_CHANGED',
                'message' => 'สต็อกเปลี่ยนระหว่างที่แก้ไข กรุณาโหลดหน้าใหม่',
                'stock_quantity' => $currentStock,
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'อัพเดตสต็อกเรียบร้อยแล้ว',
        ]);
    }

    /**
     * ข้อมูลราคาสำหรับฟอร์มสินค้า V4 (อ่านอย่างเดียว — ผู้ขายตั้ง GP เองไม่ได้)
     *
     * gpInfo = อัตรา GP ที่ใช้จริงพร้อมเหตุผล, gpPromoActive = สินค้านี้ GP 0% เพราะช่วงฟรี,
     * gpState = สถานะค่า GP ของร้าน (ฟรีถึงเมื่อไร หลังจากนั้นเท่าไร),
     * vatInPriceRate / vatNote = VAT ในราคาที่ลูกค้าเห็นและข้อความอธิบายผลกับร้าน, mlmEnabled = ระบบค่าแนะนำเปิดอยู่ (ฟีเจอร์เฉพาะเว็บ)
     * pvValue = PV ต่อชิ้นที่ใช้จริง (แถว mlm_product_pv ถ้ามี)
     *
     * @return array<string, mixed>
     */
    private function pricingContext(?Product $product): array
    {
        $engine = app(PricingEngine::class);
        $store = \App\Models\VendorStore::currentFor((int) auth()->id());
        $subject = $product ?? (new Product)->forceFill([
            'seller_id' => auth()->id(),
            'store_id' => $store?->id,
        ]);

        try {
            $gpInfo = $engine->gpRateInfoForProduct($subject);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Seller product form: GP info unavailable', ['error' => $e->getMessage()]);
            $gpInfo = ['rate' => null, 'source' => 'unknown', 'label_th' => 'อัตรา GP ตามที่แพลตฟอร์มกำหนด', 'clamped' => false];
        }

        return [
            'gpInfo' => $gpInfo,
            'gpPromoActive' => PricingEngine::isFreeGpSource($gpInfo['source'] ?? null),
            'gpState' => $engine->gpStateForStore($store),
            // อัตรา VAT ที่รวมอยู่ในราคาที่ลูกค้าเห็น (ร้านไม่จด VAT = 0 → ไม่ขึ้นเรื่อง VAT ในราคา)
            'vatInPriceRate' => $engine->shopVatRate($store),
            'vatNote' => \App\Support\Shop\ShopVatNote::for($engine->shopVatRegistered($store)),
            'mlmEnabled' => $engine->mlmEnabled(),
            'pvValue' => $product !== null ? $engine->pvInfoForProduct($product)['pv'] : 0.0,
            // ราคาร้านที่ผู้ขายตั้งไว้ (ข้อมูลเก่าที่ยังไม่มี store_price → ใช้ price)
            'storePrice' => $product !== null ? $engine->storePriceOf($product) : null,
            'storeShipping' => [
                'flat_fee' => ShippingService::storeFlatFee($store),
                'flat_fee_is_custom' => (float) ($store?->shipping_fee ?? 0) > 0,
                'free_threshold' => ShippingService::storeFreeThreshold($store),
                'free_threshold_is_custom' => (float) ($store?->free_shipping_threshold ?? 0) > 0,
                'weight_custom' => ShippingService::hasCustomWeightRates($store),
                'weight_first_kg_fee' => $store?->weight_first_kg_fee !== null ? (float) $store->weight_first_kg_fee : null,
                'weight_extra_kg_fee' => $store?->weight_extra_kg_fee !== null ? (float) $store->weight_extra_kg_fee : null,
                'rider_enabled' => (bool) ($store?->rider_delivery_enabled ?? false),
            ],
        ];
    }

    private function incomingMain(Request $request, ?Product $product = null): ?\Illuminate\Http\UploadedFile
    {
        // ฟอร์มเว็บไม่เลื่อนรูปเพิ่มเติมขึ้นเป็นรูปหลัก แต่หน้าร้านโชว์รูปแรกแทนเมื่อไม่มีรูปหลัก
        $gallery = $product?->images()->exists() ? [] : ProductContentGuard::uploadedFiles($request->file('images'));

        return SellerProductService::incomingMain($request->file('main_image'), $gallery, $product);
    }

    /**
     * คำตอบเมื่อยังบันทึกไม่ได้ (หรือคำขอตรวจรูปอย่างเดียว) — null = บันทึกต่อได้
     *
     * @param  array<string, mixed>|null  $denied
     */
    private function photoBlocked(Request $request, ?array $denied): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse|null
    {
        if ($this->photoCheckOnly($request)) {
            return $this->photoCheckReply($denied);
        }
        if ($denied === null || ($denied['can_confirm'] && $this->photoConfirmed($request))) {
            return null;
        }

        return back()->withInput()->with('error', $denied['message'])->with('photo_can_confirm', $denied['can_confirm']);
    }

    /**
     * กฎตรวจราคา: store_price = ราคาร้านที่ผู้ขายกรอก · price = ชื่อช่องเดิม (ฟอร์ม/สคริปต์เก่า) ถือเป็นราคาร้าน
     *
     * 🐛 แก้ 2026-12-18: เพดานเท่ากับ API แอป (SellerProductService::MAX_PRICE) — ค่าเกิน decimal(10,2) ไม่กลายเป็น SQL error
     * ข้อ 7 (เจ้าของตัดสิน 2026-12-19): PV ที่ร้านตั้งเองไม่เกิน 10% ของราคาร้าน
     *
     * @return array<string, mixed>
     */
    private function priceRules(Request $request): array
    {
        $max = SellerProductService::MAX_PRICE;

        return [
            'store_price' => 'nullable|required_without:price|numeric|min:0|max:'.$max,
            'price' => 'nullable|required_without:store_price|numeric|min:0|max:'.$max,
            'pv_value' => SellerProductService::sellerPvRules($request->input('store_price', $request->input('price'))),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function priceMessages(): array
    {
        return [
            'store_price.required_without' => 'กรุณากรอกราคาร้าน',
            'store_price.numeric' => 'ราคาร้านต้องเป็นตัวเลข',
            'store_price.min' => 'ราคาร้านต้องไม่ติดลบ',
            'store_price.max' => 'ราคาร้านสูงเกินไป',
            'price.required_without' => 'กรุณากรอกราคาร้าน',
            'price.numeric' => 'ราคาต้องเป็นตัวเลข',
            'price.min' => 'ราคาต้องไม่ติดลบ',
            'price.max' => 'ราคาสูงเกินไป',
            'shipping_fee.max' => 'ค่าส่งชิ้นแรกต้องไม่เกิน ฿'.number_format(self::MAX_SHIPPING_FEE),
            'shipping_fee_additional.max' => 'ค่าส่งชิ้นถัดไปต้องไม่เกิน ฿'.number_format(self::MAX_SHIPPING_FEE),
            'shipping_fee_additional.min' => 'ค่าส่งชิ้นถัดไปต้องไม่ติดลบ',
            'shipping_weight_kg.max' => 'น้ำหนักจัดส่งมากเกินไป',
        ];
    }

    /**
     * ค่าส่งของสินค้าจากฟอร์ม (สร้าง/แก้ไข)
     *
     * ฟอร์ม V4 ปิด (disabled) ช่องของวิธีที่ไม่ได้เลือก เบราว์เซอร์จึงไม่ส่งมา:
     *   - ช่องของวิธีที่เลือก → ใช้ค่าที่ส่งมา (ว่าง = ล้างค่า)
     *   - ช่องที่ไม่ได้ส่งมา → สร้างใหม่ใช้ค่าว่าง / แก้ไขคงค่าเดิม (ไคลเอนต์อื่นที่ไม่ส่งช่องนี้ไม่ถูกล้าง)
     * products.shipping_fee เป็น NOT NULL DEFAULT 0 → ว่าง = 0
     *
     * @return array<string, mixed>
     */
    private function shippingFields(Request $request, ?Product $product): array
    {
        $method = $request->input('shipping_method') ?: ($product->shipping_method ?? 'store_default');
        $money = fn ($v) => is_numeric($v) ? round((float) $v, 2) : null;
        $keep = fn (string $field, string $column) => $request->exists($field)
            ? $money($request->input($field))
            : ($product?->{$column} !== null ? (float) $product->{$column} : null);

        $freeMinField = $method === 'weight_based' ? 'free_shipping_min_amount_weight' : 'free_shipping_min_amount';

        return [
            'shipping_method' => $method,
            'shipping_fee' => $keep('shipping_fee', 'shipping_fee') ?? 0,
            'shipping_fee_additional' => $keep('shipping_fee_additional', 'shipping_fee_additional'),
            'shipping_weight_kg' => $request->exists('shipping_weight_kg')
                ? (is_numeric($request->input('shipping_weight_kg')) ? round((float) $request->input('shipping_weight_kg'), 3) : null)
                : $product?->shipping_weight_kg,
            'free_shipping_min_amount' => $keep($freeMinField, 'free_shipping_min_amount'),
        ];
    }

    /**
     * เขียนอัตรา GP ที่แพลตฟอร์มคิดจริงลง products.commission_rate (ค่าแสดงผลเท่านั้น)
     *
     * ผู้ขายกำหนด GP เองไม่ได้ — อัตรามาจาก PricingEngine (admin_gp_rate → แคมเปญ → เดือนฟรีของร้านใหม่ → แพ็กเกจร้าน → ค่ากลาง)
     * อ่านไม่ได้ให้คงค่าเดิมไว้ (ไม่ทำให้การบันทึกสินค้าล้ม)
     */
    private function syncDisplayedGpRate(Product $product): void
    {
        try {
            $rate = app(PricingEngine::class)->gpRateForProduct($product);
            $product->forceFill(['commission_rate' => round($rate, 2)])->saveQuietly();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Seller product: sync displayed GP rate failed', [
                'product_id' => $product->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
