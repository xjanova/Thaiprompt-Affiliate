<?php

namespace App\Services\Eve\Product;

use App\Models\EveProductDraft;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\MlmGlobalSetting;
use App\Models\MlmPlan;
use App\Models\Product;
use App\Services\FreshMarketService;
use App\Services\Pricing\PricingEngine;
use App\Services\Seller\SellerProductService;

/**
 * เสนอราคาขายจาก "ต้นทุน + กำไรที่อยากได้" โดยถามตัวคำนวณราคากลางของระบบทุกครั้ง
 *
 * ไม่มีเลข % อยู่ในไฟล์นี้ — GP, VAT และเงินที่กัน PV ออก มาจาก PricingEngine ตัวเดียวกับหน้าเพิ่มสินค้า
 */
class ProductPricing
{
    /** ปรับราคาหาจุดที่กำไรถึงเป้าได้ไม่เกินกี่รอบ */
    private const MAX_STEPS = 25;

    private ?int $pvPlan = null;

    public function __construct(
        private readonly SellerProductService $products,
        private readonly PricingEngine $engine,
        private readonly FreshMarketService $fresh,
    ) {}

    /**
     * ราคาทั้งหมดของร่างนี้ — null = ข้อมูลยังไม่พอคิดราคา
     *
     * @return array{store_price: float, suggested: bool, online_price: float, customer_pays: float, seller_net: float, profit: ?float, gp_amount: float, vat_included: float, max_pv: float}|null
     */
    public function quote(EveProductDraft $draft): ?array
    {
        $price = $draft->field('price');
        if ($price !== null) {
            return $this->at($draft, (float) $price) + ['suggested' => false];
        }

        $target = $this->targetProfit($draft);
        $suggested = $target === null ? null : $this->suggest($draft, $target);

        return $suggested === null ? null : $this->at($draft, $suggested) + ['suggested' => true];
    }

    /** กำไรที่ร้านอยากได้เป็นบาทต่อชิ้น (บอกเป็น % = คิดจากต้นทุน) */
    public function targetProfit(EveProductDraft $draft): ?float
    {
        $cost = $draft->field('cost');
        $profit = $draft->field('profit');
        if ($cost === null || $profit === null) {
            return null;
        }

        return round($draft->field('profit_unit') === 'percent' ? (float) $cost * (float) $profit / 100 : (float) $profit, 2);
    }

    /**
     * ราคาร้านต่ำสุด (บาทเต็ม) ที่ขายออนไลน์แล้วกำไรไม่ต่ำกว่าเป้า
     */
    public function suggest(EveProductDraft $draft, float $targetProfit): ?float
    {
        $cost = (float) $draft->field('cost');
        $price = max(1.0, ceil(round($cost + $targetProfit, 2)));

        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            $gap = round($targetProfit - $this->profitAt($draft, $price), 2);
            if ($gap <= 0) {
                break;
            }
            $price += max(1.0, ceil($gap));
            if ($price > SellerProductService::MAX_PRICE) {
                return null;
            }
        }
        if ($this->profitAt($draft, $price) < $targetProfit - 0.005) {
            return null;
        }

        // ก้าวข้ามไปเกิน → ถอยลงทีละบาทจนพอดี
        while ($price > 1 && $this->profitAt($draft, $price - 1) >= $targetProfit) {
            $price--;
        }

        return $price;
    }

    /** ร้านนี้ให้ PV ได้ไหม (ตลาดไทยพร้อมไม่มีระบบแนะนำ · ไม่มีแผนให้เก็บ PV = ไม่ถาม ไม่ทวนของที่บันทึกไม่ได้) */
    public function usesPv(EveProductDraft $draft): bool
    {
        return $draft->channel === EveProductDraft::CHANNEL_SHOP && $this->engine->mlmEnabled() && $this->pvPlanId() !== null;
    }

    /** แผนที่ใช้เก็บ PV ของสินค้า — ลำดับเดียวกับหน้าเพิ่มสินค้าเดิมและ checkout */
    public function pvPlanId(): ?int
    {
        return $this->pvPlan ??= (int) (MlmGlobalSetting::get('default_mlm_plan_id', 0)
            ?: MlmPlan::where('is_default', true)->value('id')
            ?: MlmPlan::where('is_active', true)->value('id')) ?: null;
    }

    private function profitAt(EveProductDraft $draft, float $price): float
    {
        $quote = $this->at($draft, $price);

        return $quote['profit'] ?? round($quote['seller_net'] - (float) $draft->field('cost'), 2);
    }

    /**
     * @return array{store_price: float, online_price: float, customer_pays: float, seller_net: float, profit: ?float, gp_amount: float, vat_included: float, max_pv: float}
     */
    private function at(EveProductDraft $draft, float $price): array
    {
        $price = round($price, 2);
        $cost = $draft->field('cost');
        $costOption = ['cost_per_unit' => $cost !== null && (float) $cost > 0 ? (float) $cost : null];

        if ($draft->isFresh()) {
            $seller = FreshMarketSeller::find($draft->shop_id);
            $probe = new FreshMarketListing(['seller_id' => $draft->shop_id]);
            $probe->setRelation('seller', $seller);
            $online = $this->engine->channelPreview($price, $this->fresh->gpRateFor($probe), true, $costOption + ['mlm_enabled' => false, 'pv' => 0], [PricingEngine::CHANNEL_ONLINE])[PricingEngine::CHANNEL_ONLINE];
        } else {
            $subject = (new Product)->forceFill(['seller_id' => $draft->user_id, 'store_id' => $draft->shop_id, 'pv_value' => 0]);
            $pv = $this->usesPv($draft) ? (float) ($draft->field('pv') ?? 0) : 0.0;
            $online = $this->products->storePriceQuote($subject, $price, $costOption + ['pv' => $pv])['channels'][PricingEngine::CHANNEL_ONLINE];
        }

        return [
            'store_price' => $price,
            'online_price' => (float) $online['unit_price'],
            'customer_pays' => (float) $online['customer_pays'],
            'seller_net' => (float) $online['seller_net'],
            'profit' => $online['profit'] !== null ? (float) $online['profit'] : null,
            'gp_amount' => (float) $online['gp_amount'],
            'vat_included' => (float) $online['vat_included'],
            'max_pv' => $this->usesPv($draft) ? SellerProductService::maxSellerPv($price) : 0.0,
        ];
    }
}
