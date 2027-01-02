<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StoreLayoutSetting;
use App\Models\VendorStore;
use App\Models\VendorStoreOldSlug;
use App\Services\CashbackService;
use App\Services\Shop\StorefrontService;
use App\Services\ShippingService;
use App\Services\WalletService;
use Illuminate\Http\Request;

class VendorStoreController extends Controller
{
    /**
     * แสดงรายการร้านค้า vendor ทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        // สร้าง query สำหรับดึงข้อมูลร้านค้า
        $query = VendorStore::where('is_active', true)
            ->with(['owner', 'package']);

        // ค้นหาร้านค้า
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('store_name', 'like', "%{$search}%")
                    ->orWhere('store_description', 'like', "%{$search}%")
                    ->orWhere('store_slug', 'like', "%{$search}%");
            });
        }

        // เรียงลำดับ
        $sortBy = $request->get('sort', 'latest');
        switch ($sortBy) {
            case 'name':
                $query->orderBy('store_name', 'asc');
                break;
            case 'popular':
                $query->orderBy('total_orders', 'desc');
                break;
            case 'rating':
                $query->orderBy('rating_average', 'desc');
                break;
            default: // latest
                $query->orderBy('created_at', 'desc');
        }

        $stores = $query->paginate(12)->withQueryString();

        return view('vendor-store.index', compact('stores'));
    }

    /**
     * Display a vendor's public storefront
     */
    public function show(Request $request, string $slug)
    {
        $store = VendorStore::where('store_slug', $slug)
            ->where('is_active', true)
            ->with(['owner', 'package'])
            ->first();

        if ($store === null) {
            return $this->movedTo($request, $slug, 'store.show', fn (string $now) => ['slug' => $now]);
        }

        // ข้อมูลหน้าร้านทั้งหมดมาจาก StorefrontService (ใช้ร่วมกับหน้าตัวอย่างของผู้ขายและ API แอป)
        $storefront = app(StorefrontService::class);
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($store->user_id);
        $sections = $layoutSettings->getOrderedSections();

        $products = $storefront->listing($store, $request);
        $categories = $storefront->categories($store);
        $stats = $storefront->stats($store);
        $featuredProducts = in_array('featured_products', $sections, true)
            ? $storefront->featured($store, $layoutSettings)
            : collect();
        $coupons = in_array('coupons', $sections, true)
            ? $storefront->coupons($store)->map(fn ($c) => $storefront->couponCard($c))->all()
            : [];
        $reviews = ['stats' => ['average' => 0, 'total' => 0, 'distribution_percent' => []], 'items' => []];
        if (in_array('reviews', $sections, true)) {
            $raw = $storefront->reviews($store);
            $reviews = ['stats' => $raw['stats'], 'items' => $raw['items']->map(fn ($r) => $storefront->reviewCard($r))->all()];
        }
        $isFollowing = $storefront->isFollowing($store, $request->user()?->id);
        $contact = $storefront->contactLink($store, $layoutSettings);

        return view('vendor-store.show-custom', compact(
            'store', 'products', 'categories', 'stats', 'layoutSettings', 'featuredProducts',
            'coupons', 'reviews', 'isFollowing', 'contact'
        ));
    }

