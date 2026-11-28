<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🧾 (2026-11-24) สลิปจากแชทเพจ "เก็บสิทธิ์รอลูกค้าเลือก" ไลน์หรือเว็บ (ใช้ได้ที่เดียว)
     *
     * เจ้าของ: "เราไม่ดูในแชทเฟซบุ๊คแล้วเพราะเฟซบุ๊คแบน ให้ไปใช้บริการที่ไลน์หรือเว็บไซต์
     *          แต่บอทเช็คสลิปไว้เพื่อจะพาไปใช้บริการที่ถูกต้อง (ใช้ได้ครั้งเดียว ถ้าใช้ไลน์
     *          สลิปนั้นก็ถือว่าถูกใช้แล้ว ไปใช้ที่เว็บไม่ได้)"
     *
     * - claim_code        รหัสสิทธิ์ที่ลูกค้าส่งในไลน์ (unique)
     * - claimed_via       line | web — ที่ที่ลูกค้าเลือกใช้
     * - claimed_by        LINE user id ของคนที่ใช้สิทธิ์ในไลน์
     * - claimed_at        เวลาที่เลือก (ตัวกวาดฝั่งเว็บนับอายุจากเวลานี้ ไม่ใช่เวลาที่ส่งสลิป)
     * - claimed_reading_id บิลดูดวงในไลน์ที่สร้างจากสิทธิ์นี้
     *
     * ⚠️ ALTER TABLE — ห้ามใช้ Schema::hasTable() + return (เช็คทีละคอลัมน์แทน)
     */
    public function up(): void
    {
        if (! Schema::hasTable('juntra_chat_slips')) {
            return;
        }

        Schema::table('juntra_chat_slips', function (Blueprint $table) {
            if (! Schema::hasColumn('juntra_chat_slips', 'claim_code')) {
                $table->string('claim_code', 16)->nullable()->after('status');
            }
            if (! Schema::hasColumn('juntra_chat_slips', 'claimed_via')) {
                $table->string('claimed_via', 8)->nullable()->after('claim_code');
            }
            if (! Schema::hasColumn('juntra_chat_slips', 'claimed_by')) {
                $table->string('claimed_by', 64)->nullable()->after('claimed_via');
            }
            if (! Schema::hasColumn('juntra_chat_slips', 'claimed_at')) {
                $table->timestamp('claimed_at')->nullable()->after('claimed_by');
            }
            if (! Schema::hasColumn('juntra_chat_slips', 'claimed_reading_id')) {
                $table->unsignedBigInteger('claimed_reading_id')->nullable()->after('claimed_at');
            }
        });

        // unique แยกจากการเพิ่มคอลัมน์ — รันซ้ำได้ (index มีแล้ว = ข้าม)
        if (! $this->hasIndex('juntra_chat_slips', 'jcs_claim_code_unique')) {
            Schema::table('juntra_chat_slips', function (Blueprint $table) {
                $table->unique('claim_code', 'jcs_claim_code_unique');
            });
        }
    }

    /**
     * ลบคอลัมน์สิทธิ์ที่เพิ่มเข้าไป
     */
    public function down(): void
    {
        if (! Schema::hasTable('juntra_chat_slips')) {
            return;
        }

        if ($this->hasIndex('juntra_chat_slips', 'jcs_claim_code_unique')) {
            Schema::table('juntra_chat_slips', function (Blueprint $table) {
                $table->dropUnique('jcs_claim_code_unique');
            });
        }

        Schema::table('juntra_chat_slips', function (Blueprint $table) {
            foreach (['claimed_reading_id', 'claimed_at', 'claimed_by', 'claimed_via', 'claim_code'] as $column) {
                if (Schema::hasColumn('juntra_chat_slips', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    /** มี index ชื่อนี้ในตารางแล้วหรือยัง */
    private function hasIndex(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }
};
