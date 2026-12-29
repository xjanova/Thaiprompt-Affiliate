<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * วิธีจ่ายที่ตั้งไว้ในส่วนขยายของแต่ละเครื่อง และสถานะพัสดุที่อ่านจาก Lazada
 */
return new class extends Migration
{
    private const COLUMNS = [
        'sourcing_workers' => ['payment', 'addresses_left'],
        'sourcing_purchases' => ['payment_method', 'tracking_status', 'tracking_note', 'tracking_checked_at', 'parcel_delivered_at'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            $missing = array_filter($columns, fn ($column) => ! Schema::hasColumn($name, $column));
            Schema::table($name, function (Blueprint $table) use ($missing) {
                foreach ($missing as $column) {
                    match ($column) {
                        'payment', 'payment_method' => $table->string($column, 20)->nullable(),
                        'addresses_left' => $table->unsignedTinyInteger($column)->default(0),
                        'tracking_status' => $table->string($column, 100)->nullable(),
                        'tracking_note' => $table->string($column, 300)->nullable(),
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
