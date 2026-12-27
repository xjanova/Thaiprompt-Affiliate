<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * หนังสือรับรองการหักภาษี ณ ที่จ่าย (50 ทวิ) — เจ้าของสั่ง 2026-12-27
 *
 * tax_payee_profiles       ชื่อ เลขผู้เสียภาษี ที่อยู่ ของผู้รับเงิน (กรอกครั้งเดียว แยกบุคคลธรรมดา / นิติบุคคล)
 * withholding_certificates เอกสารหนึ่งใบต่อหนึ่งรายการโอน ข้อมูลในใบเป็นสำเนา ณ วันออก แก้โปรไฟล์ทีหลังใบเก่าไม่เปลี่ยน
 */
return new class extends Migration
{
    /**
     * สร้างตารางทั้งสอง
     */
    public function up(): void
    {
        if (! Schema::hasTable('tax_payee_profiles')) {
            Schema::create('tax_payee_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('kind', 20)->comment('individual|company');
                $table->string('name', 255);
                $table->text('tax_id')->comment('เข้ารหัส');
                $table->string('address', 500);
                $table->timestamps();

                $table->unique(['user_id', 'kind'], 'tpp_user_kind_unique');
            });
        }

        if (! Schema::hasTable('withholding_certificates')) {
            Schema::create('withholding_certificates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('source_type', 30)->comment('withdrawal|owner_payout');
                $table->unsignedBigInteger('source_id');
                $table->string('active_key', 60)->nullable()->unique()->comment('กันออกซ้ำ · null = ใบที่ยกเลิกแล้ว');
                $table->string('status', 20)->default('awaiting')->comment('awaiting|issued|cancelled');
                $table->string('certificate_number', 30)->nullable()->unique();
                $table->string('payee_kind', 20)->comment('individual = ภ.ง.ด.3 · company = ภ.ง.ด.53');
                $table->date('paid_on');
                $table->json('lines');
                $table->decimal('income_total', 14, 2);
                $table->decimal('tax_total', 14, 2)->comment('ภาษีที่นำส่งทั้งหมด รวมส่วนที่แพลตฟอร์มออกให้');
                $table->decimal('platform_tax', 14, 2)->default(0)->comment('ส่วนที่แพลตฟอร์มออกให้');
                $table->json('payer')->nullable();
                $table->string('payee_name', 255)->nullable();
                $table->text('payee_tax_id')->nullable()->comment('เข้ารหัส');
                $table->string('payee_address', 500)->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamps();

                $table->index(['source_type', 'source_id'], 'whc_source_idx');
                $table->index(['user_id', 'paid_on'], 'whc_user_paid_idx');
                $table->index(['status', 'paid_on'], 'whc_status_paid_idx');
            });
        }
    }

    /**
     * ลบตารางทั้งสอง
     */
    public function down(): void
    {
        Schema::dropIfExists('withholding_certificates');
        Schema::dropIfExists('tax_payee_profiles');
    }
};
