<?php

namespace Tests\Feature\Money;

use App\Database\GuardedMySqlConnection;
use App\Models\Notification as InboxNotification;
use App\Models\Order;
use App\Models\PlatformWallet;
use App\Models\WalletDebt;
use App\Services\Payment\PaymentService;
use App\Support\TransactionGuard;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * 🔒 (2026-12-22) ชนล็อก (deadlock) แล้วมีโค้ดกลืน error ไว้ → ห้ามเหลือข้อมูลครึ่งเดียวในฐานข้อมูล
 *
 * ส่วนแรกใช้ connection แยกกับตารางชั่วคราว (เปิด transaction ชั้นนอกสุดจริงได้ ไม่ติด transaction ที่ครอบเทสต์)
 */
class GuardedMySqlConnectionTest extends MoneyTestCase
{
    private const DEADLOCK = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';

    private ?Connection $db = null;

    private int $deadlocksLeft = 0;

    protected function tearDown(): void
    {
        $this->db?->disconnect();

        parent::tearDown();
    }

    /** connection ใหม่ + ตารางชั่วคราว · คำสั่งที่มีคำว่า victim จะถูกเลือกเป็นเหยื่อ deadlock ตามจำนวนครั้งที่กำหนด */
    private function guarded(int $deadlocks = 1): Connection
    {
        config(['database.connections.guard_test' => config('database.connections.mysql')]);
        DB::purge('guard_test');
        $this->db = DB::connection('guard_test');
        $this->db->statement('create temporary table guard_rows (id int auto_increment primary key, name varchar(50)) engine=InnoDB');
        $this->deadlocksLeft = $deadlocks;

        $this->db->beforeExecuting(function (string $query, array $bindings, Connection $connection) {
            if ($this->deadlocksLeft > 0 && in_array('victim', $bindings, true)) {
                $this->deadlocksLeft--;
                $connection->getPdo()->exec('ROLLBACK'); // InnoDB ย้อนทั้ง transaction ก่อนตอบ error

                throw new QueryException('mysql', $query, $bindings, new \PDOException(self::DEADLOCK));
            }
        });

        return $this->db;
    }

    private function add(string $name): void
    {
        $this->db->table('guard_rows')->insert(['name' => $name]);
    }

    private function swallow(callable $work): void
    {
        try {
            $work();
        } catch (\Throwable) {
            // โค้ดจริงหลายจุดทำแบบนี้: "งานรองล้มห้ามกระทบงานหลัก"
        }
    }

    /** @return array<int, string> */
    private function rows(): array
    {
        return $this->db->table('guard_rows')->orderBy('id')->pluck('name')->all();
    }

    public function test_the_app_uses_the_guarded_connection(): void
    {
        $this->assertInstanceOf(GuardedMySqlConnection::class, DB::connection());
    }

    public function test_a_swallowed_deadlock_restarts_the_whole_transaction(): void
    {
        $this->guarded();
        $rounds = 0;

        $result = $this->db->transaction(function () use (&$rounds) {
            $rounds++;
            $this->add('เงินออก');
            $this->swallow(fn () => $this->add('victim'));
            $this->add('เงินเข้า');

            return 'สำเร็จ';
        }, TransactionGuard::ATTEMPTS);

        $this->assertSame('สำเร็จ', $result);
        $this->assertSame(2, $rounds);
        $this->assertSame(['เงินออก', 'victim', 'เงินเข้า'], $this->rows(), 'ครบทั้งก้อน ไม่ซ้ำ ไม่ขาด');
        $this->assertSame(0, $this->db->transactionLevel());
    }

    public function test_without_retries_it_fails_and_leaves_nothing_behind(): void
    {
        $this->guarded();
        $error = null;

        try {
            $this->db->transaction(function () {
                $this->add('เงินออก');
                $this->swallow(fn () => $this->add('victim'));
                $this->swallow(fn () => $this->add('เขียนหลังชนล็อก'));

                return 'สำเร็จ';
            });
        } catch (\Throwable $e) {
            $error = $e;
        }

        $this->assertNotNull($error, 'ห้ามตอบว่าสำเร็จทั้งที่งานหายไปแล้ว');
        $this->assertTrue(TransactionGuard::isConcurrencyError($error));
        $this->assertSame([], $this->rows());

        // จบก้อนที่ล้มแล้ว connection ใช้งานต่อได้ตามปกติ
        $this->db->transaction(fn () => $this->add('งานถัดไป'));
        $this->assertSame(['งานถัดไป'], $this->rows());
    }

