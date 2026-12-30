<?php

namespace Tests\Feature;

use App\Models\MarketingMaterial;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Services\GpSplitService;
use App\Services\MarketingLibraryService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApprovalsWorld;
use Tests\TestCase;

/**
 * คลังสื่อการตลาด: ใครเห็นอะไร โหลดอะไรได้ แอดมินจัดการได้ และคลิปต้องอยู่ในช่องไทยพร้อม
 */
class MarketingLibraryTest extends TestCase
{
    use BuildsApprovalsWorld;
    use RefreshDatabase;

    /** รหัสสมมติ — ห้ามใส่รหัสคลิปภายในจริงในโค้ด (repo เป็นสาธารณะ) */
    private const INTERNAL_CLIP = 'INTERNAL_01';

    private const PDF = "%PDF-1.4\n%ทดสอบ\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        // CI โหลดฐานข้อมูลจาก schema dump (มีแต่โครงตาราง) คลิปที่ migration ใส่ให้จึงไม่มี ต้องใส่เอง
        $this->library()->seedClips();
    }

    private function library(): MarketingLibraryService
    {
        return app(MarketingLibraryService::class);
    }

    /** สมาชิกที่เชื่อม LINE แล้ว (หน้า /user บังคับเชื่อมก่อนทุกหน้า) */
    private function user(): User
    {
        return User::factory()->create(['role' => 'user', 'line_user_id' => 'U'.Str::random(32)]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_super_admin' => true, 'line_user_id' => 'U'.Str::random(32)]);
    }

    /** @param  array<int, string>  $audiences */
    private function document(array $audiences, string $title = 'แผ่นพับทดสอบ', array $attrs = []): MarketingMaterial
    {
        $slug = 'test-'.Str::lower(Str::random(8));
        $path = 'marketing-library/'.$slug.'/abcdefghijkl.pdf';
        Storage::disk('local')->put($path, self::PDF);

        return MarketingMaterial::create(array_merge([
            'slug' => $slug, 'kind' => 'file', 'category' => 'leaflet', 'title' => $title, 'audiences' => $audiences,
            'files' => [['key' => 'abcdefghijkl', 'label' => 'PDF A4', 'path' => $path, 'name' => 'แผ่นพับ: ไทย/พร้อม', 'mime' => 'application/pdf', 'size' => strlen(self::PDF)]],
        ], $attrs));
    }

    private function internalClip(): MarketingMaterial
    {
        return MarketingMaterial::create([
            'slug' => 'clip-internal', 'kind' => 'clip', 'category' => 'internal', 'title' => 'คลิปทีม', 'audiences' => ['keyman'], 'youtube_id' => self::INTERNAL_CLIP,
        ]);
    }

    private function fileUrl(MarketingMaterial $m, string $key = 'abcdefghijkl'): string
    {
        return route('user.marketing.library.file', [$m, $key]);
    }

    private function member(User $user, string $type): void
    {
        MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $this->planId(), 'member_code' => 'T'.$user->id.Str::upper(Str::random(4)), 'status' => 'active', 'member_type' => $type,
        ]);
    }

    private function planId(): int
    {
        return (int) (MlmPlan::query()->value('id') ?? MlmPlan::create(['name' => 'แผนทดสอบ', 'slug' => 'plan-'.Str::lower(Str::random(6)), 'type' => 'unilevel', 'is_active' => true])->id);
    }

    public function test_access_groups_follow_the_real_status_of_the_account(): void
    {
        $plain = $this->user();
        $this->assertSame(['member'], $this->library()->audiencesFor($plain));

        $seller = $this->user();
        $store = $this->makePendingStore($seller);
        $this->assertSame(['member'], $this->library()->audiencesFor($seller), 'ร้านที่ยังไม่อนุมัติยังไม่ได้สิทธิ์ร้านค้า');
        $store->forceFill(['status' => 'active', 'is_active' => true])->save();
        $this->assertSame(['member', 'seller'], $this->library()->audiencesFor($seller));
        $store->forceFill(['status' => 'suspended'])->save();
        $this->assertSame(['member'], $this->library()->audiencesFor($seller), 'ร้านถูกระงับเสียสิทธิ์ทันที');

        $rider = $this->makeRiderApplicant([], false);
        $this->assertSame(['member'], $this->library()->audiencesFor($rider->user));
        Rider::whereKey($rider->id)->update(['status' => 'approved']);
        $this->assertSame(['member', 'rider'], $this->library()->audiencesFor($rider->user));

        $consumer = $this->user();
        $this->member($consumer, MlmMember::TYPE_CONSUMER);
        $this->assertSame(['member'], $this->library()->audiencesFor($consumer));
        $business = $this->user();
        $this->member($business, MlmMember::TYPE_BUSINESS);
        $this->assertSame(['member', 'business'], $this->library()->audiencesFor($business));
    }

    public function test_only_company_approved_people_get_keyman_documents(): void
    {
        [$manager, $gpKeyman, $claimer, $ceo] = array_map(fn () => $this->user(), range(1, 4));
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$manager->id]), 'json');
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([$gpKeyman->id]), 'json');
        Setting::set(GpSplitService::KEY_CEO_USER_ID, (string) $ceo->id);
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        // จองเขตเองบนแผนที่ (เปิดให้ทุกคนลองจอง) แต่บริษัทยังไม่อนุมัติ
        ZoneClaim::create(['amp_code' => '1001', 'pro_code' => '10', 'user_id' => $claimer->id]);
        $this->app->forgetScopedInstances();

        $this->assertSame(['member', 'business', 'keyman'], $this->library()->audiencesFor($manager));
        $this->assertSame(['member', 'business', 'keyman'], $this->library()->audiencesFor($gpKeyman));
        $this->assertSame(['member'], $this->library()->audiencesFor($claimer));
        $this->assertSame(array_keys(config('marketing_library.audiences')), $this->library()->audiencesFor($ceo));

        $doc = $this->document(['keyman']);
        $this->actingAs($claimer)->get($this->fileUrl($doc))->assertForbidden();
        $this->actingAs($manager)->get($this->fileUrl($doc))->assertOk();
    }

    /** เจ้าของสั่ง 2026-12-23: เอกสารภายในและของคีย์แมน คนทั่วไปยังโหลดไม่ได้ */
    public function test_internal_and_keyman_files_stay_closed_to_everyone_else(): void
    {
        $seller = $this->user();
        $this->makePendingStore($seller, ['status' => 'active', 'is_active' => true]);
        $riderUser = $this->user();
        Rider::whereKey($this->makeRiderApplicant([], false)->id)->update(['status' => 'approved', 'user_id' => $riderUser->id]);
        $business = $this->user();
        $this->member($business, MlmMember::TYPE_BUSINESS);
        $everyone = array_keys(config('marketing_library.audiences'));

        // ต่อให้มีใครติ๊กครบทุกกลุ่มใน DB หมวดภายใน/คีย์แมนก็ยังปิด
        foreach (['keyman', 'internal'] as $category) {
            $doc = $this->document($everyone, 'ความลับ '.$category, ['category' => $category, 'cover_path' => 'marketing-library/x.jpg']);
            $this->get($this->fileUrl($doc))->assertRedirect();
            foreach ([$this->user(), $seller, $riderUser, $business] as $user) {
                $this->actingAs($user)->get($this->fileUrl($doc))->assertForbidden();
                $this->actingAs($user)->get($this->fileUrl($doc).'?view=1')->assertForbidden();
                $this->actingAs($user)->get(route('user.marketing.library.cover', $doc))->assertForbidden();
                $this->actingAs($user)->get(route('user.marketing.library.index'))->assertOk()->assertDontSee('ความลับ');
            }
            auth()->logout();
        }

        $form = ['kind' => 'file', 'title' => 'คู่มือ', 'category' => 'keyman', 'is_active' => 1, 'uploads' => [UploadedFile::fake()->createWithContent('a.pdf', self::PDF)]];
        $this->actingAs($this->admin())->post(route('admin.marketing-library.store'), $form + ['audiences' => ['keyman', 'member']])->assertSessionHasErrors('audiences');
        $this->assertDatabaseMissing('marketing_materials', ['title' => 'คู่มือ']);
    }

    public function test_page_lists_only_what_the_member_may_download(): void
    {
        $this->document(['member'], 'เอกสารของทุกคน');
        $this->document(['keyman'], 'เอกสารคีย์แมน');
        $this->document(['member'], 'เอกสารที่ซ่อน', ['is_active' => false]);
        $this->internalClip();

        $this->actingAs($this->user())->get(route('user.marketing.library.index'))
            ->assertOk()
            ->assertSee('เอกสารของทุกคน')
            ->assertDontSee('เอกสารคีย์แมน')
            ->assertDontSee('เอกสารที่ซ่อน')
            ->assertSee('https://www.youtube.com/@thaiprompt', false)
            ->assertDontSee(self::INTERNAL_CLIP, false);

        $this->actingAs($this->admin())->get(route('user.marketing.library.index'))->assertOk()->assertSee('เอกสารคีย์แมน')->assertSee(self::INTERNAL_CLIP, false);
    }

    public function test_download_checks_access_every_time_and_counts(): void
    {
        $doc = $this->document(['member']);
        $user = $this->user();

        $this->get($this->fileUrl($doc))->assertRedirect();

        $response = $this->actingAs($user)->get($this->fileUrl($doc))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertSame(self::PDF, file_get_contents($response->baseResponse->getFile()->getPathname()));

        // เปิดดูไม่นับเป็นการโหลด
        $view = $this->actingAs($user)->get($this->fileUrl($doc).'?view=1')->assertOk();
        $this->assertStringNotContainsString('attachment', (string) $view->headers->get('Content-Disposition'));
        $this->assertSame(1, $doc->fresh()->download_count);

        // แอดมินเปลี่ยนสิทธิ์/ซ่อน → ลิงก์เดิมใช้ไม่ได้ทันที
        $doc->update(['audiences' => ['executive']]);
        $this->actingAs($user)->get($this->fileUrl($doc))->assertForbidden();
        $doc->update(['audiences' => ['member'], 'is_active' => false]);
        $this->actingAs($user)->get($this->fileUrl($doc))->assertForbidden();

        $doc->update(['is_active' => true]);
        $this->actingAs($user)->get($this->fileUrl($doc, 'zzzzzzzzzzzz'))->assertNotFound();
    }

    public function test_a_file_path_outside_the_library_folder_is_never_served(): void
    {
        Storage::disk('local')->put('secret.pdf', self::PDF);
        Storage::disk('local')->makeDirectory('marketing-library');
        $doc = $this->document(['member']);
        foreach (['secret.pdf', 'marketing-library/../secret.pdf', 'marketing-library'] as $path) {
            $doc->update(['files' => [['key' => 'abcdefghijkl', 'label' => 'x', 'path' => $path, 'name' => 'x', 'mime' => 'application/pdf', 'size' => 1]]]);
            $this->actingAs($this->user())->get($this->fileUrl($doc))->assertNotFound();
        }
    }

    public function test_admin_adds_edits_hides_and_deletes_a_document(): void
    {
        $admin = $this->admin();
        $base = ['kind' => 'file', 'title' => 'สไลด์ใหม่', 'category' => 'deck', 'audiences' => ['business', 'keyman'], 'sort_order' => 5, 'is_active' => 1];

        $this->actingAs($admin)->post(route('admin.marketing-library.store'), $base)->assertSessionHasErrors('uploads');
        $this->actingAs($admin)->post(route('admin.marketing-library.store'), $base + ['uploads' => [UploadedFile::fake()->createWithContent('หลอก.pdf', '<html>')]])->assertSessionHasErrors('uploads.0');
        $this->actingAs($admin)->post(route('admin.marketing-library.store'), $base + ['uploads' => [UploadedFile::fake()->createWithContent('หลอก.php', '<?php')]])->assertSessionHasErrors('uploads.0');
        $this->actingAs($admin)->post(route('admin.marketing-library.store'), ['audiences' => []] + $base)->assertSessionHasErrors('audiences');

        $this->actingAs($admin)->post(route('admin.marketing-library.store'), $base + ['uploads' => [
            UploadedFile::fake()->createWithContent('ฉบับ A4.pdf', self::PDF), UploadedFile::fake()->image('หน้าแรก.jpg', 1200, 800),
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $doc = MarketingMaterial::where('title', 'สไลด์ใหม่')->firstOrFail();
        $this->assertSame(['ฉบับ A4', 'หน้าแรก'], array_column($doc->files, 'label'));
        $this->assertNotNull($doc->cover_path, 'ใช้รูปแรกเป็นปกให้เอง');
        [$pdf, $jpg] = $doc->files;
        $this->actingAs($admin)->get(route('admin.marketing-library.index'))->assertOk()->assertSee('สไลด์ใหม่');
        $this->actingAs($admin)->get(route('admin.marketing-library.edit', $doc))->assertOk()->assertSee('ฉบับ A4');
        $this->actingAs($admin)->get(route('user.marketing.library.cover', $doc))->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'max-age=86400, private');

        $edit = ['title' => 'สไลด์ฉบับแก้', 'labels' => [$jpg['key'] => 'รูปด้านนอก'], 'remove' => [$pdf['key']]] + $base;
        $this->actingAs($admin)->put(route('admin.marketing-library.update', $doc), $edit)->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame(['รูปด้านนอก'], array_column($doc->files, 'label'));
        Storage::disk('local')->assertMissing($pdf['path']);
        Storage::disk('local')->assertExists($jpg['path']);

        // ลบไฟล์สุดท้ายโดยไม่ใส่ไฟล์ใหม่ไม่ได้
        $this->actingAs($admin)->put(route('admin.marketing-library.update', $doc), ['remove' => [$jpg['key']]] + $base)->assertSessionHasErrors('uploads');
        Storage::disk('local')->assertExists($jpg['path']);

        $this->actingAs($admin)->post(route('admin.marketing-library.toggle', $doc))->assertRedirect();
        $this->assertFalse($doc->fresh()->is_active);
        $this->actingAs($admin)->delete(route('admin.marketing-library.destroy', $doc))->assertRedirect();
        $this->assertSoftDeleted($doc);
        Storage::disk('local')->assertMissing($jpg['path']);

        $this->actingAs($this->user())->get('/admin/marketing-library')->assertStatus(302);
        $this->assertSame(0, MarketingMaterial::where('title', 'สไลด์ใหม่')->count());
    }

    public function test_a_clip_must_belong_to_the_thai_prompt_channel(): void
    {
        $admin = $this->admin();
        $form = ['kind' => 'clip', 'youtube' => 'https://youtu.be/AAAAAAAAAAA', 'category' => 'brand', 'audiences' => ['member'], 'is_active' => 1];
        $post = fn (array $extra = []) => $this->actingAs($admin)->post(route('admin.marketing-library.store'), $extra + $form);

        Http::fake(['www.youtube.com/oembed*' => Http::sequence()
            ->push(['title' => 'เพลงคนอื่น', 'author_name' => 'Other', 'author_url' => 'https://www.youtube.com/@other'])
            ->push('', 404)
            ->push('', 500)
            ->push(['title' => 'คลิปใหม่ของเรา', 'author_name' => 'Thai Prompt', 'author_url' => 'https://www.youtube.com/@thaiprompt'])
            ->push(['title' => 'ชื่อจาก YouTube', 'author_name' => 'Thai Prompt', 'author_url' => 'https://www.youtube.com/@thaiprompt'])
            ->push(['title' => 'คลิปใหม่ของเรา', 'author_name' => 'Thai Prompt', 'author_url' => 'https://www.youtube.com/@thaiprompt'])]);

        foreach (range(1, 3) as $ignored) {
            $post()->assertSessionHasErrors('youtube');
        }
        $post(['youtube' => 'https://example.com/x'])->assertSessionHasErrors('youtube');
        $post(['youtube' => 'https://youtu.be/OxC_1rogvHY'])->assertSessionHasErrors('youtube'); // มีในคลังแล้ว
        $this->assertDatabaseMissing('marketing_materials', ['youtube_id' => 'AAAAAAAAAAA']);

        $post(['is_short' => 1])->assertSessionHasNoErrors();
        $clip = MarketingMaterial::where('youtube_id', 'AAAAAAAAAAA')->firstOrFail();
        $this->assertSame('คลิปใหม่ของเรา', $clip->title);
        $this->assertSame('https://www.youtube.com/shorts/AAAAAAAAAAA', $clip->youtubeUrl());

        // แก้ชื่ออย่างเดียวไม่ต้องถาม YouTube ซ้ำ
        $this->actingAs($admin)->put(route('admin.marketing-library.update', $clip), ['title' => 'ชื่อใหม่'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('ชื่อใหม่', $clip->fresh()->title);
        Http::assertSentCount(4);

        // เว้นชื่อว่าง = เอาชื่อปัจจุบันจาก YouTube
        $this->actingAs($admin)->put(route('admin.marketing-library.update', $clip), ['title' => ''] + $form)->assertSessionHasNoErrors();
        $this->assertSame('ชื่อจาก YouTube', $clip->fresh()->title);

        // ลบแล้วเพิ่มคลิปเดิมใหม่ได้
        $this->actingAs($admin)->delete(route('admin.marketing-library.destroy', $clip))->assertRedirect();
        $post(['title' => 'เพิ่มใหม่'])->assertSessionHasNoErrors();
        $this->assertSame(1, MarketingMaterial::withTrashed()->where('youtube_id', 'AAAAAAAAAAA')->count());
    }

    /** บันทึกไม่ผ่าน กล่องที่เอาติ๊กออกแล้วต้องไม่กลับมาติ๊กเอง (ไม่งั้นกดบันทึกอีกครั้ง = เปิดให้ทุกคน) */
    public function test_unticked_boxes_stay_unticked_after_a_failed_save(): void
    {
        $clip = MarketingMaterial::where('kind', 'clip')->where('is_short', true)->firstOrFail();
        $url = route('admin.marketing-library.edit', $clip);
        $html = $this->actingAs($this->admin())->from($url)->followingRedirects()
            ->put(route('admin.marketing-library.update', $clip), ['youtube' => $clip->youtubeUrl(), 'category' => 'brand', 'is_short' => 0, 'is_active' => 0])
            ->assertOk()->assertSee('เลือกอย่างน้อย 1 กลุ่ม')->getContent();
        foreach (['is_short', 'audiences[]', 'is_active'] as $name) {
            $this->assertDoesNotMatchRegularExpression('/type="checkbox"[^>]*name="'.preg_quote($name, '/').'"[^>]*\schecked/', $html, $name);
        }
    }

    public function test_an_automatic_cover_follows_the_file_but_a_chosen_cover_stays(): void
    {
        $admin = $this->admin();
        $base = ['kind' => 'file', 'title' => 'โปสเตอร์', 'category' => 'image', 'audiences' => ['member'], 'is_active' => 1];
        $image = fn (string $name) => UploadedFile::fake()->image($name, 300, 400);
        $save = fn (MarketingMaterial $m, array $data) => $this->actingAs($admin)->put(route('admin.marketing-library.update', $m), $data + $base)->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('admin.marketing-library.store'), $base + ['uploads' => [$image('v1.jpg')]])->assertSessionHasNoErrors();
        $doc = MarketingMaterial::where('title', 'โปสเตอร์')->firstOrFail();
        $first = $doc->cover_path;
        $this->assertTrue($doc->cover_is_auto);

        $save($doc, ['remove' => [$doc->files[0]['key']], 'uploads' => [$image('v2.jpg')]]);
        $second = $doc->refresh()->cover_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        // เปลี่ยนเป็น PDF: ทำปกเองไม่ได้ ต้องไม่โชว์ปกของฉบับเก่า
        $save($doc, ['remove' => [$doc->files[0]['key']], 'uploads' => [UploadedFile::fake()->createWithContent('v3.pdf', self::PDF)]]);
        $this->assertNull($doc->refresh()->cover_path);

        $save($doc, ['cover' => $image('cover.jpg')]);
        $chosen = $doc->refresh()->cover_path;
        $this->assertFalse($doc->cover_is_auto);
        $save($doc, ['remove' => [$doc->files[0]['key']], 'uploads' => [$image('v4.jpg')]]);
        $this->assertSame($chosen, $doc->refresh()->cover_path);
        $save($doc, ['remove_cover' => 1]);
        $this->assertNull($doc->refresh()->cover_path);
        Storage::disk('local')->assertMissing($chosen);
    }

    public function test_first_clips_are_seeded_once_and_admin_changes_stay(): void
    {
        $this->library()->seedClips();
        $count = MarketingMaterial::where('kind', 'clip')->count();
        $this->assertGreaterThanOrEqual(count(config('marketing_library.clips')), $count);
        MarketingMaterial::where('youtube_id', 'OxC_1rogvHY')->update(['title' => 'แอดมินแก้ชื่อ']);

        $this->assertSame(0, $this->library()->seedClips());
        $this->assertSame('แอดมินแก้ชื่อ', MarketingMaterial::where('youtube_id', 'OxC_1rogvHY')->value('title'));

        // repo เป็นสาธารณะ: คลิปที่ใส่ใน config ต้องเป็นคลิปที่ทุกคนดูได้เท่านั้น
        foreach (config('marketing_library.clips') as $clip) {
            $this->assertSame(['member'], $clip[5]);
            $this->assertNotContains($clip[1], config('marketing_library.restricted_categories'));
        }

        // แอดมินลบแล้ว seed รอบหน้าต้องไม่เอากลับมา
        MarketingMaterial::where('youtube_id', 'OxC_1rogvHY')->firstOrFail()->delete();
        $this->assertSame(0, $this->library()->seedClips());
        $this->assertSame(0, MarketingMaterial::where('youtube_id', 'OxC_1rogvHY')->count());
    }

    public function test_import_command_checks_everything_first_then_replaces_files(): void
    {
        $folder = sys_get_temp_dir().'/mkt-'.Str::random(8);
        mkdir($folder.'/a', 0777, true);
        file_put_contents($folder.'/a/x.pdf', self::PDF);
        $item = ['slug' => 'leaflet-x', 'title' => 'แผ่นพับ X', 'category' => 'leaflet', 'audiences' => ['member'], 'sort' => 3, 'files' => [['label' => 'PDF', 'path' => 'a/x.pdf', 'name' => 'X']]];
        $write = fn (array $items) => file_put_contents($folder.'/manifest.json', json_encode($items));

        $write([$item, ['slug' => 'bad', 'files' => [['path' => '../outside.pdf']]] + $item]);
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertFailed();
        $this->assertDatabaseMissing('marketing_materials', ['slug' => 'leaflet-x']);

        $write([$item]);
        $this->artisan('marketing:library-import', ['folder' => $folder, '--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseMissing('marketing_materials', ['slug' => 'leaflet-x']);
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertSuccessful();
        $doc = MarketingMaterial::where('slug', 'leaflet-x')->firstOrFail();
        $old = $doc->files[0]['path'];

        // แอดมินปรับสิทธิ์แล้ว นำเข้าฉบับใหม่ต้องไม่เปิดกลับ
        $doc->update(['audiences' => ['keyman'], 'is_active' => false]);
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertSuccessful();
        $doc->refresh();
        $this->assertSame(['keyman'], $doc->audiences);
        $this->assertFalse($doc->is_active);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($doc->files[0]['path']);

        // ไฟล์ ชื่อปุ่ม และปกที่แอดมินเพิ่ม/แก้เอง ต้องอยู่ครบหลังนำเข้าฉบับใหม่
        $this->actingAs($this->admin())->put(route('admin.marketing-library.update', $doc), [
            'title' => 'ชื่อที่แอดมินตั้ง', 'category' => 'leaflet', 'audiences' => ['member'], 'labels' => [$doc->files[0]['key'] => 'ปุ่มที่แอดมินตั้ง'],
            'uploads' => [UploadedFile::fake()->createWithContent('ฉบับอังกฤษ.pdf', self::PDF)], 'cover' => UploadedFile::fake()->image('c.jpg', 300, 300),
        ])->assertSessionHasNoErrors();
        $cover = $doc->refresh()->cover_path;
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertSuccessful();
        $doc->refresh();
        $this->assertSame('ชื่อที่แอดมินตั้ง', $doc->title);
        $this->assertSame(['ปุ่มที่แอดมินตั้ง', 'ฉบับอังกฤษ'], array_column($doc->files, 'label'));
        $this->assertSame($cover, $doc->cover_path);
        array_map(fn ($f) => Storage::disk('local')->assertExists($f['path']), $doc->files);

        // แอดมินถอนเอกสารแล้ว นำเข้าชุดเดิมต้องไม่เปิดกลับเอง
        $this->delete(route('admin.marketing-library.destroy', $doc))->assertRedirect();
        $this->artisan('marketing:library-import', ['folder' => $folder])->expectsOutputToContain('แอดมินลบไปแล้ว')->assertSuccessful();
        $this->assertSoftDeleted($doc);
        $this->artisan('marketing:library-import', ['folder' => $folder, '--restore' => true])->assertSuccessful();
        $this->assertSame('แผ่นพับ X', MarketingMaterial::where('slug', 'leaflet-x')->firstOrFail()->title);

        // คลิปภายในเข้าทางชุดนำเข้า และหมวดภายในเปิดให้คนทั่วไปไม่ได้
        Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'x', 'author_url' => 'https://www.youtube.com/@thaiprompt'])]);
        $clip = ['kind' => 'clip', 'slug' => 'clip-team', 'title' => 'คลิปทีม', 'category' => 'internal', 'audiences' => ['member'], 'youtube_id' => self::INTERNAL_CLIP, 'duration' => 61];
        $write([$clip]);
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertFailed();
        $write([['audiences' => ['keyman']] + $clip]);
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertSuccessful();
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertSuccessful();
        $this->assertSame(['keyman'], MarketingMaterial::where('youtube_id', self::INTERNAL_CLIP)->sole()->audiences);

        // ข้อมูลที่ฐานข้อมูลรับไม่ได้ต้องถูกจับก่อนเริ่มเขียน
        $write([$item, ['slug' => 'long', 'title' => str_repeat('ก', 151)] + $item]);
        $this->artisan('marketing:library-import', ['folder' => $folder])->assertFailed();

        unlink($folder.'/a/x.pdf');
        unlink($folder.'/manifest.json');
        rmdir($folder.'/a');
        rmdir($folder);
    }

    /** ภารกิจจ่ายเหรียญและเงินจริง คลิปที่ปิดรางวัลต้องไม่นับ */
    public function test_watching_a_clip_without_rewards_never_moves_a_paid_quest(): void
    {
        $user = $this->user();
        DB::table('video_quests')->delete();
        $quest = DB::table('video_quests')->insertGetId(['name' => 'ดู 1 คลิป', 'type' => 'watch_videos', 'frequency' => 'daily', 'target_value' => 1, 'reward_coins' => 30, 'reward_money' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $channel = DB::table('video_channels')->insertGetId(['name' => 'ช่องทดสอบ', 'is_active' => true, 'reward_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        $video = DB::table('video_contents')->insertGetId(['channel_id' => $channel, 'title' => 'x', 'video_type' => 'youtube', 'video_id' => 'CCCCCCCCCCC', 'video_url' => 'https://www.youtube.com/watch?v=CCCCCCCCCCC', 'duration_seconds' => 60, 'is_active' => true, 'reward_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_video_watches')->insert(['user_id' => $user->id, 'video_id' => $video, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('video_watch_sessions')->insert(['user_id' => $user->id, 'video_id' => $video, 'session_token' => 'tok-1', 'started_at' => now()->subMinute(), 'heartbeats' => json_encode(array_map(fn ($i) => ['time' => now()->subSeconds(60 - $i * 15)->toDateTimeString()], range(0, 3))), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/video-rewards/watch/end', ['session_token' => 'tok-1', 'end_position' => 58])->assertOk();
        $this->assertDatabaseMissing('user_quest_progress', ['quest_id' => $quest]);
    }

    public function test_sample_clip_rows_move_to_our_channel_and_admin_rows_stay(): void
    {
        DB::table('video_contents')->delete();
        DB::table('video_channels')->delete();
        $row = ['is_active' => true, 'reward_enabled' => true, 'base_coins_per_video' => 5, 'created_at' => now(), 'updated_at' => now()];
        $sample = DB::table('video_channels')->insertGetId(['name' => 'ช่องการศึกษา', 'channel_url' => 'https://www.youtube.com/c/education'] + $row);
        $own = DB::table('video_channels')->insertGetId(['name' => 'ช่องที่แอดมินเพิ่ม', 'channel_url' => 'https://www.youtube.com/@someone'] + $row);
        $video = ['title' => 'x', 'video_type' => 'youtube', 'duration_seconds' => 9, 'is_active' => true, 'reward_enabled' => true, 'created_at' => now(), 'updated_at' => now()];
        DB::table('video_contents')->insert(['channel_id' => $sample, 'video_id' => 'example1', 'video_url' => 'https://www.youtube.com/watch?v=example1'] + $video);
        DB::table('video_contents')->insert(['channel_id' => $own, 'video_id' => 'BBBBBBBBBBB', 'video_url' => 'https://www.youtube.com/watch?v=BBBBBBBBBBB'] + $video);

        (require database_path('migrations/2026_12_23_181000_point_sample_videos_to_thaiprompt_channel.php'))->up();

        $this->assertDatabaseHas('video_channels', ['id' => $sample, 'channel_url' => 'https://www.youtube.com/@thaiprompt', 'reward_enabled' => false]);
        $this->assertDatabaseHas('video_channels', ['id' => $own, 'channel_url' => 'https://www.youtube.com/@someone', 'reward_enabled' => true]);
        $this->assertDatabaseHas('video_contents', ['video_id' => 'OxC_1rogvHY', 'reward_enabled' => false]);
        $this->assertDatabaseHas('video_contents', ['video_id' => 'BBBBBBBBBBB', 'reward_enabled' => true]);
        $this->assertDatabaseMissing('video_contents', ['video_id' => 'example1']);
    }

    public function test_watch_clips_api_returns_our_clips_without_fake_money(): void
    {
        $user = $this->user();
        $this->internalClip();
        $videos = $this->actingAs($user, 'sanctum')->getJson('/api/v1/mobile/watch-earn/videos')->assertOk()->json('data');
        $this->assertNotEmpty($videos);
        $ours = array_column(config('marketing_library.clips'), 0);
        foreach ($videos as $video) {
            $this->assertSame(0, $video['reward']);
            $this->assertContains(substr($video['url'], -11), $ours);
            $this->assertSame('🎬', $video['thumbnail'], 'แอปรุ่นเก่าพิมพ์ช่องนี้เป็นตัวหนังสือ');
            $this->assertStringStartsWith('https://i.ytimg.com/', $video['thumbnail_url']);
        }
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/mobile/watch-earn/earnings')->assertOk()->assertJsonPath('data.totalEarned', 0);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/mobile/watch-earn/submit', ['video_id' => '1', 'watch_duration' => 5])->assertOk()->assertJsonPath('data.reward', 0);
    }
}
