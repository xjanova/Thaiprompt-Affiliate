<?php

namespace App\Services\Shop;

use App\Exceptions\ShopException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SoftwareQuotation;
use App\Models\SoftwareQuotationItem;
use App\Models\User;
use App\Models\Wallet;
use App\Services\OrderDistributionService;
use App\Services\Payment\PaymentService;
use App\Services\Pricing\PricingEngine;
use App\Services\TpixPay\TpixPayException;
use App\Services\TpixPay\TpixPaymentService;
use App\Services\TpixPay\TpixPaySettings;
use App\Services\TpixPay\TpixPriceService;
use App\Support\Shop\PaymentMethod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * แปลงใบเสนอราคาซอฟต์แวร์ที่ลูกค้ายอมรับแล้วเป็นคำสั่งซื้อรอชำระเงิน
 *
 * กติกาเดียวกับ ShopCheckoutService:
 *  - ลูกค้าจ่ายก่อนเสมอ วิธีจ่าย = PaymentMethod::APP_CHECKOUT_VALUES เท่านั้น (ไม่มีเก็บเงินปลายทาง)
 *  - ออเดอร์เริ่มที่ pending/pending · บันทึก GP/PV ณ เวลาสั่งซื้อลงบรรทัดสินค้า
 *
 * ต่างจากร้านค้า: ขั้นนี้ยังไม่ตัดเงินทุกวิธี (รวมกระเป๋าเงิน) — ลูกค้าไปยืนยันจ่ายที่หน้า checkout.payment
 *
 * ใบเดียวได้ออเดอร์เดียว: ล็อกแถวใบเสนอราคาก่อนตรวจ order_id → กดซ้ำ/กดพร้อมกันได้ออเดอร์เดิม
 */
class QuotationOrderService
{
    /** ส่วนต่างจากการปัดสตางค์ที่ยอมรับได้ (บาท) */
    private const ROUNDING_TOLERANCE = 0.02;

    /** ยอดสูงสุดที่คอลัมน์เงินของ orders เก็บได้ — decimal(10,2) ส่วนใบเสนอราคาเก็บได้ถึง decimal(12,2) */
    private const MAX_ORDER_TOTAL = 99999999.99;

    public function __construct(
        private readonly ShopOrderNotifier $notifier,
    ) {}

    /**
     * แปลงใบเสนอราคาเป็นคำสั่งซื้อ
     *
     * @param  string|null  $paymentMethod  วิธีจ่ายที่ลูกค้าเลือก (wallet | promptpay | tpix)
     * @return Order ออเดอร์ใหม่ (wasRecentlyCreated = true) หรือออเดอร์เดิมถ้าใบนี้แปลงไปแล้ว
     *
     * @throws ShopException
     */
    public function convert(User $user, SoftwareQuotation $quotation, ?string $paymentMethod): Order
    {
        $method = $this->resolvePaymentMethod($paymentMethod);

        // หา/สร้างบัญชีร้านทางการก่อนเปิด transaction — ค่านี้ถูกจำไว้ทั้ง process ถ้า rollback จะค้าง id ที่ไม่มีจริง
        $officialSellerId = Product::getOfficialSellerId();

        $order = DB::transaction(function () use ($user, $quotation, $method, $officialSellerId) {
            // 🔒 ล็อกใบเสนอราคาก่อนอ่านอะไร: คำขอที่สองรอจนคำขอแรก commit แล้วเห็น order_id
            $locked = SoftwareQuotation::whereKey($quotation->getKey())->lockForUpdate()->first();

            if (! $locked || (int) $locked->user_id !== (int) $user->id) {
                throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'ไม่พบใบเสนอราคานี้', 404);
            }

            if ($locked->order_id !== null) {
                return Order::withTrashed()->findOrFail($locked->order_id);
            }

            if ($locked->status !== 'accepted') {
                throw ShopException::make(ShopException::ACTION_NOT_ALLOWED, 'กรุณายอมรับใบเสนอราคาก่อนสั่งซื้อ', 409);
            }

            $items = $locked->items()->with('softwareProduct')->orderBy('sort_order')->orderBy('id')->get();
            $amounts = $this->orderAmounts($locked, $items);

            $this->assertPayable($user, $method, $amounts['total']);

            $order = $this->createOrder($user, $locked, $items, $amounts, $method, $officialSellerId);
            $locked->markAsConverted($order);

            return $order;
        });

        if ($order->wasRecentlyCreated) {
            $this->notifier->orderPlaced($order);
        }

