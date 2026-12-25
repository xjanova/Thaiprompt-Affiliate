<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * ลิงก์ติดตามของสตูดิโอ QR
     *
     * - is_dynamic    QR ชี้มาที่ /q/{รหัส} → เปลี่ยนปลายทางและนับสแกนได้ (false = QR ฝังข้อมูลตรง ๆ)
     * - is_active     เจ้าของปิดลิงก์ชั่วคราวได้
     * - with_referral คนที่สแกนแล้วสมัครใหม่อยู่ในสายงานของเจ้าของ QR
     * - source_type / source_id  สินค้าหรือร้านที่ QR ชี้ไป (ลิงก์ตามสินค้าแม้เปลี่ยนชื่อ)
     */
    public function up(): void
    {
        Schema::table('qr_barcodes', function (Blueprint $table) {
            $this->safeAddColumn($table, 'qr_barcodes', 'is_dynamic', fn ($t) => $t->boolean('is_dynamic')->default(false));
            $this->safeAddColumn($table, 'qr_barcodes', 'is_active', fn ($t) => $t->boolean('is_active')->default(true));
            $this->safeAddColumn($table, 'qr_barcodes', 'with_referral', fn ($t) => $t->boolean('with_referral')->default(false));
            $this->safeAddColumn($table, 'qr_barcodes', 'source_type', fn ($t) => $t->string('source_type', 20)->nullable());
            $this->safeAddColumn($table, 'qr_barcodes', 'source_id', fn ($t) => $t->unsignedBigInteger('source_id')->nullable());
        });

        $this->safeAddIndex('qr_barcodes', ['user_id', 'source_type', 'source_id'], 'qr_barcodes_source_idx');
    }

    /**
     * ถอดคอลัมน์ของลิงก์ติดตาม
     */
    public function down(): void
    {
        $this->safeDropIndex('qr_barcodes', 'qr_barcodes_source_idx');
        $this->safeDropColumn('qr_barcodes', ['is_dynamic', 'is_active', 'with_referral', 'source_type', 'source_id']);
    }
};
