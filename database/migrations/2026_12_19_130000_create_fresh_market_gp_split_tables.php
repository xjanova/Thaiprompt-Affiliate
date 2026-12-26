<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * แบ่ง GP ตลาดสด (เจ้าของตัดสิน 2026-12-19 ข้อ 3: แบ่งจาก GP ที่เหลือหลังจ่ายแคชแบ็คและค่าแนะนำเพื่อน)
 *
 * แยกตารางจาก gp_split_payouts (order_id ผูก FK กับ orders ของร้านค้า) — โครงเดียวกัน แต่ผูกกับ fresh_market_orders
 *  - fresh_market_gp_split_payouts: ส่วนแบ่งแต่ละก้อน (แพลตฟอร์ม/CEO/คีย์แมน/ค่าบริหารสายงาน/กระเป๋ากลาง)
 *  - fresh_market_gp_split_orders: แถวหัว 1 แถวต่อออเดอร์ (unique) กันแบ่งซ้ำระดับฐานข้อมูล
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fresh_market_gp_split_payouts')) {
            Schema::create('fresh_market_gp_split_payouts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('fresh_market_order_id')->constrained('fresh_market_orders')->cascadeOnDelete();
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

                $table->index(['fresh_market_order_id', 'role'], 'fm_gp_split_order_role_idx');
                $table->index(['user_id', 'created_at'], 'fm_gp_split_user_idx');
            });
        }

        // เริ่มแบ่งเฉพาะออเดอร์ที่ปิดหลังจากนี้ (ไม่ย้อนจ่ายออเดอร์เก่า) — ตั้งครั้งเดียว ไม่ทับค่าที่มีอยู่
        if (Schema::hasTable('settings')) {
            DB::table('settings')->insertOrIgnore([
                'key' => 'gp_split.fresh_market_since',
                'value' => now()->toDateTimeString(),
                'type' => 'string',
                'group' => 'gp_split',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('fresh_market_gp_split_orders')) {
            Schema::create('fresh_market_gp_split_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('fresh_market_order_id')->unique('fm_gp_split_orders_unique');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fresh_market_gp_split_orders');
        Schema::dropIfExists('fresh_market_gp_split_payouts');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'gp_split.fresh_market_since')->delete();
        }
    }
};
