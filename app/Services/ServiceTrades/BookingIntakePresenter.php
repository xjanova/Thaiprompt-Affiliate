<?php

namespace App\Services\ServiceTrades;

use App\Models\ServiceBooking;
use App\Services\Shop\ExpressDeliveryService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * ข้อมูลงานตามอาชีพสำหรับแสดงผล (เว็บ + แอป · ลูกค้า + ผู้ให้บริการ) — ทางเดียวที่ส่ง intake ออกไปได้
 *
 * 🛡️ ผู้ให้บริการที่ยังไม่รับงานเห็นแค่พอให้ตัดสินใจ: ข้อที่ตั้งเป็น private (สุขภาพ ทะเบียนรถ ชื่อผู้รับ)
 *    โน้ตของลูกค้า และที่อยู่ปลายทางเต็ม เปิดให้หลังรับงานเท่านั้น
 */
class BookingIntakePresenter
{
    public const CUSTOMER = 'customer';

    public const PROVIDER = 'provider';

    /** ลิงก์รูปอายุ (นาที) */
    private const PHOTO_TTL_MINUTES = 60;

    public function __construct(private readonly TradeCatalog $catalog, private readonly JobPayments $payments) {}

    /**
     * @param  string  $viewer  customer | provider
     * @return array<string, mixed>|null งานรุ่นเดิม (ไม่มีคำตอบตามอาชีพ) = null
     */
    public function present(ServiceBooking $booking, string $viewer): ?array
    {
        $intake = $booking->intake;
        if (! is_array($intake)) {
            return null;
        }

        $isProvider = $viewer === self::PROVIDER;
        $open = ! $isProvider || $this->providerSeesAll($booking);
        $trade = $this->catalog->forSlug($intake['trade'] ?? null);

        $answers = [];
        $hidden = 0;
        foreach ((array) ($intake['answers'] ?? []) as $answer) {
            if (! $open && ! empty($answer['private'])) {
                $hidden++;

                continue;
            }
            $answers[] = ['key' => (string) $answer['key'], 'label' => (string) $answer['label'], 'text' => (string) $answer['text']];
        }

        $topics = array_values((array) ($intake['topics'] ?? []));
        $labels = array_column($topics, 'label');

        return [
            'trade' => $trade['slug'],
            'name' => $booking->display_name,
            'provider_word' => $booking->provider_word,
            'headline' => $labels !== [] ? implode(', ', $labels) : $booking->display_name,
            'urgent' => $booking->isUrgentNow(),
            'when_text' => $booking->scheduled_at_formatted,
            'online' => ($intake['mode'] ?? null) === 'online',
            'place' => (string) ($intake['place'] ?? 'onsite'),
            'place_label' => $this->placeLabel($trade, $intake),
            'topics' => $topics,
            'answers' => $answers,
            'hidden_answers' => $hidden,
            'has_hidden_notes' => ! $open && filled($booking->customer_notes),
            'notes' => $open ? $booking->customer_notes : null,
            'photos' => $this->photoUrls($booking),
            'destination' => $this->destination($trade, $intake, $open),
            'reference_price' => $intake['reference_price'] ?? null,
            'steps' => $trade['steps'],
            // ลูกค้าเห็นวิธีเตรียมตัว · ผู้ให้บริการเห็นรายการที่ควรถามและเตรียม
            'checklist' => $isProvider ? $trade['check'] : $trade['ready'],
            'safety' => $trade['safety'],
            'fee' => round((float) $booking->total_amount, 2),
            // held = ล็อกไว้รอคนรับงาน · taken = ตัดแล้ว · returned = คืนแล้ว · null = ยังไม่จ่าย
            'fee_state' => match (true) {
                $booking->payment_status === 'refunded' => 'returned',
                $booking->payment_status !== 'paid' => null,
                isset($booking->metadata['call_fee_settled']) || $booking->isAccepted() || $booking->status === 'completed' => 'taken',
                default => 'held',
            },
            'fee_refunded' => $booking->payment_status === 'refunded',
            'cancel_keeps_fee' => $booking->keepsCallFeeWhenCancelledBy('customer'),
            'agreement' => $this->agreement($booking, $viewer),
            'agreed_price' => $booking->agreed_price !== null ? round((float) $booking->agreed_price, 2) : null,
            // ค่างานที่จ่ายผ่านแพลตฟอร์ม (null = ยังไม่มีราคา หรือจ่ายกันเอง)
            'payment' => $this->payments->present($booking, $viewer),
            'can_propose' => $booking->isCallFee() && $booking->isAccepted(),
            'can_chat' => $booking->isAccepted(),
            // 📦 งานส่งของด่วนของร้านค้า: คนส่งเห็นเลขคำสั่งซื้อและรหัสที่ต้องยื่นให้ร้าน · ลูกค้าได้ลิงก์กลับไปหน้าคำสั่งซื้อ (งานทั่วไป = null)
            'order' => $this->order($booking, $isProvider),
            'can_withdraw' => $isProvider && $booking->isCallFee() && in_array($booking->status, ['provider_accepted', 'provider_on_way'], true),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function order(ServiceBooking $booking, bool $isProvider): ?array
    {
        if (! $booking->order_id || ! $booking->order) {
            return null;
        }

        return $isProvider
            ? app(ExpressDeliveryService::class)->forCourier($booking)
            : ['id' => (int) $booking->order_id, 'order_number' => (string) $booking->order->order_number, 'url' => route('orders.show', $booking->order_id)];
    }

    /** ผู้ให้บริการเห็นข้อมูลเต็ม: รับงานแล้ว (รวมงานที่จบ/ถูกยกเลิกหลังรับ) */
    public function providerSeesAll(ServiceBooking $booking): bool
    {
        return $booking->isAccepted()
            || ($booking->provider_accepted_at !== null && in_array($booking->status, ['completed', 'cancelled'], true));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function agreement(ServiceBooking $booking, string $viewer): ?array
    {
        $a = $booking->agreement;
        if (! is_array($a) || empty($a['status'])) {
            return null;
        }

        return [
            'status' => $a['status'],
            'by' => $a['by'] ?? null,
            'mine' => ($a['by'] ?? null) === $viewer,
            'price' => $a['price'] ?? null,
            'scheduled_at' => $a['scheduled_at'] ?? null,
            'note' => $a['note'] ?? null,
            'proposed_at' => $a['proposed_at'] ?? null,
            'can_respond' => $booking->isAccepted() && $a['status'] === 'proposed' && ($a['by'] ?? null) !== $viewer,
        ];
    }

    /**
     * ลิงก์รูปที่ลูกค้าแนบ (ลงชื่อ อายุสั้น — เปิดได้ทั้งในแอปและเว็บโดยไม่ต้องล็อกอินซ้ำ)
     *
     * @return array<int, string>
     */
    public function photoUrls(ServiceBooking $booking): array
    {
        $urls = [];
        foreach (array_keys((array) ($booking->intake['photos'] ?? [])) as $index) {
            $urls[] = URL::temporarySignedRoute('service-calls.photo', now()->addMinutes(self::PHOTO_TTL_MINUTES), [
                'booking' => $booking->id,
                'index' => $index,
            ]);
        }

        return $urls;
    }

    /** ที่อยู่ไฟล์ของรูปที่ $index (ไม่มี/ถูกลบแล้ว = null) */
    public function photoPath(ServiceBooking $booking, int $index): ?string
    {
        $path = $booking->intake['photos'][$index] ?? null;

        return is_string($path) && Storage::disk('local')->exists($path) ? $path : null;
    }

    /**
     * ตัดที่อยู่ให้เหลือแค่ย่าน (2 ส่วนท้าย) สำหรับผู้ให้บริการที่ยังไม่รับงาน
     */
    public static function roughArea(string $address): ?string
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,\s]{2,}|,/u', $address) ?: [])));

        // พิมพ์ติดกันไม่มีจุลภาค → แยกด้วยช่องว่าง
        if (count($parts) < 2) {
            $parts = array_values(array_filter(preg_split('/\s+/u', trim($address)) ?: []));
        }

        return match (true) {
            $parts === [] => null,
            count($parts) < 3 => 'ดูที่อยู่ได้หลังรับงาน',
            default => implode(' ', array_slice($parts, -2)),
        };
    }

    private function placeLabel(array $trade, array $intake): string
    {
        return match ($intake['place'] ?? 'onsite') {
            'roadside' => 'จุดที่รถอยู่',
            'route' => (string) ($trade['route_labels'][0] ?? 'ต้นทาง'),
            default => ($intake['mode'] ?? null) === 'online' ? 'ออนไลน์' : 'สถานที่',
        };
    }

    /**
     * @return array{label: string, address: ?string, latitude: ?float, longitude: ?float}|null
     */
    private function destination(array $trade, array $intake, bool $open): ?array
    {
        $d = $intake['destination'] ?? null;
        if (! is_array($d)) {
            return null;
        }

        $lat = $d['latitude'] ?? null;
        $lng = $d['longitude'] ?? null;

        return [
            'label' => (string) ($trade['route_labels'][1] ?? 'ปลายทาง'),
            'address' => $open ? (string) $d['address'] : self::roughArea((string) $d['address']),
            'latitude' => $lat === null ? null : ($open ? (float) $lat : round((float) $lat, 2)),
            'longitude' => $lng === null ? null : ($open ? (float) $lng : round((float) $lng, 2)),
        ];
    }
}
