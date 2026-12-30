<?php

namespace App\Services\ServiceTrades;

use App\Models\EscrowPayment;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingDispute;
use App\Models\Setting;
use App\Services\Escrow\EscrowService;
use App\Services\OrderChat\OrderChatService;
use App\Services\ServiceBookingNotificationService;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 💼 จ่ายค่างานบริการผ่านแพลตฟอร์ม (ทางเลือก — จ่ายกันเองได้เหมือนเดิม ไม่หักอะไร)
 *
 * กติกา (เจ้าของสั่ง 2026-12-29 และ 2026-12-30: GP 10% หักจากคนรับงาน แบ่งเหมือน GP ร้านค้า)
 * - จ่ายได้หลังตกลงราคากันแล้วจนถึงก่อนจบงาน ลูกค้าจ่ายเท่าราคาที่ตกลง ระบบพักเงินไว้ ยังไม่ถึงมือคนรับงาน
 * - พักเงินแล้วเปลี่ยนราคาไม่ได้ (คนรับงานคืนเงินก่อนแล้วตกลงกันใหม่ได้)
 * - จ่ายคนรับงาน: ลูกค้ากดยืนยันว่างานเรียบร้อย หรือครบ 24 ชั่วโมงหลังจบงานโดยไม่มีการแจ้งปัญหา
 * - คืนลูกค้าเต็มจำนวน: ยกเลิกก่อนเริ่มงาน คนรับงานคืนงาน ทีมงานยกเลิก หรือคนรับงานกดคืนเงินเอง
 * - ลูกค้าแจ้งปัญหา: พักเงินต่อจนทีมงานตัดสินว่าคืนเท่าไร (GP คิดจากส่วนที่จ่ายคนรับงานเท่านั้น)
 *
 * ทุกคำสั่งล็อกแถวการจองก่อน แล้วค่อยล็อกเงิน (ลำดับเดียวกับ ServiceBookingService)
 */
class JobPayments
{
    public const KIND = EscrowService::SERVICE_JOB;

    /** ชั่วโมงหลังจบงานที่ลูกค้าแจ้งปัญหาได้ ก่อนระบบจ่ายคนรับงานเอง (เท่ากับตลาดไทยพร้อม) */
    public const DEFAULT_RELEASE_HOURS = 24;

    /** เรื่องที่ลูกค้าแจ้งได้ (คีย์ตรงกับ ServiceBookingDispute::DISPUTE_TYPES) */
    public const REPORT_TYPES = [
        'service_quality' => 'งานไม่เรียบร้อยหรือไม่ตรงที่ตกลง',
        'no_show' => 'ไม่มาทำงาน',
        'overcharge' => 'เรียกเงินเพิ่มจากที่ตกลง',
        'property_damage' => 'ของเสียหาย',
        'other' => 'เรื่องอื่น',
    ];

    /** จ่ายหรือแจ้งปัญหาเรื่องเงินที่พักไว้ได้ในสถานะไหน */
    private const CONFIRMABLE = ['in_progress', 'completed'];

    public function __construct(
        private readonly EscrowService $escrows,
        private readonly ServiceBookingNotificationService $notifications,
    ) {}

    public static function releaseHours(): int
    {
        return max(1, (int) Setting::get('service_job.release_hours', self::DEFAULT_RELEASE_HOURS));
    }

