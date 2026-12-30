<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\Sourcing\SourcedProduct;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\Seller\ProductVariantService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Official Shop Admin Controller
 *
 * จัดการสินค้าของระบบ (Official Shop) ใน Admin Panel
 * สินค้าที่สร้างจากที่นี่จะใช้ Official Seller ID พิเศษ
 * เพื่อแสดงในหน้า Official Shop Premium V3
 */
class OfficialShopAdminController extends Controller
{
    /**
     * 🪙 ราคา TPIX คงที่ (ว่าง = คิดจากราคาบาทตามราคาตลาดจริง) — ทศนิยมไม่เกิน 8 ตำแหน่ง (คอลัมน์ decimal 30,8)
     *
     * ❗ มีเฉพาะฟอร์ม Official Shop — ห้ามเพิ่มในฟอร์มผู้ขายทั่วไป (ผู้ขายตั้งราคาเหรียญต่ำแล้วซื้อเอง
     *    ได้เงินบาทเต็มจากแพลตฟอร์ม) · TpixPriceService::fixedPriceFor กรองซ้ำอีกชั้น
     */
    private const PRICE_TPIX_RULES = 'nullable|numeric|min:0|max:1000000000000|decimal:0,8';

    private const PRICE_TPIX_MESSAGES = [
        'price_tpix.numeric' => 'ราคา TPIX ต้องเป็นตัวเลข',
        'price_tpix.min' => 'ราคา TPIX ต้องไม่ติดลบ',
        'price_tpix.max' => 'ราคา TPIX สูงเกินไป',
        'price_tpix.decimal' => 'ราคา TPIX มีทศนิยมได้ไม่เกิน 8 ตำแหน่ง',
    ];

    protected ImageUploadService $imageUploadService;

    /**
     * Cache สำหรับ Official Seller
     */
    protected static ?User $officialSeller = null;

    public function __construct(ImageUploadService $imageUploadService)
    {
        $this->imageUploadService = $imageUploadService;
    }

    /**
     * ดึง Official Shop Seller ID
     */
    protected function getOfficialSellerId(): int
    {
        return $this->getOrCreateOfficialSeller()->id;
    }

    /**
     * สร้างหรือดึง Official Shop Seller
     */
    protected function getOrCreateOfficialSeller(): User
    {
        // ใช้ cache ถ้ามี
        if (self::$officialSeller !== null) {
            return self::$officialSeller;
        }

        $email = config('shop.official_shop.seller_email', 'official-shop@thaiprompt.com');

        // หา Official Seller จาก email
        $seller = User::where('email', $email)->first();

        if (! $seller) {
            // สร้าง Official Seller ใหม่ถ้าไม่มี
            $seller = User::create([
                'name' => config('shop.official_shop.name', 'Official Shop'),
                'email' => $email,
                'password' => Hash::make(Str::random(32)), // รหัสผ่านสุ่มปลอดภัย
                'role' => 'seller',
                'email_verified_at' => now(),
            ]);
        }

        self::$officialSeller = $seller;

        return $seller;
    }

    /**
     * บันทึก error ลง log แล้วคืนข้อความไทย (ไม่เปิดเผยข้อความ exception ดิบให้ผู้ใช้)
     */
    private function failMessage(\Throwable $e): string
    {
        // ข้อความไทยที่ผู้ใช้แก้เองได้ (เช่น รูปใหญ่เกินที่เปิดได้)
        if ($e instanceof \Illuminate\Validation\ValidationException) {
            return $e->getMessage();
        }

        \Illuminate\Support\Facades\Log::error('Official shop admin action failed', [
            'route' => request()->route()?->getName(),
            'error' => $e->getMessage(),
            'file' => $e->getFile().':'.$e->getLine(),
        ]);

        return 'เกิดข้อผิดพลาด ระบบยังไม่ได้บันทึกการเปลี่ยนแปลง กรุณาลองใหม่อีกครั้ง';
    }

