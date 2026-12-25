<?php

namespace App\Services\Pricing;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\MlmGlobalSetting;
use App\Models\MlmProductPv;
use App\Models\Product;
use App\Models\Setting;
use App\Models\VendorStore;
use App\Services\VendorSubscriptionService;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * เครื่องคำนวณราคากลางของระบบ (แหล่งเดียวของสูตร GP / VAT / ค่าแนะนำ / เงินสุทธิผู้ขาย)
 *
 * เดิมมีสูตร 4 ชุดที่ไม่ตรงกัน (ตัวจำลองในฟอร์มสินค้า, CheckoutController, OrderDistributionService,
 * CalculatesEarnings) ทำให้ผู้ขายเห็นรายได้ไม่ตรงกับที่ได้จริง — ทุกจุดต้องเรียกคลาสนี้แทน
 *
 * 🧭 กติกาช่องทางขาย (เจ้าของสั่ง 2026-12-19 — ห้ามเปลี่ยนโดยไม่ถาม):
 *  - ร้านตั้ง "ราคาร้าน" (= ราคารับที่ร้าน/ขายหน้าร้าน) — products.store_price / fresh_market_listings.store_price / room_types.base_price
 *  - ออนไลน์ (ส่งไรเดอร์/พัสดุ, จองโรงแรม): แพลตฟอร์มบวก GP เพิ่มให้อัตโนมัติ ราคาออนไลน์ = ราคาร้าน × (1 + GP%)
 *    ลูกค้าไม่เห็น GP แยก · ร้านได้ราคาร้านเต็ม (GP ไม่ได้หักจากร้าน)
 *  - รับที่ร้านผ่านแอป / ขายหน้าร้าน (POS): ใช้ราคาร้าน ไม่มี GP
 *
 * 🧾 VAT ตามการจดทะเบียนของร้าน (เจ้าของสั่ง 2026-12-25 — ห้ามเปลี่ยนโดยไม่ถาม):
 *  - ร้านจด VAT: ราคาที่ลูกค้าเห็นในแอป/เว็บ "รวม VAT แล้ว" (products.price = ราคาร้าน + GP + VAT) ตอนชำระไม่บวกเพิ่มอีก
 *    ร้านยังได้ราคาร้านเต็ม · รับที่ร้าน = ราคาร้าน + VAT · POS ขายราคาร้าน แล้วหัก VAT 7/107 จากเงินร้าน (แพลตฟอร์มนำส่งแทน)
 *    ขอใบกำกับภาษีที่แพลตฟอร์มชำระแล้วผ่านระบบ (platform_vat_records) ได้ครั้งเดียวต่อรายการ กันเคลมซ้ำ
 *  - ร้านไม่จด VAT: ไม่คิดและไม่แสดง VAT ทุกช่องทาง · หัก ณ ที่จ่าย 3% ตอนร้านถอนเงินแทน (WalletIncomeSource::SHOP_NO_VAT)
 *    ตัวอย่าง ราคาร้าน 105 GP 10%: ร้านจด VAT ลูกค้าเห็นและจ่าย 123.59 · ร้านไม่จด VAT ลูกค้าเห็นและจ่าย 115.50
 *  - ตลาดไทยพร้อม: ไม่มี VAT ทุกกรณี (ทั้งออนไลน์และหน้าร้าน)
 *  - โรงแรม/จองบริการ: VAT ยังบวกบนยอดชำระเหมือนเดิม (buyerVat) · โรงแรมไม่มี "ค่าบริการ" แยก
 *    GP คือส่วนที่บวกบนราคาห้อง (ห้ามคิดทั้งค่าบริการและ GP ซ้ำ)
 *
 * สูตร (ต่อ 1 รายการสินค้า):
 *  1. ยอดขาย = ราคาต่อหน่วยที่ลูกค้าจ่าย × จำนวน
 *  2. VAT ในราคา (ร้านจด VAT) = ยอดขาย × 7/107 → ฐานคิด GP/ค่าแนะนำ = ยอดขาย − VAT (ร้านไม่จด VAT = 0)
 *     ออเดอร์ก่อน 2026-12-25: VAT บวกบนยอดชำระของทุกร้าน (orders.vat_included = 0) จึงไม่อยู่ในราคา = 0 ที่นี่
 *  3. GP: โหมด markup (ค่าเริ่มต้น) = ฐาน × GP/(100+GP) (= ส่วนที่บวกเพิ่มบนราคาร้าน)
 *         โหมด inclusive (ออเดอร์เก่าก่อน 2026-12-19) = ยอดขาย × GP%
 *  4. ค่าแนะนำ = เฉพาะเมื่อเปิดระบบแนะนำ: PV ต่อชิ้น × จำนวน × บาทต่อ PV
 *     (ไม่มี PV → ใช้ pricing.referral_pool_percent % ของยอดขาย ซึ่งค่าเริ่มต้น = 0)
 *     และไม่เกิน max_commission_percentage % ของยอดขาย และไม่เกินยอดที่เหลือหลังหัก GP+VAT
 *  5. ค่าธรรมเนียมรับชำระ = ยอดขาย × อัตรา% (ถ้ามี)
 *  6. ผู้ขายได้สุทธิ = ยอดขาย − GP − VAT(ถ้าหัก) − ค่าแนะนำ − ค่าธรรมเนียม − เงินคืนที่ร้านออก − ค่าส่งที่ร้านออก
 *  7. แพลตฟอร์มได้สุทธิ = GP − เงินคืนที่แพลตฟอร์มออก
 *
 * ใช้งาน: app(PricingEngine::class) — ไม่ผูกเป็น singleton เพื่อให้ค่าตั้งใหม่มีผลทันที
 * (ค่าตั้งถูก memo ไว้ต่อ instance เท่านั้น)
 */
class PricingEngine
{
    // ===== ค่าเริ่มต้น (ใช้เมื่อยังไม่มีค่าใน settings) =====
    public const DEFAULT_GP_RATE = 15.0;

    public const DEFAULT_MIN_GP_RATE = 5.0;

    public const DEFAULT_VAT_RATE = 7.0;

    public const DEFAULT_REFERRAL_POOL_PERCENT = 0.0;

    public const DEFAULT_REFERRAL_POOL_CAP_PERCENT = 50.0;

    /**
     * GP ตลาดไทยพร้อม = 10% คงที่ทุกร้าน (เจ้าของสั่ง 2026-12-23) — ตลาดไทยพร้อมไม่ขายแพ็กเกจ
     * ไม่มีค่าตั้งใดเปลี่ยนได้ (pricing.fresh_market_gp_rate, fee_mode, สมาชิกรายเดือน, platform_fee_percentage ไม่มีผลแล้ว)
     */
    public const FRESH_MARKET_GP_RATE = 10.0;

    public const MAX_RATE = 100.0;

    // ===== คีย์ settings (ตาราง settings, group 'pricing') =====
    public const KEY_DEFAULT_GP_RATE = 'pricing.default_gp_rate';

    public const KEY_MIN_GP_RATE = 'pricing.min_gp_rate';

    public const KEY_VAT_RATE = 'pricing.vat_rate';

    public const KEY_REFERRAL_POOL_PERCENT = 'pricing.referral_pool_percent';

    public const KEY_FRESH_MARKET_GP_RATE = 'pricing.fresh_market_gp_rate';

    public const KEY_OFFICIAL_SHOP_VAT_REGISTERED = 'pricing.official_shop_vat_registered';

    /**
     * ลูกค้าเป็นผู้จ่าย VAT (boolean, ค่าเริ่มต้นเปิด) — แพลตฟอร์มเป็นผู้นำส่ง
     * สินค้าของร้านจด VAT: รวม VAT ไว้ในราคาที่ลูกค้าเห็น (2026-12-25) · โรงแรม/จองบริการ: บวกบนยอดชำระ (2026-12-16)
     * เปิดอยู่ = ไม่ถอด VAT 7/107 ออกจากเงินร้านอีก (กันคิด VAT ซ้ำสองรอบ)
     */
    public const KEY_BUYER_VAT_ENABLED = 'pricing.buyer_vat_enabled';

    /**
     * แคมเปญพิเศษ "ฟรีค่า GP ทุกร้านทั้งระบบ" (boolean, ปกติปิด) — เปิดอยู่ = GP 0% ทุกสินค้า ยกเว้นสินค้าที่แอดมินตั้ง admin_gp_rate ไว้
     * ⚠️ ไม่ใช่กติการ้านใหม่ฟรีเดือนแรก อันนั้นนับแยกทีละร้านที่ NewShopGpFree
     */
    public const KEY_GP_FREE = 'pricing.gp_free';

    /** วันสิ้นสุดแคมเปญ (ว่าง = ไม่มีกำหนด / "YYYY-MM-DD" = ฟรีถึงสิ้นวันนั้น) */
    public const KEY_GP_FREE_UNTIL = 'pricing.gp_free_until';

    // ===== คีย์ที่อ่านจากแหล่งอื่น (prefix บอกตาราง) =====
    public const KEY_MLM_ENABLED = 'mlm:mlm_enabled';

    public const KEY_COMMISSION_PER_PV = 'mlm:commission_per_pv';

    public const KEY_MAX_COMMISSION_PERCENT = 'mlm:max_commission_percentage';

    public const KEY_DEFAULT_MLM_PLAN_ID = 'mlm:default_mlm_plan_id';

    // ===== แหล่งที่มาของอัตรา GP =====
    public const GP_SOURCE_OFFICIAL = 'official_shop';

    public const GP_SOURCE_ADMIN = 'admin_override';

    public const GP_SOURCE_PACKAGE = 'package';

    public const GP_SOURCE_STORE = 'store';

    public const GP_SOURCE_DEFAULT = 'default';

    public const GP_SOURCE_PROMO = 'launch_promo';

    /** ร้านใหม่ฟรีค่า GP เดือนแรก (นับแยกทีละร้าน) */
    public const GP_SOURCE_NEW_SHOP_FREE = 'new_shop_free';

    // ===== วิธีคิด GP =====
    /** GP บวกเพิ่มบนราคาร้าน (ค่าเริ่มต้นตั้งแต่ 2026-12-19) — GP = ยอดขาย × r/(100+r) */
    public const GP_MODE_MARKUP = 'markup';

    /** GP รวมอยู่ในราคาแล้ว (ออเดอร์เก่า) — GP = ยอดขาย × r% */
    public const GP_MODE_INCLUSIVE = 'inclusive';

    // ===== ช่องทางขาย =====
    /** ออนไลน์: ส่งไรเดอร์ / ส่งพัสดุ / จองโรงแรม → ราคาออนไลน์ (ราคาร้าน + GP · ร้านจด VAT รวม VAT แล้ว) */
    public const CHANNEL_ONLINE = 'online';

