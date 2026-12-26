<?php

namespace Tests\Feature\Seller;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ตาราง Official Shop หายบน prod (2026-12-18) → หน้า seller/marketing 500
 *
 * MySQL บน prod ปิด explicit_defaults_for_timestamp + strict mode → timestamp NOT NULL ตัวที่สองที่ไม่มีค่าเริ่มต้น
 * (official_shop_warnings.deadline_at) ล้มด้วย 1067 · ตารางนั้นและ 3 ตารางถัดไปจึงไม่ถูกสร้าง
 * เทสต์นี้ตั้ง session ให้เหมือน prod แล้วรัน migration ซ่อม
 */
class OfficialShopTablesRepairTest extends TestCase
{
    private const MISSING = ['official_shop_warnings', 'new_product_promotions', 'best_seller_monthly', 'store_promotion_cooldowns'];

    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('ต้องใช้ MySQL (พฤติกรรม timestamp เฉพาะ MySQL)');
        }

        // ไม่ใช้ RefreshDatabase: explicit_defaults_for_timestamp ตั้งระหว่าง transaction ไม่ได้ (1766)
        // migrate ไม่ทำอะไรถ้าฐานมีครบแล้ว · จบเทสต์ตารางถูกสร้างคืนครบ ฐานจึงอยู่ในสภาพเดิมสำหรับเทสต์อื่น
        $this->artisan('migrate', ['--force' => true]);

        $row = DB::selectOne('SELECT @@SESSION.sql_mode AS m, @@SESSION.explicit_defaults_for_timestamp AS e');
        $this->savedSession = ['sql_mode' => $row->m, 'explicit' => (int) $row->e];

        // เหมือน prod: timestamp แบบเก่า + strict (ไม่ยอมค่า 0000-00-00)
        DB::statement('SET SESSION explicit_defaults_for_timestamp = 0');
        DB::statement("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

        // สภาพเดียวกับ prod: 4 ตารางนี้ไม่มี
        Schema::disableForeignKeyConstraints();
        foreach (self::MISSING as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();
    }

    protected function tearDown(): void
    {
        if ($this->savedSession !== []) {
            DB::statement('SET SESSION explicit_defaults_for_timestamp = '.$this->savedSession['explicit']);
            DB::statement('SET SESSION sql_mode = ?', [$this->savedSession['sql_mode']]);
        }

        parent::tearDown();
    }

    public function test_the_old_timestamp_column_fails_on_a_server_like_prod(): void
    {
        // ยืนยันว่าจำลองได้จริง: นิยามเดิม (timestamp NOT NULL ตัวที่สอง ไม่มีค่าเริ่มต้น) ล้มด้วย 1067
        try {
            Schema::create('tmp_osw_old_def', function (Blueprint $table) {
                $table->id();
                $table->timestamp('warned_at')->useCurrent();
                $table->timestamp('deadline_at');
            });
            Schema::dropIfExists('tmp_osw_old_def');
            $this->fail('นิยามเดิมควรล้มบนเซิร์ฟเวอร์แบบ prod');
        } catch (QueryException $e) {
            $this->assertStringContainsString('1067', $e->getMessage());
        }
    }

    public function test_repair_migration_creates_the_missing_tables_and_can_run_twice(): void
    {
        $repair = require database_path('migrations/2026_12_18_210000_repair_official_shop_selection_tables.php');

        $repair->up();
        foreach (self::MISSING as $table) {
            $this->assertTrue(Schema::hasTable($table), $table.' ต้องถูกสร้าง');
        }
        $this->assertSame('datetime', Schema::getColumnType('official_shop_warnings', 'deadline_at'));

        // รันซ้ำ (deploy รอบหน้า / เซิร์ฟเวอร์ที่มีครบแล้ว) ต้องไม่ล้ม
        $repair->up();
        $this->assertTrue(Schema::hasTable('new_product_promotions'));
    }
}
