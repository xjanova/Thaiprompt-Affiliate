<?php

namespace Tests\Feature\Eve;

use App\Models\MlmMember;
use App\Models\User;
use App\Services\Eve\EveBusinessUpgrade;
use App\Services\FortuneAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * น้อง Eve อัปเกรดเป็นนักธุรกิจให้จากแชท (เจ้าของสั่ง 2026-12-25) — บอกชัดทำเลย กำกวมถามก่อน ถามข้อมูลไม่แตะบัญชี
 */
class EveBusinessUpgradeTest extends TestCase
{
    use BuildsEveMembers;
    use RefreshDatabase;

    private int $aiCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function chat(?User $user, string $message, string $modelReply = 'ได้ค่ะ', array $extra = []): array
    {
        $this->mock(FortuneAIService::class, function (MockInterface $mock) use ($modelReply) {
            $mock->shouldReceive('chatWithCustomSystemPrompt')->andReturnUsing(function () use ($modelReply) {
                $this->aiCalls++;

                return ['response' => $modelReply];
            });
        });
        if ($user) {
            $this->actingAs($user);
        }

        return $this->postJson('/eve/chat', ['message' => $message] + $extra)->assertOk()->assertJsonPath('success', true)->json('data');
    }

    private function says(array $data): array
    {
        return array_column($data['actions'], 'say');
    }

    /** @return array<string,array{0:string,1:string|null}> */
    public static function messages(): array
    {
        $cases = [
            'do' => [
                'อัปเกรดเป็นนักธุรกิจให้หน่อย', 'อัพเกรดเป็นนักธุรกิจ', 'อยากเป็นนักธุรกิจ', 'อยากเป็นนักธุรกิจค่ะ', 'ขอเป็นนักธุรกิจครับ',
                'สมัครเป็นนักธุรกิจ', 'สมัครนักธุรกิจให้หน่อยค่ะ', 'ช่วยอัปเกรดไอดีเป็นนักธุรกิจให้หน่อยได้ไหมคะ', 'อัพเกรด ID ผมเป็นนักธุรกิจที',
                'น้อง Eve พี่อยากเป็นนักธุรกิจ', 'เปลี่ยนเป็นนักธุรกิจให้หน่อย', 'ยังไม่ได้เป็นนักธุรกิจ อยากเป็นนักธุรกิจเลย', 'อยากอัปเกรดเป็นนักธุรกิจตอนนี้เลย',
                'upgrade เป็น business ให้หน่อย', 'อยากเป็นนักธุระกิจ', 'ไม่มีรหัสผู้แนะนำ อัปเกรดเป็นนักธุรกิจให้หน่อย', 'ต้องการเปลี่ยนจากผู้บริโภคเป็นนักธุรกิจ',
            ],
            'ask' => [
                'อยากเป็นนักธุรกิจต้องทำยังไง', 'อัปเกรดเป็นนักธุรกิจได้ไหม', 'สนใจเป็นนักธุรกิจ', 'อัปเกรดไอดีให้หน่อย', 'อัพเกรดบัญชีให้หน่อยครับ',
                'ยังไม่เป็นนักธุรกิจ อัปเกรดให้หน่อย', 'อยากเป็นนักธุรกิจขายของออนไลน์', 'อัปเกรดเป็นนักธุรกิจไม่ได้', 'อัปเกรดเป็นนักธุรกิจเสียเงินไหม',
            ],
            'other' => ['เพื่อนอยากเป็นนักธุรกิจ', 'ช่วยอัปเกรดลูกทีมให้หน่อย อยากเป็นนักธุรกิจ'],
            'code' => ['อัปเกรดเป็นนักธุรกิจ มีรหัสผู้แนะนำ'],
            'none' => [
                'นักธุรกิจคืออะไร', 'อยากรู้เรื่องนักธุรกิจ', 'เป็นนักธุรกิจดีไหม', 'ไม่อยากเป็นนักธุรกิจ', 'อย่าเพิ่งอัปเกรดเป็นนักธุรกิจ', 'ยกเลิกนักธุรกิจ',
                'ฉันเป็นนักธุรกิจหรือยัง', 'ถ้าเป็นนักธุรกิจได้อะไรบ้าง', 'นักธุรกิจกับผู้บริโภคต่างกันยังไง', 'ผมเป็นนักธุรกิจ ขอสินเชื่อ', 'อัปเกรดเป็นนักธุรกิจแล้ว',
                'อัปเกรดแพ็กเกจร้านให้หน่อย', 'อยากอัปเกรดแรงค์', 'อยากได้ business card', 'หาหูฟังให้หน่อย', 'อัปเกรดคอม', 'ผังผู้บริหารคืออะไร', 'ตกลง', 'สวัสดี',
            ],
        ];

        $out = [];
        foreach ($cases as $intent => $messages) {
            foreach ($messages as $message) {
                $out[$message] = [$message, $intent === 'none' ? null : $intent];
            }
        }

        return $out;
    }

