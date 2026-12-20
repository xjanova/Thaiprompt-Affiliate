<?php

namespace App\Http\Controllers\Admin\Classroom;

use App\Http\Controllers\Controller;
use App\Models\ClassroomBadge;
use App\Models\ClassroomCourse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 🏅 ตราสัญลักษณ์ห้องเรียน — รายการ (+ จำนวนผู้ได้รับ) · เพิ่ม · แก้ · เปิด/ปิด · ลบ
 *
 * กติกา (rule) มาจาก ClassroomBadge::RULES — ระบบตรวจให้อัตโนมัติหลังเรียน/สอบ
 * rule = course_completed ต้องเลือกหลักสูตร (course_id) · กติกาอื่นไม่ใช้ course_id
 * ⚠️ xp_reward = แต้มประสบการณ์ ไม่ใช่เงิน ไม่แลกเหรียญ/กระเป๋าเงิน
 */
class ClassroomBadgeController extends Controller
{
    public function index(): View
    {
        return view('admin.classroom.badges', [
            'badges' => ClassroomBadge::query()->ordered()->with('course:id,title')->withCount('awards')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.classroom.badge-form', [
            'badge' => new ClassroomBadge([
                'icon' => '🏅',
                'color' => 'amber',
                'rule' => ClassroomBadge::RULE_LESSONS,
                'threshold' => 1,
                'xp_reward' => 0,
                'is_active' => true,
                'sort_order' => (int) ClassroomBadge::query()->max('sort_order') + 1,
            ]),
            'courses' => $this->courseOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $badge = ClassroomBadge::create($this->validated($request));

        return redirect()->route('admin.classroom.badges.index')->with('success', 'เพิ่มตรา "'.$badge->name.'" แล้ว');
    }

    public function edit(ClassroomBadge $badge): View
    {
        return view('admin.classroom.badge-form', [
            'badge' => $badge,
            'courses' => $this->courseOptions(),
            'awardedCount' => $badge->awards()->count(),
        ]);
    }

    public function update(Request $request, ClassroomBadge $badge): RedirectResponse
    {
        $badge->update($this->validated($request, $badge));

        return redirect()->route('admin.classroom.badges.index')->with('success', 'แก้ไขตรา "'.$badge->name.'" แล้ว');
    }

    public function toggle(ClassroomBadge $badge): RedirectResponse
    {
        $badge->update(['is_active' => ! $badge->is_active]);

        return redirect()->route('admin.classroom.badges.index')
            ->with('success', $badge->is_active ? 'เปิดตรา "'.$badge->name.'" แล้ว' : 'ปิดตรา "'.$badge->name.'" แล้ว (ผู้ที่ได้ไปแล้วยังเก็บไว้ ไม่มีคนได้เพิ่ม)');
    }

    public function destroy(ClassroomBadge $badge): RedirectResponse
    {
        $name = $badge->name;
        $badge->delete(); // ตราที่ผู้ใช้ได้รับถูกลบตาม (cascade)

        return redirect()->route('admin.classroom.badges.index')->with('success', 'ลบตรา "'.$name.'" แล้ว');
    }

    /**
     * @return \Illuminate\Support\Collection<int, ClassroomCourse>
     */
    private function courseOptions()
    {
        return ClassroomCourse::query()->orderByRaw("CASE WHEN role = 'general' THEN 1 ELSE 0 END")->ordered()->get(['id', 'role', 'title']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?ClassroomBadge $badge = null): array
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('classroom_badges', 'key')->ignore($badge?->id)],
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'icon' => 'required|string|max:16',
            'color' => ['required', Rule::in(ClassroomBadge::COLORS)],
            'rule' => ['required', Rule::in(array_keys(ClassroomBadge::RULES))],
            'threshold' => ['nullable', 'required_unless:rule,'.ClassroomBadge::RULE_COURSE, 'integer', 'min:1', 'max:1000000'],
            'course_id' => ['nullable', 'required_if:rule,'.ClassroomBadge::RULE_COURSE, 'integer', 'exists:classroom_courses,id'],
            'xp_reward' => 'required|integer|min:0|max:1000',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'sometimes|boolean',
        ], [
            'key.required' => 'กรุณากรอกรหัสตรา',
            'key.regex' => 'รหัสตราใช้ได้เฉพาะ a-z ตัวเลข และขีด (-) เช่น first-course',
            'key.unique' => 'รหัสตรานี้มีอยู่แล้ว',
            'key.max' => 'รหัสตรายาวเกิน 60 ตัวอักษร',
            'name.required' => 'กรุณากรอกชื่อตรา',
            'name.max' => 'ชื่อตรายาวเกิน 100 ตัวอักษร',
            'description.max' => 'คำอธิบายยาวเกิน 255 ตัวอักษร',
            'icon.required' => 'กรุณาใส่ไอคอน (อีโมจิ)',
            'icon.max' => 'ไอคอนยาวเกิน 16 ตัวอักษร (ใส่อีโมจิ 1 ตัว)',
            'color.required' => 'กรุณาเลือกสี',
            'color.in' => 'สีไม่ถูกต้อง',
            'rule.required' => 'กรุณาเลือกกติกาการได้รับ',
            'rule.in' => 'กติกาไม่ถูกต้อง',
            'threshold.required_unless' => 'กรุณากรอกจำนวน (N)',
            'threshold.integer' => 'จำนวน (N) ต้องเป็นตัวเลข',
            'threshold.min' => 'จำนวน (N) ต้องอย่างน้อย 1',
            'threshold.max' => 'จำนวน (N) มากเกินไป',
            'course_id.required_if' => 'กติกา "เรียนจบหลักสูตรที่เลือก" ต้องเลือกหลักสูตร',
            'course_id.exists' => 'ไม่พบหลักสูตรที่เลือก',
            'course_id.integer' => 'ไม่พบหลักสูตรที่เลือก',
            'xp_reward.required' => 'กรุณากรอก XP (ใส่ 0 ได้)',
            'xp_reward.integer' => 'XP ต้องเป็นตัวเลข',
            'xp_reward.min' => 'XP ต้องไม่ติดลบ',
            'xp_reward.max' => 'XP ต้องไม่เกิน 1,000',
            'sort_order.integer' => 'ลำดับต้องเป็นตัวเลข',
            'sort_order.min' => 'ลำดับต้องไม่ติดลบ',
            'sort_order.max' => 'ลำดับต้องไม่เกิน 9,999',
        ]);

        $isCourseRule = $data['rule'] === ClassroomBadge::RULE_COURSE;

        return [
            'key' => $data['key'],
            'name' => trim($data['name']),
            'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
            'icon' => trim($data['icon']),
            'color' => $data['color'],
            'rule' => $data['rule'],
            // กติกาหลักสูตรเดียว = นับครั้งเดียว
            'threshold' => $isCourseRule ? 1 : (int) $data['threshold'],
            'course_id' => $isCourseRule ? (int) $data['course_id'] : null,
            'xp_reward' => (int) $data['xp_reward'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
