<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\CashbackService;
use App\Services\OrderDistributionService;
use App\Services\SellerPayoutService;
use App\Services\WalletService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * OrderObserver — ผูกเงินของออเดอร์กับสถานะออเดอร์
 *
 * - payment_status เปลี่ยนเป็น 'paid' (ได้รับเงินจริงแล้ว ทั้งโอน/wallet/COD ที่เก็บเงินแล้ว)
 *   → จ่ายเงินคืนลูกค้า (cashback) + แบ่งเงินผู้ขาย/แพลตฟอร์ม (OrderDistributionService)
 * - status เปลี่ยนเป็น delivered/completed
 *   → เริ่มนับวันพักเงินของผู้ขาย (รายได้โอนเข้ากระเป๋าหลังส่งของถึง + holding days)
 *   → ถ้าจ่ายแล้วแต่ยังไม่ถูกแบ่ง (เช่น COD ที่บันทึกรับเงินก่อน) แบ่งเงินตอนนี้
 *   → COD ที่ส่งถึงแต่ยังไม่บันทึกรับเงิน (payment_status ยังไม่ใช่ paid) จะยังไม่แบ่งเงิน
 *     (สถานะส่งถึง ≠ หลักฐานว่าเก็บเงินได้) รอผู้เก็บเงิน (ไรเดอร์/แอดมิน) บันทึก payment_status = paid
 *
 * ทุกขั้นกันทำซ้ำอยู่ใน service แล้ว (lock แถวออเดอร์) — observer จับ \Throwable เพื่อไม่ให้การอัปเดต
 * สถานะออเดอร์ล้มเพราะงานเงิน (cron orders:process-distribution จะเก็บตกให้)
 * ยกเว้นการชนล็อกกลาง transaction ของผู้เรียก: งานก่อนหน้าถูกย้อนหมดแล้ว ต้องโยนต่อให้เริ่มใหม่ทั้งก้อน
 */
class OrderObserver
{
    protected CashbackService $cashbackService;

    protected OrderDistributionService $distributionService;

    protected SellerPayoutService $payoutService;

    public function __construct()
    {
        $this->cashbackService = new CashbackService(new WalletService);
        $this->distributionService = new OrderDistributionService;
        $this->payoutService = new SellerPayoutService;
    }

