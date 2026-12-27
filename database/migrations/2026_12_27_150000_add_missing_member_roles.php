<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * บทบาทสมาชิกที่โค้ดรู้จัก (CheckRole::MEMBER_ROLES) แต่ไม่เคยมีแถวในตาราง roles
     * หลังบ้านจึงกรองหรือนับบัญชีกลุ่มนี้ไม่ได้ (affiliate / provider / manager มีบัญชีจริงอยู่)
     */
    private const ROLES = [
        'affiliate' => ['นักขาย (บทบาทเดิม)', 'บทบาทรุ่นเก่า ปัจจุบันดูระดับผู้บริโภคหรือนักธุรกิจจากสายงานแทน'],
        'provider' => ['ผู้ให้บริการ (บทบาทเดิม)', 'บทบาทรุ่นเก่า ปัจจุบันดูจากทะเบียนผู้ให้บริการแทน'],
        'manager' => ['ผู้จัดการ (บทบาทเดิม)', 'บทบาทรุ่นเก่า ไม่มีสิทธิ์หลังบ้าน'],
        'instructor' => ['ผู้สอน (บทบาทเดิม)', 'บทบาทรุ่นเก่าของระบบคอร์สเดิม'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        foreach (self::ROLES as $name => [$displayName, $description]) {
            // แอดมินอาจสร้างชื่อนี้ไว้เองแล้ว → ไม่เขียนทับ
            DB::table('roles')->insertOrIgnore([
                'name' => $name,
                'display_name' => $displayName,
                'description' => $description,
                'is_system_role' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // ไม่ลบ: อาจมีบัญชีผูก role_id กับแถวเหล่านี้แล้ว
    }
};
