<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SoftwareProduct;
use App\Models\SoftwareProductCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SoftwareProductManagementController extends Controller
{
    /**
     * Display a listing of products
     */
    public function index(Request $request)
    {
        $query = SoftwareProduct::with('category');

        // filled: ตัวเลือก "ทุกหมวดหมู่" ส่งค่าว่างมา ต้องไม่กลายเป็น category_id IS NULL
        if ($request->filled('category')) {
            $query->where('category_id', $request->category);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        $products = $query->orderBy('sort_order')->orderBy('name')->paginate(20)->withQueryString();
        $categories = SoftwareProductCategory::ordered()->get();

        // ตัวเลขสรุปนับทั้งระบบ ไม่ใช่เฉพาะหน้าปัจจุบัน
        $stats = [
            'total' => SoftwareProduct::count(),
            'active' => SoftwareProduct::where('is_active', true)->count(),
            'featured' => SoftwareProduct::where('is_featured', true)->count(),
            'customizable' => SoftwareProduct::where('is_customizable', true)->count(),
        ];

        return view('admin.software-products.index', compact('products', 'categories', 'stats'));
    }

    /**
     * Show the form for creating a new product
     */
    public function create()
    {
        $categories = SoftwareProductCategory::active()->ordered()->get();

        return view('admin.software-products.create', compact('categories'));
    }

    /**
     * Store a newly created product
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'nullable|exists:software_product_categories,id',
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|unique:software_products,slug',
            'short_description' => 'nullable|string',
            'description' => 'nullable|string',
            'features' => 'nullable|array',
            'base_price' => 'required|numeric|min:0',
            'price_label' => 'nullable|string|max:50',
            'currency' => 'nullable|string|max:10',
            'main_image_url' => 'nullable|string',
            'gallery_images' => 'nullable|array',
            'technical_specs' => 'nullable|array',
            'demo_url' => 'nullable|url',
            'documentation_url' => 'nullable|url',
            'is_customizable' => 'boolean',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'requires_consultation' => 'boolean',
            'estimated_delivery_days' => 'nullable|integer|min:0',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'tags' => 'nullable|array',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        // ชื่อภาษาไทยล้วนอาจได้ slug ว่าง → สุ่มให้ กันชนกับ unique
        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']) ?: 'software-'.Str::lower(Str::random(8));
        }

        $validated = $this->normalizeForm($request, $validated);
        $validated['currency'] = $validated['currency'] ?? 'THB';

        $product = SoftwareProduct::create($validated);

        return redirect()
            ->route('admin.software-products.show', $product)
            ->with('success', 'สร้างสินค้าเรียบร้อยแล้ว');
    }

    /**
     * Display the specified product
     */
    public function show(SoftwareProduct $softwareProduct)
    {
        $softwareProduct->load(['category', 'options.values', 'quotations']);

        return view('admin.software-products.show', compact('softwareProduct'));
    }

    /**
     * Show the form for editing the specified product
     */
    public function edit(SoftwareProduct $softwareProduct)
    {
        $categories = SoftwareProductCategory::ordered()->get();

        return view('admin.software-products.edit', compact('softwareProduct', 'categories'));
    }

    /**
     * Update the specified product
     */
    public function update(Request $request, SoftwareProduct $softwareProduct)
    {
        $validated = $request->validate([
            'category_id' => 'nullable|exists:software_product_categories,id',
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|unique:software_products,slug,'.$softwareProduct->id,
            'short_description' => 'nullable|string',
            'description' => 'nullable|string',
            'features' => 'nullable|array',
            'base_price' => 'required|numeric|min:0',
            'price_label' => 'nullable|string|max:50',
            'currency' => 'nullable|string|max:10',
            'main_image_url' => 'nullable|string',
            'gallery_images' => 'nullable|array',
            'technical_specs' => 'nullable|array',
            'demo_url' => 'nullable|url',
            'documentation_url' => 'nullable|url',
            'is_customizable' => 'boolean',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'requires_consultation' => 'boolean',
            'estimated_delivery_days' => 'nullable|integer|min:0',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'tags' => 'nullable|array',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        // เว้น slug ว่าง = ใช้ของเดิม
        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }
        $validated['currency'] = $validated['currency'] ?? $softwareProduct->currency;

        $softwareProduct->update($this->normalizeForm($request, $validated));

        return redirect()
            ->route('admin.software-products.show', $softwareProduct)
            ->with('success', 'อัพเดทสินค้าเรียบร้อยแล้ว');
    }

    /**
     * checkbox ที่ไม่ติ๊กและรายการที่ลบจนหมดจะไม่ถูกส่งมากับฟอร์ม — เติมค่าให้ครบ ไม่งั้นปิด/ล้างไม่ได้
     */
    private function normalizeForm(Request $request, array $data): array
    {
        foreach (['is_active', 'is_featured', 'is_customizable', 'requires_consultation'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        foreach (['features', 'gallery_images'] as $list) {
            $data[$list] = array_values(array_filter((array) $request->input($list, []), fn ($v) => filled($v)));
        }
        // คอลัมน์ sort_order ไม่รับ null
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    /**
     * Remove the specified product
     */
    public function destroy(SoftwareProduct $softwareProduct)
    {
        $softwareProduct->delete();

        return redirect()
            ->route('admin.software-products.index')
            ->with('success', 'ลบสินค้าเรียบร้อยแล้ว');
    }
}
