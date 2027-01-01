<?php

namespace Tests\Feature\User;

use App\Models\IdCard;
use App\Models\IdCardSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Rank;
use App\Models\Rider;
use App\Models\User;
use App\Services\IdCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * บัตรสมาชิกและบัตรไรเดอร์ — แอดมินปรับแบบได้คนเดียว และหน้าตรวจ QR ต้องบอกสถานะจริงโดยไม่หลุดข้อมูลส่วนตัว
 */
#[Group('id-card')]
class IdCardTest extends TestCase
{
    use RefreshDatabase;

    private const ID_NUMBER = '1234567890121';

    private const PHONE = '0899998888';

    private IdCardService $cards;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        $this->cards = app(IdCardService::class);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function rank(int $level): Rank
    {
        return Rank::where('level', $level)->first() ?? Rank::forceCreate([
            'name' => 'Rank '.$level, 'name_th' => 'ระดับทดสอบ '.$level, 'level' => $level, 'stars' => $level, 'is_active' => true,
        ]);
    }

    private function member(?Rank $rank = null, string $status = 'active'): User
    {
        $plan = MlmPlan::first() ?? MlmPlan::create([
            'name' => 'Test Plan', 'name_th' => 'แผนทดสอบ', 'slug' => 'test-plan-'.uniqid(), 'type' => 'unilevel', 'is_active' => true, 'is_default' => true,
        ]);
        $user = User::factory()->create(['role' => 'user', 'name' => 'สมชาย บัตรทดสอบ', 'phone' => self::PHONE]);
        $user->forceFill(['current_rank_id' => $rank?->id])->save();
        MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'TP'.strtoupper(Str::random(8)),
            'unilevel_level' => 0, 'unilevel_path' => '', 'status' => $status, 'is_qualified' => true, 'joined_at' => now(),
        ]);

        return $user->fresh();
    }

    private function rider(string $status = 'approved'): Rider
    {
        $path = 'riders/test/'.Str::random(8).'.jpg';
        Storage::disk('local')->put($path, UploadedFile::fake()->image('face.jpg', 900, 1200)->getContent());
        $rider = new Rider;
        $rider->forceFill([
            'user_id' => User::factory()->create(['role' => 'user'])->id, 'full_name' => 'ไรเดอร์ บัตรทดสอบ', 'phone' => self::PHONE,
            'id_card_number' => Rider::where('id_card_number', self::ID_NUMBER)->exists() ? null : self::ID_NUMBER, 'status' => $status, 'availability' => 'offline', 'rider_type' => 'delivery',
            'vehicle_type' => 'motorcycle', 'vehicle_plate' => '1กข 1234', 'profile_image' => $path, 'approved_at' => now(),
        ])->save();

        return $rider->fresh();
    }

    private function save(array $design, int $level = 0, string $type = 'member', array $extra = [])
    {
        return $this->postJson(route('admin.id-card.save'), ['type' => $type, 'rank_level' => $level, 'design' => $design] + $extra);
    }

    private function scan(User $user, string $type)
    {
        $token = $this->cards->issue($user, $type)->token;
        auth()->logout();

        return $this->get(route('id-card.verify', $token));
    }

    // ── แอดมิน ──────────────────────────────────────────

    public function test_admin_pages_open_and_old_gradient_rows_fall_back_to_the_approved_designs(): void
    {
        $this->rank(1);
        IdCardSetting::query()->delete();
        IdCardSetting::create(['rank_level' => 1, 'name' => 'Old gradient card']);
        $rider = $this->rider();
        $this->actingAs($this->admin());

        $this->get(route('admin.id-card.index'))->assertOk()->assertSee('บัตรไรเดอร์')->assertSee('แบบเริ่มต้น');
        $this->get(route('admin.id-card.designer', ['type' => 'member', 'rank_level' => 1]))->assertOk()->assertSee('idCardDesigner(', false);
        $this->get(route('admin.id-card.designer', ['type' => 'rider']))->assertOk();
        $this->get(route('admin.id-card.designer', ['rank_level' => 999]))->assertOk();
        $this->get(route('admin.id-card.view-user', $rider->user))->assertOk();
        $this->get(route('admin.id-card.view-user', ['user' => $rider->user, 'type' => 'rider']))->assertOk()
            ->assertSee($this->cards->riderCode($rider))->assertDontSee(self::ID_NUMBER);
        $this->get(route('admin.id-card.user-photo', ['user' => $rider->user, 'type' => 'rider']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->assertSame(config('id_cards.member.defaults')[1], $this->cards->settings('member', 1)['artId']);
        $this->assertFalse($this->cards->isCustomised('member', 1));
    }

    public function test_every_default_design_points_at_a_real_image(): void
    {
        foreach (['member', 'rider'] as $type) {
            foreach ($this->cards->arts($type) as $id => $art) {
                $this->assertFileExists(public_path("images/id-cards/{$type}-{$id}.webp"));
            }
            foreach (config("id_cards.{$type}.defaults") as $artId) {
                $this->assertArrayHasKey($artId, config("id_cards.{$type}.arts"));
            }
        }
        $member = config('id_cards.member.defaults');
        $this->assertSame(range(0, 8), array_keys($member));
        $this->assertCount(9, array_unique($member), 'ทุกระดับต้องได้ลวดลายไม่ซ้ำกัน');
        $this->assertSame('wing', $this->cards->settings('rider', 0)['artId']);
    }

    public function test_admin_saves_a_design_and_the_member_sees_it(): void
    {
        $member = $this->member($rank = $this->rank(1));
        $this->actingAs($this->admin());
        $this->save(['artId' => 'emerald', 'colors' => ['name' => '#abcdef'], 'place' => ['photo' => ['x' => 10, 'y' => 12, 's' => 1.2]], 'show' => ['since' => false], 'texts' => ['label' => 'บัตรทดลอง']], $rank->level)
            ->assertOk()->assertJson(['success' => true]);

        $settings = $this->cards->settings('member', $rank->level);
        $this->assertSame(['emerald', '#ABCDEF', 'บัตรทดลอง'], [$settings['artId'], $settings['colors']['name'], $settings['texts']['label']]);
        $this->assertFalse($settings['show']['since']);
        $this->assertEquals(['x' => 10, 'y' => 12, 's' => 1.2], $settings['place']['photo']);
        $this->assertStringContainsString('member-emerald.webp', (string) $this->actingAs($member)->get(route('user.ranks.id-card'))->assertOk()->getContent());

        $this->actingAs($this->admin())->postJson(route('admin.id-card.reset'), ['type' => 'member', 'rank_level' => $rank->level])->assertOk();
        $this->assertSame(config('id_cards.member.defaults')[1], $this->cards->settings('member', $rank->level)['artId']);
    }

    public function test_saved_values_are_kept_inside_safe_limits(): void
    {
        $this->actingAs($this->admin());
        $this->save([
            'artId' => '../../etc/passwd', 'upload' => 'id-card-backgrounds/../../.env', 'veil' => 9999, 'tone' => 'x',
            'colors' => ['name' => 'red;}</style>', 'evil' => '#000000'],
            'place' => ['qr' => ['x' => -50, 'y' => 1e9, 's' => 0.01], 'unknown' => ['x' => 1, 'y' => 1, 's' => 1], 'photo' => 'text'],
            'texts' => ['label' => str_repeat('ก', 500), 'rules' => array_fill(0, 40, 'ข้อ')],
        ])->assertOk();

        $s = $this->cards->settings('member', 0);
        $this->assertSame(config('id_cards.member.defaults')[0], $s['artId']);
        $this->assertNull($s['upload']);
        $this->assertEquals(100, $s['veil']);
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $s['colors']['name']);
        $this->assertArrayNotHasKey('evil', $s['colors']);
        $this->assertSame(['qr'], array_keys($s['place']));
        $this->assertEquals([0, 52, 0.85], array_values($s['place']['qr']), 'QR ห้ามเล็กจนสแกนไม่ติด');
        $this->assertSame(40, mb_strlen($s['texts']['label']));
        $this->assertCount(5, $s['texts']['rules']);

        $this->save(['artId' => 'navy'], 999)->assertUnprocessable();
        $this->save(['artId' => 'wing'], 1, 'rider')->assertUnprocessable();
        $this->save(['artId' => 'navy'], 0, 'staff')->assertUnprocessable();
    }

    public function test_apply_to_all_copies_layout_but_keeps_each_level_artwork(): void
    {
        $this->rank(1);
        $this->rank(2);
        $this->actingAs($this->admin());
        $this->save(['artId' => 'legend', 'place' => ['name' => ['x' => 20, 'y' => 20, 's' => 1]]], 1, 'member', ['apply_all' => true])->assertOk();

        $two = $this->cards->settings('member', 2);
        $this->assertSame(config('id_cards.member.defaults')[2], $two['artId']);
        $this->assertEquals(20, $two['place']['name']['x']);
        $this->assertSame([], $this->cards->settings('rider', 0)['place'], 'บัตรไรเดอร์ต้องไม่ถูกแก้ตาม');
    }

    public function test_admin_uploads_a_background_and_small_or_fake_images_are_refused(): void
    {
        $this->actingAs($this->admin());
        $path = $this->postJson(route('admin.id-card.upload-background'), ['image' => UploadedFile::fake()->image('bg.jpg', 1900, 1240)])->assertOk()->json('path');
        $this->save(['artId' => 'navy', 'upload' => $path])->assertOk();
        $this->assertSame($path, $this->cards->settings('member', 0)['upload']);

        $this->postJson(route('admin.id-card.upload-background'), ['image' => UploadedFile::fake()->image('s.jpg', 300, 200)])->assertUnprocessable();
        $this->postJson(route('admin.id-card.upload-background'), ['image' => UploadedFile::fake()->create('x.php', 5, 'text/php')])->assertUnprocessable();

        Storage::disk('public')->delete($path);
        $this->assertNull($this->cards->settings('member', 0)['upload'], 'ไฟล์หาย ต้องกลับไปใช้ลายมาตรฐาน');
    }

    public function test_members_and_guests_cannot_change_a_design_or_open_other_cards(): void
    {
        $member = $this->member();
        $this->save(['artId' => 'gold'])->assertUnauthorized();
        $this->actingAs($member);
        $before = IdCardSetting::whereNotNull('design')->count();

        $this->assertNotSame(200, $this->save(['artId' => 'gold'])->status());
        $this->assertNotSame(200, $this->get(route('admin.id-card.designer'))->status());
        $this->assertNotSame(200, $this->get(route('admin.id-card.view-user', $this->member()))->status());
        $this->post(route('admin.id-card.reissue', $member), ['type' => 'member']);
        $this->assertDatabaseCount('id_cards', 0);
        $this->assertSame($before, IdCardSetting::whereNotNull('design')->count());
    }

    // ── หน้าของผู้ใช้ ─────────────────────────────────────

    public function test_member_page_shows_the_card_and_keeps_one_token(): void
    {
        $member = $this->member($this->rank(1));
        $code = MlmMember::where('user_id', $member->id)->value('member_code');

        foreach ([1, 2] as $visit) {
            $this->actingAs($member)->get(route('user.ranks.id-card'))->assertOk()->assertSee($code)->assertSee('tpIdCard(', false)->assertDontSee(self::PHONE);
        }
        $this->assertSame(1, IdCard::where('user_id', $member->id)->count());
    }

    public function test_only_an_approved_rider_gets_a_rider_card(): void
    {
        $rider = $this->rider();
        $this->actingAs($rider->user)->get(route('user.rider.card'))->assertOk()
            ->assertSee($this->cards->riderCode($rider))->assertSee(route('user.rider.card'), false)->assertDontSee(self::ID_NUMBER);
        $this->get(route('user.rider.card.photo'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        foreach (['pending', 'suspended', 'rejected'] as $status) {
            $other = $this->rider($status);
            $this->actingAs($other->user)->get(route('user.rider.card'))->assertRedirect(route('user.rider.dashboard'));
            $this->get(route('user.rider.card.photo'))->assertNotFound();
        }
        $this->actingAs($this->member())->get(route('user.rider.card'))->assertRedirect();
        $this->assertSame(1, IdCard::where('type', 'rider')->count());
    }

    public function test_owner_adjusts_the_photo_on_the_card_and_a_new_photo_starts_over(): void
    {
        $rider = $this->rider();
        $crop = ['z' => 1.8, 'x' => 0.25, 'y' => 0.6];
        $shown = fn () => $this->cards->riderBundle($rider->fresh())['data']['crop'];
        $this->assertNull($shown());

        $this->actingAs($rider->user)->postJson(route('user.rider.card.crop'), ['z' => 9, 'x' => -1, 'y' => 'a'])->assertJsonValidationErrors(['z', 'x', 'y']);
        $this->postJson(route('user.rider.card.crop'), $crop)->assertOk();
        $this->assertSame($crop, $shown());
        $this->get(route('user.rider.card'))->assertOk()->assertSee('ปรับรูปบนบัตร');
        // ออก QR ใหม่แล้วตำแหน่งรูปยังอยู่
        $this->cards->reissue($rider->user, 'rider');
        $this->assertSame($crop, $shown());

        $path = 'riders/test/new-face.jpg';
        Storage::disk('local')->put($path, UploadedFile::fake()->image('new.jpg', 900, 1200)->getContent());
        $rider->forceFill(['profile_image' => $path])->save();
        $this->assertNull($shown());

        // ไม่มีรูป / ไม่ใช่ไรเดอร์ที่อนุมัติแล้ว → บันทึกไม่ได้
        $member = $this->member();
        $this->actingAs($member)->postJson(route('user.ranks.id-card.crop'), $crop)->assertStatus(422);
        $this->postJson(route('user.rider.card.crop'), $crop)->assertNotFound();
    }

    // ── ตรวจบัตรจาก QR ─────────────────────────────────────

    public function test_scanning_a_valid_card_shows_who_it_belongs_to_and_nothing_private(): void
    {
        $member = $this->member($this->rank(1));
        $response = $this->scan($member, 'member')->assertOk()->assertSee('บัตรสมาชิกใช้ได้')->assertSee('สมชาย บัตรทดสอบ');
        $response->assertDontSee(self::PHONE)->assertDontSee($member->email);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', $response->headers->get('X-Robots-Tag'));

        $rider = $this->rider();
        $this->scan($rider->user, 'rider')->assertOk()->assertSee('บัตรไรเดอร์ใช้ได้')->assertSee('ไรเดอร์ บัตรทดสอบ')->assertSee('1กข 1234')
            ->assertDontSee(self::ID_NUMBER)->assertDontSee(self::PHONE)->assertDontSee($rider->user->email);
        $this->get(route('id-card.verify.photo', IdCard::where('type', 'rider')->value('token')))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_a_suspended_owner_makes_the_card_fail_without_revealing_the_name(): void
    {
        $rider = $this->rider();
        $token = $this->cards->issue($rider->user, 'rider')->token;
        $rider->forceFill(['status' => 'suspended'])->save();
        $this->scan($rider->user, 'rider')->assertOk()->assertSee('บัตรไรเดอร์นี้ใช้ไม่ได้')->assertDontSee('ไรเดอร์ บัตรทดสอบ')->assertDontSee('1กข 1234');
        $this->get(route('id-card.verify.photo', $token))->assertNotFound();

        $blocked = $this->member();
        $blocked->forceFill(['blocked_at' => now()])->save();
        $this->scan($blocked, 'member')->assertOk()->assertSee('บัตรสมาชิกนี้ใช้ไม่ได้')->assertDontSee('สมชาย');
        $this->scan($this->member(status: 'suspended'), 'member')->assertOk()->assertSee('บัตรสมาชิกนี้ใช้ไม่ได้')->assertDontSee('สมชาย');
    }

    public function test_reissue_kills_the_old_qr_and_unknown_codes_explain_themselves(): void
    {
        $member = $this->member();
        $old = $this->cards->issue($member, 'member')->token;
        $this->actingAs($this->admin())->post(route('admin.id-card.reissue', $member), ['type' => 'member'])->assertRedirect();

        $this->get(route('id-card.verify', $old))->assertNotFound()->assertSee('ไม่พบบัตรนี้')->assertDontSee('สมชาย');
        $this->scan($member, 'member')->assertOk()->assertSee('บัตรสมาชิกใช้ได้');
        $this->assertNotSame($old, IdCard::where('user_id', $member->id)->value('token'));
    }

    public function test_purging_an_account_removes_its_cards_and_cached_photo(): void
    {
        $rider = $this->rider();
        $token = $this->cards->issue($rider->user, 'rider')->token;
        $this->get(route('id-card.verify.photo', $token))->assertOk();
        $this->assertNotEmpty(Storage::disk('local')->allFiles('id-cards/riders/'.$rider->id));

        $this->cards->purge($rider->user_id);

        $this->get(route('id-card.verify', $token))->assertNotFound();
        $this->assertEmpty(Storage::disk('local')->allFiles('id-cards/riders/'.$rider->id));
    }
}
