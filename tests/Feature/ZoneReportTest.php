<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Services\GpSplitService;
use App\Services\ZoneMapService;
use App\Services\ZoneReportPaper;
use App\Services\ZoneReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * รายงานเขตของ CEO และซูเปอร์แอดมิน: ตาราง ตัวกรอง ใบพิมพ์ CSV (เจ้าของสั่ง 2026-12-25)
 */
class ZoneReportTest extends TestCase
{
    use RefreshDatabase;

    private User $ceo;

    private User $manager;

    private User $waiting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ceo = User::factory()->create(['role' => 'user', 'name' => 'ซีอีโอ']);
        $this->manager = User::factory()->create(['role' => 'user', 'name' => 'บัญชีเอ', 'phone' => '0812345678']);
        $this->waiting = User::factory()->create(['role' => 'user', 'name' => 'บัญชีบี', 'phone' => null]);
        Setting::set(GpSplitService::KEY_CEO_USER_ID, (string) $this->ceo->id, 'integer', 'gp_split');
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode([$this->manager->id]), 'json', 'zone_map');
        Setting::set(ZoneMapService::KEY_OPEN_TO_ALL, '1', 'boolean', 'zone_map');
        Setting::set(\App\Services\ZoneManagerQualification::KEY_ENABLED, '0', 'boolean', 'zone_map'); // โหมดเปิดให้ทุกคน = ปิดเกณฑ์คุณสมบัติ
        $this->claim($this->manager, 'ผจก.เอ', '5007', '1001');
        $this->claim($this->waiting, '=ผจก.บี', '5008');
    }

    private function claim(User $user, string $name, string ...$codes): void
    {
        ZoneManagerProfile::create(['user_id' => $user->id, 'display_name' => $name, 'color' => '#A855F7']);
        foreach ($codes as $code) {
            ZoneClaim::create(['user_id' => $user->id, 'amp_code' => $code, 'pro_code' => substr($code, 0, 2)]);
        }
    }

    private function report(array $query = [])
    {
        return $this->actingAs($this->ceo)->get(route('user.zone-map.report.index', $query))->assertOk();
    }

    public function test_only_the_ceo_and_super_admins_get_in(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['index', 'print', 'csv'] as $page) {
            $url = route('user.zone-map.report.'.$page);
            foreach ([$this->manager, $this->waiting, $admin] as $user) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
            $this->actingAs($this->ceo)->get($url)->assertOk();
            $this->actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true]))->get($url)->assertOk();
        }
        auth()->logout();
        $this->get(route('user.zone-map.report.index'))->assertRedirect();
    }

    public function test_every_district_is_listed_with_its_real_status(): void
    {
        $all = count(app(ZoneMapService::class)->amphoeIndexOrFail());
        $this->report()->assertViewHas('allTotals', fn ($t) => [$t['total'], $t['booked'], $t['pending'], $t['free'], $t['managers']] === [$all, 2, 1, $all - 3, 2]);

        $this->report(['province' => '50'])->assertSee('ผจก.เอ')->assertSee('081-234-5678')->assertSee('รออนุมัติ')->assertDontSee('พระนคร</b>', false);
    }

    public function test_free_only_and_other_filters(): void
    {
        $this->report(['status' => 'free', 'province' => '50'])
            ->assertViewHas('totals', fn ($t) => $t['booked'] === 0 && $t['pending'] === 0 && $t['free'] === $t['total'] && $t['total'] > 20)
            ->assertDontSee('081-234-5678');

        $codes = fn (array $q) => array_column(app(ZoneReportService::class)->filtered($q), 'code');
        $this->assertSame(['1001', '5007'], collect($codes(['manager' => $this->manager->id]))->sort()->values()->all());
        $this->assertSame(['5008'], $codes(['status' => 'pending']));
        $this->assertContains('5007', $codes(['q' => 'อ.แม่ริม']));
        $this->assertContains('5007', $codes(['q' => '0812345678']));
        $this->assertContains('1001', $codes(['q' => 'ผจก.เอ']));
        $this->assertSame([], $codes(['q' => 'ไม่มีที่ไหนชื่อนี้']));
        $this->assertContains($codes(['sort' => 'latest'])[0], ['5007', '1001', '5008']);

        // ค่าแปลก ๆ ใน URL ไม่ทำให้หน้าพัง
        $this->report(['status' => 'x', 'province' => ['a'], 'manager' => '-1', 'sort' => 'drop', 'page' => 'zz', 'view' => 'nope']);
        $this->report(['q' => 'ไม่มีที่ไหนชื่อนี้'])->assertSee('ไม่พบเขตที่ตรงกับตัวกรองนี้');
        $this->report(['page' => 9999]);
    }

    public function test_summaries_by_province_and_manager(): void
    {
        $this->report(['view' => 'provinces'])->assertSee('เชียงใหม่')->assertSee('พิมพ์จังหวัดนี้');
        $this->report(['view' => 'managers'])->assertSee('ผจก.เอ')->assertViewHas('managers', fn ($m) => count($m) === 2 && $m[0]['zones'] === 2);
        $this->report(['view' => 'managers', 'status' => 'free'])->assertSee('ยังไม่มีผู้จัดการเขต');
    }

    public function test_previous_managers_are_shown(): void
    {
        // ผจก.เอ ยกเลิกแม่ริมจากหน้าแผนที่ แล้วคนใหม่มาจองต่อ
        $this->actingAs($this->manager)->deleteJson(route('user.zone-map.release'), ['codes' => ['5007']])->assertOk();
        $this->claim(User::factory()->create(['role' => 'user', 'name' => 'คนใหม่']), 'ผจก.ใหม่', '5007');

        $history = app(ZoneReportService::class)->history(['5007', '1001']);
        $this->assertSame(['ผจก.เอ'], array_column($history['5007'], 'name'));
        $this->assertArrayNotHasKey('1001', $history);
        $this->report(['q' => 'แม่ริม'])->assertSee('ผจก.ใหม่')->assertSee('ผู้ดูแลก่อนหน้า');
    }

    public function test_paper_keeps_every_district_once_and_fits_the_page(): void
    {
        $report = app(ZoneReportService::class);
        $paper = app(ZoneReportPaper::class);
        $rows = $report->rows();
        $codes = collect($rows)->pluck('code')->sort()->values()->all();
        $provinces = $report->provinces($rows);

        foreach ([2, 4] as $columns) {
            $pages = $paper->save($provinces, $columns);
            $printed = [];
            foreach ($pages as $page) {
                $this->assertLessThanOrEqual($columns, count($page));
                foreach ($page as $column) {
                    $lines = -1; // หัวจังหวัดบนสุดไม่ต้องเว้นช่อง
                    foreach ($column as $group) {
                        $lines += 2 + count($group['lines']);
                        $this->assertNotEmpty($group['lines']);
                        array_push($printed, ...array_column(array_merge(...$group['lines']), 'code'));
                    }
                    $this->assertLessThanOrEqual(ZoneReportPaper::LINES, $lines);
                }
            }
            $this->assertSame($codes, collect($printed)->sort()->values()->all());
        }

        // ประหยัดจริง: ทั้งประเทศ (ตอนนี้ว่างเป็นส่วนใหญ่) ไม่เกิน 6 หน้า · เขตว่างแบบชื่ออย่างเดียวไม่เกิน 5 หน้า
        $this->assertLessThanOrEqual(6, count($paper->save($provinces, 2)));
        $this->assertLessThanOrEqual(5, count($paper->save($provinces, 4)));

        // จองเต็มทุกเขตแล้วก็ยังไม่เกิน 10 หน้า
        $full = $report->provinces(array_map(fn ($r) => ['status' => 'booked'] + $r, $rows));
        $this->assertLessThanOrEqual(10, count($paper->save($full, 2)));

        $sheets = $paper->province($provinces);
        $this->assertCount(count($provinces), $sheets);
        foreach ($sheets as $s) {
            $this->assertLessThanOrEqual(246.5, (count($s['rows']) + 1) * $s['row_mm']);
        }
    }

    public function test_print_follows_the_filters_and_defaults_to_one_sheet_for_one_province(): void
    {
        $print = fn (array $q) => $this->actingAs($this->ceo)->get(route('user.zone-map.report.print', $q))->assertOk();

        $print(['province' => '50'])->assertViewHas('layout', 'province')->assertViewHas('pages', fn ($p) => count($p) === 1)->assertSee('ผจก.เอ')->assertSee('081-234-5678');
        $print([])->assertViewHas('layout', 'save')->assertSee('ทุกเขตทั่วประเทศ');
        $print(['status' => 'free'])->assertViewHas('columns', 4)->assertDontSee('ผจก.เอ')->assertSee('เขตที่ยังว่าง');
        $print(['layout' => 'summary'])->assertViewHas('pages', fn ($p) => count($p) === 1)->assertSee('สรุปเขตรายจังหวัด');
        $print(['q' => 'ไม่มีที่ไหนชื่อนี้'])->assertSee('ไม่มีเขตที่ตรงกับตัวกรองนี้');
    }

    public function test_csv_opens_in_excel_safely(): void
    {
        $csv = $this->actingAs($this->ceo)->get(route('user.zone-map.report.csv', ['province' => '50', 'status' => 'pending']))->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_filter(explode("\n", trim($csv)));
        $this->assertCount(2, $lines);
        $this->assertStringContainsString("'=ผจก.บี", $lines[1]);
    }

    public function test_the_report_is_linked_only_for_people_who_may_open_it(): void
    {
        $url = route('user.zone-map.report.index');
        $this->actingAs($this->ceo)->get(route('user.zone-map.index'))->assertOk()->assertSee($url, false);
        $this->actingAs($this->manager)->get(route('user.zone-map.index'))->assertOk()->assertDontSee($url, false);
    }
}