    /**
     * จัดค่าราคา TPIX คงที่ก่อนบันทึก: ว่าง/0 = null (คิดจากราคาตลาด)
     * ฐานข้อมูลยังไม่มีคอลัมน์ (migration ยังไม่รัน) → ตัดทิ้ง ไม่ให้การบันทึกสินค้าทั้งชิ้นพัง
     *
     * @param  array<string, mixed>  $validated
     */
    private function normalizePriceTpix(array &$validated): void
    {
        if (! array_key_exists('price_tpix', $validated)) {
            return;
        }

        if (! \Illuminate\Support\Facades\Schema::hasColumn('products', 'price_tpix')) {
            unset($validated['price_tpix']);

            return;
        }

        $value = $validated['price_tpix'];
        $validated['price_tpix'] = is_numeric($value) && (float) $value > 0 ? $value : null;
    }

    /**
     * ตรวจสอบว่าเป็นสินค้า Official Shop หรือไม่
     */
    protected function isOfficialProduct(Product $product): bool
    {
        return $product->seller_id === $this->getOfficialSellerId();
    }

    /** แก้สี/ขนาดในฟอร์มได้ไหม — ของที่นำเข้าจาก Lazada ตัวเลือกมาจากต้นทางและอัปเดตเอง */
    private function editsOptions(Product $product): bool
    {
        return ! $product->isVariant() && ! SourcedProduct::where('product_id', $product->id)->exists();
    }

    /**
     * ตัวเลือกจากฟอร์ม · null = ฟอร์มไม่ได้ส่งมา หรือสินค้านี้แก้ตัวเลือกที่นี่ไม่ได้
     *
     * @return array{enabled: bool, options: array, rows: array<string, array<string, mixed>>}|null
     *
     * @throws ValidationException
     */
    private function optionsFrom(Request $request, ?Product $product): ?array
    {
        if (! $request->has('variants_json') || ($product && ! $this->editsOptions($product))) {
            return null;
        }

        return app(ProductVariantService::class)->parsePayload((string) $request->input('variants_json'), (float) $request->input('price'));
    }

    /**
     * บันทึกตัวเลือก แล้วให้ราคาและสต็อกของสินค้าหลักตรงกับแบบที่ขายอยู่เสมอ
     *
     * @throws ValidationException
     */
    private function saveOptions(Product $product, ?array $options): void
    {
        $variants = app(ProductVariantService::class);
        if ($options !== null) {
            $variants->sync($product, $options);
        } else {
            $variants->afterAdminSave($product);
        }
    }

    /**
     * แสดง Dashboard ของ Official Shop
     *
     * @return \Illuminate\View\View
     */
    public function dashboard()
    {
        $officialSellerId = $this->getOfficialSellerId();

        // สถิติสินค้า Official Shop
        $stats = [
            'total_products' => Product::where('seller_id', $officialSellerId)->mainRows()->count(),
            'active_products' => Product::where('seller_id', $officialSellerId)->mainRows()->where('is_active', true)->count(),
            'featured_products' => Product::where('seller_id', $officialSellerId)->mainRows()->where('is_featured', true)->count(),
            'out_of_stock' => Product::where('seller_id', $officialSellerId)->mainRows()->where('stock_status', 'out_of_stock')->count(),
            'total_views' => Product::where('seller_id', $officialSellerId)->sum('view_count'),
            'total_sales' => Product::where('seller_id', $officialSellerId)->sum('sales_count'),
        ];

        // สินค้าขายดี
        $topProducts = Product::where('seller_id', $officialSellerId)
            ->mainRows()
            ->with('category')
            ->orderBy('sales_count', 'desc')
            ->take(5)
            ->get();

        // สินค้าที่เพิ่มล่าสุด
        $recentProducts = Product::where('seller_id', $officialSellerId)
            ->mainRows()
            ->with('category')
            ->latest()
            ->take(5)
            ->get();

        // หมวดหมู่ที่มีสินค้า Official
        $categoriesWithProducts = ProductCategory::withCount(['products' => function ($q) use ($officialSellerId) {
            $q->where('seller_id', $officialSellerId)->mainRows()->where('is_active', true);
        }])
            ->having('products_count', '>', 0)
            ->orderBy('products_count', 'desc')
            ->take(10)
            ->get();

        return view('admin.official-shop.dashboard', compact(
            'stats',
            'topProducts',
            'recentProducts',
            'categoriesWithProducts'
        ));
    }

