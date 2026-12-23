<?php

namespace Tests\Feature\Mlm;

use App\Models\MlmMember;
use App\Services\MlmCommissionService;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * deadlock ในตัวคำนวณค่าคอม (ต้องใช้ MySQL — รันบน CI)
 *
 * InnoDB ย้อนทั้ง transaction (savepoint หายหมด) → ROLLBACK TO SAVEPOINT ของตัวคำนวณไม่มีอะไรให้ย้อน
 * - ตัวนับชั้นของ Laravel ต้องลดตามปกติ (เดิมค้างสูง ออเดอร์ถัดไปใน process เดียวกันเขียนแบบ autocommit)
 * - ห้ามรีเซ็ตเป็น 0 (แก้ครั้งก่อน) เพราะการจ่ายเงินชั้นนอกยังทำงานอยู่ จะเขียนต่อแล้วตอบว่าสำเร็จทั้งที่ข้อมูลหายหมด
 */
class CommissionEngineDeadlockTransactionLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_deadlock_inside_engine_reaches_the_caller_and_blocks_further_writes(): void
    {
        DB::beforeExecuting(function (string $query, array $bindings) {
            if (str_contains($query, 'commission_deadlock_probe')) {
                throw new QueryException('mysql', $query, $bindings, new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }
        });

        $service = new class extends MlmCommissionService
        {
            protected function isUnilevelEnabled(): bool
            {
                DB::select('select 1 as commission_deadlock_probe');

                return false;
            }
        };

        $member = (new MlmMember)->forceFill(['id' => 1]);
        $level = DB::transactionLevel();

        try {
            $service->calculateCommissionsWithRollup($member, 100.0, 'purchase', 1);
            $this->fail('deadlock ต้องถูกโยนต่อให้ผู้เรียกลองใหม่ทั้งก้อน');
        } catch (QueryException $e) {
            $this->assertTrue($service->isConcurrencyError($e));
        }

        $this->assertSame($level, DB::transactionLevel(), 'ลดเฉพาะชั้นของตัวคำนวณ ไม่แตะชั้นของผู้เรียก');

        // ชั้นนอกยังไม่จบ → เขียนต่อไม่ได้ ไม่ว่าผู้เรียกจะกลืน error ไว้หรือไม่
        $this->expectException(DeadlockException::class);
        DB::select('select 1');
    }
}
