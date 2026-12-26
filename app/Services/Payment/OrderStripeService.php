<?php

namespace App\Services\Payment;

use App\Models\FortuneTellingSetting;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\CashbackService;
use App\Services\NotificationService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * 💳 Order Stripe Service — ชำระค่าสินค้า (อีคอมเมิร์ซ) ด้วยบัตรเครดิต/เดบิตผ่าน Stripe
 *
 * ใช้ "บัญชี/คีย์ Stripe เดียวกับฝั่งดูดวง" (เก็บใน FortuneTellingSetting) แต่
 * เป็น "คนละส่วน" กับ FortuneStripeService อย่างสมบูรณ์ — ไม่แตะโค้ดดูดวง
 *
 * Flow:
 *   1. createCheckoutSession($order, $transaction) — POST /v1/checkout/sessions
 *      → redirect ลูกค้าไปหน้า Stripe (hosted, PCI-safe)
 *   2. ลูกค้าจ่ายบัตร → กลับมา success_url → CheckoutController::stripeReturn()
 *      เรียก retrieveSession + completeOrderFromSession (ทางหลัก)
 *   3. webhook (POST /webhook/order-stripe) + pollPendingSessions() = ตัวสำรอง
 *      กันกรณีลูกค้าปิดแท็บหลังจ่าย
 *
 * ทุกทางเรียก completeOrderFromSession() ซึ่ง idempotent (กันตัดซ้ำด้วย lock + isCompleted)
 */
class OrderStripeService
{
    /** ยอดขั้นต่ำต่อออเดอร์ที่ Stripe รับเป็นเงินบาท */
    public const MIN_ORDER_BAHT = 20;

    protected ?FortuneTellingSetting $settings;

    public function __construct(?FortuneTellingSetting $settings = null)
    {
        $this->settings = $settings ?? FortuneTellingSetting::query()->first();
    }

    /**
     * เปิดใช้งานบัตรเครดิตฝั่งร้านค้าหรือไม่
     *
     * ⚠️ "แยกคนละส่วนกับดูดวง": ใช้ "คีย์ Stripe เดียวกัน" (จาก FortuneTellingSetting)
     * แต่ "ไม่ผูกกับ toggle enable_stripe_payment ของดูดวง" — เปิด/ปิดอิสระจากกัน
     * เงื่อนไข = มี secret key + webhook secret ครบ (ตั้งไว้แล้วฝั่งดูดวง)
     */
    public function isEnabled(): bool
    {
        return $this->settings
            && ! empty($this->settings->stripe_secret_key)
            && ! empty($this->settings->stripe_webhook_secret);
    }

    private function secretKey(): ?string
    {
        return $this->settings->stripe_secret_key ?? null;
    }

