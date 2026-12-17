<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 📦 ขนาดของ + โบนัสรายออเดอร์ที่ผู้ส่ง (ร้าน) เติมเอง (2026-12-16)
 *
 * เจ้าของ: "ถ้าเป็นของชิ้นใหญ่ ผู้ให้ส่งต้องกดเพิ่มโบนัสให้เอง ไม่งั้นอาจไม่มีไรเดอร์รับงาน"
 *
 * - orders.rider_package_size / fresh_market_orders.rider_package_size : ขนาดที่ร้านเลือกตอนเรียกไรเดอร์ (small|medium|large)
 * - rider_jobs.package_size      : ขนาดที่คัดลอกมาตอนสร้างงาน ไรเดอร์เห็นก่อนกดรับ
 * - rider_jobs.bonus_raised_at   : ร้านเพิ่มโบนัสครั้งล่าสุดเมื่อไร (แสดงในแอป/ตรวจย้อนหลัง)
 * - rider_jobs.bonus_raise_count : จำนวนครั้งที่ร้านเพิ่มโบนัสระหว่างรอไรเดอร์
 * - rider_jobs.boost_nudged_at   : ตรวจ/แจ้งร้านให้เพิ่มโบนัสแล้ว (ครั้งเดียวต่องาน)
 * - ค่าตั้ง rider.* ใหม่ (insertOrIgnore — ไม่ทับค่าที่แอดมินแก้แล้ว)
 *
 * โบนัสที่ร้านเพิ่มเขียนลง rider_jobs.shop_bonus + ออเดอร์ rider_bonus_amount (ช่องเดิม)
 * → การจ่ายไรเดอร์และหักรายได้ร้านใช้เส้นทางเดิมทั้งหมด (RiderEarningService / OrderDistributionService / FreshMarketService)
 *
 * ⚠️ ใช้ dateTime ไม่ใช้ timestamp — MariaDB บน prod เติม ON UPDATE ให้ timestamp คอลัมน์แรกเอง
 */
return new class extends Migration
{
    use SafeMigration;

    /**
     * key => [value, type]
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private array $settings = [
        'rider.max_order_bonus' => ['200', 'float'],
        'rider.size_bonus_hint_medium' => ['20', 'float'],
        'rider.size_bonus_hint_large' => ['50', 'float'],
        'rider.boost_nudge_minutes' => ['5', 'integer'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('rider_jobs')) {
            Schema::table('rider_jobs', function (Blueprint $table) {
                $this->safeAddColumn($table, 'rider_jobs', 'package_size', fn ($t) => $t->string('package_size', 10)->default('small'));
                $this->safeAddColumn($table, 'rider_jobs', 'bonus_raised_at', fn ($t) => $t->dateTime('bonus_raised_at')->nullable());
                $this->safeAddColumn($table, 'rider_jobs', 'bonus_raise_count', fn ($t) => $t->unsignedSmallInteger('bonus_raise_count')->default(0));
                $this->safeAddColumn($table, 'rider_jobs', 'boost_nudged_at', fn ($t) => $t->dateTime('boost_nudged_at')->nullable());
            });
        }

        foreach (['orders', 'fresh_market_orders'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $this->safeAddColumn($table, $tableName, 'rider_package_size', fn ($t) => $t->string('rider_package_size', 10)->nullable());
            });
        }

        if (Schema::hasTable('settings')) {
            $now = now();
            $rows = [];
            foreach ($this->settings as $key => [$value, $type]) {
                $rows[] = ['key' => $key, 'value' => $value, 'type' => $type, 'group' => 'rider', 'created_at' => $now, 'updated_at' => $now];
            }

            DB::table('settings')->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        $this->safeDropColumn('rider_jobs', ['package_size', 'bonus_raised_at', 'bonus_raise_count', 'boost_nudged_at']);
        $this->safeDropColumn('orders', ['rider_package_size']);
        $this->safeDropColumn('fresh_market_orders', ['rider_package_size']);
        // ไม่ลบค่าตั้ง — แอดมินอาจแก้ไว้แล้ว และโค้ดมีค่า default สำรอง
    }
};
