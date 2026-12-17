<?php

namespace Tests\Feature\Mlm;

use App\Models\MlmMember;
use App\Services\MlmCommissionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ตัวนับชั้น transaction หลัง deadlock ในตัวคำนวณค่าคอม (ต้องใช้ MySQL — รันบน CI)
 *
 * เมื่อเกิด deadlock InnoDB ย้อนทั้ง transaction (savepoint หายหมด) → ROLLBACK TO SAVEPOINT ของตัวคำนวณล้ม
 * เดิม error นั้นถูกกลืนโดยไม่ลดตัวนับของ Laravel → ตัวนับค้าง ทั้งที่ฐานข้อมูลไม่มี transaction แล้ว
 * ออเดอร์ถัดไปใน process เดียวกันจึงเขียนเงินแบบ autocommit (ย้อนไม่ได้เมื่อพลาดกลางทาง)
 */
class CommissionEngineDeadlockTransactionLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_transaction_level_matches_database_after_deadlock_inside_engine(): void
    {
        // จำลอง deadlock กลางการคำนวณ: ฐานข้อมูลย้อนทั้ง transaction แล้วโยน error 1213
        $service = new class extends MlmCommissionService
        {
            protected function isUnilevelEnabled(): bool
            {
                DB::unprepared('ROLLBACK');

                throw new QueryException(
                    'mysql',
                    'update `mlm_members` set `total_earnings` = ? where `id` = ?',
                    [],
                    new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction')
                );
            }
        };

        $member = (new MlmMember)->forceFill(['id' => 1]);

        try {
            $service->calculateCommissionsWithRollup($member, 100.0, 'purchase', 1);
            $this->fail('deadlock ต้องถูกโยนต่อให้ผู้เรียกลองใหม่ทั้งก้อน');
        } catch (QueryException $e) {
            $this->assertTrue($service->isConcurrencyError($e));
        }

        $this->assertSame(
            0,
            DB::transactionLevel(),
            'ฐานข้อมูลไม่มี transaction เหลือแล้ว ตัวนับของ Laravel ต้องเป็น 0 ด้วย'
        );
    }
}
