<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📜 บันทึกว่าเจ้าของร้าน e-commerce ยอมรับข้อตกลงผู้ขายฉบับไหน เมื่อไร (App\Support\Seller\SellerAgreement)
 *
 * ร้านเดิม = null (ยังไม่เคยเห็นข้อตกลงนี้) → หน้าสถานะคำขอแสดงการ์ดให้อ่านและยอมรับ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('vendor_stores', function (Blueprint $table) {
            $this->safeAddColumn($table, 'vendor_stores', 'seller_terms_version', function (Blueprint $table) {
                $table->string('seller_terms_version', 20)->nullable();
            });
            $this->safeAddColumn($table, 'vendor_stores', 'seller_terms_accepted_at', function (Blueprint $table) {
                $table->timestamp('seller_terms_accepted_at')->nullable();
            });
        });
    }

    public function down(): void
    {
        $this->safeDropColumn('vendor_stores', ['seller_terms_version', 'seller_terms_accepted_at']);
    }
};
