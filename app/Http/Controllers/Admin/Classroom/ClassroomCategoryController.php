<?php

namespace App\Http\Controllers\Admin\Classroom;

use App\Http\Controllers\Controller;
use App\Models\ClassroomCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 🗂️ หมวดหลักสูตรห้องเรียน — รายการ · เพิ่ม · แก้ · ลบ
 *
 * - slug เว้นว่างได้ → สร้างจากชื่อ (ชื่อไทยล้วนที่แปลงเป็นอักษรอังกฤษไม่ได้ → สุ่ม cat-xxxxxxxx) · ห้ามซ้ำ
 * - ลบหมวด → คอร์สในหมวดกลายเป็น "ไม่มีหมวด" (FK nullOnDelete) คอร์สไม่หาย
 * error bag: category (เพิ่ม) · category_{id} (แก้)
 */
class ClassroomCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.classroom.categories', [
            'categories' => ClassroomCategory::query()->ordered()->withCount('courses')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, 'category');
        $category = ClassroomCategory::create($data);

        return redirect()->route('admin.classroom.categories.index')->with('success', 'เพิ่มหมวด "'.$category->name.'" แล้ว');
    }

    public function update(Request $request, ClassroomCategory $category): RedirectResponse
    {
        $category->update($this->validated($request, 'category_'.$category->id, $category));

        return redirect()->route('admin.classroom.categories.index')->with('success', 'แก้ไขหมวด "'.$category->name.'" แล้ว');
    }

    public function destroy(ClassroomCategory $category): RedirectResponse
    {
        $name = $category->name;
        $courses = $category->courses()->count();
        $category->delete();

        $message = 'ลบหมวด "'.$name.'" แล้ว';
        if ($courses > 0) {
            $message .= ' · หลักสูตร '.number_format($courses).' คอร์สในหมวดนี้กลายเป็น "ไม่มีหมวด"';
        }

        return redirect()->route('admin.classroom.categories.index')->with('success', $message);
    }

    /**
     * @return array{name: string, slug: string, icon: string|null, sort_order: int, is_active: bool, is_extra: bool}
     */
    private function validated(Request $request, string $bag, ?ClassroomCategory $category = null): array
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100',
            'slug' => [
                'nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('classroom_categories', 'slug')->ignore($category?->id),
            ],
            'icon' => 'nullable|string|max:16',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'sometimes|boolean',
            'is_extra' => 'sometimes|boolean',
        ], [
            'name.required' => 'กรุณากรอกชื่อหมวด',
            'name.max' => 'ชื่อหมวดยาวเกิน 100 ตัวอักษร',
            'slug.regex' => 'slug ใช้ได้เฉพาะ a-z ตัวเลข และขีด (-) เช่น online-selling',
            'slug.unique' => 'slug นี้มีหมวดอื่นใช้แล้ว',
            'slug.max' => 'slug ยาวเกิน 120 ตัวอักษร',
            'icon.max' => 'ไอคอนยาวเกิน 16 ตัวอักษร (ใส่อีโมจิ 1 ตัว)',
            'sort_order.integer' => 'ลำดับต้องเป็นตัวเลข',
            'sort_order.min' => 'ลำดับต้องไม่ติดลบ',
            'sort_order.max' => 'ลำดับต้องไม่เกิน 9,999',
        ]);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->errorBag($bag);
        }

        $name = trim((string) $request->input('name'));
        $slug = trim((string) $request->input('slug', ''));
        if ($slug === '') {
            $slug = $category?->slug ?? $this->uniqueSlug($name);
        }

        return [
            'name' => $name,
            'slug' => $slug,
            'icon' => $request->filled('icon') ? trim((string) $request->input('icon')) : null,
            'sort_order' => (int) $request->input('sort_order', 0),
            'is_active' => $request->boolean('is_active', true),
            'is_extra' => $request->boolean('is_extra', (bool) $category?->is_extra),
        ];
    }

    /**
     * slug จากชื่อ — ถ้าแปลงไม่ได้ (เช่นชื่อไทยล้วน) ใช้ cat-สุ่ม · ซ้ำแล้วต่อท้าย -2, -3, ...
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 100, '');
        $base = trim($base, '-');
        if ($base === '') {
            $base = 'cat-'.Str::lower(Str::random(8));
        }

        $slug = $base;
        $n = 2;
        while (ClassroomCategory::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
