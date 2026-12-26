<?php

use App\Models\FortuneTellingSetting;
use App\Models\MlmGlobalSetting;
use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * สร้างตาราง gp_split_payouts — บันทึกการแบ่งค่า GP ของแต่ละออเดอร์ (เจ้าของสั่ง 2026-12-16)
     *
     * GP ของออเดอร์ที่ส่งสำเร็จแบ่งเป็น แพลตฟอร์ม / CEO / ฝ่ายบริหาร (คีย์แมน) / ผังบริหารสายงาน (unilevel)
     * 1 แถว = เงิน 1 ก้อนที่จ่ายให้ผู้รับ 1 คน (หรือเงินที่ไม่มีผู้รับ → กระเป๋ากลาง)
     * ตั้งค่าเริ่มต้นของผังบริหารสายงานจากผัง unilevel ปัจจุบัน (เจ้าของสั่ง "เอาตามนั้นก่อน")
     */
    public function up(): void
    {
        if (! Schema::hasTable('gp_split_payouts')) {
            Schema::create('gp_split_payouts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                // platform | ceo | keyman | management | central
                $table->string('role', 20);
                // ชั้นของผังบริหารสายงาน (role = management) — อื่นๆ = 0
                $table->unsignedTinyInteger('level')->default(0);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('mlm_member_id')->nullable();
                // % ของก้อนนั้น (ส่วนแบ่งของ GP หรือ % ของชั้น)
                $table->decimal('percentage', 8, 4)->default(0);
                $table->decimal('gp_amount', 14, 2)->default(0);
                $table->decimal('amount', 14, 2)->default(0);
                // paid = โอนแล้ว / retained = แพลตฟอร์มเก็บ / central = เข้ากระเป๋ากลาง / reversed = ดึงคืนแล้ว
                $table->string('status', 20)->default('paid');
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('wallet_transaction_id')->nullable();
                $table->timestamp('reversed_at')->nullable();
                $table->timestamps();

                $table->index(['order_id', 'role'], 'gp_split_order_role_idx');
                $table->index(['user_id', 'created_at'], 'gp_split_user_idx');
                $table->unique(['order_id', 'role', 'level', 'user_id'], 'gp_split_unique_share');
            });
        }

        // ผังบริหารสายงาน: ตั้งครั้งแรกจากผัง unilevel ปัจจุบัน (ผังบริโภคยังแยกเป็นของตัวเอง)
        if (Schema::hasTable('settings') && Setting::where('key', 'gp_split.management_levels')->doesntExist()) {
            $levels = [];
            try {
                // ผังบริโภคเก็บ unilevel_levels เป็น [{level, percentage}] (array หรือ JSON string)
                $current = MlmGlobalSetting::get('unilevel_levels', []);
                if (is_string($current)) {
                    $current = json_decode($current, true);
                }
                $levels = $this->rowsToLevels(is_array($current) ? $current : []);

                // ไม่ใช่รูปแบบนั้น (เช่นเก็บเป็นจำนวนชั้น) → ใช้ตัวอ่านกลาง ซึ่งอ่าน unilevel_percentages ด้วย
                if ($levels === [] && method_exists(FortuneTellingSetting::class, 'resolveUnilevelLevels')) {
                    $levels = $this->rowsToLevels((array) FortuneTellingSetting::resolveUnilevelLevels());
                }
            } catch (\Throwable) {
                $levels = [];
            }

            if ($levels === []) {
                $levels = [
                    ['level' => 1, 'percentage' => 5],
                    ['level' => 2, 'percentage' => 3],
                    ['level' => 3, 'percentage' => 2],
                    ['level' => 4, 'percentage' => 1],
                    ['level' => 5, 'percentage' => 1],
                ];
            }

            Setting::set('gp_split.management_levels', json_encode(array_slice($levels, 0, 20)), 'json', 'gp_split');
        }
    }

    /**
     * แปลงแถว [{level, percentage}] เป็นรายการชั้นที่ใช้ได้ (ข้ามแถวผิดรูป/ชั้นนอก 1..20)
     *
     * @return array<int, array{level: int, percentage: float}>
     */
    private function rowsToLevels(array $rows): array
    {
        $levels = [];
        foreach ($rows as $row) {
            if (is_array($row) && isset($row['level'], $row['percentage']) && is_numeric($row['percentage'])
                && (int) $row['level'] >= 1 && (int) $row['level'] <= 20) {
                $levels[] = ['level' => (int) $row['level'], 'percentage' => (float) $row['percentage']];
            }
        }

        return $levels;
    }

    /**
     * ลบตาราง gp_split_payouts
     */
    public function down(): void
    {
        Schema::dropIfExists('gp_split_payouts');
    }
};
