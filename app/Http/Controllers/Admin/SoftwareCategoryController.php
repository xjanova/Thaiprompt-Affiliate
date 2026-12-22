<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SoftwareProductCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SoftwareCategoryController extends Controller
{
    public function index()
    {
        $categories = SoftwareProductCategory::withCount('softwareProducts')
            ->ordered()
            ->paginate(20);

        return view('admin.software-categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.software-categories.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|unique:software_product_categories,slug',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:100',
            'image_url' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        // ชื่อภาษาไทยล้วนอาจได้ slug ว่าง → สุ่มให้ กันชนกับ unique
        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']) ?: 'category-'.Str::lower(Str::random(8));
        }
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        $category = SoftwareProductCategory::create($validated);

        return redirect()
            ->route('admin.software-categories.index')
            ->with('success', 'สร้างหมวดหมู่เรียบร้อยแล้ว');
    }

    public function edit(SoftwareProductCategory $softwareCategory)
    {
        return view('admin.software-categories.edit', compact('softwareCategory'));
    }

    public function update(Request $request, SoftwareProductCategory $softwareCategory)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|unique:software_product_categories,slug,'.$softwareCategory->id,
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:100',
            'image_url' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        // เว้น slug ว่าง = ใช้ของเดิม · checkbox ที่ไม่ติ๊กไม่ถูกส่งมา ต้องอ่านเอง ไม่งั้นปิดใช้งานไม่ได้
        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }
        $validated['is_active'] = $request->boolean('is_active');
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        $softwareCategory->update($validated);

        return redirect()
            ->route('admin.software-categories.index')
            ->with('success', 'อัพเดทหมวดหมู่เรียบร้อยแล้ว');
    }

    public function destroy(SoftwareProductCategory $softwareCategory)
    {
        if ($softwareCategory->softwareProducts()->count() > 0) {
            return back()->with('error', 'ไม่สามารถลบหมวดหมู่ที่มีสินค้าอยู่ได้');
        }

        $softwareCategory->delete();

        return redirect()
            ->route('admin.software-categories.index')
            ->with('success', 'ลบหมวดหมู่เรียบร้อยแล้ว');
    }
}