    /** สั่งในแอปแล้วรับที่ร้าน → ราคาร้าน ไม่มี GP (ร้านจด VAT รวม VAT แล้ว) */
    public const CHANNEL_PICKUP = 'pickup';

    /** ขายหน้าร้านผ่าน POS → ราคาร้าน ไม่มี GP ไม่บวก VAT ที่หน้าร้าน · ร้านจด VAT หัก VAT 7/107 จากเงินร้าน */
    public const CHANNEL_POS = 'pos';

    /** ตัวอ่านค่าตั้ง fn(string $key, mixed $default): mixed — ฉีดได้ในเทสต์ */
    private ?Closure $settingResolver;

    /** ตัวหา user_id ของร้านทางการ fn(): ?int — ฉีดได้ในเทสต์ */
    private ?Closure $officialSellerIdResolver;

    /** @var array<string, mixed> memo ค่าตั้งภายใน instance */
    private array $settingCache = [];

    private bool $officialSellerResolved = false;

    private ?int $officialSellerId = null;

    /** @var array<int, VendorStore|null> memo ร้านตาม seller_id */
    private array $storeBySeller = [];

    /** @var array<int, VendorStore|null> memo ร้านตาม store_id (หน้าที่คิดหลายสินค้าไม่ query ร้านซ้ำทีละแถว) */
    private array $storeById = [];

    private ?NewShopGpFree $newShopGpFree = null;

    public function __construct(?Closure $settingResolver = null, ?Closure $officialSellerIdResolver = null)
    {
        $this->settingResolver = $settingResolver;
        $this->officialSellerIdResolver = $officialSellerIdResolver;
    }

    // =====================================================================
    // อัตรา GP
    // =====================================================================

    /**
     * อัตรา GP (%) ของสินค้า e-commerce
     *
     * ลำดับอำนาจ: ร้านทางการ (0) → admin_gp_rate ที่แอดมินตั้ง → แคมเปญฟรีทั้งระบบ (0) → ร้านใหม่ฟรีเดือนแรก (0)
     * → อัตราตามแพ็กเกจร้าน → vendor_stores.commission_rate (ร้านที่ไม่มีแพ็กเกจ, แอดมินตั้ง) → pricing.default_gp_rate
     * แล้วบีบไม่ให้ต่ำกว่า pricing.min_gp_rate — ค่า products.commission_rate ที่ผู้ขายส่งมาไม่ถูกใช้
     */
    public function gpRateForProduct(Product $product): float
    {
        return $this->gpRateInfoForProduct($product)['rate'];
    }

    /**
     * อัตรา GP พร้อมที่มา (ไว้แสดงให้ผู้ขาย/แอดมินเห็นว่าทำไมได้อัตรานี้)
     *
     * @return array{rate: float, source: string, label_th: string, clamped: bool}
     */
    public function gpRateInfoForProduct(Product $product): array
    {
        if ($this->isOfficialProduct($product)) {
            return [
                'rate' => 0.0,
                'source' => self::GP_SOURCE_OFFICIAL,
                'label_th' => 'สินค้าร้านทางการของแพลตฟอร์ม ไม่มีค่า GP',
                'clamped' => false,
            ];
        }

        $adminRate = $product->getAttribute('admin_gp_rate');
        if ($adminRate !== null && $adminRate !== '' && is_numeric($adminRate)) {
            return $this->clampGp((float) $adminRate, self::GP_SOURCE_ADMIN, 'อัตรา GP ที่แอดมินกำหนดให้สินค้านี้');
        }

        // แคมเปญฟรีทั้งระบบ → ทับอัตราตามแพ็กเกจ/ร้าน/ค่ากลาง (ไม่บีบขึ้นเป็นขั้นต่ำ)
        if ($this->gpPromoActive()) {
            return [
                'rate' => 0.0,
                'source' => self::GP_SOURCE_PROMO,
                'label_th' => $this->gpPromoLabel(),
                'clamped' => false,
            ];
        }

        $store = $this->storeForProduct($product);

        // ร้านใหม่ฟรีเดือนแรก (นับทีละร้าน) — ไม่บีบขึ้นเป็นขั้นต่ำเหมือนกัน
        $freeUntil = $this->newShopGpFree()->activeUntil($store);
        if ($freeUntil !== null) {
            return [
                'rate' => 0.0,
                'source' => self::GP_SOURCE_NEW_SHOP_FREE,
                'label_th' => NewShopGpFree::label($freeUntil),
                'clamped' => false,
            ];
        }

        return $this->regularGpRateInfoForStore($store);
    }

    /**
     * GP 0% เพราะช่วงฟรี (แคมเปญทั้งระบบ หรือเดือนแรกของร้านใหม่) — ไม่ใช่เพราะร้านทางการ/แอดมินตั้งเป็น 0
     */
    public static function isFreeGpSource(?string $source): bool
    {
        return in_array($source, [self::GP_SOURCE_PROMO, self::GP_SOURCE_NEW_SHOP_FREE], true);
    }

    /**
     * อัตรา GP ปกติของร้าน e-commerce (ไม่นับแคมเปญและเดือนฟรี) = อัตราที่ร้านจะใช้หลังหมดช่วงฟรี
     * แพ็กเกจร้าน → อัตราที่แอดมินตั้งให้ร้าน → อัตรามาตรฐาน แล้วบีบไม่ให้ต่ำกว่าขั้นต่ำ
     *
     * @return array{rate: float, source: string, label_th: string, clamped: bool}
     */
    public function regularGpRateInfoForStore(?VendorStore $store): array
    {
        if ($store !== null) {
            $package = $this->packageForStore($store);
            if ($package !== null && is_numeric($package->getAttribute('commission_rate'))) {
                return $this->clampGp(
                    (float) $package->getAttribute('commission_rate'),
                    self::GP_SOURCE_PACKAGE,
                    'อัตรา GP ตาม'.$package->nameInSentence()
                );
            }

            if (is_numeric($store->getAttribute('commission_rate'))) {
                return $this->clampGp(
                    (float) $store->getAttribute('commission_rate'),
                    self::GP_SOURCE_STORE,
                    'อัตรา GP ของร้าน (กำหนดโดยแอดมิน)'
                );
            }
        }

        return $this->clampGp($this->defaultGpRate(), self::GP_SOURCE_DEFAULT, 'อัตรา GP มาตรฐานของแพลตฟอร์ม');
    }

    /**
     * อัตรา GP (%) ของสินค้าตลาดไทยพร้อม
     *
     * แคมเปญฟรีทั้งระบบ (0) → ร้านใหม่ฟรีเดือนแรก (0) → 10% คงที่ — ค่า commission_rate บน listing และค่าตั้งอื่นไม่ถูกใช้
     * listing เปล่าที่ไม่มีร้าน (หน้าแอดมิน/หน้าแนะนำ ใช้ถามอัตรากลาง) = 10%
     */
    public function gpRateForFreshListing(FreshMarketListing $listing): float
    {
        return $this->gpRateForFreshSeller($this->sellerOfFreshListing($listing));
    }

    /**
     * อัตรา GP (%) ของร้านตลาดไทยพร้อมตอนนี้
     */
    public function gpRateForFreshSeller(?FreshMarketSeller $seller): float
    {
        if ($this->gpPromoActive() || $this->newShopGpFree()->activeUntil($seller) !== null) {
            return 0.0;
        }

        return self::FRESH_MARKET_GP_RATE;
    }

    /**
     * สถานะค่า GP ของร้าน e-commerce หนึ่งร้าน (ใช้ร่วมกันทุกหน้าของร้าน แอดมิน และ API)
     *
     * @return array{rate: float, free: bool, free_until: ?\Illuminate\Support\Carbon, reason: ?string, days_left: ?int, pending: bool, rate_after: float, rate_after_label: string, note: string}
     */
    public function gpStateForStore(?VendorStore $store): array
    {
        // ร้านทางการของแพลตฟอร์มไม่มีค่า GP อยู่แล้ว ไม่เกี่ยวกับแคมเปญหรือเดือนฟรี
        if ($store !== null && $store->isPlatformStore()) {
            return [
                'rate' => 0.0, 'free' => false, 'free_until' => null, 'reason' => null, 'days_left' => null, 'pending' => false,
                'rate_after' => 0.0, 'rate_after_label' => 'ร้านทางการของแพลตฟอร์ม', 'note' => 'ร้านทางการของแพลตฟอร์มไม่มีค่า GP',
            ];
        }

        return $this->gpState($store, fn (?Carbon $freeEndsAt): array => $this->storeRateAfter($store, $freeEndsAt));
    }

    /**
     * อัตราที่ร้าน e-commerce จะโดนจริงหลังหมดช่วงฟรี "ถ้าไม่จ่ายเงินเพิ่ม"
     *
     * ร้านที่กำลังทดลองใช้ หรือแพ็กเกจที่จ่ายไว้หมดรอบก่อน/พร้อมช่วงฟรี จะถูกปรับเป็นแพ็กเกจฟรี (expireDueStores)
     * → บอกอัตราของแพ็กเกจฟรีเป็นหลัก แล้วบอกต่อว่าถ้าจ่ายค่าแพ็กเกจจะเป็นเท่าไร (เดิมบอก 7% แล้ววันจริงโดน 15%)
     *
     * @param  Carbon|null  $freeEndsAt  วันหมดช่วงฟรี (null = ไม่มีช่วงฟรีให้รอหมด → อัตราที่ใช้อยู่ตอนนี้)
     * @return array{rate: float, label: string, hint: string}
     */
    private function storeRateAfter(?VendorStore $store, ?Carbon $freeEndsAt): array
    {
        $current = $this->regularGpRateInfoForStore($store);
        $package = $store !== null ? $this->packageForStore($store) : null;
        $byPackage = $current['source'] === self::GP_SOURCE_PACKAGE && $package !== null;
        $result = [
            'rate' => $current['rate'],
            'label' => $byPackage ? $package->nameInSentence() : 'อัตราของร้าน',
            'hint' => '',
        ];

        if ($store === null || $freeEndsAt === null) {
            return $result;
        }

        $subscriptions = app(VendorSubscriptionService::class);
        $packageEndsAt = $subscriptions->packageEndsAt($store);
        $fallback = $packageEndsAt !== null ? $subscriptions->freeFallbackPackage() : null;
        // ไม่มีวันจบ / ไม่มีแพ็กเกจฟรีให้กลับไปใช้ (ระบบคงแพ็กเกจเดิมไว้) → อัตราเดิมใช้ต่อ
        if ($fallback === null || ! is_numeric($fallback->getAttribute('commission_rate'))) {
            return $result;
        }

        $fallbackRate = $this->clampGp((float) $fallback->getAttribute('commission_rate'), self::GP_SOURCE_PACKAGE, '')['rate'];
        $sameRate = abs($fallbackRate - $current['rate']) < 0.005;
        $onTrial = $store->subscription_status === 'trial';

        if ($packageEndsAt->lessThanOrEqualTo($freeEndsAt)) {
            return [
                'rate' => $fallbackRate,
                'label' => $fallback->nameInSentence(),
                'hint' => $sameRate || ! $byPackage ? '' : ' ถ้า'.($onTrial ? 'ชำระค่า' : 'ต่ออายุ').$package->nameInSentence()
                    .' จะเป็น '.NewShopGpFree::rateText($current['rate']).'%',
            ];
        }

        // ทดลองใช้ยาวกว่าช่วงฟรี: ได้อัตราแพ็กเกจต่ออีกไม่กี่วันแล้วเปลี่ยน → บอกวันที่เปลี่ยนด้วย
        if ($onTrial && ! $sameRate) {
            $result['hint'] = ' ถ้าไม่ชำระค่าแพ็กเกจหลังทดลองใช้ถึงวันที่ '.$packageEndsAt->format('d/m/Y')
                .' จะเป็น '.NewShopGpFree::rateText($fallbackRate).'%';
        }

        return $result;
    }

