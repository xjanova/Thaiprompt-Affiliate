<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * สินค้าแนะนำหน้าแรก: ยอดเห็น/ยอดกดต่อสินค้าต่อวัน (ไม่ผูกกับตัวบุคคล)
 * และดัชนีของ product_views ที่ใช้คิดความนิยมกับความสนใจ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        $this->safeCreateTable('home_rank_stats', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
            $table->unsignedInteger('views')->default(0)->comment('จำนวนครั้งที่แถวสินค้าแนะนำถูกเห็น');
            $table->unsignedInteger('clicks')->default(0)->comment('จำนวนครั้งที่กดเข้าดูจากแถวนี้');
            $table->unique(['day', 'product_id'], 'home_rank_day_product');
        });

        $this->safeAddIndex('product_views', 'created_at', 'product_views_created_idx');
    }

    public function down(): void
    {
        $this->safeDropIndex('product_views', 'product_views_created_idx');
        $this->safeDropTable('home_rank_stats');
    }
};
