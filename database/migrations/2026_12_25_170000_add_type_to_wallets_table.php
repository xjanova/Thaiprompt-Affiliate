<?php

use App\Services\Wallet\WalletIncomeSource;
use App\Services\WalletService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * แยกกระเป๋าร้านค้าออกจากกระเป๋าส่วนตัว (เจ้าของสั่ง 2026-12-25)
     *
     * - กระเป๋าเดิมทุกใบ = กระเป๋าส่วนตัว
     * - ยอดขายร้านที่ยังค้างอยู่ในกระเป๋าเดิม ย้ายไปกระเป๋าร้านของเจ้าของคนเดียวกัน (มีรายการเข้า-ออกให้ตรวจ ทำซ้ำไม่ย้ายซ้ำ)
     */
    public function up(): void
    {
        if (! Schema::hasColumn('wallets', 'type')) {
            Schema::table('wallets', function (Blueprint $table) {
                $table->string('type', 20)->default('personal')->after('user_id');
                $table->index(['user_id', 'type'], 'wallets_user_type_idx');
            });
        }

        $userIds = DB::table('wallet_transactions')
            ->whereIn('reference_type', ['EarningsLedger', 'fresh_market_payout', 'pos_vat_refund'])
            ->where('status', 'completed')
            ->distinct()
            ->pluck('user_id');

        foreach ($userIds as $userId) {
            try {
                $user = \App\Models\User::withTrashed()->find($userId);
                $moved = $user ? app(WalletService::class)->splitShopMoney($user) : 0.0;
                if ($moved > 0) {
                    Log::info('Shop wallet split', ['user_id' => $userId, 'amount' => $moved, 'reference' => WalletIncomeSource::OWN_TRANSFER]);
                }
            } catch (\Throwable $e) {
                // ย้ายคนนี้ไม่ได้ = เงินอยู่กระเป๋าส่วนตัวเหมือนเดิม (เจ้าของย้ายเองได้) ไม่หยุดการอัปเดตทั้งระบบ
                Log::error('Shop wallet split failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * ลบคอลัมน์ได้เฉพาะเมื่อยังไม่มีกระเป๋าร้าน (ไม่งั้นสมาชิกหนึ่งคนจะมีกระเป๋าปนกันสองใบ)
     */
    public function down(): void
    {
        if (! Schema::hasColumn('wallets', 'type') || DB::table('wallets')->where('type', 'shop')->exists()) {
            return;
        }

        Schema::table('wallets', function (Blueprint $table) {
            $table->index('user_id', 'wallets_user_id_index_tmp');
        });
        Schema::table('wallets', function (Blueprint $table) {
            $table->dropIndex('wallets_user_type_idx');
            $table->dropColumn('type');
            $table->dropIndex('wallets_user_id_index_tmp');
        });
    }
};