    /** ปิดการรับจ่ายผ่านแพลตฟอร์มชั่วคราวได้ (งานที่จ่ายไว้แล้วเดินต่อจนจบ) */
    public static function enabled(): bool
    {
        return filter_var(Setting::get('service_job.pay_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    /** เงินค่างานก้อนล่าสุดของงานนี้ (ไม่เคยจ่ายผ่านแพลตฟอร์ม = null) */
    public function of(ServiceBooking $booking): ?EscrowPayment
    {
        return $booking->isCallFee() ? $this->escrows->latest(self::KIND, (int) $booking->id) : null;
    }

    /** ทำไมยังจ่ายผ่านแพลตฟอร์มไม่ได้ (null = จ่ายได้) */
    public function blockedReason(ServiceBooking $booking): ?string
    {
        return match (true) {
            ! self::enabled() => 'ยังไม่เปิดให้จ่ายค่างานผ่านแพลตฟอร์ม',
            ! $booking->isCallFee() || ! $booking->isAccepted() => 'จ่ายผ่านแพลตฟอร์มได้ตั้งแต่มีคนรับงานจนถึงก่อนจบงาน',
            ($booking->agreement['status'] ?? null) === 'proposed' => 'มีข้อเสนอที่ยังไม่ได้ตอบ ตกลงกันให้เรียบร้อยก่อนจ่าย',
            (float) $booking->agreed_price <= 0 => 'ตกลงราคากันก่อน แล้วค่อยจ่าย',
            ! $booking->provider?->user => 'คนรับงานคนนี้รับเงินผ่านแพลตฟอร์มไม่ได้ กรุณาจ่ายกันโดยตรง',
            (int) $booking->provider->user_id === (int) $booking->user_id => 'จ่ายเงินให้ตัวเองไม่ได้',
            default => null,
        };
    }

    /**
     * ลูกค้าจ่ายค่างานเข้าระบบ
     *
     * @param  float  $expected  ราคาที่ลูกค้าเห็นตอนกด (ราคาเพิ่งเปลี่ยน = ไม่ตัดเงิน ให้ดูใหม่)
     *
     * @throws \DomainException
     */
    public function pay(ServiceBooking $booking, float $expected): EscrowPayment
    {
        $escrow = DB::transaction(function () use ($booking, $expected) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($reason = $this->blockedReason($locked)) {
                throw new \DomainException($reason);
            }

            $price = round((float) $locked->agreed_price, 2);
            if (abs($price - round($expected, 2)) >= 0.01) {
                throw new \DomainException('ราคาเพิ่งเปลี่ยน กรุณาตรวจราคาอีกครั้งก่อนจ่าย');
            }

            $escrow = $this->escrows->open(self::KIND, (int) $locked->id, (string) $locked->booking_number, $locked->user, $locked->provider->user, $price);
            $locked->logAction('job_payment_held', ['amount' => $price]);

            return $escrow;
        }, TransactionGuard::ATTEMPTS);

        $booking->refresh();
        $this->tell($booking, 'job_paid', 'ลูกค้าจ่ายค่างาน '.self::baht($escrow->amount).' ผ่านแพลตฟอร์มแล้ว ระบบพักเงินไว้จนงานเรียบร้อย');

        return $escrow;
    }

    /**
     * ลูกค้ายืนยันว่างานเรียบร้อย → จ่ายคนรับงานทันที
     *
     * @throws \DomainException
     */
    public function confirm(ServiceBooking $booking): EscrowPayment
    {
        $escrow = DB::transaction(function () use ($booking) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $escrow = $this->escrows->find(self::KIND, (int) $locked->id, true);
            if (! $escrow || $escrow->status !== EscrowPayment::HELD || ! in_array($locked->status, self::CONFIRMABLE, true)) {
                throw new \DomainException($escrow?->status === EscrowPayment::DISPUTED
                    ? 'ทีมงานกำลังตรวจเรื่องที่คุณแจ้งไว้ ยังยืนยันไม่ได้'
                    : 'ยืนยันได้เมื่อเริ่มงานแล้วและเงินยังพักอยู่ในระบบ');
            }
            $this->escrows->settle($escrow, 0, 'customer_confirmed');
            $locked->logAction('job_payment_released', ['by' => 'customer']);

            return $escrow;
        }, TransactionGuard::ATTEMPTS);

        $this->announceReleased($escrow, $booking);

        return $escrow;
    }

    /**
     * คนรับงานคืนค่างานให้ลูกค้าเต็มจำนวน (คุยกันเอง ไม่ต้องรอทีมงาน)
     *
     * @throws \DomainException
     */
    public function giveBack(ServiceBooking $booking, int $providerId): EscrowPayment
    {
        $escrow = DB::transaction(function () use ($booking, $providerId) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $escrow = (int) $locked->provider_id === $providerId ? $this->escrows->find(self::KIND, (int) $locked->id, true) : null;
            if (! $escrow || ! $this->escrows->refundAll($escrow, 'provider_returned')) {
                throw new \DomainException('ไม่มีเงินค่างานที่พักอยู่ให้คืน');
            }
            $locked->logAction('job_payment_refunded', ['by' => 'provider']);

            return $escrow;
        }, TransactionGuard::ATTEMPTS);

        $this->tell($booking, 'job_refunded', 'คืนค่างาน '.self::baht($escrow->amount).' ให้ลูกค้าแล้ว', customer: true);

        return $escrow;
    }

