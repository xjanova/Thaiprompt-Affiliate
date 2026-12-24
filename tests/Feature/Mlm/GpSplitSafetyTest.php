<?php

namespace Tests\Feature\Mlm;

use App\Models\AccountingActivityLog;
use App\Models\GpSplitPayout;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Order;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpSplitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PlacesOrdersInZones;
use Tests\TestCase;

/**
 * 🛡️ (2026-12-18) ความปลอดภัยของการแบ่ง GP
 *
 * - ผู้ใช้ที่ถูกระงับบัญชี (blocked_at) ไม่ได้รับเงิน → ส่วนนั้นเข้ากระเป๋ากลาง · ตั้งเป็น CEO/คีย์แมนไม่ได้
 * - บันทึกค่าตั้งโดยไม่มีตารางชั้น = ไม่ผ่าน (ล้างได้เฉพาะติ๊ก clear_levels)
 * - cron ข้ามรายการ GP 0 บาท/ไม่สำเร็จ และจำออเดอร์ที่แบ่งล้ม (gp_split_attempts)
 * - แบ่งออเดอร์เดิมซ้ำไม่เกิดแถวเพิ่ม (แถวหัว gp_split_orders)
 * - ดึงคืนจากกระเป๋ากลางไม่พอ → รายงานยอดที่ขาด
 * - หน้าประวัติส่วนแบ่ง + ส่งออก CSV
 */
class GpSplitSafetyTest extends TestCase
{
    use PlacesOrdersInZones, RefreshDatabase;

    private MlmPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutVite();

        $this->plan = MlmPlan::create([
            'name' => 'Hybrid', 'name_th' => 'ไฮบริด', 'slug' => 'hybrid-'.Str::random(5),
            'type' => 'hybrid', 'is_active' => true, 'is_default' => true,
        ]);

