<?php

namespace Tests\Feature;

use App\Models\FortuneMysticTopic;
use App\Models\FortuneTellingSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * บั๊กหน้าดูดวงหลังบ้านที่พบตอนปรับดีไซน์
 */
class AdminFortuneFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true, 'name' => 'แอดมิน']));
    }

    public function test_public_horoscope_settings_are_saved_even_when_no_row_exists_yet(): void
    {
        FortuneTellingSetting::query()->delete();
        FortuneTellingSetting::clearSettingsCache();

        $this->put(route('admin.fortune.horoscope-public.settings.update'), [
            'horoscope_public_enabled' => '1', 'horoscope_free_daily_limit' => 7,
            'horoscope_dream_free_limit' => 4, 'horoscope_numerology_free_limit' => 2,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(7, FortuneTellingSetting::first()->horoscope_free_daily_limit);
    }

    public function test_analytics_range_counts_today_and_survives_bad_input(): void
    {
        foreach (['7' => 7, '30' => 30, '0' => 7, 'abc' => 7, '-5' => 1, '999' => 90] as $days => $expected) {
            $labels = $this->getJson(route('admin.fortune.horoscope-public.analytics.data', ['days' => $days]))->assertOk()->json('data.labels');
            $this->assertCount($expected, $labels, "days={$days}");
        }
    }

    public function test_mystic_settings_reject_reversed_length_and_empty_schedule(): void
    {
        $form = ['mystic_content_enabled' => '1', 'mystic_content_schedule' => ['08:00'], 'mystic_content_caption_min' => 400, 'mystic_content_caption_max' => 700, 'mystic_content_hashtag_count' => 5];
        $url = route('admin.fortune.mystic.settings.update');
        $send = fn (array $data) => $this->from(route('admin.fortune.mystic.index'))->put($url, $data);

        $send(['mystic_content_caption_min' => 900] + $form)->assertSessionHasErrors('mystic_content_caption_max');
        $send(array_diff_key($form, ['mystic_content_schedule' => 1]))->assertSessionHasErrors('mystic_content_schedule');
        $send($form)->assertSessionHasNoErrors();
        // ปิดระบบแล้วไม่บังคับเวลาโพส
        $send(['mystic_content_enabled' => '0'] + array_diff_key($form, ['mystic_content_schedule' => 1]))->assertSessionHasNoErrors();
    }

    public function test_mystic_topic_fields_can_be_cleared_but_missing_fields_are_kept(): void
    {
        $topic = FortuneMysticTopic::create([
            'slug' => 'qa', 'name_th' => 'ทดสอบ', 'description_th' => 'คำอธิบาย', 'emoji' => 'x', 'is_enabled' => true, 'sort_order' => 1,
            'sub_topic_pool' => ['ก', 'ข'], 'hashtag_pool' => ['#ก'], 'image_keywords' => ['a'], 'search_queries' => ['q'],
        ]);

        $this->put(route('admin.fortune.mystic.topics.update', $topic), [
            'name_th' => 'ทดสอบ', 'is_enabled' => '1', 'description_th' => '', 'sub_topic_pool_text' => '', 'hashtag_pool_text' => "#ค\n#ง",
        ])->assertSessionHasNoErrors();

        $topic->refresh();
        $this->assertNull($topic->description_th);
        $this->assertSame([[], ['#ค', '#ง'], ['a'], 'x'], [$topic->sub_topic_pool, $topic->hashtag_pool, $topic->image_keywords, $topic->emoji]);
    }

    public function test_floating_bill_user_search_reaches_every_member(): void
    {
        User::factory()->create(['name' => 'สมหญิง ค้นหาเจอ', 'email' => 'found@example.test']);
        User::factory()->create(['name' => 'ร้อย%เปอร์เซ็นต์']);
        $url = fn (string $q) => route('admin.fortune.billing.search-users', ['q' => $q]);

        $this->getJson($url('สมหญิง'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.email', 'found@example.test')->assertJsonMissingPath('0.password');
        $this->getJson($url('found@'))->assertOk()->assertJsonCount(1);
        $this->getJson($url('%เ'))->assertOk()->assertJsonCount(1);
        $this->getJson($url('ก'))->assertUnprocessable();
        $this->get(route('admin.fortune.billing.floating-bills'))->assertOk();
    }

    public function test_referral_tree_uses_a_fixed_number_of_queries(): void
    {
        $plan = MlmPlan::create(['name' => 'แผนทดสอบ', 'slug' => 'qa-plan', 'type' => 'unilevel', 'is_active' => true]);
        $member = fn (?int $sponsor) => MlmMember::create([
            'user_id' => User::factory()->create()->id, 'mlm_plan_id' => $plan->id, 'unilevel_sponsor_id' => $sponsor,
            'member_code' => 'QA'.Str::random(8), 'status' => 'active', 'joined_at' => now(),
        ]);
        $root = $member(null);
        $load = function () use ($root): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $data = $this->getJson(route('admin.fortune.referral-tree.tree-data', ['member' => $root->id, 'depth' => 5]))->assertOk()->json('data');

            return [$data, count(DB::getQueryLog())];
        };

        $child = $member($root->id);
        $member($child->id);
        $load(); // ครั้งแรกระบบสร้างแถวตั้งต้นของตัวเอง ไม่นับ
        [$tree, $few] = $load();
        $this->assertSame($child->id, $tree['children'][0]['id']);
        $this->assertCount(1, $tree['children'][0]['children']);

        foreach (range(1, 8) as $i) {
            $member($child->id);
        }
        [$tree, $many] = $load();
        $this->assertCount(9, $tree['children'][0]['children']);
        $this->assertSame($few, $many);
    }
}
