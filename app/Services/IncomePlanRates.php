<?php

namespace App\Services;

use App\Models\FortuneTellingSetting;
use App\Models\MlmGlobalSetting;
use App\Models\Rank;
use App\Models\VendorPackage;
use App\Models\WalletSetting;
use App\Services\Escrow\EscrowService;
use App\Services\Gifts\GiftSettings;
use App\Services\Pricing\NewShopGpFree;
use App\Services\Pricing\PricingEngine;
use App\Services\Seller\SellerProductService;
use App\Services\ServiceTrades\JobPayments;
use App\Services\ServiceTrades\TradeCatalog;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;

/**
 * อัตราของแผนรายได้ทั้งหมดในที่เดียว — อ่านจากค่าตั้งจริงที่ระบบใช้จ่ายเงิน
 *
 * หน้าจำลองรายได้ หน้าจำลองปันผล และห้องเรียนใช้ชุดนี้ร่วมกัน
 * แอดมินแก้อัตราเมื่อไร ตัวเลขทุกหน้าเปลี่ยนตามทันที ห้ามพิมพ์อัตราซ้ำไว้ในหน้าเว็บหรือใน JS
 *
 * ⚠️ หน้าจำลองต้องใช้ forAudience() ไม่ใช่ all() — ส่วนแบ่งผู้จัดการเขตเห็นเฉพาะคีย์แมนขึ้นไป ส่วนแบ่ง CEO เห็นเฉพาะ CEO/แอดมิน
 *    ห้องเรียนใช้ all() ได้: เรื่องผู้จัดการเขตเปิดให้ทุกคนเรียน เพื่อให้นักธุรกิจเห็นขั้นถัดไป (เจ้าของสั่ง 2026-12-26) · all() ไม่แยกส่วนของ CEO
 *    (เจ้าของสั่ง 2026-12-26 — ดู IncomePlanAudience) และห้ามส่งรายชื่อ/รหัสผู้รับเงินออกไป
 */
class IncomePlanRates
{
    public function __construct(
        private readonly PricingEngine $pricing,
        private readonly DeliveryFeeCalculator $delivery,
        private readonly GpSplitService $gpSplit,
        private readonly ConsumerTreeReadService $consumerTree,
        private readonly GiftSettings $gifts,
        private readonly WithdrawalTaxService $tax,
        private readonly TradeCatalog $trades,
    ) {}

    /**
     * อัตราทั้งหมด พร้อมส่งให้หน้าเว็บ
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return [
            'shop' => $this->shop(),
            'rider' => $this->rider(),
            'pv' => $this->pv(),
            'gp' => $this->gp(),
            'trip' => $this->trip(),
            'fortune' => $this->fortune(),
            'gifts' => $this->gifts(),
            'service' => $this->service(),
            'withdraw' => $this->withdraw(),
        ];
    }

    /**
     * อัตราทั้งหมดเท่าที่กลุ่มนี้มีสิทธิ์เห็น — ก้อนที่ไม่มีสิทธิ์เห็นรวมอยู่ใน gp.system โดยไม่มีคีย์ของตัวเอง
     *
     * @param  string  $audience  IncomePlanAudience::MEMBER | KEYMAN | LEAD
     * @return array<string, array<string, mixed>>
     */
    public function forAudience(string $audience): array
    {
        $rates = $this->all();
        $config = $this->gpSplit->config();
        $gp = $rates['gp'];
        unset($gp['zone'], $gp['system']);

        $seesZone = in_array($audience, [IncomePlanAudience::KEYMAN, IncomePlanAudience::LEAD], true);
        if ($seesZone) {
            $gp['zone'] = $config['keymen_percent'];
        }
        if ($audience === IncomePlanAudience::LEAD) {
            $gp['lead'] = $config['ceo_percent'];
        }
        $gp['system'] = round(100 - $gp['team'] - ($gp['zone'] ?? 0) - ($gp['lead'] ?? 0), 4);

        $rates['gp'] = $gp;

        return $rates;
    }