    /**
     * สถานะค่า GP ของร้านตลาดไทยพร้อมหนึ่งร้าน (รูปแบบเดียวกับ gpStateForStore)
     *
     * @return array{rate: float, free: bool, free_until: ?\Illuminate\Support\Carbon, reason: ?string, days_left: ?int, pending: bool, rate_after: float, rate_after_label: string, note: string}
     */
    public function gpStateForFreshSeller(?FreshMarketSeller $seller): array
    {
        return $this->gpState($seller, fn (): array => [
            'rate' => self::FRESH_MARKET_GP_RATE,
            'label' => 'ตลาดไทยพร้อมอัตราเดียวทุกร้าน',
            'hint' => '',
        ]);
    }

    /**
     * ข้อเสนอค่า GP สำหรับคนที่ยังไม่มีร้าน e-commerce (หน้าสมัคร/แพ็กเกจ) — แคมเปญทั้งระบบเปิดอยู่ = พูดเรื่องแคมเปญก่อน
     *
     * @param  float|null  $packageRate  อัตราของแพ็กเกจที่กำลังแสดง (null = พูดรวมทุกแพ็กเกจ)
     */
    public function newStoreOfferText(?float $packageRate = null): string
    {
        return $this->gpPromoActive() ? $this->gpPromoLabel() : NewShopGpFree::storeRuleText($packageRate);
    }

    /**
     * ข้อเสนอค่า GP สำหรับคนที่ยังไม่มีร้านตลาดไทยพร้อม (หน้าแรกตลาดไทยพร้อม/หน้าแนะนำ/หน้าสมัคร)
     */
    public function newFreshShopOfferText(): string
    {
        return $this->gpPromoActive() ? $this->gpPromoLabel() : NewShopGpFree::freshRuleText();
    }

    /**
     * สถานะค่า GP สำหรับ API แอป (ชนิดข้อมูลพร้อมส่ง) — แอปแสดง gp_note ได้เลยโดยไม่ต้องแต่งประโยคเอง
     *
     * @param  array<string, mixed>  $state  จาก gpStateForStore / gpStateForFreshSeller
     * @return array{gp_rate: float, gp_free: bool, gp_free_until: ?string, gp_free_reason: ?string, gp_free_days_left: ?int, gp_free_pending: bool, gp_rate_after: float, gp_rate_after_label: string, gp_note: string}
     */
    public static function gpStatePayload(array $state): array
    {
        return [
            'gp_rate' => round((float) $state['rate'], 2),
            'gp_free' => (bool) $state['free'],
            'gp_free_until' => $state['free_until']?->toIso8601String(),
            'gp_free_reason' => $state['reason'],
            'gp_free_days_left' => $state['days_left'],
            'gp_free_pending' => (bool) $state['pending'],
            'gp_rate_after' => round((float) $state['rate_after'], 2),
            'gp_rate_after_label' => (string) $state['rate_after_label'],
            'gp_note' => (string) $state['note'],
        ];
    }

    /**
     * @param  Closure(?Carbon): array{rate: float, label: string, hint: string}  $rateAfter  อัตราหลังหมดช่วงฟรี (รับวันหมดช่วงฟรี · null = อัตราตอนนี้)
     * @return array{rate: float, free: bool, free_until: ?\Illuminate\Support\Carbon, reason: ?string, days_left: ?int, pending: bool, rate_after: float, rate_after_label: string, note: string}
     */
    private function gpState(VendorStore|FreshMarketSeller|null $shop, Closure $rateAfter): array
    {
        $months = $this->newShopGpFree();
        $campaign = $this->gpPromoActive();
        $campaignEnd = $campaign ? $this->gpPromoEndsAt() : null;
        $monthEnd = $months->activeUntil($shop);

        // ฟรีทั้งสองทางพร้อมกัน → นับอันที่หมดทีหลัง (แคมเปญไม่กำหนดวันสิ้นสุด = ไม่มีวันหมด)
        $byCampaign = $campaign && ($campaignEnd === null || $monthEnd === null || $campaignEnd->greaterThan($monthEnd));
        $free = $campaign || $monthEnd !== null;
        $until = $byCampaign ? $campaignEnd : $monthEnd;
        $pending = ! $free && $months->pending($shop);

        // ร้านที่ยังไม่เริ่มนับ: เร็วที่สุดที่ช่วงฟรีจะหมดคือเริ่มนับวันนี้
        $after = $rateAfter($pending ? NewShopGpFree::endFrom() : $until);
        $afterText = NewShopGpFree::rateText($after['rate']).'% ('.$after['label'].')'.$after['hint'];

        $note = match (true) {
            $free && $until !== null => 'ฟรีค่า GP ถึงวันที่ '.$until->format('d/m/Y').' จากนั้น '.$afterText,
            $free => 'ตอนนี้ฟรีค่า GP ทุกร้าน',
            $pending => NewShopGpFree::PENDING_NOTE.' จากนั้น '.$afterText,
            default => 'ค่า GP '.$afterText,
        };

        return [
            'rate' => $free ? 0.0 : $after['rate'],
            'free' => $free,
            'free_until' => $until,
            'reason' => $free ? ($byCampaign ? 'campaign' : 'new_shop') : null,
            'days_left' => $until !== null ? NewShopGpFree::daysLeft($until) : null,
            'pending' => $pending,
            'rate_after' => $after['rate'],
            'rate_after_label' => $after['label'],
            'note' => $note,
        ];
    }

    /**
     * อัตรา GP (%) ของโรงแรม — GP คือส่วนที่บวกบนราคาห้อง (ไม่มีค่าบริการแยก)
     *
     * แคมเปญฟรีทั้งระบบ → 0 · hotels.gp_rate ที่แอดมินตั้ง → อัตรามาตรฐาน แล้วบีบไม่ให้ต่ำกว่าขั้นต่ำ
     * (hotels.commission_rate คือค่าคอม Affiliate ไม่ใช่ GP)
     *
     * @return array{rate: float, source: string, label_th: string, clamped: bool}
     */
    public function gpRateInfoForHotel(?\App\Models\Hotel $hotel): array
    {
        if ($this->gpPromoActive()) {
            return ['rate' => 0.0, 'source' => self::GP_SOURCE_PROMO, 'label_th' => $this->gpPromoLabel(), 'clamped' => false];
        }

        $rate = $hotel?->getAttribute('gp_rate');
        if ($rate !== null && $rate !== '' && is_numeric($rate)) {
            return $this->clampGp((float) $rate, self::GP_SOURCE_ADMIN, 'อัตรา GP ของโรงแรม (แอดมินกำหนด)');
        }

        return $this->clampGp($this->defaultGpRate(), self::GP_SOURCE_DEFAULT, 'อัตรา GP มาตรฐานของแพลตฟอร์ม');
    }

    public function gpRateForHotel(?\App\Models\Hotel $hotel): float
    {
        return $this->gpRateInfoForHotel($hotel)['rate'];
    }

    /**
     * ราคาห้องที่แขกเห็น = ราคาที่โรงแรมตั้ง + GP
     */
    public function hotelGuestPrice(float $hotelPrice, ?\App\Models\Hotel $hotel): float
    {
        return $this->onlinePrice($hotelPrice, $this->gpRateForHotel($hotel));
    }

    // =====================================================================
    // คำนวณราคา
    // =====================================================================

