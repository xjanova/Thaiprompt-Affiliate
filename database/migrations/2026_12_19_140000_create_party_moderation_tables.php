<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบบล็อก / รายงาน / แบน ข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * ฝ่าย (party) = (user_id, role) โดย role ∈ buyer | store | rider
 *   - party_blocks  : ฝ่ายหนึ่งบล็อกอีกฝ่าย (ทางเดียว แต่ตรวจทั้งสองทางเวลาใช้งาน)
 *   - party_reports : รายงานพฤติกรรม ต้องมีธุรกรรมร่วมกัน (ออเดอร์ / ออเดอร์ตลาดสด / งานไรเดอร์)
 *   - party_bans    : แอดมินแบนผู้ใช้ "ในบทบาทนั้น" ทั้งแพลตฟอร์ม (null banned_until = ถาวร)
 *
 * เช็คทีละตาราง (สร้างตารางใหม่ทั้งหมด — ไม่มีการเพิ่มคอลัมน์ในตารางเดิม)
 */
return new class extends Migration
{
    /**
     * สร้างตารางทั้งสาม
     */
    public function up(): void
    {
        if (! Schema::hasTable('party_blocks')) {
            Schema::create('party_blocks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('blocker_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('blocker_role', 10);
                $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('blocked_role', 10);
                $table->string('reason', 500)->nullable();
                // ธุรกรรมที่เป็นต้นเหตุ (ไม่บังคับ — บล็อกจากหน้าโปรไฟล์ได้)
                $table->string('source_type', 100)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->timestamps();

                $table->unique(['blocker_user_id', 'blocker_role', 'blocked_user_id', 'blocked_role'], 'party_blocks_pair_unique');
                // หาว่า "ใครบล็อกฉัน" เร็ว (excludedRiderUserIds / isBlockedEitherWay)
                $table->index(['blocked_user_id', 'blocked_role'], 'party_blocks_blocked_idx');
            });
        }

        if (! Schema::hasTable('party_reports')) {
            Schema::create('party_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reporter_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('reporter_role', 10);
                $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('target_role', 10);
                $table->string('category', 40);
                $table->text('detail')->nullable();
                $table->string('source_type', 100);
                $table->unsignedBigInteger('source_id');
                $table->json('evidence')->nullable();
                // open = รอแอดมิน · upheld = ยืนยันว่าผิด · dismissed = ไม่ผิด · voided = แอดมินปลดคะแนน
                $table->string('status', 12)->default('open');
                $table->unsignedSmallInteger('penalty_points')->default(0);
                $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('admin_note')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                // 1 รายงานต่อ ผู้รายงาน + เป้าหมาย + ธุรกรรม (กันสแปม)
                $table->unique(
                    ['reporter_user_id', 'reporter_role', 'target_user_id', 'target_role', 'source_type', 'source_id'],
                    'party_reports_once_unique'
                );
                $table->index(['target_user_id', 'target_role', 'status'], 'party_reports_target_idx');
                $table->index(['status', 'created_at'], 'party_reports_status_idx');
                $table->index(['reporter_user_id', 'created_at'], 'party_reports_reporter_idx');
            });
        }

        if (! Schema::hasTable('party_bans')) {
            Schema::create('party_bans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role', 10);
                $table->string('reason', 500);
                $table->timestamp('banned_until')->nullable(); // null = ถาวร
                $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('lifted_at')->nullable();
                $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['user_id', 'role', 'lifted_at'], 'party_bans_active_idx');
                $table->index(['role', 'lifted_at'], 'party_bans_role_idx');
            });
        }
    }

    /**
     * ลบตารางทั้งหมด
     */
    public function down(): void
    {
        Schema::dropIfExists('party_bans');
        Schema::dropIfExists('party_reports');
        Schema::dropIfExists('party_blocks');
    }
};
