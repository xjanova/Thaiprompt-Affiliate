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

        // ออกซ้ำ → บอกว่าไม่ได้เข้างานอยู่
        $this->clock($staff, 'out', '4821')->assertUnprocessable()->assertJsonPath('success', false);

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
