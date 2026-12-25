<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosSetting;
use App\Models\PosStaffAssignment;
use App\Models\PosTransaction;
use App\Models\PosTransactionItem;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Seller\ProductVariantService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * บันทึกการขายหน้าร้าน — ใช้ร่วมกันทั้งหน้าขายของผู้ขาย (/seller/pos/terminal) และหน้าแคชเชียร์ (/pos/cashier)
 *
 * 🧭 กติกา:
 *  - ราคา = ราคาร้านจากฐานข้อมูลเท่านั้น (ไม่เชื่อราคาที่หน้าจอส่งมา) · VAT รวมในราคาแล้ว ไม่บวกเพิ่ม
 *  - ส่วนลดต้องไม่เกินที่ร้านตั้งไว้ (allow_discounts / max_discount_percentage) · เงินที่รับต้องไม่น้อยกว่ายอด
 *  - ยอดที่หน้าจอแสดงไม่ตรงกับยอดจริง (ราคาเปลี่ยนระหว่างขาย) → ไม่บันทึก ส่งราคาใหม่กลับไปให้หน้าจอแสดง
 *  - client_sale_id เดิมส่งมาซ้ำ (เน็ตหลุดแล้วกดใหม่) → คืนบิลเดิม ไม่ขายซ้ำ
 *  - ขายได้เฉพาะกะที่ยังเปิดอยู่ (ล็อกแถวกะไว้ ปิดกะพร้อมกันไม่ได้)
 *  - สินค้าที่มีตัวเลือก (สี/ขนาด) ขายที่ตัวเลือกเท่านั้น — ราคาและสต็อกจริงอยู่ที่ตัวเลือก
 *  - คิดเงินเป็นสตางค์ (จำนวนเต็ม) ปัดแบบเดียวกับหน้าจอ: floor(x + 0.5)
 */
class PosSaleService
{
    public function __construct(
        private readonly PosPlatformVatService $vat,
        private readonly PosReceiptNumberService $receipts,
        private readonly PosStaffClockService $clock,
        private readonly ProductVariantService $variants,
    ) {}

