<?php

namespace Tests\Feature\AuditFixes;

use App\Exceptions\RiderJobException;
use App\Models\Rider;
use App\Models\User;
use App\Services\RiderAccountService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * audit: riders.id_card_number ไม่ซ้ำในระดับฐานข้อมูล (เฉพาะแถวที่ยังไม่ถูกลบ) + migration ปลอดภัยกับข้อมูลซ้ำเดิม
 */
class RiderIdCardUniqueIndexTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX = 'riders_id_card_number_active_unique';

    private function migration(): object
    {
        return require database_path('migrations/2026_11_22_000001_add_unique_active_id_card_number_to_riders.php');
    }

    private function rider(?string $idCard, array $attrs = []): Rider
    {
        return Rider::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'full_name' => 'ไรเดอร์', 'phone' => '0800000000', 'id_card_number' => $idCard, 'status' => 'pending',
        ], $attrs));
    }

    public function test_active_duplicate_is_rejected_but_null_and_soft_deleted_are_allowed(): void
    {
        $this->assertTrue(Schema::hasIndex('riders', self::INDEX));

        $this->rider(null);
        $this->rider(null);
        $old = $this->rider('3100200345676');
        $old->delete();
        $this->rider('3100200345676'); // เลขเดิมของแถวที่ถูกลบ → สมัครใหม่ได้ (ตรงกับ validation)

        $this->expectException(UniqueConstraintViolationException::class);
        $this->rider('3100200345676');
    }

    public function test_migration_skips_the_index_when_duplicates_exist_and_keeps_the_data(): void
    {
        $migration = $this->migration();
        $migration->down();
        $this->assertFalse(Schema::hasIndex('riders', self::INDEX));

        $a = $this->rider('1101700230707');
        $b = $this->rider('1101700230707');

        $migration->up();

        $this->assertFalse(Schema::hasIndex('riders', self::INDEX), 'มีเลขซ้ำ → ไม่สร้าง index');
        $this->assertSame(2, DB::table('riders')->whereIn('id', [$a->id, $b->id])->count(), 'ไม่ลบข้อมูล');

        // แก้ข้อมูลซ้ำแล้วรันใหม่ → สร้างได้ · down/up กลับไปกลับมาได้
        $b->forceFill(['id_card_number' => null])->save();
        $migration->up();
        $this->assertTrue(Schema::hasIndex('riders', self::INDEX));
        $migration->down();
        $this->assertFalse(Schema::hasIndex('riders', self::INDEX));
        $this->assertFalse(Schema::hasColumn('riders', 'id_card_number_active'));
        $migration->up();
        $this->assertTrue(Schema::hasIndex('riders', self::INDEX));
    }

    public function test_race_on_the_same_id_card_tells_the_real_reason(): void
    {
        $this->rider('3100200345676');
        $user = User::factory()->create();

        try {
            app(RiderAccountService::class)->register($user, [
                'full_name' => 'คนที่สอง', 'phone' => '0811111111', 'id_card_number' => '3100200345676',
            ]);
            $this->fail('ต้องชน unique เลขบัตร');
        } catch (RiderJobException $e) {
            $this->assertSame('เลขบัตรประชาชนนี้ถูกใช้สมัครไรเดอร์แล้ว', $e->getMessage());
        }
    }
}
