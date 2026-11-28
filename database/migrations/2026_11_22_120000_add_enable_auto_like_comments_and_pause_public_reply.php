<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 🔕 (2026-11-22) ปิดการกดไลค์ + ตอบคอมเมนต์อัตโนมัติไว้ก่อน เหลือแค่ DM จากคอมเมนต์
 *
 * เจ้าของสั่ง: "บอท แม่หมอจันทราพยากรณ์ ให้ปิด การกดไลค์ และคอมเม้นต์ อัตโนมัติไว้ก่อน
 *              เหลือเพียงการ dm อัตโนมัติ เมื่อมีคนคอมเม้นต์ อย่างเดียว"
 *
 * 1. เพิ่มสวิตช์ enable_auto_like_comments (default false) — เดิมกดไลค์ทุกคอมเมนต์โดยไม่มีสวิตช์เลย
 * 2. ปิด enable_public_comment_reply ทุกแถว **ครั้งเดียว** ตอน migrate
 *    — เปิดกลับได้เองที่หลังบ้าน (การ migrate ไม่รันซ้ำ จึงไม่ไปทับค่าที่เปิดทีหลัง)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fortune_telling_settings')) {
            return;
        }

        Schema::table('fortune_telling_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('fortune_telling_settings', 'enable_auto_like_comments')) {
                $column = $table->boolean('enable_auto_like_comments')
                    ->default(false)
                    ->comment('(2026-11-22) เพจกดถูกใจคอมเมนต์ลูกค้าอัตโนมัติ — default=false');

                if (Schema::hasColumn('fortune_telling_settings', 'enable_public_comment_reply')) {
                    $column->after('enable_public_comment_reply');
                }
            }
        });

        if (Schema::hasColumn('fortune_telling_settings', 'enable_public_comment_reply')) {
            $changed = DB::table('fortune_telling_settings')
                ->where('enable_public_comment_reply', true)
                ->update(['enable_public_comment_reply' => false]);

            Log::info('🔕 ปิดตอบคอมเมนต์สาธารณะตามคำสั่งเจ้าของ (2026-11-22)', ['rows' => $changed]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('fortune_telling_settings')) {
            return;
        }

        // ไม่เปิด enable_public_comment_reply กลับให้เอง — ไม่รู้ค่าเดิมของแต่ละแถว (เปิดเองที่หลังบ้าน)
        Schema::table('fortune_telling_settings', function (Blueprint $table) {
            if (Schema::hasColumn('fortune_telling_settings', 'enable_auto_like_comments')) {
                $table->dropColumn('enable_auto_like_comments');
            }
        });
    }
};
