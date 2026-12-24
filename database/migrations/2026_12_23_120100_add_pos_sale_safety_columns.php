<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ขายหน้าร้าน (POS): กันบิลซ้ำ · เลขใบเสร็จต่อร้าน · พนักงานที่ขาย · คืนเงินทั้งบิล · เงินเข้า-ออกลิ้นชัก
 *
 * คอลัมน์ใหม่เป็น nullable ทั้งหมด — บิลเก่าและหน้าขายรุ่นเก่าที่ไม่ส่งค่ามายังทำงานได้
 * ไม่ผูก foreign key กับพนักงาน/กะ: ลบพนักงานแล้วประวัติบิลต้องยังอยู่ครบ
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        Schema::table('pos_transactions', function (Blueprint $table) {
            // เลขที่หน้าจอสร้างตอนเปิดหน้าต่างชำระเงิน — ส่งซ้ำ = ได้บิลเดิม
            $this->safeAddColumn($table, 'pos_transactions', 'client_sale_id', function ($table) {
                $table->string('client_sale_id', 64)->nullable();
            });
            // พนักงานที่ลงเวลาใช้เครื่องอยู่ตอนขาย (null = ใช้บัญชีร้าน)
            $this->safeAddColumn($table, 'pos_transactions', 'pos_staff_assignment_id', function ($table) {
                $table->unsignedBigInteger('pos_staff_assignment_id')->nullable();
            });
            // กะที่รับผิดชอบการคืนเงิน และพนักงานที่กดคืน (กะเดิมของบิลไม่ถูกแก้)
            $this->safeAddColumn($table, 'pos_transactions', 'refund_session_id', function ($table) {
                $table->unsignedBigInteger('refund_session_id')->nullable();
            });
            $this->safeAddColumn($table, 'pos_transactions', 'refund_staff_assignment_id', function ($table) {
                $table->unsignedBigInteger('refund_staff_assignment_id')->nullable();
            });
        });

        $this->safeAddIndex('pos_transactions', ['store_id', 'client_sale_id'], 'pos_tx_store_client_sale_uq', 'unique');
        $this->safeAddIndex('pos_transactions', 'pos_staff_assignment_id', 'pos_tx_staff_idx');
        $this->safeAddIndex('pos_transactions', 'refund_session_id', 'pos_tx_refund_session_idx');

        Schema::table('pos_sessions', function (Blueprint $table) {
            $this->safeAddColumn($table, 'pos_sessions', 'opened_staff_assignment_id', function ($table) {
                $table->unsignedBigInteger('opened_staff_assignment_id')->nullable();
            });
            $this->safeAddColumn($table, 'pos_sessions', 'closed_staff_assignment_id', function ($table) {
                $table->unsignedBigInteger('closed_staff_assignment_id')->nullable();
            });
        });

        // เลขใบเสร็จล่าสุดของแต่ละร้าน — ล็อกแถวนี้ก่อนออกเลขใหม่ทุกครั้ง
        $this->safeCreateTable('pos_receipt_counters', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->primary();
            $table->date('counter_date');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        // เงินสดที่ใส่เข้า / หยิบออกจากลิ้นชักระหว่างกะ
        $this->safeCreateTable('pos_cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_session_id')->constrained('pos_sessions')->onDelete('cascade');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('type', 8)->comment('in = ใส่เงินเข้า, out = หยิบเงินออก');
            $table->decimal('amount', 12, 2);
            $table->string('reason', 255);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('pos_staff_assignment_id')->nullable();
            $table->string('client_ref', 64)->nullable();
            $table->timestamps();

            $table->index('store_id', 'pos_cash_mv_store_idx');
            $table->unique(['pos_session_id', 'client_ref'], 'pos_cash_mv_ref_uq');
        });
    }

    public function down(): void
    {
        $this->safeDropTable('pos_cash_movements');
        $this->safeDropTable('pos_receipt_counters');

        $this->safeDropColumn('pos_sessions', ['opened_staff_assignment_id', 'closed_staff_assignment_id']);

        $this->safeDropIndex('pos_transactions', 'pos_tx_refund_session_idx');
        $this->safeDropIndex('pos_transactions', 'pos_tx_staff_idx');
        $this->safeDropIndex('pos_transactions', 'pos_tx_store_client_sale_uq');
        $this->safeDropColumn('pos_transactions', ['client_sale_id', 'pos_staff_assignment_id', 'refund_session_id', 'refund_staff_assignment_id']);
    }
};
