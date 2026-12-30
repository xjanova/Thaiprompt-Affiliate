<?php

namespace Tests\Feature\Services;

use App\Models\ServiceBookingAction;
use App\Models\ServiceProvider;
use App\Services\ServiceTrades\WorkHours;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

/**
 * เวลาทำงานของผู้รับงาน (2026-12-30) — งานไปถึงคนที่อยู่ในเวลาทำงานเท่านั้น
 *
 * - งานด่วนดูเวลานี้ งานนัดดูเวลานัด · ข้ามคืนและวันหยุดถูกต้อง · เวลาไทยเสมอ
 * - ไม่เคยตั้งเวลา หรือมีแค่ 08:00-18:00 ที่แอปรุ่นก่อนเติมให้ = ยังได้งานเหมือนเดิม
 */
class WorkHoursTest extends ServiceCallTestCase
{
    private const DAY = ['08:00', '18:00'];

    private const NIGHT = ['20:00', '04:00'];

    private function hours(): WorkHours
    {
        return app(WorkHours::class);
    }

    /** 4 ม.ค. 2027 = วันจันทร์ */
    private function at(string $time, string $date = '2027-01-04'): void
    {
        $this->travelTo(CarbonImmutable::parse("{$date} {$time}", 'Asia/Bangkok'));
    }

    private function schedule(array $days, bool $urgentAnytime = false): array
    {
        return ['work_schedule' => ['days' => $days, 'urgent_anytime' => $urgentAnytime]];
    }

    private function everyDay(array $hours): array
    {
        return array_fill_keys(range(1, 7), $hours);
    }

    // ── เวลา ──

    public function test_shift_boundaries_overnight_and_days_off(): void
    {
        $provider = $this->provider('ช่าง', $this->schedule([1 => self::NIGHT, 3 => self::DAY, 5 => ['00:00', '00:00']]));
        $on = fn (string $at) => $this->hours()->onShift($provider, CarbonImmutable::parse($at, 'Asia/Bangkok'));

        // จันทร์ 20:00 ถึงอังคาร 04:00
        $this->assertFalse($on('2027-01-04 19:59'));
        $this->assertTrue($on('2027-01-04 20:00'));
        $this->assertTrue($on('2027-01-05 03:59'));
        $this->assertFalse($on('2027-01-05 04:00'));
        // เช้ามืดวันจันทร์เป็นของกะวันอาทิตย์ซึ่งหยุด
        $this->assertFalse($on('2027-01-04 02:00'));
        // พุธกลางวัน
        $this->assertTrue($on('2027-01-06 08:00'));
        $this->assertFalse($on('2027-01-06 18:00'));
        // ศุกร์ทั้งวัน จบเที่ยงคืน
        $this->assertTrue($on('2027-01-08 23:59'));
        $this->assertFalse($on('2027-01-09 00:00'));
        // คิดเป็นเวลาไทยแม้ส่งมาเป็น UTC (13:00 UTC = 20:00 ไทย)
        $this->assertTrue($this->hours()->onShift($provider, CarbonImmutable::parse('2027-01-04 13:00', 'UTC')));
    }

    public function test_next_shift_and_summary_read_like_people_talk(): void
    {
        $this->at('19:00');
        $schedule = $this->hours()->of($this->provider('ช่าง', $this->schedule([1 => self::DAY, 2 => self::DAY, 3 => self::DAY, 6 => ['09:00', '12:00']])));

        $this->assertSame('จ.-พ. 08:00-18:00 · ส. 09:00-12:00', $this->hours()->summary($schedule));
        $this->assertSame('พรุ่งนี้ 08:00 น.', $this->hours()->whenText($this->hours()->nextStart($schedule)));
        $this->at('19:00', '2027-01-06');
        $this->assertSame('วันเสาร์ 09:00 น.', $this->hours()->whenText($this->hours()->nextStart($schedule)));
        $this->at('13:00', '2027-01-09');
        $this->assertSame('วันจันทร์ 08:00 น.', $this->hours()->whenText($this->hours()->nextStart($schedule)));
    }

    // ── การส่งงาน ──