        return $order;
    }

    /**
     * วิธีจ่ายที่ลูกค้าเลือกได้ในหน้าใบเสนอราคา (เฉพาะที่เปิดใช้งานอยู่จริง)
     *
     * @return array<int, array{value: string, label: string, hint: string, enabled: bool, needs_topup?: bool}>
     */
    public function paymentOptions(User $user, float $total): array
    {
        $wallet = Wallet::where('user_id', $user->id)->first();
        $balance = round((float) ($wallet?->balance ?? 0), 2);
        $walletActive = ! $wallet || $wallet->isActive();
        $enough = $balance >= round($total, 2);

        $options = [[
            'value' => PaymentMethod::WALLET,
            'label' => PaymentMethod::labelTh(PaymentMethod::WALLET),
            'hint' => $walletActive
                ? 'ยอดคงเหลือ '.number_format($balance, 2).' บาท'
                : 'กระเป๋าเงินใช้งานไม่ได้ในขณะนี้ กรุณาติดต่อเจ้าหน้าที่',
            'enabled' => $walletActive && $enough,
            'needs_topup' => $walletActive && ! $enough,
        ]];

        if ($this->promptPayAvailable()) {
            $options[] = [
                'value' => PaymentMethod::PROMPTPAY,
                'label' => PaymentMethod::labelTh(PaymentMethod::PROMPTPAY),
                'hint' => 'สแกนจ่ายผ่านแอปธนาคาร ระบบยืนยันอัตโนมัติ',
                'enabled' => true,
            ];
        }

        if (app(TpixPaySettings::class)->paymentsEnabled()) {
            $hasPrice = app(TpixPriceService::class)->spot() !== null;
            $options[] = [
                'value' => PaymentMethod::TPIX,
                'label' => PaymentMethod::labelTh(PaymentMethod::TPIX),
                'hint' => $hasPrice ? 'จ่ายด้วย TPIX Chain ตามราคาจริงขณะชำระ' : 'ยังดึงราคา TPIX ไม่ได้ในขณะนี้',
                'enabled' => $hasPrice,
            ];
        }

        return $options;
    }

    /**
     * ตรวจวิธีจ่าย: ไม่รับเก็บเงินปลายทาง และรับเฉพาะวิธีที่หน้าร้านรับ
     *
     * @throws ShopException
     */
    private function resolvePaymentMethod(?string $paymentMethod): string
    {
        $method = PaymentMethod::normalize($paymentMethod);

        if ($method === null) {
            throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'กรุณาเลือกวิธีชำระเงิน', 422);
        }

        if ($method === PaymentMethod::COD) {
            throw ShopException::make(ShopException::COD_NOT_AVAILABLE, PaymentMethod::COD_DISABLED_MESSAGE, 422);
        }

        if (! in_array($method, PaymentMethod::APP_CHECKOUT_VALUES, true)) {
            throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'วิธีชำระเงินนี้ยังไม่รองรับ กรุณาเลือกวิธีอื่น', 422);
        }

        return $method;
    }

    /**
     * ยอดนี้จ่ายด้วยวิธีที่เลือกได้จริงหรือไม่ — ตรวจก่อนสร้างออเดอร์ ไม่งั้นใบเสนอราคาถูกใช้ไปกับออเดอร์ที่จ่ายไม่ได้
     *
     * @throws ShopException
     */
    private function assertPayable(User $user, string $method, float $total): void
    {
        if ($method === PaymentMethod::WALLET) {
            $wallet = Wallet::where('user_id', $user->id)->first();

            if ($wallet && ! $wallet->isActive()) {
                throw ShopException::make(ShopException::WALLET_INACTIVE, 'กระเป๋าเงินของคุณใช้งานไม่ได้ในขณะนี้ กรุณาติดต่อเจ้าหน้าที่', 403);
            }

            $balance = round((float) ($wallet?->balance ?? 0), 2);
            if ($balance < $total) {
                throw ShopException::make(
                    ShopException::INSUFFICIENT_BALANCE,
                    'ยอดเงินในกระเป๋าไม่เพียงพอ ขาดอีก '.number_format($total - $balance, 2).' บาท กรุณาเติมเงินหรือเลือกวิธีอื่น',
                    422,
                    ['required' => $total, 'available' => $balance, 'shortfall' => round($total - $balance, 2)]
                );
            }

            return;
        }

        if ($method === PaymentMethod::PROMPTPAY) {
            if (! $this->promptPayAvailable()) {
                throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'ชำระด้วยพร้อมเพย์ยังไม่พร้อมใช้งาน กรุณาเลือกวิธีอื่น', 422);
            }

            return;
        }

        // 🪙 เหรียญ TPIX: ต้องเปิดรับ + รู้ราคาจริง + ไม่เกินเพดานต่อรายการและต่อวัน
        if (! app(TpixPaySettings::class)->paymentsEnabled()) {
            throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'ยังไม่เปิดรับชำระด้วยเหรียญ TPIX กรุณาเลือกวิธีอื่น', 422);
        }
        if (app(TpixPriceService::class)->spot() === null) {
            throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, 'ยังดึงราคา TPIX จริงไม่ได้ในขณะนี้ กรุณาลองใหม่อีกครั้งหรือเลือกวิธีอื่น', 422);
        }

        try {
            $tpix = app(TpixPaymentService::class);
            $tpix->assertWithinLimits(0, $total);
            $tpix->assertWithinLimits((int) $user->id, $total);
        } catch (TpixPayException $e) {
            throw ShopException::make(ShopException::PAYMENT_METHOD_UNAVAILABLE, $e->getMessage(), 422);
        }
    }

    /**
     * ยอดเงินของออเดอร์จากใบเสนอราคา — ยอดที่ลูกค้าเห็นและยอมรับคือ total_amount จึงใช้เป็นตัวตั้ง
     *
     * ส่วนลดคิดย้อนจาก ยอดรวม + ภาษี − ยอดสุทธิ เพราะใบเสนอราคาปัดสตางค์แต่ละช่องแยกกัน
     * (รวมกันอาจคลาด 1 สตางค์) แต่ออเดอร์ต้องบวกลบกันลงตัวพอดี ไม่งั้นเงินที่แบ่งไม่เท่าเงินที่รับ
     *
     * @param  Collection<int, SoftwareQuotationItem>  $items
     * @return array{subtotal: float, discount: float, tax: float, total: float}
     *
     * @throws ShopException
     */
    private function orderAmounts(SoftwareQuotation $quotation, Collection $items): array
    {
        $subtotal = round((float) $quotation->subtotal, 2);
        $tax = round((float) $quotation->tax_amount, 2);
        $total = round((float) $quotation->total_amount, 2);
        $discount = round($subtotal + $tax - $total, 2);
        // คลาดจากการปัดฝั่งเดียว (ไม่มีส่วนลดแต่ยอดสุทธิเกินมา 1 สตางค์) → เศษไปอยู่ที่ภาษี ส่วนลดห้ามติดลบ
        if ($discount < 0 && $discount >= -self::ROUNDING_TOLERANCE) {
            $tax = round($tax - $discount, 2);
            $discount = 0.0;
        }

        $itemsTotal = round((float) $items->sum(fn (SoftwareQuotationItem $item) => (float) $item->subtotal), 2);

        $consistent = $items->isNotEmpty()
            && $items->every(fn (SoftwareQuotationItem $item) => (float) $item->subtotal >= 0)
            && abs($itemsTotal - $subtotal) < 0.005
            && $discount >= 0
            && $discount <= $subtotal
            && abs($discount - (float) $quotation->discount_amount) <= self::ROUNDING_TOLERANCE + 0.001
            && $total <= self::MAX_ORDER_TOTAL;

        if ($total <= 0 || ! $consistent) {
            Log::warning('Quotation conversion refused: amounts not payable', [
                'quotation_id' => $quotation->id,
                'items' => $items->count(),
                'items_total' => $itemsTotal,
                'subtotal' => $subtotal,
                'discount' => (float) $quotation->discount_amount,
                'tax' => $tax,
                'total' => $total,
            ]);

            throw ShopException::make(
                ShopException::ACTION_NOT_ALLOWED,
                'ใบเสนอราคานี้ยังสั่งซื้อไม่ได้เพราะยอดเงินไม่ถูกต้อง กรุณาติดต่อเจ้าหน้าที่',
                422
            );
        }

        return ['subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => $total];
    }

    /**
     * สร้างออเดอร์ + รายการ (เรียกภายใน transaction ที่ล็อกใบเสนอราคาแล้ว)
     *
     * ซอฟต์แวร์ขายโดยแพลตฟอร์มเอง → ผู้ขาย = ร้านทางการ (GP 0, ไม่มี PV) รายได้เข้ากระเป๋าร้านทางการ
     *
     * @param  Collection<int, SoftwareQuotationItem>  $items
     * @param  array{subtotal: float, discount: float, tax: float, total: float}  $amounts
     */
    private function createOrder(
        User $user,
        SoftwareQuotation $quotation,
        Collection $items,
        array $amounts,
        string $method,
        int $officialSellerId,
    ): Order {
        $order = Order::create([
            'user_id' => $user->id,
            'checkout_group' => (string) Str::uuid(),
            'store_id' => null,
            'status' => 'pending',
            'payment_method' => $method,
            'payment_status' => 'pending',
            'delivery_method' => Order::DELIVERY_PARCEL,
            'subtotal' => $amounts['subtotal'],
            'discount_amount' => $amounts['discount'],
            'product_discount' => $amounts['discount'],
            'shipping_discount' => 0,
            // ส่วนลดในใบเสนอราคา ร้านทางการเป็นผู้ออก (หักในยอดของรายการแล้ว)
            'discount_funded_by' => $amounts['discount'] > 0 ? 'store' : null,
            'shipping_fee' => 0,
            // ภาษีที่ลูกค้าจ่ายเพิ่ม (รวมอยู่ใน total_amount แล้ว) — ระบบแบ่งเงินส่งเข้ากระเป๋า vat
            'tax_amount' => $amounts['tax'],
            'vat_percentage' => round((float) $quotation->tax_rate, 2),
            'total_amount' => $amounts['total'],
            'customer_notes' => 'จากใบเสนอราคา '.$quotation->quotation_number,
            'cashback_amount' => 0,
            'cashback_processed' => false,
        ]);

        // กระจายส่วนลดลงรายการตามสัดส่วนราคา (ผลรวมเท่าส่วนลดของออเดอร์พอดี)
        $discounts = OrderDistributionService::allocateShippingShares(
            $amounts['discount'],
            $items->mapWithKeys(fn (SoftwareQuotationItem $item) => [$item->id => (float) $item->subtotal])->all()
        );

        $sellerEarning = 0.0;

        foreach ($items as $item) {
            $quantity = max(1, (int) $item->quantity);
            $subtotal = round((float) $item->subtotal, 2);
            $discount = round((float) ($discounts[$item->id] ?? 0), 2);
            $net = round(max(0.0, $subtotal - $discount), 2);

            OrderItem::create([
                'order_id' => $order->id,
                // product_id ชี้ตาราง products เท่านั้น — ซอฟต์แวร์อยู่ software_products จึงเก็บคนละคอลัมน์
                'product_id' => null,
                'software_product_id' => $item->software_product_id,
                'seller_id' => $officialSellerId,
                'product_name' => mb_substr((string) $item->item_name, 0, 255),
                'product_sku' => 'SW-'.($item->software_product_id ?? $quotation->quotation_number),
                'product_image' => $item->softwareProduct?->main_image_url,
                'product_attributes' => $this->itemAttributes($quotation, $item),
                // ราคาต่อหน่วยรวมตัวเลือกแล้ว (unit_price ในใบเสนอราคาเป็นราคาตั้งต้นที่ยังไม่รวมตัวเลือก)
                'unit_price' => round($subtotal / $quantity, 2),
                'quantity' => $quantity,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total' => $net,
                'gp_mode' => PricingEngine::GP_MODE_MARKUP,
                'commission_rate' => 0,
                'commission_amount' => 0,
                'seller_earning' => $net,
                'pv_per_unit' => 0,
                'status' => 'pending',
            ]);

            $sellerEarning += $net;
        }

        $order->forceFill([
            'platform_commission' => 0,
            'seller_earning' => round($sellerEarning, 2),
        ]);
        $order->suppressStatusNotification = true;
        $order->save();

        return $order;
    }

    /**
     * ตัวเลือกที่ลูกค้าเลือกในใบเสนอราคา → รายละเอียดใต้ชื่อสินค้าในหน้าออเดอร์ (ชื่อตัวเลือก => ค่า)
     *
     * @return array<string, string>
     */
    private function itemAttributes(SoftwareQuotation $quotation, SoftwareQuotationItem $item): array
    {
        $attributes = ['ใบเสนอราคา' => (string) $quotation->quotation_number];

        foreach ((array) $item->selected_options as $option) {
            $name = trim((string) ($option['option_name'] ?? ''));
            $label = trim((string) ($option['value_label'] ?? ''));
            if ($name === '' || $label === '') {
                continue;
            }

            // ตัวเลือกเดียวเลือกได้หลายค่า → ต่อกันด้วยจุลภาค
            $attributes[$name] = isset($attributes[$name]) ? $attributes[$name].', '.$label : $label;
        }

        return $attributes;
    }

    /**
     * พร้อมเพย์เปิดใช้งานอยู่หรือไม่ (ตามรายการวิธีชำระของระบบ)
     */
    private function promptPayAvailable(): bool
    {
        try {
            foreach (app(PaymentService::class)->getAvailablePaymentMethods() as $method) {
                if (($method['id'] ?? null) === PaymentMethod::PROMPTPAY) {
                    return (bool) ($method['enabled'] ?? false);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Quotation order: read payment methods failed', ['error' => $e->getMessage()]);
        }

        return false;
    }
}
