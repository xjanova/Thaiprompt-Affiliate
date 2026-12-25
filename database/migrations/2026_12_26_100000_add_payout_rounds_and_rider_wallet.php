<?php

use App\Services\WalletService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * กติกาถอนเงินใหม่ (เจ้าของสั่ง 2026-12-25)
     *
     * - คำขอถอนมีวันโอนของรอบ · บัญชีรับเงินเลือกได้ว่าใช้กับกระเป๋าไหน (null = ทุกกระเป๋า)
     * - กระเป๋าส่วนตัวถอนไม่ถึง 1,000 บาทฟรี ตั้งแต่ 1,000 บาทคิด 10 บาท · เงินที่เติมเอง/ได้คืนไม่หักภาษี
     * - แยกรายได้ไรเดอร์ที่ค้างในกระเป๋าส่วนตัวไปกระเป๋าไรเดอร์ (มีรายการเข้า-ออกให้ตรวจ ทำซ้ำไม่ย้ายซ้ำ)
     */
    public function up(): void
    {
        if (! Schema::hasColumn('withdrawal_requests', 'payout_date')) {
            Schema::table('withdrawal_requests', function (Blueprint $table) {
                $table->date('payout_date')->nullable()->after('status');
                $table->index(['wallet_id', 'payout_date'], 'wd_wallet_payout_idx');
                $table->index(['status', 'payout_date'], 'wd_status_payout_idx');
            });
        }

        if (! Schema::hasColumn('payment_methods', 'wallet_types')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                $table->json('wallet_types')->nullable()->after('is_active');
            });
        }

        $this->updateSettings();
        $this->splitRiderMoney();
    }

    private function updateSettings(): void
    {
        if (! Schema::hasTable('wallet_settings') || DB::table('wallet_settings')->where('key', 'withdrawal_fee_free_below')->exists()
            // ฐานข้อมูลใหม่ที่ยังไม่ seed — WalletSettingSeeder ใส่ค่าชุดใหม่ครบอยู่แล้ว
            || DB::table('wallet_settings')->where('key', 'withdrawal_fee_type')->doesntExist()) {
            return;
        }

        DB::table('wallet_settings')->insert([
            'key' => 'withdrawal_fee_free_below',
            'group' => 'fees',
            'value' => '1000',
            'type' => 'number',
            'label' => 'ถอนฟรีเมื่อยอดรวมต่อรอบต่ำกว่า',
            'description' => 'กระเป๋าส่วนตัวถอนรวมในรอบเดียวกันไม่ถึงยอดนี้ ไม่มีค่าธรรมเนียม (บาท) — กระเป๋าร้านค้าและไรเดอร์ไม่มีค่าธรรมเนียมเสมอ',
            'is_active' => true,
            'is_public' => true,
            'sort_order' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['withdrawal_fee_type' => 'fixed', 'withdrawal_fee_amount' => '10', 'withdrawal_fee_min' => '0', 'withdrawal_fee_max' => '10', 'tax_rate_own' => '0'] as $key => $value) {
            DB::table('wallet_settings')->where('key', $key)->update(['value' => $value, 'updated_at' => now()]);
        }

        Cache::forget('wallet_settings');
    }

    private function splitRiderMoney(): void
    {
        if (! Schema::hasTable('riders')) {
            return;
        }

        foreach (DB::table('riders')->whereNotNull('user_id')->distinct()->pluck('user_id') as $userId) {
            try {
                $user = \App\Models\User::withTrashed()->find($userId);
                $moved = $user ? app(WalletService::class)->splitRiderMoney($user) : 0.0;
                if ($moved > 0) {
                    Log::info('Rider wallet split', ['user_id' => $userId, 'amount' => $moved]);
                }
            } catch (\Throwable $e) {
                // คนนี้แยกไม่ได้ = เงินอยู่กระเป๋าส่วนตัวเหมือนเดิม ไม่หยุดการอัปเดตทั้งระบบ
                Log::error('Rider wallet split failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม (ไม่คืนค่าธรรมเนียมเดิมและไม่ย้ายเงินกลับ)
     */
    public function down(): void
    {
        if (Schema::hasColumn('withdrawal_requests', 'payout_date')) {
            Schema::table('withdrawal_requests', function (Blueprint $table) {
                $table->index('wallet_id', 'wd_wallet_id_tmp_idx');
            });
            Schema::table('withdrawal_requests', function (Blueprint $table) {
                $table->dropIndex('wd_wallet_payout_idx');
                $table->dropIndex('wd_status_payout_idx');
                $table->dropColumn('payout_date');
            });
        }

        if (Schema::hasColumn('payment_methods', 'wallet_types')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                $table->dropColumn('wallet_types');
            });
        }
    }
};
