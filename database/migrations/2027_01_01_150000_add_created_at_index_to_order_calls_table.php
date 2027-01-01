<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * ดัชนีเวลาเริ่มโทร — หน้าสถิติและประวัติการโทรของแอดมินค้นตามช่วงเวลา
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        if (Schema::hasTable('order_calls')) {
            $this->safeAddIndex('order_calls', 'created_at', 'order_calls_created_idx');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_calls')) {
            $this->safeDropIndex('order_calls', 'order_calls_created_idx');
        }
    }
};