    /**
     * คำนวณการแบ่งเงินของ 1 รายการ
     *
     * opts (ทุกตัวไม่บังคับ — ไม่ส่งมาจะใช้ค่าตั้งของระบบ):
     *  - gp_rate (float %)                 อัตรา GP
     *  - gp_mode ('markup'|'inclusive')    markup (ค่าเริ่มต้น) = ราคาต่อหน่วยคือราคาออนไลน์ที่บวก GP แล้ว GP = ยอดขาย × r/(100+r)
     *                                      inclusive = GP รวมในราคา GP = ยอดขาย × r% (ออเดอร์เก่าเท่านั้น)
     *  - vat_included (bool)               ราคารวม VAT ที่ลูกค้าจ่ายแล้ว (ร้านจด VAT ขายในแอป) → ถอด VAT ก่อน แล้วคิด GP/ค่าแนะนำจากยอดก่อน VAT
     *  - vat_withheld (bool)               หัก VAT 7/107 จากเงินร้านเพราะแพลตฟอร์มนำส่งแทน (ร้านจด VAT ขายหน้าร้าน POS)
     *  - shop_vat_registered (bool)        ร้านจด VAT หรือไม่ — channelOptions() ใช้เลือก vat_included / vat_withheld ตามช่องทาง
     *  - pv (float)                        PV ต่อชิ้น
     *  - mlm_enabled (bool)                เปิดระบบแนะนำ/MLM หรือไม่ (ปิด = ค่าแนะนำ 0)
     *  - commission_per_pv (float)         บาทต่อ 1 PV
     *  - referral_pool_percent (float %)   ค่าแนะนำ % ของยอดขาย ใช้เมื่อไม่มี PV เท่านั้น
     *  - referral_pool_cap_percent (float %) เพดานค่าแนะนำ % ของยอดขาย
     *  - vat_registered (bool)             ถอด VAT จากเงินร้านแบบเดิม (ปิด VAT ผู้ซื้อ — ค่าเริ่มต้น false)
     *  - vat_rate (float %)                อัตรา VAT
     *  - cashback_rate (float %)           เงินคืนลูกค้า % ของยอดขาย
     *  - cashback_funded_by ('platform'|'seller') ใครออกเงินคืน (ค่าเริ่มต้น platform)
     *  - shipping_fee (float)              ค่าส่งที่ลูกค้าจ่าย (ส่งผ่าน ไม่กระทบเงินผู้ขาย)
     *  - seller_shipping_subsidy (float)   ค่าส่งที่ร้านออกให้ (หักจากเงินผู้ขาย)
     *  - payment_fee_rate (float %)        ค่าธรรมเนียมรับชำระเงินที่หักจากผู้ขาย
     *  - cost_per_unit (float|null)        ต้นทุนต่อชิ้น → ได้ profit / margin_percent
     *
     * @throws InvalidArgumentException เมื่อราคาติดลบหรือจำนวน < 1
     */
    public function breakdown(float $unitPrice, int $qty, array $opts = []): PriceBreakdown
    {
        if (! is_finite($unitPrice) || $unitPrice < 0) {
            throw new InvalidArgumentException('ราคาต่อหน่วยต้องเป็นตัวเลขที่ไม่ติดลบ');
        }
        if ($qty < 1) {
            throw new InvalidArgumentException('จำนวนสินค้าต้องมีอย่างน้อย 1 ชิ้น');
        }

        // ----- อ่าน/ทำความสะอาดตัวเลือก -----
        $gpRate = $this->pct($opts['gp_rate'] ?? $this->defaultGpRate());
        $gpMode = ($opts['gp_mode'] ?? self::GP_MODE_MARKUP) === self::GP_MODE_INCLUSIVE
            ? self::GP_MODE_INCLUSIVE
            : self::GP_MODE_MARKUP;
        $vatIncluded = (bool) ($opts['vat_included'] ?? false);
        $vatWithheld = ! $vatIncluded && (bool) ($opts['vat_withheld'] ?? false);
        $mlmEnabled = array_key_exists('mlm_enabled', $opts)
            ? (bool) $opts['mlm_enabled']
            : $this->mlmEnabled();
        $pvPerUnit = $this->nonNegative($opts['pv'] ?? 0);
        $commissionPerPv = $this->nonNegative($opts['commission_per_pv'] ?? $this->commissionPerPv());
        $poolPercent = $this->pct($opts['referral_pool_percent'] ?? $this->referralPoolPercent());
        $poolCapPercent = $this->pct($opts['referral_pool_cap_percent'] ?? $this->referralPoolCapPercent());
        $vatRegistered = (bool) ($opts['vat_registered'] ?? false);
        $vatRate = ($vatRegistered || $vatWithheld || $vatIncluded) ? $this->pct($opts['vat_rate'] ?? $this->vatRate()) : 0.0;
        $cashbackRate = $this->pct($opts['cashback_rate'] ?? 0);
        $cashbackFundedBy = ($opts['cashback_funded_by'] ?? 'platform') === 'seller' ? 'seller' : 'platform';
        $shippingFee = $this->money($this->nonNegative($opts['shipping_fee'] ?? 0));
        $subsidy = $this->money($this->nonNegative($opts['seller_shipping_subsidy'] ?? 0));
        $paymentFeeRate = $this->pct($opts['payment_fee_rate'] ?? 0);
        $costPerUnit = isset($opts['cost_per_unit']) && is_numeric($opts['cost_per_unit'])
            ? $this->nonNegative($opts['cost_per_unit'])
            : null;

        $warnings = [];

        // 1. ยอดขาย
        $unitPrice = $this->money($unitPrice);
        $gross = $this->money($unitPrice * $qty);

        // 2. VAT (ราคารวม VAT แล้ว → ถอดออกด้วย r/(100+r)): ร้านจด VAT ขายในแอป / POS ที่แพลตฟอร์มนำส่งแทน / โหมดเดิม
        $vatAmount = $this->vatInPrice($gross, $vatRate);
        // VAT ที่ลูกค้าจ่ายมาในราคาไม่ใช่ยอดขาย → GP, ค่าแนะนำ, เงินคืน และ % กำไร คิดจากยอดก่อน VAT
        $salesBase = $vatIncluded ? $this->money($gross - $vatAmount) : $gross;

        // 3. GP — markup: ส่วนที่บวกเพิ่มบนราคาร้าน (ฐาน − ฐาน ÷ (1 + r)) / inclusive: % ของยอดขาย
        $gpAmount = $gpMode === self::GP_MODE_MARKUP
            ? $this->money($salesBase * $gpRate / (100 + $gpRate))
            : $this->money($salesBase * $gpRate / 100);

        // 4. ค่าแนะนำ — ปิดระบบ = 0, ไม่มี PV = % ที่แอดมินตั้ง (ค่าเริ่มต้น 0) ไม่ใช่ 100% แบบเดิม
        $pvTotal = 0.0;
        $pool = 0.0;
        $poolBasis = '';
        if ($mlmEnabled) {
            if ($pvPerUnit > 0) {
                $pvTotal = $this->money($pvPerUnit * $qty);
                $pool = $pvTotal * $commissionPerPv;
                $poolBasis = $this->fmt($pvTotal).' PV';
            } elseif ($poolPercent > 0) {
                $pool = $salesBase * $poolPercent / 100;
                $poolBasis = $this->fmt($poolPercent).'% ของยอดขาย';
            }

            $cap = min($salesBase * $poolCapPercent / 100, max(0.0, $gross - $gpAmount - $vatAmount));
            if ($pool > $cap + 0.000001) {
                $pool = $cap;
                $warnings[] = [
                    'code' => 'REFERRAL_POOL_CAPPED',
                    'message' => 'ค่าแนะนำถูกจำกัดไว้ไม่เกิน '.$this->fmt($poolCapPercent).'% ของยอดขาย และไม่เกินยอดที่เหลือหลังหัก GP และ VAT',
                ];
            }
            $pool = $this->money($pool);
        }

        // 5. เงินคืนลูกค้า / ค่าธรรมเนียมรับชำระ
        $cashback = $this->money($salesBase * $cashbackRate / 100);
        $paymentFee = $this->money($gross * $paymentFeeRate / 100);
        $sellerCashback = $cashbackFundedBy === 'seller' ? $cashback : 0.0;
        $platformCashback = $cashbackFundedBy === 'platform' ? $cashback : 0.0;

        // 6-7. สุทธิ
        $sellerNet = $this->money($gross - $gpAmount - $vatAmount - $pool - $paymentFee - $sellerCashback - $subsidy);
        $platformNet = $this->money($gpAmount - $platformCashback);
        $buyerTotal = $this->money($gross + $shippingFee);

        $costTotal = $costPerUnit !== null ? $this->money($costPerUnit * $qty) : null;
        $profit = $costTotal !== null ? $this->money($sellerNet - $costTotal) : null;
        $marginPercent = ($profit !== null && $salesBase > 0) ? round($profit / $salesBase * 100, 2) : null;

        // ----- คำเตือน -----
        if ($gross <= 0) {
            $warnings[] = ['code' => 'ZERO_PRICE', 'message' => 'ราคาสินค้าเป็น 0 บาท ร้านจะไม่มีรายได้จากรายการนี้'];
        }
        if ($sellerNet < 0) {
            $warnings[] = [
                'code' => 'SELLER_NET_NEGATIVE',
                'message' => 'ราคานี้ต่ำเกินไป หลังหักค่าต่างๆ แล้วร้านได้ติดลบ '.$this->fmtMoney(abs($sellerNet)).' บาท',
            ];
        }
        if ($profit !== null && $profit < 0) {
            $warnings[] = [
                'code' => 'BELOW_COST',
                'message' => 'ราคานี้ขาดทุน ร้านได้สุทธิ '.$this->fmtMoney($sellerNet).' บาท แต่ต้นทุน '.$this->fmtMoney((float) $costTotal).' บาท',
            ];
        }
        if ($platformNet < 0) {
            $warnings[] = [
                'code' => 'PLATFORM_NET_NEGATIVE',
                'message' => 'เงินคืนลูกค้าสูงกว่าค่า GP แพลตฟอร์มขาดทุนในรายการนี้',
            ];
        }

        // ----- บรรทัดแสดงผล (ค่าหักเป็นจำนวนติดลบ) -----
        $lines = [
            $this->line('gross', 'ยอดขาย ('.$this->fmtMoney($unitPrice).' บาท × '.$qty.' ชิ้น)', $gross, 'income'),
        ];
        if ($gpAmount > 0 || $gpRate > 0) {
            $lines[] = $this->line(
                'gp',
                $gpMode === self::GP_MODE_MARKUP
                    ? 'ค่า GP แพลตฟอร์ม '.$this->fmt($gpRate).'% (ส่วนที่บวกเพิ่มบนราคาร้าน)'
                    : 'ค่า GP แพลตฟอร์ม '.$this->fmt($gpRate).'%',
                -$gpAmount,
                'deduction'
            );
        }
        if ($vatAmount > 0) {
            $lines[] = $this->line(
                'vat',
                match (true) {
                    $vatIncluded => 'VAT '.$this->fmt($vatRate).'% ที่รวมในราคา (ลูกค้าจ่าย แพลตฟอร์มนำส่ง)',
                    $vatWithheld => 'VAT '.$this->fmt($vatRate).'% ที่แพลตฟอร์มนำส่งแทนร้าน (ถอดจากราคาขายหน้าร้าน)',
                    default => 'ภาษีมูลค่าเพิ่ม '.$this->fmt($vatRate).'% (ถอดจากราคาที่รวม VAT แล้ว)',
                },
                -$vatAmount,
                'deduction'
            );
        }
        if ($pool > 0) {
            $lines[] = $this->line('referral_pool', 'ค่าแนะนำสินค้า ('.$poolBasis.')', -$pool, 'deduction');
        }
        if ($paymentFee > 0) {
            $lines[] = $this->line('payment_fee', 'ค่าธรรมเนียมรับชำระเงิน '.$this->fmt($paymentFeeRate).'%', -$paymentFee, 'deduction');
        }
        if ($sellerCashback > 0) {
            $lines[] = $this->line('cashback', 'เงินคืนลูกค้า '.$this->fmt($cashbackRate).'% (ร้านออกเอง)', -$sellerCashback, 'deduction');
        }
        if ($subsidy > 0) {
            $lines[] = $this->line('shipping_subsidy', 'ค่าส่งที่ร้านออกให้ลูกค้า', -$subsidy, 'deduction');
        }
        $lines[] = $this->line('seller_net', 'ร้านได้รับสุทธิ', $sellerNet, 'result');
        if ($costTotal !== null) {
            $lines[] = $this->line('cost', 'ต้นทุนสินค้า', -$costTotal, 'deduction');
            $lines[] = $this->line('profit', 'กำไรสุทธิ', (float) $profit, 'result');
        }
        if ($platformCashback > 0) {
            $lines[] = $this->line('cashback_platform', 'เงินคืนลูกค้า '.$this->fmt($cashbackRate).'% (แพลตฟอร์มออกให้ ไม่หักจากร้าน)', $platformCashback, 'info');
        }
        if ($shippingFee > 0) {
            $lines[] = $this->line('shipping_fee', 'ค่าส่งที่ลูกค้าจ่าย (ส่งต่อให้ผู้ส่ง ไม่ใช่รายได้ร้าน)', $shippingFee, 'info');
        }

        return new PriceBreakdown(
            unit_price: $unitPrice,
            quantity: $qty,
            gross: $gross,
            gp_rate: $gpRate,
            gp_amount: $gpAmount,
            vat_rate: $vatRate,
            vat_amount: $vatAmount,
            pv_total: $pvTotal,
            referral_pool_amount: $pool,
            cashback_amount: $cashback,
            cashback_funded_by: $cashbackFundedBy,
            payment_fee: $paymentFee,
            shipping_fee: $shippingFee,
            seller_shipping_subsidy: $subsidy,
            seller_net: $sellerNet,
            platform_net: $platformNet,
            buyer_total: $buyerTotal,
            cost_total: $costTotal,
            profit: $profit,
            margin_percent: $marginPercent,
            lines: $lines,
            warnings: $warnings,
        );
    }