    public function test_urgent_job_goes_only_to_someone_on_shift(): void
    {
        $this->at('22:00');
        $day = $this->provider('กะกลางวัน', $this->schedule($this->everyDay(self::DAY)) + ['rating' => 5]);
        $night = $this->provider('กะกลางคืน', $this->schedule($this->everyDay(self::NIGHT)) + ['rating' => 1]);

        $this->assertSame($night->id, $this->placeCall()->provider_id);
        $this->assertSame('available', $day->fresh()->status);
    }

    public function test_booked_job_looks_at_the_appointment_not_the_clock(): void
    {
        $this->at('22:00');
        $day = $this->provider('กะกลางวัน', $this->schedule($this->everyDay(self::DAY)) + ['rating' => 1]);
        $this->provider('กะกลางคืน', $this->schedule($this->everyDay(self::NIGHT)) + ['rating' => 5]);

        $this->assertSame($day->id, $this->placeCall('2027-01-05 10:00')->provider_id);
    }

    public function test_day_off_gets_nothing_and_customer_is_told_when_someone_works(): void
    {
        $this->at('10:00');
        $this->provider('หยุดวันจันทร์', $this->schedule([2 => self::DAY]));

        $booking = $this->placeCall();

        $this->assertNull($booking->provider_id);
        $this->assertSame('พรุ่งนี้ 08:00 น.', $this->bookings()->offHours($booking)['next_text']);
        $this->get(route('user.bookings.show', $booking))->assertOk()->assertSee('พรุ่งนี้ 08:00 น.');
        Sanctum::actingAs($this->buyer);
        $this->assertStringContainsString('พรุ่งนี้ 08:00 น.', $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->json('data.search_note'));

        // ครบ 30 นาทีไม่มีคน = คืนเงินเต็ม และบอกเวลาถัดไป
        $this->at('10:45');
        $this->assertSame(1, $this->bookings()->dispatchPendingBookings(30)['cancelled']);
        $this->assertStringContainsString('พรุ่งนี้ 08:00 น.', $booking->fresh()->cancellation_reason);
        $this->assertSame(5000.0, $this->balance());
    }

    public function test_providers_who_never_set_hours_still_get_every_job(): void
    {
        $this->at('23:30');
        $never = $this->provider('ไม่เคยตั้ง');
        $this->assertSame($never->id, $this->placeCall()->provider_id);
        $this->assertNull($this->bookings()->offHoursAt($this->trade, true, null, self::LAT, self::LNG));
    }

    public function test_the_prefilled_hours_are_not_a_choice_but_step_back_outside_them(): void
    {
        $this->at('23:30');
        $prefilled = $this->provider('ค่าที่แอปเติมให้', ['working_hours_start' => '08:00', 'working_hours_end' => '18:00', 'rating' => 5]);
        $this->assertTrue($this->hours()->isUnconfirmed($prefilled));
        $night = $this->provider('กะกลางคืน', $this->schedule($this->everyDay(self::NIGHT)) + ['rating' => 1]);

        // มีคนอยู่ในเวลา = ได้ก่อน · ไม่มีใครแล้ว = คนนี้ยังได้งานเหมือนเดิม
        $first = $this->placeCall();
        $this->assertSame($night->id, $first->provider_id);
        $this->assertSame($prefilled->id, $this->placeCall()->provider_id);
    }

    public function test_hours_typed_in_the_old_app_are_respected_every_day(): void
    {
        $this->at('23:30');
        $this->provider('พิมพ์เวลาเอง', ['working_hours_start' => '09:00', 'working_hours_end' => '17:00']);

        $this->assertNull($this->placeCall()->provider_id);
    }

    public function test_urgent_anytime_is_asked_last_and_never_accepted_for_them(): void
    {
        $this->at('22:00');
        $asleep = $this->provider('รับด่วนนอกเวลา', $this->schedule($this->everyDay(self::DAY), true) + ['rating' => 5, 'auto_accept_bookings' => true]);

        $booking = $this->placeCall();

        $this->assertSame($asleep->id, $booking->provider_id);
        $this->assertTrue($booking->isAwaitingProvider());
    }

