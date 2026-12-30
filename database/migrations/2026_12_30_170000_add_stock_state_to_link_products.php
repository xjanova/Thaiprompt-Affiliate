<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * สถานะ "ยังมีของที่ Lazada ไหม" ของสินค้าลิงก์ — มีของ / หมด / ไม่ทราบ (ดู OutsideStockWatch)
     *
     * ซ่อนอัตโนมัติใช้คอลัมน์ของตัวเอง ไม่แตะ is_hidden ที่แอดมินใช้ซ่อนเอง และไม่ถูกตัวนำเข้าเขียนทับ
     */
    public function up(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $this->safeAddColumns($table, 'marketplace_products', [
                // in_stock | sold_out | unknown · ว่าง = ยังไม่เคยถาม
                'stock_state' => fn ($table) => $table->string('stock_state', 12)->nullable(),
                'stock_asked_at' => fn ($table) => $table->timestamp('stock_asked_at')->nullable(),
                'stock_missing_since' => fn ($table) => $table->timestamp('stock_missing_since')->nullable(),
                'stock_missed_days' => fn ($table) => $table->unsignedSmallInteger('stock_missed_days')->default(0),
                'stock_hidden_at' => fn ($table) => $table->timestamp('stock_hidden_at')->nullable(),
                'stock_keep_until' => fn ($table) => $table->timestamp('stock_keep_until')->nullable(),
            ]);
        });
        $this->safeAddIndex('marketplace_products', 'stock_asked_at', 'mp_stock_asked_idx');

        Schema::table('products', function (Blueprint $table) {
            $this->safeAddColumn($table, 'products', 'source_hidden_at', fn ($table) => $table->timestamp('source_hidden_at')->nullable());
        });
    }

    public function down(): void
    {
        $this->safeDropIndex('marketplace_products', 'mp_stock_asked_idx');
        $this->safeDropColumn('marketplace_products', [
            'stock_state', 'stock_asked_at', 'stock_missing_since', 'stock_missed_days', 'stock_hidden_at', 'stock_keep_until',
        ]);
        $this->safeDropColumn('products', ['source_hidden_at']);
    }
};
