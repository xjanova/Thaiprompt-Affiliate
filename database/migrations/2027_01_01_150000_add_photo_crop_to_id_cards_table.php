<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🖼️ (เจ้าของสั่ง 2027-01-01) เจ้าของบัตรซูมและเลื่อนรูปหน้าตรงบนบัตรเองได้
     *
     * {z: ซูม 1-4, x: 0-1, y: 0-1, photo: ลายนิ้วมือรูปที่ปรับไว้} · เปลี่ยนรูปใหม่ = กลับไปใช้ตำแหน่งเริ่มต้น
     */
    public function up(): void
    {
        if (! Schema::hasColumn('id_cards', 'photo_crop')) {
            Schema::table('id_cards', fn (Blueprint $table) => $table->json('photo_crop')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('id_cards', 'photo_crop')) {
            Schema::table('id_cards', fn (Blueprint $table) => $table->dropColumn('photo_crop'));
        }
    }
};