    public function test_silence_while_asleep_is_not_a_refusal_and_is_asked_again_on_shift(): void
    {
        $this->at('22:00');
        $provider = $this->provider('กะกลางวัน', $this->schedule($this->everyDay(self::DAY)));
        $booking = $this->placeCall('2027-01-05 14:00');
        $this->assertSame($provider->id, $booking->provider_id);
        $rate = $provider->fresh()->acceptance_rate;

        // หลับอยู่ ไม่ตอบ
        $booking->forceFill(['provider_response_deadline' => now()->subMinute()])->save();
        $this->assertSame(1, $this->bookings()->dispatchPendingBookings()['expired']);
        $this->assertSame('provider_rejected', $booking->fresh()->status);
        $this->assertTrue((bool) ServiceBookingAction::where('booking_id', $booking->id)->where('action', 'rejected')->first()->metadata['off_shift']);
        $this->assertEquals($rate, $provider->fresh()->acceptance_rate);
        // ยังไม่ถึงเวลางาน = ไม่ถามซ้ำ
        $this->assertSame([$provider->id], $this->bookings()->providersWhoDeclined($booking->fresh()));

        // เช้าเข้างานแล้ว = ถามใหม่
        $this->at('08:05', '2027-01-05');
        $this->assertSame(1, $this->bookings()->dispatchPendingBookings()['assigned']);
        $this->assertSame($provider->id, $booking->fresh()->provider_id);

        // ตื่นแล้วแต่ไม่ตอบ = นับเป็นปฏิเสธตามเดิม
        $booking->fresh()->forceFill(['provider_response_deadline' => now()->subMinute()])->save();
        $this->bookings()->dispatchPendingBookings();
        $this->assertSame('provider_rejected', $booking->fresh()->status);
        $this->assertSame([$provider->id], $this->bookings()->providersWhoDeclined($booking->fresh()));
    }

    // ── ก่อนกดเรียก ──

    public function test_customer_learns_before_calling_that_nobody_is_on(): void
    {
        $this->at('22:00');
        $this->provider('กะกลางวัน', $this->schedule($this->everyDay(self::DAY)));
        $this->actingAs($this->buyer);

        $this->getJson(route('user.services.call-hours', $this->trade).'?urgency=now')->assertOk()
            ->assertJsonPath('data.off_hours', true)
            ->assertJsonPath('data.next_local', '2027-01-05T08:00')
            ->assertJsonPath('data.next_text', 'พรุ่งนี้ 08:00 น.');
        $this->getJson(route('user.services.call-hours', $this->trade).'?urgency=schedule&at=2027-01-05T10:00')->assertOk()
            ->assertJsonPath('data.off_hours', false);
        // นอกพื้นที่ไม่มีช่างเลย = ไม่พูดเรื่องเวลา
        $this->getJson(route('user.services.call-hours', $this->trade).'?urgency=now&latitude=18.79&longitude=98.98')->assertOk()
            ->assertJsonPath('data.off_hours', false);

        Sanctum::actingAs($this->buyer);
        $this->getJson("/api/v1/service-categories/{$this->trade->id}/hours?urgency=now")->assertOk()->assertJsonPath('data.off_hours', true);
        // หน้าเรียกมีที่อยู่ให้ถามเวลา (ในสคริปต์ / ถูก escape ไว้)
        $page = (string) $this->get(route('user.services.category', $this->trade))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~category[\\\\/]+'.$this->trade->id.'[\\\\/]+hours~', $page);
    }

    // ── การตั้งค่า ──

