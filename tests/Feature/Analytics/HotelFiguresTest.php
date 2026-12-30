<?php

namespace Tests\Feature\Analytics;

use App\Models\Hotel;
use App\Models\User;
use App\Services\Analytics\HotelAnalytics;
use App\Services\Analytics\HotelInsights;
use App\Support\Analytics\Period;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ตัวเลขหน้าโรงแรม: เงินคือส่วนของโรงแรมที่จ่ายแล้ว คืนนับเฉพาะที่อยู่ในช่วง และไม่ปนโรงแรมอื่น
 */
class HotelFiguresTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private User $owner;

    private int $room;

    private HotelAnalytics $analytics;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));
        $this->hotel = $this->makeHotel('บ้านริมน้ำ');
        $this->room = $this->makeRoom($this->hotel, 'สแตนดาร์ด', 4);
        $this->owner = User::factory()->create();
        $this->owner->forceFill(['is_hotel_admin' => true, 'managed_hotel_id' => $this->hotel->id])->save();
        $this->analytics = app(HotelAnalytics::class);
    }

    private function makeHotel(string $name): Hotel
    {
        $id = DB::table('hotels')->insertGetId(['name' => $name, 'slug' => uniqid('h'), 'address' => 'อุดรธานี', 'city' => 'อุดรธานี', 'created_at' => now(), 'updated_at' => now()]);

        return Hotel::findOrFail($id);
    }

    private function makeRoom(Hotel $hotel, string $name, int $rooms): int
    {
        return DB::table('room_types')->insertGetId(['hotel_id' => $hotel->id, 'name' => $name, 'slug' => uniqid('r'), 'total_rooms' => $rooms, 'base_price' => 1000, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** การจองคืนละ 1,000 บาท (ลูกค้าจ่าย 1,177 รวม GP 10% และ VAT 7%) */
    private function book(string $in, string $out, ?string $paidAt, array $overrides = []): int
    {
        $nights = (int) Carbon::parse($in)->diffInDays(Carbon::parse($out));

        return DB::table('hotel_bookings')->insertGetId($overrides + [
            'booking_number' => uniqid('HB'), 'hotel_id' => $this->hotel->id, 'user_id' => $this->owner->id, 'room_type_id' => $this->room,
            'guest_name' => 'สมชาย ใจดี', 'guest_email' => 'guest@example.com', 'guest_phone' => '0800000000',
            'check_in_date' => $in, 'check_out_date' => $out, 'number_of_nights' => $nights, 'number_of_rooms' => 1, 'room_price' => 1100,
            'subtotal' => 1100 * $nights, 'tax_amount' => 77 * $nights, 'platform_gp_amount' => 100 * $nights, 'hotel_net_amount' => 1000 * $nights, 'total_amount' => 1177 * $nights,
            'status' => $paidAt ? 'confirmed' : 'pending', 'payment_status' => $paidAt ? 'paid' : 'pending', 'payment_date' => $paidAt,
            'created_at' => $paidAt ? Carbon::parse($paidAt)->subDays(3) : now(), 'updated_at' => now(),
        ]);
    }

    public function test_income_is_the_hotels_own_share_of_paid_bookings_on_the_day_they_were_paid(): void
    {
        $this->book('2027-01-05', '2027-01-07', '2026-12-20 10:00');
        $this->book('2027-01-05', '2027-01-06', '2026-12-21 10:00', ['refund_amount' => 588.5]);
        $this->book('2027-01-05', '2027-01-06', '2026-12-22 10:00', ['status' => 'cancelled']);
        $this->book('2027-01-05', '2027-01-06', '2026-12-23 10:00', ['payment_status' => 'refunded']);
        $this->book('2027-01-05', '2027-01-06', null);
        $this->book('2027-01-05', '2027-01-06', '2026-11-20 10:00');
        $other = $this->makeHotel('โรงแรมอื่น');
        $this->book('2027-01-05', '2027-01-06', '2026-12-20 10:00', ['hotel_id' => $other->id]);

        $sum = $this->analytics->money($this->hotel, Period::preset('this_month'));

        $this->assertSame(2500.0, $sum['net']);
        $this->assertSame(2942.5, $sum['guest']);
        $this->assertSame(250.0, $sum['gp']);
        $this->assertSame(2, $sum['bookings']);
        $this->assertSame(2000.0, $sum['buckets']['2026-12-20']['net']);
        $this->assertEqualsWithDelta($sum['guest'], $sum['net'] + $sum['gp'] + $sum['tax'], 0.01);
    }

    public function test_occupancy_counts_only_the_nights_inside_the_period_and_never_the_checkout_night(): void
    {
        // พัก 29 ธ.ค. ถึง 3 ม.ค. = 5 คืน อยู่ในช่วง 30 ถึง 31 ธ.ค. แค่ 2 คืน
        $this->book('2026-12-29', '2027-01-03', '2026-12-01 10:00', ['status' => 'checked_in', 'number_of_rooms' => 2]);
        $this->book('2026-12-28', '2026-12-30', '2026-12-01 10:00', ['status' => 'completed']);
        $this->book('2026-12-30', '2026-12-31', '2026-12-01 10:00', ['status' => 'cancelled']);

        $nights = $this->analytics->nights($this->hotel, Carbon::parse('2026-12-30'), Carbon::parse('2026-12-31'));

        $this->assertSame(['2026-12-30' => 2, '2026-12-31' => 2], $nights['days']);
        $this->assertSame(4, $nights['sold']);
        $this->assertSame(50.0, $nights['rate']);
        $this->assertSame(2000.0, $nights['value']);
    }

    public function test_the_year_chart_has_every_month_once_on_the_31st(): void
    {
        $this->assertCount(12, Period::preset('365d')->buckets());
        $this->book('2026-11-05', '2026-11-06', '2026-11-01 10:00');
        $this->actingAs($this->owner)->get(route('hotel-admin.dashboard', ['period' => '365d']))->assertOk()
            ->assertSee('ก.พ. 69')->assertSee('พ.ย. 69');
    }

    public function test_every_hotel_page_shows_real_rows_of_this_hotel_only(): void
    {
        $mine = $this->book('2026-12-31', '2027-01-01', '2026-12-20 10:00');
        $theirs = $this->book('2026-12-31', '2027-01-01', '2026-12-20 10:00', ['hotel_id' => $this->makeHotel('โรงแรมอื่น')->id, 'guest_name' => 'คนของที่อื่น']);
        DB::table('hotel_reviews')->insert(['hotel_id' => $this->hotel->id, 'booking_id' => $mine, 'user_id' => $this->owner->id, 'overall_rating' => 4, 'comment' => 'วิวสวย', 'guest_name' => 'มาลี', 'is_approved' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner);

        $this->get(route('hotel-admin.dashboard'))->assertOk()->assertSee('สมชาย ใจดี')->assertSee('฿1,000')->assertSee('วิวสวย')->assertDontSee('คนของที่อื่น');
        $this->get(route('hotel-admin.reports.revenue'))->assertOk()->assertSee('฿1,177');
        $this->get(route('hotel-admin.reports.occupancy'))->assertOk()->assertSee('สแตนดาร์ด');
        $this->get(route('hotel-admin.bookings.index', ['status' => 'confirmed']))->assertOk()->assertSee('สมชาย ใจดี')->assertDontSee('คนของที่อื่น');
        $this->get(route('hotel-admin.bookings.show', $mine))->assertOk()->assertSee('0800000000');
        $this->get(route('hotel-admin.bookings.show', $theirs))->assertNotFound();
        $this->get(route('hotel-admin.rooms.index'))->assertOk()->assertSee('สแตนดาร์ด');
        $csv = $this->get(route('hotel-admin.reports.export', ['period' => '30d']))->assertOk()->streamedContent();
        $this->assertStringContainsString("2026-12-20,1000,1177,1,0\n", $csv);
    }

    public function test_old_report_links_with_date_from_still_choose_the_range(): void
    {
        $this->actingAs($this->owner)->get(route('hotel-admin.reports.revenue', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
            ->assertOk()->assertSee('1 พ.ย. – 30 พ.ย. 2569');
    }

    public function test_an_owner_can_answer_only_reviews_of_their_own_hotel(): void
    {
        $other = $this->makeHotel('โรงแรมอื่น');
        $row = fn (int $hotel) => DB::table('hotel_reviews')->insertGetId(['hotel_id' => $hotel, 'booking_id' => $this->book('2026-12-01', '2026-12-02', '2026-11-20 10:00', ['hotel_id' => $hotel]), 'user_id' => $this->owner->id, 'overall_rating' => 5, 'guest_name' => 'มาลี', 'is_approved' => true, 'created_at' => now(), 'updated_at' => now()]);
        $mine = $row($this->hotel->id);
        $theirs = $row($other->id);
        $this->actingAs($this->owner);

        $this->get(route('hotel-admin.reviews.index', ['show' => 'unanswered']))->assertOk()->assertSee('รอตอบ 1');
        $this->post(route('hotel-admin.reviews.reply', $mine), ['response' => 'ขอบคุณค่ะ'])->assertRedirect()->assertSessionHas('success');
        $this->post(route('hotel-admin.reviews.reply', $theirs), ['response' => 'ขอบคุณค่ะ'])->assertNotFound();
        $this->assertSame('ขอบคุณค่ะ', DB::table('hotel_reviews')->where('id', $mine)->value('hotel_response'));
        $this->assertNull(DB::table('hotel_reviews')->where('id', $theirs)->value('hotel_response'));
    }

    public function test_insights_speak_only_when_there_is_something_to_do(): void
    {
        $period = Period::preset('30d');
        $tips = fn () => array_column(app(HotelInsights::class)->build($this->hotel, $period, $this->analytics->money($this->hotel, $period), $this->analytics->money($this->hotel, $period, true)), 'key');

        $this->assertSame(['quietWeekend'], $tips());
        foreach (['2027-01-01', '2027-01-08'] as $friday) {
            $this->book($friday, Carbon::parse($friday)->addDays(2)->toDateString(), '2026-12-20 10:00', ['number_of_rooms' => 3]);
        }
        $this->assertSame([], $tips());
        $this->book('2027-01-20', '2027-01-21', null);
        $this->assertSame(['pending'], $tips());
    }

    public function test_a_hotel_without_rooms_is_told_what_to_do_first(): void
    {
        DB::table('room_types')->update(['is_active' => false]);
        $this->actingAs($this->owner)->get(route('hotel-admin.reports.occupancy'))->assertOk()->assertSee('ยังไม่มีห้องที่เปิดขาย');
        $this->get(route('hotel-admin.dashboard'))->assertOk()->assertSee('อ่านไม่ได้');
    }
}
