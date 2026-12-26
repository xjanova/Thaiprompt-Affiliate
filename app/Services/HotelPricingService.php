<?php

namespace App\Services;

use App\Models\Hotel;
use App\Models\HotelSpecialOffer;
use App\Models\RoomType;
use App\Services\Pricing\PricingEngine;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * คำนวณราคาจองห้องพัก
 *
 * 🧭 เจ้าของสั่ง 2026-12-19: โรงแรมไม่มี "ค่าบริการ" แยก — GP คือส่วนที่แพลตฟอร์มบวกบนราคาห้องให้อัตโนมัติ
 *  - ราคาที่แขกเห็น = ราคาห้องที่โรงแรมตั้ง × (1 + GP%) — แขกไม่เห็น GP แยก เห็นแค่ราคาห้อง + VAT
 *  - VAT 7% = (ราคาที่แขกเห็น − ส่วนลด) × 7% (ปิด VAT ผู้ซื้อในค่าตั้ง = 0)
 *  - โรงแรมได้รับ = ยอดหลังส่วนลด − GP (ไม่มีส่วนลด = ราคาห้องเต็ม)
 * ทุกตัวเลขมาจาก PricingEngine ชุดเดียวกับร้านค้า
 */
class HotelPricingService
{
    private ?PricingEngine $engine = null;

    private function engine(): PricingEngine
    {
        return $this->engine ??= app(PricingEngine::class);
    }

