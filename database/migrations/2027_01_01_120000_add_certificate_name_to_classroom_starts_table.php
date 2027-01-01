<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📜 ชื่อที่ผู้เรียนตั้งเองสำหรับพิมพ์บนใบประกาศ (เจ้าของสั่ง 2027-01-01)
 *
 * ว่าง = ยังไม่เคยตั้ง → ใช้ชื่อบัญชี (App\Services\Classroom\CertificateName)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('classroom_starts', 'certificate_name')) {
            return;
        }

        Schema::table('classroom_starts', function (Blueprint $table) {
            $table->string('certificate_name', 150)->nullable()->after('entered_at')->comment('ชื่อบนใบประกาศที่ผู้เรียนตั้งเอง (ว่าง = ใช้ชื่อบัญชี)');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('classroom_starts', 'certificate_name')) {
            Schema::table('classroom_starts', function (Blueprint $table) {
                $table->dropColumn('certificate_name');
            });
        }
    }
};
