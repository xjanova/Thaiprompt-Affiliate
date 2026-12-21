<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⚖️ น้ำหนักของ + รายการของให้ไรเดอร์ + ค่าส่งขั้นต่ำ ฿10 (2026-12-20)
 *
 * เจ้าของ:
 *   1. "ค่าส่งไรเดอร์ขั้นต่ำของระบบต้องเป็น 10 บาท" (เดิม 30 บาท รวม 2 กม.แรก)
 *   2. "ของหนักร้านต้องเพิ่มค่าไรเดอร์ ระบบต้องเตือน" + "ไรเดอร์ต้องรู้ว่าส่งอะไร มีรูปด้วย"
 *
 * - orders.rider_package_weight_kg / fresh_market_orders.rider_package_weight_kg : น้ำหนักที่ร้านกรอก/ยืนยันตอนเรียกไรเดอร์
 * - rider_jobs.package_weight_kg : น้ำหนักรวมที่ใช้คิดค่าของหนัก (คัดลอกตอนสร้างงาน)
 * - rider_jobs.cargo (json)      : รายการของ (ชื่อ จำนวน รูป น้ำหนัก) + ป้ายของหนัก — ไรเดอร์เห็นก่อนกดรับ
 * - ค่าตั้ง rider.weight_* ใหม่ (insertOrIgnore — ไม่ทับค่าที่แอดมินแก้แล้ว)
 * - ค่าส่ง: rider.min_fee / rider.base_fee ที่สูงกว่า 10 → 10 · rider.free_km ที่ยังเป็นค่าเดิม 2 → 1
 *   (สูตรใหม่ 1 กม.แรก ฿10 แล้วกิโลละ rider.per_km_fee — ดู DeliveryFeeCalculator::DEFAULTS)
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
        'rider.weight_free_kg' => ['1', 'float'],
        'rider.weight_fee_per_kg' => ['5', 'float'],
        'rider.weight_max_kg' => ['20', 'float'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('rider_jobs')) {
            Schema::table('rider_jobs', function (Blueprint $table) {
                $this->safeAddColumn($table, 'rider_jobs', 'package_weight_kg', fn ($t) => $t->decimal('package_weight_kg', 8, 2)->nullable());
                $this->safeAddColumn($table, 'rider_jobs', 'cargo', fn ($t) => $t->json('cargo')->nullable());
            });
        }

        foreach (['orders', 'fresh_market_orders'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $this->safeAddColumn($table, $tableName, 'rider_package_weight_kg', fn ($t) => $t->decimal('rider_package_weight_kg', 8, 2)->nullable());
            });
        }

        if (! Schema::hasTable('settings')) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($this->settings as $key => [$value, $type]) {
            $rows[] = ['key' => $key, 'value' => $value, 'type' => $type, 'group' => 'rider', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('settings')->insertOrIgnore($rows);

        // ค่าส่งขั้นต่ำของระบบ ฿10 — ค่าเริ่มต้นกับขั้นต่ำต้องไม่เกิน 10 (ไม่งั้นระยะสั้นยังโดน 30 อยู่)
        foreach (['rider.min_fee', 'rider.base_fee'] as $key) {
            $value = DB::table('settings')->where('key', $key)->value('value');
            if (is_numeric($value) && (float) $value > 10) {
                DB::table('settings')->where('key', $key)->update(['value' => '10', 'updated_at' => $now]);
            }
        }

        // ระยะที่รวมในค่าเริ่มต้น: เปลี่ยนเฉพาะที่ยังเป็นค่าเดิมของระบบ (2 กม.) — ค่าที่แอดมินตั้งเองไม่แตะ
        $freeKm = DB::table('settings')->where('key', 'rider.free_km')->value('value');
        if (is_numeric($freeKm) && abs((float) $freeKm - 2.0) < 0.001) {
            DB::table('settings')->where('key', 'rider.free_km')->update(['value' => '1', 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        $this->safeDropColumn('rider_jobs', ['package_weight_kg', 'cargo']);
        $this->safeDropColumn('orders', ['rider_package_weight_kg']);
        $this->safeDropColumn('fresh_market_orders', ['rider_package_weight_kg']);
        // ไม่คืนค่าส่งเดิม/ไม่ลบค่าตั้ง — แอดมินอาจแก้ไว้แล้ว และโค้ดมีค่า default สำรอง
    }
};