    /**
     * คำนวณราคาจองทั้งหมด
     *
     * คืนค่า (ยอดเงินทุกตัวปัดสตางค์):
     *  room_price = ราคาที่แขกเห็นเฉลี่ยต่อห้องต่อคืน, subtotal = ราคาห้องที่แขกเห็นรวม (รวม GP แล้ว),
     *  tax_amount = VAT, service_charge = 0 (เลิกใช้), discount_amount, total_amount,
     *  hotel_subtotal = ราคาห้องที่โรงแรมตั้งรวม, platform_gp_rate, platform_gp_amount, hotel_net_amount
     */
    public function calculateBookingPrice(
        RoomType $roomType,
        $checkIn,
        $checkOut,
        $rooms = 1,
        $adults = 2,
        $children = 0,
        $promoCode = null
    ) {
        // Calculate room price
        $roomPrice = $this->calculateRoomPrice(
            $roomType,
            $checkIn,
            $checkOut,
            $rooms,
            $adults,
            $children
        );

        $engine = $this->engine();
        $hotel = $roomType->hotel;
        $gpRate = $engine->gpRateForHotel($hotel);

        // ราคาที่แขกเห็น = ราคาห้องที่โรงแรมตั้ง + GP (บวกให้อัตโนมัติ)
        $hotelSubtotal = round((float) $roomPrice, 2);
        $subtotal = $engine->onlinePrice($hotelSubtotal, $gpRate);

        // ส่วนลดจากโปรของโรงแรม คิดบนราคาที่แขกเห็น ไม่เกินยอดห้อง
        $discount = 0.0;
        if ($promoCode) {
            $discount = (float) $this->applyPromoCode(
                $roomType,
                $promoCode,
                $checkIn,
                $checkOut,
                $subtotal
            );
        }
        $discount = round(min(max(0.0, $discount), $subtotal), 2);

        // VAT บนยอดหลังส่วนลด · ไม่มีค่าบริการแยก (GP อยู่ในราคาห้องแล้ว ห้ามคิดซ้ำ)
        $taxable = round($subtotal - $discount, 2);
        $tax = $engine->buyerVat($taxable);
        $total = round($taxable + $tax, 2);

        // เงินที่โรงแรมได้ = ยอดหลังส่วนลด − GP (สูตร markup เดียวกับร้านค้า)
        $split = $engine->breakdown($taxable, 1, [
            'gp_rate' => $gpRate,
            'gp_mode' => PricingEngine::GP_MODE_MARKUP,
            'mlm_enabled' => false,
            'vat_registered' => false,
        ]);

        $nights = max(1, Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut)));

        return [
            'room_price' => round($subtotal / max(1, (int) $rooms) / $nights, 2), // ราคาที่แขกเห็นต่อห้องต่อคืน (เฉลี่ย)
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'service_charge' => 0.0,
            'discount_amount' => $discount,
            'total_amount' => $total,
            'hotel_subtotal' => $hotelSubtotal,
            'platform_gp_rate' => $gpRate,
            'platform_gp_amount' => $split->gp_amount,
            'hotel_net_amount' => $split->seller_net,
            'currency' => 'THB',
            'breakdown' => $this->getPriceBreakdown(
                $roomType,
                $checkIn,
                $checkOut,
                $rooms,
                $adults,
                $children
            ),
        ];
    }

    /**
     * Calculate room price for date range
     */
    protected function calculateRoomPrice(
        RoomType $roomType,
        $checkIn,
        $checkOut,
        $rooms = 1,
        $adults = 2,
        $children = 0
    ) {
        $period = CarbonPeriod::create($checkIn, $checkOut)->excludeEndDate();
        $totalPrice = 0;

        foreach ($period as $date) {
            $datePrice = $roomType->getPriceForDate($date->format('Y-m-d'));
            $totalPrice += $datePrice * $rooms;
        }

        // Add extra charges for adults
        if ($adults > $roomType->max_adults) {
            $extraAdults = $adults - $roomType->max_adults;
            $nights = Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));
            $totalPrice += $extraAdults * $roomType->extra_adult_price * $nights * $rooms;
        }

        // Add extra charges for children
        if ($children > $roomType->max_children) {
            $extraChildren = $children - $roomType->max_children;
            $nights = Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));
            $totalPrice += $extraChildren * $roomType->extra_child_price * $nights * $rooms;
        }

        return $totalPrice;
    }

    /**
     * Get detailed price breakdown by date
     */
    public function getPriceBreakdown(
        RoomType $roomType,
        $checkIn,
        $checkOut,
        $rooms = 1,
        $adults = 2,
        $children = 0
    ) {
        $period = CarbonPeriod::create($checkIn, $checkOut)->excludeEndDate();
        $breakdown = [];
        // รายการที่แขกเห็น = ราคาที่บวก GP แล้ว
        $engine = $this->engine();
        $gpRate = $engine->gpRateForHotel($roomType->hotel);

        foreach ($period as $date) {
            $dateStr = $date->format('Y-m-d');
            $price = $engine->onlinePrice((float) $roomType->getPriceForDate($dateStr), $gpRate);

            $breakdown[] = [
                'date' => $dateStr,
                'day_name' => $date->format('l'),
                'is_weekend' => $date->isWeekend(),
                'price_per_room' => $price,
                'rooms' => $rooms,
                'subtotal' => $price * $rooms,
            ];
        }

        // Add extra charges
        $extraCharges = [];

        if ($adults > $roomType->max_adults) {
            $extraAdults = $adults - $roomType->max_adults;
            $nights = count($breakdown);
            $extraCharges[] = [
                'type' => 'extra_adults',
                'description' => "Extra {$extraAdults} adult(s)",
                'amount' => $engine->onlinePrice($extraAdults * (float) $roomType->extra_adult_price * $nights * $rooms, $gpRate),
            ];
        }

        if ($children > $roomType->max_children) {
            $extraChildren = $children - $roomType->max_children;
            $nights = count($breakdown);
            $extraCharges[] = [
                'type' => 'extra_children',
                'description' => "Extra {$extraChildren} child(ren)",
                'amount' => $engine->onlinePrice($extraChildren * (float) $roomType->extra_child_price * $nights * $rooms, $gpRate),
            ];
        }

        return [
            'nights' => $breakdown,
            'extra_charges' => $extraCharges,
            'total_nights' => count($breakdown),
        ];
    }

    /**
     * Apply promo code
     */
    protected function applyPromoCode(
        RoomType $roomType,
        $code,
        $checkIn,
        $checkOut,
        $subtotal
    ) {
        $offer = HotelSpecialOffer::where('hotel_id', $roomType->hotel_id)
            ->where('code', $code)
            ->active()
            ->first();

        if (! $offer) {
            return 0;
        }

        // Validate offer
        $nights = Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));

        if (! $offer->isValid($checkIn, $checkOut, $roomType->id, $subtotal)) {
            return 0;
        }

        // Calculate discount
        return $offer->calculateDiscount($subtotal);
    }

    /**
     * Get available offers for booking
     */
    public function getAvailableOffers(
        RoomType $roomType,
        $checkIn,
        $checkOut,
        $subtotal
    ) {
        return HotelSpecialOffer::where('hotel_id', $roomType->hotel_id)
            ->active()
            ->get()
            ->filter(function ($offer) use ($checkIn, $checkOut, $roomType, $subtotal) {
                return $offer->isValid($checkIn, $checkOut, $roomType->id, $subtotal);
            })
            ->map(function ($offer) use ($subtotal) {
                return [
                    'id' => $offer->id,
                    'name' => $offer->name,
                    'code' => $offer->code,
                    'description' => $offer->description,
                    'discount_type' => $offer->discount_type,
                    'discount_value' => $offer->discount_value,
                    'discount_amount' => $offer->calculateDiscount($subtotal),
                ];
            });
    }

    /**
     * ฉีด PricingEngine (เทสต์)
     */
    public function setEngine(PricingEngine $engine): static
    {
        $this->engine = $engine;

        return $this;
    }

    /**
     * ตัวช่วยตั้งราคาห้องสำหรับโรงแรม/แอดมิน: ราคาห้องที่โรงแรมตั้ง → แขกจ่ายเท่าไร และโรงแรมได้เท่าไร
     *
     * @return array{hotel_price: float, gp_rate: float, gp_label: string, guest_price: float, buyer_vat: float, guest_pays: float, gp_amount: float, hotel_net: float}
     */
    public function pricePreview(float $hotelPrice, ?Hotel $hotel): array
    {
        $engine = $this->engine();
        $info = $engine->gpRateInfoForHotel($hotel);
        $row = $engine->channelPreview($hotelPrice, $info['rate'], false, ['mlm_enabled' => false, 'vat_on_top' => true], [PricingEngine::CHANNEL_ONLINE])[PricingEngine::CHANNEL_ONLINE];

        return [
            'hotel_price' => round(max(0.0, $hotelPrice), 2),
            'gp_rate' => $info['rate'],
            'gp_label' => $info['label_th'],
            'guest_price' => $row['unit_price'],
            'buyer_vat' => $row['buyer_vat'],
            'guest_pays' => $row['customer_pays'],
            'gp_amount' => $row['gp_amount'],
            'hotel_net' => $row['seller_net'],
        ];
    }

    /**
     * Calculate average nightly rate
     */
    public function calculateAverageNightlyRate(
        RoomType $roomType,
        $checkIn,
        $checkOut
    ) {
        $period = CarbonPeriod::create($checkIn, $checkOut)->excludeEndDate();
        $totalPrice = 0;
        $nights = 0;

        foreach ($period as $date) {
            $totalPrice += (float) $roomType->getPriceForDate($date->format('Y-m-d'));
            $nights++;
        }

        // ราคาเฉลี่ยที่แขกเห็น (บวก GP แล้ว)
        return $nights > 0 ? $this->engine()->hotelGuestPrice($totalPrice / $nights, $roomType->hotel) : 0;
    }
}
