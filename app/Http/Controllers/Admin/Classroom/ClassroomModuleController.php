<?php

namespace App\Http\Controllers\Admin\Classroom;

use App\Http\Controllers\Controller;
use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * 📂 โมดูล (บท) ในคอร์ส — เพิ่ม · เปลี่ยนชื่อ · เลื่อนขึ้น/ลง · ลบ (บทเรียนในโมดูลยังอยู่ ย้ายไป "ไม่อยู่ในโมดูล")
 *
 * จัดการจากหน้าแก้ไขคอร์ส (admin.classroom.courses.edit) · error bag: module (เพิ่ม) · module_{id} (แก้)
 */
class ClassroomModuleController extends Controller
{
    public function store(Request $request, ClassroomCourse $course): RedirectResponse
    {
        $data = $this->validated($request, 'module');
        $data['course_id'] = $course->id;
        $data['sort_order'] = (int) $course->modules()->max('sort_order') + 1;

        ClassroomModule::create($data);

        return redirect()->route('admin.classroom.courses.edit', $course)->with('success', 'เพิ่มโมดูล "'.$data['title'].'" แล้ว');
    }

    public function update(Request $request, ClassroomModule $module): RedirectResponse
    {
        $module->update($this->validated($request, 'module_'.$module->id));

        return redirect()->route('admin.classroom.courses.edit', $module->course_id)->with('success', 'แก้ไขโมดูลเรียบร้อยแล้ว');
    }

    /**
     * เลื่อนโมดูลขึ้น/ลง — เรียงเลขลำดับใหม่ 1..N ทั้งคอร์ส
     */
    public function move(Request $request, ClassroomModule $module): RedirectResponse
    {
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';

        DB::transaction(function () use ($module, $direction) {
            $modules = ClassroomModule::query()->where('course_id', $module->course_id)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()->values();
            $index = $modules->search(fn (ClassroomModule $m) => (int) $m->id === (int) $module->id);
            $target = $direction === 'up' ? $index - 1 : $index + 1;
            if ($index === false || $target < 0 || $target >= $modules->count()) {
                return;
            }

            $ordered = $modules->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];
            foreach ($ordered as $position => $row) {
                if ((int) $row->sort_order !== $position + 1) {
                    $row->update(['sort_order' => $position + 1]);
                }
            }
        });

        return redirect()->route('admin.classroom.courses.edit', $module->course_id)->with('success', 'จัดลำดับโมดูลแล้ว');
    }

    public function destroy(ClassroomModule $module): RedirectResponse
    {
        $courseId = $module->course_id;
        $title = $module->title;

        DB::transaction(function () use ($module) {
            // FK เป็น nullOnDelete อยู่แล้ว — ตั้งเองอีกชั้นให้ชัด (บทเรียนไม่หาย)
            ClassroomLesson::query()->where('module_id', $module->id)->update(['module_id' => null]);
            $module->delete();
        });

        return redirect()->route('admin.classroom.courses.edit', $courseId)
            ->with('success', 'ลบโมดูล "'.$title.'" แล้ว — บทเรียนในโมดูลย้ายไปอยู่ "ไม่อยู่ในโมดูล"');
    }

    /**
     * @return array{title: string, description: string|null}
     */
    private function validated(Request $request, string $bag): array
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:1000',
        ], [
            'title.required' => 'กรุณากรอกชื่อโมดูล',
            'title.max' => 'ชื่อโมดูลยาวเกิน 200 ตัวอักษร',
            'description.max' => 'คำอธิบายโมดูลยาวเกิน 1,000 ตัวอักษร',
        ]);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->errorBag($bag);
        }

        return [
            'title' => trim((string) $request->input('title')),
            'description' => $request->filled('description') ? trim((string) $request->input('description')) : null,
        ];
    }
}
