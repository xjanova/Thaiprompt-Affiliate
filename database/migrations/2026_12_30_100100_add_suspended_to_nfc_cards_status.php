<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เพิ่มสถานะ suspended (พักการใช้งาน) ให้ nfc_cards.status
 *
 * NFCCard::suspend() และ NFCCardSeeder เขียนค่านี้อยู่แล้ว แต่ enum เดิมไม่มี
 * จึงเกิด "Data truncated for column 'status'"
 */
return new class extends Migration
{
    private const OLD_VALUES = ['active', 'inactive', 'blocked', 'expired', 'pending'];

    public function up(): void
    {
        if (! Schema::hasColumn('nfc_cards', 'status')) {
            return;
        }

        Schema::table('nfc_cards', function (Blueprint $table) {
            // ต่อท้ายรายการเดิม ค่าของแถวเก่าจึงไม่เปลี่ยน
            $table->enum('status', [...self::OLD_VALUES, 'suspended'])
                ->default('pending')
                ->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('nfc_cards', 'status')) {
            return;
        }

        // ยังมีบัตรที่ถูกพักอยู่ ให้คงค่าไว้ ไม่บังคับย้อนจนข้อมูลหาย
        if (DB::table('nfc_cards')->where('status', 'suspended')->exists()) {
            return;
        }

        Schema::table('nfc_cards', function (Blueprint $table) {
            $table->enum('status', self::OLD_VALUES)
                ->default('pending')
                ->change();
        });
    }
};
