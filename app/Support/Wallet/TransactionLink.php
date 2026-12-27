<?php

namespace App\Support\Wallet;

use App\Models\WalletTransaction;
use App\Services\FreshMarketService;

/**
 * ธุรกรรมกระเป๋า → หน้าแอดมินของเรื่องที่ทำให้เกิดรายการนั้น (คู่โอน คำขอถอน ออเดอร์)
 */
final class TransactionLink
{
    /**
     * @return array{label: string, url: string, icon: string}|null null = ไม่มีหน้าปลายทาง
     */
    public static function for(WalletTransaction $tx): ?array
    {
        if ($tx->related_wallet_id && $tx->relatedWallet) {
            return [
                'label' => ($tx->isIncoming() ? 'จาก ' : 'ถึง ').($tx->relatedWallet->user->name ?? 'กระเป๋า #'.$tx->related_wallet_id),
                'url' => route('admin.wallet.show', $tx->related_wallet_id),
                'icon' => 'fa-right-left',
            ];
        }

        if (! $tx->reference_id) {
            return null;
        }

        return match ($tx->reference_type) {
            'withdrawal_request', 'withdrawal_refund' => ['label' => 'คำขอถอน', 'url' => route('admin.withdrawals.show', $tx->reference_id), 'icon' => 'fa-money-bill-transfer'],
            'order', 'Order' => ['label' => 'ออเดอร์ #'.$tx->reference_id, 'url' => route('admin.ecommerce.orders.show', $tx->reference_id), 'icon' => 'fa-cart-shopping'],
            FreshMarketService::REF_PAYMENT, FreshMarketService::REF_REFUND => ['label' => 'ออเดอร์ตลาด #'.$tx->reference_id, 'url' => route('admin.fresh-market.orders.show', $tx->reference_id), 'icon' => 'fa-basket-shopping'],
            default => null,
        };
    }
}
