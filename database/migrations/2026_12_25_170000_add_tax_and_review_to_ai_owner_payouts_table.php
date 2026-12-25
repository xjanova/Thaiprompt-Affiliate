<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 💸 คำขอถอนรายได้ของเจ้าของบอท: ภาษีที่หัก และผลการตรวจของแอดมิน (2026-12-25)
 */
return new class extends Migration
{
    use SafeMigration;

    /**
     * เพิ่มคอลัมน์ภาษีและผลการตรวจ
     */
    public function up(): void
    {
        Schema::table('ai_owner_payouts', function (Blueprint $table) {
            // ภาษีหัก ณ ที่จ่าย ณ ตอนที่ขอ ยอดที่ต้องโอนจริง = amount - tax
            $this->safeAddColumn($table, 'ai_owner_payouts', 'tax', function ($table) {
                $table->decimal('tax', 12, 2)->default(0)->after('amount');
            });
            // แอดมินที่กดโอนแล้วหรือยกเลิก และเวลาที่กด
            $this->safeAddColumn($table, 'ai_owner_payouts', 'reviewed_by', function ($table) {
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            });
            $this->safeAddColumn($table, 'ai_owner_payouts', 'reviewed_at', function ($table) {
                $table->timestamp('reviewed_at')->nullable();
            });
            $this->safeAddColumn($table, 'ai_owner_payouts', 'cancel_reason', function ($table) {
                $table->string('cancel_reason', 500)->nullable();
            });
        });

        // หน้าแอดมินและตัวเลขงานค้างกรองตามสถานะของทุกคน
        $this->safeAddIndex('ai_owner_payouts', 'status', 'owner_payouts_queue_idx');
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        $this->safeDropIndex('ai_owner_payouts', 'owner_payouts_queue_idx');
        $this->safeDropForeign('ai_owner_payouts', 'ai_owner_payouts_reviewed_by_foreign');
        $this->safeDropColumn('ai_owner_payouts', ['tax', 'reviewed_by', 'reviewed_at', 'cancel_reason']);
    }
};
