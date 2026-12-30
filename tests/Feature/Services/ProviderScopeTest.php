<?php

namespace Tests\Feature\Services;

use App\Rules\NoContactDetails;
use App\Services\ServiceTrades\ProviderSkills;
use Laravel\Sanctum\Sanctum;

/**
 * ขอบเขตงานของผู้รับงาน (2026-12-30) — ลูกค้าเห็นก่อนกดเรียกว่าทำได้แค่ไหน
 *
 * - ผู้รับงานเขียนเองได้ต่อประเภทงาน ห้ามใส่ช่องทางติดต่อ (คุยกันในระบบหลังรับงาน)
 * - รายชื่อก่อนเรียกไม่มีเบอร์ พิกัด หรือตารางเวลา
 */
class ProviderScopeTest extends ServiceCallTestCase
{
    private function hoursUrl(array $query = []): string
    {
        return route('user.services.call-hours', $this->trade).'?'.http_build_query($query + ['urgency' => 'now', 'latitude' => self::LAT, 'longitude' => self::LNG]);
    }

    public function test_contact_details_are_spotted_but_ordinary_numbers_are_not(): void
    {
        foreach (['โทร 081-234-5678', '๐๘๑ ๒๓๔ ๕๖๗๘', '+66 81 234 5678', 'line id: somchai', 'แอดไลน์ @chang', 'www.example.com', 'me@example.com'] as $bad) {
            $this->assertTrue(NoContactDetails::found($bad), $bad);
        }
        foreach (['ล้างแอร์ 9000-24000 BTU', 'รับงานสายไฟไม่เกิน 30 แอมป์ 220 โวลต์', 'ออนไลน์ได้', 'สอนออนไลน์: ทุกวัน', 'ประสบการณ์ 10 ปี ไม่รับงานเกิน 2 ชั้น'] as $ok) {
            $this->assertFalse(NoContactDetails::found($ok), $ok);
        }
    }

    public function test_customer_sees_who_may_come_and_what_they_do_before_calling(): void
    {
        $skills = ['topics' => ['replace'], 'match' => []];
        $this->provider('ช่างเอก', ['rating' => 4.8, 'total_reviews' => 12], ['skills' => $skills, 'experience_years' => 7, 'scope' => ['does' => 'เปลี่ยนกลอนทุกยี่ห้อ', 'not' => 'ไม่รับเปิดเซฟ']]);
        $this->provider('ช่างปิดรับงาน', ['rating' => 5, 'status' => 'offline']);
        $this->provider('ทำแต่รถ', [], ['skills' => ['topics' => ['car'], 'match' => []]]);
        $this->actingAs($this->buyer);

        $response = $this->getJson($this->hoursUrl(['topics' => ['replace']]))->assertOk();
        $people = $response->json('data.people');

        // คนที่พร้อมมาก่อน แม้คะแนนน้อยกว่า · คนที่ทำเรื่องนี้ไม่ได้ไม่ขึ้น
        $this->assertSame(['ช่างเอก', 'ช่างปิดรับงาน'], array_column($people, 'name'));
        $this->assertSame([true, false], array_column($people, 'ready'));
        $this->assertSame(['เปลี่ยน / ติดตั้งกลอนใหม่'], $people[0]['skills']);
        $this->assertSame('เปลี่ยนกลอนทุกยี่ห้อ', $people[0]['does']);
        $this->assertSame('ไม่รับเปิดเซฟ', $people[0]['not']);
        $this->assertSame(7, $people[0]['years']);
        $this->assertStringNotContainsString('0812345678', $response->getContent());
        $this->assertSame(['name', 'photo', 'rating', 'reviews', 'ready', 'skills', 'does', 'not', 'years'], array_keys($people[0]));

        // ยังไม่ปักหมุด = ยังไม่บอกรายชื่อ (อาจเป็นคนที่มาไม่ถึง) · นอกพื้นที่ = ว่าง
        $this->getJson(route('user.services.call-hours', $this->trade).'?urgency=now')->assertOk()->assertJsonPath('data.people', []);
        $this->getJson($this->hoursUrl(['latitude' => 18.79, 'longitude' => 98.98]))->assertOk()->assertJsonPath('data.people', []);
    }

    public function test_scope_shows_on_the_booking_for_both_web_and_app(): void
    {
        $this->provider('ช่างเอก', [], ['scope' => ['does' => 'เปลี่ยนกลอนทุกยี่ห้อ', 'not' => null]]);
        $booking = $this->placeCall();
        $this->bookings()->acceptBooking($booking);

        $this->get(route('user.bookings.show', $booking))->assertOk()->assertSee('เปลี่ยนกลอนทุกยี่ห้อ');
        Sanctum::actingAs($this->buyer);
        $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->assertJsonPath('data.provider_scope.does', 'เปลี่ยนกลอนทุกยี่ห้อ');
    }

    public function test_provider_saves_scope_and_the_old_app_never_wipes_it(): void
    {
        $provider = $this->provider('ช่าง');
        $id = $this->trade->id;
        Sanctum::actingAs($provider->user);
        $save = fn (array $skills) => $this->postJson('/api/v1/provider/profile', ['categories' => [$id], 'skills' => [$id => $skills]]);

        $save(['topics' => ['replace'], 'match' => [], 'years' => 3, 'does' => '  เปลี่ยน   กลอน ', 'not' => ''])->assertOk();
        $saved = fn () => app(ProviderSkills::class)->saved($provider->fresh()->categories->first());
        $this->assertSame(['topics' => ['replace'], 'match' => [], 'years' => 3, 'does' => 'เปลี่ยน กลอน', 'not' => null], $saved());

        // แอปรุ่นก่อนไม่รู้จักช่องนี้
        $save(['topics' => ['copy'], 'match' => [], 'years' => 4])->assertOk();
        $this->assertSame(['copy'], $saved()['topics']);
        $this->assertSame('เปลี่ยน กลอน', $saved()['does']);

        $save(['topics' => ['copy'], 'does' => 'โทร 0812345678'])->assertStatus(422)->assertJsonValidationErrors("skills.{$id}.does");
        $save(['topics' => ['copy'], 'years' => null, 'does' => '', 'not' => ''])->assertOk();
        $this->assertNull($saved()['does']);
        $this->getJson('/api/v1/provider/me')->assertOk()->assertJsonPath('data.provider.categories.0.skills.does', null);
    }

    public function test_web_profile_saves_scope(): void
    {
        $provider = $this->provider('ช่าง');
        $id = $this->trade->id;
        $this->actingAs($provider->user)->get(route('provider.profile.edit'))->assertOk()->assertSee('ขอบเขตงานที่ทำได้');

        $this->put(route('provider.profile.update'), [
            'display_name' => 'ช่าง', 'phone' => '0812345678', 'categories' => [$id],
            'skills' => [$id => ['topics' => ['replace'], 'years' => '', 'does' => 'เปลี่ยนกลอน', 'not' => 'ไม่รับเปิดเซฟ']],
        ])->assertSessionHasNoErrors();

        $saved = app(ProviderSkills::class)->saved($provider->fresh()->categories->first());
        $this->assertSame(['replace'], $saved['topics']);
        $this->assertSame('ไม่รับเปิดเซฟ', $saved['not']);
    }
}