    /**
     * ค่าเที่ยวไรเดอร์และค่าหิ้ว — กี่ % ของส่วนที่ระบบหักถูกนำมาแบ่งด้วยสัดส่วนเดียวกับ GP (ที่เหลือเป็นของแพลตฟอร์ม)
     *
     * @return array{enabled: bool, pool: float, errand_open: bool, errand_min: float}
     */
    public function trip(): array
    {
        return [
            'enabled' => $this->gpSplit->config()['enabled'] && GpSplitService::riderFeeSince() !== null,
            'pool' => (float) GpSplitService::RIDER_FEE_POOL_PERCENT,
            'errand_open' => $this->delivery->boolSetting('rider.errand_enabled'),
            'errand_min' => $this->delivery->floatSetting('rider.errand_min_fee'),
        ];
    }

    /**
     * ร้านค้า — GP บวกบนราคาร้าน ร้านได้ราคาร้านเต็ม · buyer_vat = VAT ที่รวมในราคาออนไลน์ของร้านที่จด VAT เท่านั้น
     *
     * @return array{free_months: int, fresh_rate: float, packages: array<int, array{slug: string, name: string, price: float, rate: float}>, buyer_vat: float, pv_max_percent: float}
     */
    public function shop(): array
    {
        $packages = VendorPackage::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['package_slug', 'package_name', 'price', 'commission_rate', 'sort_order'])
            ->map(fn (VendorPackage $p) => [
                'slug' => (string) $p->package_slug,
                'name' => (string) $p->package_name,
                'price' => (float) $p->price,
                'rate' => (float) $p->commission_rate,
            ])
            ->values()
            ->all();

        // ยังไม่มีแพ็กเกจในระบบ → ใช้อัตราเริ่มต้นของร้าน e-commerce
        if ($packages === []) {
            $packages[] = ['slug' => 'free', 'name' => 'Free', 'price' => 0.0, 'rate' => $this->pricing->defaultGpRate()];
        }

