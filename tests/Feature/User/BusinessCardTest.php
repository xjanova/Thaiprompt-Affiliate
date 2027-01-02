<?php

namespace Tests\Feature\User;

use App\Models\MemberBusinessCard;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use App\Services\BusinessCardService;
use App\Services\ReferralShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * บัตรแนะนำตัวอิเล็กทรอนิกส์ — สิทธิ์แก้บัตร และข้อมูลที่ปิดต้องไม่หลุดออกไปทางไหนเลย
 */
#[Group('business-card')]
class BusinessCardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private MlmMember $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        [$this->user, $this->member] = $this->makeMember();
    }

    /** @return array{0: User, 1: MlmMember} */
    private function makeMember(array $attributes = []): array
    {
        $plan = MlmPlan::first() ?? MlmPlan::create([
            'name' => 'Test Plan', 'name_th' => 'แผนทดสอบ', 'slug' => 'test-plan-'.uniqid(),
            'type' => 'unilevel', 'is_active' => true, 'is_default' => true,
        ]);
        $user = User::factory()->create($attributes + [
            'role' => 'user', 'name' => 'สมชาย ทดสอบ', 'phone' => '0810000000',
            'email' => 'card-'.uniqid().'@example.com', 'state' => 'เชียงใหม่',
        ]);
        $member = MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'TM'.strtoupper(Str::random(7)),
            'unilevel_level' => 0, 'unilevel_path' => '', 'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);

        return [$user, $member];
    }

    private function save(array $data = [], array $visible = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->user)->putJson(route('user.business-card.update'), $data + [
            'design' => 'emerald', 'title' => 'ผู้จัดการทีม', 'line_id' => 'somchai.demo',
            'visible' => $visible + BusinessCardService::FIELDS, 'layout' => [], 'is_shared' => true,
        ]);
    }

    private function card(?User $user = null): MemberBusinessCard
    {
        return MemberBusinessCard::where('user_id', ($user ?? $this->user)->id)->firstOrFail();
    }

    private function publicHtml(): string
    {
        auth()->logout();

        return $this->get(route('business-card.show', $this->card()->token))->assertOk()->getContent();
    }

    public function test_page_opens_without_creating_a_card_and_contact_fields_start_hidden(): void
    {
        $this->actingAs($this->user)->get(route('user.business-card.index'))->assertOk()->assertSee('บัตรแนะนำตัว');

        $this->assertDatabaseCount('member_business_cards', 0);
        $this->assertFalse(BusinessCardService::FIELDS['phone']);
        $this->assertFalse(BusinessCardService::FIELDS['email']);
    }

    public function test_guest_and_non_member_cannot_use_the_editor(): void
    {
        $this->get(route('user.business-card.index'))->assertRedirect();
        $this->putJson(route('user.business-card.update'), [])->assertUnauthorized();

        $outsider = User::factory()->create(['role' => 'user']);
        $this->actingAs($outsider)->get(route('user.business-card.index'))->assertRedirect(route('user.dashboard'));
        $this->save(user: $outsider)->assertForbidden();
    }

    public function test_saving_only_ever_touches_the_logged_in_members_card(): void
    {
        [$other] = $this->makeMember(['name' => 'คนอื่น']);
        $this->save(['design' => 'carbon'], user: $other)->assertOk();
        $otherCard = $this->card($other);

        // แนบ id / user_id / token ของคนอื่นมาด้วย ต้องไม่มีผล
        $this->save(['design' => 'sage', 'id' => $otherCard->id, 'user_id' => $other->id, 'token' => $otherCard->token])->assertOk();
        $this->actingAs($this->user)->postJson(route('user.business-card.reset-link'), ['id' => $otherCard->id])->assertOk();
        $this->actingAs($this->user)->postJson(route('user.business-card.photo.store'), [
            'user_id' => $other->id, 'photo' => UploadedFile::fake()->image('p.jpg', 300, 300),
        ])->assertOk();

        $fresh = $otherCard->fresh();
        $this->assertSame(['carbon', $otherCard->token, null], [$fresh->design, $fresh->token, $fresh->photo_path]);
        $this->assertSame('sage', $this->card()->design);
        $this->assertNotSame($otherCard->token, $this->card()->token);
    }

    public function test_hidden_fields_never_reach_the_public_page(): void
    {
        $off = array_fill_keys(array_keys(BusinessCardService::FIELDS), false);
        $this->save(['title' => 'ตำแหน่งลับ'], $off)->assertOk();
        $html = $this->publicHtml();

        foreach (['0810000000', '081-000-0000', $this->user->email, 'เชียงใหม่', 'somchai.demo', 'ตำแหน่งลับ', 'รหัสสมาชิก'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
            $this->assertStringNotContainsString(trim(json_encode($secret), '"'), $html);
        }
        $this->assertStringContainsString('สมชาย ทดสอบ', $html);

        $this->save([], ['phone' => true, 'email' => true, 'province' => true])->assertOk();
        $html = $this->publicHtml();
        foreach (['081-000-0000', $this->user->email, 'เชียงใหม่', 'somchai.demo', 'ผู้จัดการทีม'] as $shown) {
            $this->assertStringContainsString($shown, $html);
        }
    }

    public function test_hidden_photo_is_not_served_and_custom_photo_loses_its_metadata(): void
    {
        $jpeg = UploadedFile::fake()->image('p.jpg', 800, 600)->get();
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', 2 + 24)."Exif\0\0GPS-SECRET-LOCATION".substr($jpeg, 2);
        $file = UploadedFile::fake()->createWithContent('p.jpg', $withExif);

        $this->actingAs($this->user)->postJson(route('user.business-card.photo.store'), ['photo' => $file])
            ->assertOk()->assertJson(['custom' => true]);
        $this->save()->assertOk();
        $url = route('business-card.photo', $this->card()->token);

        auth()->logout();
        $body = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertStringNotContainsString('GPS-SECRET', $body);
        $this->assertSame([800, 600], array_slice(getimagesizefromstring($body), 0, 2));

        $this->save([], ['photo' => false])->assertOk();
        $this->assertStringNotContainsString('/photo', $this->publicHtml());
        $this->get($url)->assertNotFound();
    }

    public function test_photo_upload_rejects_files_that_are_not_images(): void
    {
        $this->actingAs($this->user)->postJson(route('user.business-card.photo.store'), [
            'photo' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;'),
        ])->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_removing_the_custom_photo_deletes_the_file(): void
    {
        $this->actingAs($this->user)->postJson(route('user.business-card.photo.store'), ['photo' => UploadedFile::fake()->image('a.png', 200, 200)])->assertOk();
        $this->postJson(route('user.business-card.photo.store'), ['photo' => UploadedFile::fake()->image('b.png', 200, 200)])->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles()); // รูปเก่าไม่ค้าง

        $this->deleteJson(route('user.business-card.photo.destroy'))->assertOk()->assertJson(['custom' => false, 'photo' => null]);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_photo_from_an_unknown_website_is_never_fetched(): void
    {
        $this->user->forceFill(['profile_picture' => 'https://line-scdn.net.evil.test/a.jpg'])->save();
        $this->actingAs($this->user)->get(route('user.business-card.photo'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_closed_link_old_link_and_suspended_member_are_not_found(): void
    {
        $this->save()->assertOk();
        $token = $this->card()->token;
        $this->actingAs($this->user)->postJson(route('user.business-card.reset-link'))->assertOk();
        $this->get(route('business-card.show', $token))->assertNotFound();

        $token = $this->card()->token;
        $this->get(route('business-card.show', $token))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->member->update(['status' => 'suspended']);
        $this->get(route('business-card.show', $token))->assertNotFound();
        $this->member->update(['status' => 'active']);

        $this->save(['is_shared' => false])->assertOk()->assertJsonPath('share.url', null);
        $this->get(route('business-card.show', $token))->assertNotFound();
        $this->get(route('business-card.photo', $token))->assertNotFound();
        $this->get(route('business-card.preview', $token))->assertNotFound();
    }

    public function test_link_preview_image_disappears_as_soon_as_the_card_changes(): void
    {
        $share = $this->save([], ['phone' => true])->assertOk()->json('share');
        $url = route('business-card.preview', $this->card()->token);
        $image = fn () => UploadedFile::fake()->image('preview.jpg', 1200, 720);

        $this->postJson(route('user.business-card.preview'), ['hash' => str_repeat('0', 64), 'image' => $image()])->assertStatus(409);
        $this->postJson(route('user.business-card.preview'), ['hash' => $share['hash'], 'image' => UploadedFile::fake()->image('x.jpg', 100, 100)])->assertStatus(422);
        $this->postJson(route('user.business-card.preview'), ['hash' => $share['hash'], 'image' => $image()])->assertOk();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // แก้เบอร์ในโปรไฟล์ → รูปเก่าที่มีเบอร์เดิมต้องไม่ถูกส่งออกอีก แม้ยังไม่ได้เปิดหน้าบัตร
        $this->user->forceFill(['phone' => '0820000000'])->save();
        $this->get($url)->assertNotFound();

        // ปิดช่อง → ไฟล์ถูกลบจริง
        $this->save([], ['phone' => false])->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles('business-cards/previews'));
    }

    public function test_text_that_promises_income_is_rejected(): void
    {
        foreach (['สร้างรายได้หลักแสน', 'รับ 50,000 บาท', 'การันตีกำไร', '฿9999 ต่อเดือน', 'ราย ได้ เสริม', 'Passive Income'] as $claim) {
            $this->save(['title' => $claim])->assertStatus(422)->assertJsonValidationErrors('title');
            $this->save(['layout' => ['texts' => [['t' => $claim]]]])->assertStatus(422)->assertJsonValidationErrors('layout.texts.0.t');
        }
        foreach (['ผู้จัดการฝ่ายพัฒนาธุรกิจ', 'Learning Coach', 'ที่ปรึกษา ประสบการณ์ 10 ปี'] as $fine) {
            $this->save(['title' => $fine])->assertOk();
        }
    }

    public function test_dragged_layout_is_clamped_and_reaches_the_public_card(): void
    {
        $this->save(['layout' => [
            'place' => ['emerald' => ['x' => 9999, 'y' => 12.5, 's' => 50], 'ไม่มีแบบนี้' => ['x' => 1, 'y' => 1]],
            'crop' => ['z' => 'abc', 'x' => -5, 'y' => 0.6],
            'texts' => [
                ['t' => "บริการด้วยใจ\x07", 'x' => 40, 'y' => -3, 'size' => 99, 'color' => 'url(x)', 'bold' => true, 'side' => 'back'],
                ['t' => '   '],
            ],
        ]])->assertOk();

        $layout = app(BusinessCardService::class)->layout($this->card()->layout);
        $this->assertEquals(['emerald' => ['x' => 90, 'y' => 12.5, 's' => 2]], $layout['place']);
        $this->assertEquals(['z' => 1, 'x' => 0, 'y' => 0.6], $layout['crop']);
        $this->assertEquals([['t' => 'บริการด้วยใจ', 'x' => 40, 'y' => 0, 'size' => 9, 'color' => 'name', 'bold' => true, 'side' => 'back']], $layout['texts']);

        $payload = app(BusinessCardService::class)->publicPayload($this->card(), $this->user, $this->member, '/p');
        $this->assertSame('บริการด้วยใจ', $payload['layout']['texts'][0]['t']);
        $this->assertArrayNotHasKey('place', $payload['layout']); // ไม่มีรูป = ไม่ส่งตำแหน่งรูป

        $this->save(['layout' => ['texts' => array_fill(0, 6, ['t' => 'ข้อความ'])]])->assertStatus(422);
    }

    public function test_qr_link_is_the_real_signup_link_of_this_member(): void
    {
        $url = app(BusinessCardService::class)->inviteUrl($this->member);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame(route('line.registration.register', ['ref' => $this->member->member_code]), $url);
        $this->assertSame($this->member->id, app(ReferralShareService::class)->sponsorFromCode($query['ref'])?->id);
    }

    public function test_editor_separates_the_signup_link_from_the_card_link(): void
    {
        // ยังไม่เปิดลิงก์บัตรก็ต้องได้ลิงก์สมัคร และลิงก์สมัครต้องมาก่อนลิงก์บัตร
        $this->actingAs($this->user)->get(route('user.business-card.index'))->assertOk()
            ->assertSee('<code>'.e(app(BusinessCardService::class)->inviteUrl($this->member)).'</code>', false)
            ->assertSeeInOrder(['copySignup()', 'copyLink()'], false);
    }

    public function test_every_design_has_its_artwork(): void
    {
        $designs = config('business_cards.designs');
        $categories = config('business_cards.categories');
        $this->assertCount(40, $designs);
        // ทุกหมวดต้องมีแบบอย่างน้อยหนึ่งแบบ และไม่มีแบบที่หมวดผิด (จะหายจากหน้าเลือกแบบ)
        $this->assertEqualsCanonicalizing(array_keys($categories), array_unique(array_column($designs, 'category')));
        foreach ($designs as $id => $design) {
            $this->assertArrayHasKey('category', $design, $id);
            $this->assertFileExists(public_path("images/business-cards/{$id}-front.webp"));
            $this->assertFileExists(public_path("images/business-cards/{$id}-back.webp"));
        }
    }

    public function test_purge_removes_the_card_and_every_file(): void
    {
        $share = $this->save()->json('share');
        $this->postJson(route('user.business-card.photo.store'), ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)])->assertOk();
        $hash = $this->save()->json('share.hash');
        $this->postJson(route('user.business-card.preview'), ['hash' => $hash, 'image' => UploadedFile::fake()->image('p.jpg', 1200, 720)])->assertOk();

        app(BusinessCardService::class)->purge($this->user->id);

        $this->assertDatabaseCount('member_business_cards', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->get($share['url'])->assertNotFound();
    }
}