    /**
     * แสดงรายละเอียดสินค้าในบริบทของร้านค้า — ใช้ธีมร้านค้าทั้งหมด
     *
     * @param  string  $storeSlug  slug ของร้านค้า
     * @param  string  $productSlug  slug ของสินค้า
     * @return \Illuminate\View\View
     */
    public function showProduct(string $storeSlug, string $productSlug)
    {
        // ดึงข้อมูลร้านค้า
        $store = VendorStore::where('store_slug', $storeSlug)
            ->where('is_active', true)
            ->first();

        if ($store === null) {
            return $this->movedTo(request(), $storeSlug, 'store.product', fn (string $now) => ['storeSlug' => $now, 'productSlug' => $productSlug]);
        }

        // 🎨 แถวตัวเลือก (สี/ขนาด) ไม่มีหน้าของตัวเอง → ไปหน้าสินค้าหลัก
        $parent = Product::optionParentFor($productSlug);
        if ($parent && (int) $parent->seller_id === (int) $store->user_id) {
            return redirect()->route('store.product', ['storeSlug' => $store->store_slug, 'productSlug' => $parent->slug ?: $parent->id]);
        }

        // ดึงสินค้า — ต้องเป็นของร้านนี้เท่านั้น
        $product = Product::with([
            'category',
            'seller',
            'images',
            'variants',
            'approvedReviews.user',
        ])
            ->where('seller_id', $store->user_id)
            ->where(function ($query) use ($productSlug) {
                $query->where('slug', $productSlug);
                if (is_numeric($productSlug)) {
                    $query->orWhere('id', $productSlug);
                }
            })
            // 🐛 แก้ 2026-12-18: เดิมกรองแค่ seller_id → สินค้าปิดขาย/ซ่อน/ถูกบล็อก/ยังไม่เผยแพร่ เปิดจากลิงก์ตรงได้
            //   บุคคลทั่วไปได้ 404 · เจ้าของสินค้าและแอดมินยังดูตัวอย่างได้
            ->viewableBy(auth()->user())
            ->firstOrFail();

        // สินค้าลิงก์ร้านต้นทาง (Lazada) ใส่ตะกร้าไม่ได้ ปุ่มไปซื้อและตัวเลือกอยู่ที่หน้าสินค้ากลางหน้าเดียว
        if ($product->is_affiliate && $product->affiliate_url) {
            return redirect()->route('shop.show', $product->slug ?: $product->id);
        }

        // เพิ่ม view count
        $product->incrementViewCount();
        \App\Models\ProductView::note($product);

        // สินค้าที่เกี่ยวข้อง (จากร้านเดียวกัน)
        $relatedProducts = Product::with(['category', 'seller', 'images'])
            ->where('seller_id', $store->user_id)
            ->publicVisible()
            ->where('id', '!=', $product->id)
            ->when($product->category_id, function ($q) use ($product) {
                $q->where('category_id', $product->category_id);
            })
            ->take(8)
            ->get();

        // เช็คว่า user ซื้อสินค้านี้หรือยัง (สำหรับรีวิว)
        $hasPurchased = false;
        if (auth()->check()) {
            $hasPurchased = $product->orderItems()
                ->whereHas('order', function ($q) {
                    $q->where('user_id', auth()->id())
                        ->where('status', 'completed');
                })
                ->exists();
        }

        // คำนวณ Cashback
        $cashbackInfo = (new CashbackService(new WalletService))
            ->calculateProductCashback($product, $product->price, 1);

        // ข้อมูลค่าจัดส่ง
        $shippingInfo = (new ShippingService)->getShippingDisplayInfo($product);

        // ดึง layout settings ของร้าน
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($store->user_id);

        return view('vendor-store.product-show', compact(
            'store',
            'product',
            'relatedProducts',
            'hasPurchased',
            'cashbackInfo',
            'shippingInfo',
            'layoutSettings'
        ));
    }

    /**
     * ร้านแก้ชื่อแล้วได้ slug ใหม่ แต่ QR/ลิงก์ที่แจกไปก่อนยังถือของเดิม → พาไปที่อยู่ปัจจุบัน
     *
     * ใช้ 302 เพราะร้านเปลี่ยนชื่อกลับไปกลับมาได้ เบราว์เซอร์ที่จำ 301 ไว้จะวนลูป
     */
    private function movedTo(Request $request, string $old, string $route, \Closure $params)
    {
        $now = VendorStoreOldSlug::currentSlugFor($old);
        abort_if($now === null, 404);

        return redirect()->route($route, $params($now) + $request->query());
    }
}
