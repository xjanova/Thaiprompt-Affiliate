<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * แบ่งส่วนที่ระบบหักจากค่าเที่ยวไรเดอร์และค่าหิ้ว (เจ้าของสั่ง 2026-12-25)
 *
 * ระบบหัก 20% ของค่าเที่ยว/ค่าหิ้ว → ครึ่งหนึ่งเป็นของแพลตฟอร์ม อีกครึ่งนำมาแบ่งแบบเดียวกับ GP
 * (แพลตฟอร์ม 20 / CEO 10 / คีย์แมน 20 / ผัง 20 ชั้น 50)
 *  - rider_fee_splits: แถวหัว 1 แถวต่อ 1 งาน (source_type + source_id unique) กันแบ่งซ้ำ + ก้อนคีย์แมนรายอำเภอ
 *  - rider_fee_split_payouts: ส่วนแบ่งแต่ละก้อน (โครงเดียวกับ gp_split_payouts)
 *
 * source_type: trip = ค่าเที่ยว (rider_jobs.id) · errand = ค่าหิ้ว (brand_errands.id)
 * ไม่ผูก FK กับงาน: งาน/ใบฝากซื้อถูกลบแล้วยอดเงินที่จ่ายไปต้องยังอยู่ในรายงาน
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rider_fee_splits')) {
            Schema::create('rider_fee_splits', function (Blueprint $table) {
                $table->id();
                $table->string('source_type', 10);
                $table->unsignedBigInteger('source_id');
                // ส่วนที่ระบบหักจากค่าเที่ยว/ค่าหิ้วทั้งก้อน (zone_gp = ครึ่งที่นำมาแบ่ง)
                $table->decimal('platform_fee', 14, 2);
                $table->string('zone_amp_code', 4)->nullable();
                $table->unsignedBigInteger('zone_user_id')->nullable();
                $table->decimal('zone_gp', 14, 2)->nullable();
                $table->decimal('zone_amount', 14, 2)->nullable();
                $table->timestamp('zone_reversed_at')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->unique(['source_type', 'source_id'], 'rider_fee_splits_source_unique');
                $table->index('created_at', 'rider_fee_splits_created_idx');
                $table->index(['zone_user_id', 'created_at'], 'rider_fee_splits_zone_user_idx');
            });
        }

        if (! Schema::hasTable('rider_fee_split_payouts')) {
            Schema::create('rider_fee_split_payouts', function (Blueprint $table) {
                $table->id();
                $table->string('source_type', 10);
                $table->unsignedBigInteger('source_id');
                // เลขออเดอร์ร้าน/ใบฝากซื้อ/งานไรเดอร์ ณ ตอนแบ่ง
                $table->string('order_number', 64)->nullable();
                $table->string('role', 20);
                $table->unsignedTinyInteger('level')->default(0);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('mlm_member_id')->nullable();
                $table->decimal('percentage', 8, 4)->default(0);
                $table->decimal('gp_amount', 14, 2)->default(0);
                $table->decimal('amount', 14, 2)->default(0);
                $table->string('status', 20)->default('paid');
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('wallet_transaction_id')->nullable();
                $table->timestamps();

                $table->index(['source_type', 'source_id', 'role'], 'rider_fee_payouts_source_idx');
                $table->index(['user_id', 'created_at'], 'rider_fee_payouts_user_idx');
                $table->index('order_number', 'rider_fee_payouts_order_idx');
            });
        }

        // แบ่งเฉพาะค่าเที่ยว/ค่าหิ้วที่เข้าระบบหลังจากนี้ (ไม่ย้อนหลัง) — ตั้งครั้งเดียว ไม่ทับค่าที่มีอยู่
        if (Schema::hasTable('settings')) {
            DB::table('settings')->insertOrIgnore([
                'key' => 'gp_split.rider_fee_since',
                'value' => now()->toDateTimeString(),
                'type' => 'string',
                'group' => 'gp_split',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_fee_split_payouts');
        Schema::dropIfExists('rider_fee_splits');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'gp_split.rider_fee_since')->delete();
        }
    }
};
