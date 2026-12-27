<?php

namespace Tests\Feature\Services;

use App\Services\ServiceTrades\TradeCatalog;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * สมุดอาชีพ (config/service_trades.php) — ทุกอาชีพต้องมีข้อมูลครบและคำถามต้องชี้ไปตัวเลือกที่มีจริง
 */
class TradeCatalogTest extends TestCase
{
    private function catalog(): TradeCatalog
    {
        return app(TradeCatalog::class);
    }

    public function test_every_trade_is_complete_and_consistent(): void
    {
        $slugs = $this->catalog()->slugs();
        $this->assertGreaterThanOrEqual(41, count($slugs));

        foreach ($slugs as $slug) {
            $t = $this->catalog()->forSlug($slug);
            foreach (['provider', 'call'] as $key) {
                $this->assertNotSame('', trim($t[$key]), "{$slug}: ไม่มี {$key}");
            }
            $this->assertContains($t['place'], TradeCatalog::PLACES, $slug);
            $this->assertGreaterThanOrEqual(3, count($t['topic']['options']), "{$slug}: ตัวเลือกเรื่องหลักน้อยไป");
            $this->assertNotEmpty($t['questions'], "{$slug}: ไม่มีคำถามของอาชีพ");
            $this->assertCount(3, $t['steps'], "{$slug}: ปุ่มขั้นงานต้องมี 3 ขั้น");
            if ($t['place'] === 'route') {
                $this->assertCount(2, $t['route_labels'], "{$slug}: ต้องมีชื่อต้นทาง ปลายทาง");
            }

            $topicKeys = array_column($t['topic']['options'], 'key');
            $questionKeys = [];
            foreach ($t['questions'] as $q) {
                $this->assertContains($q['type'], TradeCatalog::QUESTION_TYPES, "{$slug}.{$q['key']}");
                $this->assertNotContains($q['key'], $questionKeys, "{$slug}: คำถามซ้ำ {$q['key']}");
                $questionKeys[] = $q['key'];
                $this->assertSame([], array_values(array_diff($q['for'], $topicKeys)), "{$slug}.{$q['key']}: for ชี้ตัวเลือกที่ไม่มี");
                if (in_array($q['type'], ['choice', 'multi'], true)) {
                    $this->assertGreaterThanOrEqual(2, count($q['options']), "{$slug}.{$q['key']}: ตัวเลือกน้อยไป");
                }
            }
        }
    }

    public function test_every_trade_sits_in_one_group_and_every_new_category_has_an_icon(): void
    {
        $grouped = array_merge(...array_values(config('service_trades.groups')));
        $this->assertSame(count($grouped), count(array_unique($grouped)), 'มีอาชีพอยู่สองกลุ่ม');
        $this->assertEqualsCanonicalizing($this->catalog()->slugs(), $grouped);

        foreach (config('service_trades.trades') as $slug => $trade) {
            if (isset($trade['category'])) {
                $this->assertFileExists(public_path("icons/services/{$slug}.svg"));
            }
        }
    }

    public function test_category_names_from_admin_find_the_right_trade(): void
    {
        foreach ([
            'หมอนวดแผนไทย' => 'massage-spa',
            'ครูสอนพิเศษคณิต' => 'tutoring',
            'ซ่อมเครื่องใช้ไฟฟ้า' => 'appliance-repair',
            'ช่างไฟฟ้า' => 'electrician',
            'บริการล้างรถ' => 'car-wash',
            'รถเสียกลางทาง' => 'roadside-assist',
        ] as $name => $slug) {
            $this->assertSame($slug, $this->catalog()->slugFor('custom-slug', $name), $name);
        }
        $this->assertNull($this->catalog()->slugFor('custom-slug', 'บริการลึกลับ'));
    }

    public function test_answers_are_checked_against_the_trade(): void
    {
        $trade = $this->catalog()->forSlug('roadside-assist');

        try {
            $this->catalog()->buildIntake($trade, []);
            $this->fail('ต้องไม่ผ่านเมื่อไม่ตอบอะไรเลย');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('topics', $e->errors());
        }

        // ยางแตก → ต้องถามยางอะไหล่ · น้ำมันหมดเท่านั้นที่ถามชนิดน้ำมัน
        try {
            $this->catalog()->buildIntake($trade, ['topics' => ['tire'], 'answers' => ['vehicle' => 'ไม่มีตัวเลือกนี้']]);
            $this->fail('ต้องไม่ผ่านเมื่อขาดคำตอบบังคับ');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('answers.spare', $e->errors());
            $this->assertArrayHasKey('answers.vehicle', $e->errors());
            $this->assertArrayNotHasKey('answers.fuel', $e->errors());
        }
    }
}
