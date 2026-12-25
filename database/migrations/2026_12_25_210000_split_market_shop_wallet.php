<?php

use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * แยกกระเป๋าร้านตลาดไทยพร้อมออกจากกระเป๋าร้าน e-commerce (เจ้าของสั่ง 2026-12-25)
     *
     * ย้ายเฉพาะยอดที่ระบบพิสูจน์ได้ว่ามาจากการขายในตลาด มีรายการเข้า-ออกให้ตรวจ ยอดรวมของสมาชิกเท่าเดิม
     */
    public function up(): void
    {
        $userIds = DB::table('wallets')->where('type', 'shop')->where('balance', '>', 0)->whereNull('deleted_at')->distinct()->pluck('user_id');

        foreach ($userIds as $userId) {
            try {
                $user = User::withTrashed()->find($userId);
                $moved = $user ? app(WalletService::class)->splitMarketMoney($user) : 0.0;
                if ($moved > 0) {
                    Log::info('Market wallet split', ['user_id' => $userId, 'amount' => $moved]);
                }
            } catch (\Throwable $e) {
                // ย้ายคนนี้ไม่ได้ = เงินอยู่ใบเดิม (เจ้าของย้ายเองได้จากหน้ากระเป๋า) ไม่หยุดการอัปเดตทั้งระบบ
                Log::error('Market wallet split failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * ไม่ย้ายกลับ: เงินอยู่ในกระเป๋าของเจ้าของคนเดิม และอาจถูกใช้ไปแล้ว
     */
    public function down(): void {}
};
