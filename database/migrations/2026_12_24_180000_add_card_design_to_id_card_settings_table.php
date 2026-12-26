<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * แบบบัตรชุดใหม่ (มิลลิเมตร) ต่อประเภทบัตรและระดับ — design ว่าง = ใช้แบบเริ่มต้นใน config/id_cards.php
     */
    public function up(): void
    {
        Schema::table('id_card_settings', function (Blueprint $table) {
            $this->safeAddColumn($table, 'id_card_settings', 'card_type', function ($table) {
                $table->string('card_type', 20)->default('member')->after('id');
            });
            $this->safeAddColumn($table, 'id_card_settings', 'design', function ($table) {
                $table->json('design')->nullable();
            });
        });
    }

    /**
     * ลบคอลัมน์แบบบัตรชุดใหม่
     */
    public function down(): void
    {
        $this->safeDropColumn('id_card_settings', ['card_type', 'design']);
    }
};
