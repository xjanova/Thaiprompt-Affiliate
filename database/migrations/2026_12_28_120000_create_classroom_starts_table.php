<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🎓 จำว่าแต่ละคนสมัครมาใช้งานแบบไหน และเข้าห้องเรียนเศรษฐีครั้งแรกเมื่อไร
 *
 * entered_at ว่าง = ยังไม่เคยเข้า → เมนูมีลูกศรชี้ และน้อง Eve พาเข้าเรียนก่อน (App\Services\Classroom\ClassroomFirstVisit)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('classroom_starts')) {
            Schema::create('classroom_starts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique('classroom_starts_user_uq')->constrained('users')->onDelete('cascade');
                $table->string('audience', 20)->nullable()->comment('ประเภทที่เลือกตอนสมัคร: buyer / seller / rider / market / partner');
                $table->timestamp('entered_at')->nullable()->comment('เข้าห้องเรียนครั้งแรก');
                $table->timestamps();
            });
        }

        // คนที่เรียนอยู่แล้วไม่ต้องถูกพาเข้าเรียนซ้ำ (รันซ้ำได้ แถวเดิมไม่ถูกทับ)
        foreach (['classroom_enrollments', 'classroom_lesson_progress'] as $source) {
            if (! Schema::hasTable($source)) {
                continue;
            }
            DB::table('classroom_starts')->insertOrIgnoreUsing(
                ['user_id', 'entered_at', 'created_at', 'updated_at'],
                DB::table($source)
                    ->join('users', 'users.id', '=', $source.'.user_id')
                    ->selectRaw($source.'.user_id, NOW(), NOW(), NOW()')
                    ->groupBy($source.'.user_id')
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_starts');
    }
};
