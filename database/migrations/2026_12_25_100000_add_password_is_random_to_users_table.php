<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🔑 บัญชีที่สมัครผ่าน LINE ระบบสุ่มรหัสผ่านให้ เจ้าของจึงไม่เคยรู้รหัสเดิม (2026-12-25)
 *
 * true = ยังเป็นรหัสที่ระบบสุ่มให้ ตั้งรหัสใหม่ได้โดยไม่ต้องกรอกรหัสเดิม
 * false (ค่าเริ่มต้น) = เจ้าของตั้งเอง ต้องกรอกรหัสเดิมเสมอ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        if (Schema::hasColumn('users', 'password_is_random')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $this->safeAddColumn($table, 'users', 'password_is_random', function (Blueprint $t) {
                $t->boolean('password_is_random')->default(false)->comment('รหัสผ่านเป็นค่าที่ระบบสุ่มให้ตอนสมัครผ่าน LINE');
            });
        });

        // บัญชี LINE เดิม: อีเมลที่ระบบตั้งให้รับลิงก์ลืมรหัสผ่านไม่ได้ เจ้าของจึงไม่มีทางเคยตั้งรหัสเอง
        DB::table('users')
            ->whereNotNull('line_user_id')
            ->where(fn ($q) => $q->where('email', 'like', '%.local')->orWhere('email', 'like', '%@line.user'))
            ->update(['password_is_random' => true]);

        // สมัครผ่าน LINE แล้วเพิ่มอีเมลจริงทีหลัง (บางคนอาจเคยตั้งรหัสผ่านทางลืมรหัสผ่าน ซึ่งไม่มีบันทึกไว้
        // ให้นับรวมได้ เพราะก่อนตั้งรหัสต้องยืนยันตัวเจ้าของด้วยวิธีอื่นอยู่แล้ว — AccountPassword)
        if (Schema::hasTable('line_login_logs')) {
            DB::table('users')
                ->whereNotNull('line_user_id')
                ->whereIn('id', DB::table('line_login_logs')
                    ->select('user_id')
                    ->whereNotNull('user_id')
                    ->where(fn ($q) => $q->where('action', 'mobile_register')
                        ->orWhere(fn ($q) => $q->where('action', 'register')->where('metadata->one_tap', true))))
                ->update(['password_is_random' => true]);
        }
    }

    public function down(): void
    {
        $this->safeDropColumn('users', 'password_is_random');
    }
};