    /**
     * แสดงรายการสินค้า Official Shop
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $officialSellerId = $this->getOfficialSellerId();

        $query = Product::with(['category', 'images'])
            ->where('seller_id', $officialSellerId) // เฉพาะสินค้าของระบบ
            ->mainRows() // สินค้า 1 ชิ้น = 1 แถว · สีและขนาดอยู่ในหน้าของสินค้านั้น
            ->withCount('variants');

        // ค้นหา (รหัส SKU ของสี/ขนาด หาเจอสินค้าหลัก)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('variants', fn ($variant) => $variant->where('sku', $search));
            });
        }

        // กรองตามหมวดหมู่
        if ($request->filled('category')) {
            $query->where('category_id', $request->category);
        }

        // กรองตามสถานะ
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            } elseif ($request->status === 'featured') {
                $query->where('is_featured', true);
            }
        }

        // กรองตามสถานะสต็อก ("ใกล้หมด" คำนวณจากจำนวนเทียบเกณฑ์ — enum ไม่มี low_stock)
        if ($request->filled('stock_status')) {
            if ($request->stock_status === 'low_stock') {
                $query->lowStock();
            } else {
                $query->where('stock_status', $request->stock_status);
            }
        }

        // เรียงลำดับ (whitelist — ค่าแปลกเคยทำให้หน้า 500)
        $allowedSort = ['created_at', 'name', 'price', 'stock_quantity', 'sales_count', 'view_count'];
        $sortBy = in_array($request->get('sort_by'), $allowedSort, true) ? $request->get('sort_by') : 'created_at';
        $sortOrder = strtolower((string) $request->get('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $products = $query->paginate(20)->withQueryString();

        // หมวดหมู่สำหรับ filter
        $categories = ProductCategory::active()
            ->orderBy('name')
            ->get();

        // สถิติ
        $stats = [
            'total' => Product::where('seller_id', $officialSellerId)->mainRows()->count(),
            'active' => Product::where('seller_id', $officialSellerId)->mainRows()->where('is_active', true)->count(),
            'featured' => Product::where('seller_id', $officialSellerId)->mainRows()->where('is_featured', true)->count(),
            'out_of_stock' => Product::where('seller_id', $officialSellerId)->mainRows()->where('stock_status', 'out_of_stock')->count(),
        ];

        return view('admin.official-shop.products.index', compact(
            'products',
            'categories',
            'stats'
        ));
    }

    /**
     * แสดงฟอร์มสร้างสินค้าใหม่
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        $categories = ProductCategory::active()
            ->orderBy('name')
            ->get();

        $optionEditor = app(ProductVariantService::class)->editorState(null);

        return view('admin.official-shop.products.create', compact('categories', 'optionEditor'));
    }

    /**
     * บันทึกสินค้าใหม่
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:product_categories,id',
            'sku' => 'nullable|string|max:100|unique:products,sku',
            'description' => 'nullable|string',
            'short_description' => 'nullable|string|max:500',
            'price' => 'required|numeric|min:0',
            'compare_at_price' => 'nullable|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
            'low_stock_threshold' => 'nullable|integer|min:0',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'pv_value' => 'nullable|numeric|min:0',
            'customer_cashback' => 'nullable|numeric|min:0',
            'cashback_percentage' => 'nullable|numeric|min:0|max:100',
            'weight' => 'nullable|numeric|min:0',
            'brand' => 'nullable|string|max:100',
            'main_image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            // Coin purchase fields
            'price_coins' => 'nullable|numeric|min:0',
            'allow_coin_purchase' => 'nullable|boolean',
            // 🪙 ราคา TPIX คงที่ (ไม่บังคับ) — เฉพาะสินค้า Official Shop เท่านั้น
            'price_tpix' => self::PRICE_TPIX_RULES,
        ], self::PRICE_TPIX_MESSAGES);
        $this->normalizePriceTpix($validated);
        $options = $this->optionsFrom($request, null);

        DB::beginTransaction();

        try {
            // อัพโหลดรูปหลัก
            if ($request->hasFile('main_image')) {
                $validated['main_image_url'] = $this->imageUploadService->uploadImage(
                    $request->file('main_image'),
                    'products/official',
                    1200,
                    1200,
                    90
                );
            }

            // สร้าง slug
            $validated['slug'] = Str::slug($validated['name']);

            // ตรวจสอบ slug ซ้ำ
            $originalSlug = $validated['slug'];
            $counter = 1;
            while (Product::where('slug', $validated['slug'])->exists()) {
                $validated['slug'] = $originalSlug.'-'.$counter;
                $counter++;
            }

            // ⭐ IMPORTANT: ใช้ Official Seller ID สำหรับ Official Shop
            $validated['seller_id'] = $this->getOfficialSellerId();

            // ตั้งค่าเริ่มต้น
            $validated['is_active'] = $request->boolean('is_active', true);
            $validated['is_featured'] = $request->boolean('is_featured', false);
            $validated['is_hidden'] = $request->boolean('is_hidden', false);
            $validated['track_inventory'] = $request->boolean('track_inventory', true);
            $validated['allow_coin_purchase'] = $request->boolean('allow_coin_purchase', false);

            // คำนวณสถานะสต็อก — enum มีแค่ in_stock|out_of_stock|on_backorder ('low_stock' ทำให้ insert พัง)
            if ($validated['track_inventory']) {
                $stockQty = $validated['stock_quantity'] ?? 0;
                $validated['stock_status'] = $stockQty <= 0 ? 'out_of_stock' : 'in_stock';
            } else {
                $validated['stock_status'] = 'in_stock';
            }

            $validated['published_at'] = now();
            // ราคาที่แอดมินกรอก = ราคาที่ลูกค้าจ่าย (รวม VAT แล้ว ไม่มี GP) → ไม่มีราคาร้านแยก
            $validated['store_price'] = null;

            // สร้างสินค้า
            $product = Product::create($validated);
            $this->saveOptions($product, $options);

            // อัพโหลดรูปเพิ่มเติม
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $index => $image) {
                    $imageUrl = $this->imageUploadService->uploadImage(
                        $image,
                        'products/official',
                        1200,
                        1200,
                        90
                    );

                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_url' => $imageUrl,
                        'sort_order' => $index,
                    ]);
                }
            }

            DB::commit();

            return redirect()
                ->route('admin.official-shop.products.index')
                ->with('success', 'เพิ่มสินค้า Official Shop สำเร็จ: '.$product->name);

        } catch (ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->with('error', $this->failMessage($e));
        }
    }

    /**
     * แสดงรายละเอียดสินค้า
     *
     * @return \Illuminate\View\View
     */
    public function show(Product $product)
    {
        // ตรวจสอบว่าเป็นสินค้า Official Shop
        if (! $this->isOfficialProduct($product)) {
            abort(403, 'สินค้านี้ไม่ใช่สินค้าของ Official Shop');
        }

        if ($product->isVariant() && $product->parent_product_id) {
            // สี/ขนาดไม่มีหน้าของตัวเอง ดูรวมกันในสินค้าหลัก
            return redirect()->route('admin.official-shop.products.show', $product->parent_product_id);
        }

        $product->load(['category', 'images', 'approvedReviews.user']);

        $optionRows = Product::where('parent_product_id', $product->id)->orderBy('variant_sort')->orderBy('id')->get();

        return view('admin.official-shop.products.show', compact('product', 'optionRows'));
    }