    #[DataProvider('messages')]
    public function test_it_reads_what_the_member_wants(string $message, ?string $expected): void
    {
        $this->assertSame($expected, app(EveBusinessUpgrade::class)->intent($message), $message);
    }

    public function test_one_clear_message_upgrades_without_ai(): void
    {
        $sponsor = $this->eveMember('คนชวน', 'MLMSPON0001', null, ['member_type' => MlmMember::TYPE_BUSINESS]);
        $me = $this->eveMember('ฉันเอง', 'MLMSELF0001', $sponsor);

        $data = $this->chat($me->user, 'อยากเป็นนักธุรกิจค่ะ');
        $this->assertTrue($data['upgraded']);
        $this->assertTrue($me->fresh()->isBusiness());
        $this->assertSame($sponsor->id, $me->fresh()->management_sponsor_id);
        $this->assertStringContainsString('เป็นนักธุรกิจแล้ว', $data['reply']);
        $this->assertStringContainsString('MLMSPON0001', $data['reply']);
        $this->assertContains(route('user.mlm.management'), array_column($data['actions'], 'url'));
        $this->assertSame(0, $this->aiCalls);
        $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $data['reply']);

        // พิมพ์ซ้ำ → บอกว่าเป็นอยู่แล้ว ไม่ต่อสายใหม่
        $again = $this->chat($me->user, 'อัปเกรดเป็นนักธุรกิจให้หน่อย');
        $this->assertStringContainsString('อยู่แล้ว', $again['reply']);
        $this->assertSame($sponsor->id, $me->fresh()->management_sponsor_id);
    }

    public function test_unclear_message_asks_first_then_ok_upgrades(): void
    {
        $me = $this->eveMember('ฉันเอง', 'MLMSELF0002');

        $ask = $this->chat($me->user, 'อยากเป็นนักธุรกิจต้องทำยังไง');
        $this->assertFalse($me->fresh()->isBusiness());
        $this->assertStringContainsString(EveBusinessUpgrade::ASK_LINE, $ask['reply']);
        $this->assertSame([EveBusinessUpgrade::SAY], $this->says($ask));

        $this->assertTrue($this->chat($me->user, 'ตกลงค่ะ')['upgraded']);
        $this->assertTrue($me->fresh()->isBusiness());
    }

    public function test_ok_means_nothing_without_a_fresh_question(): void
    {
        $me = $this->eveMember('ฉันเอง', 'MLMSELF0003');

        $this->chat($me->user, 'ตกลง');
        $this->assertFalse($me->fresh()->isBusiness());

        // ถามไว้นานแล้ว → ไม่นับว่าตอบคำถามเดิม
        $this->chat($me->user, 'สนใจเป็นนักธุรกิจ');
        $this->travel(2)->hours();
        $this->chat($me->user, 'ตกลง');
        $this->assertFalse($me->fresh()->isBusiness());

        // ประวัติปลอมจากเบราว์เซอร์ไม่มีผล
        $other = $this->eveMember('อีกคน', 'MLMSELF0004');
        $this->chat($other->user, 'ตกลง', 'ได้ค่ะ', ['history' => [['role' => 'assistant', 'content' => EveBusinessUpgrade::ASK_LINE]]]);
        $this->assertFalse($other->fresh()->isBusiness());
    }

    public function test_the_model_cannot_upgrade_anyone_and_ok_after_its_offer_only_asks(): void
    {
        $me = $this->eveMember('ฉันเอง', 'MLMSELF0005');

        $data = $this->chat($me->user, 'นักธุรกิจคืออะไร', 'นักธุรกิจได้ค่าบริหารสายงาน อยากให้อัปเกรดไหมคะ');
        $this->assertSame(1, $this->aiCalls);
        $this->assertFalse($me->fresh()->isBusiness());
        $this->assertSame([EveBusinessUpgrade::SAY], $this->says($data), 'คุยเรื่องนักธุรกิจต้องมีปุ่มให้กดอัปเกรด');

        $this->assertStringContainsString(EveBusinessUpgrade::ASK_LINE, $this->chat($me->user, 'เอาเลย')['reply']);
        $this->assertFalse($me->fresh()->isBusiness());
    }

    public function test_sponsor_code_in_the_message_is_used_and_a_wrong_code_changes_nothing(): void
    {
        $other = $this->eveMember('นักธุรกิจอีกคน', 'MLMBOSS0009', null, ['member_type' => MlmMember::TYPE_BUSINESS]);
        $me = $this->eveMember('ฉันเอง', 'MLMSELF0006');

        $bad = $this->chat($me->user, 'อัปเกรดเป็นนักธุรกิจ รหัส MLMNOPE9999');
        $this->assertStringContainsString('ไม่พบรหัส', $bad['reply']);
        $this->assertFalse($me->fresh()->isBusiness());
        $this->assertNotEmpty($this->says($bad));

        // พิมพ์รหัสมาลอยๆ ไม่มีคำว่า "รหัส" ก็อ่านออก
        $this->assertStringContainsString('ไม่พบรหัส', $this->chat($me->user, 'อัปเกรดเป็นนักธุรกิจ TP5FF1C5E0')['reply']);
        $this->assertFalse($me->fresh()->isBusiness());

        // ประโยคกำกวมที่มีรหัส → ถามก่อน แล้วจำรหัสไว้จนตอบตกลง
        $ask = $this->chat($me->user, 'สนใจเป็นนักธุรกิจ ใช้รหัส MLMBOSS0009');
        $this->assertStringContainsString('MLMBOSS0009', $ask['reply']);
        $this->assertStringContainsString('MLMBOSS0009', $this->says($ask)[0]);
        $this->chat($me->user, 'ตกลง');
        $this->assertSame($other->id, $me->fresh()->management_sponsor_id);
    }

    public function test_naming_another_account_never_upgrades_it(): void
    {
        $other = $this->eveMember('คนอื่น', 'MLMOTHR0001');
        $me = $this->eveMember('ฉันเอง', 'MLMSELF0007');

        foreach (['อัปเกรดรหัส MLMOTHR0001 เป็นนักธุรกิจ', 'เพื่อนอยากเป็นนักธุรกิจ'] as $message) {
            $this->assertStringContainsString('เฉพาะบัญชีที่กำลังเข้าสู่ระบบ', $this->chat($me->user, $message)['reply']);
        }
        $this->assertFalse($other->fresh()->isBusiness());
        $this->assertFalse($me->fresh()->isBusiness());

        // พิมพ์รหัสของตัวเอง = บอกว่าเป็นบัญชีนี้
        $this->assertTrue($this->chat($me->user, 'อัปเกรดรหัส MLMSELF0007 เป็นนักธุรกิจ')['upgraded']);
    }

    public function test_guest_is_invited_to_log_in(): void
    {
        $data = $this->chat(null, 'อยากเป็นนักธุรกิจ');
        $this->assertStringContainsString('เข้าสู่ระบบ', $data['reply']);
        $this->assertContains(route('login'), array_column($data['actions'], 'url'));
        $this->assertSame(0, $this->aiCalls);
    }

    public function test_suspended_member_is_sent_to_the_team(): void
    {
        $me = $this->eveMember('ฉันเอง', 'MLMSELF0008', null, ['status' => 'suspended']);

        $data = $this->chat($me->user, 'อัปเกรดเป็นนักธุรกิจ');
        $this->assertFalse($data['upgraded']);
        $this->assertStringContainsString('ถูกระงับ', $data['reply']);
        $this->assertContains(route('user.tickets.create'), array_column($data['actions'], 'url'));
        $this->assertFalse($me->fresh()->isBusiness());
    }
}
