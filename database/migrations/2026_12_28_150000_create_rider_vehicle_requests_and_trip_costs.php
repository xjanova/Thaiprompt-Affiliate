<?php

use App\Services\DeliveryFeeCalculator;
use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🛵 ข้อมูลเครื่องยนต์ของรถ + คำขอเปลี่ยนรถที่แอดมินอนุมัติ + ต้นทุนเที่ยววิ่งจาก GPS (2026-12-28)
 *
 * เจ้าของ:
 *   1. "ในการเปลี่ยนยานพาหนะ ต้องได้รับการอนุมัติจากแอดมิน"
 *   2. ค่าเที่ยวคิดจากระยะ GPS จริง ขนาด/ประเภทเครื่องยนต์ เชื้อเพลิง และเวลารถติด — "คำนวณและโชว์ให้เห็นก่อน ยังไม่จ่ายจริง"
 *   3. "ถ้าไรเดอร์วิ่งออกนอกเส้นทางที่คำนวณ ก็ไม่คิดเพิ่มอะไรอีกแล้ว"
 *
 * - riders.vehicle_engine_type / vehicle_engine_cc / vehicle_motor_kw / vehicle_fuel_type
 * - rider_vehicle_requests : คำขอเปลี่ยนรถ (ระหว่างรอ ไรเดอร์ใช้คันเดิมรับงานต่อได้)
 * - rider_trip_costs       : ผลคำนวณต่องาน 1 แถว — แสดงผลอย่างเดียว ไม่ผูกกับการจ่ายเงิน
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        if (Schema::hasTable('riders')) {
            Schema::table('riders', function (Blueprint $table) {
                $this->safeAddColumn($table, 'riders', 'vehicle_engine_type', fn ($t) => $t->string('vehicle_engine_type', 20)->nullable());
                $this->safeAddColumn($table, 'riders', 'vehicle_engine_cc', fn ($t) => $t->unsignedSmallInteger('vehicle_engine_cc')->nullable());
                $this->safeAddColumn($table, 'riders', 'vehicle_motor_kw', fn ($t) => $t->decimal('vehicle_motor_kw', 6, 2)->nullable());
                $this->safeAddColumn($table, 'riders', 'vehicle_fuel_type', fn ($t) => $t->string('vehicle_fuel_type', 20)->nullable());
            });
        }

        if (! Schema::hasTable('rider_vehicle_requests')) {
            Schema::create('rider_vehicle_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rider_id')->constrained('riders')->onDelete('cascade');
                $table->string('status', 20)->default('pending');
                $table->json('current');
                $table->json('requested');
                $table->string('vehicle_registration_image')->nullable();
                $table->string('driver_license_image')->nullable();
                $table->text('reject_reason')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();

                $table->index(['rider_id', 'status'], 'rvr_rider_status_idx');
                $table->index(['status', 'updated_at'], 'rvr_status_updated_idx');
            });
        }

        if (! Schema::hasTable('rider_trip_costs')) {
            Schema::create('rider_trip_costs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('job_id')->unique('rtc_job_unique')->constrained('rider_jobs')->onDelete('cascade');
                $table->foreignId('rider_id')->nullable()->constrained('riders')->nullOnDelete();
                $table->json('vehicle')->nullable();
                $table->string('quality', 20)->default('none');
                $table->boolean('on_route')->nullable();
                $table->unsignedInteger('points_count')->default(0);
                $table->decimal('approach_km', 8, 2)->default(0);
                $table->decimal('gps_km', 8, 2)->default(0);
                $table->decimal('planned_km', 8, 2)->default(0);
                $table->unsignedInteger('off_route_m')->default(0);
                $table->decimal('duration_minutes', 8, 1)->default(0);
                $table->decimal('traffic_minutes', 8, 1)->default(0);
                $table->decimal('fuel_cost', 10, 2)->default(0);
                $table->decimal('distance_extra', 10, 2)->default(0);
                $table->decimal('fuel_extra', 10, 2)->default(0);
                $table->decimal('traffic_extra', 10, 2)->default(0);
                $table->decimal('extra_total', 10, 2)->default(0);
                $table->decimal('quoted_earnings', 10, 2)->default(0);
                $table->decimal('suggested_earnings', 10, 2)->default(0);
                $table->json('rates')->nullable();
                $table->unsignedSmallInteger('version')->default(1);
                $table->timestamps();

                $table->index(['rider_id', 'created_at'], 'rtc_rider_created_idx');
            });
        }

        if (! Schema::hasTable('settings')) {
            return;
        }

        // ค่าตั้งใหม่ (insertOrIgnore — ไม่ทับค่าที่แอดมินแก้แล้ว)
        $now = now();
        $rows = [];
        foreach (DeliveryFeeCalculator::DEFAULTS as $key => $value) {
            if (! str_starts_with($key, 'rider.trip_') && ! str_starts_with($key, 'rider.fuel_price_')) {
                continue;
            }
            $rows[] = [
                'key' => $key,
                'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
                'type' => is_bool($value) ? 'boolean' : (is_int($value) ? 'integer' : 'float'),
                'group' => 'rider',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('settings')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_trip_costs');
        Schema::dropIfExists('rider_vehicle_requests');
        $this->safeDropColumn('riders', ['vehicle_engine_type', 'vehicle_engine_cc', 'vehicle_motor_kw', 'vehicle_fuel_type']);
    }
};