    /**
     * แสดงฟอร์มแก้ไขสินค้า
     *
     * @return \Illuminate\View\View
     */
    public function edit(Product $product)
    {
        // ตรวจสอบว่าเป็นสินค้า Official Shop
        if (! $this->isOfficialProduct($product)) {
            abort(403, 'สินค้านี้ไม่ใช่สินค้าของ Official Shop');
        }

        $product->load('images');

        $categories = ProductCategory::active()
            ->orderBy('name')
            ->get();

        $optionEditor = $this->editsOptions($product) ? app(ProductVariantService::class)->editorState($product) : null;

        return view('admin.official-shop.products.edit', compact('product', 'categories', 'optionEditor'));
    }

    /**
     * อัพเดทสินค้า
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, Product $product)
    {
        // ตรวจสอบว่าเป็นสินค้า Official Shop
        if (! $this->isOfficialProduct($product)) {
            abort(403, 'สินค้านี้ไม่ใช่สินค้าของ Official Shop');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:product_categories,id',
            'sku' => 'nullable|string|max:100|unique:products,sku,'.$product->id,
            'description' => 'nullable|string',
            'short_description' => 'nullable|string|max:500',
            'price' => 'required|numeric|min:0',
            'compare_at_price' => 'nullable|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
            'low_stock_threshold' => 'nullable|integer|min:0',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'pv_value' => 'nullable|numeric|min:0',
            'customer_cashback' => 'nullable|numeric|min:0',
            'cashback_percentage' => 'nullable|numeric|min:0|max:100',
            'weight' => 'nullable|numeric|min:0',
            'brand' => 'nullable|string|max:100',
            'main_image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'delete_images' => 'nullable|array',
            // Coin purchase fields
            'price_coins' => 'nullable|numeric|min:0',
            'allow_coin_purchase' => 'nullable|boolean',
            // 🪙 ราคา TPIX คงที่ (ไม่บังคับ) — เฉพาะสินค้า Official Shop เท่านั้น
            'price_tpix' => self::PRICE_TPIX_RULES,
        ], self::PRICE_TPIX_MESSAGES);
        $this->normalizePriceTpix($validated);
        $options = $this->optionsFrom($request, $product);

        DB::beginTransaction();

        try {
            // อัพโหลดรูปหลักใหม่
            if ($request->hasFile('main_image')) {
                $validated['main_image_url'] = $this->imageUploadService->uploadImage(
                    $request->file('main_image'),
                    'products/official',
                    1200,
                    1200,
                    90
                );
                $oldMainImage = $product->getRawOriginal('main_image_url');
            }

            // อัพเดท slug ถ้าชื่อเปลี่ยน
            if ($product->name !== $validated['name']) {
                $validated['slug'] = Str::slug($validated['name']);

                // ตรวจสอบ slug ซ้ำ
                $originalSlug = $validated['slug'];
                $counter = 1;
                while (Product::where('slug', $validated['slug'])->where('id', '!=', $product->id)->exists()) {
                    $validated['slug'] = $originalSlug.'-'.$counter;
                    $counter++;
                }
            }

            // ตั้งค่า
            $validated['is_active'] = $request->boolean('is_active', true);
            $validated['is_featured'] = $request->boolean('is_featured', false);
            // แถวสี/ขนาดต้องซ่อนเสมอ ไม่งั้นจะโผล่เป็นสินค้าอีกชิ้นในร้าน
            $validated['is_hidden'] = $product->isVariant() || $request->boolean('is_hidden', false);
            $validated['track_inventory'] = $request->boolean('track_inventory', true);
            $validated['allow_coin_purchase'] = $request->boolean('allow_coin_purchase', false);

            // คำนวณสถานะสต็อก — enum มีแค่ in_stock|out_of_stock|on_backorder ('low_stock' ทำให้ update พัง)
            if ($validated['track_inventory']) {
                $stockQty = $validated['stock_quantity'] ?? 0;
                $validated['stock_status'] = $stockQty <= 0 ? 'out_of_stock' : 'in_stock';
            }

            // 🐛 (2026-12-25) ราคาที่แอดมินกรอก = ราคาที่ลูกค้าจ่าย (รวม VAT แล้ว ไม่มี GP) → ล้างราคาร้านที่ค้างจากการย้ายข้อมูล
            //    เดิมแก้แต่ price ส่วน store_price ค้างค่าเก่า → ตะกร้าคิดราคาเก่า และการซิงก์รายวันดึงราคากลับ
            $validated['store_price'] = null;

            // อัพเดทสินค้า
            $product->update($validated);
            $this->saveOptions($product, $options);

            // ลบรูปที่เลือก
            if ($request->filled('delete_images')) {
                foreach ($request->delete_images as $imageId) {
                    $image = ProductImage::find($imageId);
                    if ($image && $image->product_id === $product->id) {
                        Storage::disk('public')->delete(str_replace('/storage/', '', $image->image_url));
                        $image->delete();
                    }
                }
            }

            // อัพโหลดรูปเพิ่มเติม
            if ($request->hasFile('images')) {
                $maxSort = $product->images()->max('sort_order') ?? 0;

                foreach ($request->file('images') as $index => $image) {
                    $imageUrl = $this->imageUploadService->uploadImage(
                        $image,
                        'products/official',
                        1200,
                        1200,
                        90
                    );

                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_url' => $imageUrl,
                        'sort_order' => $maxSort + $index + 1,
                    ]);
                }
            }

            DB::commit();

            // ลบรูปเดิมหลังบันทึกสำเร็จ (ออเดอร์เก่ายังใช้รูปอยู่ = ไม่ลบ)
            app(\App\Services\Seller\SellerProductService::class)->deleteFileIfUnused($oldMainImage ?? null);

            return redirect()
                ->route('admin.official-shop.products.index')
                ->with('success', 'อัพเดทสินค้า Official Shop สำเร็จ: '.$product->name);

        } catch (ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->with('error', $this->failMessage($e));
        }
    }

    /**
     * ลบสินค้า
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Product $product)
    {
        // ตรวจสอบว่าเป็นสินค้า Official Shop
        if (! $this->isOfficialProduct($product)) {
            abort(403, 'สินค้านี้ไม่ใช่สินค้าของ Official Shop');
        }

        $productName = $product->name;

        DB::beginTransaction();

        try {
            // ลบรูปภาพ
            if ($product->main_image_url) {
                Storage::disk('public')->delete(str_replace('/storage/', '', $product->main_image_url));
            }

            foreach ($product->images as $image) {
                Storage::disk('public')->delete(str_replace('/storage/', '', $image->image_url));
                $image->delete();
            }

            // ลบสินค้า (Soft delete ถ้ามี)
            $product->delete();

            DB::commit();

            return redirect()
                ->route('admin.official-shop.products.index')
                ->with('success', 'ลบสินค้าสำเร็จ: '.$productName);

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', $this->failMessage($e));
        }
    }

    /**
     * Toggle สถานะ Active/Inactive
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function toggleActive(Product $product)
    {
        if (! $this->isOfficialProduct($product)) {
            abort(403, 'สินค้านี้ไม่ใช่สินค้าของ Official Shop');
        }

        $product->update(['is_active' => ! $product->is_active]);
        $this->saveOptions($product, null);

        $status = $product->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน';

        return back()->with('success', "{$status}สินค้า: {$product->name}");
    }

    /**
     * Toggle สถานะ Featured
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function toggleFeatured(Product $product)
    {
        if (! $this->isOfficialProduct($product)) {
            abort(403, 'สินค้านี้ไม่ใช่สินค้าของ Official Shop');
        }

        $product->update(['is_featured' => ! $product->is_featured]);

        $status = $product->is_featured ? 'เพิ่มเป็น' : 'นำออกจาก';

        return back()->with('success', "{$status}สินค้าแนะนำ: {$product->name}");
    }

    /**
     * Import สินค้าจากที่มีอยู่ให้เป็น Official Shop
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function importToOfficial(Request $request)
    {
        $request->validate([
            'product_ids' => 'required|array',
            'product_ids.*' => 'exists:products,id',
        ]);

        $officialSellerId = $this->getOfficialSellerId();
        $count = 0;

        foreach ($request->product_ids as $productId) {
            $product = Product::find($productId);

            // นำเข้าเฉพาะสินค้าที่ไม่ใช่ของ Official Shop
            if ($product && $product->seller_id !== $officialSellerId) {
                // ร้านทางการไม่มีราคาร้านแยก: คงราคาขายและราคาก่อนลดที่ลูกค้าเห็นอยู่ตอนนี้
                $product->update([
                    'compare_at_price' => $product->shown_compare_at_price,
                    'store_price' => null,
                    'seller_id' => $officialSellerId,
                ]);
                $count++;
            }
        }

        return back()->with('success', "นำเข้าสินค้าเป็น Official Shop สำเร็จ {$count} รายการ");
    }
}
