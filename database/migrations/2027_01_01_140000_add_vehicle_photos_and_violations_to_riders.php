<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PHOTOS = ['vehicle_front_image', 'vehicle_rear_image'];

    /**
     * 📸 (เจ้าของสั่ง 2027-01-01) รูปรถด้านหน้า/ด้านหลังของไรเดอร์ + บันทึกการใช้รถไม่ตรงกับที่ลงทะเบียน
     *
     * ไรเดอร์เดิมที่ใช้มอเตอร์ไซค์/รถยนต์ส่งรูปรถได้ถึงวันเดียวกับ พ.ร.บ. (8 มกราคม 2570) และรับงานได้ระหว่างนั้น
     */
    public function up(): void
    {
        foreach (['riders', 'rider_vehicle_requests'] as $name) {
            foreach (self::PHOTOS as $column) {
                if (! Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->string($column)->nullable());
                }
            }
        }

        if (! Schema::hasColumn('riders', 'work_blocked_until')) {
            Schema::table('riders', fn (Blueprint $table) => $table->dateTime('work_blocked_until')->nullable());

            // คนที่อนุมัติหลัง migration ผ่อนผัน พ.ร.บ. แต่ก่อนมีกติการูปรถ ต้องได้เวลาส่งรูปเท่ากัน
            DB::table('riders')
                ->whereIn('status', ['approved', 'suspended'])
                ->whereIn('vehicle_type', ['motorcycle', 'car'])
                ->whereNull('documents_changed_at')
                ->whereNull('documents_grace_until')
                ->update(['documents_grace_until' => '2027-01-08 23:59:59']);
        }

        if (! Schema::hasTable('rider_vehicle_violations')) {
            Schema::create('rider_vehicle_violations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rider_id')->constrained('riders')->onDelete('cascade');
                $table->string('penalty', 20); // block = ปิดรับงาน 3 วัน · ban = แบนบัญชีไรเดอร์
                $table->string('registered_vehicle')->nullable();
                $table->text('note')->nullable();
                $table->dateTime('blocked_until')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['rider_id', 'cancelled_at'], 'rvv_rider_cancelled_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_vehicle_violations');

        foreach (['riders', 'rider_vehicle_requests'] as $name) {
            foreach ([...self::PHOTOS, 'work_blocked_until'] as $column) {
                if (Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
    }
};
