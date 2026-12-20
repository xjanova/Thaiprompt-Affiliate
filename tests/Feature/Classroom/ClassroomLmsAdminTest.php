<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomBadge;
use App\Models\ClassroomCategory;
use App\Models\ClassroomCertificate;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomModule;
use App\Models\ClassroomQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * 🎓 หลังบ้านห้องเรียนแบบหลักสูตรครบชุด (2026-12-20) — ต้องใช้ MySQL
 *
 * - แอดมินสร้างหลักสูตรทั่วไป · บทบาทของคอร์สแก้ไม่ได้ · เปิดหลักสูตรทั่วไปไม่ปิดหลักสูตรทั่วไปอื่น
 * - โมดูล: เพิ่ม/เลื่อน/ลบ (บทเรียนไม่หาย) · บทเรียนบทความเก็บ youtube_id = '' · บทแบบฝึกหัด
 * - ข้อแบบฝึกหัดเลือกได้หลายข้อ (correct_indexes) แยกจากคลังข้อสอบท้ายคอร์ส
 * - ตรากติกา "เรียนจบหลักสูตรที่เลือก" ต้องเลือกหลักสูตร · หมวด slug ไทยล้วน · ลบคอร์สตามกติกา
 * - หน้าผู้เรียน/ใบประกาศ · สมาชิกทั่วไปเข้าไม่ได้
 */
