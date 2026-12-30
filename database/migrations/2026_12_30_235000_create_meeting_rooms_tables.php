<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตารางห้องประชุมและผู้เข้าประชุม
     */
    public function up(): void
    {
        if (! Schema::hasTable('meeting_rooms')) {
            Schema::create('meeting_rooms', function (Blueprint $table) {
                $table->id();
                $table->string('code', 16)->unique();
                $table->foreignId('host_id')->constrained('users')->onDelete('cascade');
                $table->string('title', 120);
                $table->timestamp('starts_at')->nullable();
                $table->string('status', 12)->default('open'); // open = เปิดรับ · live = กำลังประชุม · ended = จบแล้ว
                $table->string('theme', 12)->default('royal'); // royal · pavilion · market
                $table->boolean('waiting_room')->default(false);
                $table->boolean('mute_on_join')->default(true);
                $table->boolean('allow_unmute')->default(true);
                $table->boolean('allow_camera')->default(true);
                $table->boolean('allow_share')->default(false);
                $table->boolean('allow_chat')->default(true);
                $table->boolean('locked')->default(false);
                $table->string('slides_path')->nullable();
                $table->string('slides_name', 160)->nullable();
                $table->unsignedSmallInteger('slides_page')->default(1);
                $table->boolean('slides_showing')->default(false);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();

                $table->index(['host_id', 'status'], 'meeting_rooms_host_idx');
            });
        }

        if (! Schema::hasTable('meeting_participants')) {
            Schema::create('meeting_participants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meeting_room_id')->constrained('meeting_rooms')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('role', 10)->default('member'); // host · cohost · member
                $table->string('state', 10)->default('waiting'); // waiting · admitted · denied · removed
                $table->boolean('mic_allowed')->nullable(); // null = ตามกติกาห้อง
                $table->boolean('share_allowed')->nullable();
                $table->timestamp('joined_at')->nullable();
                $table->timestamp('asked_at')->nullable();
                $table->timestamps();

                $table->unique(['meeting_room_id', 'user_id'], 'meeting_participants_room_user');
                $table->index(['meeting_room_id', 'state'], 'meeting_participants_state_idx');
            });
        }
    }

    /**
     * ลบตารางห้องประชุม
     */
    public function down(): void
    {
        Schema::dropIfExists('meeting_participants');
        Schema::dropIfExists('meeting_rooms');
    }
};
