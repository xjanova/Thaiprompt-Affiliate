<?php

namespace Tests\Feature;

use App\Services\Fortune\LifeGraphService;
use App\Services\Fortune\LifeGraphTables;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\Concerns\BuildsJuntraServerSchema;
use Tests\TestCase;

/**
 * 📈 /api/v1/juntra/server/fortune/lifegraph — กราฟชีวิตให้โรงละครคำทำนายของเว็บ
 *
 * ตัวเลขต้องชุดเดียวกับรูปกราฟใน LINE (LifeGraphService::forInputs) — อ้างอิงค่าจาก LifeGraphTest
 */
class JuntraServerLifeGraphApiTest extends TestCase
{
    use BuildsJuntraServerSchema;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-12 12:00:00');
        LifeGraphService::flush();

        $this->buildJuntraServerSchema();
        config(['services.juntra.server_client_ids' => []]);
        Cache::flush();

        $client = app(ClientRepository::class)->create(
            null,
            'Juntra Chantra SSO',
            'https://xn--82c4af5bzdj.online/auth/thaiprompt/callback',
            'oauth_users'
        );
        Passport::actingAsClient($client, [], 'api-oauth');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        LifeGraphService::flush();
        parent::tearDown();
    }

    public function test_returns_the_same_graph_as_the_line_image(): void
    {
        $res = $this->withToken('server-token')->postJson('/api/v1/juntra/server/fortune/lifegraph', [
            'birth_date' => '1990-05-16',
            'birth_time' => '21:30',
            'birth_place' => 'กรุงเทพมหานคร',
        ])->assertOk();

        $g = LifeGraphService::forInputs('1990-05-16', 21.5, 'กรุงเทพมหานคร');
        $this->assertNotNull($g);
        // JSON เขียน 50.0 เป็น 50 — เทียบค่า ไม่เทียบชนิด
        $this->assertEquals(array_column($g['years'], 'score'), array_column($res->json('data.years'), 1));
        // ช่วงดาวเสวยตรงกับ LifeGraphTest (8:0-12, 6:12-33, …)
        $this->assertSame([0, 12], [$res->json('data.periods.0.from_age'), $res->json('data.periods.0.to_age')]);
        $this->assertSame(36, $res->json('data.current.age'));
        $this->assertSame([12, 21, 27], array_column($res->json('data.peaks'), 'age'));
        $this->assertSame('กรุงเทพมหานคร', $res->json('data.profile.province'));
        // ฉบับย่อ — ไม่ส่งก้อนเหตุผลรายปี/น้ำหนักออกไป
        $this->assertArrayNotHasKey('weights', $res->json('data'));
    }

    public function test_unknown_place_falls_back_and_bad_dates_are_rejected(): void
    {
        $this->withToken('server-token')->postJson('/api/v1/juntra/server/fortune/lifegraph', [
            'birth_date' => '1985-01-06',
            'birth_place' => 'ดาวอังคาร',
        ])->assertOk()->assertJsonPath('data.profile.province', null)->assertJsonPath('data.profile.birth_time', null);

        $this->withToken('server-token')->postJson('/api/v1/juntra/server/fortune/lifegraph', [
            'birth_date' => '16/05/1990',
        ])->assertStatus(422);
    }

    /**
     * 🌟 (2026-11-15) ฉากดาวเจ้าชนะของโรงละคร — ทักษา 8 ภูมิเวียนจากดาวเจ้าวันเกิดตามตำรา
     *
     * ตรึงสองเคสที่รู้คำตอบจากตำรา: เกิดวันอาทิตย์ (ศรี = พุธ · กาลกิณี = ศุกร์)
     * และพุธกลางคืน = ราหู (ศรี = จันทร์ · กาลกิณี = พฤหัสบดี)
     */
    public function test_the_birth_star_block_follows_the_thaksa_wheel(): void
    {
        // 6 ม.ค. 1985 = วันอาทิตย์ · ไม่ทราบเวลา
        $sun = $this->withToken('server-token')->postJson('/api/v1/juntra/server/fortune/lifegraph', [
            'birth_date' => '1985-01-06',
        ])->assertOk();
        $this->assertSame('อาทิตย์', \Carbon\Carbon::parse('1985-01-06')->locale('th')->dayName);
        $sun->assertJsonPath('data.star.lord.planet', 1)
            ->assertJsonPath('data.star.lord.planet_th', 'อาทิตย์')
            ->assertJsonPath('data.star.lord.element', 'ไฟ')
            ->assertJsonPath('data.star.lord.period_years', 6);
        $this->assertSame(
            ['บริวาร' => 'อาทิตย์', 'อายุ' => 'จันทร์', 'เดช' => 'อังคาร', 'ศรี' => 'พุธ', 'มูละ' => 'เสาร์', 'อุตสาหะ' => 'พฤหัสบดี', 'มนตรี' => 'ราหู', 'กาลกิณี' => 'ศุกร์'],
            array_column($sun->json('data.star.thaksa'), 'planet_th', 'bhava'),
        );
        foreach ($sun->json('data.star.thaksa') as $row) {
            $this->assertNotSame('', $row['meaning'], $row['bhava']);
            $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', (string) $row['hex']);
            // ราศีกับมาตรฐานดาวมาคู่กันเสมอ — ไม่แน่ใจราศี (ไม่ทราบเวลา) = ไม่ส่งทั้งคู่
            $this->assertSame($row['sign'] === null, $row['dignity'] === null, $row['planet_th']);
            // ไม่แน่ใจราศี = ไม่มีตำแหน่งบนจักรราศี · แน่ใจ = องศาอยู่ในราศีที่บอก
            $this->assertSame($row['sign'] === null, $row['lon'] === null, $row['planet_th']);
            if ($row['lon'] !== null) {
                $this->assertSame($row['sign'], LifeGraphTables::SIGNS[(int) floor($row['lon'] / 30)], $row['planet_th']);
            }
        }
        $this->assertFalse($sun->json('data.star.time_known'));
        // วันนั้นพุธย้ายราศี (พิจิก → ธนู) จึงไม่มีทั้งราศีและองศา
        $mercury = collect($sun->json('data.star.thaksa'))->firstWhere('planet_th', 'พุธ');
        $this->assertNull($mercury['sign']);
        $this->assertNull($mercury['lon']);
        // ไม่ส่งของที่ยังไม่ผ่านตำรา/กติกา: ดาวมิตร-ศัตรู สีมงคล เลขนำโชค
        $this->assertSame(['planet', 'planet_th', 'hex', 'element', 'trait', 'period_years'], array_keys($sun->json('data.star.lord')));

        // 16 พ.ค. 1990 = วันพุธ 21:30 → พุธกลางคืน ดาวเจ้าวันเกิดคือราหู
        $rahu = $this->withToken('server-token')->postJson('/api/v1/juntra/server/fortune/lifegraph', [
            'birth_date' => '1990-05-16', 'birth_time' => '21:30', 'birth_place' => 'กรุงเทพมหานคร',
        ])->assertOk();
        $rahu->assertJsonPath('data.star.lord.planet', 8)->assertJsonPath('data.star.lord.planet_th', 'ราหู');
        $this->assertSame(
            ['บริวาร' => 'ราหู', 'อายุ' => 'ศุกร์', 'เดช' => 'อาทิตย์', 'ศรี' => 'จันทร์', 'มูละ' => 'อังคาร', 'อุตสาหะ' => 'พุธ', 'มนตรี' => 'เสาร์', 'กาลกิณี' => 'พฤหัสบดี'],
            array_column($rahu->json('data.star.thaksa'), 'planet_th', 'bhava'),
        );
        // ทราบเวลาเกิด = รู้ราศีของดาวทุกดวง
        foreach ($rahu->json('data.star.thaksa') as $row) {
            $this->assertNotNull($row['sign'], $row['planet_th']);
            $this->assertContains($row['dignity'], ['เกษตร', 'อุจ', 'นิจ', 'ประ', 'กลาง'], $row['planet_th']);
            $this->assertSame($row['sign'], LifeGraphTables::SIGNS[(int) floor($row['lon'] / 30)], $row['planet_th']);
            $this->assertSame($row['deg'] + 0.5, fmod($row['lon'], 30.0), $row['planet_th']);
            $this->assertIsBool($row['retro']);
        }
        $this->assertTrue($rahu->json('data.star.time_known'));
        // ราศีตรงกับผังที่ LifeGraph คำนวณ (ชุดเดียวกับรูปกราฟใน LINE)
        $g = LifeGraphService::forInputs('1990-05-16', 21.5, 'กรุงเทพมหานคร');
        // (เทียบค่ารายดาว — ลำดับต่างกันได้: ทักษาเวียนจากดาวเจ้าวันเกิด ส่วนผังเรียงตามลำดับทักษาตายตัว)
        $this->assertEquals(
            array_column($g['natal']['planets'], 'sign', 'planet_th'),
            array_column($rahu->json('data.star.thaksa'), 'sign', 'planet_th'),
        );
    }
}
