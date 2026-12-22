<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FortuneCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Fortune Categories Controller
 *
 * จัดการหมวดหมู่การทำนาย
 */
class FortuneCategoriesController extends Controller
{
    /**
     * แสดงรายการหมวดหมู่
     */
    public function index()
    {
        $categories = FortuneCategory::ordered()->paginate(15);

        return view('admin.fortune.categories.index', [
            'categories' => $categories,
            'pageTitle' => 'จัดการหมวดหมู่การทำนาย',
        ]);
    }

    /**
     * แสดงฟอร์มสร้างหมวดหมู่ใหม่
     */
    public function create()
    {
        return view('admin.fortune.categories.create', [
            'pageTitle' => 'เพิ่มหมวดหมู่การทำนาย',
        ]);
    }

    /**
     * บันทึกหมวดหมู่ใหม่
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => 'nullable|string|max:100|unique:fortune_categories,slug',
            'icon' => 'nullable|string|max:50',
            'color' => 'required|string|max:20',
            'description' => 'nullable|string',
            'prompt_context' => 'nullable|string',
            'example_questions' => 'nullable|string',
            'is_active' => 'boolean',
            'order' => 'required|integer|min:0',
        ]);

        // จัดการ checkbox (ถ้าไม่ส่งมา = false)
        $validated['is_active'] = $request->boolean('is_active');
        $validated['slug'] = $this->resolveSlug($validated['slug'] ?? null, $validated['name']);

        FortuneCategory::create($validated);

        return redirect()
            ->route('admin.fortune.categories.index')
            ->with('success', 'เพิ่มหมวดหมู่สำเร็จ');
    }

    /**
     * แสดงฟอร์มแก้ไขหมวดหมู่
     */
    public function edit(FortuneCategory $category)
    {
        return view('admin.fortune.categories.edit', [
            'category' => $category,
            'pageTitle' => 'แก้ไขหมวดหมู่การทำนาย',
        ]);
    }

    /**
     * อัพเดทหมวดหมู่
     */
    public function update(Request $request, FortuneCategory $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => 'nullable|string|max:100|unique:fortune_categories,slug,'.$category->id,
            'icon' => 'nullable|string|max:50',
            'color' => 'required|string|max:20',
            'description' => 'nullable|string',
            'prompt_context' => 'nullable|string',
            'example_questions' => 'nullable|string',
            'is_active' => 'boolean',
            'order' => 'required|integer|min:0',
        ]);

        // จัดการ checkbox (ถ้าไม่ส่งมา = false)
        $validated['is_active'] = $request->boolean('is_active');
        $validated['slug'] = $this->resolveSlug($validated['slug'] ?? null, $validated['name'], $category->id);

        $category->update($validated);

        return redirect()
            ->route('admin.fortune.categories.index')
            ->with('success', 'อัพเดทหมวดหมู่สำเร็จ');
    }

    /**
     * ลบหมวดหมู่
     */
    public function destroy(FortuneCategory $category)
    {
        $category->delete();

        return redirect()
            ->route('admin.fortune.categories.index')
            ->with('success', 'ลบหมวดหมู่สำเร็จ');
    }

    /**
     * slug ที่ผู้ใช้กรอก หรือสร้างจากชื่อให้ไม่ซ้ำ
     * (ชื่อไทยล้วนทำให้ Str::slug ได้ค่าว่าง/ซ้ำ แล้วชน unique index เป็น HTTP 500)
     */
    private function resolveSlug(?string $slug, string $name, ?int $ignoreId = null): string
    {
        if (filled($slug)) {
            return $slug;
        }

        $base = Str::limit(Str::slug($name) ?: 'category', 90, '');
        $candidate = $base;
        for ($n = 2; FortuneCategory::withTrashed()->where('slug', $candidate)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists(); $n++) {
            $candidate = $base.'-'.$n;
        }

        return $candidate;
    }
}