    public function test_resetting_the_counter_inside_does_not_unlock_the_transaction(): void
    {
        $this->guarded(99);

        try {
            $this->db->transaction(function () {
                $this->add('เงินออก');
                // ตัวคำนวณค่าคอมเดิม: ย้อนตัวนับเป็น 0 แล้วกลืน error → ชั้นนอกเขียนต่อแบบ autocommit
                $this->swallow(fn () => $this->db->transaction(function () {
                    try {
                        $this->add('victim');
                    } catch (\Throwable $e) {
                        $this->db->rollBack(0);
                        throw $e;
                    }
                }, 3));
                $this->add('เงินเข้า');
            });
            $this->fail('ต้องล้มทั้งก้อน');
        } catch (\PDOException $e) {
            $this->assertTrue(TransactionGuard::isConcurrencyError($e));
        }

        $this->assertSame([], $this->rows());
        $this->assertSame(0, $this->db->transactionLevel());
    }

    public function test_a_later_business_error_does_not_hide_the_deadlock(): void
    {
        $this->guarded();
        $rounds = 0;

        $this->db->transaction(function () use (&$rounds) {
            $rounds++;
            $this->add('เงินออก');
            $this->swallow(fn () => $this->db->transaction(fn () => $this->add('victim')));
            if ($rounds === 1) {
                throw new \DomainException('ไม่พบออเดอร์'); // อ่านไม่เจอเพราะงานถูกย้อนไปแล้ว ไม่ใช่เพราะไม่มีจริง
            }
        }, 2);

        $this->assertSame(['เงินออก', 'victim'], $this->rows());
    }

    public function test_manual_begin_and_commit_is_refused_too(): void
    {
        $this->guarded();
        $this->db->beginTransaction();
        $this->add('เงินออก');
        $this->swallow(fn () => $this->add('victim'));

        try {
            $this->db->commit();
            $this->fail('ห้าม commit งานที่หายไปแล้ว');
        } catch (\PDOException) {
            $this->db->rollBack();
        }

        $this->assertSame([], $this->rows());
        $this->assertSame(0, $this->db->transactionLevel());
    }

    public function test_rolling_back_a_vanished_savepoint_keeps_the_counter_right(): void
    {
        $this->guarded();

        try {
            $this->db->transaction(function () {
                $this->db->beginTransaction();
                $this->db->unprepared('ROLLBACK'); // ฐานข้อมูลปิด transaction ไปโดยที่ Laravel ไม่รู้
                $this->db->rollBack();
                $this->assertSame(1, $this->db->transactionLevel());
                $this->add('เขียนหลัง transaction หาย');
            });
            $this->fail('ต้องล้มทั้งก้อน');
        } catch (\PDOException) {
            // ถูกต้อง
        }

        $this->assertSame([], $this->rows());
        $this->assertSame(0, $this->db->transactionLevel());
    }

