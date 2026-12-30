<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * เวลาที่ถามสต็อกจาก Lazada ครั้งล่าสุด (last_synced_at ถูกขยับโดยตัวกวาดราคาที่ไม่ได้อ่านสต็อก จึงใช้แทนกันไม่ได้)
     */
    public function up(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $this->safeAddColumn($table, 'marketplace_products', 'stock_checked_at', function ($table) {
                $table->timestamp('stock_checked_at')->nullable();
            });
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('marketplace_products', ['stock_checked_at']);
    }
};