    public function test_web_settings_save_days_overnight_and_back_to_any_time(): void
    {
        $provider = $this->provider('ช่าง', ['max_distance_km' => 10]);
        $area = $provider->areas()->first()->id;
        $save = fn (array $schedule) => $this->actingAs($provider->user)->put(route('provider.settings.update'), [
            'service_areas' => [$area], 'max_distance_km' => 10, 'work_schedule' => $schedule,
        ]);

        $this->actingAs($provider->user)->get(route('provider.settings.index'))->assertOk()->assertSee('เวลาทำงาน');

        $save(['mode' => 'set', 'days' => [
            1 => ['on' => '1', 'start' => '20:00', 'end' => '04:00'],
            2 => ['start' => '08:00', 'end' => '18:00'],
        ], 'urgent_anytime' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['days' => [1 => self::NIGHT], 'urgent_anytime' => true], $this->hours()->of($provider->fresh()));

        $save(['mode' => 'set', 'days' => [1 => ['start' => '08:00', 'end' => '18:00']]])->assertSessionHasErrors('work_schedule');
        $save(['mode' => 'any'])->assertSessionHasNoErrors();
        $this->assertNull($this->hours()->of($provider->fresh()));
        $this->assertFalse($this->hours()->isUnconfirmed($provider->fresh()));
    }

    public function test_app_reads_and_saves_hours_as_json_or_inside_a_photo_upload(): void
    {
        $provider = $this->provider('ช่าง', ['working_hours_start' => '08:00', 'working_hours_end' => '18:00']);
        Sanctum::actingAs($provider->user);

        $this->getJson('/api/v1/provider/me')->assertOk()
            ->assertJsonPath('data.provider.work_hours.mode', 'any')
            ->assertJsonPath('data.provider.work_hours.confirmed', false);

        $days = [['day' => 6, 'on' => true, 'start' => '09:00', 'end' => '12:00'], ['day' => 7, 'on' => false, 'start' => '09:00', 'end' => '12:00']];
        $this->postJson('/api/v1/provider/profile', ['work_schedule' => ['mode' => 'set', 'days' => $days]])->assertOk();
        $this->assertSame([6 => ['09:00', '12:00']], $this->hours()->of($provider->fresh())['days']);

        $this->post('/api/v1/provider/profile', ['work_schedule' => json_encode(['mode' => 'any', 'days' => $days])], ['Accept' => 'application/json'])->assertOk();
        $this->assertNull($this->hours()->of($provider->fresh()));

        $this->postJson('/api/v1/provider/profile', ['work_schedule' => ['mode' => 'set', 'days' => [['day' => 1, 'on' => true, 'start' => '25:00', 'end' => '12:00']]]])
            ->assertStatus(422)->assertJsonValidationErrors('work_schedule');
    }

    public function test_old_app_saving_the_profile_never_wipes_the_weekly_hours(): void
    {
        $provider = $this->provider('ช่าง', $this->schedule([1 => self::DAY, 2 => ['10:00', '15:00']]) + ['working_hours_start' => '08:00', 'working_hours_end' => '18:00']);
        Sanctum::actingAs($provider->user);

        // แอปรุ่นเก่าส่งค่าเดิมกลับมา = ไม่แตะ
        $this->postJson('/api/v1/provider/profile', ['working_hours_start' => '08:00', 'working_hours_end' => '18:00'])->assertOk();
        $this->assertSame([1 => self::DAY, 2 => ['10:00', '15:00']], $this->hours()->of($provider->fresh())['days']);

        // เปลี่ยนเวลาจริง = เปลี่ยนทุกวันที่ทำงาน วันหยุดคงเดิม
        $this->postJson('/api/v1/provider/profile', ['working_hours_start' => '09:00', 'working_hours_end' => '20:00'])->assertOk();
        $this->assertSame([1 => ['09:00', '20:00'], 2 => ['09:00', '20:00']], $this->hours()->of($provider->fresh())['days']);
    }

    public function test_bad_input_never_reaches_the_database(): void
    {
        foreach ([null, 'xx', ['mode' => 'x'], ['mode' => 'set', 'days' => 'x'], ['mode' => 'set', 'days' => [9 => ['on' => 1, 'start' => '08:00', 'end' => '09:00']]]] as $bad) {
            try {
                $this->hours()->fields($bad);
                $this->fail('ต้องไม่ผ่าน: '.json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('work_schedule', $e->errors());
            }
        }
    }

    public function test_hours_never_leak_to_customers(): void
    {
        $this->at('10:00');
        $provider = $this->provider('ช่าง', $this->schedule($this->everyDay(self::DAY)));
        $booking = $this->placeCall();
        $this->bookings()->acceptBooking($booking);

        $this->assertArrayNotHasKey('work_schedule', ServiceProvider::find($provider->id)->toArray());
        Sanctum::actingAs($this->buyer);
        $body = $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('work_schedule', $body);
        $this->assertStringNotContainsString('working_hours', $body);
    }
}
