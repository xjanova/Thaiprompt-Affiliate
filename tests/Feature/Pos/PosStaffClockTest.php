<?php

namespace Tests\Feature\Pos;

use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PosClockRecord;
use App\Models\PosDevice;
use App\Models\Position;
use App\Models\PosSession;
use App\Models\PosStaffAssignment;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\WorkShift;
use App\Services\Pos\PosStaffClockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ลงเวลาเข้า-ออกงานด้วย PIN บนหน้าแคชเชียร์ (POST /pos/api/staff/clock)
 */
class PosStaffClockTest extends TestCase
{
    use BuildsShopFixtures, RefreshDatabase;

    private User $seller;

    private VendorStore $store;

    private PosDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        // .env.testing มี APP_KEY ความยาวผิด — session/cookie ของเว็บต้องใช้ encrypter จริง
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $this->withoutVite();
        Http::fake();
        $this->travelTo('2026-12-22 08:00:00');

        [$this->seller, $this->store] = $this->makeSellerWithStore();
        $this->seller->forceFill(['kyc_status' => 'approved'])->save(); // หน้าหลังบ้านร้านต้องผ่าน KYC
        $this->device = $this->makeDevice($this->store);
    }

    public function test_clock_in_and_out_are_recorded_and_shown_to_the_shop(): void
    {
        $staff = $this->makeStaff('สมชาย', '4821', ['permissions' => ['sales', 'drawer']]);
        $session = PosSession::create([
            'pos_device_id' => $this->device->id, 'user_id' => $this->seller->id, 'status' => 'open',
            'opened_at' => now(), 'opening_cash' => 500,
        ]);

        $this->clock($staff, 'in', '4821')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('state.current_id', $staff->id)
            ->assertJsonPath('state.permissions', ['sales', 'drawer'])
            ->assertJsonPath('state.staff.0.since', '08:00');

        $record = PosClockRecord::sole();
        $this->assertSame($session->id, $record->pos_session_id);
        $this->assertSame('pin', $record->clock_in_method);
        $this->assertNotNull($staff->fresh()->last_login_at);

        // รีเฟรชหน้า → ยังจำคนที่ใช้เครื่องอยู่ได้จากเซิร์ฟเวอร์
        $this->assertSame($staff->id, $this->cashierState()['current_id']);

        // กดซ้ำ = ไม่เกิดแถวซ้อน เวลาเข้าเดิมไม่ขยับ
        $this->travelTo('2026-12-22 08:05:00');
        $this->clock($staff, 'in', '4821')->assertOk()->assertJsonPath('state.staff.0.since', '08:00');
        $this->assertSame(1, PosClockRecord::count());

        $this->travelTo('2026-12-22 16:30:00');
        $this->clock($staff, 'out', '4821')
            ->assertOk()
            ->assertJsonPath('state.current_id', null)
            ->assertJsonPath('state.permissions', ['sales', 'clock'])
            ->assertJsonPath('state.staff.0.since', null)
            ->assertJsonFragment(['message' => 'สมชาย ใจดี ลงเวลาออกงาน 16:30 น. (ทำงาน 8 ชม. 30 นาที)']);
        $this->assertSame(510, $record->fresh()->worked_minutes);

        // เน็ตช้าแล้วกดออกซ้ำ → เวลาเดิมไม่ขยับ และบอกว่าออกไปแล้ว
        $this->travelTo('2026-12-22 16:40:00');
        $this->clock($staff, 'out', '4821')->assertUnprocessable()
            ->assertJsonFragment(['message' => 'สมชาย ใจดี ลงเวลาออกงานไปแล้ว 16:30 น.']);
        $this->assertSame('16:30', $record->fresh()->clock_out_at->format('H:i'));

        $attendance = AttendanceRecord::sole();
        $this->assertSame($staff->employee_id, $attendance->employee_id);
        $this->assertEquals(8.5, $attendance->work_hours);
        $this->assertFalse($attendance->is_late);

        $this->actingAs($this->seller)->get(route('seller.staff.show', $staff->employee_id))
            ->assertOk()->assertSee('16:30')->assertSee('8.5');
    }

    public function test_wrong_pin_is_refused_and_locked_after_five_tries(): void
    {
        $staff = $this->makeStaff('สมชาย', '4821');
        $other = $this->makeStaff('สมหญิง', '7733');

        // PIN ตัวอย่างเดิมและ PIN ของคนอื่นใช้ไม่ได้
        $this->clock($staff, 'in', '1234')->assertUnprocessable()->assertJsonFragment(['message' => 'รหัส PIN ไม่ถูกต้อง (ลองได้อีก 4 ครั้ง)']);
        $this->clock($staff, 'in', '7733')->assertUnprocessable();
        $this->clock($staff, 'in', '12')->assertUnprocessable();
        $this->clock($staff, 'in', 'abcd')->assertUnprocessable();

        // ใส่ถูกก่อนครบ 5 ครั้ง → เริ่มนับใหม่
        $this->clock($staff, 'in', '4821')->assertOk();
        $this->clock($staff, 'out', '4821')->assertOk();
        PosClockRecord::query()->forceDelete();

        foreach (range(1, PosStaffClockService::MAX_PIN_ATTEMPTS) as $i) {
            $last = $this->clock($staff, 'in', '0000')->assertUnprocessable();
        }
        $this->assertStringContainsString('รออีก 15 นาที', $last->json('message'));

        // ครบแล้ว PIN ถูกก็ยังเข้าไม่ได้ · คนอื่นในร้านไม่โดนไปด้วย
        $this->clock($staff, 'in', '4821')->assertUnprocessable();
        $this->assertSame(0, PosClockRecord::count());
        $this->clock($other, 'in', '7733')->assertOk();

        // ร้านตั้ง PIN ใหม่ → ใช้ได้ทันที
        $staff->update(['pin_code' => '9900']);
        $this->clock($staff, 'in', '9900')->assertOk();
    }

    public function test_locked_pin_works_again_after_the_wait(): void
    {
        $staff = $this->makeStaff('สมชาย', '4821');
        foreach (range(1, PosStaffClockService::MAX_PIN_ATTEMPTS) as $i) {
            $this->clock($staff, 'in', '0000');
        }

        $this->travel(PosStaffClockService::PIN_LOCK_SECONDS + 1)->seconds();
        $this->clock($staff, 'in', '4821')->assertOk();
    }

    public function test_only_usable_staff_of_the_own_store_can_clock(): void
    {
        [$otherSeller, $otherStore] = $this->makeSellerWithStore();
        $foreignDevice = $this->makeDevice($otherStore);
        $foreignStaff = $this->makeStaff('ร้านอื่น', '4821', ['store' => $otherStore]);

        // เครื่องของร้านอื่น / พนักงานของร้านอื่นบนเครื่องตัวเอง
        $this->clock($foreignStaff, 'in', '4821', $foreignDevice)->assertForbidden();
        $this->clock($foreignStaff, 'in', '4821')->assertUnprocessable();

        // ปิดใช้งาน · ลาออก · ถูกลบ · ผูกกับเครื่องอื่น · หมดช่วงวันที่ใช้ได้ · ยังไม่ตั้ง PIN
        $this->makeStaff('ปิด', '4821', ['assignment' => ['is_active' => false]]);
        $this->makeStaff('ลาออก', '4821')->employee->update(['employment_status' => 'resigned']);
        $this->makeStaff('ลบ', '4821')->employee->delete();
        $this->makeStaff('เครื่องอื่น', '4821', ['assignment' => ['pos_device_id' => $this->makeDevice($this->store)->id]]);
        $this->makeStaff('หมดอายุ', '4821', ['assignment' => ['effective_to' => '2026-12-21']]);
        $this->makeStaff('ไม่มี PIN', null);
        foreach (PosStaffAssignment::where('store_id', $this->store->id)->get() as $blocked) {
            $this->clock($blocked, 'in', '4821')->assertUnprocessable();
        }
        $this->assertSame(0, PosClockRecord::count());
        $this->assertSame([], $this->cashierState()['staff']);

        // ร้านที่ไม่มีพนักงานใช้ PIN = เจ้าของใช้เครื่องเอง ไม่ล็อกเมนู
        $this->assertSame(['all'], $this->cashierState()['permissions']);

        // เครื่องที่ถูกปิดใช้งาน
        $foreignDevice->update(['is_active' => false]);
        $this->actingAs($otherSeller);
        $this->clock($foreignStaff, 'in', '4821', $foreignDevice, $otherSeller)->assertForbidden();
    }

    public function test_page_ships_no_pin_data_and_links_to_pages_the_seller_can_open(): void
    {
        $staff = $this->makeStaff('สมชาย', '4821');
        $this->makeStaff('สมหญิง', '4821');

        $html = $this->cashierPage()->getContent();
        $this->assertStringNotContainsString($staff->pin_code, $html);
        $this->assertStringNotContainsString("'1234'", $html);
        $this->assertStringNotContainsString('/admin', $html);

        // ยังไม่มีใครลงเวลา → เมนูที่ต้องใช้สิทธิ์ถูกล็อก
        $this->assertSame(['sales', 'clock'], $this->cashierState()['permissions']);

        foreach (['seller.pos.transactions', 'seller.pos.analytics', 'seller.pos.settings', 'seller.products.index', 'seller.pos.index'] as $route) {
            $this->assertStringContainsString(route($route), $html);
            $this->actingAs($this->seller)->get(route($route))->assertOk();
        }
    }

    public function test_two_staff_share_one_device_and_can_switch(): void
    {
        // PIN ซ้ำกันได้ — ระบบต้องลงเวลาให้คนที่เลือก
        $a = $this->makeStaff('สมชาย', '4821', ['permissions' => ['sales', 'reports']]);
        $b = $this->makeStaff('สมหญิง', '4821', ['permissions' => ['sales']]);

        $this->clock($a, 'in', '4821')->assertOk();
        $this->clock($b, 'in', '4821')->assertOk()
            ->assertJsonPath('state.current_id', $b->id)->assertJsonPath('state.permissions', ['sales']);

        $this->travelTo('2026-12-22 09:00:00');
        $this->clock($a, 'in', '4821')->assertOk()
            ->assertJsonPath('state.current_id', $a->id)
            ->assertJsonFragment(['message' => 'สลับมาเป็น สมชาย ใจดี แล้ว (เข้างานตั้งแต่ 08:00 น.)']);
        $this->assertSame(2, PosClockRecord::count());

        // คนที่ไม่ได้ใช้เครื่องอยู่ออกงาน → คนปัจจุบันยังอยู่
        $this->clock($b, 'out', '4821')->assertOk()->assertJsonPath('state.current_id', $a->id);
        $this->assertSame('clocked_out', PosClockRecord::forStaff($b->id)->sole()->status);
    }

    public function test_late_early_leave_and_return_to_the_same_shift(): void
    {
        $shift = $this->makeShift('08:00', '17:00');
        $staff = $this->makeStaff('สมชาย', '4821', ['assignment' => ['work_shift_id' => $shift->id]]);

        $this->travelTo('2026-12-22 08:20:00');
        $this->clock($staff, 'in', '4821')->assertOk();
        $this->travelTo('2026-12-22 12:00:00');
        $this->clock($staff, 'out', '4821')->assertOk();

        $attendance = AttendanceRecord::sole();
        $this->assertTrue($attendance->is_late);
        $this->assertSame(20, $attendance->late_minutes);
        $this->assertSame(300, $attendance->early_leave_minutes);

        // กลับเข้ากะเดิมหลังออกไป 1 ชม. → แถวเดิม ไม่นับชั่วโมงที่หายไป
        $this->travelTo('2026-12-22 13:00:00');
        $this->clock($staff, 'in', '4821')->assertOk()->assertJsonPath('state.staff.0.since', '08:20');
        $this->assertNull($attendance->fresh()->check_out);

        $this->travelTo('2026-12-22 18:00:00');
        $this->clock($staff, 'out', '4821')->assertOk();

        $record = PosClockRecord::sole();
        $this->assertSame([520, 60, 60, 0], [$record->worked_minutes, $record->break_minutes, $record->overtime_minutes, $record->early_out_minutes]);
        $attendance->refresh();
        $this->assertFalse($attendance->is_early_leave);
        $this->assertEquals(1.0, $attendance->overtime_hours);
    }

    /**
     * กะ 08:00-17:00 พัก 60 นาที ไม่มีใครลงเวลาพัก → ต้องได้ 8 ชม. ไม่ใช่ 9 (pos-15)
     *
     * @return array<string, array{0: string, 1: string, 2: int, 3: int}>
     */
    public static function shiftBreakCases(): array
    {
        return [
            'ครบกะพอดี' => ['08:00', '17:00', 480, 60],
            'ครบกะ + OT 1 ชม.' => ['08:00', '18:00', 540, 60],
            'มาสาย 5 นาที ต้องไม่ได้มากกว่าคนตรงเวลา' => ['08:05', '17:00', 480, 55],
            'ครึ่งวัน ไม่หักพัก' => ['08:00', '12:00', 240, 0],
            'ทำเท่าชั่วโมงงานพอดี ไม่หัก' => ['08:00', '16:00', 480, 0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('shiftBreakCases')]
    public function test_shift_break_is_taken_off_worked_hours_when_none_was_recorded(string $in, string $out, int $worked, int $break): void
    {
        $shift = $this->makeShift('08:00', '17:00');
        $shift->update(['break_duration_minutes' => 60]);
        $staff = $this->makeStaff('สมชาย', '4821', ['assignment' => ['work_shift_id' => $shift->id]]);

        $this->travelTo("2026-12-22 {$in}:00");
        $this->clock($staff, 'in', '4821')->assertOk();
        $this->travelTo("2026-12-22 {$out}:00");
        $message = $this->clock($staff, 'out', '4821')->assertOk()->json('message');

        $record = PosClockRecord::sole();
        $this->assertSame([$worked, $break, 0], [$record->worked_minutes, $record->break_taken_minutes, $record->break_minutes]);
        $attendance = AttendanceRecord::sole();
        $this->assertEqualsWithDelta($worked / 60, (float) $attendance->work_hours, 0.01);
        $this->assertEqualsWithDelta($break / 60, (float) $attendance->break_hours, 0.01);

        // ร้านและพนักงานเห็นว่าหักพักไปกี่นาที
        $page = $this->actingAs($this->seller)->get(route('seller.staff.show', $staff->employee_id))->assertOk();
        if ($break > 0) {
            $page->assertSee("หักพัก {$break} นาที");
            $this->assertStringContainsString("หักพัก {$break} นาที", $message);
        } else {
            $page->assertDontSee('หักพัก');
            $this->assertStringNotContainsString('หักพัก', $message);
        }
    }

    public function test_new_staff_keeps_shift_and_permissions_without_a_pin(): void
    {
        $shift = $this->makeShift('08:00', '17:00');
        $form = ['last_name' => 'ใจดี', 'hire_date' => '2026-12-22', 'employment_type' => 'full_time'];

        $this->actingAs($this->seller)->post(route('seller.staff.store'), $form + [
            'first_name' => 'สมชาย', 'work_shift_id' => $shift->id, 'pos_permissions' => ['sales', 'discount'],
        ])->assertRedirect(route('seller.staff.index'))->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($text) => str_contains($text, 'ยังไม่ได้ตั้ง PIN'));

        $assignment = PosStaffAssignment::sole();
        $this->assertSame([$shift->id, ['sales', 'discount'], null], [(int) $assignment->work_shift_id, $assignment->pos_permissions, $assignment->pin_code]);

        // ไม่มี PIN = ยังไม่ขึ้นบนเครื่อง และหน้ารายชื่อต้องไม่บอกว่ามี PIN
        $this->assertCount(0, $this->cashierState()['staff']);
        $this->actingAs($this->seller)->get(route('seller.staff.index'))->assertOk()
            ->assertSee('ยังไม่ตั้ง PIN')->assertDontSee('มี PIN</', false);

        // ไม่เลือกอะไรเลย = ไม่สร้างแถวเปล่า
        $this->actingAs($this->seller)->post(route('seller.staff.store'), $form + ['first_name' => 'สมหญิง'])->assertSessionHasNoErrors();
        $this->assertSame(1, PosStaffAssignment::count());
    }

    public function test_night_shift_belongs_to_the_day_it_started(): void
    {
        $shift = $this->makeShift('22:00', '06:00', true);
        $staff = $this->makeStaff('สมชาย', '4821', ['assignment' => ['work_shift_id' => $shift->id]]);

        // มาถึงหลังเที่ยงคืน = สายของกะเมื่อวาน
        $this->travelTo('2026-12-23 00:30:00');
        $this->clock($staff, 'in', '4821')->assertOk();
        $this->travelTo('2026-12-23 06:00:00');
        $this->clock($staff, 'out', '4821')->assertOk();

        $record = PosClockRecord::sole();
        $this->assertSame('2026-12-22', $record->work_date->toDateString());
        $this->assertSame([150, 330, 0, 0], [$record->late_minutes, $record->worked_minutes, $record->overtime_minutes, $record->early_out_minutes]);
    }

    public function test_shift_across_midnight_is_one_record(): void
    {
        $shift = $this->makeShift('22:00', '06:00', true);
        $staff = $this->makeStaff('สมชาย', '4821', ['assignment' => ['work_shift_id' => $shift->id]]);

        $this->travelTo('2026-12-22 21:55:00');
        $this->clock($staff, 'in', '4821')->assertOk();
        $this->travelTo('2026-12-23 06:30:00');
        // ยังใช้เครื่องอยู่หลังเที่ยงคืน · กดเข้าซ้ำไม่เกิดแถวของวันใหม่
        $this->assertSame($staff->id, $this->cashierState()['current_id']);
        $this->clock($staff, 'in', '4821')->assertOk();
        $this->clock($staff, 'out', '4821')->assertOk();

        $record = PosClockRecord::sole();
        $this->assertSame('2026-12-22', $record->work_date->toDateString());
        // อยู่ 515 นาที หักพักของกะ 60
        $this->assertSame([0, 455, 30], [$record->late_minutes, $record->worked_minutes, $record->overtime_minutes]);
        $this->assertSame('2026-12-22', AttendanceRecord::sole()->date->toDateString());
    }

    public function test_guessing_across_staff_is_limited_per_device_and_store(): void
    {
        $guess = function (int $times, PosDevice $device): TestResponse {
            foreach (range(1, $times) as $i) {
                // คนละคนทุกครั้ง — ไม่มีใครโดนพักรายคน
                $last = $this->clock($this->makeStaff('คนที่ '.$i, '4821'), 'in', '0000', $device);
            }

            return $last;
        };
        $staff = $this->makeStaff('สมชาย', '4821');
        $second = $this->makeDevice($this->store);

        // ใส่ถูกหลายคนติดกัน (เปลี่ยนกะ) ไม่นับเป็นครั้งที่ผิด
        foreach (range(1, PosStaffClockService::MAX_DEVICE_ATTEMPTS + 1) as $i) {
            $this->clock($staff, $i % 2 ? 'in' : 'out', '4821')->assertOk();
        }

        $guess(PosStaffClockService::MAX_DEVICE_ATTEMPTS, $this->device);
        $this->assertStringContainsString('หลายครั้งที่ร้านนี้', $this->clock($staff, 'in', '4821')->assertUnprocessable()->json('message'));

        // อีกเครื่องยังใช้ได้ จนกว่าทั้งร้านจะเกินเพดาน
        $this->clock($staff, 'in', '4821', $second)->assertOk();
        $guess(PosStaffClockService::MAX_STORE_ATTEMPTS - PosStaffClockService::MAX_DEVICE_ATTEMPTS, $second);
        $this->clock($staff, 'in', '4821', $this->makeDevice($this->store))->assertUnprocessable();

        // ร้านอื่นไม่โดนไปด้วย
        [$otherSeller, $otherStore] = $this->makeSellerWithStore();
        $this->clock($this->makeStaff('ร้านอื่น', '4821', ['store' => $otherStore]), 'in', '4821', $this->makeDevice($otherStore), $otherSeller)->assertOk();
    }

    public function test_sale_permissions_of_the_current_staff_are_enforced_at_checkout(): void
    {
        $product = $this->makeProduct($this->seller, $this->store, ['store_price' => 100, 'stock_quantity' => 50]);
        $this->cashierPage();
        $session = PosSession::sole();
        $sell = fn (array $extra = [], array $item = []) => $this->actingAs($this->seller)->postJson(route('pos.checkout'), [
            'device_id' => $this->device->id, 'session_id' => $session->id, 'payment_method' => 'cash', 'amount_paid' => 100,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 100] + $item],
        ] + $extra);

        $cashier = $this->makeStaff('ขายอย่างเดียว', '1111', ['permissions' => ['sales']]);
        $senior = $this->makeStaff('ให้ส่วนลดได้', '2222', ['permissions' => ['sales', 'discount']]);
        $stock = $this->makeStaff('ดูแลสต็อก', '3333', ['permissions' => ['inventory']]);

        // ยังไม่มีใครลงเวลา → ขายได้ แต่ส่วนลดต้องให้คนที่มีสิทธิ์ลงเวลาก่อน (ไม่งั้นแค่กดออกงานก็ให้ส่วนลดได้)
        $sell()->assertOk();
        $sell(['discount_percentage' => 10])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');

        $this->clock($cashier, 'in', '1111')->assertOk();
        $sell()->assertOk();
        $sell(['discount_percentage' => 10])->assertForbidden()->assertJsonPath('code', 'STAFF_NOT_ALLOWED');
        $sell(['discount_amount' => 5])->assertForbidden();
        $sell([], ['discount_percentage' => 5])->assertForbidden();

        $this->clock($senior, 'in', '2222')->assertOk();
        $sell(['discount_percentage' => 10])->assertOk();

        $this->clock($stock, 'in', '3333')->assertOk();
        $sell()->assertForbidden();

        $this->assertSame(47, (int) $product->fresh()->stock_quantity);
    }

    public function test_shop_can_correct_a_forgotten_clock_out_and_the_edit_is_logged(): void
    {
        $shift = $this->makeShift('08:00', '17:00');
        $staff = $this->makeStaff('สมชาย', '4821', ['assignment' => ['work_shift_id' => $shift->id]]);
        $this->clock($staff, 'in', '4821')->assertOk();
        $record = PosClockRecord::sole();

        $this->travelTo('2026-12-23 08:00:00');
        $page = route('seller.staff.show', $staff->employee_id);
        // ยังไม่มีใครลงเวลารอบใหม่ก็ต้องเห็นแล้วว่าลืม
        $this->actingAs($this->seller)->get($page)->assertOk()->assertSee(PosStaffClockService::FORGOT_CLOCK_OUT)->assertSee('แก้เวลา');

        $this->correct($staff, $record, '2026-12-22T08:00', '2026-12-22T17:30', 'ลืมลงเวลาออก')
            ->assertRedirect($page)->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame([510, 30, 'clocked_out', 'manual', 'pin'], [
            $record->worked_minutes, $record->overtime_minutes, $record->status, $record->clock_out_method, $record->clock_in_method,
        ]);
        $this->assertTrue($record->is_modified);
        $this->assertSame($this->seller->id, $record->modified_by);
        $this->assertSame('2026-12-23 08:00', $record->modified_at->format('Y-m-d H:i'));

        // แก้ซ้ำ → ประวัติครั้งก่อนไม่หาย
        $this->correct($staff, $record, '2026-12-22T08:10', '2026-12-22T17:00', 'ดูกล้องแล้ว')->assertSessionHasNoErrors();
        $record->refresh();
        $this->assertSame([480, 10], [$record->worked_minutes, $record->late_minutes]);
        $this->assertStringContainsString('ออก ไม่มี → 22/12/2026 17:30', $record->notes);
        $this->assertStringContainsString('ออก 22/12/2026 17:30 → 22/12/2026 17:00', $record->notes);

        $attendance = AttendanceRecord::sole();
        $this->assertSame(PosStaffClockService::CORRECTED, $attendance->remarks);
        $this->assertSame('17:00', $attendance->check_out->format('H:i'));
        $this->actingAs($this->seller)->get($page)->assertSee('ดูกล้องแล้ว')->assertSee($this->seller->name);
    }

    public function test_impossible_corrections_and_other_stores_are_refused(): void
    {
        $staff = $this->makeStaff('สมชาย', '4821');
        $this->clock($staff, 'in', '4821')->assertOk();
        $record = PosClockRecord::sole();
        $this->travelTo('2026-12-23 08:00:00');

        foreach ([
            ['2026-12-22T08:00', '', 'ลืม'],                 // ลืมข้ามวันแล้วต้องใส่เวลาออก
            ['2026-12-22T08:00', '2026-12-22T07:00', 'ลืม'], // ออกก่อนเข้า
            ['2026-12-22T08:00', '2026-12-23T09:00', 'ลืม'], // อนาคต
            ['2026-12-21T08:00', '2026-12-21T17:00', 'ลืม'], // คนละวันทำงาน
            ['2026-12-22T08:00', '2026-12-22T17:00', ''],    // ไม่มีเหตุผล
            ['abc', '2026-12-22T17:00', 'ลืม'],
        ] as [$in, $out, $reason]) {
            $this->correct($staff, $record, $in, $out, $reason)->assertSessionHasErrors();
        }

        // ร้านอื่น · บันทึกของพนักงานคนอื่น
        [$otherSeller] = $this->makeSellerWithStore();
        $otherSeller->forceFill(['kyc_status' => 'approved'])->save();
        $this->correct($staff, $record, '2026-12-22T08:00', '2026-12-22T17:00', 'ลืม', $otherSeller)->assertForbidden();
        $this->correct($this->makeStaff('สมหญิง', '7733'), $record, '2026-12-22T08:00', '2026-12-22T17:00', 'ลืม')->assertNotFound();

        $this->assertFalse((bool) $record->fresh()->is_modified);

        // คนที่ยังทำงานอยู่: แก้เฉพาะเวลาเข้าได้ แล้วยังลงเวลาออกเองได้ปกติ
        $this->clock($staff, 'in', '4821')->assertOk();
        $today = PosClockRecord::latest('id')->first();
        $this->correct($staff, $today, '2026-12-23T07:45', '', 'เครื่องเปิดช้า')->assertSessionHasNoErrors();
        $this->travelTo('2026-12-23 12:00:00');
        $this->clock($staff, 'out', '4821')->assertOk();
        $this->assertSame(255, $today->fresh()->worked_minutes);
    }

    public function test_pin_never_leaves_the_server(): void
    {
        $staff = $this->makeStaff('สมชาย', '4821');
        $this->assertArrayNotHasKey('pin_code', $staff->fresh()->toArray());

        // ฟอร์มพนักงานกรอกไม่ครบ → PIN ที่พิมพ์ต้องไม่ค้างใน session
        $this->actingAs($this->seller)->post(route('seller.staff.store'), ['first_name' => 'A', 'pin_code' => '5566'])
            ->assertSessionHasErrors('last_name');
        $this->assertSame('A', session()->getOldInput('first_name'));
        $this->assertNull(session()->getOldInput('pin_code'));

        $response = $this->clock($staff, 'in', '4821')->assertOk();
        $this->assertStringNotContainsString('pin', $response->getContent());
    }

    public function test_forgotten_clock_out_does_not_become_worked_hours(): void
    {
        $staff = $this->makeStaff('สมชาย', '4821');
        $this->clock($staff, 'in', '4821')->assertOk();

        $this->travelTo('2026-12-23 08:00:00');
        $this->assertNull($this->cashierState()['current_id'], 'เข้างานค้างข้ามวันต้องไม่ถือว่ายังใช้เครื่องอยู่');
        $this->clock($staff, 'in', '4821')->assertOk()->assertJsonPath('state.staff.0.since', '08:00');

        $yesterday = AttendanceRecord::whereDate('date', '2026-12-22')->sole();
        $this->assertNull($yesterday->check_out);
        $this->assertEquals(0, $yesterday->work_hours);
        $this->assertSame(PosStaffClockService::FORGOT_CLOCK_OUT, $yesterday->remarks);
        $this->assertSame(1, PosClockRecord::clockedIn()->count());

        $this->actingAs($this->seller)->get(route('seller.staff.show', $staff->employee_id))
            ->assertOk()->assertSee(PosStaffClockService::FORGOT_CLOCK_OUT);
    }

    private function clock(PosStaffAssignment $staff, string $action, string $pin, ?PosDevice $device = null, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->seller)->postJson('/pos/api/staff/clock', [
            'device_id' => ($device ?? $this->device)->id, 'staff_id' => $staff->id, 'action' => $action, 'pin' => $pin,
        ]);
    }

    private function correct(PosStaffAssignment $staff, PosClockRecord $record, string $in, string $out, string $reason, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->seller)->put(route('seller.staff.clock-records.update', [$staff->employee_id, $record]), [
            'record_id' => $record->id, 'clock_in_at' => $in, 'clock_out_at' => $out, 'reason' => $reason,
        ]);
    }

    private function cashierPage(): TestResponse
    {
        PosSession::firstOrCreate(
            ['pos_device_id' => $this->device->id, 'user_id' => $this->seller->id, 'status' => 'open'],
            ['opened_at' => now(), 'opening_cash' => 500],
        );

        return $this->actingAs($this->seller)
            ->get(route('pos.cashier', ['device_code' => $this->device->device_code]))
            ->assertOk();
    }

    private function cashierState(): array
    {
        return $this->cashierPage()->viewData('staffState');
    }

    private function makeDevice(VendorStore $store): PosDevice
    {
        return PosDevice::create([
            'store_id' => $store->id, 'device_name' => 'เครื่องหน้าร้าน', 'device_type' => 'web',
            'subscription_status' => 'active', 'is_active' => true,
        ]);
    }

    private function makeShift(string $start, string $end, bool $crossesMidnight = false): WorkShift
    {
        return WorkShift::create([
            'store_id' => $this->store->id, 'name' => 'กะทดสอบ', 'code' => 'SHIFT-'.uniqid(),
            'start_time' => $start, 'end_time' => $end, 'crosses_midnight' => $crossesMidnight, 'is_active' => true,
        ]);
    }

    /**
     * @param  array{store?: VendorStore, permissions?: array<int, string>, assignment?: array<string, mixed>}  $options
     */
    private function makeStaff(string $name, ?string $pin, array $options = []): PosStaffAssignment
    {
        $store = $options['store'] ?? $this->store;
        $department = Department::firstOrCreate(['store_id' => $store->id, 'name' => 'ทั่วไป'], ['code' => 'D-'.uniqid(), 'is_active' => true]);
        $position = Position::firstOrCreate(
            ['store_id' => $store->id, 'title' => 'พนักงาน'],
            ['code' => 'P-'.uniqid(), 'department_id' => $department->id, 'is_active' => true],
        );
        $code = 'EMP-'.uniqid();
        $employee = Employee::create([
            'store_id' => $store->id, 'employee_id' => $code, 'first_name' => 'Test', 'last_name' => 'Staff',
            'first_name_th' => $name, 'last_name_th' => 'ใจดี', 'department_id' => $department->id, 'position_id' => $position->id,
            'hire_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active', 'basic_salary' => 0,
        ]);

        return PosStaffAssignment::create([
            'store_id' => $store->id, 'employee_id' => $employee->id, 'staff_code' => $code, 'pin_code' => $pin,
            'pos_permissions' => $options['permissions'] ?? ['sales'], 'is_active' => true,
            ...($options['assignment'] ?? []),
        ]);
    }
}
