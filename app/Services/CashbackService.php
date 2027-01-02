<?php

namespace App\Services;

use App\Models\CashbackSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Refunds\ShopRefundService;
use App\Support\BoardVisibility;
use App\Support\TransactionGuard;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CashbackService
{
    protected WalletService $walletService;

    public function __construct(WalletService $walletService)
    {
        $this->walletService = $walletService;
    }

    /**
     * Calculate total cashback for an order
     */
    public function calculateOrderCashback(Order $order): float
    {
        $totalCashback = 0;

        foreach ($order->items as $item) {
            $itemCashback = $this->calculateItemCashback($item);
            $totalCashback += $itemCashback;
        }

        return round($totalCashback, 2);
    }

    /**
     * คำนวณ cashback สำหรับ order item เดี่ยว
     *
     * @param  OrderItem  $item  รายการสินค้าในออเดอร์
     * @return float จำนวน cashback ที่คำนวณได้
     */
    public function calculateItemCashback(OrderItem $item): float
    {
        $product = $item->product;
        if (! $product) {
            // สินค้าถูกลบไปแล้ว → ไม่มีโปรเงินคืนให้อ้างอิง
            return 0;
        }
        // ⚠️ แก้ไข: ใช้ unit_price แทน price (OrderItem ไม่มี field price)
        // 🎟️ ฐานคิดเงินคืน = ยอดที่ลูกค้าจ่ายจริงของบรรทัดนี้ (ราคา × จำนวน − ส่วนลดคูปองร้าน)
        //    เดิมคิดจากราคาเต็ม → แพลตฟอร์มจ่ายเงินคืนบนส่วนที่ลูกค้าไม่ได้จ่าย (บรรทัดที่ไม่มีส่วนลดได้เท่าเดิม)
        //    ร้านจด VAT ราคารวม VAT แล้ว → ถอด VAT ก่อน (VAT เป็นเงินนำส่งสรรพากร ไม่ใช่ยอดซื้อ)
        $itemTotal = max(0.0, round(
            (float) $item->unit_price * (int) $item->quantity - (float) ($item->discount_amount ?? 0),
            2
        ));
        $itemTotal = $item->order?->withoutVat($itemTotal) ?? $itemTotal;

        // Check for product-specific cashback first
        $productSetting = CashbackSetting::getProductSetting($product->id);

        if ($productSetting && $productSetting->qualifiesForCashback($itemTotal)) {
            return $productSetting->calculateCashback($itemTotal);
        }

        // Fall back to global cashback
        $globalSetting = CashbackSetting::getGlobalSetting();

        if ($globalSetting && $globalSetting->qualifiesForCashback($itemTotal)) {
            return $globalSetting->calculateCashback($itemTotal);
        }

        return 0;
    }

    /**
     * Calculate cashback for a product (for preview purposes)
     * Returns both the cashback amount and setting info
     */
    public function calculateProductCashback($product, float $price, int $quantity = 1): array
    {
        // ฐานเดียวกับตอนจ่ายเงินคืนจริง: ราคาที่ลูกค้าเห็นของร้านจด VAT รวม VAT แล้ว → ถอดออกก่อน
        $engine = app(\App\Services\Pricing\PricingEngine::class);
        $itemTotal = round($price * $quantity, 2);
        $itemTotal = round($itemTotal - $engine->vatInPrice($itemTotal, $engine->productVatRate($product)), 2);

        // Check for product-specific cashback first
        $productSetting = CashbackSetting::getProductSetting($product->id);

        if ($productSetting && $productSetting->qualifiesForCashback($itemTotal)) {
            return [
                'cashback' => $productSetting->calculateCashback($itemTotal),
                'setting' => $productSetting,
                'type' => 'product',
            ];
        }

        // Fall back to global cashback
        $globalSetting = CashbackSetting::getGlobalSetting();

        if ($globalSetting && $globalSetting->qualifiesForCashback($itemTotal)) {
            return [
                'cashback' => $globalSetting->calculateCashback($itemTotal),
                'setting' => $globalSetting,
                'type' => 'global',
            ];
        }

        return [
            'cashback' => 0,
            'setting' => null,
            'type' => null,
        ];
    }

    /**
     * Process cashback for an order
     * Should be called when payment is completed (not for COD until admin approves)
     */
    /**
     * ไรเดอร์รอบ 2: ออเดอร์เงินพักที่ยังส่งมอบไม่สำเร็จ (ยังไม่ delivered/completed) → ห้ามจ่ายเงินคืน
     */
    public static function waitsForHandover(Order $order): bool
    {
        return (bool) $order->settlement_deferred
            && ! in_array($order->status, ['delivered', 'completed'], true);
    }

    public function processOrderCashback(Order $order): ?WalletTransaction
    {
        // Check if already processed
        if ($order->cashback_processed) {
            Log::info('Cashback already processed for order', ['order_id' => $order->id]);

            return null;
        }

        // 💵 เงินสดที่ร้าน: ระบบไม่เคยถือเงิน จึงไม่มีเงินคืน
        if ($order->isCashAtShop()) {
            return null;
        }

        // Check if payment is completed
        if ($order->payment_status !== 'paid') {
            Log::info('Order not paid yet, skipping cashback', ['order_id' => $order->id]);

            return null;
        }

        // เก็บเงินปลายทาง: จ่ายเงินคืนหลังของถึงมือผู้ซื้อแล้ว (delivered หรือ completed)
        // 🐛 (2026-12-17) เดิมรับเฉพาะ delivered — ไรเดอร์นำส่งเงิน COD ช้า (ยอดวอลเลตไม่พอ) แล้วผู้ซื้อกด
        //    "ได้รับสินค้า" ไปก่อน (completed) → พอเงินเข้า (paid) ด่านนี้ข้ามเงินคืนถาวร ไม่มีใครลองใหม่
        if ($order->payment_method === 'cod' && ! in_array($order->status, ['delivered', 'completed'], true)) {
            Log::info('COD order not delivered yet, skipping cashback', ['order_id' => $order->id]);

            return null;
        }

        // ไรเดอร์รอบ 2: ออเดอร์เงินพัก (ส่งด้วยไรเดอร์) จ่ายเงินคืนหลังส่งมอบสำเร็จเท่านั้น
        if (self::waitsForHandover($order)) {
            Log::info('Deferred settlement order not delivered yet, skipping cashback', ['order_id' => $order->id]);

            return null;
        }

        try {
            return DB::transaction(function () use ($order) {
                // 🔒 (2026-09-25) lock แถวออเดอร์แล้วตรวจซ้ำ — observer, checkout, job อาจเรียกพร้อมกัน
                //    เดิมเช็ค cashback_processed นอก lock → จ่ายเงินคืนซ้ำได้
                $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                if (! $locked || $locked->cashback_processed || $locked->payment_status !== 'paid' || self::waitsForHandover($locked)) {
                    return null;
                }
                $order->setRawAttributes($locked->getAttributes(), true);

                // Calculate cashback
                // คืนเงินบางรายการไปแล้ว → แคชแบ็คเฉพาะส่วนที่ลูกค้ายังถือของอยู่
                $cashbackAmount = round($this->calculateOrderCashback($order)
                    * app(\App\Services\Refunds\ShopRefundService::class)->keptGoodsRatio($order), 2);

                if ($cashbackAmount <= 0) {
                    Log::info('No cashback applicable for order', ['order_id' => $order->id]);

                    // Mark as processed even if no cashback
                    // ใช้ withoutEvents() ป้องกัน OrderObserver ถูกเรียกซ้ำ (infinite recursion)
                    Order::withoutEvents(function () use ($order) {
                        $order->update([
                            'cashback_amount' => 0,
                            'cashback_processed' => true,
                            'cashback_processed_at' => now(),
                        ]);
                    });

                    return null;
                }

                // Get or create user's wallet
                $wallet = $this->walletService->getOrCreateWallet($order->user);

                // Add cashback to wallet
                $transaction = $this->walletService->deposit(
                    $wallet,
                    $cashbackAmount,
                    "Cash Back จากคำสั่งซื้อ #{$order->order_number}",
                    'cashback',
                    $order->id,
                    [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'type' => 'order_cashback',
                    ]
                );

                // 💸 (2026-09-25) audit G15: เงินคืนเป็นโปรของแพลตฟอร์ม → บันทึกเป็นรายจ่ายของแพลตฟอร์ม
                //    (หักจากกระเป๋า fee ถ้ามีเงินพอ ไม่พอ = บันทึกค้างจ่าย) ไม่ใช่เงินที่เกิดขึ้นเองจากอากาศ
                app(PlatformExpenseService::class)->recordPromoExpense(
                    'fee',
                    $cashbackAmount,
                    'cashback_expense',
                    'Order',
                    (int) $order->id,
                    "เงินคืนลูกค้า (Cash Back) ออเดอร์ #{$order->order_number}",
                    ['order_number' => $order->order_number, 'wallet_transaction_id' => $transaction->id],
                    (int) $order->user_id
                );

                // Update order cashback status
                // ใช้ withoutEvents() ป้องกัน OrderObserver ถูกเรียกซ้ำ (infinite recursion)
                Order::withoutEvents(function () use ($order, $cashbackAmount) {
                    $order->update([
                        'cashback_amount' => $cashbackAmount,
                        'cashback_processed' => true,
                        'cashback_processed_at' => now(),
                    ]);
                });

                Log::info('Cashback processed successfully', [
                    'order_id' => $order->id,
                    'cashback_amount' => $cashbackAmount,
                    'transaction_id' => $transaction->id,
                ]);

                return $transaction;
            }, TransactionGuard::ATTEMPTS);
        } catch (Exception $e) {
            Log::error('Failed to process cashback', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Process COD order cashback after admin approval
     */
    public function processCodOrderCashback(Order $order): ?WalletTransaction
    {
        // Verify it's a COD order
        if ($order->payment_method !== 'cod') {
            throw new Exception('This is not a COD order');
        }

        // Mark as delivered if not already
        if ($order->status !== 'delivered') {
            $order->markAsDelivered();
        }

        // Process cashback
        return $this->processOrderCashback($order);
    }

    /**
     * Get cashback preview for an order (before checkout)
     */
    public function getCashbackPreview($cartItems, float $orderTotal = 0): array
    {
        $breakdown = [];
        $totalCashback = 0;

        foreach ($cartItems as $cartItem) {
            $product = $cartItem->product;
            $quantity = $cartItem->quantity;
            $itemTotal = $product->price * $quantity;

            // Calculate cashback for this item
            $cashbackInfo = $this->calculateProductCashback($product, $product->price, $quantity);

            if ($cashbackInfo['cashback'] > 0) {
                $breakdown[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'item_total' => $itemTotal,
                    'cashback' => $cashbackInfo['cashback'],
                    'type' => $cashbackInfo['type'],
                    'setting' => $cashbackInfo['setting'],
                ];

                $totalCashback += $cashbackInfo['cashback'];
            }
        }

        return [
            'breakdown' => $breakdown,
            'total_cashback' => round($totalCashback, 2),
            'formatted_total' => '฿'.number_format($totalCashback, 2),
        ];
    }

    /**
     * Get cashback statistics for admin
     */
    public function getCashbackStatistics(?\DateTime $startDate = null, ?\DateTime $endDate = null): array
    {
        $query = WalletTransaction::where('reference_type', 'cashback');

        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        $totalCashback = $query->sum('amount');
        // ส่วนที่ดึงกลับเมื่อคืนเงินออเดอร์ ลงวันที่ตามวันที่ดึง
        $clawedBack = abs((float) WalletTransaction::whereIn('reference_type', ['OrderCashbackClawback', ShopRefundService::REF_CASHBACK_CLAWBACK])
            ->when($startDate, fn ($q) => $q->where('created_at', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->where('created_at', '<=', $endDate))->sum('amount'));
        $totalTransactions = $query->count();
        $averageCashback = $totalTransactions > 0 ? $totalCashback / $totalTransactions : 0;

        // แนวโน้มรายเดือน และผู้ใช้ที่ได้รับสูงสุด (หน้าสถิติอ่านคีย์เหล่านี้ แต่เดิมไม่เคยส่งไป)
        $monthlyTrend = (clone $query)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count, SUM(amount) as total")
            ->groupBy('month')
            ->orderByDesc('month')
            ->limit(12)
            ->get()
            ->mapWithKeys(fn ($row) => [$row->month => [
                'count' => (int) $row->count,
                'total' => (float) $row->total,
                'average' => $row->count > 0 ? $row->total / $row->count : 0,
            ]])
            ->all();

        $topUsers = BoardVisibility::exclude(clone $query)
            ->with('user:id,name,email')
            ->selectRaw('user_id, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->user?->name,
                'email' => $row->user?->email,
                'count' => (int) $row->count,
                'total' => (float) $row->total,
            ])
            ->values()
            ->all();

        return [
            'total_cashback' => $totalCashback,
            'clawed_back' => round($clawedBack, 2),
            'net_cashback' => round($totalCashback - $clawedBack, 2),
            'total_transactions' => $totalTransactions,
            'total_orders' => (clone $query)->distinct()->count('reference_id'),
            'active_settings' => CashbackSetting::where('is_active', true)->count(),
            'average_cashback' => round($averageCashback, 2),
            'monthly_trend' => $monthlyTrend,
            'top_users' => $topUsers,
            'formatted_total' => '฿'.number_format($totalCashback, 2),
            'formatted_average' => '฿'.number_format($averageCashback, 2),
        ];
    }
}
