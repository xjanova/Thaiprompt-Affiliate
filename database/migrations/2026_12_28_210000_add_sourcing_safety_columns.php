<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * พักแล้วกลับมาเองเมื่อ Lazada ขอยืนยันตัวตน + เฝ้าราคาถี่ขึ้น เพื่อให้สั่งซื้อพลาดน้อยที่สุด
 */
return new class extends Migration
{
    private const COLUMNS = [
        'sourcing_workers' => ['captcha_tries', 'captcha_since', 'captcha_retry_at', 'slow_until'],
        'sourced_products' => ['price_until', 'feed_price', 'feed_checked_at'],
        'sourcing_purchases' => ['cost_checked_at'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            $missing = array_filter($columns, fn ($column) => ! Schema::hasColumn($name, $column));
            Schema::table($name, function (Blueprint $table) use ($missing) {
                foreach ($missing as $column) {
                    match ($column) {
                        'captcha_tries' => $table->unsignedTinyInteger($column)->default(0),
                        'feed_price' => $table->decimal($column, 12, 2)->nullable(),
                        default => $table->timestamp($column)->nullable(),
                    };
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            $present = array_values(array_filter($columns, fn ($column) => Schema::hasColumn($name, $column)));
            if ($present !== []) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn($present));
            }
        }
    }
};