    /**
     * ตัวเลือกคำนวณของสินค้า e-commerce จากข้อมูลจริงในระบบ (GP, PV, VAT ของร้าน, ต้นทุน)
     *
     * @param  array<string, mixed>  $overrides  ค่าที่ต้องการทับ เช่น ['shipping_fee' => 40]
     * @return array<string, mixed>
     */
    public function optionsForProduct(Product $product, array $overrides = []): array
    {
        $shopVatRegistered = $this->productVatRegistered($product);
        $pvInfo = $this->pvInfoForProduct($product);
        $cost = $product->getAttribute('cost_price');

        $options = [
            'gp_rate' => $this->gpRateForProduct($product),
            'pv' => $pvInfo['pv'],
            'mlm_enabled' => $this->mlmEnabled(),
            'commission_per_pv' => $pvInfo['commission_per_pv'] ?? $this->commissionPerPv(),
            'referral_pool_percent' => $this->referralPoolPercent(),
            'referral_pool_cap_percent' => $this->referralPoolCapPercent(),
            // ร้านจด VAT → channelOptions() เลือกให้ว่ารวมในราคา (แอป/เว็บ) หรือหักจากเงินร้าน (POS)
            'shop_vat_registered' => $shopVatRegistered,
            // VAT ผู้ซื้อเปิด → ลูกค้าเป็นผู้จ่าย VAT แล้ว ไม่ถอดจากเงินร้านซ้ำ
            'vat_registered' => ! $this->buyerVatEnabled() && $shopVatRegistered,
            'vat_rate' => $this->vatRate(),
            'cost_per_unit' => (is_numeric($cost) && (float) $cost > 0) ? (float) $cost : null,
        ];

        return array_merge($options, $overrides);
    }

    /**
     * คำนวณราคาของสินค้า e-commerce ด้วยค่าจริงในระบบ
     *
     * @param  float|null  $unitPrice  null = ใช้ราคาปัจจุบันของสินค้า
     */
    public function quoteProduct(Product $product, int $qty = 1, ?float $unitPrice = null, array $overrides = []): PriceBreakdown
    {
        $price = $unitPrice ?? (float) $product->getAttribute('price');

        return $this->breakdown($price, $qty, $this->optionsForProduct($product, $overrides));
    }

    /**
     * ค่าที่ต้องบันทึกลง order_items ตอนสร้างออเดอร์ (snapshot ณ เวลาซื้อ)
     *
     * คีย์ตรงกับคอลัมน์ order_items: unit_price, quantity, subtotal, discount_amount, total,
     * commission_rate (= อัตรา GP), commission_amount (= ค่า GP), seller_earning (= ผู้ขายได้สุทธิ ไม่ต่ำกว่า 0),
     * pv_per_unit (= PV ต่อชิ้น ณ เวลาซื้อ — มีค่านี้ = บรรทัดมี snapshot ครบ ตอนแบ่งเงินจะใช้ GP/PV ชุดนี้)
     *
     * $unitPrice ต้องเป็นราคาของช่องทางนั้นแล้ว (productUnitPrice) — ร้านจด VAT คือราคาที่รวม VAT แล้ว
     * ช่องทางรับที่ร้าน → GP 0 (commission_rate = 0)
     *
     * @return array{gp_mode: string, unit_price: float, quantity: int, subtotal: float, discount_amount: float, total: float, commission_rate: float, commission_amount: float, seller_earning: float, pv_per_unit: float}
     */
    public function itemSnapshot(Product $product, int $qty, float $unitPrice, string $channel = self::CHANNEL_ONLINE): array
    {
        $opts = $this->channelOptions($this->optionsForProduct($product), $channel, false);
        $b = $this->breakdown($unitPrice, $qty, $opts);

        return [
            // ออเดอร์ใหม่คิด GP แบบบวกเพิ่มเสมอ — ตอนแบ่งเงินอ่านคอลัมน์นี้ (null = ออเดอร์เก่าแบบ inclusive)
            'gp_mode' => self::GP_MODE_MARKUP,
            'unit_price' => $b->unit_price,
            'quantity' => $b->quantity,
            'subtotal' => $b->gross,
            'discount_amount' => 0.0,
            'total' => $b->gross,
            'commission_rate' => $b->gp_rate,
            'commission_amount' => $b->gp_amount,
            'seller_earning' => max(0.0, $b->seller_net),
            'pv_per_unit' => round($this->nonNegative($opts['pv'] ?? 0), 2),
        ];
    }

    /**
     * ตัวเลือกคำนวณของสินค้าตลาดไทยพร้อม: GP ตามตลาดไทยพร้อม, ไม่มี VAT (ผัก/ผลไม้/ของสดได้รับยกเว้น VAT),
     * ไม่มีค่าแนะนำ — ผู้ขายได้ ยอดขาย − GP
     *
     * @return array<string, mixed>
     */
    public function optionsForFreshListing(FreshMarketListing $listing, array $overrides = []): array
    {
        return array_merge([
            'gp_rate' => $this->gpRateForFreshListing($listing),
            'mlm_enabled' => false,
            'pv' => 0,
            'vat_registered' => false,
        ], $overrides);
    }

    /**
     * คำนวณการแบ่งเงินของออเดอร์ตลาดไทยพร้อม (ยอดรวมสินค้าของออเดอร์ ไม่รวมค่าส่ง)
     * ตลาดไทยพร้อมขายเป็นกิโล/หน่วยทศนิยมได้ จึงคิดจากยอดรวมเป็น 1 รายการ
     */
    public function quoteFreshListing(FreshMarketListing $listing, float $itemsTotal, array $overrides = []): PriceBreakdown
    {
        return $this->breakdown($itemsTotal, 1, $this->optionsForFreshListing($listing, $overrides));
    }

    // =====================================================================
    // ช่องทางขาย: ราคาร้าน ↔ ราคาออนไลน์ (เจ้าของสั่ง 2026-12-19)
    // =====================================================================

    /**
     * ราคาออนไลน์ = ราคาร้าน × (1 + GP%) ปัดสตางค์ แล้วรวม VAT ถ้าร้านจด VAT — แพลตฟอร์มบวกให้อัตโนมัติ
     *
     * @param  float  $vatRate  อัตรา VAT ที่รวมในราคา (shopVatRate / productVatRate) · 0 = ร้านไม่จด VAT, ตลาดไทยพร้อม, โรงแรม
     *
     * @example onlinePrice(100, 15) → 115.00 · onlinePrice(100, 0) → 100.00 · onlinePrice(105, 10, 7) → 123.59
     */
    public function onlinePrice(float $storePrice, float $gpRate, float $vatRate = 0.0): float
    {
        $base = $this->nonNegative($storePrice);

        return $this->priceWithVat($this->money($base * (1 + $this->pct($gpRate) / 100)), $vatRate);
    }

    /**
     * ราคาร้านจากราคาออนไลน์ (ถอด VAT และ GP ออก) — ใช้กับข้อมูลเก่าที่มีแต่ราคาออนไลน์
     *
     * @example storePriceFromOnline(115, 15) → 100.00 · storePriceFromOnline(123.59, 10, 7) → 105.00
     */
    public function storePriceFromOnline(float $onlinePrice, float $gpRate, float $vatRate = 0.0): float
    {
        $online = $this->nonNegative($onlinePrice);

        return $this->money(($online - $this->vatInPrice($online, $vatRate)) / (1 + $this->pct($gpRate) / 100));
    }

    /**
     * รวม VAT เข้าไปในราคา (อัตรา 0 = ราคาเดิม)
     *
     * @example priceWithVat(115.50, 7) → 123.59
     */
    public function priceWithVat(float $price, float $vatRate): float
    {
        return $this->money($this->nonNegative($price) * (1 + $this->pct($vatRate) / 100));
    }

    /**
     * VAT ที่รวมอยู่ในยอด = ยอด × 7/107 ปัดสตางค์
     *
     * ยอดที่มาจาก priceWithVat() ลบค่านี้แล้วได้ราคาก่อน VAT กลับมาตรงทุกสตางค์
     *
     * @example vatInPrice(123.59, 7) → 8.09
     */
    public function vatInPrice(float $amount, float $vatRate): float
    {
        $rate = $this->pct($vatRate);
        if ($rate <= 0 || ! is_finite($amount) || $amount <= 0) {
            return 0.0;
        }

        return $this->money($amount * $rate / (100 + $rate));
    }

    /**
     * ราคาร้านของสินค้า (= ราคารับที่ร้าน/ขายหน้าร้าน) — ยังไม่มี store_price (ข้อมูลเก่า) → ใช้ price
     */
    public function storePriceOf(Product|FreshMarketListing $item): float
    {
        $store = $item->getAttribute('store_price');

        return is_numeric($store)
            ? $this->money((float) $store)
            : $this->money((float) $item->getAttribute('price'));
    }

