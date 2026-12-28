<?php

namespace App\Services\Sourcing;

use App\Models\MarketplaceProduct;
use App\Models\MlmGlobalSetting;
use App\Services\Pricing\PricingEngine;
use App\Support\SourcingSettings;

/**
 * ทุนจากต้นทาง → ราคาขายของเรา + กำไรจริงหลัง VAT + PV ที่จ่ายได้โดยไม่เกินกำไร
 */
class SourcingPricing
{
    /** @var array<string, mixed>|null */
    private ?array $settings = null;

    public function __construct(private readonly PricingEngine $engine) {}

    /**
     * @param  float  $cost  ราคาสินค้าที่ต้นทาง
     * @param  float  $shipping  ค่าส่งของต้นทาง
     * @param  float|null  $markup  กำไร % เฉพาะแคมเปญ (null = ค่ากลาง)
     * @return array{price: float, shipping_fee: float, vat: float, profit: float, pv: float}
     *
     * @example quote(265, 38) ที่กำไร 20% รวมค่าส่ง → ราคา 364 บาท (303 × 1.2 ปัดขึ้น)
     */
    public function quote(float $cost, float $shipping, ?float $markup = null): array
    {
        $s = $this->settings ??= SourcingSettings::all();
        $base = $this->base($cost, $shipping);

        // กำไรขั้นต่ำคิดหลังหัก VAT แล้ว: ตั้งกำไรไว้ต่ำแค่ไหนก็ต้องไม่ขายขาดทุน
        $vatFactor = 1 + $this->vatRate() / 100;
        $floor = $s['vat_claimable'] ? $base + $s['min_profit'] * $vatFactor : ($base + $s['min_profit']) * $vatFactor;
        $price = max($base * (1 + ($markup ?? $s['markup_percent']) / 100), $s['vat_add'] ? $floor / $vatFactor : $floor);
        if ($s['vat_add']) {
            $price *= $vatFactor;
        }
        // ปัดเศษทศนิยมสะสมก่อนปัดขึ้น (120.00000001 ต้องไม่กลายเป็น 121)
        $price = round(MarketplaceProduct::applyRounding(round($price, 2), $s['rounding']), 2);
        $profit = $this->profitAt($price, $base);

        return [
            'price' => $price,
            'shipping_fee' => $this->shippingIncluded() ? 0.0 : round($shipping, 2),
            'vat' => $this->vatDue($price, $base),
            'profit' => $profit,
            'pv' => $this->pvFor($profit),
        ];
    }

    /** ทุนที่ราคาขายต้องครอบคลุม (รวมค่าส่งเมื่อเราส่งฟรี) */
    public function base(float $cost, float $shipping): float
    {
        return round($cost + ($this->shippingIncluded() ? $shipping : 0), 2);
    }

    public function shippingIncluded(): bool
    {
        return ($this->settings ??= SourcingSettings::all())['shipping_mode'] === 'included';
    }

    /** กำไรจริงเมื่อขายที่ราคานี้ (หลังหัก VAT) — ใช้ตรวจราคาที่แอดมินตั้งเอง */
    public function profitAt(float $price, float $base): float
    {
        return round($price - $this->vatDue($price, $base) - $base, 2);
    }

    /** PV ที่จ่ายได้จากกำไรเท่านี้ */
    public function pvFor(float $profit): float
    {
        // ส่วนแบ่งสายงานใช้ % เดียวกับสินค้า Lazada แบบ affiliate แต่คิดจากกำไรจริง จึงจ่ายเกินกำไรไม่ได้
        $share = max(0.0, min(100.0, (float) MlmGlobalSetting::get('lazada_affiliate_dividend_percent', 50)));

        return $profit > 0 ? floor($profit * $share / max(0.01, $this->engine->commissionPerPv())) / 100 : 0.0;
    }

    private function vatDue(float $price, float $base): float
    {
        $rate = $this->vatRate();
        $vat = round($price * $rate / (100 + $rate), 2);

        return ($this->settings ??= SourcingSettings::all())['vat_claimable'] ? max(0.0, round($vat - $base * $rate / (100 + $rate), 2)) : $vat;
    }

    private function vatRate(): float
    {
        return $this->engine->officialShopVatRegistered() ? (float) $this->engine->buyerVatRate() : 0.0;
    }
}
