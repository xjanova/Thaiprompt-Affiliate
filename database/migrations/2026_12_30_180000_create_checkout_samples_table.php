<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('checkout_samples')) {
            return;
        }

        Schema::create('checkout_samples', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('minute')->index();
            $table->string('channel', 8);
            $table->unsignedInteger('orders');
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_samples');
    }
};
