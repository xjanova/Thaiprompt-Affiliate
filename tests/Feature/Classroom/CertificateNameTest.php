<?php

namespace Tests\Feature\Classroom;

use App\Models\ClassroomCertificate;
use App\Models\ClassroomStart;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\Classroom\CertificateName;
use App\Services\Classroom\ClassroomCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Classroom\Concerns\BuildsClassroomFixtures;
use Tests\TestCase;

/**
 * ✍️ ผู้เรียนตั้งชื่อบนใบประกาศเองที่การ์ดแรกของห้องเรียน (เว็บ + แอป)
 */
#[Group('classroom')]
class CertificateNameTest extends TestCase
{
    use BuildsClassroomFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        Http::fake();
        Cache::flush();
        $this->resetClassroom();
    }

    private function member(string $name): User
    {
        return User::factory()->create(['role' => 'user', 'name' => $name]);
    }

    private function certificate(User $user): ClassroomCertificate
    {
        return app(ClassroomCompletionService::class)->issueCertificate($user, $this->makeCourse('general', ['title' => 'คอร์ส '.uniqid()]));
    }

    public function test_first_card_shows_the_account_name_until_the_student_sets_one(): void
    {
        $user = $this->member('สมหญิง ใจงวม');

        $this->actingAs($user)->get(route('user.classroom.index'))
            ->assertOk()
            ->assertSee('ชื่อบนใบประกาศ')
            ->assertSee('สมหญิง ใจงวม')
            ->assertSee(route('user.classroom.certificate-name'), false);
    }

    public function test_saving_changes_every_old_certificate_and_the_next_one(): void
    {
        $user = $this->member('สมหญิง ใจงวม');
        $other = $this->member('สมหญิง ใจงวม');
        $old = [$this->certificate($user), $this->certificate($user)];
        $notMine = $this->certificate($other);

        $this->actingAs($user)->post(route('user.classroom.certificate-name'), ['certificate_name' => "  สมหญิง \u{200B}  ใจงาม "])
            ->assertRedirect(route('user.classroom.index').'#certificate-name')
            ->assertSessionHas('success', 'บันทึกชื่อบนใบประกาศแล้ว ใบเดิม 2 ใบเปลี่ยนตามแล้ว');

        foreach ($old as $cert) {
            $fresh = $cert->fresh();
            $this->assertSame('สมหญิง ใจงาม', $fresh->recipient_name);
            $this->assertSame($cert->code, $fresh->code);
            $this->assertEquals($cert->issued_at, $fresh->issued_at);
        }
        $this->assertSame('สมหญิง ใจงาม', $this->certificate($user)->recipient_name);
        $this->assertSame('สมหญิง ใจงวม', $notMine->fresh()->recipient_name);
        // ชื่อบัญชีไม่ถูกแตะ
        $this->assertSame('สมหญิง ใจงวม', $user->fresh()->name);

        // คนสแกน QR เห็นชื่อใหม่ทันที
        $this->get(route('classroom.verify', $old[0]->code))->assertOk()->assertSee('สมหญิง ใจงาม')->assertDontSee('ใจงวม');
    }

    public function test_a_tone_mark_only_correction_is_saved(): void
    {
        $user = $this->member('สมชาย ใจกลา');
        $cert = $this->certificate($user);

        CertificateName::change($user, 'สมชาย ใจกล้า');

        $this->assertSame('สมชาย ใจกล้า', $cert->fresh()->recipient_name);
        $this->assertSame('สมชาย ใจกล้า', CertificateName::of($user));
    }

    public function test_changing_the_account_name_later_leaves_certificates_alone_but_tells_the_student(): void
    {
        $user = $this->member('นายสมศักดิ์ มีสุข');
        $cert = $this->certificate($user);
        $user->update(['name' => 'ชื่อเล่น']);

        $this->actingAs($user->fresh())->get(route('user.classroom.index'))->assertOk()->assertSee('ใบเดิม 1 ใบยังเป็นชื่ออื่น');
        $this->assertSame('นายสมศักดิ์ มีสุข', $cert->fresh()->recipient_name);

        CertificateName::change($user, 'สมศักดิ์ มีสุข');
        $this->assertSame('สมศักดิ์ มีสุข', CertificateName::of($user->fresh()));
        $this->actingAs($user->fresh())->get(route('user.classroom.index'))->assertOk()->assertDontSee('ยังเป็นชื่ออื่น');
    }

    /** @return array<string, array{0: mixed}> */
    public static function badNames(): array
    {
        return [
            'ว่าง' => ['   '],
            'ไม่ได้ส่งมา' => [null],
            'เป็นรายการ' => [['a', 'b']],
            'อีโมจิ' => ['Ann🌤️'],
            'มีแท็ก' => ['<b>สมชาย</b>'],
            'ตัวเลข' => ['สมชาย 0812345678'],
            'ตัวเดียว' => ['ก'],
            'ยาวเกิน' => [str_repeat('ก', CertificateName::MAX_LENGTH + 1)],
        ];
    }

    #[DataProvider('badNames')]
    public function test_bad_names_are_refused_with_a_reason_and_nothing_changes(mixed $name): void
    {
        $user = $this->member('สมชาย ใจดี');
        $cert = $this->certificate($user);

        $this->actingAs($user)->post(route('user.classroom.certificate-name'), ['certificate_name' => $name])
            ->assertRedirect(route('user.classroom.index').'#certificate-name')
            ->assertSessionHasErrors('certificate_name');

        $this->get(route('user.classroom.index'))->assertOk();
        $this->assertSame('สมชาย ใจดี', $cert->fresh()->recipient_name);
        $this->assertNull(ClassroomStart::query()->where('user_id', $user->id)->value('certificate_name'));
    }

    public function test_real_world_names_are_accepted(): void
    {
        $user = $this->member('ก ข');

        foreach (['ร.ต.อ.สมศักดิ์ มีสุข', 'ม.ล.ปิ่น มาลากุล ณ อยุธยา', "Anne-Marie O'Neil", 'สมชาย (ชาย) ใจดี'] as $name) {
            CertificateName::change($user, $name);
            $this->assertSame($name, CertificateName::of($user));
        }
    }

    public function test_app_reads_and_sets_the_name(): void
    {
        $user = $this->member('สมชาย ใจกลา');
        $this->certificate($user);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/classroom/my')->assertOk()
            ->assertJsonPath('data.summary.certificate_name', 'สมชาย ใจกลา')
            ->assertJsonPath('data.summary.certificates_other_name', 0);

        $this->postJson('/api/v1/classroom/certificate-name', ['name' => 'สมชาย ใจกล้า'])->assertOk()
            ->assertJsonPath('data.certificate_name', 'สมชาย ใจกล้า')
            ->assertJsonPath('data.certificates', 1);
        $this->getJson('/api/v1/classroom/certificates')->assertOk()->assertJsonPath('data.0.recipient_name', 'สมชาย ใจกล้า');

        $this->postJson('/api/v1/classroom/certificate-name', ['name' => '12345'])->assertStatus(422)->assertJsonPath('code', 'INVALID_CERTIFICATE_NAME');
    }

    public function test_guests_cannot_set_a_name(): void
    {
        $this->post(route('user.classroom.certificate-name'), ['certificate_name' => 'สมชาย ใจดี'])->assertRedirect();
        $this->postJson('/api/v1/classroom/certificate-name', ['name' => 'สมชาย ใจดี'])->assertUnauthorized();
        $this->assertSame(0, ClassroomStart::query()->whereNotNull('certificate_name')->count());
    }

    public function test_deleting_the_account_clears_the_name(): void
    {
        $user = $this->member('สมชาย ใจดี');
        CertificateName::change($user, 'สมชาย ใจกล้า');

        app(AccountDeletionService::class)->delete($user->fresh());

        $this->assertNull(ClassroomStart::query()->where('user_id', $user->id)->value('certificate_name'));
    }
}
