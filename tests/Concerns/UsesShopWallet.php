<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;

/**
 * ตัวช่วยเทสต์เรื่องกระเป๋าร้าน e-commerce และร้านตลาดไทยพร้อม (แยกจากกระเป๋าส่วนตัว 2026-12-25)
 */
trait UsesShopWallet
{
    protected function shopBalance(User $user): float
    {
        return app(WalletService::class)->shopBalance((int) $user->id);
    }

    /** ตั้งยอดในกระเป๋าร้าน e-commerce */
    protected function setShopBalance(User $user, float $balance): Wallet
    {
        $wallet = app(WalletService::class)->getOrCreateShopWallet($user);
        $wallet->forceFill(['balance' => $balance])->save();

        return $wallet;
    }

    protected function marketBalance(User $user): float
    {
        return app(WalletService::class)->marketBalance((int) $user->id);
    }

    /** ตั้งยอดในกระเป๋าร้านตลาดไทยพร้อม */
    protected function setMarketBalance(User $user, float $balance): Wallet
    {
        $wallet = app(WalletService::class)->getOrCreateMarketWallet($user);
        $wallet->forceFill(['balance' => $balance])->save();

        return $wallet;
    }

    protected function riderBalance(User $user): float
    {
        return round((float) Wallet::where('user_id', $user->id)->where('type', Wallet::TYPE_RIDER)->value('balance'), 2);
    }

    /** ตั้งยอดในกระเป๋าไรเดอร์ */
    protected function setRiderBalance(User $user, float $balance): Wallet
    {
        $wallet = app(WalletService::class)->getOrCreateRiderWallet($user);
        $wallet->forceFill(['balance' => $balance])->save();

        return $wallet;
    }
}
