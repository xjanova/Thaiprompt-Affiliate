<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['riders', 'rider_vehicle_requests'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('vehicle_insurance_image')->nullable();
                $table->date('vehicle_insurance_expires_at')->nullable();
                $table->string('vehicle_tax_image')->nullable();
                $table->date('vehicle_tax_expires_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['riders', 'rider_vehicle_requests'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['vehicle_insurance_image', 'vehicle_insurance_expires_at', 'vehicle_tax_image', 'vehicle_tax_expires_at']);
            });
        }
    }
};