    /**
     * ราคาออนไลน์ที่ควรเป็นของสินค้า e-commerce ณ ตอนนี้ (ราคาร้าน + GP ปัจจุบัน · ร้านจด VAT รวม VAT แล้ว)
     * products.price เก็บค่านี้ไว้ให้ทุกหน้าที่แสดงราคา — ซิงก์ด้วย OnlinePriceSync
     */
    public function onlinePriceForProduct(Product $product): float
    {
        return $this->productUnitPrice($product, self::CHANNEL_ONLINE);
    }

    /**
     * ราคาก่อนลดที่ลูกค้าเห็น (ขีดฆ่า) ในช่องทางนั้น — null = ไม่มีส่วนลดจริง ห้ามแสดง
     *
     * ร้านกรอก "ราคาก่อนลด" คู่กับ "ราคาร้าน" จึงเป็นราคาฐานเดียวกัน → บวก GP และ VAT ด้วยสูตรเดียวกับราคาขาย
     * เดิมเทียบค่าดิบกับราคาออนไลน์: ราคาร้าน 105 ก่อนลด 110 ออนไลน์ 115.50 = ลูกค้าไม่เห็นส่วนลดเลย
     * สินค้า affiliate / ไม่มีราคาร้าน: ราคาก่อนลดคือราคาที่ลูกค้าเห็นอยู่แล้ว → ใช้ค่าเดิม
     *
     * @example ราคาร้าน 105 ก่อนลด 110 GP 10% ร้านไม่จด VAT → 121.00 (ราคาขาย 115.50)
     */
    public function compareAtPriceForProduct(Product $product, string $channel = self::CHANNEL_ONLINE): ?float
    {
        $typed = $product->getAttribute('compare_at_price');
        if (! is_numeric($typed) || (float) $typed <= 0) {
            return null;
        }

        if (! $this->hasStorePrice($product)) {
            return (float) $typed > (float) $product->getAttribute('price') ? $this->money((float) $typed) : null;
        }

        $storePrice = (float) $product->getAttribute('store_price');
        if ((float) $typed <= $storePrice) {
            return null;
        }

        // ออนไลน์: ใช้สัดส่วนราคาออนไลน์ ÷ ราคาร้านที่บันทึกไว้แล้ว (= GP และ VAT เดียวกัน) ไม่ต้องหาอัตราของร้านซ้ำทีละการ์ดสินค้า
        $online = (float) $product->getAttribute('price');
        if ($channel === self::CHANNEL_ONLINE && $storePrice > 0 && $online > 0) {
            return $this->money((float) $typed * $online / $storePrice);
        }

        return $this->channelPrice(
            (float) $typed,
            $this->gpRateForProduct($product),
            $this->productVatRate($product),
            $channel
        );
    }

    /**
     * ราคาออนไลน์ที่ควรเป็นของสินค้าตลาดไทยพร้อม (ราคาร้าน + GP ตลาดไทยพร้อม)
     */
    public function onlinePriceForFreshListing(FreshMarketListing $listing): float
    {
        return $this->onlinePrice($this->storePriceOf($listing), $this->gpRateForFreshListing($listing));
    }

    /**
     * ราคาต่อหน่วยที่ลูกค้าจ่ายตามช่องทาง: ออนไลน์ = ราคาร้าน + GP · รับที่ร้าน = ราคาร้าน (ร้านจด VAT รวม VAT แล้วทั้งคู่)
     * · POS = ราคาร้าน (ไม่บวกอะไรที่หน้าร้าน)
     *
     * สินค้า affiliate / แถวที่ไม่มีราคาร้าน (แอดมินตั้งราคาตรง ๆ): price คือราคาที่ลูกค้าจ่ายอยู่แล้ว → ไม่บวกอะไรซ้ำ
     */
    public function productUnitPrice(Product $product, string $channel): float
    {
        if (! $this->hasStorePrice($product)) {
            return $this->money((float) $product->getAttribute('price'));
        }

        return $this->channelPrice(
            $this->storePriceOf($product),
            $channel === self::CHANNEL_ONLINE ? $this->gpRateForProduct($product) : 0.0,
            $channel === self::CHANNEL_POS ? 0.0 : $this->productVatRate($product),
            $channel
        );
    }

    /**
     * ราคาร้าน (หรือราคาก่อนลดที่ร้านกรอก) → ราคาที่ลูกค้าเห็นในช่องทางนั้น
     */
    public function channelPrice(float $storePrice, float $gpRate, float $vatRate, string $channel): float
    {
        return match ($channel) {
            self::CHANNEL_ONLINE => $this->onlinePrice($storePrice, $gpRate, $vatRate),
            self::CHANNEL_POS => $this->money($this->nonNegative($storePrice)),
            default => $this->onlinePrice($storePrice, 0.0, $vatRate),
        };
    }

    /**
     * สินค้ามีราคาร้านให้คิดราคาตามช่องทางหรือไม่ (affiliate / แถวที่ไม่มี store_price = ใช้ price ตรง ๆ)
     */
    public function hasStorePrice(Product $product): bool
    {
        return ! $product->getAttribute('is_affiliate') && is_numeric($product->getAttribute('store_price'));
    }

    /**
     * ช่องทางจากวิธีรับสินค้า: pickup = รับที่ร้าน · อื่น ๆ (parcel, rider, null) = ออนไลน์
     */
    public function channelForDelivery(?string $deliveryMethod): string
    {
        return in_array($deliveryMethod, ['pickup', 'store_pickup', 'self_pickup'], true)
            ? self::CHANNEL_PICKUP
            : self::CHANNEL_ONLINE;
    }

    /**
     * ปรับตัวเลือกคำนวณตามช่องทาง
     *
     * - ออนไลน์: GP ตามเดิม (markup) · รับที่ร้าน: GP 0 — ร้านจด VAT ราคารวม VAT แล้ว (vat_included)
     * - POS: GP 0 · ร้านจด VAT หัก VAT 7/107 จากเงินร้าน (vat_withheld)
     * - ร้านไม่จด VAT / ตลาดไทยพร้อม: ไม่มี VAT ทุกช่องทาง
     *
     * @param  array<string, mixed>  $opts  อ่าน shop_vat_registered (optionsForProduct ใส่ให้ · ไม่ส่ง = ร้านไม่จด VAT)
     * @return array<string, mixed>
     */
    public function channelOptions(array $opts, string $channel, bool $freshMarket = false): array
    {
        $opts['gp_mode'] = self::GP_MODE_MARKUP;

        if ($channel !== self::CHANNEL_ONLINE) {
            $opts['gp_rate'] = 0.0;
        }

        $registered = ! $freshMarket && (bool) ($opts['shop_vat_registered'] ?? false) && $this->vatRate() > 0;

        $opts['vat_registered'] = false;
        $opts['vat_withheld'] = $registered && $channel === self::CHANNEL_POS;
        $opts['vat_included'] = $registered && $channel !== self::CHANNEL_POS && $this->buyerVatEnabled();
        if ($registered) {
            $opts['vat_rate'] = $this->vatRate();
        }

        return $opts;
    }

    /**
     * VAT ที่ผู้ซื้อจ่ายเพิ่มบนยอดชำระ (โรงแรม) — ตลาดไทยพร้อมไม่มี VAT ทุกกรณี · สินค้าร้านค้ารวมในราคาแล้ว ไม่ใช้เมธอดนี้
     */
    public function buyerVatFor(float $taxableAmount, bool $freshMarket = false): float
    {
        return $freshMarket ? 0.0 : $this->buyerVat($taxableAmount);
    }

    /**
     * VAT ที่หักจากเงินร้านเมื่อขายหน้าร้าน (POS) = ยอดขาย × 7/107 — เฉพาะร้านจด VAT (ไม่จด/ตลาดไทยพร้อม = 0)
     *
     * @example posVatWithheld(107, true) → 7.00 · posVatWithheld(107, false) → 0.00
     */
    public function posVatWithheld(float $saleAmount, bool $shopVatRegistered): float
    {
        return $shopVatRegistered ? $this->vatInPrice($saleAmount, $this->vatRate()) : 0.0;
    }

    /**
     * ตัวช่วยตั้งราคาสำหรับร้าน/โรงแรม: กรอกราคาร้าน แล้วเห็นทุกช่องทางว่าลูกค้าจ่ายเท่าไร และร้านได้เงินจริงเท่าไร
     * หลังหัก GP และ VAT (ลูกค้าไม่เห็นตัวเลขเหล่านี้ เห็นแค่ราคาสินค้า)
     *
     * - ร้านค้า: ส่ง shop_vat_registered (optionsForProduct ใส่ให้) → ร้านจด VAT ราคาแอป/เว็บรวม VAT แล้ว
     *   buyer_vat = 0 เสมอ (ไม่บวกตอนชำระ) · vat_included = VAT ที่อยู่ในราคา
     * - โรงแรม: ส่ง vat_on_top = true → VAT บวกบนยอดชำระ (buyer_vat)
     *
     * @param  array<string, mixed>  $opts  ตัวเลือกเพิ่มเติมของ breakdown (pv, cost_per_unit, ...)
     * @param  array<int, string>|null  $channels  null = ทุกช่องทาง (โรงแรมใช้ [CHANNEL_ONLINE])
     * @return array<string, array{channel: string, label_th: string, unit_price: float, buyer_vat: float, vat_included: float, customer_pays: float, gp_amount: float, vat_withheld: float, seller_net: float, profit: ?float, lines: array}>
     */
    public function channelPreview(float $storePrice, float $gpRate, bool $freshMarket = false, array $opts = [], ?array $channels = null): array
    {
        $storePrice = $this->money($this->nonNegative($storePrice));
        $channels ??= [self::CHANNEL_ONLINE, self::CHANNEL_PICKUP, self::CHANNEL_POS];
        $labels = [
            self::CHANNEL_ONLINE => 'สั่งออนไลน์ (ส่งไรเดอร์/พัสดุ)',
            self::CHANNEL_PICKUP => 'สั่งในแอปแล้วรับที่ร้าน',
            self::CHANNEL_POS => 'ขายหน้าร้าน (POS)',
        ];

        $vatOnTop = (bool) ($opts['vat_on_top'] ?? false);
        unset($opts['vat_on_top']);

        $out = [];
        foreach ($channels as $channel) {
            $channelOpts = $this->channelOptions(array_merge($opts, ['gp_rate' => $gpRate]), $channel, $freshMarket);
            $unit = $this->channelPrice($storePrice, $gpRate, $channelOpts['vat_included'] ? $this->vatRate() : 0.0, $channel);
            $b = $this->breakdown($unit, 1, $channelOpts);
            // โรงแรมเท่านั้นที่ VAT บวกบนยอดชำระ · ร้านค้าไม่บวกเพิ่มตอนชำระทุกช่องทาง
            $buyerVat = $vatOnTop && $channel !== self::CHANNEL_POS ? $this->buyerVatFor($unit, $freshMarket) : 0.0;

            $out[$channel] = [
                'channel' => $channel,
                'label_th' => $labels[$channel] ?? $channel,
                'unit_price' => $unit,
                'buyer_vat' => $buyerVat,
                'vat_included' => $channelOpts['vat_included'] ? $b->vat_amount : 0.0,
                'customer_pays' => $this->money($unit + $buyerVat),
                'gp_amount' => $b->gp_amount,
                'vat_withheld' => $channelOpts['vat_withheld'] ? $b->vat_amount : 0.0,
                'seller_net' => $b->seller_net,
                'profit' => $b->profit,
                'lines' => $b->lines,
            ];
        }

        return $out;
    }