    /**
     * สร้าง Stripe Checkout Session สำหรับ 1 ออเดอร์
     *
     * @return array{success: bool, url?: string, session_id?: string, error?: string, reused?: bool}
     */
    public function createCheckoutSession(Order $order, PaymentTransaction $transaction): array
    {
        if (! $this->isEnabled()) {
            return ['success' => false, 'error' => 'ยังไม่ได้เปิดใช้งานการชำระด้วยบัตร (Stripe)'];
        }

        // 🔒 (2026-12-22) ออเดอร์ยกเลิก/จ่ายแล้ว หรือบิลปิดไปแล้ว ห้ามเปิดหน้าจ่ายใหม่ — ลูกค้าจะถูกตัดบัตรโดยไม่มีของ
        if (! $order->canRetryPayment() || ! in_array($transaction->status, ['pending', 'processing'], true)) {
            return ['success' => false, 'error' => 'คำสั่งซื้อนี้ไม่ได้รอชำระเงินแล้ว'];
        }

        try {
            $totalSatang = (int) round(((float) $order->total_amount) * 100);
            if ($totalSatang < self::MIN_ORDER_BAHT * 100) {
                // Stripe THB ขั้นต่ำ ~20 บาท
                return ['success' => false, 'error' => 'ยอดชำระต่ำกว่าขั้นต่ำของบัตร (20 บาท)'];
            }

            // 💳 ข้อ 10 (เจ้าของตัดสิน 2026-12-19): กดจ่ายซ้ำ/ย้อนกลับมากดใหม่ → ใช้หน้าจ่ายเดิมถ้ายังไม่หมดอายุ
            //    เดิมสร้าง session ใหม่ทุกครั้ง → ลูกค้าเปิดสองแท็บจ่ายได้สองครั้ง (ตัดบัตรซ้ำ)
            $reused = $this->reusableSession($order, $transaction, $totalSatang);
            if ($reused !== null) {
                return $reused;
            }

            $payload = [
                'mode' => 'payment',
                'payment_method_types[0]' => 'card',
                'metadata[order_id]' => (string) $order->id,
                'metadata[order_number]' => (string) $order->order_number,
                'metadata[transaction_id]' => (string) $transaction->id,
                'metadata[type]' => 'order_payment',
                'success_url' => route('checkout.stripe.return', ['orderId' => $order->id]).'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('checkout.stripe.cancel', ['orderId' => $order->id]).'?session_id={CHECKOUT_SESSION_ID}',
                'locale' => 'auto',
                'billing_address_collection' => 'required',
                'expires_at' => time() + (31 * 60),
            ];

            // เพิ่ม line items แบบรายการสินค้า + ค่าส่ง — ถ้ารวมแล้วไม่ตรง total (เช่นมีส่วนลด)
            // จะ fallback เป็นรายการเดียว = ยอดรวม เพื่อให้ Stripe คิดเงินตรงกับออเดอร์เสมอ
            $lines = $this->buildLineItems($order, $totalSatang);
            foreach ($lines as $i => $line) {
                $payload["line_items[{$i}][price_data][currency]"] = 'thb';
                $payload["line_items[{$i}][price_data][product_data][name]"] = $line['name'];
                $payload["line_items[{$i}][price_data][unit_amount]"] = $line['unit_amount'];
                $payload["line_items[{$i}][quantity]"] = $line['quantity'];
            }

            $response = Http::withBasicAuth($this->secretKey(), '')
                ->asForm()
                ->timeout(30)
                ->post('https://api.stripe.com/v1/checkout/sessions', $payload);

            if ($response->failed()) {
                $msg = $response->json('error.message') ?? 'Stripe API error';
                Log::error('OrderStripeService: createCheckoutSession failed', [
                    'order_id' => $order->id, 'http' => $response->status(), 'error' => $msg,
                ]);

                return ['success' => false, 'error' => $msg];
            }

            $session = $response->json();
            $sessionId = $session['id'] ?? null;
            $url = $session['url'] ?? null;

            if (! $sessionId || ! $url) {
                return ['success' => false, 'error' => 'Stripe ไม่ส่ง session กลับมา'];
            }

            // เก็บ session id ไว้ใน transaction เพื่อใช้ verify/poll/webhook
            $metadata = $transaction->metadata ?? [];
            $metadata['stripe_session_id'] = $sessionId;
            unset($metadata['stripe_session_expired']); // หน้าจ่ายใหม่ → ให้ตัวสำรองกลับมาตามดูอีกครั้ง
            $transaction->update([
                'gateway' => 'stripe',
                'gateway_transaction_id' => $sessionId,
                'metadata' => $metadata,
            ]);

            // ออเดอร์/บิลถูกปิดระหว่างที่คุยกับ Stripe (คนปิดยังไม่เห็นเลขหน้าจ่ายใหม่) → ปิดหน้านี้เอง
            $billStatus = PaymentTransaction::whereKey($transaction->id)->value('status');
            if (! $order->fresh()?->canRetryPayment() || ! in_array($billStatus, ['pending', 'processing'], true)) {
                $this->expireSession($sessionId);

                return ['success' => false, 'error' => 'คำสั่งซื้อนี้ไม่ได้รอชำระเงินแล้ว'];
            }

            Log::info('OrderStripeService: created checkout session', [
                'order_id' => $order->id, 'session_id' => $sessionId, 'amount' => $totalSatang,
            ]);

            return ['success' => true, 'url' => $url, 'session_id' => $sessionId];
        } catch (\Throwable $e) {
            Log::error('OrderStripeService: createCheckoutSession exception', [
                'order_id' => $order->id, 'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /** session เดิมต้องเหลืออายุอย่างน้อยกี่วินาทีจึงส่งลูกค้ากลับไปใช้ (กันหมดอายุระหว่างกรอกบัตร) */
    public const REUSE_MIN_SECONDS_LEFT = 300;

    /**
     * session เดิมของรายการชำระนี้ที่ยังใช้ต่อได้ (ข้อ 10, 2026-12-19)
     *
     * - ยังเปิดอยู่ + ยอดตรงกับออเดอร์ + เหลืออายุพอ → ส่งลูกค้ากลับไปหน้าจ่ายเดิม (ไม่สร้างใหม่)
     * - จ่ายสำเร็จแล้ว → ส่งไปหน้ากลับจาก Stripe (ยืนยันการจ่าย ไม่ให้จ่ายซ้ำ)
     * - ยังเปิดอยู่แต่ยอดไม่ตรง/ใกล้หมดอายุ → สั่งปิด session เดิมก่อน แล้วค่อยสร้างใหม่ (ไม่ให้มีหน้าจ่ายค้างสองหน้า)
     * - อ่าน Stripe ไม่ได้ → null (สร้างใหม่ตามเดิม)
     *
     * @return array{success: bool, url: string, session_id: string, reused: bool}|null
     */
    private function reusableSession(Order $order, PaymentTransaction $transaction, int $totalSatang): ?array
    {
        $sessionId = (string) (data_get($transaction->metadata, 'stripe_session_id') ?? '');
        if ($sessionId === '') {
            return null;
        }

        $session = $this->retrieveSession($sessionId);
        if (! is_array($session) || (string) data_get($session, 'metadata.order_id') !== (string) $order->id) {
            return null;
        }

        $status = $session['status'] ?? null;

        if ($status === 'complete') {
            return [
                'success' => true,
                'url' => route('checkout.stripe.return', ['orderId' => $order->id]).'?session_id='.urlencode($sessionId),
                'session_id' => $sessionId,
                'reused' => true,
            ];
        }

        if ($status !== 'open') {
            return null; // หมดอายุแล้ว → สร้างใหม่ได้
        }

        $secondsLeft = (int) ($session['expires_at'] ?? 0) - time();
        if ((int) ($session['amount_total'] ?? -1) === $totalSatang && $secondsLeft >= self::REUSE_MIN_SECONDS_LEFT && ! empty($session['url'])) {
            Log::info('OrderStripeService: reused open checkout session', ['order_id' => $order->id, 'session_id' => $sessionId]);

            return ['success' => true, 'url' => (string) $session['url'], 'session_id' => $sessionId, 'reused' => true];
        }

        $this->expireSession($sessionId);

        return null;
    }

    /**
     * สั่งปิด checkout session ที่ยังเปิดอยู่ (ลูกค้าจ่ายผ่านหน้านั้นไม่ได้อีก) — ล้ม = log เฉยๆ
     *
     * จ่ายไปก่อนแล้ว/หมดอายุแล้ว Stripe จะตอบ error เอง ไม่มีผลเสีย (เงินที่จ่ายแล้วคืนผ่าน completePayment)
     *
     * @param  bool  $throwIfRetryable  true = ต่อไม่ได้/Stripe ขัดข้องชั่วคราวให้โยน เพื่อให้งานคิวลองใหม่
     */
    public function expireSession(string $sessionId, bool $throwIfRetryable = false): void
    {
        if (! $this->isEnabled() || $sessionId === '') {
            return;
        }

        try {
            $response = Http::withBasicAuth($this->secretKey(), '')
                ->asForm()
                ->timeout(20)
                ->post("https://api.stripe.com/v1/checkout/sessions/{$sessionId}/expire");

            // 400 = หน้านั้นไม่ได้เปิดอยู่แล้ว (จ่ายไปแล้ว/หมดอายุ) ถือว่าจบ
            if ($response->successful() || $response->status() === 400) {
                return;
            }

            if ($response->status() === 429 || $response->serverError()) {
                throw new \RuntimeException('Stripe ตอบ HTTP '.$response->status());
            }

            Log::error('OrderStripeService: expire session refused', ['session_id' => $sessionId, 'http' => $response->status()]);
        } catch (\Throwable $e) {
            Log::warning('OrderStripeService: expire session failed', ['session_id' => $sessionId, 'error' => $e->getMessage()]);

            if ($throwIfRetryable) {
                throw $e;
            }
        }
    }

    /**
     * สร้างรายการสินค้า (line items) สำหรับ Stripe
     * ถ้ารวมไม่ตรงยอดออเดอร์ (มีส่วนลด ฯลฯ) → ใช้รายการเดียว = ยอดรวม
     *
     * @return array<int,array{name:string,unit_amount:int,quantity:int}>
     */
    private function buildLineItems(Order $order, int $totalSatang): array
    {
        $lines = [];
        $sum = 0;

        foreach ($order->items as $item) {
            $unit = (int) round(((float) $item->unit_price) * 100);
            $qty = max(1, (int) $item->quantity);
            $lines[] = [
                'name' => mb_substr($item->product_name ?: 'สินค้า', 0, 250),
                'unit_amount' => $unit,
                'quantity' => $qty,
            ];
            $sum += $unit * $qty;
        }

        $shipping = (int) round(((float) $order->shipping_fee) * 100);
        if ($shipping > 0) {
            $lines[] = ['name' => 'ค่าจัดส่ง', 'unit_amount' => $shipping, 'quantity' => 1];
            $sum += $shipping;
        }

        if (empty($lines) || $sum !== $totalSatang) {
            // fallback: รายการเดียว = ยอดรวมจริง (กันคิดเงินผิดเมื่อมีส่วนลด/ปัดเศษ)
            return [[
                'name' => 'คำสั่งซื้อ #'.$order->order_number,
                'unit_amount' => $totalSatang,
                'quantity' => 1,
            ]];
        }

        return $lines;
    }

    /**
     * ดึงข้อมูล session จาก Stripe
     */
    public function retrieveSession(string $sessionId): ?array
    {
        if (! $this->isEnabled() || empty($sessionId)) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($this->secretKey(), '')
                ->timeout(20)
                ->get("https://api.stripe.com/v1/checkout/sessions/{$sessionId}");

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::warning('OrderStripeService: retrieveSession failed', ['session_id' => $sessionId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * ยืนยันการชำระจากข้อมูล session แล้ว complete order (idempotent)
     *
     * เรียกได้จากทั้ง 3 ทาง: success_url return / webhook / poll
     */
    public function completeOrderFromSession(array $session): bool
    {
        $orderId = $session['metadata']['order_id'] ?? null;
        $transactionId = $session['metadata']['transaction_id'] ?? null;
        $paymentStatus = $session['payment_status'] ?? null;
        $amountTotal = (int) ($session['amount_total'] ?? 0);

        if (! $orderId || ! $transactionId) {
            return false; // ไม่ใช่ session ของออเดอร์ (อาจเป็นของดูดวง) → ข้าม
        }

        if ($paymentStatus !== 'paid') {
            return false; // ยังไม่จ่าย
        }

        $transaction = PaymentTransaction::where('id', $transactionId)
            ->where('order_id', $orderId)
            ->where('type', 'order_payment')
            ->first();

        if (! $transaction) {
            Log::warning('OrderStripeService: transaction not found for session', ['session_id' => $session['id'] ?? null]);

            return false;
        }

        if ($transaction->isCompleted() || $transaction->status === 'refunded') {
            // 💳 (2026-12-22) เลขรับเงินของ Stripe ไม่ใช่ก้อนที่ปิดบิลนี้ = เงินอีกก้อน
            //    - รูดบัตรสำเร็จสองครั้ง (หน้าจ่ายเดิมปิดไม่ทัน) หรือแอดมินยืนยันบิลด้วยมือไปก่อน (บิลไม่มีเลขรับเงิน)
            //    ไม่คืนเอง (อาจเป็นก้อนที่แอดมินเห็นแล้วจึงยืนยันให้) แต่ต้องมีคนรู้ — แจ้งครั้งเดียวต่อก้อน
            $paidIntent = (string) ($transaction->metadata['stripe_payment_intent_id'] ?? '');
            $thisIntent = (string) ($session['payment_intent'] ?? '');
            if ($thisIntent !== '' && $paidIntent !== $thisIntent && $transaction->order && $transaction->claimMoneyReport($thisIntent)) {
                Log::critical('OrderStripeService: card money on a bill that was settled without it — check and refund by hand', [
                    'order_id' => $orderId, 'transaction_id' => $transaction->id, 'session_id' => $session['id'] ?? null,
                ]);
                app(NotificationService::class)->notifyUnusableOrderPayment($transaction->order, $transaction, round($amountTotal / 100, 2), 'duplicate', false);
            }

            return true; // ตัดไปแล้ว / คืนเข้ากระเป๋าลูกค้าไปแล้ว (idempotent)
        }

        $order = $transaction->order;
        if (! $order) {
            return false;
        }

        // 🔒 กันยอดถูกแก้: ยอดที่จ่ายต้องตรงกับยอดออเดอร์
        $expected = (int) round(((float) $order->total_amount) * 100);
        if ($amountTotal !== $expected) {
            Log::error('OrderStripeService: amount mismatch — ไม่ complete', [
                'order_id' => $order->id, 'expected' => $expected, 'got' => $amountTotal,
            ]);

            return false;
        }

        // เก็บ payment_intent ไว้ใน transaction (ใช้อ้างอิง/refund)
        $metadata = $transaction->metadata ?? [];
        $metadata['stripe_payment_intent_id'] = $session['payment_intent'] ?? null;
        $transaction->update([
            'metadata' => $metadata,
            'gateway_response' => $session,
        ]);

        // complete: mark paid + ตัดสต็อก + status paid รอร้านยืนยัน (ตรรกะกลางที่มีอยู่แล้ว)
        //   ส่งยอดที่ Stripe ยืนยันว่าเก็บได้จริงไปด้วย — ออเดอร์ถูกยกเลิก/จ่ายไปแล้ว = คืนยอดนี้เข้ากระเป๋าลูกค้า
        app(PaymentService::class)->completePayment($transaction, round($amountTotal / 100, 2));

        // cashback (เหมือน flow ปกติ)
        try {
            if ($order->cashback_amount > 0 && ! $order->cashback_processed) {
                (new CashbackService(new WalletService))->processOrderCashback($order->fresh());
            }
        } catch (\Throwable $e) {
            Log::error('OrderStripeService: cashback failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        Log::info('OrderStripeService: order completed via Stripe', [
            'order_id' => $order->id, 'transaction_id' => $transaction->id, 'session_id' => $session['id'] ?? null,
        ]);

        return true;
    }

    /**
     * ตัวสำรอง: ตรวจ session ที่ค้างจ่าย (กันลูกค้าปิดแท็บหลังจ่าย)
     * รันจาก scheduled command ทุกๆ ไม่กี่นาที
     *
     * @return int จำนวนออเดอร์ที่ complete ในรอบนี้
     */
    public function pollPendingSessions(int $lookbackMinutes = 180): int
    {
        if (! $this->isEnabled()) {
            return 0;
        }

        // 💳 (2026-12-22) ดูบิลที่ถูกปิดไปแล้วด้วย (ออเดอร์ยกเลิก/จ่ายด้วยบิลอื่น/บิลหมดเวลา) — ลูกค้าอาจรูดบัตรทันก่อนหน้าจ่ายถูกปิด
        //    webhook หลุดครั้งเดียว = เงินลูกค้าหายเงียบ · session ที่ยืนยันแล้วว่าหมดอายุจะถูกจดไว้ ไม่ถามซ้ำ
        $pending = PaymentTransaction::where('type', 'order_payment')
            ->where('gateway', 'stripe')
            ->where(function ($q) {
                $q->whereIn('status', ['pending', 'processing', 'cancelled', 'failed'])
                    // แอดมินยืนยันบิลด้วยมือโดยไม่มีเลขรับเงินของ Stripe → ถ้าบัตรถูกตัดด้วย ต้องมีคนรู้
                    ->orWhere(fn ($q2) => $q2->where('status', 'completed')->whereNull('metadata->stripe_payment_intent_id'));
            })
            ->whereNotNull('gateway_transaction_id')
            ->whereNull('metadata->stripe_session_expired')
            ->whereNull('metadata->reported_payments') // เงินที่ต้องให้คนตรวจ แจ้งแอดมินไปแล้ว ไม่ต้องวนถามอีก
            ->where('created_at', '>=', now()->subMinutes($lookbackMinutes))
            ->orderBy('id')
            ->limit(100)
            ->get();

        $completed = 0;
        foreach ($pending as $transaction) {
            $session = $this->retrieveSession($transaction->gateway_transaction_id);
            if ($session && $this->completeOrderFromSession($session)) {
                $completed++;
            } elseif (($session['status'] ?? null) === 'expired') {
                // เขียนเฉพาะช่องนี้ และเฉพาะเมื่อบิลยังชี้หน้าจ่ายเดิม — ลูกค้าอาจเพิ่งเปิดหน้าใหม่ระหว่างที่ถาม Stripe
                PaymentTransaction::whereKey($transaction->id)
                    ->where('gateway_transaction_id', $transaction->gateway_transaction_id)
                    ->update(['metadata->stripe_session_expired' => true]);
            } elseif (($session['status'] ?? null) === 'open' && in_array($transaction->status, ['cancelled', 'failed'], true)) {
                $this->expireSession((string) $transaction->gateway_transaction_id); // งานปิดหน้าจ่ายล้มครบทุกครั้ง → ปิดซ้ำที่นี่
            }
        }

        if ($completed > 0) {
            Log::info("OrderStripeService: poll completed {$completed} pending order(s)");
        }

        return $completed;
    }

    /**
     * ตรวจสอบ Stripe webhook signature (HMAC-SHA256, timing-safe)
     * ใช้ webhook secret เดียวกับฝั่งดูดวง (บัญชี Stripe เดียวกัน)
     */
    public function verifyWebhookSignature(string $payload, string $signatureHeader, int $tolerance = 300): bool
    {
        $secret = $this->settings->stripe_webhook_secret ?? null;
        if (empty($secret) || empty($signatureHeader)) {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $element) {
            $parts = explode('=', $element, 2);
            if (count($parts) !== 2) {
                continue;
            }
            if ($parts[0] === 't') {
                $timestamp = $parts[1];
            } elseif ($parts[0] === 'v1') {
                $signatures[] = $parts[1];
            }
        }

        if (! $timestamp || empty($signatures)) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }
}
