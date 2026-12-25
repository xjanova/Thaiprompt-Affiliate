<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Ticket;
use App\Models\TicketNotificationSetting;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 🎫 ทีมงานเปลี่ยนสถานะตั๋วบนเว็บ → เจ้าของตั๋วต้องได้แจ้งเตือน (เดิมไม่มีใครได้ เรื่องที่แก้แล้วเลยดูเหมือนไม่มีคนตอบ)
 */
class TicketStatusNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private User $admin;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $this->member = User::factory()->create(['role' => 'user']);
        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->ticket = Ticket::create([
            'user_id' => $this->member->id,
            'subject' => 'ร้องเรียนร้านในโซน',
            'description' => 'ส่งของไม่ครบ',
            'priority' => 'medium',
            'status' => 'open',
        ]);
    }

    /** @return array<string, array{string, string}> */
    public static function staffStatuses(): array
    {
        return [
            'กำลังดำเนินการ' => ['in_progress', 'ทีมงานกำลังดำเนินการตั๋วของคุณ'],
            'รอลูกค้า' => ['waiting_customer', 'ทีมงานรอข้อมูลจากคุณ'],
            'แก้ไขแล้ว' => ['resolved', 'ตั๋วซัพพอร์ตของคุณแก้ไขแล้ว'],
            // ปิดตั๋วที่ยังไม่มีคะแนน = ขอคะแนนด้วย → ต้องยังเป็นแจ้งเตือนเดียว
            'ปิด' => ['closed', 'ตั๋วซัพพอร์ตของคุณปิดแล้ว'],
        ];
    }

    #[DataProvider('staffStatuses')]
    public function test_staff_status_change_sends_the_owner_one_notification_linked_to_the_ticket(string $status, string $title): void
    {
        $this->staffSets($status, 'บันทึกภายในของทีมงาน');

        $this->assertSame($status, $this->ticket->fresh()->status);

        $notes = $this->memberNotifications();
        $this->assertCount(1, $notes);
        $this->assertSame($title, $notes[0]->title);
        $this->assertSame(route('user.tickets.show', $this->ticket->id), $notes[0]->action_url);
        $this->assertStringEndsWith('/user/tickets/'.$this->ticket->id, $notes[0]->action_url);
        $this->assertStringContainsString('ร้องเรียนร้านในโซน', $notes[0]->message);
        $this->assertStringNotContainsString('บันทึกภายใน', json_encode($notes[0]->toArray(), JSON_UNESCAPED_UNICODE));

        // กล่องแจ้งเตือนของแอปได้แถวเดียวกัน พร้อมลิงก์ที่แอปใช้เปิดตั๋ว
        $inbox = DB::table('user_notifications')->where('user_id', $this->member->id)->get();
        $this->assertCount(1, $inbox);
        $this->assertSame($notes[0]->action_url, $inbox[0]->action_url);
    }

    public function test_unchanged_status_sends_nothing(): void
    {
        $this->staffSets('open');
        $this->assertCount(0, $this->memberNotifications());

        $this->staffSets('resolved');
        $this->staffSets('resolved');
        $this->assertCount(1, $this->memberNotifications());
    }

    public function test_member_closing_their_own_ticket_is_not_notified(): void
    {
        $this->actingAs($this->member)
            ->post(route('user.tickets.close', $this->ticket->id))
            ->assertSessionHas('success');

        $this->assertSame('closed', $this->ticket->fresh()->status);
        $this->assertCount(0, $this->memberNotifications());
    }

    public function test_staff_reply_still_sends_exactly_one_notification(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.tickets.reply', $this->ticket->id), ['message' => 'รับเรื่องแล้วค่ะ'])
            ->assertSessionHas('success');

        $notes = $this->memberNotifications();
        $this->assertCount(1, $notes);
        $this->assertSame('แอดมินตอบกลับตั๋วซัพพอร์ตของคุณ', $notes[0]->title);
    }

    public function test_member_who_turned_status_notifications_off_gets_none(): void
    {
        TicketNotificationSetting::getOrCreateForUser($this->member->id)->update(['notify_on_status_change' => false]);

        $this->staffSets('resolved');

        $this->assertCount(0, $this->memberNotifications());
    }

    public function test_status_is_still_saved_when_the_notification_fails(): void
    {
        $this->partialMock(NotificationService::class)
            ->shouldReceive('notifyTicketStatusChanged')->once()->andThrow(new \RuntimeException('ส่งไม่ได้'));

        $this->staffSets('resolved');

        $this->assertSame('resolved', $this->ticket->fresh()->status);
    }

    private function staffSets(string $status, ?string $notes = null): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.tickets.update-status', $this->ticket->id), ['status' => $status, 'resolution_notes' => $notes])
            ->assertSessionHas('success');
    }

    /** @return Collection<int, Notification> */
    private function memberNotifications(): Collection
    {
        return Notification::where('user_id', $this->member->id)->where('type', 'ticket')->get();
    }
}
