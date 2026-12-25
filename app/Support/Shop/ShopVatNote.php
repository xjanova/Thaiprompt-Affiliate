<?php

namespace App\Support\Shop;

use App\Services\Pricing\PricingEngine;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;

/**
 * 🧾 ข้อความบอกร้านว่า VAT / หัก ณ ที่จ่าย มีผลกับร้านอย่างไร (เจ้าของสั่ง 2026-12-25)
 *
 * ใช้ชุดเดียวทุกหน้า: ฟอร์มสินค้า วางแผนราคา ตั้งค่าร้าน และแอปผู้ขาย — ตัวเลข % มาจากค่าตั้งของระบบเสมอ
 */
class ShopVatNote
{
    /**
     * @param  bool  $registered  ร้านจด VAT หรือไม่
     * @return array{title: string, note: string}
     */
    public static function for(bool $registered): array
    {
        $engine = app(PricingEngine::class);

        if (! $registered) {
            return [
                'title' => 'ร้านไม่ได้จด VAT',
                'note' => self::withholdingReason() ?? 'ระบบไม่คิด VAT กับลูกค้า',
            ];
        }

        if ($engine->buyerVatRate() > 0) {
            return [
                'title' => 'VAT '.self::percent($engine->buyerVatRate()).'% รวมในราคาที่ลูกค้าเห็นแล้ว',
                'note' => 'ระบบบวก VAT ลงในราคาสินค้าและค่าส่งให้เอง ลูกค้าไม่จ่ายเพิ่มตอนชำระ แพลตฟอร์มนำส่งให้ ไม่หักจากเงินร้าน',
            ];
        }

        $rate = self::percent($engine->vatRate());

        return [
            'title' => 'ร้านจดทะเบียน VAT',
            'note' => 'ระบบถอด VAT '.$rate.'/'.self::percent(100 + $engine->vatRate()).' ออกจากยอดขายก่อนโอนให้ร้าน',
        ];
    }

    /**
     * เหตุผลหัก ณ ที่จ่ายของร้านไม่จด VAT (null = แอดมินปิดการหักภาษี หรืออ่านค่าตั้งไม่ได้ — หน้าร้านต้องไม่ล้มเพราะข้อความนี้)
     */
    private static function withholdingReason(): ?string
    {
        try {
            return app(WithdrawalTaxService::class)->reasonFor(WalletIncomeSource::SHOP_NO_VAT);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.');
    }
}