    /** การเชื่อมต่อถูกตัดกลางทาง (kill / รีสตาร์ต) = งานก่อนหน้าหายหมด → ห้ามต่อใหม่แล้วเขียนส่วนที่เหลือ */
    public function test_a_connection_dropped_inside_leaves_nothing_behind(): void
    {
        $this->guarded(0);
        $this->db->statement('create table if not exists guard_drop_rows (name varchar(50)) engine=InnoDB');
        $this->db->table('guard_drop_rows')->delete();
        $add = fn (string $name) => $this->db->table('guard_drop_rows')->insert(['name' => $name]);
        $drop = function () {
            DB::connection()->statement('KILL '.$this->db->selectOne('select connection_id() as id')->id);
            usleep(200_000);
        };

        try {
            foreach ([true, false] as $queryFailsFirst) {
                $error = null;
                try {
                    $this->db->transaction(function () use ($add, $drop, $queryFailsFirst) {
                        $add('เงินออก');
                        $this->swallow(fn () => $this->db->transaction(function () use ($add, $drop, $queryFailsFirst) {
                            $drop();
                            $queryFailsFirst ? $add('งานรอง') : throw new \RuntimeException('งานรองล้มเอง');
                        }));
                        $this->swallow(fn () => $add('เขียนหลังหลุด'));

                        return 'สำเร็จ';
                    }, TransactionGuard::ATTEMPTS);
                } catch (\Throwable $e) {
                    $error = $e;
                }

                $this->assertNotNull($error, 'ห้ามตอบว่าสำเร็จทั้งที่งานหายไปแล้ว');
                $this->assertSame([], $this->db->table('guard_drop_rows')->pluck('name')->all());
                $this->assertSame(0, $this->db->transactionLevel());

                // จบก้อนแล้วต่อใหม่และใช้งานได้ตามปกติ
                $this->db->transaction(fn () => $add('งานถัดไป'));
                $this->assertSame(['งานถัดไป'], $this->db->table('guard_drop_rows')->pluck('name')->all());
                $this->db->table('guard_drop_rows')->delete();
            }
        } finally {
            $this->db->statement('drop table if exists guard_drop_rows');
        }
    }

    public function test_ordinary_errors_may_still_be_swallowed(): void
    {
        $this->guarded(0);

        $this->db->transaction(function () {
            $this->add('เงินออก');
            $this->swallow(fn () => $this->db->transaction(function () {
                $this->add('งานรอง');
                $this->db->table('guard_rows')->insert(['no_such_column' => 1]);
            }));
            $this->add('เงินเข้า');
        });

        $this->assertSame(['เงินออก', 'เงินเข้า'], $this->rows(), 'พฤติกรรมเดิม: งานรองล้ม งานหลักไปต่อ');
    }

