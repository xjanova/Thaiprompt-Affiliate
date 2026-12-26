<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🚨 เสียงเตือนงานด่วนของแอปแอดมิน
     *
     * - admin_work_alerts: สถานะการเตือน 1 แถวต่อ 1 ชนิดงาน (เดิมเก็บใน cache — ล้าง cache แล้วลืมว่าเตือนอะไรไป)
     * - admin_push_tokens.alarm_version: แอปรุ่นที่ดังแบบนาฬิกาปลุกได้ส่งเลขมา · 0 = แอปรุ่นเก่า (ได้แจ้งเตือนธรรมดาเหมือนเดิม)
     * - ⚠️ ใช้ dateTime()->nullable() ทั้งหมด — timestamp() เปล่าบน MariaDB ของ prod ได้ ON UPDATE แถมมา
     */
    public function up(): void
    {
        if (Schema::hasTable('admin_push_tokens') && ! Schema::hasColumn('admin_push_tokens', 'alarm_version')) {
            Schema::table('admin_push_tokens', function (Blueprint $table) {
                $table->unsignedTinyInteger('alarm_version')->default(0)->after('app_version');
            });
        }

        if (Schema::hasTable('admin_work_alerts')) {
            return;
        }

        Schema::create('admin_work_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);

            // งานที่เคยเห็นแล้ว: {คีย์งาน: unix time ที่เห็นล่าสุด} — งานที่ไม่อยู่ในนี้ = งานใหม่
            $table->json('known_items')->nullable();

            // การเตือนรอบปัจจุบัน (null = ยังไม่เคยเตือน)
            $table->string('alert_uid', 40)->nullable();
            $table->json('alert_items')->nullable();
            $table->string('level', 10)->default('notice');
            $table->string('title', 150)->nullable();
            $table->string('body', 300)->nullable();
            $table->string('route', 150)->nullable();
            $table->unsignedInteger('item_count')->default(0);
            $table->unsignedTinyInteger('ring_count')->default(0);

            $table->dateTime('started_at')->nullable();
            $table->dateTime('last_sent_at')->nullable();
            $table->unsignedBigInteger('claimed_by')->nullable();
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('closed_at')->nullable();

            $table->timestamps();

            $table->unique('type', 'admin_work_alerts_type_unique');
        });
    }

    /**
     * ลบตารางและคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_work_alerts');

        if (Schema::hasColumn('admin_push_tokens', 'alarm_version')) {
            Schema::table('admin_push_tokens', function (Blueprint $table) {
                $table->dropColumn('alarm_version');
            });
        }
    }
};
