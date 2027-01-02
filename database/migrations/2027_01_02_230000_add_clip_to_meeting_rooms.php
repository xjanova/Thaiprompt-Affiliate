<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** คลิป YouTube ที่ห้องประชุมกำลังฉายให้ทุกคนดูตรงกัน (null = ไม่ได้ฉาย) */
    public function up(): void
    {
        if (! Schema::hasColumn('meeting_rooms', 'clip')) {
            Schema::table('meeting_rooms', fn (Blueprint $table) => $table->json('clip')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('meeting_rooms', 'clip')) {
            Schema::table('meeting_rooms', fn (Blueprint $table) => $table->dropColumn('clip'));
        }
    }
};