    /**
     * ⚠️ ห้ามใส่ handler 'created' เพื่อจับออเดอร์ที่สร้างเป็น paid
     * เพราะ event ยิงกลาง DB transaction ก่อน OrderItems ถูกสร้าง
     * flow ที่สร้างออเดอร์เป็น paid (เช่น wallet checkout) ต้องเรียก OrderDistributionService เองหลัง commit
     */
    public function updated(Order $order): void
    {
        // 🔴 ไลฟ์สด (2026-12-17): ออเดอร์ถูกยกเลิก/คืนเงิน → คืนโควตาราคาไลฟ์ (ล้ม = log ไม่ขวางการยกเลิก)
        if ($order->wasChanged('status') && in_array($order->status, ['cancelled', 'refunded'], true)) {
            try {
                app(\App\Services\Live\LiveOfferService::class)->releaseOrder($order);
            } catch (\Throwable $e) {
                // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
                TransactionGuard::rethrowIfAborted($e);

                Log::error('Failed to release live quota', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        // 📦 ส่งของด่วน: ออเดอร์จบด้วยการยกเลิก/คืนเงินจากทางไหนก็ตาม → ปิดงานเรียกคนส่งที่ยังค้าง คืนค่าเรียก
        //    (Order::cancel ปิดให้แล้วในธุรกรรมเดียวกัน — ตรงนี้เก็บทางอื่น เช่น แอดมินคืนเงิน)
        if ($order->isExpressDelivery() && $order->wasChanged('status') && in_array($order->status, ['cancelled', 'refunded'], true)) {
            DB::afterCommit(function () use ($order) {
                try {
                    app(\App\Services\Shop\ExpressDeliveryService::class)->cancelForOrder($order, 'system');
                } catch (\Throwable $e) {
                    Log::error('Express delivery: close courier call failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });
        }

        $becamePaid = $order->wasChanged('payment_status') && $order->payment_status === 'paid';
        $this->syncSourcingPurchases($order, $becamePaid);
        $becameDelivered = $order->wasChanged('status')
            && in_array($order->status, SellerPayoutService::DELIVERED_STATUSES, true);

        // ไรเดอร์รอบ 2: ออเดอร์ส่งด้วยไรเดอร์ = เงินพัก (settlement_deferred) — ไม่แบ่งเงินร้าน/ไม่จ่ายเงินคืน/ไม่จ่ายค่าแนะนำ
        // ตอนจ่ายเงิน รอจนส่งมอบสำเร็จ (ออเดอร์เป็น delivered) แล้วจึงแบ่ง + ปล่อยเงินร้านทันทีไม่ต้องพัก
        $deferred = (bool) $order->settlement_deferred;
        $deliveredNow = in_array($order->status, SellerPayoutService::DELIVERED_STATUSES, true);

        if ($becamePaid) {
            if ($deferred && ! $deliveredNow) {
                Log::info('Deferred settlement order paid, distribution waits for handover', ['order_id' => $order->id]);
            } else {
                $this->processCashback($order);
                $this->processOrderDistribution($order);
            }
        }

        if ($becameDelivered) {
            if ($order->payment_status === 'paid') {
                // COD: เงินคืนลูกค้าจ่ายหลังส่งถึง (CashbackService ข้าม COD ที่ยังไม่ delivered)
                // เงินพัก: ส่งมอบสำเร็จแล้ว → จ่ายเงินคืนตอนนี้ (idempotent)
                if ($order->payment_method === 'cod' || $deferred) {
                    $this->processCashback($order);
                }

                if (! $becamePaid) {
                    $this->processOrderDistribution($order);
                }
            } elseif ($order->payment_method === 'cod') {
                Log::info('COD order delivered but payment not recorded yet, distribution waits', [
                    'order_id' => $order->id,
                    'payment_status' => $order->payment_status,
                ]);
            }

            $this->startHoldingClock($order);

            if ($deferred && $order->payment_status === 'paid') {
                $this->releaseDeferredEarnings($order);
            }

            // 📦 ส่งของด่วน: ผู้ซื้อยืนยันว่าได้ของ → ปล่อยเงินร้านหลัง commit (ล้ม = earnings:release-pending เก็บตก)
            if ($order->isExpressDelivery() && $order->status === 'completed' && $order->payment_status === 'paid') {
                DB::afterCommit(fn () => $this->releaseExpressEarnings($order));
            }
        } elseif ($order->wasChanged('status') && $order->status === 'shipped' && $order->payment_status === 'paid') {
            // ส่งพัสดุแล้ว: ตั้งวันที่คาดว่าจะปล่อยเงิน (ถ้าลูกค้าไม่กดยืนยันรับของภายในกำหนด)
            $this->startHoldingClock($order);
        }

        // แบ่ง GP (แพลตฟอร์ม/CEO/ฝ่ายบริหาร/ค่าบริหารสายงาน) เมื่อออเดอร์สำเร็จและชำระแล้ว — หลังแบ่งเงินออเดอร์
        // COD ส่งด้วยไรเดอร์: จ่ายเงินหลังส่งของ → จับตอน becamePaid ด้วย · ล้ม = log แล้วให้ cron gp:split-pending ตามเก็บ
        if (($becamePaid || $becameDelivered) && $deliveredNow && $order->payment_status === 'paid') {
            // 🔒 (2026-12-22) แบ่งหลัง commit เท่านั้น: เดิมแบ่งซ้อนใน transaction ของงานอื่น (งานไรเดอร์/ส่งมอบ)
            //    ชนล็อกครั้งเดียว = จ่ายส่วนแบ่งครึ่งเดียวแบบแก้คืนไม่ได้ · ถูกย้อน = ไม่แบ่ง
            DB::afterCommit(fn () => $this->processGpSplit($order));
        }
    }

    /**
     * ของที่ต้องสั่งต่อจากแพลตฟอร์มอื่น: จ่ายแล้ว → เข้าคิวสั่งซื้อ · ยกเลิก/คืนเงิน → ถอนออกจากคิว
     *
     * ทำหลัง commit และล้มได้โดยไม่กระทบออเดอร์ (sourcing:plan ตามเก็บออเดอร์ที่หลุดทุก 10 นาที)
     */
    protected function syncSourcingPurchases(Order $order, bool $becamePaid): void
    {
        $cancelled = in_array($order->status, ['cancelled', 'refunded'], true)
            && ($order->wasChanged('status') || $order->wasChanged('payment_status'));
        if (! $becamePaid && ! $cancelled) {
            return;
        }

        DB::afterCommit(function () use ($order, $cancelled) {
            try {
                $purchases = app(\App\Services\Sourcing\SourcingPurchases::class);
                $cancelled ? $purchases->orderCancelled($order) : $purchases->createForOrder($order);
            } catch (\Throwable $e) {
                Log::error('Sourcing: อัปเดตคิวสั่งซื้อไม่สำเร็จ', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        });
    }

    /**
     * แบ่ง GP ของออเดอร์ที่ส่งสำเร็จ (idempotent ใน service)
     */
    protected function processGpSplit(Order $order): void
    {
        try {
            $result = app(\App\Services\GpSplitService::class)->splitOrder($order);

            if (($result['status'] ?? '') === 'split') {
                Log::info('GP split processed (observer)', ['order_id' => $order->id, 'gp' => $result['gp'] ?? null]);
            }
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::error('Failed to split GP', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function processCashback(Order $order): void
    {
        try {
            $transaction = $this->cashbackService->processOrderCashback($order);
            if ($transaction) {
                Log::info('Cashback processed for order', [
                    'order_id' => $order->id,
                    'cashback_amount' => $transaction->amount,
                ]);
            }
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::error('Failed to process cashback', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * แบ่งเงินออเดอร์ (idempotent ใน service)
     */
    protected function processOrderDistribution(Order $order): void
    {
        try {
            if ($this->distributionService->isOrderDistributed($order)) {
                return;
            }

            $result = $this->distributionService->processOrderDistribution($order);

            Log::info('Order distribution processed (observer)', [
                'order_id' => $order->id,
                'skipped' => $result['skipped'] ?? false,
                'reason' => $result['reason'] ?? null,
                'distributions_count' => count($result['distributions'] ?? []),
            ]);
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::error('Failed to process order distribution', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * เงินพักของออเดอร์ส่งด้วยไรเดอร์: ส่งมอบสำเร็จแล้ว → ปล่อยรายได้ร้านเข้ากระเป๋าทันที (ไม่พัก holding days)
     * ล้มเหลว → earnings:release-pending เก็บตก (SellerPayoutService::eligibleQuery รู้จักออเดอร์เงินพัก)
     */
    protected function releaseDeferredEarnings(Order $order): void
    {
        try {
            $this->payoutService->releaseDeferredOrder($order);
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::warning('Failed to release deferred seller earnings', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function releaseExpressEarnings(Order $order): void
    {
        try {
            $this->payoutService->releaseExpressOrder($order);
        } catch (\Throwable $e) {
            TransactionGuard::rethrowIfAborted($e);

            Log::warning('Failed to release express order earnings', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    protected function startHoldingClock(Order $order): void
    {
        try {
            $this->payoutService->startHoldingClock($order);
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::warning('Failed to start seller holding clock', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
