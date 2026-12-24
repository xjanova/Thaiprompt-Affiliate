<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\PosClockRecord;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\PosStaffAssignment;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\Seller\ProductVariantService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ยกเลิกบิล / คืนเงินทั้งบิลของการขายหน้าร้าน
 *
 * 🧭 กติกา:
 *  - คืนได้ครั้งเดียว ทั้งบิลเท่านั้น (ล็อกแถวบิลก่อนเปลี่ยนสถานะ)
 *  - สต็อกคืนเฉพาะสินค้าที่ติดตามสต็อก · VAT ที่ร้านค้างถูกยกเลิกโดย hook ของ PosTransaction
 *  - บิลเงินสด: เงินออกจากลิ้นชักของ "กะที่เปิดอยู่" → ลงยอดคืนที่กะนั้น · กะที่ปิดไปแล้วไม่ถูกแก้
 *    ร้านที่จัดการเงินสด: ลิ้นชักต้องมีเงินพอ (กติกาเดียวกับหยิบเงินออก) ไม่งั้นยอดที่ควรมีติดลบ
 *  - บิลที่จ่ายแบบอื่น: ร้านคืนผ่านช่องทางเดิมเอง ไม่กระทบเงินในลิ้นชัก
 */
class PosRefundService
{
    public function __construct(private readonly ProductVariantService $variants) {}

    /**
     * กะที่เปิดอยู่ของร้านนี้ที่จ่ายเงินคืนได้ — กะของบิลเองมาก่อน แล้วเครื่องเดียวกัน แล้วกะของบัญชีที่กดคืน
     *
     * @return Collection<int, PosSession>
     */
    public function payableSessions(PosTransaction $transaction, User $user): Collection
    {
        return PosSession::open()
            ->whereIn('pos_device_id', PosDevice::withTrashed()->where('store_id', $transaction->store_id)->select('id'))
            ->with('posDevice')
            ->latest('opened_at')
            ->get()
            ->sortByDesc(fn (PosSession $session) => ($session->id === (int) $transaction->pos_session_id ? 4 : 0)
                + ($session->pos_device_id === (int) $transaction->pos_device_id ? 2 : 0)
                + ((int) $session->user_id === (int) $user->id ? 1 : 0))
            ->values();
    }

