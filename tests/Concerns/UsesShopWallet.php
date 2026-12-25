<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;

/**
 * ตัวช่วยเทสต์เรื่องกระเป๋าร้านค้า (แยกจากกระเป๋าส่วนตัว 2026-12-25)
 */
trait UsesShopWallet
{
    protected function shopBalance(User $user): float
    {
        return app(WalletService::class)->shopBalance((int) $user->id);
    }

    /** ตั้งยอดในกระเป๋าร้านค้า */
    protected function setShopBalance(User $user, float $balance): Wallet
    {
        $wallet = app(WalletService::class)->getOrCreateShopWallet($user);
        $wallet->forceFill(['balance' => $balance])->save();

        return $wallet;
    }
}
