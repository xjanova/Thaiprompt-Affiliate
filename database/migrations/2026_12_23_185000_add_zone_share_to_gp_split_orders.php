<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * จำก้อนคีย์แมนของแต่ละออเดอร์ไว้กับอำเภอ (เจ้าของสั่ง 2026-12-23: ออเดอร์ในเขตมาก = ได้มาก ไม่หารจำนวนคน และต้องลงตัว)
 *
 * แถวกระเป๋ากลางใน gp_split_payouts รวมหลายก้อนไว้ด้วยกัน (CEO / คีย์แมน / ชั้นที่ว่าง) จึงบอกไม่ได้ว่า
 * กองคีย์แมนของอำเภอที่ไม่มีผู้ดูแลเป็นเงินเท่าไร → เก็บไว้ที่แถวหัวของออเดอร์ (1 ออเดอร์ = 1 แถว)
 *
 *  - zone_amp_code    อำเภอของร้าน (null = ไม่รู้เขต)
 *  - zone_user_id     ผู้ดูแลเขตที่ได้เงิน (null = เข้ากระเป๋ากลาง)
 *  - zone_gp          GP ของออเดอร์
 *  - zone_amount      ก้อนคีย์แมนของออเดอร์ (null = แบ่งก่อนมีกติกานี้ ไม่นับในรายงาน)
 *  - zone_reversed_at ออเดอร์คืนเงินแล้ว (ตลาดสดที่ปิดแล้วคืนเงินไม่ได้ จึงว่างเสมอ)
 */
return new class extends Migration
{
    use SafeMigration;

    private const TABLES = [
        'gp_split_orders' => 'gp_split_orders',
        'fresh_market_gp_split_orders' => 'fm_gp_split_orders',
    ];

    private const COLUMNS = ['zone_amp_code', 'zone_user_id', 'zone_gp', 'zone_amount', 'zone_reversed_at'];

    public function up(): void
    {
        foreach (self::TABLES as $name => $short) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $this->safeAddColumn($table, $name, 'zone_amp_code', fn ($t) => $t->string('zone_amp_code', 4)->nullable());
                // ไม่ผูก FK: ลบสมาชิกแล้วยอดรวมของอำเภอต้องไม่หาย
                $this->safeAddColumn($table, $name, 'zone_user_id', fn ($t) => $t->unsignedBigInteger('zone_user_id')->nullable());
                $this->safeAddColumn($table, $name, 'zone_gp', fn ($t) => $t->decimal('zone_gp', 14, 2)->nullable());
                $this->safeAddColumn($table, $name, 'zone_amount', fn ($t) => $t->decimal('zone_amount', 14, 2)->nullable());
                $this->safeAddColumn($table, $name, 'zone_reversed_at', fn ($t) => $t->timestamp('zone_reversed_at')->nullable());
            });
            $this->safeAddIndex($name, ['created_at'], $short.'_created_idx');
            $this->safeAddIndex($name, ['zone_user_id', 'created_at'], $short.'_zone_user_idx');
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name => $short) {
            $this->safeDropIndex($name, $short.'_zone_user_idx');
            $this->safeDropIndex($name, $short.'_created_idx');
            $this->safeDropColumn($name, self::COLUMNS);
        }
    }
};