        // ค่าตั้งที่รู้ค่าแน่นอน: 20/10/20/50 ไม่มี CEO/คีย์แมน
        Setting::set(GpSplitService::KEY_ENABLED, '1', 'boolean', 'gp_split');
        Setting::set(GpSplitService::KEY_PLATFORM_PERCENT, '20', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_CEO_PERCENT, '10', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_KEYMEN_PERCENT, '20', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_MANAGEMENT_PERCENT, '50', 'float', 'gp_split');
        Setting::set(GpSplitService::KEY_CEO_USER_ID, '', 'string', 'gp_split');
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode([]), 'json', 'gp_split');
        Setting::set(GpSplitService::KEY_MANAGEMENT_LEVELS, json_encode(GpSplitService::defaultLevels()), 'json', 'gp_split');
    }

    // =====================================================================
    // ตัวช่วย
    // =====================================================================

    private function admin(): User
    {
        $admin = User::factory()->create(['email' => 'gp-admin-'.Str::random(6).'@test.local']);
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }

    private function blocked(User $user): User
    {
        $user->forceFill(['blocked_at' => now()])->save();

        return $user->fresh();
    }

    private function member(User $user, ?MlmMember $sponsor, string $type): MlmMember
    {
        return MlmMember::create([
            'user_id' => $user->id,
            'mlm_plan_id' => $this->plan->id,
            'member_code' => 'GPSF'.Str::upper(Str::random(6)),
            'unilevel_sponsor_id' => $sponsor?->id,
            'original_sponsor_id' => $sponsor?->id,
            'member_type' => $type,
            'management_sponsor_id' => $type === MlmMember::TYPE_BUSINESS ? $sponsor?->id : null,
            'business_since' => $type === MlmMember::TYPE_BUSINESS ? now()->subMonth() : null,
            'status' => 'active',
            'is_qualified' => true,
            'joined_at' => now()->subMonth(),
        ]);
    }

    private function config(array $overrides = []): array
    {
        return array_merge(app(GpSplitService::class)->config(), [
            'management_levels' => [['level' => 1, 'percentage' => 5.0]],
        ], $overrides);
    }

    /**
     * ออเดอร์ที่ส่งสำเร็จ + ชำระแล้ว + พ้นระยะคืนสินค้าแล้ว (ไม่ยิง observer — ไม่ให้แบ่งเงิน/แบ่ง GP เอง)
     * (2026-12-19) GP แบ่งหลังพ้นระยะคืนสินค้า → ส่งถึงไว้ 30 วันก่อน (เกินวันพักเงินร้านเสมอ)
     */
    private function deliveredOrder(?User $buyer = null): Order
    {
        $buyer ??= User::factory()->create();

        return Order::withoutEvents(fn () => Order::create([
            'user_id' => $buyer->id,
            'order_number' => 'GPSF-'.Str::upper(Str::random(8)),
            'status' => 'completed',
            'payment_method' => 'promptpay',
            'payment_status' => 'paid',
            'paid_at' => now()->subDays(31),
            'delivered_at' => now()->subDays(30),
            'subtotal' => 300,
            'shipping_fee' => 0,
            'total_amount' => 300,
        ]));
    }

    /** GP เข้ากระเป๋า fee จริง (ยอดกระเป๋าเพิ่ม) */
    private function collectGp(Order $order, float $gp): void
    {
        PlatformWallet::getFeeWallet()->addFunds($gp, 'order_fee', 'Order', (int) $order->id);
    }

    /** แถว order_fee ที่ไม่ขยับยอดกระเป๋า (จำลองรายการค้าง/ผิดรูป) */
    private function feeRow(Order $order, float $amount, string $status = 'completed'): void
    {
        $fee = PlatformWallet::getFeeWallet();
        PlatformTransaction::create([
            'platform_wallet_id' => $fee->id,
            'type' => 'income',
            'sub_type' => 'order_fee',
            'amount' => $amount,
            'balance_before' => $fee->fresh()->balance,
            'balance_after' => $fee->fresh()->balance,
            'source_type' => 'Order',
            'source_id' => $order->id,
            'status' => $status,
        ]);
    }

    private function validForm(array $overrides = []): array
    {
        return array_merge([
            'enabled' => 1,
            'platform_percent' => 20,
            'ceo_percent' => 10,
            'keymen_percent' => 20,
            'management_percent' => 50,
            'ceo_user_id' => '',
            'keymen_user_ids' => '',
            'management_root_code' => '',
        ], $overrides);
    }

    /** @return array<int, array<string, mixed>> */
    private function rowsOf(array $rows, string $role): array
    {
        return array_values(array_filter($rows, fn ($r) => $r['role'] === $role));
    }

    // =====================================================================
    // 1. ผู้ใช้ที่ถูกระงับบัญชี
    // =====================================================================

    public function test_blocked_ceo_keyman_and_upline_shares_go_to_central(): void
    {
        $ceo = $this->blocked(User::factory()->create());
        $okKeyman = User::factory()->create();
        $badKeyman = $this->blocked(User::factory()->create());
        $this->claimZone($okKeyman, '5015');
        $this->claimZone($badKeyman);

        $uplineUser = $this->blocked(User::factory()->create());
        $upline = $this->member($uplineUser, null, MlmMember::TYPE_BUSINESS);
        $buyer = User::factory()->create();
        $this->member($buyer, $upline, MlmMember::TYPE_CONSUMER);

        $order = (new Order)->forceFill(['id' => 998001, 'user_id' => $buyer->id, 'store_id' => 990001, 'created_at' => now()]);
        $config = $this->config([
            'ceo_user_id' => $ceo->id,
            'keymen_user_ids' => [$okKeyman->id, $badKeyman->id],
        ]);
        // ร้านอยู่ในเขตของคีย์แมนที่ถูกระงับ
        $rows = app(GpSplitService::class)->plan($order->setRelation('store', $this->storeInZone()), 100.0, $config);

        $this->assertSame([], $this->rowsOf($rows, GpSplitPayout::ROLE_CEO), 'CEO ที่ถูกระงับต้องไม่ได้เงิน');
        $this->assertSame([], $this->rowsOf($rows, GpSplitPayout::ROLE_MANAGEMENT), 'upline ที่ถูกระงับต้องไม่ได้เงิน');
        $this->assertSame([], $this->rowsOf($rows, GpSplitPayout::ROLE_KEYMAN), 'ผู้ดูแลเขตที่ถูกระงับต้องไม่ได้เงิน และไม่ไหลไปคีย์แมนเขตอื่น');

        // CEO 10 + คีย์แมน 20 + ค่าบริหารสายงาน 50 → กระเป๋ากลาง 80
        $central = $this->rowsOf($rows, GpSplitPayout::ROLE_CENTRAL);
        $this->assertEqualsWithDelta(80.0, $central[0]['amount'], 0.001);
        $this->assertSame(10000, (int) round(array_sum(array_column($rows, 'amount')) * 100));

        // ร้านในเขตของคีย์แมนที่ปกติ → ได้เต็มก้อน 20
        $rows = app(GpSplitService::class)->plan($order->setRelation('store', $this->storeInZone('หางดง')), 100.0, $config);
        $keymen = $this->rowsOf($rows, GpSplitPayout::ROLE_KEYMAN);
        $this->assertCount(1, $keymen);
        $this->assertSame($okKeyman->id, $keymen[0]['user_id']);
        $this->assertEqualsWithDelta(20.0, $keymen[0]['amount'], 0.001);
    }

    public function test_admin_cannot_appoint_a_blocked_ceo_or_keyman(): void
    {
        $admin = $this->admin();
        $blocked = $this->blocked(User::factory()->create());
        $levels = array_column(GpSplitService::defaultLevels(), 'percentage');

        $this->actingAs($admin)
            ->post(route('admin.pricing.gp-split.update'), $this->validForm(['ceo_user_id' => $blocked->id, 'levels' => $levels]))
            ->assertSessionHasErrors('ceo_user_id');

        $this->actingAs($admin)
            ->post(route('admin.pricing.gp-split.update'), $this->validForm(['keymen_user_ids' => (string) $blocked->id, 'levels' => $levels]))
            ->assertSessionHasErrors('keymen_user_ids');

        $this->assertNull(app(GpSplitService::class)->config()['ceo_user_id']);
        $this->assertSame([], app(GpSplitService::class)->config()['keymen_user_ids']);
    }

    // =====================================================================
    // 2. ตารางชั้นหายเพราะ JS พัง
    // =====================================================================

    public function test_page_renders_level_inputs_server_side(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.pricing.gp-split'))
            ->assertOk()
            ->assertSee('name="levels[0]"', false)
            ->assertSee('name="levels['.(GpSplitService::MAX_LEVELS - 1).']"', false)
            ->assertSee('name="clear_levels"', false)
            ->assertSee(route('admin.pricing.gp-split.payouts'), false);
    }

    public function test_saving_without_levels_fails_validation_and_keeps_the_table(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.pricing.gp-split.update'), $this->validForm())
            ->assertSessionHasErrors('levels');

        // ทุกชั้นเป็น 0 โดยไม่ติ๊กล้าง = ไม่ผ่านเหมือนกัน
        $this->actingAs($admin)
            ->post(route('admin.pricing.gp-split.update'), $this->validForm(['levels' => array_fill(0, 20, 0)]))
            ->assertSessionHasErrors('levels');

        $this->assertCount(20, app(GpSplitService::class)->config()['management_levels']);
    }

    public function test_clear_levels_checkbox_allows_an_empty_table(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.pricing.gp-split.update'), $this->validForm(['clear_levels' => 1]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.pricing.gp-split'));

        $this->assertSame([], app(GpSplitService::class)->config()['management_levels']);
    }

    // =====================================================================
    // 3. ค่าตั้งที่ยังเป็นตารางผังผู้บริโภค
    // =====================================================================

    public function test_migration_resets_a_copied_consumer_table_unless_an_admin_edited_it(): void
    {
        $migration = require database_path('migrations/2026_12_18_200000_reset_gp_split_management_levels_from_consumer_table.php');
        $consumer = [['level' => 1, 'percentage' => 10.0], ['level' => 2, 'percentage' => 6.0], ['level' => 3, 'percentage' => 4.0]];
        $read = fn () => GpSplitService::normalizeLevels(Setting::get(GpSplitService::KEY_MANAGEMENT_LEVELS));

        MlmGlobalSetting::updateOrCreate(['key' => 'unilevel_levels'], ['value' => json_encode($consumer), 'type' => 'json', 'group' => 'unilevel']);
        Cache::flush();

        // คัดลอกมาจากผังผู้บริโภค ไม่มีใครแก้ → คืนเป็น 20 ชั้นค่าเริ่มต้น
        Setting::set(GpSplitService::KEY_MANAGEMENT_LEVELS, json_encode($consumer), 'json', 'gp_split');
        $migration->up();
        $this->assertEquals(GpSplitService::defaultLevels(), $read());

        // แอดมินเคยบันทึก key นี้ → ไม่ทับ
        $setting = Setting::set(GpSplitService::KEY_MANAGEMENT_LEVELS, json_encode($consumer), 'json', 'gp_split');
        AccountingActivityLog::create([
            'user_id' => $this->admin()->id,
            'loggable_type' => Setting::class,
            'loggable_id' => $setting->id,
            'action' => 'setting.updated',
            'description' => 'ทดสอบ',
            'old_values' => ['key' => $setting->key, 'value' => null],
            'new_values' => ['key' => $setting->key, 'value' => json_encode($consumer)],
        ]);
        $migration->up();
        $this->assertEquals(GpSplitService::normalizeLevels($consumer), $read());
    }

    // =====================================================================
    // 4. cron ตามเก็บ
    // =====================================================================

    public function test_process_pending_skips_zero_and_unfinished_fee_rows_and_records_failures(): void
    {
        $zero = $this->deliveredOrder();
        $this->feeRow($zero, 0.0);

        $pending = $this->deliveredOrder();
        $this->feeRow($pending, 30.0, 'pending');

        $ok = $this->deliveredOrder();
        $this->collectGp($ok, 30.0);

        // GP ใหญ่เกินยอดกระเป๋า fee → ย้ายเงินไม่ได้ → ล้มทุกรอบ
        $broken = $this->deliveredOrder();
        $this->feeRow($broken, 100000.0);

        $svc = app(GpSplitService::class);
        $this->assertSame(1, $svc->processPending());

        $this->assertTrue(GpSplitPayout::where('order_id', $ok->id)->exists());
        $this->assertFalse(GpSplitPayout::where('order_id', $broken->id)->exists());
        $this->assertSame(0, DB::table('gp_split_attempts')->whereIn('order_id', [$zero->id, $pending->id, $ok->id])->count());

        $attempt = DB::table('gp_split_attempts')->where('order_id', $broken->id)->first();
        $this->assertNotNull($attempt);
        $this->assertSame(1, (int) $attempt->attempts);
        $this->assertNotEmpty($attempt->last_error);
        $this->assertNull($attempt->next_attempt_at);

        // รอบถัดไป: ลองใหม่ → นับเพิ่ม
        $this->assertSame(0, $svc->processPending());
        $this->assertSame(2, (int) DB::table('gp_split_attempts')->where('order_id', $broken->id)->value('attempts'));

        // ล้มเยอะแล้ว + ยังอยู่ในช่วงหน่วง → ข้าม ไม่นับเพิ่ม
        DB::table('gp_split_attempts')->where('order_id', $broken->id)
            ->update(['attempts' => 5, 'next_attempt_at' => now()->addHours(5)]);
        $svc->processPending();
        $this->assertSame(5, (int) DB::table('gp_split_attempts')->where('order_id', $broken->id)->value('attempts'));

        // หน้าแอดมินเห็นออเดอร์ที่ค้าง
        $this->actingAs($this->admin())
            ->get(route('admin.pricing.gp-split'))
            ->assertOk()
            ->assertSee($broken->order_number);
    }

    // =====================================================================
    // 5. กันแบ่งซ้ำ
    // =====================================================================

    public function test_splitting_the_same_order_twice_creates_no_extra_rows(): void
    {
        $order = $this->deliveredOrder();
        $this->collectGp($order, 30.0);
        $svc = app(GpSplitService::class);

        $this->assertSame('split', $svc->splitOrder($order)['status']);
        $count = GpSplitPayout::where('order_id', $order->id)->count();
        $this->assertGreaterThan(0, $count);
        $this->assertSame(1, DB::table('gp_split_orders')->where('order_id', $order->id)->count());

        $second = $svc->splitOrder($order->fresh());
        $this->assertSame('already_split', $second['reason'] ?? null);
        $this->assertSame($count, GpSplitPayout::where('order_id', $order->id)->count());
    }

    public function test_existing_header_row_blocks_a_second_split_at_database_level(): void
    {
        $order = $this->deliveredOrder();
        $this->collectGp($order, 30.0);
        DB::table('gp_split_orders')->insert(['order_id' => $order->id, 'created_at' => now()]);

        $res = app(GpSplitService::class)->splitOrder($order);

        $this->assertSame('already_split', $res['reason'] ?? null);
        $this->assertSame(0, GpSplitPayout::where('order_id', $order->id)->count());
    }

    // =====================================================================
    // 6. ดึงคืนจากกระเป๋ากลางไม่พอ
    // =====================================================================

    public function test_reverse_order_reports_central_shortfall(): void
    {
        $order = $this->deliveredOrder();
        $this->collectGp($order, 30.0);
        $svc = app(GpSplitService::class);
        $svc->splitOrder($order);

        // ไม่มี CEO/คีย์แมน/ผังผู้บริหาร → กระเป๋ากลาง 24.00 · ใช้ออกไปจนเหลือ 4.00
        $central = PlatformWallet::where('slug', GpSplitService::CENTRAL_WALLET_SLUG)->firstOrFail();
        $this->assertEqualsWithDelta(24.0, (float) $central->balance, 0.001);
        $central->deductFunds(20.0, 'test_drain');

        $report = DB::transaction(fn () => $svc->reverseOrder($order->fresh(), fn () => 0.0));

        $this->assertEqualsWithDelta(4.0, $report['central_returned'], 0.001);
        $this->assertEqualsWithDelta(20.0, $report['central_shortfall'], 0.001);

        $row = GpSplitPayout::where('order_id', $order->id)->where('role', GpSplitPayout::ROLE_CENTRAL)->firstOrFail();
        $this->assertSame(GpSplitPayout::STATUS_REVERSED, $row->status);
        $this->assertStringContainsString('ขาด', (string) $row->note);
    }

    // =====================================================================
    // 7. หน้าประวัติส่วนแบ่ง
    // =====================================================================

    public function test_payouts_page_renders_and_exports_csv(): void
    {
        $order = $this->deliveredOrder();
        $this->collectGp($order, 30.0);
        app(GpSplitService::class)->splitOrder($order);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.pricing.gp-split.payouts', ['order' => $order->order_number, 'role' => 'central']))
            ->assertOk()
            ->assertSee('ประวัติส่วนแบ่ง GP')
            ->assertSee($order->order_number);

        $response = $this->actingAs($admin)
            ->get(route('admin.pricing.gp-split.payouts', ['export' => 'csv']));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('เลขออเดอร์', $csv);
        $this->assertStringContainsString($order->order_number, $csv);
    }

    public function test_member_cannot_open_the_payouts_page(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->assertNotSame(200, $this->actingAs($member)->get(route('admin.pricing.gp-split.payouts'))->getStatusCode());
    }
}
