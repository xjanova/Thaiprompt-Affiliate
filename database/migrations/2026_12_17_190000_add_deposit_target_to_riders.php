<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🛡️ เงินประกันไรเดอร์แบบผ่อนหักจากค่าวิ่ง (2026-12-17)
 *
 * คอลัมน์ใหม่บน riders:
 * - deposit_target   : ยอดเงินประกันที่ไรเดอร์คนนี้ต้องสะสมให้ครบ
 *                      ล็อกค่าไว้ตอนหักงวดแรก (แอดมินเปลี่ยนยอดในตั้งค่าทีหลัง ไม่กระทบคนที่เริ่มผ่อนไปแล้ว)
 * - deposit_per_bill : ยอดที่ไรเดอร์เลือกเองให้หักต่อบิล (บาท) — null = ยังไม่เลือก
 *
 * ยอดที่เก็บได้แล้วใช้คอลัมน์เดิม deposit_amount
 *
 * ค่าตั้งเริ่มต้นตามที่เจ้าของกำหนด: เปิดผ่อน + ยอดรวม 500 บาท
 * + รับงานบิลรวมได้ไม่เกิน 2 เท่าของเงินประกันที่วางแล้ว (บิลต่ำกว่า 200 บาทรับได้ทุกคน)
 * ใส่เฉพาะ key ที่ยังไม่มี (insertOrIgnore) — แอดมินแก้/ปิดได้ที่ หลังบ้าน > ไรเดอร์ > ตั้งค่า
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
        'rider.deposit_installment_enabled' => ['1', 'boolean'],
        'rider.deposit_target_amount' => ['500', 'float'],
        'rider.deposit_min_per_bill' => ['0', 'float'],
        'rider.deposit_max_per_bill' => ['0', 'float'],
        'rider.deposit_order_multiplier' => ['2', 'float'],
        'rider.deposit_free_order_limit' => ['200', 'float'],
    ];

    public function up(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $this->safeAddColumn($table, 'riders', 'deposit_target', fn ($t) => $t->decimal('deposit_target', 10, 2)->nullable());
            $this->safeAddColumn($table, 'riders', 'deposit_per_bill', fn ($t) => $t->decimal('deposit_per_bill', 10, 2)->nullable());
        });

        if (! Schema::hasTable('settings')) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($this->settings as $key => [$value, $type]) {
            $rows[] = [
                'key' => $key,
                'value' => $value,
                'type' => $type,
                'group' => 'rider',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // key มี unique index → แถวที่มีอยู่แล้วจะถูกข้าม ไม่ทับค่าที่แอดมินตั้ง
        DB::table('settings')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        $this->safeDropColumn('riders', ['deposit_target', 'deposit_per_bill']);
    }
};
