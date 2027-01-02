<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** กิจกรรมในห้องประชุม (โพล วงล้อ จับเวลาพูด) และเวลาที่ส่งแจ้งเตือนก่อนประชุมแล้ว */
    public function up(): void
    {
        foreach (['activities' => 'json', 'reminded_at' => 'timestamp'] as $column => $type) {
            if (! Schema::hasColumn('meeting_rooms', $column)) {
                Schema::table('meeting_rooms', fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }

        if (! Schema::hasTable('meeting_votes')) {
            Schema::create('meeting_votes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meeting_room_id')->constrained('meeting_rooms')->onDelete('cascade');
                $table->foreignId('meeting_participant_id')->constrained('meeting_participants')->onDelete('cascade');
                $table->unsignedBigInteger('poll'); // เลขรอบของโพล (เวลาเริ่มเป็นมิลลิวินาที)
                $table->unsignedTinyInteger('choice');
                $table->timestamps();

                $table->unique(['meeting_participant_id', 'poll'], 'meeting_votes_once');
                $table->index(['meeting_room_id', 'poll'], 'meeting_votes_poll_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_votes');
        foreach (['activities', 'reminded_at'] as $column) {
            if (Schema::hasColumn('meeting_rooms', $column)) {
                Schema::table('meeting_rooms', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
