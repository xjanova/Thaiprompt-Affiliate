<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🛡️ กันลอกข้อสอบ: หัวข้อของข้อสอบ (สุ่มให้ครบทุกหัวข้อ + บอกบทที่ต้องทบทวน) และบันทึกสัญญาณตอนสอบ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('classroom_questions', function (Blueprint $table) {
            // ชื่อหัวข้อ = ชื่อบทเรียนที่มีคำตอบ (null = ไม่ระบุ)
            $this->safeAddColumn($table, 'classroom_questions', 'topic', function (Blueprint $table) {
                $table->string('topic')->nullable();
            });
        });
        Schema::table('classroom_attempts', function (Blueprint $table) {
            $this->safeAddColumn($table, 'classroom_attempts', 'integrity', function (Blueprint $table) {
                $table->json('integrity')->nullable();
            });
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('classroom_questions', ['topic']);
        $this->safeDropColumn('classroom_attempts', ['integrity']);
    }
};
