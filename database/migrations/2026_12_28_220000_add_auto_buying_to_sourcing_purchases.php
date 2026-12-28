<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ให้เครื่อง Chrome เตรียมคำสั่งซื้อที่ต้นทางและกดจ่ายแทนคน (มีเพดานเงินและการอนุมัติ)
 */
return new class extends Migration
{
    private const COLUMNS = ['prepared_at', 'prepared_total', 'wallet_balance', 'approved_by', 'approved_at', 'placing_at', 'buy_tries', 'buy_note'];

    public function up(): void
    {
        $missing = array_filter(self::COLUMNS, fn ($column) => ! Schema::hasColumn('sourcing_purchases', $column));
        Schema::table('sourcing_purchases', function (Blueprint $table) use ($missing) {
            foreach ($missing as $column) {
                match ($column) {
                    'prepared_total', 'wallet_balance' => $table->decimal($column, 12, 2)->nullable(),
                    'approved_by' => $table->unsignedBigInteger($column)->nullable(),
                    'buy_tries' => $table->unsignedTinyInteger($column)->default(0),
                    'buy_note' => $table->string($column, 300)->nullable(),
                    default => $table->timestamp($column)->nullable(),
                };
            }
        });
    }

    public function down(): void
    {
        $present = array_values(array_filter(self::COLUMNS, fn ($column) => Schema::hasColumn('sourcing_purchases', $column)));
        if ($present !== []) {
            Schema::table('sourcing_purchases', fn (Blueprint $table) => $table->dropColumn($present));
        }
    }
};
