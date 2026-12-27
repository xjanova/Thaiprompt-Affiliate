<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🛡️ (เจ้าของตัดสิน 2026-12-27) งานส่งไม่สำเร็จ: จ่ายค่าวิ่งครึ่งหนึ่งได้เมื่อหลักฐานชัด เคสที่ตัดสินไม่ได้รอแอดมินอนุมัติ
 *
 * failure_review_status  : evidence_ok | pending | approved | rejected (null = งานที่ไม่เข้าเกณฑ์ค่าวิ่งครึ่งหนึ่ง)
 * failure_evidence       : ผลตรวจหลักฐานตอนไรเดอร์กด (เก็บไว้ เพราะพิกัดถูกลบเมื่อครบ 30 วัน)
 * failure_customer_fault : true = หักจากเงินคืนลูกค้า · false = ไม่หัก · null = งานเก่า/ยังไม่ตัดสิน
 * failure_return_*       : ร้านยืนยันเรื่องของคืน (received | not_needed | problem)
 *
 * งานเก่า: จ่ายไปแล้ว = approved · ยังไม่จ่าย = pending (ไม่จ่ายเองอีก)
 */
return new class extends Migration
{
    use SafeMigration;

    private const COLUMNS = [
        'failure_review_status', 'failure_evidence', 'failure_customer_fault', 'failure_reviewed_at', 'failure_reviewed_by',
        'failure_review_note', 'failure_return_status', 'failure_return_at', 'failure_return_by', 'failure_return_note',
    ];

    public function up(): void
    {
        Schema::table('rider_jobs', function (Blueprint $table) {
            $this->safeAddColumn($table, 'rider_jobs', 'failure_review_status', fn ($t) => $t->string('failure_review_status', 20)->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_evidence', fn ($t) => $t->json('failure_evidence')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_customer_fault', fn ($t) => $t->boolean('failure_customer_fault')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_reviewed_at', fn ($t) => $t->timestamp('failure_reviewed_at')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_reviewed_by', fn ($t) => $t->unsignedBigInteger('failure_reviewed_by')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_review_note', fn ($t) => $t->text('failure_review_note')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_return_status', fn ($t) => $t->string('failure_return_status', 20)->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_return_at', fn ($t) => $t->timestamp('failure_return_at')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_return_by', fn ($t) => $t->unsignedBigInteger('failure_return_by')->nullable());
            $this->safeAddColumn($table, 'rider_jobs', 'failure_return_note', fn ($t) => $t->text('failure_return_note')->nullable());
        });

        $this->safeAddIndex('rider_jobs', 'failure_review_status');

        $old = fn () => DB::table('rider_jobs')
            ->where('status', 'failed')
            ->whereNotNull('picked_up_at')
            ->whereNotNull('rider_id')
            ->where('rider_earnings', '>', 0)
            ->whereNull('failure_review_status');

        $old()->whereExists(fn ($q) => $q->select(DB::raw(1))->from('wallet_transactions')
            ->where('wallet_transactions.reference_type', 'rider_job_failed_half')
            ->whereColumn('wallet_transactions.reference_id', 'rider_jobs.id'))
            ->update(['failure_review_status' => 'approved']);

        // เฉพาะงานตั้งแต่วันเริ่มกติกาค่าวิ่งครึ่งหนึ่ง — งานก่อนหน้านั้นไม่มีสิทธิ์อยู่แล้ว ไม่ต้องขึ้นคิว
        $since = DB::table('settings')->where('key', 'rider.failed_half_fee_since')->value('value');
        if ($since) {
            $old()->where('failed_at', '>=', $since)->update(['failure_review_status' => 'pending']);
        }
    }

    public function down(): void
    {
        $this->safeDropIndex('rider_jobs', 'rider_jobs_failure_review_status_index');
        $this->safeDropColumn('rider_jobs', self::COLUMNS);
    }
};
