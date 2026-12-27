<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KEY = 'hall_of_fame.hidden_user_ids';

    /** สองบัญชีของสมาชิกคนเดียวกัน (ไม่ใส่ชื่อ เพราะ repo เป็นสาธารณะ) */
    private const USER_IDS = [1428, 1478];

    /**
     * 🏆 (เจ้าของสั่ง 2026-12-27) บัญชีที่ไม่ให้ขึ้นทำเนียบคนเก่งเป็นกรณีพิเศษ
     *
     * ฐานข้อมูลที่ไม่มีครบทั้งสองบัญชี (เครื่องทดสอบ ติดตั้งใหม่) ข้ามไป · มีค่าตั้งอยู่แล้วไม่ทับ
     */
    public function up(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasTable('users')) {
            return;
        }

        if (DB::table('users')->whereIn('id', self::USER_IDS)->count() !== count(self::USER_IDS)) {
            return;
        }

        DB::table('settings')->insertOrIgnore([
            'key' => self::KEY,
            'value' => json_encode(self::USER_IDS),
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