    /**
     * บันทึกบิลขาย
     *
     * @param  array{
     *     items: array<int, array{product_id: int|string, quantity: int|string, discount_amount?: float|null, discount_percentage?: float|null}>,
     *     discount_amount?: float|null,
     *     discount_percentage?: float|null,
     *     expected_total?: float|null,
     *     payment_method: string,
     *     amount_paid: float,
     *     customer_name?: string|null,
     *     customer_phone?: string|null,
     *     notes?: string|null,
     *     client_sale_id?: string|null
     * }  $sale
     * @param  bool  $anySession  แอดมินขายลงกะที่บัญชีอื่นเปิดไว้ได้
     * @return array{transaction: PosTransaction, duplicate: bool}
     *
     * @throws PosException
     */
    public function sell(PosDevice $device, PosSession $session, User $cashier, ?PosStaffAssignment $staff, array $sale, bool $anySession = false): array
    {
        $clientSaleId = $sale['client_sale_id'] ?? null;

        // ตรวจบิลเดิมก่อนอย่างอื่น — คำขอแรกบันทึกไปแล้ว ราคาอาจเปลี่ยนหรือกะอาจปิดไปแล้วก็ต้องได้บิลเดิม
        if ($existing = $this->existingSale($device->store_id, $clientSaleId)) {
            return ['transaction' => $existing, 'duplicate' => true];
        }

        // กติกาเดียวกับหลังบ้านร้าน (EnsureHasVendorStore) — หน้าแคชเชียร์ไม่ได้ผ่าน middleware นั้น
        if (VendorStore::find($device->store_id)?->isBlockedFromSelling()) {
            throw new PosException(PosException::STORE_SUSPENDED, 'ร้านนี้ถูกระงับการขาย กรุณาติดต่อเจ้าหน้าที่', 403);
        }

        $this->receipts->prepare($device->store_id);

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(
                    fn () => $this->record($device, $session, $cashier, $staff, $sale, $anySession),
                    3, // ล็อกชนกันกับเครื่องอื่น → ลองใหม่
                );
            } catch (UniqueConstraintViolationException $e) {
                if ($existing = $this->existingSale($device->store_id, $clientSaleId)) {
                    return ['transaction' => $existing, 'duplicate' => true];
                }

                if ($attempt >= 2) {
                    throw $e;
                }

                $this->receipts->resync($device->store_id);
            }
        }
    }

    /**
     * ข้อความเมื่อบิลเดิมถูกส่งมาซ้ำ — บอกวิธีจ่ายและยอดที่บันทึกไว้จริง เผื่อคนขายเปลี่ยนวิธีจ่ายตอนส่งใหม่
     */
    public function duplicateMessage(PosTransaction $transaction): string
    {
        return sprintf(
            'บิลนี้บันทึกไว้แล้ว ใบเสร็จ %s %s ฿%s ไม่ได้บันทึกซ้ำ',
            $transaction->receipt_number,
            PosTransaction::paymentLabel($transaction->payment_method),
            number_format((float) $transaction->total_amount, 2),
        );
    }

    /**
     * คำนวณบิลจากราคาร้านในฐานข้อมูล (แหล่งความจริงของยอดเงิน)
     *
     * @param  Collection<int, Product>  $products  สินค้าของร้านนี้ คีย์ = id
     * @param  array<string, mixed>  $sale
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float, discount_total: float, service_charge: float, total: float, vat: float, vat_rate: float}
     *
     * @throws PosException
     */
    public function quote(int $storeId, Collection $products, array $sale): array
    {
        $settings = PosSetting::where('store_id', $storeId)->first();
        $lines = [];
        $subtotal = 0;
        $discount = 0;

        foreach ($sale['items'] as $item) {
            $product = $products->get((int) $item['product_id']);
            if (! $product) {
                throw new PosException(PosException::NOT_YOUR_STORE, 'มีอุปกรณ์หรือสินค้าที่ไม่ใช่ของร้านคุณในรายการขาย', 403);
            }

            if ($product->hasVariantOptions()) {
                throw new PosException(PosException::OPTION_REQUIRED, "{$product->name} มีตัวเลือก กรุณาเลือกตัวเลือกสินค้า (สี/ขนาด)");
            }

            $quantity = (int) $item['quantity'];
            $unit = $this->satang($this->vat->unitPrice($product));
            $lineSubtotal = $unit * $quantity;
            $lineDiscount = $this->discount($lineSubtotal, $item['discount_percentage'] ?? null, $item['discount_amount'] ?? null);

            $lines[] = [
                'product' => $product,
                'quantity' => $quantity,
                'unit_price' => $unit / 100,
                'subtotal' => $lineSubtotal / 100,
                'discount' => $lineDiscount / 100,
                'discount_percentage' => (float) ($item['discount_percentage'] ?? 0),
                'total' => ($lineSubtotal - $lineDiscount) / 100,
                'vat' => $this->vat->vatFor(($lineSubtotal - $lineDiscount) / 100, $storeId),
            ];
            $subtotal += $lineSubtotal;
            $discount += $lineDiscount;
        }

        $discount += $this->discount($subtotal - $discount, $sale['discount_percentage'] ?? null, $sale['discount_amount'] ?? null, $subtotal);
        $this->assertDiscountAllowed($settings, $subtotal, $discount);

        $afterDiscount = $subtotal - $discount;
        $serviceCharge = $settings?->service_charge_enabled
            ? $this->percent($afterDiscount, (float) $settings->service_charge_percentage)
            : 0;
        $total = $afterDiscount + $serviceCharge;

        $this->assertExpectedTotal($sale['expected_total'] ?? null, $total, $lines, $settings);

        if ($this->satang($sale['amount_paid']) < $total) {
            throw new PosException(
                PosException::PAYMENT_SHORT,
                'จำนวนเงินที่รับยังไม่ครบยอด ('.number_format($total / 100, 2).' บาท)',
                extra: ['expected_total' => $total / 100],
            );
        }

        return [
            'lines' => $lines,
            'subtotal' => $subtotal / 100,
            'discount_total' => $discount / 100,
            'service_charge' => $serviceCharge / 100,
            'total' => $total / 100,
            'vat' => $this->vat->vatFor($total / 100, $storeId),
            'vat_rate' => $this->vat->rateForStore($storeId),
        ];
    }

    /**
     * บันทึกบิลในธุรกรรมเดียว — ลำดับล็อก: กะ → สินค้า (เรียง id) → ตัวนับเลขใบเสร็จ
     *
     * @return array{transaction: PosTransaction, duplicate: bool}
     */
    private function record(PosDevice $device, PosSession $session, User $cashier, ?PosStaffAssignment $staff, array $sale, bool $anySession): array
    {
        $session = PosSession::whereKey($session->getKey())
            ->where('pos_device_id', $device->id)
            ->lockForUpdate()
            ->first();

        // คำขอแรกของบิลเดียวกันอาจเพิ่งบันทึกเสร็จระหว่างที่รอล็อก
        if ($existing = $this->existingSale($device->store_id, $sale['client_sale_id'] ?? null)) {
            return ['transaction' => $existing, 'duplicate' => true];
        }

        $this->assertSessionUsable($session, $cashier, $anySession);

        $productIds = collect($sale['items'])->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $products = Product::whereIn('id', $productIds)
            ->where('store_id', $device->store_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $quote = $this->quote((int) $device->store_id, $products, $sale);
        $this->assertInStock($products, $quote['lines']);

        $isCash = $sale['payment_method'] === 'cash';
        // จ่ายแบบไม่ใช่เงินสด = รับพอดียอด ไม่มีเงินทอนออกจากลิ้นชัก
        $paid = $isCash ? round((float) $sale['amount_paid'], 2) : $quote['total'];

        $transaction = PosTransaction::create([
            'store_id' => $device->store_id,
            'pos_device_id' => $device->id,
            'pos_session_id' => $session->id,
            'user_id' => $cashier->id,
            'pos_staff_assignment_id' => $staff?->id,
            'client_sale_id' => $sale['client_sale_id'] ?? null,
            'receipt_number' => $this->receipts->next($device->store_id),
            'transaction_date' => now(),
            'subtotal' => $quote['subtotal'],
            // ส่วนลดรวมของบิล = ส่วนลดต่อบรรทัด + ส่วนลดท้ายบิล
            'discount_amount' => $quote['discount_total'],
            'discount_percentage' => (float) ($sale['discount_percentage'] ?? 0),
            'service_charge' => $quote['service_charge'],
            'tax_amount' => $quote['vat'],
            'tax_percentage' => $quote['vat_rate'],
            'total_amount' => $quote['total'],
            'payment_method' => $sale['payment_method'],
            'amount_paid' => $paid,
            'change_amount' => max(0, round($paid - $quote['total'], 2)),
            'payment_status' => 'completed',
            'status' => 'completed',
            'total_items' => count($quote['lines']),
            'total_quantity' => array_sum(array_column($quote['lines'], 'quantity')),
            'customer_name' => $sale['customer_name'] ?? null,
            'customer_phone' => $sale['customer_phone'] ?? null,
            'notes' => $sale['notes'] ?? null,
        ]);

        foreach ($quote['lines'] as $line) {
            $this->recordLine($transaction, $line, $quote['vat_rate']);
        }
        $this->variants->refreshParentsOf($productIds);

        if ($staff) {
            $staff->updateTransactionStats($quote['total']);
            $this->clock->openRecords([$staff->id])->first()?->updateSalesStats($quote['total'], $isCash ? $quote['total'] : 0);
        }

        return ['transaction' => $transaction, 'duplicate' => false];
    }

    /**
     * บันทึกบรรทัดสินค้าและตัดสต็อก (แถวสินค้าถูกล็อกไว้แล้ว)
     *
     * @param  array<string, mixed>  $line
     */
    private function recordLine(PosTransaction $transaction, array $line, float $vatRate): void
    {
        /** @var Product $product */
        $product = $line['product'];

        PosTransactionItem::create([
            'pos_transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'product_barcode' => $product->barcode,
            'product_image' => $product->image_urls[0] ?? null,
            'quantity' => $line['quantity'],
            'unit_price' => $line['unit_price'],
            'original_price' => $line['unit_price'],
            'discount_amount' => $line['discount'],
            'discount_percentage' => $line['discount_percentage'],
            'subtotal' => $line['subtotal'],
            'total' => $line['total'],
            // VAT รวมในราคาแล้ว (แพลตฟอร์มถอด 7/107 นำส่งแทนร้าน · ตลาดไทยพร้อม 0)
            'tax_amount' => $line['vat'],
            'tax_percentage' => $vatRate,
            'is_tax_inclusive' => true,
        ]);

        if ($product->track_inventory) {
            $product->decrement('stock_quantity', $line['quantity']);

            // enum ของ stock_status มีแค่ in_stock|out_of_stock|on_backorder
            if ($product->stock_quantity <= 0) {
                $product->update(['stock_status' => 'out_of_stock']);
            }
        }
    }

    private function existingSale(?int $storeId, ?string $clientSaleId): ?PosTransaction
    {
        if (! $storeId || ! $clientSaleId) {
            return null;
        }

        return PosTransaction::withTrashed()
            ->where('store_id', $storeId)
            ->where('client_sale_id', $clientSaleId)
            ->first();
    }

    private function assertSessionUsable(?PosSession $session, User $cashier, bool $anySession): void
    {
        if (! $session) {
            throw new PosException(PosException::NOT_YOUR_STORE, 'มีอุปกรณ์หรือสินค้าที่ไม่ใช่ของร้านคุณในรายการขาย', 403);
        }

        if (! $session->isOpen()) {
            throw new PosException(PosException::SESSION_CLOSED, 'กะนี้ปิดไปแล้ว กรุณาเปิดกะใหม่ก่อนขาย');
        }

        if (! $anySession && (int) $session->user_id !== (int) $cashier->id) {
            throw new PosException(PosException::SESSION_NOT_YOURS, 'กะนี้เปิดโดยบัญชีอื่น กรุณาเปิดกะของคุณก่อนขาย', 403);
        }
    }

    /**
     * สินค้าเดียวกันอาจอยู่หลายบรรทัดในบิลเดียว → รวมจำนวนก่อนเทียบสต็อก
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function assertInStock(Collection $products, array $lines): void
    {
        $quantities = [];
        foreach ($lines as $line) {
            $id = $line['product']->id;
            $quantities[$id] = ($quantities[$id] ?? 0) + $line['quantity'];
        }

        foreach ($quantities as $id => $quantity) {
            $product = $products->get($id);

            if ($product->track_inventory && $product->stock_quantity < $quantity) {
                throw new PosException(
                    PosException::INSUFFICIENT_STOCK,
                    "สินค้า {$product->name} มีสต็อกไม่พอ (เหลือ ".max(0, (int) $product->stock_quantity).')',
                );
            }
        }
    }

    private function assertDiscountAllowed(?PosSetting $settings, int $subtotal, int $discount): void
    {
        if ($discount <= 0 || ! $settings) {
            return;
        }

        if ($settings->allow_discounts === false) {
            throw new PosException(PosException::DISCOUNT_NOT_ALLOWED, 'ร้านปิดการให้ส่วนลดไว้ในตั้งค่า POS');
        }

        $maxPercent = is_numeric($settings->max_discount_percentage)
            ? min(100.0, max(0.0, (float) $settings->max_discount_percentage))
            : 100.0;

        if ($discount > $this->percent($subtotal, $maxPercent)) {
            $label = rtrim(rtrim(number_format($maxPercent, 2, '.', ''), '0'), '.');

            throw new PosException(PosException::DISCOUNT_TOO_HIGH, "ส่วนลดเกินเพดานที่ตั้งไว้ในตั้งค่า POS ({$label}% ของยอดรวม)");
        }
    }

    /**
     * ยอดที่หน้าจอแสดงให้ลูกค้าเห็นต้องตรงกับยอดที่จะบันทึก — ไม่ตรงส่งราคาใหม่กลับไปให้หน้าจออัปเดตตะกร้า
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function assertExpectedTotal(mixed $expected, int $total, array $lines, ?PosSetting $settings): void
    {
        if ($expected === null || $this->satang($expected) === $total) {
            return;
        }

        $prices = [];
        foreach ($lines as $line) {
            $prices[$line['product']->id] = $line['unit_price'];
        }

        throw new PosException(
            PosException::PRICE_CHANGED,
            'ราคาในร้านเปลี่ยนไปแล้ว ยอดใหม่ '.number_format($total / 100, 2).' บาท กรุณาแจ้งลูกค้าแล้วกดชำระเงินอีกครั้ง',
            extra: [
                'expected_total' => $total / 100,
                'unit_prices' => $prices,
                'service_charge_percentage' => $settings?->service_charge_enabled ? (float) $settings->service_charge_percentage : 0,
            ],
        );
    }

    /**
     * ส่วนลดเป็นสตางค์ — ใส่เปอร์เซ็นต์มาใช้เปอร์เซ็นต์ ไม่งั้นใช้จำนวนเงิน · ไม่เกินยอดที่เหลือ
     */
    private function discount(int $remaining, mixed $percent, mixed $amount, ?int $percentBase = null): int
    {
        $discount = (float) $percent > 0
            ? $this->percent($percentBase ?? $remaining, (float) $percent)
            : $this->satang($amount ?? 0);

        return min(max(0, $discount), $remaining);
    }

    private function percent(int $satang, float $percent): int
    {
        return (int) floor($satang * $percent / 100 + 0.5);
    }

    private function satang(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
