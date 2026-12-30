<?php

use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🎓 บทเรียนป้ายไวนิลหน้าร้านของร้านตลาดไทยพร้อมและร้าน e-commerce
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงต้องเพิ่มในฐานข้อมูลตรงนี้ · รันซ้ำได้ (มีบทชื่อนี้แล้ว = ข้าม)
     * ติดตั้งใหม่ที่ยังไม่มีหลักสูตร: seeder ใส่ให้เอง
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_modules') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        ClassroomCurriculumSeeder::addMissingLessons('market-shop', ['ป้ายไวนิลหน้าร้าน: ดาวน์โหลดแล้วส่งร้านพิมพ์']);
        ClassroomCurriculumSeeder::addMissingLessons('seller-tools', ['ป้ายหน้าร้าน: ให้ลูกค้าสแกนเข้าร้าน e-commerce']);
    }

    /**
     * ไม่ลบบทเรียน (ผู้เรียนอาจเรียนไปแล้ว)
     */
    public function down(): void
    {
        //
    }
};
