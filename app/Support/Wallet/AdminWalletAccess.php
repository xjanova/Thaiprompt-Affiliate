<?php

namespace App\Support\Wallet;

use App\Models\User;

/**
 * แอดมินคนนี้เปิดกระเป๋าเงินของสมาชิกในแอปแอดมินได้หรือไม่
 *
 * กติกาเดียวทุก endpoint ใต้ /api/admin/finance/wallets — ตรงกับความหมายของสิทธิ์ใน AdminPermissionCatalog
 * (super admin ผ่านเสมอใน hasPermission)
 */
final class AdminWalletAccess
{
    public const DENIED_MESSAGE = 'ต้องมีสิทธิ์ดูหรือจัดการกระเป๋าเงินจึงจะเปิดส่วนนี้ได้';

    public static function allows(?User $admin): bool
    {
        return $admin !== null
            && ($admin->hasPermission('view_all_wallets') || $admin->hasPermission('manage_wallets'));
    }
}