#[Group('classroom')]
class ClassroomLmsAdminTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->resetClassroom();
        $this->freezeClock();
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function makeCategory(string $slug = 'test-cat'): ClassroomCategory
    {
        return ClassroomCategory::create(['name' => 'หมวดทดสอบ '.$slug, 'slug' => $slug, 'icon' => '🧪', 'sort_order' => 99, 'is_active' => true]);
    }

    /**
     * ค่าฟอร์มแก้ไขหลักสูตรทั่วไป (ไม่มีรุ่นกติกา/คะแนนความประพฤติ)
     *
     * @return array<string, mixed>
     */
    private function generalCourseForm(ClassroomCourse $course, array $overrides = []): array
    {
        return array_merge([
            'title' => $course->title,
            'description' => $course->description,
            'question_count' => 5,
            'pass_score' => 3,
            'retry_cooldown_seconds' => 0,
            'is_active' => 1,
        ], $overrides);
    }

    // =====================================================
    // หลักสูตร
    // =====================================================

    public function test_admin_creates_general_course_and_role_stays_fixed(): void
    {
        $admin = $this->admin();
        $category = $this->makeCategory();

        $this->actingAs($admin)->get(route('admin.classroom.courses.create'))->assertOk()->assertSee('สร้างหลักสูตรใหม่');

        $response = $this->actingAs($admin)->post(route('admin.classroom.courses.store'), [
            'title' => 'ถ่ายรูปสินค้าด้วยมือถือ',
            'description' => 'หลักสูตรทดสอบ',
            'category_id' => $category->id,
            'level' => 'intermediate',
            'cover_url' => 'https://example.com/cover.jpg',
            'xp_reward' => 80,
            'certificate_enabled' => 1,
            'is_featured' => 1,
            'is_active' => 1,
        ]);

        $course = ClassroomCourse::query()->where('title', 'ถ่ายรูปสินค้าด้วยมือถือ')->firstOrFail();
        $response->assertRedirect(route('admin.classroom.courses.edit', $course));
        $this->assertSame(ClassroomCourse::ROLE_GENERAL, $course->role);
        $this->assertSame($category->id, (int) $course->category_id);
        $this->assertSame('intermediate', $course->level);
        $this->assertSame(80, (int) $course->xp_reward);
        $this->assertTrue($course->certificate_enabled);
        $this->assertTrue($course->is_featured);
        $this->assertTrue($course->is_active);

        // ปกต้องเป็นลิงก์ http/https เท่านั้น · ระดับต้องอยู่ในรายการ
        $this->actingAs($admin)->post(route('admin.classroom.courses.store'), [
            'title' => 'ปกผิด',
            'cover_url' => 'javascript:alert(1)',
            'level' => 'expert',
            'xp_reward' => 5000,
        ])->assertSessionHasErrors(['cover_url', 'level', 'xp_reward']);
        $this->assertFalse(ClassroomCourse::query()->where('title', 'ปกผิด')->exists());

        // แก้ไข: ส่ง role มาก็ไม่เปลี่ยน · เปิดหลักสูตรทั่วไปไม่ปิดหลักสูตรทั่วไปอื่น
        $other = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'หลักสูตรอื่น', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.classroom.courses.edit', $course))->assertOk()->assertSee('ลบหลักสูตรนี้');

        $this->actingAs($admin)->put(route('admin.classroom.courses.update', $course), $this->generalCourseForm($course, [
            'role' => 'seller',
            'title' => 'ถ่ายรูปสินค้า (ปรับปรุง)',
            'category_id' => '',
            'level' => 'advanced',
            'certificate_enabled' => 0,
            'is_featured' => 0,
        ]))->assertRedirect(route('admin.classroom.courses.edit', $course))->assertSessionHas('success');

        $course->refresh();
        $this->assertSame(ClassroomCourse::ROLE_GENERAL, $course->role);
        $this->assertSame('ถ่ายรูปสินค้า (ปรับปรุง)', $course->title);
        $this->assertNull($course->category_id);
        $this->assertSame('advanced', $course->level);
        $this->assertFalse($course->certificate_enabled);
        $this->assertFalse($course->is_featured);
        $this->assertTrue($course->is_active);
        $this->assertTrue($other->fresh()->is_active, 'หลักสูตรทั่วไปเปิดพร้อมกันได้หลายคอร์ส');

        // หน้ารวมแสดงหลักสูตรทั่วไป + ปุ่มสร้าง
        $this->actingAs($admin)->get(route('admin.classroom.index'))->assertOk()
            ->assertSee('ถ่ายรูปสินค้า (ปรับปรุง)')
            ->assertSee('หลักสูตรอื่น')
            ->assertSee('สร้างหลักสูตรใหม่');
    }

    public function test_role_course_cannot_be_deleted_and_general_course_with_certificate_is_kept(): void
    {
        $admin = $this->admin();
        $role = $this->makeCourse('seller');

        $this->actingAs($admin)->delete(route('admin.classroom.courses.destroy', $role))
            ->assertRedirect(route('admin.classroom.courses.edit', $role))
            ->assertSessionHas('error');
        $this->assertNotNull($role->fresh());

        $issued = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'ออกใบแล้ว']);
        $learner = User::factory()->create();
        ClassroomCertificate::create([
            'user_id' => $learner->id,
            'course_id' => $issued->id,
            'code' => ClassroomCertificate::newCode(),
            'recipient_name' => $learner->name,
            'course_title' => $issued->title,
            'issued_at' => now(),
        ]);
        $this->actingAs($admin)->delete(route('admin.classroom.courses.destroy', $issued))->assertSessionHas('error');
        $this->assertNotNull($issued->fresh());

        $empty = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'ลบได้']);
        $this->makeLesson($empty);
        $this->actingAs($admin)->delete(route('admin.classroom.courses.destroy', $empty))
            ->assertRedirect(route('admin.classroom.index'))
            ->assertSessionHas('success');
        $this->assertNull($empty->fresh());
        $this->assertSame(0, ClassroomLesson::query()->where('course_id', $empty->id)->count());

        // คอร์สอบรมตามบทบาทยังแก้ได้ตามเดิม และเปิดได้ทีละ 1 คอร์สต่อบทบาท
        $oldRider = $this->makeCourse('rider', ['title' => 'ไรเดอร์เก่า']);
        $newRider = $this->makeCourse('rider', ['title' => 'ไรเดอร์ใหม่', 'is_active' => false]);
        $this->actingAs($admin)->put(route('admin.classroom.courses.update', $newRider), [
            'title' => 'ไรเดอร์ใหม่',
            'rules_version' => '2026-12',
            'question_count' => 4,
            'pass_score' => 3,
            'points_reward' => 10,
            'retry_cooldown_seconds' => 60,
            'is_active' => 1,
        ])->assertRedirect();
        $this->assertTrue($newRider->fresh()->is_active);
        $this->assertFalse($oldRider->fresh()->is_active);
        $this->assertSame('rider', $newRider->fresh()->role);
    }

    // =====================================================
    // โมดูล + บทเรียน
    // =====================================================

    public function test_admin_manages_modules_and_article_and_exercise_lessons(): void
    {
        $admin = $this->admin();
        $course = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'หลักสูตรโมดูล']);
        $otherCourse = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'หลักสูตรอื่น']);
        $foreignModule = ClassroomModule::create(['course_id' => $otherCourse->id, 'title' => 'โมดูลคอร์สอื่น', 'sort_order' => 1]);

        $this->actingAs($admin)->post(route('admin.classroom.modules.store', $course), ['title' => 'บทที่ 1 พื้นฐาน'])
            ->assertRedirect(route('admin.classroom.courses.edit', $course));
        $this->actingAs($admin)->post(route('admin.classroom.modules.store', $course), ['title' => 'บทที่ 2 ขั้นสูง'])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.classroom.modules.store', $course), ['title' => ''])
            ->assertSessionHasErrorsIn('module', ['title']);

        $first = ClassroomModule::query()->where('course_id', $course->id)->where('title', 'บทที่ 1 พื้นฐาน')->firstOrFail();
        $second = ClassroomModule::query()->where('course_id', $course->id)->where('title', 'บทที่ 2 ขั้นสูง')->firstOrFail();

        // บทความ → youtube_id ว่าง · เนื้อหา Markdown · เวลาอ่านขั้นต่ำ
        $this->actingAs($admin)->post(route('admin.classroom.lessons.store', $course), [
            'title' => 'อ่านก่อนเริ่ม',
            'type' => 'article',
            'module_id' => $first->id,
            'summary' => 'ภาพรวมหลักสูตร',
            'content' => "## ยินดีต้อนรับ\n\nเนื้อหา **บทความ**",
            'min_read_seconds' => 90,
            'xp_reward' => 15,
        ])->assertRedirect(route('admin.classroom.courses.edit', $course));

        $article = ClassroomLesson::query()->where('course_id', $course->id)->where('title', 'อ่านก่อนเริ่ม')->firstOrFail();
        $this->assertSame('article', $article->type);
        $this->assertSame('', $article->youtube_id);
        $this->assertSame(0, (int) $article->duration_seconds);
        $this->assertSame(90, (int) $article->min_read_seconds);
        $this->assertSame(15, (int) $article->xp_reward);
        $this->assertSame($first->id, (int) $article->module_id);
        $this->assertStringContainsString('ยินดีต้อนรับ', (string) $article->content);

        // บทความไม่มีเนื้อหา · โมดูลของคอร์สอื่น → ไม่ผ่าน (error bag lesson)
        $this->actingAs($admin)->post(route('admin.classroom.lessons.store', $course), [
            'title' => 'บทความว่าง',
            'type' => 'article',
            'module_id' => $foreignModule->id,
            'content' => '',
        ])->assertSessionHasErrorsIn('lesson', ['content', 'module_id']);

        // แบบฝึกหัด → เกณฑ์ผ่าน 1–100
        $this->actingAs($admin)->post(route('admin.classroom.lessons.store', $course), [
            'title' => 'แบบฝึกหัดท้ายบท',
            'type' => 'exercise',
            'module_id' => $second->id,
            'pass_percent' => 150,
        ])->assertSessionHasErrorsIn('lesson', ['pass_percent']);

        $this->actingAs($admin)->post(route('admin.classroom.lessons.store', $course), [
            'title' => 'แบบฝึกหัดท้ายบท',
            'type' => 'exercise',
            'module_id' => $second->id,
            'pass_percent' => 70,
        ])->assertRedirect(route('admin.classroom.courses.edit', $course));

        $exercise = ClassroomLesson::query()->where('course_id', $course->id)->where('title', 'แบบฝึกหัดท้ายบท')->firstOrFail();
        $this->assertSame('exercise', $exercise->type);
        $this->assertSame('', $exercise->youtube_id);
        $this->assertSame(70, (int) $exercise->pass_percent);

        // แก้บทความเป็นวิดีโอ (ส่ง type ใหม่)
        $this->actingAs($admin)->put(route('admin.classroom.lessons.update', $article), [
            'title' => 'อ่านก่อนเริ่ม (วิดีโอ)',
            'type' => 'video',
            'module_id' => $first->id,
            'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'duration' => '2:00',
        ])->assertRedirect(route('admin.classroom.courses.edit', $course));
        $article->refresh();
        $this->assertSame('video', $article->type);
        $this->assertSame('dQw4w9WgXcQ', $article->youtube_id);
        $this->assertSame(120, (int) $article->duration_seconds);

        // หน้าแก้ไขแสดงโมดูล + ลิงก์จัดการข้อแบบฝึกหัด
        $this->actingAs($admin)->get(route('admin.classroom.courses.edit', $course))->assertOk()
            ->assertSee('บทที่ 1 พื้นฐาน')
            ->assertSee('บทที่ 2 ขั้นสูง')
            ->assertSee('จัดการข้อแบบฝึกหัด')
            ->assertSee(route('admin.classroom.questions.index', [$course, 'lesson' => $exercise->id]), false);

        // เลื่อนโมดูลที่ 2 ขึ้น · เปลี่ยนชื่อ
        $this->actingAs($admin)->post(route('admin.classroom.modules.move', $second), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(
            [$second->id, $first->id],
            ClassroomModule::query()->where('course_id', $course->id)->orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all()
        );
        $this->actingAs($admin)->put(route('admin.classroom.modules.update', $first), ['title' => 'บทนำ'])->assertRedirect();
        $this->assertSame('บทนำ', $first->fresh()->title);

        // ลบโมดูล → บทเรียนยังอยู่ (ไม่อยู่ในโมดูล)
        $this->actingAs($admin)->delete(route('admin.classroom.modules.destroy', $first))->assertRedirect(route('admin.classroom.courses.edit', $course));
        $this->assertNull($first->fresh());
        $this->assertNotNull($article->fresh());
        $this->assertNull($article->fresh()->module_id);

        // ฟอร์มเดิม (ไม่ส่ง type) ยังได้บทวิดีโอเหมือนเดิม
        $this->actingAs($admin)->post(route('admin.classroom.lessons.store', $course), [
            'title' => 'วิดีโอแบบฟอร์มเดิม',
            'youtube_url' => 'dQw4w9WgXcQ',
            'duration' => '1:00',
        ])->assertRedirect();
        $this->assertSame('video', ClassroomLesson::query()->where('title', 'วิดีโอแบบฟอร์มเดิม')->value('type'));
    }

    // =====================================================
    // ข้อสอบ + ข้อแบบฝึกหัด
    // =====================================================

    public function test_exercise_questions_support_multiple_choice_and_stay_out_of_exam_bank(): void
    {
        $admin = $this->admin();
        $course = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'หลักสูตรแบบฝึกหัด']);
        $video = $this->makeLesson($course);
        $exercise = $this->makeLesson($course, 0, ['title' => 'ฝึกท้ายบท', 'type' => 'exercise', 'youtube_id' => '', 'pass_percent' => 60]);
        $otherCourse = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'คอร์สอื่น']);
        $foreignExercise = $this->makeLesson($otherCourse, 0, ['type' => 'exercise', 'youtube_id' => '']);

        // ข้อสอบท้ายคอร์ส (ฟอร์มเดิม)
        $this->actingAs($admin)->post(route('admin.classroom.questions.store', $course), [
            'question' => 'ข้อสอบท้ายคอร์สข้อหนึ่ง',
            'choices' => ['ก', 'ข'],
            'correct_index' => 0,
        ])->assertRedirect(route('admin.classroom.questions.index', $course));

        // ข้อแบบฝึกหัดเลือกได้หลายข้อ — ช่องว่างถูกตัด ตำแหน่งที่ถูกเลื่อนตาม
        $this->actingAs($admin)->get(route('admin.classroom.questions.create', [$course, 'lesson' => $exercise->id]))->assertOk()->assertSee('เพิ่มข้อแบบฝึกหัด');
        $this->actingAs($admin)->post(route('admin.classroom.questions.store', $course), [
            'lesson_id' => $exercise->id,
            'type' => 'multiple',
            'question' => 'ข้อแบบฝึกหัดเลือกหลายข้อ',
            'choices' => ['ถูกหนึ่ง', '', 'ผิด', 'ถูกสอง'],
            'correct_indexes' => [0, 3],
            'explanation' => 'ถูกสองข้อ',
        ])->assertRedirect(route('admin.classroom.questions.index', [$course, 'lesson' => $exercise->id]));

        $multi = ClassroomQuestion::query()->where('question', 'ข้อแบบฝึกหัดเลือกหลายข้อ')->firstOrFail();
        $this->assertSame($exercise->id, (int) $multi->lesson_id);
        $this->assertSame($course->id, (int) $multi->course_id);
        $this->assertSame('multiple', $multi->type);
        $this->assertSame(['ถูกหนึ่ง', 'ผิด', 'ถูกสอง'], $multi->choiceList());
        $this->assertSame([0, 2], $multi->correctIndexes());
        $this->assertSame(0, (int) $multi->correct_index);
        $this->assertTrue($multi->isUsable());

        // ถูก/ผิด ใช้ตัวเลือกคงที่ (ไม่สนช่องตัวเลือกที่ส่งมา)
        $this->actingAs($admin)->post(route('admin.classroom.questions.store', $course), [
            'lesson_id' => $exercise->id,
            'type' => 'true_false',
            'question' => 'ข้อแบบฝึกหัดถูกผิด',
            'choices' => ['อะไรก็ได้'],
            'correct_index' => 1,
        ])->assertRedirect();
        $tf = ClassroomQuestion::query()->where('question', 'ข้อแบบฝึกหัดถูกผิด')->firstOrFail();
        $this->assertSame(ClassroomQuestion::TRUE_FALSE_CHOICES, $tf->choiceList());
        $this->assertSame(1, (int) $tf->correct_index);

        // เลือกหลายข้อแต่ไม่ติ๊กคำตอบ → ไม่ผ่าน
        $this->actingAs($admin)->post(route('admin.classroom.questions.store', $course), [
            'lesson_id' => $exercise->id,
            'type' => 'multiple',
            'question' => 'ไม่มีคำตอบ',
            'choices' => ['ก', 'ข'],
        ])->assertSessionHasErrors(['correct_indexes']);

        // บทที่ไม่ใช่แบบฝึกหัด / บทของคอร์สอื่น → 404
        $this->actingAs($admin)->post(route('admin.classroom.questions.store', $course), [
            'lesson_id' => $foreignExercise->id,
            'question' => 'ข้ามคอร์ส',
            'choices' => ['ก', 'ข'],
            'correct_index' => 0,
        ])->assertNotFound();
        $this->actingAs($admin)->get(route('admin.classroom.questions.index', [$course, 'lesson' => $video->id]))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.classroom.questions.index', [$course, 'lesson' => $foreignExercise->id]))->assertNotFound();
        $this->assertFalse(ClassroomQuestion::query()->where('question', 'ข้ามคอร์ส')->exists());

        // คลังข้อสอบท้ายคอร์สไม่มีข้อแบบฝึกหัด · หน้าแบบฝึกหัดไม่มีข้อสอบท้ายคอร์ส
        $this->actingAs($admin)->get(route('admin.classroom.questions.index', $course))->assertOk()
            ->assertSee('ข้อสอบท้ายคอร์สข้อหนึ่ง')
            ->assertDontSee('ข้อแบบฝึกหัดเลือกหลายข้อ')
            ->assertDontSee('ข้อแบบฝึกหัดถูกผิด');
        $this->actingAs($admin)->get(route('admin.classroom.questions.index', [$course, 'lesson' => $exercise->id]))->assertOk()
            ->assertSee('ข้อแบบฝึกหัดเลือกหลายข้อ')
            ->assertSee('ข้อแบบฝึกหัดถูกผิด')
            ->assertDontSee('ข้อสอบท้ายคอร์สข้อหนึ่ง');

        // แก้ไขข้อแบบฝึกหัด → กลับหน้าแบบฝึกหัดของบทเดิม lesson_id ไม่เปลี่ยน
        $this->actingAs($admin)->get(route('admin.classroom.questions.edit', $multi))->assertOk();
        $this->actingAs($admin)->put(route('admin.classroom.questions.update', $multi), [
            'type' => 'multiple',
            'question' => 'ข้อแบบฝึกหัดเลือกหลายข้อ (แก้)',
            'choices' => ['ก', 'ข', 'ค'],
            'correct_indexes' => [1, 2],
        ])->assertRedirect(route('admin.classroom.questions.index', [$course, 'lesson' => $exercise->id]));
        $multi->refresh();
        $this->assertSame($exercise->id, (int) $multi->lesson_id);
        $this->assertSame([1, 2], $multi->correctIndexes());
        $this->assertSame(1, (int) $multi->correct_index);

        // บทแบบฝึกหัดที่มีข้อแล้ว เปลี่ยนเป็นชนิดอื่นไม่ได้
        $this->actingAs($admin)->put(route('admin.classroom.lessons.update', $exercise), [
            'title' => 'ฝึกท้ายบท',
            'type' => 'article',
            'content' => 'เนื้อหา',
        ])->assertSessionHasErrorsIn('lesson_'.$exercise->id, ['type']);
        $this->assertSame('exercise', $exercise->fresh()->type);

        // โมเดล: ข้อสอบท้ายคอร์สมีแค่ข้อที่ lesson_id = null
        $this->assertSame(1, $course->examQuestions()->count());
    }

    // =====================================================
    // หมวด + ตราสัญลักษณ์
    // =====================================================

    public function test_categories_get_unique_slug_even_for_thai_names_and_delete_keeps_courses(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.classroom.categories.index'))->assertOk();

        $this->actingAs($admin)->post(route('admin.classroom.categories.store'), [
            'name' => 'ขายของ',
            'slug' => '',
            'icon' => '🛍️',
            'sort_order' => 10,
            'is_active' => 1,
        ])->assertRedirect(route('admin.classroom.categories.index'));

        $category = ClassroomCategory::query()->where('name', 'ขายของ')->firstOrFail();
        $this->assertNotSame('', $category->slug);
        $this->assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $category->slug);

        // slug ซ้ำ · รูปแบบผิด
        $this->actingAs($admin)->post(route('admin.classroom.categories.store'), [
            'name' => 'ซ้ำ',
            'slug' => $category->slug,
        ])->assertSessionHasErrorsIn('category', ['slug']);
        $this->actingAs($admin)->post(route('admin.classroom.categories.store'), [
            'name' => 'รูปแบบผิด',
            'slug' => 'Has Space',
        ])->assertSessionHasErrorsIn('category', ['slug']);

        $this->actingAs($admin)->put(route('admin.classroom.categories.update', $category), [
            'name' => 'ขายของออนไลน์',
            'slug' => 'sell-online-test',
            'sort_order' => 3,
            'is_active' => 0,
        ])->assertRedirect(route('admin.classroom.categories.index'));
        $category->refresh();
        $this->assertSame('sell-online-test', $category->slug);
        $this->assertFalse($category->is_active);

        $course = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['category_id' => $category->id]);
        $this->actingAs($admin)->delete(route('admin.classroom.categories.destroy', $category))->assertRedirect(route('admin.classroom.categories.index'));
        $this->assertNull($category->fresh());
        $this->assertNotNull($course->fresh());
        $this->assertNull($course->fresh()->category_id);
    }

    public function test_badge_with_course_completed_rule_requires_course(): void
    {
        $admin = $this->admin();
        $course = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'หลักสูตรมีตรา']);

        $this->actingAs($admin)->get(route('admin.classroom.badges.create'))->assertOk();

        $form = [
            'key' => 'test-finish-course',
            'name' => 'จบหลักสูตรทดสอบ',
            'description' => 'เรียนจบหลักสูตรทดสอบ',
            'icon' => '🎯',
            'color' => 'teal',
            'rule' => ClassroomBadge::RULE_COURSE,
            'threshold' => 5,
            'xp_reward' => 25,
            'sort_order' => 50,
            'is_active' => 1,
        ];

        $this->actingAs($admin)->post(route('admin.classroom.badges.store'), $form)->assertSessionHasErrors(['course_id']);
        $this->assertFalse(ClassroomBadge::query()->where('key', 'test-finish-course')->exists());

        $this->actingAs($admin)->post(route('admin.classroom.badges.store'), $form + ['course_id' => $course->id])
            ->assertRedirect(route('admin.classroom.badges.index'));
        $badge = ClassroomBadge::query()->where('key', 'test-finish-course')->firstOrFail();
        $this->assertSame($course->id, (int) $badge->course_id);
        $this->assertSame(1, (int) $badge->threshold, 'กติกาหลักสูตรเดียวนับครั้งเดียว');
        $this->assertSame(25, (int) $badge->xp_reward);

        // key ซ้ำ / ผิดรูปแบบ · สีและกติกานอกรายการ · threshold < 1
        $this->actingAs($admin)->post(route('admin.classroom.badges.store'), array_merge($form, [
            'key' => 'test-finish-course',
            'color' => 'gold',
            'rule' => 'pay_money',
            'course_id' => $course->id,
        ]))->assertSessionHasErrors(['key', 'color', 'rule']);
        $this->actingAs($admin)->post(route('admin.classroom.badges.store'), array_merge($form, [
            'key' => 'Bad Key',
            'rule' => ClassroomBadge::RULE_LESSONS,
            'threshold' => 0,
        ]))->assertSessionHasErrors(['key', 'threshold']);

        // เปลี่ยนเป็นกติกาจำนวนบท → course_id ถูกล้าง
        $this->actingAs($admin)->get(route('admin.classroom.badges.edit', $badge))->assertOk();
        $this->actingAs($admin)->put(route('admin.classroom.badges.update', $badge), array_merge($form, [
            'rule' => ClassroomBadge::RULE_LESSONS,
            'threshold' => 7,
            'course_id' => $course->id,
        ]))->assertRedirect(route('admin.classroom.badges.index'));
        $badge->refresh();
        $this->assertNull($badge->course_id);
        $this->assertSame(7, (int) $badge->threshold);

        // จำนวนผู้ได้รับแสดงในหน้ารวม · เปิด/ปิด · ลบ
        $badge->awards()->create(['user_id' => User::factory()->create()->id, 'awarded_at' => now()]);
        $this->actingAs($admin)->get(route('admin.classroom.badges.index'))->assertOk()->assertSee('จบหลักสูตรทดสอบ');

        $this->actingAs($admin)->post(route('admin.classroom.badges.toggle', $badge))->assertRedirect();
        $this->assertFalse($badge->fresh()->is_active);

        $this->actingAs($admin)->delete(route('admin.classroom.badges.destroy', $badge))->assertRedirect(route('admin.classroom.badges.index'));
        $this->assertNull($badge->fresh());
    }

    // =====================================================
    // ผู้เรียน + ใบประกาศ
    // =====================================================

    public function test_learners_and_certificates_pages_list_and_search(): void
    {
        $admin = $this->admin();
        $course = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'หลักสูตรมีผู้เรียน']);
        $lesson = $this->makeLesson($course);
        $this->makeLesson($course);

        $done = User::factory()->create(['name' => 'สมชาย เรียนจบ']);
        $learning = User::factory()->create(['name' => 'สมหญิง กำลังเรียน']);
        ClassroomEnrollment::create(['user_id' => $done->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(3), 'completed_at' => now()]);
        ClassroomEnrollment::create(['user_id' => $learning->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDay()]);
        $this->completeLesson($learning, $lesson);

        $certificate = ClassroomCertificate::create([
            'user_id' => $done->id,
            'course_id' => $course->id,
            'code' => ClassroomCertificate::newCode(),
            'recipient_name' => 'สมชาย เรียนจบ',
            'course_title' => $course->title,
            'issued_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.classroom.learners', $course))->assertOk()
            ->assertSee('สมชาย เรียนจบ')
            ->assertSee('สมหญิง กำลังเรียน')
            ->assertSee($certificate->code)
            ->assertSee('1/2 บท');

        $this->actingAs($admin)->get(route('admin.classroom.learners', [$course, 'status' => 'completed']))->assertOk()
            ->assertSee('สมชาย เรียนจบ')
            ->assertDontSee('สมหญิง กำลังเรียน');

        $this->actingAs($admin)->get(route('admin.classroom.certificates.index'))->assertOk()->assertSee($certificate->code);
        $this->actingAs($admin)->get(route('admin.classroom.certificates.index', ['q' => strtolower($certificate->code)]))->assertOk()->assertSee('สมชาย เรียนจบ');
        $this->actingAs($admin)->get(route('admin.classroom.certificates.index', ['q' => 'สมชาย']))->assertOk()->assertSee($certificate->code);
        $this->actingAs($admin)->get(route('admin.classroom.certificates.index', ['q' => 'ไม่มีชื่อนี้']))->assertOk()->assertDontSee($certificate->code);

        // หน้าสถิติของหลักสูตรทั่วไปยังเปิดได้
        $this->actingAs($admin)->get(route('admin.classroom.stats', $course))->assertOk();
    }

    // =====================================================
    // สิทธิ์
    // =====================================================

    public function test_new_admin_pages_are_blocked_for_members(): void
    {
        $course = $this->makeCourse(ClassroomCourse::ROLE_GENERAL, ['title' => 'หลักสูตรห้ามสมาชิก']);
        $badge = ClassroomBadge::create(['key' => 'test-guard', 'name' => 'ตรากันสิทธิ์', 'icon' => '🛡️', 'color' => 'sky', 'rule' => ClassroomBadge::RULE_LESSONS, 'threshold' => 1]);
        $category = $this->makeCategory('test-guard');
        $member = User::factory()->create(['role' => 'user']);

        foreach ([
            route('admin.classroom.courses.create'),
            route('admin.classroom.learners', $course),
            route('admin.classroom.categories.index'),
            route('admin.classroom.badges.index'),
            route('admin.classroom.badges.create'),
            route('admin.classroom.badges.edit', $badge),
            route('admin.classroom.certificates.index'),
        ] as $url) {
            $status = $this->actingAs($member)->get($url)->getStatusCode();
            $this->assertContains($status, [302, 403], $url.' ต้องไม่เปิดให้สมาชิก');
        }

        $this->assertContains($this->actingAs($member)->post(route('admin.classroom.courses.store'), ['title' => 'แฮก'])->getStatusCode(), [302, 403]);
        $this->assertFalse(ClassroomCourse::query()->where('title', 'แฮก')->exists());

        $this->assertContains($this->actingAs($member)->delete(route('admin.classroom.courses.destroy', $course))->getStatusCode(), [302, 403]);
        $this->assertNotNull($course->fresh());

        $this->assertContains($this->actingAs($member)->post(route('admin.classroom.modules.store', $course), ['title' => 'แฮก'])->getStatusCode(), [302, 403]);
        $this->assertSame(0, ClassroomModule::query()->where('course_id', $course->id)->count());

        $this->assertContains($this->actingAs($member)->delete(route('admin.classroom.categories.destroy', $category))->getStatusCode(), [302, 403]);
        $this->assertNotNull($category->fresh());

        $this->assertContains($this->actingAs($member)->delete(route('admin.classroom.badges.destroy', $badge))->getStatusCode(), [302, 403]);
        $this->assertNotNull($badge->fresh());

        $this->app['auth']->forgetGuards();
        $this->get(route('admin.classroom.badges.index'))->assertRedirect();
    }
}
