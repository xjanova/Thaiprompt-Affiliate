<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ประวัติว่าใครดูแลอำเภอไหนช่วงไหน (เจ้าของสั่ง 2026-12-23: ปันผลกองคีย์แมนต้องตรงกับเขตของตัวเอง)
 *
 * ตาราง zone_claims เก็บแค่ "ตอนนี้ใครจอง" และลบแถวเมื่อยกเลิก แต่ GP แบ่งหลังพ้นระยะคืนสินค้า (หลายวันหลังสั่งซื้อ)
 * → ต้องรู้ว่า ณ วันที่สั่งซื้อใครดูแลเขตนั้น ไม่งั้นคนที่มาจองทีหลังจะได้เงินของคนก่อนหน้า
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('zone_claim_periods')) {
            return;
        }

        Schema::create('zone_claim_periods', function (Blueprint $table) {
            $table->id();
            $table->string('amp_code', 6);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('started_at')->useCurrent();
            // null = ยังดูแลอยู่
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['amp_code', 'started_at'], 'zcp_amp_started_idx');
        });

        // การจองที่มีอยู่แล้ว → เริ่มนับจากวันที่จอง
        if (Schema::hasTable('zone_claims')) {
            DB::table('zone_claims')->orderBy('id')->chunkById(500, function ($rows) {
                DB::table('zone_claim_periods')->insert($rows->map(fn ($r) => [
                    'amp_code' => $r->amp_code,
                    'user_id' => $r->user_id,
                    'started_at' => $r->created_at ?? now(),
                    'ended_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all());
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('zone_claim_periods');
    }
};