    /**
     * ลูกค้าแจ้งปัญหา → เปิดเรื่องให้ทีมงาน และพักเงินต่อจนกว่าจะตัดสิน
     *
     * @throws \DomainException
     */
    public function report(ServiceBooking $booking, string $type, string $description): ServiceBookingDispute
    {
        $dispute = DB::transaction(function () use ($booking, $type, $description) {
            $locked = ServiceBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $escrow = $this->escrows->find(self::KIND, (int) $locked->id, true);
            if (! $escrow || $escrow->status !== EscrowPayment::HELD || ! in_array($locked->status, self::CONFIRMABLE, true)) {
                throw new \DomainException($escrow?->status === EscrowPayment::DISPUTED
                    ? 'แจ้งปัญหาไว้แล้ว ทีมงานกำลังตรวจให้'
                    : 'แจ้งปัญหาเรื่องค่างานได้ตั้งแต่เริ่มงานจนถึงก่อนระบบจ่ายเงินให้คนรับงาน');
            }

            $dispute = ServiceBookingDispute::create([
                'service_booking_id' => $locked->id,
                'reporter_user_id' => $locked->user_id,
                'reporter_type' => 'user',
                'accused_provider_id' => $locked->provider_id,
                'accused_type' => 'provider',
                'dispute_type' => $type,
                'title' => 'ค่างานที่จ่ายผ่านแพลตฟอร์ม '.self::baht($escrow->amount),
                'description' => $description,
                'status' => 'pending',
                'priority' => 'high',
            ]);
            $this->escrows->freeze($escrow);
            $locked->logAction('job_payment_disputed', ['dispute_id' => $dispute->id]);

            return $dispute;
        }, TransactionGuard::ATTEMPTS);

        $this->tell($booking, 'job_disputed', 'ลูกค้าแจ้งปัญหาเรื่องค่างาน เงินพักอยู่ในระบบจนกว่าทีมงานจะตัดสิน');

        return $dispute;
    }

    /** ลูกค้าแจ้งเรื่องร้องเรียนผ่านหน้าอื่น (แอป) ระหว่างที่เงินยังพักอยู่ → พักต่อด้วย */
    public function freezeFor(ServiceBooking $booking): bool
    {
        $escrow = $booking->isCallFee() ? $this->escrows->find(self::KIND, (int) $booking->id) : null;

        return $escrow !== null && $this->escrows->freeze($escrow);
    }

