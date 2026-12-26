<?php

namespace Tests\Feature;

use App\Models\KbArticle;
use App\Models\Setting;
use App\Models\TicketAssignmentRule;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * เครื่องมือ Ticket หลังบ้าน: กฎมอบหมายและบทความช่วยเหลือต้องบันทึกได้จริง
 */
class AdminTicketToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private TicketCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->category = TicketCategory::create(['name' => 'การเงิน', 'icon' => 'fa-coins', 'color' => '#3B82F6', 'sort_order' => 1, 'is_active' => true]);
    }

    public function test_assignment_rule_is_saved_and_assigns_new_tickets_by_lowest_order_first(): void
    {
        $first = User::factory()->create(['role' => 'admin']);
        $second = User::factory()->create(['role' => 'admin']);

        foreach ([[$second, 5, ''], [$first, 1, 'high']] as [$staff, $order, $level]) {
            $this->actingAs($this->admin)->post(route('admin.tickets.assignment-rules.store'), [
                'name' => 'กฎ '.$order,
                'category_id' => $this->category->id,
                'priority_filter' => $level,
                'assign_to_user_id' => $staff->id,
                'priority' => $order,
            ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        }

        $this->assertSame(2, TicketAssignmentRule::count());

        $make = fn (string $level) => app(TicketService::class)->createTicket([
            'user_id' => $this->admin->id, 'category_id' => $this->category->id,
            'priority' => $level, 'subject' => 'ถอนเงิน', 'description' => 'ทดสอบ',
        ])->assigned_to;

        $this->assertSame($first->id, $make('high'));
        $this->assertSame($second->id, $make('low'));

        // ปิดสวิตช์ในหน้าตั้งค่าแล้วต้องไม่มอบหมายเอง
        Setting::set('tickets.auto_assign_enabled', '0', 'boolean', 'tickets');
        $this->assertNull($make('high'));

        $rule = TicketAssignmentRule::where('sort_order', 1)->first();
        $this->put(route('admin.tickets.assignment-rules.update', $rule->id), [
            'name' => 'แก้แล้ว', 'priority_filter' => '', 'category_id' => '', 'assign_to_user_id' => $second->id, 'priority' => 3,
        ])->assertSessionMissing('error');
        $this->assertSame([3, null, $second->id], [$rule->refresh()->sort_order, $rule->priority, $rule->specific_user_id]);

        $this->get(route('admin.tickets.assignment-rules.index'))->assertOk()->assertSee('แก้แล้ว')->assertSee($second->name);
    }

    public function test_kb_article_can_be_created_edited_and_hidden(): void
    {
        $form = ['title' => 'วิธีถอนเงิน', 'content' => 'ขั้นตอน', 'category_id' => $this->category->id, 'tags' => 'ถอนเงิน, บัญชี, ถอนเงิน,', 'is_public' => '1'];

        $this->actingAs($this->admin);
        $this->post(route('admin.tickets.kb-articles.store'), $form)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('admin.tickets.kb-articles.store'), ['category_id' => '', 'tags' => ''] + $form)->assertSessionMissing('error');

        [$article, $twin] = KbArticle::orderBy('id')->get()->all();
        $this->assertSame(['ถอนเงิน', 'บัญชี'], $article->tags);
        $this->assertTrue($article->is_public);
        $this->assertNotSame($article->slug, $twin->slug);
        $this->assertNull($twin->category_id);
        $this->assertSame(2, KbArticle::published()->count());

        $this->get(route('admin.tickets.kb-articles.edit', $article->id))->assertOk()->assertSee('ถอนเงิน, บัญชี');
        $this->put(route('admin.tickets.kb-articles.update', $article->id), ['title' => 'หัวข้อใหม่', 'is_public' => '0'] + $form)->assertSessionMissing('error');
        $this->assertFalse($article->refresh()->is_public);

        $this->post(route('admin.tickets.kb-articles.toggle', $article->id))->assertSessionMissing('error');
        $this->assertTrue($article->refresh()->is_public);
        $this->get(route('admin.tickets.kb-articles.index'))->assertOk()->assertSee('หัวข้อใหม่');
    }

    public function test_failure_never_shows_technical_details(): void
    {
        $this->actingAs($this->admin)->delete(route('admin.tickets.kb-articles.destroy', 999999))
            ->assertSessionHas('error', 'ทำรายการไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
    }
}