        return [
            'free_months' => NewShopGpFree::MONTHS,
            'fresh_rate' => PricingEngine::FRESH_MARKET_GP_RATE,
            'packages' => $packages,
            'buyer_vat' => $this->pricing->buyerVatRate(),
            'pv_max_percent' => SellerProductService::MAX_SELLER_PV_PERCENT,
        ];
    }

    /**
     * ไรเดอร์ — ค่าส่งตามระยะทาง ส่วนแบ่งไรเดอร์ และค่าของหนัก
     *
     * @return array<string, float>
     */
    public function rider(): array
    {
        $f = fn (string $key): float => $this->delivery->floatSetting('rider.'.$key);

        return [
            'base' => $f('base_fee'),
            'per_km' => $f('per_km_fee'),
            'free_km' => $f('free_km'),
            'min' => $f('min_fee'),
            'share' => min(100.0, max(0.0, $f('rider_share_percent'))),
            'max_km' => $this->delivery->maxDistanceKm(),
            'heavy_kg' => $f('weight_free_kg'),
            'heavy_fee' => $f('weight_fee_per_kg'),
        ];
    }

    /**
     * ค่าแนะนำจากการซื้อของในทีม 5 ชั้น (คิดจาก PV) + ตัวคูณยศ
     *
     * @return array<string, mixed>
     */
    public function pv(): array
    {
        $maxMultiplier = (float) MlmGlobalSetting::get('max_rank_bonus_multiplier', 5.0);

        return [
            'enabled' => (bool) MlmGlobalSetting::get('mlm_enabled', true) && (bool) MlmGlobalSetting::get('unilevel_enabled', true),
            'levels' => $this->consumerTree->rates(),
            'per_pv' => (float) MlmGlobalSetting::get('commission_per_pv', 1),
            'max_per_level' => MlmGlobalSetting::positiveCap('unilevel_max_commission_per_level'),
            'cap_percent' => (float) MlmGlobalSetting::get('max_commission_percentage', 50),
            'own_pv' => (bool) MlmGlobalSetting::get('volume_retention_enabled', true)
                ? (float) MlmGlobalSetting::get('volume_retention_monthly_pv', 100)
                : 0.0,
            'grace_days' => (int) MlmGlobalSetting::get('volume_retention_grace_days', 7),
            'ranks' => Rank::query()
                ->where('is_active', true)
                ->orderBy('level')
                ->get(['name', 'name_th', 'level', 'bonus_multiplier', 'min_referrals', 'min_sales'])
                ->map(fn (Rank $r) => [
                    'name' => (string) ($r->name_th ?: $r->name),
                    'multiplier' => (float) $r->bonus_multiplier > 0 ? min((float) $r->bonus_multiplier, $maxMultiplier) : 1.0,
                    'referrals' => (int) $r->min_referrals,
                    'sales' => (float) $r->min_sales,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * ส่วนแบ่ง GP (system รวมส่วนของบริษัททั้งหมด) + สัดส่วนของแต่ละชั้นในก้อนสายงาน (รวมกันได้ 100)
     *
     * @return array{enabled: bool, system: float, zone: float, team: float, levels: array<int, array{level: int, share: float}>}
     */
    public function gp(): array
    {
        $config = $this->gpSplit->config();
        $sum = array_sum(array_column($config['management_levels'], 'percentage'));

        return [
            'enabled' => $config['enabled'],
            'system' => round($config['platform_percent'] + $config['ceo_percent'], 4),
            'zone' => $config['keymen_percent'],
            'team' => $config['management_percent'],
            'levels' => $sum > 0
                ? array_map(fn (array $row) => ['level' => $row['level'], 'share' => round($row['percentage'] / $sum * 100, 6)], $config['management_levels'])
                : [],
        ];
    }

    /**
     * ค่าแนะนำดูดวง — จำนวนเงินต่อบิลตามราคาบิลตัวอย่าง
     *
     * @return array{bill: float, condition: string, level1: float, level2: float}
     */
    public function fortune(): array
    {
        $settings = FortuneTellingSetting::getGlobalSettings();
        $bill = $settings->fortuneExampleBillPrice();

        return [
            'bill' => $bill,
            'condition' => $settings->fortuneFlatConditionText(),
            'level1' => $settings->getFortuneLevel1Amount($bill),
            'level2' => $settings->getFortuneLevel2Amount($bill),
        ];
    }

    /**
     * ของขวัญในไลฟ์และทิป — ผู้รับได้กี่ %
     *
     * @return array{gift: float, tip: float}
     */
    public function gifts(): array
    {
        return [
            'gift' => round(100 - $this->gifts->stickerFeePercent(), 2),
            'tip' => round(100 - $this->gifts->tipFeePercent(), 2),
        ];
    }

    /**
     * เรียกช่าง/บริการ — ลูกค้าจ่ายค่าเรียกให้ระบบต่อบิล ส่วนค่างานสองฝ่ายตกลงกันเอง
     * - จ่ายกันเอง: ผู้ให้บริการได้เต็มจำนวน ไม่ผ่านกระเป๋า จึงไม่มีค่าธรรมเนียมหรือภาษีตอนถอน
     * - จ่ายผ่านแพลตฟอร์ม: หัก GP job_gp% จากผู้ให้บริการ ที่เหลือเข้ากระเป๋า
     *
     * @return array{call_fee: float, job_gp: float, release_hours: int, platform_pay: bool}
     */
    public function service(): array
    {
        return [
            'call_fee' => $this->trades->fee(),
            'job_gp' => EscrowService::gpPercent(EscrowService::SERVICE_JOB),
            'release_hours' => JobPayments::releaseHours(),
            'platform_pay' => JobPayments::enabled(),
        ];
    }

    /**
     * ถอนเงิน — ค่าธรรมเนียม ขั้นต่ำ/สูงสุด และภาษีตามที่มาของเงิน
     *
     * @return array<string, mixed>
     */
    public function withdraw(): array
    {
        $rates = $this->tax->rates() ?? [];

        return [
            'min' => (float) WalletSetting::get('withdrawal_min_amount', 100),
            'max' => (float) WalletSetting::get('withdrawal_max_amount', 100000),
            'fee_free_below' => (float) WalletSetting::get('withdrawal_fee_free_below', 0),
            'fee_type' => (string) WalletSetting::get('withdrawal_fee_type', 'percentage'),
            'fee' => (float) WalletSetting::get('withdrawal_fee_amount', 0),
            'fee_min' => (float) WalletSetting::get('withdrawal_fee_min', 0),
            'fee_max' => (float) WalletSetting::get('withdrawal_fee_max', 999999),
            'tax' => [
                'general' => (float) ($rates[WalletIncomeSource::GENERAL] ?? 0),
                'fresh' => (float) ($rates[WalletIncomeSource::FRESH] ?? 0),
                'rider' => (float) ($rates[WalletIncomeSource::RIDER] ?? 0),
                'shop' => (float) ($rates[WalletIncomeSource::SHOP] ?? 0),
                'shop_no_vat' => (float) ($rates[WalletIncomeSource::SHOP_NO_VAT] ?? 0),
            ],
        ];
    }
}
