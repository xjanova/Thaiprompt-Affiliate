<?php

use App\Services\MarketingLibraryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * คลังสื่อการตลาด: เอกสารให้สมาชิกโหลด (แยกตามสิทธิ์) และคลิปจากช่อง YouTube ของไทยพร้อม
     */
    public function up(): void
    {
        if (! Schema::hasTable('marketing_materials')) {
            Schema::create('marketing_materials', function (Blueprint $table) {
                $table->id();
                // ชื่ออ้างอิงถาวรของรายการที่ระบบใส่ให้ (นำเข้าซ้ำ = แก้รายการเดิม ไม่เพิ่มแถว)
                $table->string('slug', 80)->unique();
                $table->string('kind', 10); // file | clip
                $table->string('category', 20);
                $table->string('title', 150);
                $table->string('description', 500)->nullable();
                $table->json('audiences');
                $table->json('files')->nullable(); // [{key,label,path,name,mime,size}]
                $table->string('cover_path')->nullable();
                // true = ระบบทำปกให้เอง (รูปแรก/ตอนนำเข้า) เปลี่ยนไฟล์แล้วเปลี่ยนปกตามได้ · false = แอดมินเลือกเอง
                $table->boolean('cover_is_auto')->default(false);
                // รหัสคลิปแยกตัวพิมพ์เล็ก/ใหญ่ → ต้องเทียบแบบ binary
                $table->string('youtube_id', 11)->charset('ascii')->collation('ascii_bin')->nullable()->unique('mkt_materials_youtube_unique');
                $table->boolean('is_short')->default(false);
                $table->unsignedInteger('duration_seconds')->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('download_count')->default(0);
                $table->timestamps();
                // ลบแล้วเก็บแถวไว้ เพื่อให้การนำเข้ารอบถัดไปรู้ว่าแอดมินถอนรายการนี้แล้ว (ไฟล์ลบจริง)
                $table->softDeletes();

                $table->index(['kind', 'is_active', 'sort_order'], 'mkt_materials_list_idx');
            });
        }

        app(MarketingLibraryService::class)->seedClips();
    }

    /**
     * ลบตาราง (ไฟล์ใน storage/app ไม่ถูกลบ)
     */
    public function down(): void
    {
        Schema::dropIfExists('marketing_materials');
    }
};
