<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    private const TABLE = 'crypto_withdrawal_requests';

    /** สถานะที่โค้ดถอนคริปโตใช้ แต่ enum เดิมยังไม่มี */
    private const NEW_STATUSES = ['reviewing', 'sending', 'send_review'];

    /**
     * ที่เก็บข้อมูลการส่งเหรียญของคำขอถอนคริปโต
     *
     *   - tx_hash            หลักฐานว่าส่งขึ้นเชนแล้ว (โค้ดเดิมอ่าน/เขียนคอลัมน์นี้ แต่ตารางไม่เคยมี)
     *   - locked_amount      ยอดที่หักจากกระเป๋ามากันไว้ให้คำขอนี้ — คืนหรือตัดจ่ายแล้วเป็น 0 จึงคืนได้ครั้งเดียว
     *   - locked_address_id  แถว crypto_addresses ที่ถูกหัก (ตอนคืนต้องกลับแถวเดิม)
     *   - send_started_at    เวลาที่เริ่มส่ง ใช้หารายการที่ worker ตายกลางทาง
     *
     * idempotent: รันซ้ำได้ ไม่แก้ข้อมูลแถวเดิม
     */
    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $this->safeAddColumn($table, self::TABLE, 'tx_hash', function ($table) {
                $table->string('tx_hash')->nullable()->comment('หลักฐานว่าส่งขึ้นบล็อกเชนแล้ว');
            });
            $this->safeAddColumn($table, self::TABLE, 'locked_amount', function ($table) {
                $table->decimal('locked_amount', 30, 18)->default(0)->comment('ยอดที่กันไว้ให้คำขอนี้');
            });
            $this->safeAddColumn($table, self::TABLE, 'locked_address_id', function ($table) {
                $table->unsignedBigInteger('locked_address_id')->nullable()->comment('crypto_addresses.id ที่ถูกหักยอด');
            });
            $this->safeAddColumn($table, self::TABLE, 'send_started_at', function ($table) {
                $table->timestamp('send_started_at')->nullable()->comment('เวลาที่เริ่มส่งขึ้นบล็อกเชน');
            });
        });

        $this->safeAddIndex(self::TABLE, 'tx_hash', 'crypto_wd_tx_hash_idx');

        $this->setStatuses(fn (array $current) => array_merge($current, self::NEW_STATUSES));
    }

    /**
     * ย้อนกลับได้เฉพาะตอนที่ยังไม่มีคำขอใดใช้ข้อมูลชุดนี้
     * ลบ tx_hash / ยอดที่กันไว้ทิ้ง = หาไม่เจอว่าส่งเหรียญไปแล้วหรือค้างยอดใครอยู่
     */
    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'locked_amount')) {
            return;
        }

        $inUse = DB::table(self::TABLE)
            ->where(fn ($q) => $q->whereNotNull('tx_hash')->orWhere('locked_amount', '>', 0)->orWhereIn('status', self::NEW_STATUSES))
            ->exists();
        if ($inUse) {
            throw new RuntimeException('ย้อน migration ไม่ได้: มีคำขอถอนคริปโตที่ใช้ tx_hash / ยอดที่กันไว้อยู่');
        }

        $this->setStatuses(fn (array $current) => array_diff($current, self::NEW_STATUSES));
        $this->safeDropIndex(self::TABLE, 'crypto_wd_tx_hash_idx');
        $this->safeDropColumn(self::TABLE, ['tx_hash', 'locked_amount', 'locked_address_id', 'send_started_at']);
    }

    /**
     * แก้รายการค่าใน enum status โดยอ่านค่าที่มีอยู่จริงก่อน (กันค่าที่ migration อื่นเพิ่มไว้หาย)
     */
    private function setStatuses(callable $change): void
    {
        $type = (string) (DB::selectOne('SHOW COLUMNS FROM `'.self::TABLE."` WHERE Field = 'status'")->Type ?? '');
        if (! str_starts_with($type, 'enum(')) {
            return;
        }

        preg_match_all("/'((?:[^']|'')*)'/", $type, $m);
        $values = array_values(array_unique($change($m[1])));
        if ($values === $m[1]) {
            return;
        }

        $list = implode(',', array_map(fn ($v) => "'{$v}'", $values));
        DB::statement('ALTER TABLE `'.self::TABLE."` MODIFY COLUMN `status` ENUM({$list}) NOT NULL DEFAULT 'pending'");
    }
};