    // =====================================================================
    // ข้อมูลประกอบ (PV, ร้าน, ค่าตั้ง)
    // =====================================================================

    /**
     * PV ต่อชิ้นของสินค้า: แถว mlm_product_pv (ถ้ามี — ค่าในแถวคือคำตอบ แม้เป็น 0)
     * → products.pv_value → 0  (ไม่มี fallback คิดจากราคาแบบเดิมที่ทำให้หัก 100%)
     *
     * @return array{pv: float, commission_per_pv: ?float, source: string}
     */
    public function pvInfoForProduct(Product $product): array
    {
        $productId = (int) $product->getKey();
        if ($productId > 0 && $product->exists) {
            $row = $this->resolveProductPvRow($productId);
            if ($row !== null) {
                $custom = $row->getAttribute('custom_commission_per_pv');
                $useGlobal = (bool) $row->getAttribute('use_global_rate');

                return [
                    'pv' => $this->nonNegative($row->getAttribute('pv_value') ?? 0),
                    'commission_per_pv' => (! $useGlobal && is_numeric($custom) && (float) $custom > 0) ? (float) $custom : null,
                    'source' => 'mlm_product_pv',
                ];
            }
        }

        $pv = $this->nonNegative($product->getAttribute('pv_value') ?? 0);

        return ['pv' => $pv, 'commission_per_pv' => null, 'source' => $pv > 0 ? 'product' : 'none'];
    }

    /**
     * ร้านของสินค้า: products.store_id → ร้านของ seller_id (สินค้าเก่าที่ไม่ได้ผูกร้าน)
     */
    public function storeForProduct(Product $product): ?VendorStore
    {
        if ($product->relationLoaded('store')) {
            $store = $product->getRelation('store');
            if ($store instanceof VendorStore) {
                return $store;
            }
        } elseif ($product->getAttribute('store_id')) {
            $storeId = (int) $product->getAttribute('store_id');
            $store = $this->storeById[$storeId] ??= $product->store;
            if ($store instanceof VendorStore) {
                $product->setRelation('store', $store);

                return $store;
            }
        }

        $sellerId = (int) $product->getAttribute('seller_id');
        if ($sellerId <= 0) {
            return null;
        }

        if (! array_key_exists($sellerId, $this->storeBySeller)) {
            $this->storeBySeller[$sellerId] = $this->sellingStoreOf($sellerId);
        }

        return $this->storeBySeller[$sellerId];
    }

    /**
     * ร้านที่ใช้คิดอัตราของสินค้าที่ไม่ได้ผูกร้าน เมื่อเจ้าของมีหลายแถวร้าน:
     * ร้านที่เปิดขายอยู่ก่อน → ในนั้นเอาร้านที่อยู่ในเดือนฟรีก่อน → แล้วค่อยร้านล่าสุด (ไม่มีร้านเปิดเลย = ร้านล่าสุดเหมือนเดิม)
     *
     * เดือนฟรีได้ครั้งเดียวต่อเจ้าของ ถ้าเอาแถวล่าสุดเสมอ แค่มีคำขอเปิดร้านที่สองค้างอยู่ ราคาสินค้าของร้านแรกจะโดดขึ้นกลางเดือนฟรี
     */
    private function sellingStoreOf(int $sellerId): ?VendorStore
    {
        $stores = VendorStore::currentQuery($sellerId)->get();
        $open = $stores->filter(fn (VendorStore $store) => $store->status === 'active' && $store->is_active);

        return $open->first(fn (VendorStore $store) => $this->newShopGpFree()->activeUntil($store) !== null)
            ?? $open->first()
            ?? $stores->first();
    }

    /**
     * สินค้าของร้านทางการ (แพลตฟอร์มขายเอง) หรือไม่
     */
    public function isOfficialProduct(Product $product): bool
    {
        $sellerId = (int) $product->getAttribute('seller_id');
        if ($sellerId <= 0) {
            return false;
        }

        $officialId = $this->officialSellerId();

        return $officialId !== null && $officialId === $sellerId;
    }

