<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * หมวดของบทความช่วยเหลือใช้หมวด Ticket (หน้าเขียนบทความและการแนะนำบทความอ้างอิงหมวดนี้)
     * แต่ตารางเดิมผูกกับ kb_categories ที่ไม่มีหน้าจัดการ จึงบันทึกบทความไม่ได้เลย
     */
    public function up(): void
    {
        if (! Schema::hasTable('kb_articles')) {
            return;
        }

        $this->safeDropForeign('kb_articles', 'kb_articles_category_id_foreign');

        Schema::table('kb_articles', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable()->change();
        });

        // หมวดที่ไม่มีอยู่ในหมวด Ticket ให้เป็น "ไม่มีหมวดหมู่" ไม่ลบบทความ
        DB::table('kb_articles')
            ->whereNotNull('category_id')
            ->whereNotIn('category_id', DB::table('ticket_categories')->select('id'))
            ->update(['category_id' => null]);

        Schema::table('kb_articles', function (Blueprint $table) {
            $table->foreign('category_id', 'kb_articles_ticket_category_foreign')
                ->references('id')->on('ticket_categories')->nullOnDelete();
        });
    }

    /**
     * ถอนการผูกหมวด — ไม่ผูกกลับไป kb_categories เพราะหมวดเดิมไม่มีข้อมูล
     */
    public function down(): void
    {
        $this->safeDropForeign('kb_articles', 'kb_articles_ticket_category_foreign');
    }
};
