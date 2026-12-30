<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomQuestion;
use App\Models\Setting;
use App\Services\Classroom\ClassroomLiveText;
use App\Services\Eve\EveKnowledge;
use App\Services\IncomePlanRates;
use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsDataMigrations;
use Tests\TestCase;

/**
 * 🎓 ห้องเรียน ข้อกำหนด และน้อง Eve ต้องพูดเรื่องค่างานช่างตรงกัน (เจ้าของสั่ง 2026-12-29)
 * จ่ายกันเองได้เต็มจำนวน หรือจ่ายผ่านแพลตฟอร์มแล้วหักค่า GP จากผู้ให้บริการ แบ่งเหมือนของร้านค้า
 */
class ServiceJobTextsMigrationTest extends TestCase
{
    use RefreshDatabase;
    use RunsDataMigrations;

    private const FILE = '2026_12_30_030100_update_service_job_payment_lessons.php';

    public function test_old_lessons_become_the_seeded_ones_and_a_second_run_changes_nothing(): void
    {
        ClassroomCourse::query()->delete();
        (new ClassroomCurriculumSeeder)->run();
        $lessons = fn () => ClassroomLesson::orderBy('id')->pluck('content', 'id')->all();
        $questions = fn () => ClassroomQuestion::orderBy('question')->pluck('question')->all();
        [$seededLessons, $seededQuestions] = [$lessons(), $questions()];

        $this->runDataMigration(self::FILE);
        $this->assertSame($seededLessons, $lessons());
        $this->assertSame($seededQuestions, $questions());

        // ย้อนเป็นข้อความก่อนอัปเดต → รัน migration → ต้องได้เท่ากับฉบับติดตั้งใหม่
        $migration = require database_path('migrations/'.self::FILE);
        $data = fn (string $method) => (fn () => $this->{$method}())->call($migration);
        foreach ($data('lessons') as $seedKey => $pairs) {
            $course = ClassroomCourse::where('seed_key', $seedKey)->firstOrFail();
            foreach ($pairs as [$old, $new]) {
                $this->assertStringNotContainsString($old, $new, 'ข้อความใหม่มีข้อความเดิมอยู่ข้างใน รันซ้ำแล้วจะแทรกซ้ำ');
                $lesson = $course->lessons()->where('content', 'like', '%'.$new.'%')->sole();
                $lesson->update(['content' => str_replace($new, $old, $lesson->content)]);
            }
        }
        foreach ($data('newQuestions') as $texts) {
            $this->assertSame(count($texts), ClassroomQuestion::whereIn('question', $texts)->delete());
        }
        ClassroomQuestion::where('question', 'ค่า GP ของร้านค้าคิดอย่างไร')->update(['question' => 'ค่า GP คิดอย่างไร']);
        $rewritten = ClassroomCourse::where('seed_key', 'path-heart')->firstOrFail()->lessons()->create(
            ['title' => 'บทที่แอดมินเขียนเอง', 'type' => 'article', 'youtube_id' => '', 'content' => 'แอดมินเขียนใหม่ทั้งบท', 'sort_order' => 99]
        );
        $this->assertNotSame($seededQuestions, $questions());

        $this->runDataMigration(self::FILE);
        $this->runDataMigration(self::FILE);
        $this->assertSame('แอดมินเขียนใหม่ทั้งบท', $rewritten->fresh()->content);
        $rewritten->delete();
        $this->assertSame($seededLessons, $lessons());
        $this->assertSame($seededQuestions, $questions());
    }

    public function test_lessons_terms_and_eve_use_the_same_live_numbers(): void
    {
        Setting::set('service_job.gp_percent', 12);
        Setting::set('service_job.release_hours', 48);
        app()->forgetInstance(IncomePlanRates::class);

        $values = app(ClassroomLiveText::class)->values();
        $this->assertSame('12%', $values['service.gp']);
        $this->assertSame('48 ชั่วโมง', $values['service.release']);
        $this->assertStringContainsString('คุณได้ 880 บาท', $values['service.example']);

        $eve = app(EveKnowledge::class)->buildBlockFor('จ่ายค่างานช่างยังไง');
        $this->assertStringContainsString('หักค่า GP 12% จากส่วนของผู้ให้บริการ', $eve);
        $this->assertStringContainsString('48 ชั่วโมง', $eve);
        $this->assertSame([], app(EveKnowledge::class)->detectTopics('หาช่างซ่อมแอร์แถวบ้าน'));

        $terms = $this->get(route('terms-of-service'))->assertOk()
            ->assertSee('7.3 ค่าธรรมเนียมเรียกบริการ')
            ->assertSee('ครบ 48 ชั่วโมงหลังผู้ให้บริการแจ้งจบงาน')
            ->assertSee('(GP) 12% จากส่วนของผู้ให้บริการ')
            ->getContent();
        $this->assertStringNotContainsString('@verbatim', $terms);
        $this->assertStringNotContainsString('{{', $terms);

        // ปิดการจ่ายผ่านแพลตฟอร์ม → Eve ไม่แนะนำทางที่ใช้ไม่ได้
        Setting::set('service_job.pay_enabled', '0');
        $closed = app(EveKnowledge::class)->buildBlockFor('จ่ายค่างานช่างยังไง');
        $this->assertStringNotContainsString('พักเงินไว้', $closed);
        $this->assertStringContainsString('จ่ายกันโดยตรง', $closed);
    }
}
