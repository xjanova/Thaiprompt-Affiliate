<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Classroom\ClassroomInvite;
use App\Services\Classroom\ClassroomPaths;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ป้ายบนแดชบอร์ด: ชวนเข้าห้องเรียนตามความคืบหน้าของแต่ละคน + เครื่องมือตามบทบาท
 */
class DashboardBannersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        ClassroomCourse::query()->update(['is_active' => false]);
        $this->user = User::factory()->create(['role' => 'user']);
    }

    public function test_invite_follows_the_learner_from_new_to_done(): void
    {
        $service = app(ClassroomInvite::class);
        $this->assertNull($service->for($this->user), 'ไม่มีหลักสูตรเปิดอยู่ ต้องไม่มีป้าย');

        $first = $this->course('path-heart', 'หัวใจธุรกิจ', 2);
        $second = $this->course('partner-basics', 'รู้จักระบบ', 1);
        [$one, $two] = $first->activeLessons()->get()->all();

        $new = $service->for($this->user);
        $this->assertSame(ClassroomInvite::STATE_NEW, $new['state']);
        $this->assertSame('partner', $new['audience']);
        $this->assertSame([2, 3], [$new['courses'], $new['lessons']]);
        $this->assertSame(route('user.classroom.course', $first->id), $new['url']);

        ClassroomEnrollment::create(['user_id' => $this->user->id, 'course_id' => $first->id, 'enrolled_at' => now(), 'last_activity_at' => now()]);
        $this->complete($one);
        // ความคืบหน้าของคนอื่นต้องไม่ปน
        $this->complete($two, User::factory()->create(['role' => 'user']));
        $resume = $service->for($this->user);
        $this->assertSame([ClassroomInvite::STATE_RESUME, 1, 2, 50], [$resume['state'], $resume['done'], $resume['total'], $resume['progress_pct']]);
        $this->assertSame(route('user.classroom.lesson', $two->id), $resume['url']);

        $this->complete($two);
        $this->assertSame(ClassroomInvite::STATE_EXAM, $service->for($this->user)['state']);

        ClassroomEnrollment::query()->where('user_id', $this->user->id)->update(['completed_at' => now()]);
        $next = $service->for($this->user);
        $this->assertSame([ClassroomInvite::STATE_NEXT, 'รู้จักระบบ'], [$next['state'], $next['course']]);

        ClassroomEnrollment::create(['user_id' => $this->user->id, 'course_id' => $second->id, 'enrolled_at' => now(), 'completed_at' => now()]);
        $this->assertSame(ClassroomInvite::STATE_DONE, $service->for($this->user)['state']);
    }

    public function test_banner_stays_light_and_never_breaks_the_dashboard(): void
    {
        $this->course('path-heart', 'หัวใจธุรกิจ <script>alert(1)</script>', 1);
        ClassroomEnrollment::create(['user_id' => $this->user->id, 'course_id' => ClassroomCourse::query()->active()->value('id'), 'enrolled_at' => now()]);

        DB::enableQueryLog();
        $html = Blade::render('<x-nova.learn-banner :user="$user" audience="partner" />', ['user' => $this->user]);
        $this->assertLessThanOrEqual(5, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->assertStringContainsString('data-learn-banner="resume"', $html);
        $this->assertStringNotContainsString('<script>alert', $html);

        // ห้องเรียนมีปัญหา ป้ายหายไปเฉยๆ แดชบอร์ดยังเปิดได้
        $this->mock(ClassroomPaths::class, fn ($mock) => $mock->shouldReceive('suggest')->andThrow(new \RuntimeException('พังโดยตั้งใจ')));
        $this->assertSame('', trim(Blade::render('<x-nova.learn-banner :user="$user" />', ['user' => $this->user])));
        $this->actingAs($this->user)->get(route('user.home'))->assertOk()->assertDontSee('data-learn-banner', false);
    }

    public function test_member_pages_show_both_banners(): void
    {
        $this->course('path-heart', 'หัวใจธุรกิจ', 1);
        $tools = $this->course('partner-tools', 'เครื่องมือ', 1);

        foreach (['user.home', 'user.dashboard'] as $page) {
            $this->actingAs($this->user)->get(route($page))->assertOk()
                ->assertSee('promo-banners.css', false)
                ->assertSee('data-learn-banner="new"', false)
                ->assertSee('data-tools-banner="member"', false)
                ->assertSee(route('user.business-card.index'), false)
                ->assertSee(route('user.classroom.course', $tools->id), false);
        }
    }

    public function test_each_area_gets_its_own_tools(): void
    {
        $seller = Blade::render('<x-nova.tools-banner area="seller" />');
        $this->assertStringContainsString(route('seller.coupons.index'), $seller);
        $this->assertStringNotContainsString(route('user.business-card.index'), $seller);

        $rider = Blade::render('<x-nova.tools-banner area="rider" />');
        $this->assertStringContainsString('role=rider', $rider);
        $this->assertStringNotContainsString(route('seller.coupons.index'), $rider);

        foreach (['seller', 'market', 'rider', 'member', 'provider', 'unknown'] as $area) {
            $html = Blade::render('<x-nova.tools-banner :area="$area" />', compact('area'));
            $this->assertGreaterThanOrEqual(5, substr_count($html, 'class="nvm-pb__tool'), $area);
            preg_match_all('#images/classroom/[a-z/-]+\.webp#', $html, $m);
            foreach (array_unique($m[0]) as $image) {
                $this->assertFileExists(public_path($image));
            }
        }
    }

    public function test_provider_dashboard_leads_to_the_jobs_page_with_banners(): void
    {
        $this->course('path-heart', 'หัวใจธุรกิจ', 1);
        $this->actingAs($this->user)->get(route('provider.dashboard'))->assertRedirect(route('provider.register'));

        ServiceProvider::create([
            'user_id' => $this->user->id, 'owner_id' => $this->user->id, 'name' => 'ช่างทดสอบ', 'display_name' => 'ช่างทดสอบ',
            'phone' => '0812345678', 'status' => 'available', 'verification_status' => 'approved', 'is_active' => true,
        ]);
        $this->actingAs($this->user)->get(route('provider.dashboard'))->assertRedirect(route('provider.bookings.index'));
        $this->actingAs($this->user)->get(route('provider.bookings.index'))->assertOk()
            ->assertSee('data-learn-banner', false)
            ->assertSee('data-tools-banner="provider"', false);
    }

    private function course(string $seed, string $title, int $lessons): ClassroomCourse
    {
        ClassroomCourse::query()->where('seed_key', $seed)->delete();
        $course = new ClassroomCourse;
        $course->forceFill(['seed_key' => $seed, 'role' => ClassroomCourse::ROLE_GENERAL, 'audience' => 'partner', 'title' => $title, 'is_active' => true, 'sort_order' => 1])->save();
        for ($i = 1; $i <= $lessons; $i++) {
            (new ClassroomLesson)->forceFill(['course_id' => $course->id, 'type' => 'article', 'title' => 'บทที่ '.$i, 'content' => '<p>เนื้อหา</p>', 'youtube_id' => '', 'duration_seconds' => 0, 'min_read_seconds' => 10, 'is_active' => true, 'sort_order' => $i])->save();
        }

        return $course;
    }

    private function complete(ClassroomLesson $lesson, ?User $user = null): void
    {
        (new ClassroomLessonProgress)->forceFill(['user_id' => ($user ?? $this->user)->id, 'lesson_id' => $lesson->id, 'completed_at' => now()])->save();
    }
}