    /**
     * ร้านจดทะเบียน VAT หรือไม่ (vendor_stores.vat_registered — ไม่มีคอลัมน์/ไม่มีร้าน = ไม่จด)
     */
    public function storeVatRegistered(?VendorStore $store): bool
    {
        if ($store === null) {
            return false;
        }

        return filter_var($store->getAttribute('vat_registered'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * ผู้ขายของร้านนี้จด VAT หรือไม่ — ร้านทางการของแพลตฟอร์มดูจากค่าตั้ง ร้านอื่นดูจากที่ร้านแจ้งไว้
     */
    public function shopVatRegistered(?VendorStore $store): bool
    {
        return $store !== null && $store->isPlatformStore()
            ? $this->officialShopVatRegistered()
            : $this->storeVatRegistered($store);
    }

    /**
     * ร้านเจ้าของสินค้าจด VAT หรือไม่ (สินค้าร้านทางการ = ตามค่าตั้งของแพลตฟอร์ม)
     */
    public function productVatRegistered(Product $product): bool
    {
        return $this->isOfficialProduct($product)
            ? $this->officialShopVatRegistered()
            : $this->storeVatRegistered($this->storeForProduct($product));
    }

    /**
     * อัตรา VAT (%) ที่รวมอยู่ในราคาแอป/เว็บของร้านนี้ (ร้านไม่จด VAT = 0)
     */
    public function shopVatRate(?VendorStore $store): float
    {
        return $this->shopVatRegistered($store) ? $this->buyerVatRate() : 0.0;
    }

    /**
     * อัตรา VAT (%) ที่รวมอยู่ในราคาแอป/เว็บของสินค้านี้ (ร้านไม่จด VAT = 0)
     */
    public function productVatRate(Product $product): float
    {
        return $this->productVatRegistered($product) ? $this->buyerVatRate() : 0.0;
    }

    /**
     * แคมเปญพิเศษ "ฟรีค่า GP ทุกร้านทั้งระบบ" กำลังมีผลอยู่หรือไม่ (ปกติปิด · ไม่ใช่เดือนฟรีของร้านใหม่)
     *
     * pricing.gp_free = true และ (ไม่ได้ตั้ง pricing.gp_free_until หรือยังไม่ถึงวันสิ้นสุด)
     * วันที่แบบ "YYYY-MM-DD" = ฟรีถึงสิ้นวันนั้น · วันที่อ่านไม่ออก = ถือว่ายังฟรี (ไม่เก็บเงินร้านโดยไม่ตั้งใจ)
     */
    public function gpPromoActive(?\DateTimeInterface $at = null): bool
    {
        if (! filter_var($this->setting(self::KEY_GP_FREE, false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $end = $this->gpPromoEndsAt();

        if ($end === null) {
            return true;
        }

        $now = $at !== null ? \Illuminate\Support\Carbon::instance($at) : \Illuminate\Support\Carbon::now();

        return $now->lessThanOrEqualTo($end);
    }

    /**
     * วันเวลาสิ้นสุดแคมเปญฟรีค่า GP (null = ไม่มีกำหนด/อ่านไม่ออก)
     */
    public function gpPromoEndsAt(): ?\Illuminate\Support\Carbon
    {
        $raw = trim((string) ($this->setting(self::KEY_GP_FREE_UNTIL, '') ?? ''));

        if ($raw === '') {
            return null;
        }

        try {
            $end = \Illuminate\Support\Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }

        // ระบุแค่วันที่ → ฟรีถึงสิ้นวัน
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? $end->endOfDay() : $end;
    }

    /**
     * ข้อความอธิบายแคมเปญ (แสดงให้ผู้ขายเห็นว่าทำไม GP เป็น 0)
     */
    private function gpPromoLabel(): string
    {
        $end = $this->gpPromoEndsAt();

        return $end !== null
            ? 'แคมเปญพิเศษ: ฟรีค่า GP ทุกร้าน ถึงวันที่ '.$end->format('d/m/Y')
            : 'แคมเปญพิเศษ: ฟรีค่า GP ทุกร้าน';
    }

    public function defaultGpRate(): float
    {
        return $this->pct($this->numericSetting(self::KEY_DEFAULT_GP_RATE, self::DEFAULT_GP_RATE));
    }

    public function minGpRate(): float
    {
        return $this->pct($this->numericSetting(self::KEY_MIN_GP_RATE, self::DEFAULT_MIN_GP_RATE));
    }

    public function vatRate(): float
    {
        return $this->pct($this->numericSetting(self::KEY_VAT_RATE, self::DEFAULT_VAT_RATE));
    }

    /**
     * ลูกค้าเป็นผู้จ่าย VAT หรือไม่ (ค่าเริ่มต้น = เปิด) — ดู KEY_BUYER_VAT_ENABLED
     */
    public function buyerVatEnabled(): bool
    {
        return filter_var($this->setting(self::KEY_BUYER_VAT_ENABLED, true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * อัตรา VAT (%) ที่ลูกค้าเป็นผู้จ่าย (ปิดระบบ = 0) — ของร้านค้าใช้ shopVatRate() / productVatRate() ที่ดูการจด VAT ด้วย
     */
    public function buyerVatRate(): float
    {
        return $this->buyerVatEnabled() ? $this->vatRate() : 0.0;
    }

    /**
     * VAT ที่ผู้ซื้อจ่ายเพิ่มบนยอดชำระ (โรงแรม/จองบริการ) ปัดสตางค์ — สินค้าร้านค้ารวม VAT ในราคาแล้ว ห้ามใช้เมธอดนี้
     *
     * @example buyerVat(120.0) → 8.40 (VAT 7%)
     */
    public function buyerVat(float $taxableAmount): float
    {
        $rate = $this->buyerVatRate();
        if ($rate <= 0 || ! is_finite($taxableAmount) || $taxableAmount <= 0) {
            return 0.0;
        }

        return $this->money($taxableAmount * $rate / 100);
    }

    /**
     * ถอด VAT 7/107 ออกจากเงินร้านหรือไม่ — จริงเฉพาะตอนปิด VAT ผู้ซื้อ (โหมดเดิม) และร้านจด VAT
     *
     * เปิด VAT ผู้ซื้อ = ลูกค้าจ่าย VAT ในราคาแล้ว จึงไม่ถอดจากเงินร้านซ้ำ
     * ใช้กับหน้าที่ร้านเห็น (ตัววางแผนราคา) ให้ตรงกับเงินที่ได้จริงตอนแบ่งเงิน
     */
    public function sellerVatDeducted(?VendorStore $store, bool $official = false): bool
    {
        if ($this->buyerVatEnabled()) {
            return false;
        }

        return $official ? $this->officialShopVatRegistered() : $this->storeVatRegistered($store);
    }

    public function referralPoolPercent(): float
    {
        return $this->pct($this->numericSetting(self::KEY_REFERRAL_POOL_PERCENT, self::DEFAULT_REFERRAL_POOL_PERCENT));
    }

    public function referralPoolCapPercent(): float
    {
        return $this->pct($this->numericSetting(self::KEY_MAX_COMMISSION_PERCENT, self::DEFAULT_REFERRAL_POOL_CAP_PERCENT));
    }

    public function mlmEnabled(): bool
    {
        return filter_var($this->setting(self::KEY_MLM_ENABLED, false), FILTER_VALIDATE_BOOLEAN);
    }

    public function commissionPerPv(): float
    {
        return $this->nonNegative($this->numericSetting(self::KEY_COMMISSION_PER_PV, 1.0));
    }

    public function officialShopVatRegistered(): bool
    {
        return filter_var($this->setting(self::KEY_OFFICIAL_SHOP_VAT_REGISTERED, true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * อ่านค่าตั้ง (memo ต่อ instance)
     *
     * คีย์ปกติ → ตาราง settings, 'mlm:xxx' → MlmGlobalSetting
     */
    public function setting(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->settingCache)) {
            return $this->settingCache[$key] ?? $default;
        }

        $value = $this->settingResolver !== null
            ? ($this->settingResolver)($key, $default)
            : $this->resolveSettingFromDatabase($key, $default);

        $this->settingCache[$key] = $value;

        return $value ?? $default;
    }

    /**
     * ล้าง memo (เช่น หลังแอดมินเปลี่ยนค่าตั้งใน request เดียวกัน)
     */
    public function flush(): void
    {
        $this->settingCache = [];
        $this->storeBySeller = [];
        $this->storeById = [];
        $this->officialSellerResolved = false;
        $this->officialSellerId = null;
    }

    /**
     * ขั้นตอนสูตรเป็นภาษาไทย สำหรับแสดงในหน้าตัวจำลองราคา/หน้าแอดมิน
     *
     * @return array<int, string>
     */
    public static function formulaStepsTh(): array
    {
        return [
            '1) ร้านตั้ง "ราคาร้าน" = ราคารับที่ร้าน/ขายหน้าร้าน',
            '2) สั่งออนไลน์ (ส่งไรเดอร์/พัสดุ): แพลตฟอร์มบวก GP ให้อัตโนมัติ ราคาร้าน × (1 + GP%) ลูกค้าไม่เห็น GP แยก ร้านได้ราคาร้านเต็ม (อัตรา GP: ที่แอดมินตั้งให้สินค้า → แคมเปญฟรีทั้งระบบ → ร้านใหม่ฟรีเดือนแรก → ตามแพ็กเกจร้าน → อัตรามาตรฐาน และไม่ต่ำกว่าขั้นต่ำ · ร้านตลาดไทยพร้อมเดือนแรกฟรี จากนั้น 10% ทุกร้าน)',
            '3) สั่งในแอปแล้วรับที่ร้าน / ขายหน้าร้าน (POS): ใช้ราคาร้าน ไม่มี GP',
            '4) VAT 7% ร้านที่จด VAT: ราคาที่ลูกค้าเห็นในแอป/เว็บรวม VAT แล้ว ไม่บวกเพิ่มตอนชำระ และร้านยังได้ราคาร้านเต็ม · ขายหน้าร้าน POS ไม่บวกที่หน้าร้าน แต่หัก 7/107 จากเงินร้าน (แพลตฟอร์มนำส่งแทน ขอใบกำกับภาษีได้)',
            '5) ร้านที่ไม่จด VAT: ไม่คิดและไม่แสดง VAT ทุกช่องทาง ระบบหัก ณ ที่จ่าย 3% ตอนร้านถอนเงินแทน · ร้านตลาดไทยพร้อมไม่มี VAT ทุกกรณี',
            '6) ค่าแนะนำ = PV ต่อชิ้น × จำนวน × บาทต่อ PV เฉพาะเมื่อเปิดระบบแนะนำ (ไม่ได้ตั้ง PV = ไม่หัก) และไม่เกินเพดาน % ของยอดขาย',
            '7) ร้านได้รับสุทธิ = ยอดขาย − VAT − GP − ค่าแนะนำ − ค่าธรรมเนียม − เงินคืน/ค่าส่งที่ร้านออกเอง',
            '8) กำไร = ร้านได้รับสุทธิ − ต้นทุน และ % กำไร = กำไร ÷ ยอดขาย × 100',
            'หมายเหตุ: ค่าส่งที่ลูกค้าจ่ายส่งต่อให้ผู้ส่ง ไม่นับเป็นรายได้ร้าน / เงินคืนลูกค้าตามโปรของแพลตฟอร์ม แพลตฟอร์มเป็นผู้ออก / โรงแรมไม่มีค่าบริการแยก GP คือส่วนที่บวกบนราคาห้อง',
        ];
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * อ่านแถว PV ของสินค้า (แยกเป็นเมธอดเพื่อให้เทสต์แทนที่ได้)
     */
    protected function resolveProductPvRow(int $productId): ?MlmProductPv
    {
        try {
            $planId = (int) $this->numericSetting(self::KEY_DEFAULT_MLM_PLAN_ID, 0);

            return MlmProductPv::resolveForProduct($productId, $planId > 0 ? $planId : null);
        } catch (\Throwable $e) {
            Log::warning('PricingEngine: read product PV failed', [
                'product_id' => $productId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * อ่านค่าตั้งจากฐานข้อมูล — อ่านไม่ได้ให้ใช้ค่าเริ่มต้น (และ log ไว้)
     */
    protected function resolveSettingFromDatabase(string $key, mixed $default): mixed
    {
        try {
            if (str_starts_with($key, 'mlm:')) {
                return MlmGlobalSetting::get(substr($key, 4), $default);
            }

            return Setting::get($key, $default);
        } catch (\Throwable $e) {
            Log::warning('PricingEngine: read setting failed, using default', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return $default;
        }
    }

    private function officialSellerId(): ?int
    {
        if ($this->officialSellerResolved) {
            return $this->officialSellerId;
        }

        try {
            $id = $this->officialSellerIdResolver !== null
                ? ($this->officialSellerIdResolver)()
                : Product::findOfficialSellerId();
            $this->officialSellerId = is_numeric($id) && (int) $id > 0 ? (int) $id : null;
        } catch (\Throwable $e) {
            Log::warning('PricingEngine: resolve official seller failed', ['error' => $e->getMessage()]);
            $this->officialSellerId = null;
        }

        $this->officialSellerResolved = true;

        return $this->officialSellerId;
    }

    private function newShopGpFree(): NewShopGpFree
    {
        return $this->newShopGpFree ??= new NewShopGpFree;
    }

    /**
     * ร้านของสินค้าตลาดไทยพร้อม (ยังไม่ได้โหลดมา = อ่านให้ · listing เปล่าไม่มี seller_id = null)
     *
     * คำสั่งซิงก์ราคาทั้งตลาดโหลด seller มาเป็นชุดก่อนแล้ว จึงไม่ query ซ้ำทีละแถว
     */
    private function sellerOfFreshListing(FreshMarketListing $listing): ?FreshMarketSeller
    {
        if (! $listing->relationLoaded('seller') && ! $listing->getAttribute('seller_id')) {
            return null;
        }

        $seller = $listing->seller;

        return $seller instanceof FreshMarketSeller ? $seller : null;
    }

    private function packageForStore(VendorStore $store): ?\App\Models\VendorPackage
    {
        if ($store->relationLoaded('package')) {
            $package = $store->getRelation('package');

            return $package instanceof \App\Models\VendorPackage ? $package : null;
        }

        if (! $store->getAttribute('package_id')) {
            return null;
        }

        $package = $store->package;

        return $package instanceof \App\Models\VendorPackage ? $package : null;
    }

    /**
     * บีบอัตรา GP ให้อยู่ในช่วง [ขั้นต่ำ, 100]
     *
     * @return array{rate: float, source: string, label_th: string, clamped: bool}
     */
    private function clampGp(float $rate, string $source, string $label): array
    {
        $min = $this->minGpRate();
        $clean = $this->pct($rate);
        $clamped = false;

        if ($clean < $min) {
            $clean = $min;
            $clamped = true;
            $label .= ' (ปรับขึ้นเป็นอัตราขั้นต่ำ '.$this->fmt($min).'%)';
        }

        return ['rate' => round($clean, 2), 'source' => $source, 'label_th' => $label, 'clamped' => $clamped];
    }

    private function numericSetting(string $key, float $default): float
    {
        $value = $this->setting($key, $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    /**
     * บีบเปอร์เซ็นต์ให้อยู่ในช่วง 0-100
     */
    private function pct(mixed $value): float
    {
        $number = is_numeric($value) ? (float) $value : 0.0;
        if (! is_finite($number)) {
            return 0.0;
        }

        return round(max(0.0, min(self::MAX_RATE, $number)), 4);
    }

    private function nonNegative(mixed $value): float
    {
        $number = is_numeric($value) ? (float) $value : 0.0;

        return is_finite($number) ? max(0.0, $number) : 0.0;
    }

    private function money(float $value): float
    {
        $rounded = round($value, 2);

        // กัน -0.0 โผล่ใน JSON
        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    /**
     * @return array{key: string, label_th: string, amount: float, kind: string}
     */
    private function line(string $key, string $label, float $amount, string $kind): array
    {
        return ['key' => $key, 'label_th' => $label, 'amount' => $this->money($amount), 'kind' => $kind];
    }

    /**
     * แสดงตัวเลขอัตราแบบไม่มีศูนย์ท้าย เช่น 15 → "15", 7.5 → "7.5"
     */
    private function fmt(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }

    private function fmtMoney(float $value): string
    {
        return number_format($value, 2);
    }
}