    /**
     * ทีมงานตัดสินเรื่องร้องเรียนแล้ว → เงินที่พักไว้เดินตามผล (เรียกในธุรกรรมที่ล็อกเรื่องร้องเรียนแล้ว)
     *
     * ลูกค้าแพ้หรือยกคำร้อง = งานจบแล้วจ่ายคนรับงานเลย งานยังไม่จบกลับไปพักรอเหมือนเดิม
     *
     * @throws \DomainException ยอดคืนเกินค่างานที่พักไว้ / กระเป๋ารับเงินคืนไม่ได้
     */
    public function applyDecision(ServiceBookingDispute $dispute, float $refund): ?EscrowPayment
    {
        $booking = $dispute->booking;
        $escrow = $booking ? $this->escrows->find(self::KIND, (int) $booking->id, true) : null;
        if (! $escrow || ! $escrow->isOpen()) {
            return null;
        }
        if (round($refund, 2) > (float) $escrow->amount) {
            throw new \DomainException('ยอดคืนต้องไม่เกินค่างานที่พักไว้ '.self::baht($escrow->amount));
        }

        if ($refund <= 0 && $booking->status !== 'completed') {
            $this->escrows->unfreeze($escrow, null);

            return $escrow;
        }

        $this->escrows->settle($escrow, $refund, 'dispute_'.$dispute->id);
        $booking->logAction('job_payment_decided', ['dispute_id' => $dispute->id, 'refund' => round($refund, 2)]);
        DB::afterCommit(function () use ($booking, $escrow) {
            $line = 'ทีมงานตัดสินเรื่องค่างานแล้ว: คืนลูกค้า '.self::baht($escrow->refunded_amount).' จ่ายคนรับงาน '.self::baht($escrow->payee_amount);
            $this->tell($booking, 'job_decided', $line);
            $this->notifications->pushToCustomer($booking, 'job_decided');
        });

        return $escrow;
    }

    /** งานจบแล้ว → เริ่มนับเวลาจ่ายเอง (เรียกในธุรกรรมของ completeService) · true = รอลูกค้ายืนยัน */
    public function onCompleted(ServiceBooking $booking): bool
    {
        $escrow = $this->escrows->find(self::KIND, (int) $booking->id, true);

        return $escrow !== null && $this->escrows->scheduleRelease($escrow, now()->addHours(self::releaseHours()));
    }

    /** งานถูกยกเลิกหรือคนรับงานคืนงาน → คืนค่างานเต็มจำนวน (เรียกในธุรกรรมที่ล็อกแถวการจองแล้ว) */
    public function onStopped(ServiceBooking $booking, string $reason): void
    {
        $escrow = $this->escrows->find(self::KIND, (int) $booking->id, true);
        if ($escrow && $this->escrows->refundAll($escrow, $reason)) {
            $booking->logAction('job_payment_refunded', ['by' => $reason]);
        }
    }

    /**
     * พักเงินไว้แล้วหรือจ่ายไปแล้ว ราคาเปลี่ยนไม่ได้ (เรียกในธุรกรรมที่ล็อกแถวการจองแล้ว)
     *
     * @throws \DomainException
     */
    public function assertPriceOpen(ServiceBooking $booking, ?float $price): void
    {
        if ($price === null || abs($price - (float) $booking->agreed_price) < 0.01) {
            return;
        }
        if ($this->escrows->find(self::KIND, (int) $booking->id, true)) {
            throw new \DomainException('จ่ายค่างานผ่านแพลตฟอร์มไว้แล้ว เปลี่ยนราคาไม่ได้ ถ้าต้องแก้ ให้คนรับงานกดคืนเงินก่อน แล้วตกลงราคากันใหม่');
        }
    }

    /** แจ้งทั้งสองฝ่ายหลังเงินถึงมือคนรับงาน */
    public function announceReleased(EscrowPayment $escrow, ?ServiceBooking $booking = null): void
    {
        $booking ??= ServiceBooking::find($escrow->reference_id);
        if ($booking) {
            $this->tell($booking, 'job_released', 'ค่างาน '.self::baht($escrow->payee_amount).' เข้ากระเป๋าคนรับงานแล้ว (หัก GP '.self::baht($escrow->gp_amount).')');
        }
    }

