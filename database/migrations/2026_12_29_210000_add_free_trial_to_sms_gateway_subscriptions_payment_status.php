<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'sms_gateway_subscriptions';

    /**
     * เพิ่มค่า 'free_trial' ใน payment_status ของแพ็กเกจ SMS Gateway
     *
     * โค้ดเริ่มทดลองใช้ฟรีบันทึกค่านี้มาตั้งแต่แรก แต่ enum ไม่มี → MySQL strict mode ปฏิเสธ ทดลองใช้ไม่ได้เลย
     * และค่านี้ใช้แยก "ทดลองฟรี" ออกจาก "จ่ายเงินแล้ว" จึงไม่ใช้ค่า paid แทน
     *
     * idempotent: รันซ้ำได้ คงค่าเดิมทุกค่า
     */
    public function up(): void
    {
        $values = $this->currentValues();
        if ($values === [] || in_array('free_trial', $values, true)) {
            return;
        }

        $this->setValues([...$values, 'free_trial']);
    }

    /**
     * ย้อนกลับ: แถวทดลองใช้ → pending (ไม่ใช่ paid เพราะไม่เคยจ่ายเงิน) แล้วตัดค่าออกจาก enum
     */
    public function down(): void
    {
        $values = $this->currentValues();
        if (! in_array('free_trial', $values, true)) {
            return;
        }

        DB::table(self::TABLE)->where('payment_status', 'free_trial')->update(['payment_status' => 'pending']);
        $this->setValues(array_values(array_diff($values, ['free_trial'])));
    }

    /**
     * ค่าที่ enum มีอยู่จริงตอนนี้ (ว่าง = ไม่มีตาราง หรือคอลัมน์ไม่ใช่ enum)
     *
     * @return array<int, string>
     */
    private function currentValues(): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return [];
        }

        $column = DB::selectOne('SHOW COLUMNS FROM `'.self::TABLE."` WHERE Field = 'payment_status'");
        $type = (string) ($column->Type ?? '');
        if (! str_starts_with($type, 'enum(')) {
            return [];
        }

        preg_match_all("/'((?:[^']|'')*)'/", $type, $matches);

        return $matches[1];
    }

    /**
     * @param  array<int, string>  $values
     */
    private function setValues(array $values): void
    {
        $list = implode(',', array_map(fn (string $value) => "'{$value}'", $values));

        DB::statement('ALTER TABLE `'.self::TABLE."` MODIFY COLUMN `payment_status` ENUM({$list}) NOT NULL DEFAULT 'pending'");
    }
};
