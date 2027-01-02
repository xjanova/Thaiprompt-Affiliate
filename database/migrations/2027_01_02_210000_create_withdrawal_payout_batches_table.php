<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🏦 (2027-01-02) รอบโอนเงินถอนด้วยไฟล์ (SCB Business Anywhere → Import Files)
     *
     * - withdrawal_payout_batches: 1 แถว = 1 ไฟล์ (1 บริการโอนของธนาคาร)
     * - withdrawal_payouts.batch_id / payee_name: แถวโอนเดิมใช้ต่อได้เลย
     *   ตัวล็อก active_withdrawal_id (unique) จึงกันโอนซ้ำข้ามช่องทาง ไฟล์ ↔ SCB API ให้ด้วย
     */
    public function up(): void
    {
        if (! Schema::hasTable('withdrawal_payout_batches')) {
            Schema::create('withdrawal_payout_batches', function (Blueprint $table) {
                $table->id();
                // อ้างอิงกลุ่มรายการ (Customer Batch Ref.) — ตัวเลข 12 หลักตามตัวอย่างในคู่มือ SCB
                $table->string('batch_ref', 12)->unique('wpb_batch_ref_unique');
                // scb = SCB Transfer · orft = ต่างธนาคารมีผลทันที · promptpay
                $table->string('product', 20);
                // open = รอผลโอน · closed = บันทึกผลครบ · cancelled = ยกเลิกก่อนดาวน์โหลด
                $table->string('status', 20)->default('open');
                $table->string('payer_account_no', 34);
                $table->date('value_date');
                $table->unsignedInteger('items_count')->default(0);
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->unsignedInteger('download_count')->default(0);
                $table->timestamp('first_downloaded_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['status', 'id'], 'wpb_status_idx');
            });
        }

        Schema::table('withdrawal_payouts', function (Blueprint $table) {
            if (! Schema::hasColumn('withdrawal_payouts', 'batch_id')) {
                $table->foreignId('batch_id')->nullable()->constrained('withdrawal_payout_batches')->restrictOnDelete();
            }
            if (! Schema::hasColumn('withdrawal_payouts', 'payee_name')) {
                $table->string('payee_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_payouts', function (Blueprint $table) {
            if (Schema::hasColumn('withdrawal_payouts', 'batch_id')) {
                $table->dropConstrainedForeignId('batch_id');
            }
            if (Schema::hasColumn('withdrawal_payouts', 'payee_name')) {
                $table->dropColumn('payee_name');
            }
        });
        Schema::dropIfExists('withdrawal_payout_batches');
    }
};