    /**
     * คืนเงินทั้งบิล
     *
     * @param  int|null  $sessionId  กะที่เลือกให้จ่ายเงินคืน (null = เลือกกะที่เหมาะที่สุดให้)
     *
     * @throws PosException
     */
    public function refund(PosTransaction $transaction, string $reason, User $user, ?PosStaffAssignment $staff = null, ?int $sessionId = null): PosTransaction
    {
        return DB::transaction(function () use ($transaction, $reason, $user, $staff, $sessionId) {
            // เลือกกะก่อนล็อก แล้วล็อกกะ → บิล ตามลำดับเดียวกับตอนขาย (กันล็อกชนกันเอง)
            $candidates = $this->payableSessions($transaction, $user);
            $session = $sessionId ? $candidates->firstWhere('id', $sessionId) : $candidates->first();

            if ($sessionId && ! $session) {
                throw new PosException(PosException::NO_OPEN_SESSION, 'กะที่เลือกปิดไปแล้ว กรุณาเลือกกะที่เปิดอยู่');
            }

            $session = $session ? PosSession::whereKey($session->id)->lockForUpdate()->first() : null;
            $locked = PosTransaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canBeRefunded()) {
                throw new PosException(PosException::NOT_REFUNDABLE, $locked->refunded_at
                    ? 'บิลนี้คืนเงินไปแล้วเมื่อ '.$locked->refunded_at->format('d/m/Y H:i').' น.'
                    : 'บิลนี้ยกเลิกไปแล้ว', 409);
            }

            $isCash = $locked->payment_method === 'cash';
            $total = (float) $locked->total_amount;

            if ($isCash && ! $session?->isOpen()) {
                throw new PosException(PosException::NO_OPEN_SESSION, 'บิลนี้จ่ายด้วยเงินสด กรุณาเปิดกะก่อน เพื่อให้เงินที่คืนลงยอดในลิ้นชัก');
            }

            if ($isCash) {
                $this->assertDrawerCovers($session, $total, (int) $locked->store_id);
                $session->increment('total_refunds');
                $session->increment('total_refund_amount', $total);
            }

            // hook ของโมเดลยกเลิกหนี้ VAT ของบิลนี้ในธุรกรรมเดียวกัน
            $locked->update([
                'status' => 'refunded',
                'payment_status' => 'refunded',
                'refund_reason' => $reason,
                'refunded_at' => now(),
                'approved_by' => $user->id,
                'refund_session_id' => $session?->isOpen() ? $session->id : null,
                'refund_staff_assignment_id' => $staff?->id,
            ]);

            $this->returnStock($locked);
            PosDevice::withTrashed()->find($locked->pos_device_id)?->decrementTransactionStats($total);
            $this->takeBackStaffStats($locked, $total, $isCash);

            return $locked;
        }, 3);
    }

    /**
     * เงินในลิ้นชักต้องพอจ่ายคืน — ร้านที่ปิดการจัดการเงินสดไม่ได้นับเงินในลิ้นชัก จึงไม่ตรวจ
     *
     * @throws PosException
     */
    private function assertDrawerCovers(PosSession $session, float $total, int $storeId): void
    {
        $expected = $session->expectedCash();
        if (round($total, 2) <= $expected || ! (PosSetting::where('store_id', $storeId)->first()?->require_cash_management ?? true)) {
            return;
        }

        throw new PosException(
            PosException::CASH_NOT_ENOUGH,
            'เงินในลิ้นชักตามระบบมี '.number_format($expected, 2).' บาท ไม่พอคืน '.number_format($total, 2).' บาท กรุณาบันทึก "ใส่เงินเข้า" ก่อนแล้วคืนเงินอีกครั้ง',
        );
    }

    /**
     * คืนสต็อกของสินค้าที่ติดตามสต็อก และเปิดขายสินค้าที่เคยหมดกลับมา
     */
    private function returnStock(PosTransaction $transaction): void
    {
        $quantities = $transaction->items()->whereNotNull('product_id')->get()
            ->groupBy('product_id')
            ->map(fn (Collection $items) => (int) $items->sum('quantity'));

        $products = Product::withTrashed()
            ->whereIn('id', $quantities->keys())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($products as $product) {
            if (! $product->track_inventory) {
                continue;
            }

            $product->increment('stock_quantity', $quantities[$product->id]);

            if ($product->stock_status === 'out_of_stock' && $product->stock_quantity > 0) {
                $product->update(['stock_status' => 'in_stock']);
            }
        }

        $this->variants->refreshParentsOf($quantities->keys());
    }

    /**
     * ถอนบิลนี้ออกจากยอดขายสะสมของพนักงานที่ขาย
     */
    private function takeBackStaffStats(PosTransaction $transaction, float $total, bool $isCash): void
    {
        $staffId = $transaction->pos_staff_assignment_id;
        if (! $staffId) {
            return;
        }

        $staff = PosStaffAssignment::withTrashed()->find($staffId);
        $staff?->decrement('total_transactions');
        $staff?->decrement('total_sales', $total);

        $record = PosClockRecord::forStaff($staffId)
            ->where('clock_in_at', '<=', $transaction->transaction_date)
            ->latest('clock_in_at')
            ->first();

        // บันทึกเวลาที่เริ่มเก็บยอดหลังบิลนี้ไม่มียอดให้ถอน — ไม่ให้ติดลบ
        if ($record && $record->transactions_count > 0 && $record->sales_amount >= $total) {
            $record->decrement('transactions_count');
            $record->decrement('sales_amount', $total);

            if ($isCash) {
                $record->decrement('cash_handled', $total);
            }
        }
    }
}
