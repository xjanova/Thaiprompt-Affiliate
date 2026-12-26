<?php

namespace App\Services\Wallet;

use App\Models\Order;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;

/**
 * แพ็กเกจเติมกระเป๋าที่ซื้อผ่านออเดอร์ร้านค้า (หมวด wallet-topup — ปิดขายแล้ว 2026-12-19 เหลือเฉพาะออเดอร์เก่า)
 *
 * 🐛 แก้ 2026-12-22: เดิมบวกยอดกระเป๋าก่อน แล้วสร้างรายการด้วยประเภท 'topup' ที่ไม่มีใน enum
 *    → บันทึกประวัติไม่ได้ (error ถูกกลืน) และเรียกซ้ำได้ยอดซ้ำ
 */
class WalletTopupPackageService
{
    /** reference_type ของรายการเติมจากแพ็กเกจ (หนึ่งรายการต่อออเดอร์) */
    public const REFERENCE_TYPE = 'order_wallet_topup';

    public function __construct(protected WalletService $wallets) {}

    /**
     * เติมเงินตามแพ็กเกจในออเดอร์ที่จ่ายแล้ว (ทำซ้ำไม่เติมซ้ำ)
     */
    public function creditForOrder(Order $order): ?WalletTransaction
    {
        return DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->payment_status !== 'paid') {
                return null;
            }

            $items = $locked->items()->with('product.category')->get()
                ->filter(fn ($item) => $item->product && $item->product->is_virtual && $item->product->isWalletTopupProduct());
            if ($items->isEmpty()) {
                return null;
            }

            if ($existing = $this->query((int) $locked->id)->first()) {
                return $existing;
            }

            // เติมตามราคาที่ซื้อจริง และไม่เกินยอดที่ลูกค้าจ่ายทั้งออเดอร์ (ส่วนลดต้องไม่กลายเป็นเงินสด)
            $amount = round(min((float) $items->sum('total'), (float) $locked->total_amount), 2);
            if ($amount <= 0) {
                return null;
            }

            return $this->wallets->deposit(
                $this->wallets->getOrCreateWallet($locked->user),
                $amount,
                'เติมเงินจากแพ็กเกจ: '.mb_substr($items->pluck('product_name')->implode(', '), 0, 200).' · ออเดอร์ #'.$locked->order_number,
                self::REFERENCE_TYPE,
                (int) $locked->id,
                ['order_number' => $locked->order_number, 'payment_method' => $locked->payment_method],
                'deposit',
                true
            );
        });
    }

    /**
     * ยอดที่เติมเข้ากระเป๋าไปแล้วจากออเดอร์นี้ — ตอนคืนเงินต้องหักออก ไม่งั้นลูกค้าได้เงินสองรอบ
     */
    public function creditedAmount(Order $order): float
    {
        return round((float) $this->query((int) $order->id)->sum('amount'), 2);
    }

    private function query(int $orderId)
    {
        return WalletTransaction::where('reference_type', self::REFERENCE_TYPE)
            ->where('reference_id', $orderId)
            ->where('status', 'completed');
    }
}