    public function test_a_queue_worker_drops_a_transaction_left_open_by_the_previous_job(): void
    {
        DB::beginTransaction();
        $this->assertGreaterThan(0, DB::transactionLevel());

        event(new \Illuminate\Queue\Events\Looping('database', 'default'));

        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('select 1 as ok')->ok);
    }

    public function test_the_refusal_message_does_not_carry_sql_or_values(): void
    {
        $this->guarded();

        try {
            $this->db->transaction(function () {
                $this->swallow(fn () => $this->db->table('guard_rows')->where('name', 'victim')->update(['name' => 'เลขบัญชี 123-4-56789']));
                $this->add('ต่อ');
            });
            $this->fail('ต้องล้มทั้งก้อน');
        } catch (\PDOException $e) {
            $this->assertStringNotContainsString('guard_rows', $e->getMessage());
            $this->assertStringNotContainsString('56789', $e->getMessage());
        }
    }

    // =====================================================
    // แจ้งเตือนต้องส่งหลัง commit
    // =====================================================

    /** ระดับ transaction ตอนเขียนแจ้งเตือนแต่ละใบ (เทียบกับก่อนเริ่มงาน: 0 = หลัง commit แล้ว) */
    private function notificationDepths(callable $work): array
    {
        $base = DB::transactionLevel();
        $depths = [];
        DB::beforeExecuting(function (string $query) use (&$depths, $base) {
            if (str_starts_with(strtolower($query), 'insert into `notifications`')) {
                $depths[] = DB::transactionLevel() - $base;
            }
        });
        $work();

        return $depths;
    }

    /** @return array{0: Order, 1: \App\Models\User, 2: \App\Models\User} */
    private function unpaid(string $method): array
    {
        $seller = $this->makeSeller(10.0);
        $buyer = $this->makeUser('ผู้ซื้อ', 1000);
        $order = $this->makePaidOrder($buyer, [[$this->makeProduct($seller, 100), 1]], 0, [
            'status' => 'pending', 'payment_status' => 'pending', 'paid_at' => null, 'payment_method' => $method,
        ]);

        return [$order, $buyer, $seller];
    }

    public function test_paying_and_refunding_write_notifications_only_after_commit(): void
    {
        [$order, $buyer] = $this->unpaid('wallet');
        $bill = app(PaymentService::class)->createOrderPayment($order, 'wallet');

        $paying = $this->notificationDepths(fn () => app(PaymentService::class)->processPayment($bill->fresh(), []));
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertGreaterThanOrEqual(2, count($paying), 'แจ้งทั้งร้านและลูกค้า');
        $this->assertSame([0], array_values(array_unique($paying)));

        $refunding = $this->notificationDepths(fn () => $order->fresh()->cancel('เปลี่ยนใจ', null, 'buyer'));
        $this->assertSame(1000.0, $this->walletBalance($buyer));
        $this->assertNotEmpty($refunding);
        $this->assertSame([0], array_values(array_unique($refunding)));
    }

    public function test_paying_a_seller_who_has_debt_writes_notifications_only_after_commit(): void
    {
        $seller = $this->makeSeller(10.0);
        $order = $this->makePaidOrder($this->makeUser('ผู้ซื้อ', 0), [[$this->makeProduct($seller, 100), 1]], 0, [
            'status' => 'delivered', 'delivered_at' => now()->subDays(30),
        ]);
        PlatformWallet::getFeeWallet()->addFunds(100, 'test_seed');
        $debt = WalletDebt::createDebt((int) $seller->id, 5, 'Test', 1, 'หนี้ทดสอบ', null, 1, []);

        $depths = $this->notificationDepths(fn () => app(\App\Services\DebtCollectionService::class)->collectDebtFromEarning((int) $seller->id, 50.0, 1));
        $this->assertSame('paid', $debt->fresh()->status);
        $this->assertNotEmpty($depths);
        $this->assertSame([0], array_values(array_unique($depths)));

        $wrapped = $this->notificationDepths(fn () => DB::transaction(function () use ($seller) {
            WalletDebt::createDebt((int) $seller->id, 5, 'Test', 2, 'หนี้ทดสอบ 2', null, 1, []);
            app(\App\Services\DebtCollectionService::class)->collectDebtFromEarning((int) $seller->id, 50.0, 2);
        }));
        $this->assertSame([0], array_values(array_unique($wrapped)), 'ผู้เรียกครอบ transaction ไว้ก็ต้องรอ');
        $this->assertNotNull($order);
    }

    public function test_a_muted_user_stays_muted_until_the_deferred_notice_is_sent(): void
    {
        [$order, $buyer] = $this->unpaid('promptpay');

        DB::transaction(function () use ($order, $buyer) {
            \App\Services\NotificationService::muteUsersDuring([$buyer->id], fn () => $order->cancel('หมดเวลาชำระเงิน', null, 'system'));
        });

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, InboxNotification::where('user_id', $buyer->id)->count(), 'ยกเลิกแบบเงียบ แจ้งเตือนที่ส่งหลัง commit ก็ต้องเงียบ');
        $this->assertFalse(\App\Services\NotificationService::isMuted((int) $buyer->id));
    }

    public function test_seller_is_still_told_when_the_payment_only_succeeds_on_the_second_try(): void
    {
        [$order, , $seller] = $this->unpaid('promptpay');
        $bill = app(PaymentService::class)->createOrderPayment($order, 'promptpay');

        // รอบแรกถูกย้อนทั้งก้อนหลังออเดอร์กลายเป็นจ่ายแล้ว
        try {
            DB::transaction(function () use ($bill) {
                app(PaymentService::class)->completePayment($bill->fresh());

                throw new \RuntimeException('ชนล็อกท้ายก้อน');
            });
        } catch (\RuntimeException) {
            // ตั้งใจให้ย้อน
        }
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame(0, InboxNotification::where('user_id', $seller->id)->count());

        app(PaymentService::class)->completePayment($bill->fresh());

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, InboxNotification::where('user_id', $seller->id)->where('title', 'มีคำสั่งซื้อใหม่')->count());
    }
}
