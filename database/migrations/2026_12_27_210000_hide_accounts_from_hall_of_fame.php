<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KEY = 'hall_of_fame.hidden_user_ids';

    /** ต้องตรงทั้งไอดีและรหัสสมาชิก (ไม่ใส่ชื่อ เพราะ repo เป็นสาธารณะ) */
    private const USER_ID = 1428;

    private const MEMBER_CODE = 'MLMFC6A180D';

    /**
     * 🏆 (เจ้าของสั่ง 2026-12-27) บัญชีที่ไม่ให้ขึ้นทำเนียบคนเก่งเป็นกรณีพิเศษ
     *
     * ฐานข้อมูลที่ไม่มีบัญชีนี้ (เครื่องทดสอบ ติดตั้งใหม่) ข้ามไป · มีค่าตั้งอยู่แล้วไม่ทับ
     */
    public function up(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasTable('mlm_members')) {
            return;
        }

        if (! DB::table('mlm_members')->where('user_id', self::USER_ID)->where('member_code', self::MEMBER_CODE)->exists()) {
            return;
        }

        DB::table('settings')->insertOrIgnore([
            'key' => self::KEY,
            'value' => json_encode([self::USER_ID]),
            'type' => 'json',
            'group' => 'hall_of_fame',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * ลบค่าตั้ง
     */
    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', self::KEY)->delete();
        }
    }
};
