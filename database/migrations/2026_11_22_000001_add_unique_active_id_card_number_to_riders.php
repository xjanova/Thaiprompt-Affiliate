<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * audit: เลขบัตรประชาชนไรเดอร์ต้องไม่ซ้ำ "ในระดับฐานข้อมูล" (riders.id_card_number)
 *
 * เดิมกันซ้ำแค่ใน RiderRegistrationRequest (Rule::unique ... whereNull('deleted_at'))
 * → สองคำขอพร้อมกันผ่าน validation ทั้งคู่ได้ = เลขบัตรเดียวสมัครได้หลายบัญชี
 *
 * กติกาเดียวกับ validation: ไม่ซ้ำเฉพาะแถวที่ยังไม่ถูกลบ (deleted_at IS NULL) · null / ค่าว่างไม่นับ
 * - MySQL / MariaDB: ไม่มี partial index → คอลัมน์ virtual id_card_number_active
 *   (= เลขบัตร เมื่อยังไม่ถูกลบและไม่ว่าง, ไม่งั้น NULL) + unique index บนคอลัมน์นั้น (NULL ซ้ำได้)
 * - SQLite / PostgreSQL / SQL Server: partial (filtered) unique index บน id_card_number
 *
 * 🛡️ ปลอดภัยกับข้อมูลจริง: ตรวจเลขซ้ำก่อน ถ้ามี → ไม่สร้างอะไรเลย (ไม่ลบ/ไม่แก้ข้อมูล) แค่ log รายการให้แอดมินแก้
 *    แก้ข้อมูลแล้วรันใหม่ได้: php artisan migrate:refresh --path=database/migrations/2026_11_22_000001_add_unique_active_id_card_number_to_riders.php
 */
return new class extends Migration
{
    private const INDEX = 'riders_id_card_number_active_unique';

    private const COLUMN = 'id_card_number_active';

    public function up(): void
    {
        if (! Schema::hasTable('riders') || ! Schema::hasColumn('riders', 'id_card_number')) {
            return;
        }
        if (Schema::hasIndex('riders', self::INDEX)) {
            return;
        }

        $duplicates = DB::table('riders')
            ->whereNull('deleted_at')
            ->whereNotNull('id_card_number')
            ->where('id_card_number', '!=', '')
            ->select('id_card_number')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('id_card_number')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $report = $duplicates->map(function ($row) {
                $number = (string) $row->id_card_number;

                return [
                    // PII: แสดงแค่ 4 ตัวท้าย
                    'id_card' => str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4),
                    'rider_ids' => DB::table('riders')->whereNull('deleted_at')
                        ->where('id_card_number', $number)->orderBy('id')->pluck('id')->all(),
                ];
            })->values()->all();

            $message = 'riders.id_card_number: พบเลขบัตรซ้ำ '.count($report).' เลข — ข้ามการสร้าง unique index '
                .'(ไม่ได้แก้ข้อมูล) แก้รายการซ้ำแล้วรัน migration นี้ใหม่';
            Log::warning($message, ['duplicates' => $report]);
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                fwrite(STDERR, $message.PHP_EOL.json_encode($report, JSON_UNESCAPED_UNICODE).PHP_EOL);
            }

            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if (! Schema::hasColumn('riders', self::COLUMN)) {
                Schema::table('riders', function (Blueprint $table) {
                    $table->string(self::COLUMN, 20)
                        ->nullable()
                        ->virtualAs("(case when `deleted_at` is null and `id_card_number` <> '' then `id_card_number` end)")
                        ->after('id_card_number');
                });
            }
            Schema::table('riders', function (Blueprint $table) {
                $table->unique(self::COLUMN, self::INDEX);
            });

            return;
        }

        DB::statement('CREATE UNIQUE INDEX '.self::INDEX.' ON riders (id_card_number) '
            ."WHERE deleted_at IS NULL AND id_card_number IS NOT NULL AND id_card_number <> ''");
    }

    public function down(): void
    {
        if (! Schema::hasTable('riders')) {
            return;
        }

        if (Schema::hasIndex('riders', self::INDEX)) {
            Schema::table('riders', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }

        if (Schema::hasColumn('riders', self::COLUMN)) {
            Schema::table('riders', function (Blueprint $table) {
                $table->dropColumn(self::COLUMN);
            });
        }
    }
};
