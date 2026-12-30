<?php

namespace Tests\Feature\Eve;

use App\Models\Setting;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Services\Eve\EveKnowledge;
use App\Services\Eve\EveZoneGuide;
use App\Services\FortuneAIService;
use App\Services\ZoneMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * น้อง Eve เลือกเขตผู้จัดการให้จากแชท เหลือแค่ผู้ใช้กดจอง (เจ้าของสั่ง 2026-12-25)
 */
class EveZoneGuideTest extends TestCase
{
    use BuildsEveMembers;
    use RefreshDatabase;

    private int $aiCalls = 0;

    private User $me;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->me = $this->eveUser(['name' => 'ฉันเอง']);
        $this->other = $this->eveUser(['name' => 'สมชาย']);
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->me->id, $this->other->id]), 'json', 'zone_map');
        $this->mock(FortuneAIService::class, function (MockInterface $mock) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturnUsing(function () {
                $this->aiCalls++;

                return ['response' => 'คำตอบจาก AI ค่ะ'];
            });
        });
    }

    private function claim(User $user, string ...$codes): void
    {
        ZoneManagerProfile::firstOrCreate(['user_id' => $user->id], ['display_name' => 'ผจก. '.$user->name, 'color' => '#A855F7']);
        foreach ($codes as $code) {
            ZoneClaim::create(['user_id' => $user->id, 'amp_code' => $code, 'pro_code' => substr($code, 0, 2)]);
        }
    }

    private function livesIn(string $district, string $province): void
    {
        ShippingAddress::create([
            'user_id' => $this->me->id, 'recipient_name' => 'ผู้รับ', 'phone_number' => '0800000000', 'address_line_1' => '99/9 ซอยลับ',
            'sub_district' => '-', 'district' => $district, 'province' => $province, 'postal_code' => '50180', 'country' => 'TH', 'is_default' => true,
        ]);
    }

    private function chat(?User $user, string $message, array $extra = []): array
    {
        if ($user) {
            $this->actingAs($user);
        }

        return $this->postJson('/eve/chat', ['message' => $message] + $extra)->assertOk()->assertJsonPath('success', true)->json('data');
    }

    /** @return array<string,array{0:string,1:string|null,2:string|null}> ข้อความ, หน้าอื่น, หน้าแผนที่ */
    public static function messages(): array
    {
        $rows = [
            ['อยากจองเขตแม่ริม', 'pick', 'pick'], ['เลือกเขตว่างให้หน่อย', 'pick', 'pick'], ['น้องอีฟช่วยเลือกเขตให้หน่อยสิ', 'pick', 'pick'],
            ['อยากดูแลเขตในเชียงใหม่', 'pick', 'pick'], ['เขตแม่ริมว่างไหม', 'pick', 'pick'], ['มีเขตไหนว่างบ้าง', 'pick', 'pick'],
            ['อยากเป็นผู้จัดการเขตเมืองเชียงใหม่', 'pick', 'pick'], ['ขอเขตใกล้บ้าน', 'pick', 'pick'], ['ดูแลแม่ริม', 'pick', 'pick'],
            ['แม่ริม เชียงใหม่', null, 'pick'], ['จองบางรักกับสาทร', null, 'pick'],
            ['ใครดูแลเขตบางรัก', 'who', 'who'], ['เขตบางรักมีคนดูแลหรือยัง', 'who', 'who'],
            ['เขตของฉันมีอะไรบ้าง', 'mine', 'mine'], ['ฉันดูแลเขตไหนอยู่', 'mine', 'mine'],
            ['ยกเลิกเขตแม่ริม', 'cancel', 'cancel'], ['ขอยกเลิกการจองเขต', 'cancel', 'cancel'],
            ['ผู้จัดการเขตคืออะไร', null, null], ['ผู้จัดการเขตได้เงินเท่าไหร่', null, null], ['จองเขตยังไง', null, null], ['จองเขตไม่ได้', null, null],
            ['ไม่อยากจองเขตแล้ว', null, null], ['จองโรงแรมที่เชียงใหม่', null, null], ['ร้านอาหารในเขตบางรัก', null, null], ['หาร้านแถวแม่ริม', null, null],
            ['ส่งของไปแม่ริมได้ไหม', null, null], ['อยากดูแลสุขภาพ', null, null], ['อยากดูแลผิว', null, null], ['หาหูฟังให้หน่อย', null, null], ['สวัสดี', null, null],
        ];

        return array_combine(array_column($rows, 0), $rows);
    }

    #[DataProvider('messages')]
    public function test_it_reads_what_the_member_wants(string $message, ?string $anywhere, ?string $onMap): void
    {
        $guide = app(EveZoneGuide::class);

        $this->assertSame($anywhere, $guide->intent($message), $message);
        $this->assertSame($onMap, $guide->intent($message, true), $message.' (หน้าแผนที่)');
    }

    public function test_a_free_zone_is_ready_to_book_and_eve_never_books_it(): void
    {
        $data = $this->chat($this->me, 'อยากจองเขตแม่ริม');

        $this->assertSame('5007', $data['zone']);
        $this->assertStringContainsString('ยังว่าง', $data['reply']);
        $this->assertSame('5007', $data['actions'][0]['zone']);
        $this->assertSame(route('user.zone-map.index', ['zone' => '5007', 'from' => 'eve']), $data['actions'][0]['url']);
        $this->assertSame(0, $this->aiCalls);
        $this->assertSame(0, ZoneClaim::count());
    }

    public function test_eve_chooses_near_home_without_repeating_the_address(): void
    {
        $this->livesIn('แม่ริม', 'เชียงใหม่');
        $this->claim($this->other, '5007');

        $data = $this->chat($this->me, 'เลือกเขตว่างให้หน่อย');

        $this->assertNotSame('5007', $data['zone']);
        $this->assertStringStartsWith('50', $data['zone']);
        $this->assertStringNotContainsString('ซอยลับ', $data['reply']);
        $this->assertCount(3, $data['actions']);

        $again = $this->chat($this->me, 'เลือกเขตอื่นให้หน่อย');
        $this->assertNotSame($data['zone'], $again['zone']);
    }

    public function test_a_taken_zone_names_the_manager_and_offers_the_nearest_free_one(): void
    {
        $this->claim($this->other, '5007');

        $data = $this->chat($this->me, 'อยากจองเขตแม่ริม');

        $this->assertStringContainsString('ผจก. สมชาย', $data['reply']);
        $this->assertStringStartsWith('50', $data['zone']);
        $this->assertNotSame('5007', $data['zone']);
    }

    public function test_without_an_address_eve_asks_and_a_short_answer_is_enough(): void
    {
        $asked = $this->chat($this->me, 'เลือกเขตว่างให้หน่อย');
        $this->assertStringContainsString(EveZoneGuide::ASK_PLACE, $asked['reply']);
        $this->assertNull($asked['zone']);

        $this->assertStringStartsWith('50', $this->chat($this->me, 'เชียงใหม่')['zone']);
        $this->assertSame(0, $this->aiCalls);
    }

    public function test_a_shared_name_is_asked_and_answered_by_province(): void
    {
        $asked = $this->chat($this->me, 'จองเขตจอมทอง');
        $this->assertStringContainsString(EveZoneGuide::ASK_WHICH, $asked['reply']);
        $this->assertCount(2, $asked['actions']);

        $this->assertSame('5002', $this->chat($this->me, 'เชียงใหม่')['zone']);
    }

    public function test_my_zones_and_cancel_only_show_my_own(): void
    {
        $this->claim($this->me, '5007');
        $this->claim($this->other, '1004');

        $this->assertSame('5007', $this->chat($this->me, 'ฉันดูแลเขตไหนอยู่')['zone']);
        $cancel = $this->chat($this->me, 'ยกเลิกเขตแม่ริม');
        $this->assertSame('5007', $cancel['zone']);
        $this->assertStringContainsString('ยกเลิกการจอง', $cancel['reply']);
        $this->assertStringContainsString('ไม่ใช่เขตที่คุณจองไว้', $this->chat($this->me, 'ยกเลิกเขตบางรัก')['reply']);
        $this->assertSame(2, ZoneClaim::count());
    }

    public function test_who_manages_a_zone_links_to_their_chat(): void
    {
        $this->claim($this->other, '1004');

        $data = $this->chat($this->eveUser(['name' => 'สมาชิกทั่วไป']), 'ใครดูแลเขตบางรัก');

        $this->assertStringContainsString('ผจก. สมชาย', $data['reply']);
        $this->assertSame(route('user.zone-map.index', ['chat' => $this->other->id]), $data['actions'][0]['url']);
    }

    public function test_people_who_cannot_book_are_told_so(): void
    {
        $data = $this->chat($this->eveUser(['name' => 'สมาชิกทั่วไป']), 'อยากจองเขตแม่ริม');

        $this->assertStringContainsString('กดเข้ารับการสอบ', $data['reply']);
        $this->assertStringNotContainsString('ไปกดจอง', json_encode($data['actions'], JSON_UNESCAPED_UNICODE));
        $this->assertContains(route('user.zone-map.qualification'), array_column($data['actions'], 'url'));

        // ปิดเกณฑ์คุณสมบัติ → เฉพาะคนที่บริษัทกำหนด
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map');
        $data = $this->chat($this->eveUser(['name' => 'สมาชิกอีกคน']), 'อยากจองเขตแม่ริม');
        $this->assertStringContainsString('บริษัทกำหนด', $data['reply']);
        $this->assertContains(route('user.tickets.create'), array_column($data['actions'], 'url'));
    }

    public function test_guests_are_asked_to_sign_in(): void
    {
        $this->claim($this->other, '5007');

        $data = $this->chat(null, 'ใครดูแลเขตแม่ริม');

        $this->assertStringContainsString('เข้าสู่ระบบ', $data['reply']);
        $this->assertStringNotContainsString('สมชาย', json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_plain_place_name_works_only_on_the_map_page(): void
    {
        $this->assertSame('5007', $this->chat($this->me, 'แม่ริม เชียงใหม่', ['page' => 'user.zone-map.index'])['zone']);
        $this->assertSame(0, $this->aiCalls);
    }

    public function test_questions_about_the_role_go_to_ai_with_the_real_rules(): void
    {
        $this->chat($this->me, 'ผู้จัดการเขตคืออะไร');
        $this->assertSame(1, $this->aiCalls);

        $block = app(EveKnowledge::class)->buildBlockFor('ผู้จัดการเขตคืออะไร');
        $this->assertStringContainsString('หนึ่งอำเภอมีผู้ดูแลได้หนึ่งคน', $block);
        $this->assertStringContainsString('สอบผ่านครบทุกหลักสูตร', $block);
        $this->assertStringContainsString('จองไว้เฉยๆ ยังไม่ได้ส่วนแบ่ง', $block);

        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        $this->assertStringContainsString('เปิดให้สมาชิกทุกคนจองได้', app(EveKnowledge::class)->buildBlockFor('ผู้จัดการเขตคืออะไร'));
    }

    public function test_a_broken_map_file_never_breaks_the_chat(): void
    {
        $this->mock(ZoneMapService::class, fn (MockInterface $m) => $m->shouldReceive('canClaim')->andThrow(new \RuntimeException('ไฟล์เสีย'))->getMock()->shouldIgnoreMissing());

        $this->assertStringContainsString('คำตอบจาก AI', $this->chat($this->me, 'เลือกเขตว่างให้หน่อย')['reply']);
    }
}
