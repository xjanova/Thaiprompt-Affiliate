<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('meeting_limits')) {
            Schema::create('meeting_limits', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedSmallInteger('daily_rooms')->default(20);
                $table->unsignedSmallInteger('room_people')->nullable();
                $table->unsignedInteger('relay_devices')->default(100);
                $table->boolean('paused')->default(false);
            });
        }
        DB::table('meeting_limits')->insertOrIgnore(['id' => 1]);

        if (! Schema::hasColumn('meeting_rooms', 'duration_minutes')) {
            Schema::table('meeting_rooms', function (Blueprint $table) {
                $table->unsignedSmallInteger('duration_minutes')->nullable();
                $table->unsignedSmallInteger('expected_people')->nullable();
                $table->index('starts_at');
                $table->index('created_at');
            });
        }
        if (! Schema::hasColumn('meeting_participants', 'seat_until')) {
            Schema::table('meeting_participants', function (Blueprint $table) {
                $table->timestamp('seat_until')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('meeting_participants', fn (Blueprint $table) => $table->dropColumn('seat_until'));
        Schema::table('meeting_rooms', function (Blueprint $table) {
            $table->dropIndex(['starts_at']);
            $table->dropIndex(['created_at']);
            $table->dropColumn(['duration_minutes', 'expected_people']);
        });
        Schema::dropIfExists('meeting_limits');
    }
};
