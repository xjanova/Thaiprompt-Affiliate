<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    use SafeMigration;

    /**
     * ดัชนีสำหรับจับคู่ SMS เงินเข้ากับบิล (ยอดเงิน / เลขอ้างอิงพร้อมเพย์)
     *
     * SmsPaymentNotification ค้นด้วยยอดเงินตรงตัวแล้วตามด้วยเลขอ้างอิง พร้อม lockForUpdate ทั้งคู่
     * ไม่มีดัชนีนี้ฐานข้อมูลต้องไล่ (และล็อก) ทั้งตาราง payment_transactions ทุกครั้งที่ SMS
     * ไม่ตรงกับยอดที่จองไว้ → บิลใบอื่นทั้งระบบต้องรอ
     */
    public function up(): void
    {
        $this->safeAddIndex('payment_transactions', ['amount', 'status'], 'pay_txn_amount_status_idx');
        $this->safeAddIndex('payment_transactions', 'promptpay_ref_no', 'pay_txn_promptpay_ref_idx');
    }

    /**
     * ลบดัชนี
     */
    public function down(): void
    {
        $this->safeDropIndex('payment_transactions', 'pay_txn_promptpay_ref_idx');
        $this->safeDropIndex('payment_transactions', 'pay_txn_amount_status_idx');
    }
};
