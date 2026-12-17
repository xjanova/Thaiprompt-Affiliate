<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🧭 แยกผังผู้บริโภค / ผังผู้บริหาร (เจ้าของสั่ง 2026-12-17)
 *
 * mlm_members.member_type           : consumer (ผู้บริโภค ค่าเริ่มต้น) | business (นักธุรกิจ — อยู่ในผังผู้บริหาร)
 * mlm_members.management_sponsor_id : แม่ในผังผู้บริหาร (ชี้ไปสมาชิกนักธุรกิจ) · null = บนสุดของผัง / ไม่ได้อยู่ในผัง
 * mlm_members.business_since        : เวลาที่เป็นนักธุรกิจ
 *
 * สมาชิกเดิมทั้งหมดเป็น consumer (ค่าเริ่มต้นของคอลัมน์) — แอดมินเปลี่ยนเป็นรายคน
 * ผังผู้บริโภค (PV) ไม่เปลี่ยนอะไรเลย
 *
 * ⚠️ business_since ใช้ dateTime ไม่ใช้ timestamp — MariaDB บน prod เติม ON UPDATE ให้ timestamp คอลัมน์แรกเอง
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('mlm_members', function (Blueprint $table) {
            $this->safeAddColumn($table, 'mlm_members', 'member_type', fn ($t) => $t->string('member_type', 20)->default('consumer'));
            $this->safeAddColumn($table, 'mlm_members', 'management_sponsor_id', fn ($t) => $t->unsignedBigInteger('management_sponsor_id')->nullable());
            $this->safeAddColumn($table, 'mlm_members', 'business_since', fn ($t) => $t->dateTime('business_since')->nullable());
        });

        $this->safeAddIndex('mlm_members', 'member_type', 'mlm_members_member_type_index');
        $this->safeAddIndex('mlm_members', 'management_sponsor_id', 'mlm_members_management_sponsor_id_index');

        // FK แบบเดียวกับ original_sponsor_id / unilevel_sponsor_id (ON DELETE SET NULL)
        // ไม่ใช้ safeAddForeign เพราะตัวนั้นตั้ง ON DELETE CASCADE (ลบแม่แล้วลูกหายทั้งสาย)
        if (! $this->foreignKeyExists('mlm_members', 'mlm_members_management_sponsor_id_foreign')) {
            Schema::table('mlm_members', function (Blueprint $table) {
                $table->foreign('management_sponsor_id', 'mlm_members_management_sponsor_id_foreign')
                    ->references('id')
                    ->on('mlm_members')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        $this->safeDropForeign('mlm_members', 'mlm_members_management_sponsor_id_foreign');
        $this->safeDropIndex('mlm_members', 'mlm_members_management_sponsor_id_index');
        $this->safeDropIndex('mlm_members', 'mlm_members_member_type_index');
        $this->safeDropColumn('mlm_members', ['member_type', 'management_sponsor_id', 'business_since']);
    }
};