    /**
     * ข้อมูลสำหรับแสดงผลทั้งเว็บและแอป
     *
     * @param  string  $viewer  BookingIntakePresenter::CUSTOMER | PROVIDER
     * @return array<string, mixed>|null งานที่ยังไม่มีเรื่องเงินให้แสดง = null
     */
    public function present(ServiceBooking $booking, string $viewer): ?array
    {
        if (! $booking->isCallFee() || $booking->agreed_price === null) {
            return null;
        }

        $escrow = $this->of($booking);
        $current = $escrow && $escrow->status !== EscrowPayment::REFUNDED;
        $canPay = ! $current && $this->blockedReason($booking) === null;
        if (! $escrow && ! $canPay) {
            return null;
        }

        $amount = round((float) ($current ? $escrow->amount : $booking->agreed_price), 2);
        $percent = $current ? (float) $escrow->gp_percent : EscrowService::gpPercent(self::KIND);
        $share = EscrowService::split($amount, $percent);
        $customer = $viewer === BookingIntakePresenter::CUSTOMER;
        $started = in_array($booking->status, self::CONFIRMABLE, true);
        $held = $escrow?->status === EscrowPayment::HELD;

        return [
            'state' => $escrow?->status ?? 'none',
            'amount' => $amount,
            'gp_percent' => $percent,
            'gp_amount' => $current && $escrow->gp_amount !== null ? round((float) $escrow->gp_amount, 2) : $share['gp'],
            'provider_amount' => $current && $escrow->payee_amount !== null ? round((float) $escrow->payee_amount, 2) : $share['payee'],
            'refunded_amount' => $escrow ? round((float) $escrow->refunded_amount, 2) : 0.0,
            'release_hours' => self::releaseHours(),
            'release_due_at' => $held ? $escrow->release_due_at?->toIso8601String() : null,
            'settled_at' => $escrow?->settled_at?->toIso8601String(),
            'can_pay' => $customer && $canPay,
            // ยอดใช้ได้ของลูกค้า (ไม่รวมเงินที่ล็อก) ไว้บอกก่อนกดว่าต้องเติมเพิ่มไหม
            'wallet_available' => $customer && $canPay ? round((float) $booking->user?->wallet?->availableAmount(), 2) : null,
            'can_confirm' => $customer && $held && $started,
            'can_report' => $customer && $held && $started,
            'can_return' => ! $customer && (bool) $escrow?->isOpen(),
        ];
    }

    /** บอกคนรับงานหลังกดจบงานว่าเงินมาทางไหน */
    public function doneText(ServiceBooking $booking): string
    {
        $escrow = $this->of($booking);

        return match ($escrow?->status) {
            EscrowPayment::HELD => 'จบงานแล้ว ลูกค้ายืนยันเมื่อไร ค่างานเข้ากระเป๋าทันที ถ้าลูกค้าไม่กดอะไร ระบบจ่ายให้ใน '.self::releaseHours().' ชั่วโมง',
            EscrowPayment::DISPUTED => 'จบงานแล้ว ค่างานพักไว้จนกว่าทีมงานจะตัดสินเรื่องที่ลูกค้าแจ้ง',
            EscrowPayment::RELEASED => 'จบงานแล้ว ค่างานเข้ากระเป๋าไปแล้ว',
            default => 'จบงานแล้ว รับค่างานจากลูกค้าโดยตรงได้เลย',
        };
    }

    public static function baht(mixed $amount): string
    {
        $value = round((float) $amount, 2);

        return number_format($value, floor($value) === $value ? 0 : 2).' บาท';
    }

    /** แจ้งเตือน + บรรทัดในแชตของงาน — ส่งไม่ออกต้องไม่กระทบเงินที่เดินไปแล้ว */
    private function tell(ServiceBooking $booking, string $event, string $line, bool $customer = false): void
    {
        try {
            if ($customer) {
                $this->notifications->pushToCustomer($booking, $event);
            } elseif ($booking->provider) {
                $this->notifications->pushToProvider($booking, $booking->provider, $event);
            }
            app(OrderChatService::class)->postBookingLine($booking, $line);
        } catch (\Throwable $e) {
            Log::warning('Service booking: job payment notice failed', ['booking_id' => $booking->id, 'event' => $event, 'error' => $e->getMessage()]);
        }
    }
}
