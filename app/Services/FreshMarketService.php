<?php

namespace App\Services;

use App\Events\Marketplace\NoRiderOrderCancelled;
use App\Events\Marketplace\ShopMissedPrepDeadline;
use App\Exceptions\FreshMarketException;
use App\Models\FreshMarketBuyerPreference;
use App\Models\FreshMarketCartItem;
use App\Models\FreshMarketCategory;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketOrderItem;
use App\Models\FreshMarketReferral;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletDebt;
use App\Models\WalletTransaction;
use App\Services\Marketplace\MarketTimeouts;
use App\Services\Pricing\PricingEngine;
use App\Services\ProductSafety\ProductContentGuard;
use App\Services\ProductSafety\ProductPhotoReviewService;
use App\Services\Rider\HandoverService;
use App\Services\Rider\RiderSenderBoostService;
use App\Services\Shop\ShopOrderCaseService;
use App\Support\Shop\PaymentMethod;
use App\Support\Shop\ShopDeclineReasons;
use App\Support\TransactionGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * FreshMarketService - Core Business Logic ตลาดไทยพร้อม
 *
 * จัดการ: สินค้า, ค้นหา, ออเดอร์ (วงจรชีวิตครบ), เงิน (escrow/COD/GP/คืนเงิน), ไรเดอร์, คะแนน
 *
 * 💰 กฎเงิน (ห้ามละเมิด):
 *  - wallet: หักเงินผู้ซื้อตอนสร้างออเดอร์ทันที (ใน transaction เดียวกับการตัดสต็อก) → payment_status=paid, escrow=held
 *  - cod   : ยังไม่มีเงินเข้าระบบ (payment_status=pending, escrow=null) จนกว่าไรเดอร์/ร้านเก็บเงินได้
 *  - ยกเลิก: คืนเงิน "เฉพาะที่เก็บมาแล้วจริง" ครั้งเดียว (lock แถว + เช็ครายการคืนเงินเดิม)
 *  - ปิดออเดอร์: ปล่อย escrow ครั้งเดียว → ร้านได้ (ยอดสินค้า − GP), GP เข้ากระเป๋า fee ของแพลตฟอร์ม
 *  - COD นัดรับ: ร้านได้เงินสดเต็ม → หัก GP จาก wallet ร้าน (ไม่พอ = บันทึกหนี้ WalletDebt แล้วหักจากยอดขายถัดไป)
 *  - แคชแบ็ค/ค่าแนะนำ จ่ายจาก GP ที่แพลตฟอร์มได้รับจริงเท่านั้น (ไม่เสกเงิน)
 *
 * ทุกการเปลี่ยนสถานะ: DB::transaction + lockForUpdate + ตารางใน FreshMarketOrder::ACTIONS + idempotent
 */
class FreshMarketService
{
    /** ร้านกด "ขอเวลาเพิ่ม" โดยไม่ระบุนาที (2026-12-25) */
    public const PREP_EXTEND_DEFAULT = 5;

    // ===== reference_type ของ wallet_transactions (ใช้กันจ่ายซ้ำ) =====
    public const REF_PAYMENT = 'fresh_market_payment';

    public const REF_REFUND = 'fresh_market_refund';

    public const REF_PAYOUT = 'fresh_market_payout';

    public const REF_CASHBACK = 'fresh_market_cashback';

    public const REF_COD_GP = 'fresh_market_cod_gp';

    public const REF_REFERRAL = 'fresh_market_referral';

    public const REF_SUBSCRIPTION = 'fresh_market_subscription';

    /** ไรเดอร์รอบ 2: หักคืนต้นทุนไรเดอร์ที่ร้านออก (โบนัส/ส่งฟรี) ตอนยกเลิกออเดอร์ที่ไรเดอร์ส่งสำเร็จแล้ว */
    public const REF_RIDER_COST_CLAWBACK = 'fresh_market_rider_cost_clawback';

    /** source_type ของหนี้ค่า GP (COD ที่หักจาก wallet ร้านไม่ได้) */
    public const DEBT_SOURCE_GP = 'fresh_market_gp';

    /** source_type ของหนี้ต้นทุนไรเดอร์ที่ร้านออก (wallet ร้านไม่พอตอนเรียกคืน) */
    public const DEBT_SOURCE_RIDER_COST = 'fresh_market_rider_cost';

    /** จำนวนบรรทัดสินค้าสูงสุดต่อออเดอร์ */
    public const MAX_ORDER_LINES = 30;

    // ===== sub_type ของ platform_transactions =====
    public const PLATFORM_GP = 'fresh_market_gp';

    public const PLATFORM_GP_DEBT = 'fresh_market_gp_debt';

    public const PLATFORM_CASHBACK = 'fresh_market_cashback';

    public const PLATFORM_REFERRAL = 'fresh_market_referral';

    public const PLATFORM_SUBSCRIPTION = 'fresh_market_subscription';

    protected WalletService $wallets;

    protected FreshMarketOrderNotifier $notifier;

    /**
     * ไม่แตะฐานข้อมูลตอนสร้าง (controller ถูกสร้างตอน route:list / boot ได้โดยไม่ต้องมี DB)
     */
    public function __construct()
    {
        $this->wallets = app(WalletService::class);
        $this->notifier = app(FreshMarketOrderNotifier::class);
    }

    /**
     * ค่าตั้งระบบตลาดไทยพร้อม (โหลดตอนใช้จริง — cache ใน request อยู่แล้วที่ FreshMarketSetting::getSettings)
     */
    protected function settings(): FreshMarketSetting
    {
        return FreshMarketSetting::getSettings();
    }

    // ╔══════════════════════════════════════════╗
    // ║  ผู้ขาย                                   ║
    // ╚══════════════════════════════════════════╝

    /**
     * สมัครเป็นผู้ขาย (เว็บ / API / LINE — ต้องเป็นการเลือกของผู้ใช้เองเท่านั้น)
     *
     * @param  array  $data  shop_name, shop_description, phone, address, province, district, sub_district, latitude, longitude
     *
     * @throws FreshMarketException SELLER_EXISTS
     */
    public function registerSeller(User $user, array $data): FreshMarketSeller
    {
        $existing = FreshMarketSeller::withTrashed()->where('user_id', $user->id)->first();

        if ($existing && ! $existing->trashed()) {
            throw FreshMarketException::make('SELLER_EXISTS', 'คุณสมัครเป็นผู้ขายไว้แล้ว', 409);
        }

        $fields = array_intersect_key($data, array_flip([
            'shop_name', 'shop_description', 'shop_image', 'phone', 'address',
            'province', 'district', 'sub_district', 'latitude', 'longitude',
        ]));

        $fields = array_merge($fields, [
            'user_id' => $user->id,
            'line_user_id' => $data['line_user_id'] ?? $user->line_user_id,
            'line_display_name' => $data['line_display_name'] ?? $user->line_display_name ?? null,
            'is_active' => true,
            'is_suspended' => false,
            // 🪪 (2026-12-23 เจ้าของสั่ง) ร้านตลาดไทยพร้อมไม่ต้องยืนยันตัวตน (eKYC) ก่อนขาย — เปิดอนุมัติอัตโนมัติ = ขายได้ทันทีที่สมัคร
            //    ยืนยันตัวตนเฉพาะตอนถอนเงิน · ปิดอนุมัติอัตโนมัติ → รอแอดมินยืนยันร้าน
            'is_verified' => FreshMarketListing::autoApproveSellers(),
            // 🚪 (2026-12-23) ร้านใหม่เริ่มแบบปิดทุกช่องทาง จนกว่าเจ้าของกดเปิดร้านเอง (FreshMarketSeller::START_CLOSED_MESSAGE)
            //    เดิมเปิดทันที → ลูกค้าจ่ายเงินสั่งได้ทั้งที่เจ้าของยังไม่พร้อม · ร้านที่มีอยู่แล้วไม่ถูกแตะ
            'is_open' => false,
        ], $this->initialSubscription());

        try {
            if ($existing) {
                // เคยปิดร้าน (soft delete) → เปิดใหม่ด้วยข้อมูลล่าสุด
                $existing->restore();
                $existing->update($fields);
                $seller = $existing->fresh();
            } else {
                $seller = FreshMarketSeller::create($fields);
            }
        } catch (QueryException $e) {
            // ชน unique fm_seller_user_unique (กดสมัครซ้ำพร้อมกัน)
            Log::warning('FreshMarket: สมัครผู้ขายซ้ำ', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            throw FreshMarketException::make('SELLER_EXISTS', 'คุณสมัครเป็นผู้ขายไว้แล้ว', 409);
        }

        // 🎁 ร้านขายได้ทันทีที่สมัคร → เริ่มเดือนฟรีค่า GP เลย (รอแอดมินยืนยัน/เคยได้แล้ว = ไม่ทำอะไร)
        app(\App\Services\Pricing\NewShopGpFree::class)->grantFreshSeller($seller);

        return $seller;
    }

    /**
     * แพ็กเกจเริ่มต้นของร้านใหม่ — ตลาดไทยพร้อมไม่ขายแพ็กเกจ (เจ้าของสั่ง 2026-12-23) ทุกร้านจึงเป็นแบบฟรีไม่มีวันหมดอายุ
     */
    protected function initialSubscription(): array
    {
        return ['subscription_type' => 'free', 'subscription_expires_at' => null];
    }

    /**
     * ตลาดไทยพร้อมไม่ขายแพ็กเกจ/สมาชิกรายเดือนแล้ว (เจ้าของสั่ง 2026-12-23: ค่า GP 10% เท่ากันทุกร้าน)
     *
     * คงเมธอดไว้ให้แอปรุ่นเก่าที่ยังมีปุ่มสมัครได้คำตอบที่อ่านรู้เรื่อง — ไม่หักเงินทุกกรณี
     *
     * @throws FreshMarketException SUBSCRIPTION_DISABLED เสมอ
     */
    public function subscribeSeller(FreshMarketSeller $seller): never
    {
        throw FreshMarketException::make(
            'SUBSCRIPTION_DISABLED',
            'ตลาดไทยพร้อมไม่มีแพ็กเกจรายเดือน ร้านลงขายได้ไม่เกิน '.FreshMarketSeller::MAX_LISTINGS.' รายการ '.\App\Services\Pricing\NewShopGpFree::freshRuleText(),
            422
        );
    }

    // ╔══════════════════════════════════════════╗
    // ║  สินค้า                                   ║
    // ╚══════════════════════════════════════════╝

    /**
     * สร้างรายการสินค้าใหม่
     *
     * @param  array  $data  ข้อมูลสินค้า (รับ category_hint จาก LINE ได้ — แปลงเป็น category_id ให้)
     *
     * @throws FreshMarketException LISTING_LIMIT | SELLER_SUSPENDED
     */
    public function createListing(FreshMarketSeller $seller, array $data): FreshMarketListing
    {
        if (! $seller->is_active || $seller->is_suspended) {
            throw FreshMarketException::make('SELLER_SUSPENDED', 'ร้านของคุณถูกระงับหรือปิดอยู่ ไม่สามารถลงขายได้', 403);
        }

        if (! $seller->canCreateListing()) {
            throw FreshMarketException::make('LISTING_LIMIT', $this->listingLimitMessage(), 403);
        }

        return DB::transaction(function () use ($seller, $data) {
            // ล็อกแถวร้านแล้วนับซ้ำ — กดลงขายพร้อมกันหลายเครื่องต้องไม่เกินเพดาน
            $locked = FreshMarketSeller::whereKey($seller->id)->lockForUpdate()->first();
            if ($locked?->reachedListingLimit()) {
                throw FreshMarketException::make('LISTING_LIMIT', $this->listingLimitMessage(), 403);
            }

            // ถ้าไม่ระบุพิกัด ใช้พิกัดร้าน
            if (empty($data['latitude']) && $seller->latitude) {
                $data['latitude'] = $seller->latitude;
                $data['longitude'] = $seller->longitude;
            }

            // หมวดหมู่จากคำใบ้ (LINE/AI)
            if (empty($data['category_id']) && ! empty($data['category_hint'])) {
                $data['category_id'] = FreshMarketCategory::guessIdFromHint($data['category_hint']);
            }

            if (! isset($data['delivery_radius_km'])) {
                $data['delivery_radius_km'] = $this->settings()->default_search_radius_km;
            }

            // สต็อก: ต้องมีอย่างน้อย 1 (ลงผ่าน LINE ที่ไม่ได้บอกจำนวน → ค่าเริ่มต้นจากตั้งค่า)
            $qty = isset($data['quantity_available']) ? (int) $data['quantity_available'] : 0;
            if ($qty < 1) {
                $qty = max(1, (int) Setting::get('fresh_market.default_line_stock', 10));
            }
            $data['quantity_available'] = $qty;

            // แคชแบ็คต้องไม่เกิน GP (แพลตฟอร์มออกเงินจาก GP)
            $probe = new FreshMarketListing(['seller_id' => $seller->id]);
            $probe->setRelation('seller', $seller);
            $gpRate = $this->gpRateFor($probe);
            $data['commission_rate'] = $gpRate;
            $data['cashback_percentage'] = min(max(0, (float) ($data['cashback_percentage'] ?? 0)), $gpRate);
            $data['cashback_amount'] = max(0, (float) ($data['cashback_amount'] ?? 0));

            // 🏪 ราคาที่ร้านกรอก = ราคาร้าน (รับเองที่ร้าน) · price = ราคาออนไลน์ (ราคาร้าน + GP) ที่ผู้ซื้อเห็น
            //    ช่องทางเดิมที่ส่งแค่ price (แอป/LINE รุ่นเก่า) = ราคาร้านเหมือนกัน
            $storePrice = self::storePriceInput($data);
            if ($storePrice !== null) {
                $data['store_price'] = $storePrice;
                $data['price'] = app(PricingEngine::class)->onlinePrice($storePrice, $gpRate);
            }

            $fillable = array_flip((new FreshMarketListing)->getFillable());
            $attributes = array_intersect_key($data, $fillable);

            $listing = FreshMarketListing::create(array_merge($attributes, [
                'seller_id' => $seller->id,
                'status' => 'active',
                'is_available' => true,
            ]));

            $seller->refreshStats();

            Log::info('FreshMarket: สร้าง listing สำเร็จ', [
                'listing_id' => $listing->id,
                'seller_id' => $seller->id,
            ]);

            return $listing;
        });
    }

    /**
     * 🛡️ ด่าน AI ก่อนบันทึกสินค้าตลาดไทยพร้อม (เว็บ / แอป / LINE): ข้อความ + รูปหลักรูปเดียว
     *
     * แก้สินค้าเดิมโดยไม่เปลี่ยนข้อความหรือรูป (เช่น แก้ราคา สต็อก) = ไม่เรียก AI
     * เรียกก่อนเปิด transaction และก่อนเก็บไฟล์รูปเสมอ
     *
     * @param  array<string, mixed>  $data  ฟิลด์ที่ส่งมา (ไม่ส่ง = ใช้ค่าเดิมของสินค้า)
     * @param  \Illuminate\Http\UploadedFile|string|null  $newMain  รูปที่จะขึ้นเป็นรูปหลัก (null = รูปหลักไม่เปลี่ยน)
     * @param  array<int, mixed>|null  $optionGroups  ตัวเลือกทั้งชุดที่จะบันทึก (null = ไม่แตะ)
     * @param  bool  $confirmed  ร้านยืนยันใช้รูปที่ AI ไม่ให้ผ่าน (รอแอดมินอนุมัติ)
     * @return array<string, mixed>|null ปัญหาของรูปที่ร้านยืนยันแล้ว → ส่งต่อให้ ProductPhotoReviewService::settle() หลังบันทึก
     *
     * @throws FreshMarketException data.can_confirm = true: ส่งซ้ำพร้อมยืนยันได้
     */
    public function assertListingContent(
        FreshMarketSeller $seller,
        string $channel,
        array $data,
        \Illuminate\Http\UploadedFile|string|null $newMain = null,
        ?array $optionGroups = null,
        ?FreshMarketListing $existing = null,
        bool $confirmed = false,
    ): ?array {
        $clean = fn (mixed $v) => trim((string) preg_replace('/\s+/u', ' ', is_array($v) ? implode(', ', array_filter($v, 'is_scalar')) : (string) $v));
        $before = [];
        $after = [];
        foreach (['title', 'description', 'tags'] as $field) {
            $before[$field] = $clean($existing?->getAttribute($field));
            $after[$field] = array_key_exists($field, $data) ? $clean($data[$field]) : $before[$field];
        }

        $currentGroups = $existing ? app(FreshMarketOptionService::class)->groupsForApi($existing, true) : [];
        $before['options'] = ProductContentGuard::optionText($currentGroups);
        $after['options'] = $optionGroups === null ? $before['options'] : ProductContentGuard::optionText($optionGroups);

        if ($existing !== null && $newMain === null && $before === $after) {
            return null;
        }

        // ข้อความเปลี่ยน → เทียบกับรูปหลักเดิมด้วย (กันเปลี่ยนชื่อเป็นสินค้าอื่นหลังผ่านการตรวจ)
        $image = $newMain ?? $existing?->main_image_url;

        $denied = app(ProductContentGuard::class)->inspect((int) $seller->user_id ?: null, $channel, [
            'name' => $after['title'],
            'description' => $after['description'],
            'tags' => $after['tags'],
            'options' => $after['options'],
            'category' => FreshMarketCategory::whereKey($data['category_id'] ?? $existing?->category_id)->value('name'),
        ], $image, $newMain !== null || $existing === null || $existing->photoHeld());

        if ($denied === null) {
            return null;
        }

        if ($denied['can_confirm']) {
            // รูปนี้กับชื่อนี้แอดมินอนุมัติไปแล้ว
            if ($existing !== null && is_string($image) && app(ProductPhotoReviewService::class)->isApproved($existing, $image, $after['title'])) {
                return null;
            }
            if ($confirmed) {
                return $denied;
            }
        }

        throw FreshMarketException::make($denied['code'], $denied['message'], $denied['status'], [
            'can_confirm' => $denied['can_confirm'],
            'photo_issue' => $denied['photo_issue'],
        ]);
    }

    /**
     * ข้อความเมื่อลงขายครบเพดานต่อร้านแล้ว
     */
    public function listingLimitMessage(): string
    {
        return 'ร้านตลาดไทยพร้อมลงขายได้ร้านละไม่เกิน '.FreshMarketSeller::MAX_LISTINGS.' รายการ ตอนนี้ครบแล้ว หากต้องการลงมากกว่านี้กรุณารอระบบอัปเกรดร้านที่จะเปิดภายหลัง หรือลบรายการที่ไม่ขายแล้วก่อน';
    }

    /**
     * แคชแบ็คสูงสุด (%) ที่ร้านตั้งได้ = อัตรา GP (แพลตฟอร์มจ่ายแคชแบ็คจาก GP)
     */
    public function maxCashbackPercent(FreshMarketSeller $seller): float
    {
        $probe = new FreshMarketListing(['seller_id' => $seller->id]);
        $probe->setRelation('seller', $seller);

        return $this->gpRateFor($probe);
    }

    /**
     * อัตรา GP (%) ของสินค้า — อำนาจตัดสินอยู่ที่ PricingEngine (ร้านใหม่เดือนแรก 0% · จากนั้น 10% ทุกร้าน)
     */
    public function gpRateFor(FreshMarketListing $listing): float
    {
        $rate = (float) app(PricingEngine::class)->gpRateForFreshListing($listing);

        return round(max(0, min(100, $rate)), 2);
    }

    // ╔══════════════════════════════════════════╗
    // ║  ราคาร้าน ↔ ราคาออนไลน์ (2026-12-19)     ║
    // ╚══════════════════════════════════════════╝

    /**
     * ราคาร้านจากข้อมูลที่ร้านส่งมา: store_price (แอป/ฟอร์มใหม่) → price (ช่องทางเดิม = ราคาร้าน) → null
     *
     * @param  array<string, mixed>  $data
     */
    public static function storePriceInput(array $data): ?float
    {
        foreach (['store_price', 'price'] as $key) {
            if (isset($data[$key]) && is_numeric($data[$key]) && is_finite((float) $data[$key])) {
                return round(max(0.0, (float) $data[$key]), 2);
            }
        }

        return null;
    }

    /**
     * แปลงข้อมูลแก้สินค้าที่ร้านส่งมา: ราคาที่กรอก (store_price หรือ price เดิม) = ราคาร้าน
     * → เก็บ store_price และเอา price ออก (price = ราคาออนไลน์ ระบบตั้งเองด้วย syncListingPrice หลังบันทึก)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizePriceUpdate(array $data): array
    {
        $storePrice = self::storePriceInput($data);
        unset($data['price'], $data['store_price']);

        if ($storePrice !== null) {
            $data['store_price'] = $storePrice;
        }

        return $data;
    }

    /**
     * กันร้านเขียนทับสต็อกที่ขายไประหว่างเปิดหน้าแก้ (แอปและเว็บใช้ร่วมกัน — เรียกใน transaction, ล็อกแถวสินค้าก่อนเทียบ)
     *
     * - จำนวนที่ส่งมา = ที่ร้านเห็นตอนเปิดหน้า → ร้านไม่ได้แก้สต็อก ไม่แตะจำนวน (คงยอดที่ขายไปแล้ว)
     * - แก้จำนวน แต่ของจริงไม่ตรงที่เห็น → STOCK_CHANGED (409) ไม่บันทึกอะไร พร้อมจำนวนตอนนี้
     * - ไม่ส่งค่าที่เห็นมา (แอปรุ่นเก่า/ฟอร์มที่เปิดค้างไว้) / สินค้าไม่ได้นับสต็อกอยู่ → ตั้งค่าตามเดิม
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws FreshMarketException STOCK_CHANGED
     */
    public static function guardListingStock(FreshMarketListing $listing, array $data, ?int $expected): array
    {
        if ($expected === null || ! array_key_exists('quantity_available', $data)) {
            return $data;
        }

        $locked = FreshMarketListing::whereKey($listing->id)->lockForUpdate()->firstOrFail();

        if (! $locked->tracksStock()) {
            return $data;
        }

        $current = (int) $locked->quantity_available;

        if ((int) $data['quantity_available'] === $expected) {
            unset($data['quantity_available']);

            return $data;
        }

        if ($current !== $expected) {
            throw FreshMarketException::make(
                'STOCK_CHANGED',
                'สต็อกเปลี่ยนไปแล้ว (ตอนนี้เหลือ '.number_format($current).') กรุณาตรวจสอบแล้วบันทึกอีกครั้ง',
                409,
                ['stock_quantity' => $current, 'quantity_available' => $current]
            );
        }

        return $data;
    }

    /**
     * ราคาออนไลน์ (ส่งไรเดอร์) ของสินค้า = ราคาร้าน × (1 + GP% ของร้านนี้) — GP 0 (โปรฯ/สมาชิก) = ราคาร้าน
     */
    public function onlinePriceFor(FreshMarketListing $listing): float
    {
        $engine = app(PricingEngine::class);

        return $engine->onlinePrice($engine->storePriceOf($listing), $this->gpRateFor($listing));
    }

    /**
     * ซิงก์ราคาออนไลน์ของสินค้า 1 รายการ (หลังร้านแก้ราคา / GP เปลี่ยน / เดือนฟรีเริ่มหรือหมด) — คืน true เมื่อมีการเปลี่ยน
     *
     * ข้อมูลเก่าที่ store_price ว่าง → ถือว่า price เดิมคือราคาร้าน (ตรงกับที่ migration เติมให้แถวเดิม)
     * ออเดอร์ที่สั่งไปแล้วไม่กระทบ (ราคาล็อกบนรายการออเดอร์แล้ว)
     */
    public function syncListingPrice(FreshMarketListing $listing): bool
    {
        $engine = app(PricingEngine::class);
        $storePrice = $engine->storePriceOf($listing);
        $online = $engine->onlinePrice($storePrice, $this->gpRateFor($listing));

        $storeChanged = ! is_numeric($listing->getAttribute('store_price'));
        $priceChanged = abs($online - (float) $listing->getAttribute('price')) >= 0.005;

        if (! $storeChanged && ! $priceChanged) {
            return false;
        }

        // saveQuietly: แตะเฉพาะคอลัมน์ราคา ไม่ยิง observer สถานะ/สต็อกซ้ำ
        $listing->forceFill(['store_price' => $storePrice, 'price' => $online])->saveQuietly();

        return true;
    }

    /**
     * ซิงก์ราคาออนไลน์ทั้งตลาด (หรือเฉพาะร้าน) — เรียกหลังแอดมินเปลี่ยน GP ตลาดไทยพร้อม / ร้านสมัครสมาชิก
     *
     * @return int จำนวนสินค้าที่ราคาเปลี่ยน
     */
    public function syncListingPrices(?FreshMarketSeller $seller = null): int
    {
        $changed = 0;

        FreshMarketListing::query()
            ->when($seller !== null, fn ($q) => $q->where('seller_id', $seller->id))
            ->with('seller')
            ->chunkById(200, function ($listings) use (&$changed) {
                foreach ($listings as $listing) {
                    try {
                        $changed += $this->syncListingPrice($listing) ? 1 : 0;
                    } catch (\Throwable $e) {
                        Log::warning('FreshMarket: ซิงก์ราคาออนไลน์ไม่สำเร็จ', ['listing_id' => $listing->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        return $changed;
    }

    /**
     * ข้อมูลราคาที่ร้านเห็นตอนตั้งราคา: ราคาร้าน, ราคาออนไลน์ที่ลูกค้าเห็น, อัตรา GP และ "ร้านได้จริง" ทุกช่องทาง
     * ตลาดไทยพร้อมไม่มี VAT ทุกกรณี (vat_rate = 0, ไม่บวกผู้ซื้อ ไม่หักร้าน)
     *
     * @param  FreshMarketListing|FreshMarketSeller  $subject  สินค้า (ใช้ราคาร้านของสินค้า) หรือร้าน (ฟอร์มลงขายใหม่)
     * @param  float|null  $storePrice  ราคาร้านที่จะคำนวณ (null = ราคาร้านของสินค้า)
     *                                  gp_free และช่อง gp_free_* / gp_rate_after / gp_note เป็นสถานะของร้านนี้เอง (PricingEngine::gpStateForFreshSeller)
     * @return array<string, mixed> store_price, online_price, gp_rate, vat_rate, channel_preview + PricingEngine::gpStatePayload
     */
    public function pricingPayload(FreshMarketListing|FreshMarketSeller $subject, ?float $storePrice = null): array
    {
        $engine = app(PricingEngine::class);

        if ($subject instanceof FreshMarketSeller) {
            $listing = new FreshMarketListing(['seller_id' => $subject->id]);
            $listing->setRelation('seller', $subject);
        } else {
            $listing = $subject;
        }

        $store = round(max(0.0, $storePrice ?? $engine->storePriceOf($listing)), 2);
        $rate = $this->gpRateFor($listing);
        $seller = $listing->relationLoaded('seller') ? $listing->seller : $listing->seller()->first();

        return [
            ...PricingEngine::gpStatePayload($engine->gpStateForFreshSeller($seller)),
            'store_price' => $store,
            'online_price' => $engine->onlinePrice($store, $rate),
            'gp_rate' => $rate,
            'vat_rate' => 0.0,
            'channel_preview' => $engine->channelPreview($store, $rate, true),
        ];
    }

    /**
     * ช่องทางราคาจากวิธีรับสินค้าของออเดอร์ตลาดไทยพร้อม: rider = ออนไลน์ (บวก GP) · pickup = ราคาร้าน
     */
    public static function channelForDelivery(string $deliveryType): string
    {
        return $deliveryType === 'rider' ? PricingEngine::CHANNEL_ONLINE : PricingEngine::CHANNEL_PICKUP;
    }

    // ╔══════════════════════════════════════════╗
    // ║  ค้นหา                                    ║
    // ╚══════════════════════════════════════════╝

    /**
     * ค้นหาสินค้าตามพิกัด + เงื่อนไข (เฉพาะสินค้าที่ผู้ซื้อเห็นได้)
     *
     * @param  array  $filters  query, category_id (id หรือ slug), min_price, max_price, organic,
     *                          sort (distance|recommended|newest|popular|price_asc|price_desc — ร้านที่เปิดอยู่ขึ้นก่อนเสมอ)
     */
    public function searchListings(float $lat, float $lng, ?float $radiusKm = null, array $filters = []): Collection
    {
        $radius = min(
            $radiusKm ?? (float) $this->settings()->default_search_radius_km,
            (float) $this->settings()->max_search_radius_km
        );

        // ร้านเคลื่อนที่ที่เปิดอยู่ใช้ตำแหน่งปัจจุบัน / ร้านที่ปิดยังแสดง (สั่งไม่ได้) — ดู FreshMarketListing::scopeNearby
        $query = FreshMarketListing::visibleToBuyers()
            ->inStock()
            ->nearby($lat, $lng, $radius)
            ->with(['seller:'.FreshMarketSeller::SUMMARY_COLUMNS, 'category:id,name,icon'])
            ->withCount('optionGroups');

        if (! empty($filters['query'])) {
            $query->search($filters['query']);
        }

        if (! empty($filters['category_id'])) {
            $query->inCategory($filters['category_id']);
        }

        if (isset($filters['min_price']) || isset($filters['max_price'])) {
            $query->priceRange(
                isset($filters['min_price']) && $filters['min_price'] !== '' ? (float) $filters['min_price'] : null,
                isset($filters['max_price']) && $filters['max_price'] !== '' ? (float) $filters['max_price'] : null
            );
        }

        if (! empty($filters['organic'])) {
            $query->where('is_organic', true);
        }

        return $query->sortNearby($filters['sort'] ?? 'distance')->limit(50)->get();
    }

    /**
     * ค้นหาสินค้าตาม preference ของผู้ซื้อ
     */
    public function searchByPreference(FreshMarketBuyerPreference $preference): Collection
    {
        if (! $preference->hasLocation()) {
            return collect();
        }

        $filters = [];

        if ($preference->preferred_categories) {
            $filters['category_id'] = $preference->preferred_categories[0] ?? null;
        }

        if ($preference->max_price) {
            $filters['max_price'] = $preference->max_price;
        }

        if ($preference->preferred_organic) {
            $filters['organic'] = true;
        }

        return $this->searchListings(
            (float) $preference->latitude,
            (float) $preference->longitude,
            $preference->max_distance_km !== null ? (float) $preference->max_distance_km : null,
            $filters
        );
    }

    // ╔══════════════════════════════════════════╗
    // ║  ค่าส่งไรเดอร์                            ║
    // ╚══════════════════════════════════════════╝

    /**
     * คำนวณค่าส่งไรเดอร์จากร้าน → ตำแหน่งผู้ซื้อ (คำนวณฝั่งเซิร์ฟเวอร์เท่านั้น)
     *
     * ไรเดอร์รอบ 2: total_fee = ค่าส่งเต็ม · fee/buyer_fee = ที่ผู้ซื้อจ่าย (ร้านเลือกส่งฟรีได้)
     * + ระยะตามถนน (distance_source, route_polyline) + โบนัสที่ร้านเติม + cod (ปิดเสมอ — ยกเลิกเก็บเงินปลายทาง 2026-12-17)
     *
     * ส่งยอดสินค้า ($itemsSubtotal) มาด้วย → จำกัดค่าส่งที่ร้านออก + โบนัส ไม่ให้เกินรายได้ร้าน (ยอด − GP) ของออเดอร์นั้น (C1)
     * ลดค่าส่งที่ออกให้ก่อน (ผู้ซื้อจ่ายส่วนที่เหลือ → subsidy_capped) แล้วลดโบนัส (bonus_capped)
     * ไม่ส่งยอดมา = ยังไม่จำกัด (ตอนสร้างออเดอร์จำกัดอีกครั้งจากราคาที่ล็อกแล้ว)
     *
     * @param  float|null  $itemsSubtotal  ยอดสินค้าของออเดอร์ (ไม่รวมค่าส่ง)
     * @param  float|null  $sellerNet  รายได้ร้านที่คิดไว้แล้ว (ตะกร้าหลายรายการ — GP ต่อบรรทัด สูตรเดียวกับตอนสร้างออเดอร์)
     *                                 null = คิดจาก $itemsSubtotal × GP ของ $listing (สั่งสินค้าเดียว)
     * @return array{available: bool, code: ?string, message: ?string, distance_km: ?float, total_fee: float, estimated_duration_minutes: ?int, max_distance_km: float, fee: float, fee_full: float, buyer_fee: float, distance_source: ?string, route_polyline: ?string, rider_earnings: float, shop_bonus: float, shop_subsidy: float, rider_total: float, surcharge: float, free_delivery: bool, subsidy_capped: bool, bonus_capped: bool, cod: array{available: bool, reason: ?string}}
     */
    public function quoteDelivery(FreshMarketListing $listing, float $lat, float $lng, ?float $itemsSubtotal = null, ?float $sellerNet = null): array
    {
        $maxKm = (float) Setting::get('rider.max_distance_km', 15);
        $listing->loadMissing('seller');
        $calculator = app(DeliveryFeeCalculator::class);
        $result = [
            'available' => false,
            'code' => null,
            'message' => null,
            'distance_km' => null,
            'total_fee' => 0.0,
            'estimated_duration_minutes' => null,
            // ⏱️ (2026-12-23) ช่วงเวลาที่ลูกค้าจะได้ของ (นาที) = เตรียมของ + ไรเดอร์ไปร้าน + วิ่งส่ง
            'prep_minutes' => null,
            'rider_to_shop_minutes' => null,
            'eta_min_minutes' => null,
            'eta_max_minutes' => null,
            'max_distance_km' => $maxKm,
            // ===== ไรเดอร์รอบ 2 (คีย์เดียวกับ rider ของตะกร้าร้านค้า) =====
            'fee' => 0.0,
            'fee_full' => 0.0,
            'buyer_fee' => 0.0,
            'distance_source' => null,
            'route_polyline' => null,
            'rider_earnings' => 0.0,
            'shop_bonus' => 0.0,
            'shop_subsidy' => 0.0,
            'rider_total' => 0.0,
            'surcharge' => 0.0,
            'free_delivery' => DeliveryFeeCalculator::storeFreeDelivery($listing->seller),
            'subsidy_capped' => false,
            'bonus_capped' => false,
            // 🚫 (2026-12-17) ยกเลิกเก็บเงินปลายทาง — คงคีย์ไว้ให้แอปรุ่นเก่า (available = false เสมอ)
            'cod' => [
                'available' => false,
                'reason' => PaymentMethod::COD_DISABLED_MESSAGE,
            ],
        ];

        if (! $this->settings()->rider_enabled) {
            return array_merge($result, ['code' => 'RIDER_DISABLED', 'message' => 'ขณะนี้ยังไม่เปิดบริการส่งด้วยไรเดอร์']);
        }

        if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return array_merge($result, ['code' => 'DELIVERY_LOCATION_REQUIRED', 'message' => 'กรุณาปักหมุดตำแหน่งจัดส่งให้ถูกต้อง']);
        }

        $seller = $listing->seller;

        // ร้านปิดอยู่ (รวมร้านเคลื่อนที่ที่ยังไม่ได้เปิดร้านวันนี้) → ยังไม่รู้จุดรับของ และสั่งไม่ได้
        if ($seller && ! $seller->isOpenNow()) {
            return array_merge($result, ['code' => 'SHOP_CLOSED', 'message' => 'ร้าน'.($seller->closedMessage() ?? FreshMarketSeller::CLOSED_MESSAGE)]);
        }

        // จุดรับของ: ร้านเคลื่อนที่ = ตำแหน่งที่เปิดร้านตอนนี้ / ร้านประจำ = พิกัดร้าน / ไม่มีทั้งคู่ = พิกัดสินค้า
        $pickup = $seller?->pickupPoint();
        $pickupLat = $pickup ? $pickup['latitude'] : ($listing->latitude !== null ? (float) $listing->latitude : null);
        $pickupLng = $pickup ? $pickup['longitude'] : ($listing->longitude !== null ? (float) $listing->longitude : null);

        if (! $pickupLat || ! $pickupLng) {
            return array_merge($result, [
                'code' => 'PICKUP_LOCATION_MISSING',
                'message' => 'ร้านนี้ยังไม่ได้ปักหมุดตำแหน่งร้าน จึงยังส่งด้วยไรเดอร์ไม่ได้ กรุณาเลือกรับเอง',
            ]);
        }

        try {
            $quote = $calculator->quote($pickupLat, $pickupLng, $lat, $lng, $seller);
        } catch (\Throwable $e) {
            Log::error('FreshMarket: คำนวณค่าส่งไรเดอร์ล้มเหลว', ['listing_id' => $listing->id, 'error' => $e->getMessage()]);

            return array_merge($result, ['code' => 'QUOTE_FAILED', 'message' => 'คำนวณค่าส่งไม่สำเร็จ กรุณาลองใหม่อีกครั้ง']);
        }

        // เพดานต้นทุนไรเดอร์ของร้าน (C1) — รู้ยอดสินค้าแล้วเท่านั้น
        // รอบแก้ 2 (B10): ตะกร้าหลายรายการส่ง $sellerNet ที่คิด GP ต่อบรรทัดมาแล้ว → ค่าส่งที่แสดง = ค่าส่งที่เก็บจริงตอนสั่ง
        if (($sellerNet !== null || $itemsSubtotal !== null)
            && ((float) ($quote['shop_subsidy'] ?? 0) > 0 || (float) ($quote['shop_bonus'] ?? 0) > 0)) {
            $quote = DeliveryFeeCalculator::capShopCosts($quote, $sellerNet ?? $this->expectedSellerNet($listing, (float) $itemsSubtotal));
        }

        $distance = round((float) ($quote['distance_km'] ?? 0), 2);
        $maxKm = isset($quote['max_distance_km']) ? (float) $quote['max_distance_km'] : $maxKm;
        $result['max_distance_km'] = $maxKm;
        $result['distance_km'] = $distance;
        $result['total_fee'] = round((float) ($quote['total_fee'] ?? 0), 2);
        $result['estimated_duration_minutes'] = isset($quote['estimated_duration_minutes']) ? (int) $quote['estimated_duration_minutes'] : null;
        foreach (['prep_minutes', 'rider_to_shop_minutes', 'eta_min_minutes', 'eta_max_minutes'] as $etaKey) {
            $result[$etaKey] = isset($quote[$etaKey]) ? (int) $quote[$etaKey] : null;
        }
        $result = array_merge($result, $this->riderQuoteFields($quote));

        $outOfArea = array_key_exists('within_service_area', $quote)
            ? ! $quote['within_service_area']
            : ($maxKm > 0 && $distance > $maxKm);

        if ($outOfArea) {
            return array_merge($result, [
                'code' => 'OUT_OF_DELIVERY_AREA',
                'message' => 'ระยะทาง '.number_format($distance, 1).' กม. เกินพื้นที่ให้บริการไรเดอร์ (สูงสุด '.number_format($maxKm, 0).' กม.)',
            ]);
        }

        $result['available'] = true;

        return $result;
    }

    /**
     * คีย์ค่าส่งไรเดอร์รอบ 2 จากใบเสนอราคาของ DeliveryFeeCalculator (ชุดเดียวกับ rider ของตะกร้าร้านค้า)
     *
     * @param  array<string, mixed>  $quote
     * @return array<string, mixed>
     */
    private function riderQuoteFields(array $quote): array
    {
        return [
            'fee' => round((float) ($quote['buyer_fee'] ?? $quote['total_fee'] ?? 0), 2),
            'fee_full' => round((float) ($quote['total_fee'] ?? 0), 2),
            'buyer_fee' => round((float) ($quote['buyer_fee'] ?? $quote['total_fee'] ?? 0), 2),
            'distance_source' => $quote['distance_source'] ?? null,
            'route_polyline' => $quote['route_polyline'] ?? null,
            'rider_earnings' => round((float) ($quote['rider_earnings'] ?? 0), 2),
            'shop_bonus' => round((float) ($quote['shop_bonus'] ?? 0), 2),
            'shop_subsidy' => round((float) ($quote['shop_subsidy'] ?? 0), 2),
            'rider_total' => round((float) ($quote['rider_total'] ?? 0), 2),
            'surcharge' => round((float) ($quote['surcharge'] ?? 0), 2),
            'free_delivery' => (bool) ($quote['free_delivery'] ?? false),
            'subsidy_capped' => (bool) ($quote['subsidy_capped'] ?? false),
            'bonus_capped' => (bool) ($quote['bonus_capped'] ?? false),
        ];
    }

    /**
     * รายได้สุทธิที่ร้านตลาดไทยพร้อมคาดว่าจะได้ = ยอดสินค้า − GP (อัตราปัจจุบัน) — ฐานของเพดานต้นทุนไรเดอร์ (C1)
     *
     * สูตรเดียวกับ seller_earning ตอนสร้างออเดอร์ (แคชแบ็ค/ค่าแนะนำจ่ายจาก GP ไม่หักร้าน)
     */
    public function expectedSellerNet(FreshMarketListing $listing, float $itemsSubtotal): float
    {
        return $this->expectedSellerNetForLines([['listing' => $listing, 'line_total' => $itemsSubtotal]]);
    }

    /**
     * รายได้สุทธิที่ร้านคาดว่าจะได้จากหลายบรรทัด (ส่งไรเดอร์) — ใช้เป็นเพดานค่าส่งที่ร้านออก/โบนัส
     *
     * GP บวกบนราคาร้าน (2026-12-19) → ร้านได้ = ยอดราคาร้านของบรรทัด (store_line_total จาก resolveLine)
     * บรรทัดที่ไม่มี store_line_total (ส่งมาแค่ยอดออนไลน์) → ถอด GP ออก: ยอดออนไลน์ ÷ (1 + GP%) ปัดสตางค์
     * → ตัวเลขเดียวกับ seller_earning ที่ createOrderFromItems ล็อกบนออเดอร์
     *
     * @param  iterable<array{listing: FreshMarketListing, line_total: float|int|string, store_line_total?: float|int|string}>  $lines
     */
    public function expectedSellerNetForLines(iterable $lines): float
    {
        $rates = [];
        $net = 0.0;
        $engine = app(PricingEngine::class);

        foreach ($lines as $line) {
            /** @var FreshMarketListing $listing */
            $listing = $line['listing'];

            if (isset($line['store_line_total']) && is_numeric($line['store_line_total'])) {
                $net += max(0.0, round((float) $line['store_line_total'], 2));

                continue;
            }

            $lineTotal = max(0.0, (float) $line['line_total']);
            $rate = $rates[$listing->id] ??= $this->gpRateFor($listing);
            $net += $engine->storePriceFromOnline($lineTotal, $rate);
        }

        return round(max(0.0, $net), 2);
    }

    /**
     * วิธีชำระเริ่มต้นเมื่อผู้ซื้อไม่ได้เลือก (เช่น LINE / ฟอร์มเว็บรุ่นเก่า)
     *
     * 🚫 (2026-12-17) ยกเลิกเก็บเงินปลายทางทุกช่องทาง → ค่าเริ่มต้นเป็น wallet เสมอ ไม่ว่ารับเองหรือส่งด้วยไรเดอร์
     *    (ช่องทางเก่าที่ยังส่ง 'cod' มาเป็นค่าเริ่มต้นก็ได้ wallet — ผู้ซื้อต้องเติมเงินเข้ากระเป๋าก่อนสั่ง)
     */
    public function defaultPaymentFor(string $deliveryType, ?string $preferredDefault): ?string
    {
        return 'wallet';
    }

    // ╔══════════════════════════════════════════╗
    // ║  สร้างออเดอร์                             ║
    // ╚══════════════════════════════════════════╝

    /**
     * วิธีชำระเงินที่เปิดอยู่
     *
     * 🚫 (2026-12-17) ไม่มีเก็บเงินปลายทางแล้ว — ไม่อ่าน fresh_market cod_enabled อีก (คอลัมน์คงไว้เฉย ๆ)
     *
     * @return array<int, string> wallet
     */
    public function availablePaymentMethods(): array
    {
        $methods = [];

        if ($this->settings()->escrow_enabled) {
            $methods[] = 'wallet';
        }

        return $methods;
    }

    /**
     * ตรวจ/แปลงวิธีชำระเงิน ('escrow' เดิม = 'wallet')
     *
     * @param  string|null  $requested  ที่ผู้ใช้เลือก (null = ใช้ค่าเริ่มต้น)
     * @param  string|null  $preferredDefault  ค่าเริ่มต้นที่ช่องทางนั้นอยากใช้
     * @param  string|null  $cashProblem  เหตุผลที่จ่ายเงินสดไม่ได้ (null = จ่ายได้ ดู pickupCashProblem)
     *
     * @throws FreshMarketException PAYMENT_METHOD_DISABLED
     */
    public function resolvePaymentMethod(?string $requested, ?string $preferredDefault = null, ?string $cashProblem = PaymentMethod::COD_DISABLED_MESSAGE): string
    {
        // 💵 เงินสดได้เฉพาะรับเองที่ร้านที่เปิดไว้ — นอกนั้นปฏิเสธชัด ๆ ก่อนเช็คอื่น
        if ($requested !== null && PaymentMethod::isCod($requested)) {
            if ($cashProblem !== null) {
                throw FreshMarketException::make('COD_NOT_AVAILABLE', $cashProblem, 422);
            }

            return PaymentMethod::COD;
        }

        $available = $this->availablePaymentMethods();

        if (empty($available)) {
            throw FreshMarketException::make('PAYMENT_METHOD_DISABLED', 'ขณะนี้ตลาดไทยพร้อมยังไม่เปิดรับชำระเงิน', 422);
        }

        $requested = $requested === 'escrow' ? 'wallet' : $requested;

        if ($requested === null || $requested === '') {
            return ($preferredDefault && in_array($preferredDefault, $available, true)) ? $preferredDefault : $available[0];
        }

        if ($requested === 'transfer') {
            throw FreshMarketException::make(
                'PAYMENT_METHOD_DISABLED',
                'ยังไม่รองรับการโอนเงิน กรุณาเติมเงินเข้ากระเป๋าแล้วชำระผ่าน Wallet',
                422
            );
        }

        if (! in_array($requested, $available, true)) {
            throw FreshMarketException::make('PAYMENT_METHOD_DISABLED', 'วิธีชำระเงินนี้ปิดใช้งานอยู่', 422);
        }

        return $requested;
    }

    /**
     * 💵 (เจ้าของสั่ง 2027-01-02) จ่ายเงินสดได้เฉพาะมารับเองที่ร้าน และร้านเปิดรับเงินสดไว้
     *
     * @return string|null เหตุผลที่จ่ายเงินสดไม่ได้ · null = จ่ายได้
     */
    public function pickupCashProblem(string $deliveryType, ?FreshMarketSeller $seller): ?string
    {
        if ($deliveryType !== 'pickup') {
            return PaymentMethod::COD_DISABLED_MESSAGE;
        }

        return $seller?->acceptsPickupCash() ? null : PaymentMethod::PICKUP_CASH_UNAVAILABLE;
    }

    /**
     * สร้างคำสั่งซื้อสินค้าเดียว (ทางเดิมของเว็บ/API/LINE) → ส่งต่อไปทางหลายรายการ
     *
     * @param  array  $data  quantity, option_ids (ตัวเลือกที่เลือก), item_note, delivery_type (pickup|rider),
     *                       payment_method (wallet|cod|null), default_payment_method, buyer_latitude, buyer_longitude,
     *                       delivery_address, delivery_notes, channel
     * @param  float|null  $maxGrandTotal  ยอดสูงสุดที่ผู้ซื้อเห็นตอนกดยืนยัน (สินค้า + ค่าส่ง) — เกิน = 409 PRICE_CHANGED
     *                                     ไม่สร้างออเดอร์ ไม่ตัดเงิน (null = ไม่ตรวจ เช่น LINE ที่ยังไม่มีหน้ายืนยันยอด)
     *
     * @throws FreshMarketException
     */
    public function createOrder(User $buyer, FreshMarketListing $listing, array $data, ?float $maxGrandTotal = null): FreshMarketOrder
    {
        $quantity = (int) ($data['quantity'] ?? 1);

        if ($quantity < 1 || $quantity > 999) {
            throw FreshMarketException::make('INVALID_QUANTITY', 'จำนวนสินค้าไม่ถูกต้อง', 422);
        }

        $hasOptions = array_key_exists('option_ids', $data) && $data['option_ids'] !== null;

        // LINE ยังไม่มีขั้นเลือกตัวเลือก → กลุ่มที่บังคับใช้ตัวเลือกที่ถูกที่สุดให้อัตโนมัติ
        if (! array_key_exists('apply_default_options', $data)) {
            $data['apply_default_options'] = ! $hasOptions && ($data['channel'] ?? null) === 'line';
        }

        return $this->createOrderFromItems($buyer, (int) $listing->seller_id, [[
            'listing_id' => (int) $listing->id,
            'quantity' => $quantity,
            'option_ids' => $hasOptions ? $data['option_ids'] : [],
            'note' => $data['item_note'] ?? null,
        ]], $data, $maxGrandTotal);
    }

    /**
     * สร้างคำสั่งซื้อหลายรายการจากร้านเดียว (ตะกร้า / แอป / เว็บ) — ราคา ตัวเลือก ค่าส่ง GP คำนวณฝั่งเซิร์ฟเวอร์ทั้งหมด
     *
     * @param  int  $sellerId  ร้านของออเดอร์ (ทุกรายการต้องเป็นของร้านนี้)
     * @param  array<int, array{listing_id: int, quantity: int, option_ids?: array, note?: ?string}>  $items
     * @param  array  $data  delivery_type, payment_method, default_payment_method, buyer_latitude, buyer_longitude,
     *                       delivery_address, delivery_notes, channel, apply_default_options (bool),
     *                       cart_item_ids (รายการตะกร้าที่ต้องลบเมื่อสั่งสำเร็จ — lock + ตรวจครบในธุรกรรมเดียวกัน)
     * @param  float|null  $maxGrandTotal  ยอดสูงสุดที่ผู้ซื้อยอมจ่าย (สินค้า + ค่าส่ง) — เกิน = PRICE_CHANGED ไม่สร้างออเดอร์
     *                                     (ใช้กับการจ่ายล่วงหน้าด้วยเหรียญ TPIX: ราคาขึ้นระหว่างโอน ต้องไม่หักเงินเดิมในกระเป๋าเพิ่ม)
     *                                     ❗ ห้ามรับค่าจาก input ผู้ใช้ — โค้ดฝั่งเซิร์ฟเวอร์ส่งเองเท่านั้น
     *
     * @throws FreshMarketException
     */
    public function createOrderFromItems(User $buyer, int $sellerId, array $items, array $data, ?float $maxGrandTotal = null): FreshMarketOrder
    {
        return $this->buildOrderFromItems($buyer, $sellerId, $items, $data, false, $maxGrandTotal);
    }

    /**
     * คำนวณยอดของคำสั่งซื้อแบบเดียวกับตอนสั่งจริง โดยไม่สร้างออเดอร์ (ไม่ตัดสต็อก ไม่หักเงิน ไม่แจ้งร้าน)
     *
     * ผ่านด่านเดียวกันทั้งหมด: ร้านเปิด · สต็อก · ตัวเลือก · ค่าส่งไรเดอร์ (จำกัดเพดานร้านแล้ว) · กติกา COD
     * ใช้ออกยอดเหรียญ TPIX ก่อนจ่าย — ยอดที่ได้ตรงกับยอดที่ createOrderFromItems จะเก็บจริง
     *
     * @return array{total_amount: float, delivery_fee: float, grand_total: float, lines: int, seller_id: int, shop_name: string, payment_method: string}
     *
     * @throws FreshMarketException
     */
    public function previewOrderFromItems(User $buyer, int $sellerId, array $items, array $data): array
    {
        return $this->buildOrderFromItems($buyer, $sellerId, $items, $data, true, null);
    }

    /**
     * ตัวสร้างออเดอร์จริง ($preview = true → คืนยอดก่อนเขียนข้อมูลใด ๆ)
     *
     * @return FreshMarketOrder|array<string, mixed>
     *
     * @throws FreshMarketException
     */
    protected function buildOrderFromItems(User $buyer, int $sellerId, array $items, array $data, bool $preview, ?float $maxGrandTotal): FreshMarketOrder|array
    {
        $lines = $this->normalizeOrderLines($items);

        $deliveryType = $data['delivery_type'] ?? 'pickup';

        if (! in_array($deliveryType, ['pickup', 'rider'], true)) {
            throw FreshMarketException::make('INVALID_DELIVERY_TYPE', 'รองรับเฉพาะรับเองหรือส่งด้วยไรเดอร์', 422);
        }

        $seller = FreshMarketSeller::find($sellerId);

        // ไม่ได้เลือกวิธีจ่ายมา = wallet เสมอ · cod = เงินสดที่ร้าน (เฉพาะรับเอง + ร้านเปิดรับ)
        $paymentMethod = $this->resolvePaymentMethod(
            $data['payment_method'] ?? null,
            $this->defaultPaymentFor($deliveryType, $data['default_payment_method'] ?? null),
            $this->pickupCashProblem($deliveryType, $seller)
        );

        if (! $seller || ! $seller->isVisibleToBuyers()) {
            throw FreshMarketException::make('LISTING_UNAVAILABLE', 'ร้านนี้ไม่พร้อมรับออเดอร์ในขณะนี้', 409);
        }

        // ร้านปิดอยู่ (กดปิดร้าน / เลยเวลาปิด / นอกเวลาเปิดที่ตั้งไว้ / ร้านเคลื่อนที่ยังไม่เปิดวันนี้) → เห็นร้านได้แต่สั่งไม่ได้
        if (! $seller->isOpenNow()) {
            throw FreshMarketException::make('SHOP_CLOSED', 'ร้าน'.($seller->closedMessage() ?? FreshMarketSeller::CLOSED_MESSAGE), 409);
        }

        // ห้ามซื้อสินค้าร้านตัวเอง (กันปั่น escrow/แคชแบ็ค)
        if ((int) $seller->user_id === (int) $buyer->id) {
            throw FreshMarketException::make('SELF_PURCHASE', 'ไม่สามารถสั่งซื้อสินค้าของร้านตัวเองได้', 403);
        }

        // 🚩 (2026-12-19) ผู้ซื้อ/ร้านถูกแบนบทบาท หรือบล็อกกันอยู่ → สั่งไม่ได้ (รวมโหมด preview)
        if ($partyReason = app(\App\Services\Moderation\PartyModerationService::class)->orderBlockReason((int) $buyer->id, (int) $seller->user_id)) {
            throw FreshMarketException::make('PARTY_BLOCKED', $partyReason, 403);
        }

        // รายการแรกใช้เป็นจุดรับของสำรอง (ร้านที่ยังไม่ปักหมุด) และคอลัมน์เดิมของออเดอร์
        $listing = FreshMarketListing::find($lines[0]['listing_id']);

        if (! $listing) {
            throw FreshMarketException::make('LISTING_UNAVAILABLE', 'สินค้านี้ไม่พร้อมขาย', 409);
        }

        if ((int) $listing->seller_id !== (int) $seller->id) {
            throw FreshMarketException::make('MIXED_SELLERS', 'สั่งได้ทีละร้าน กรุณาแยกออเดอร์ตามร้าน', 422);
        }

        $listing->setRelation('seller', $seller);

        // 💵 cod มาถึงตรงนี้ได้เฉพาะรับเองที่ร้าน (ด่านเดียวคือ resolvePaymentMethod ด้านบน) · cod ที่ส่งด้วยไรเดอร์ = ออเดอร์เก่าเท่านั้น

        $deliveryFee = 0.0;
        $distance = null;
        // ไรเดอร์รอบ 2: ล็อกโบนัสไรเดอร์ที่ร้านจ่าย + ค่าส่งที่ร้านออกแทน ณ ตอนสั่ง (งานไรเดอร์/การแบ่งเงินอ่านจากออเดอร์)
        // จำกัดเพดานจากราคาที่ล็อกแล้วภายใน transaction ด้านล่าง (C1)
        $riderPricing = ['rider_bonus_amount' => 0.0, 'delivery_subsidy_amount' => 0.0];
        $riderQuote = null;
        $buyerLat = isset($data['buyer_latitude']) && is_numeric($data['buyer_latitude']) ? (float) $data['buyer_latitude'] : null;
        $buyerLng = isset($data['buyer_longitude']) && is_numeric($data['buyer_longitude']) ? (float) $data['buyer_longitude'] : null;
        $address = trim((string) ($data['delivery_address'] ?? ''));

        if ($deliveryType === 'rider') {
            if ($buyerLat === null || $buyerLng === null) {
                throw FreshMarketException::make('DELIVERY_LOCATION_REQUIRED', 'กรุณาปักหมุดตำแหน่งจัดส่ง', 422);
            }

            if ($address === '') {
                throw FreshMarketException::make('DELIVERY_ADDRESS_REQUIRED', 'กรุณากรอกที่อยู่จัดส่ง', 422);
            }

            $quote = $this->quoteDelivery($listing, $buyerLat, $buyerLng);

            if (! $quote['available']) {
                throw FreshMarketException::make($quote['code'] ?? 'RIDER_UNAVAILABLE', $quote['message'] ?? 'ส่งด้วยไรเดอร์ไม่ได้ในขณะนี้', 422);
            }

            // ผู้ซื้อจ่าย buyer_fee (ร้านเลือกส่งฟรี = 0) · ค่าส่งเต็มยังอยู่ใน total_fee
            $deliveryFee = round((float) ($quote['buyer_fee'] ?? $quote['total_fee']), 2);
            $distance = $quote['distance_km'];
            $riderPricing = [
                'rider_bonus_amount' => round((float) ($quote['shop_bonus'] ?? 0), 2),
                'delivery_subsidy_amount' => round((float) ($quote['shop_subsidy'] ?? 0), 2),
            ];
            $riderQuote = [
                'total_fee' => (float) ($quote['fee_full'] ?? $quote['total_fee'] ?? 0),
                'rider_earnings' => (float) ($quote['rider_earnings'] ?? 0),
                'shop_subsidy' => $riderPricing['delivery_subsidy_amount'],
                'shop_bonus' => $riderPricing['rider_bonus_amount'],
                'free_delivery' => (bool) ($quote['free_delivery'] ?? false),
            ];
        }

        $data['preferred_rider_id'] = $this->preferredRiderFor($buyer, $data, $deliveryType, $seller); // ไรเดอร์รอบ 2: ล็อกเรียกไรเดอร์ (2026-12-20: ต้องว่างกับร้านนี้ตอนนี้)

        $order = DB::transaction(function () use (
            $buyer, $seller, $lines, $deliveryType, $paymentMethod,
            $deliveryFee, $distance, $buyerLat, $buyerLng, $address, $data, $riderPricing, $riderQuote,
            $preview, $maxGrandTotal
        ) {
            // ตะกร้า: lock + ตรวจว่ารายการยังอยู่ครบ (กดชำระซ้ำ/สองแท็บพร้อมกัน → ครั้งที่สองไม่มีของในตะกร้าแล้ว)
            $cartItemIds = FreshMarketCartItem::normalizeOptionIds($data['cart_item_ids'] ?? []);

            if (! empty($cartItemIds)) {
                $cartRows = FreshMarketCartItem::whereIn('id', $cartItemIds)
                    ->where('user_id', $buyer->id)
                    ->lockForUpdate()
                    ->get();

                if ($cartRows->count() !== count($cartItemIds)) {
                    throw FreshMarketException::make('CART_CHANGED', 'ตะกร้ามีการเปลี่ยนแปลง กรุณาตรวจสอบตะกร้าอีกครั้ง', 409);
                }
            }

            // lock สินค้าทุกรายการ (เรียงตาม id กัน deadlock) → อ่านราคา/สต็อก/ตัวเลือกล่าสุด
            $listingIds = array_values(array_unique(array_column($lines, 'listing_id')));
            sort($listingIds);
            $lockedListings = FreshMarketListing::whereIn('id', $listingIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $qtyByListing = [];
            foreach ($lines as $line) {
                $qtyByListing[$line['listing_id']] = ($qtyByListing[$line['listing_id']] ?? 0) + $line['quantity'];
            }

            foreach ($listingIds as $listingId) {
                $locked = $lockedListings->get($listingId);

                if (! $locked) {
                    throw FreshMarketException::make('LISTING_UNAVAILABLE', 'มีสินค้าบางรายการไม่พร้อมขายแล้ว', 409);
                }

                if ((int) $locked->seller_id !== (int) $seller->id) {
                    throw FreshMarketException::make('MIXED_SELLERS', 'สั่งได้ทีละร้าน กรุณาแยกออเดอร์ตามร้าน', 422);
                }

                if (! $locked->isAvailableForPurchase()) {
                    throw FreshMarketException::make('LISTING_UNAVAILABLE', 'สินค้า "'.$locked->title.'" ไม่พร้อมขายแล้ว', 409);
                }

                if ($locked->tracksStock() && $locked->quantity_available < $qtyByListing[$listingId]) {
                    throw FreshMarketException::make(
                        'OUT_OF_STOCK',
                        'สินค้า "'.$locked->title.'" ไม่เพียงพอ (เหลือ '.$locked->quantity_available.' '.$locked->unit.')',
                        409
                    );
                }

                $locked->setRelation('seller', $seller);
            }

            // ราคาต่อบรรทัด = ราคาสินค้า + ตัวเลือก (ตรวจกติกาตัวเลือกทุกบรรทัด) → GP + แคชแบ็คต่อบรรทัด
            // 🧭 (2026-12-19) ส่งไรเดอร์ = ราคาออนไลน์ (ราคาร้าน + GP) · รับเอง = ราคาร้าน GP 0 · ตลาดไทยพร้อมไม่มี VAT
            //    GP ของบรรทัด = ยอดออนไลน์ − ยอดราคาร้าน → ร้านได้ยอดราคาร้านเต็มทุกสตางค์
            //    ราคาอ่านจากแถวที่ lock แล้วตอนนี้ → ร้านแก้ราคาภายหลัง ออเดอร์นี้ไม่เปลี่ยน (snapshot บนรายการออเดอร์)
            $channel = self::channelForDelivery($deliveryType);
            $optionService = app(FreshMarketOptionService::class);
            $resolved = [];
            $gpRates = [];
            $totalAmount = 0.0;
            $platformFee = 0.0;
            $cashback = 0.0;

            foreach ($lines as $line) {
                $locked = $lockedListings->get($line['listing_id']);
                $rate = $gpRates[$locked->id] ??= ($channel === PricingEngine::CHANNEL_ONLINE ? $this->gpRateFor($locked) : 0.0);
                $priced = $optionService->resolveLine(
                    $locked,
                    $line['option_ids'],
                    $line['quantity'],
                    $line['note'],
                    (bool) ($data['apply_default_options'] ?? false),
                    $channel,
                    $rate
                );

                $lineGp = round(max(0.0, $priced['line_total'] - $priced['store_line_total']), 2);
                $lineCashback = $this->computeCashback($locked, $line['quantity'], $priced['line_total'], $lineGp);

                $resolved[] = $priced + [
                    'listing' => $locked,
                    'gp_rate' => $rate,
                    'platform_fee' => $lineGp,
                    'cashback_amount' => $lineCashback,
                ];

                $totalAmount += $priced['line_total'];
                $platformFee += $lineGp;
                $cashback += $lineCashback;
            }

            $totalAmount = round($totalAmount, 2);
            $platformFee = round($platformFee, 2);
            $cashback = round(min($cashback, $platformFee), 2);
            $first = $resolved[0];

            // ไรเดอร์รอบ 2 (C1): ค่าส่งที่ร้านออก + โบนัส ≤ รายได้ร้าน (ยอดสินค้า − GP) จากราคาที่ล็อกแล้ว
            // ลดค่าส่งที่ออกให้ก่อน (ผู้ซื้อจ่ายส่วนที่เหลือ) แล้วลดโบนัส — ค่าที่ล็อกบนออเดอร์ = ที่จำกัดแล้ว
            if ($riderQuote !== null && ($riderQuote['shop_subsidy'] > 0 || $riderQuote['shop_bonus'] > 0)) {
                $capped = DeliveryFeeCalculator::capShopCosts($riderQuote, round($totalAmount - $platformFee, 2));
                $deliveryFee = round((float) $capped['buyer_fee'], 2);
                $riderPricing = [
                    'rider_bonus_amount' => round((float) $capped['shop_bonus'], 2),
                    'delivery_subsidy_amount' => round((float) $capped['shop_subsidy'], 2),
                ];
            }

            // อัตรา GP ของออเดอร์: ทุกรายการอัตราเดียวกัน = อัตรานั้น, ต่างกัน = อัตราเฉลี่ยถ่วงน้ำหนัก
            $distinctRates = array_values(array_unique(array_map(fn ($r) => (string) $r, $gpRates)));
            $gpRate = count($distinctRates) === 1
                ? (float) $distinctRates[0]
                : ($totalAmount > 0 ? round($platformFee / $totalAmount * 100, 2) : 0.0);
            $sellerEarning = round($totalAmount - $platformFee, 2);
            $grandTotal = round($totalAmount + $deliveryFee, 2);

            // ดูยอดอย่างเดียว → คืนก่อนเขียนข้อมูลใด ๆ (ถึงตรงนี้มีแค่ล็อกแถว ธุรกรรมจบแบบไม่มีอะไรเปลี่ยน)
            if ($preview) {
                return [
                    'total_amount' => $totalAmount,
                    'delivery_fee' => round($deliveryFee, 2),
                    'grand_total' => $grandTotal,
                    'lines' => count($resolved),
                    'seller_id' => (int) $seller->id,
                    'shop_name' => (string) $seller->shop_name,
                    'payment_method' => $paymentMethod,
                ];
            }

            // ยอดจริงเกินยอดที่ผู้ซื้อจ่ายล่วงหน้าไว้ (ราคา/ค่าส่งเปลี่ยนระหว่างโอน) → ไม่สั่ง ไม่หักเงินส่วนเกินจากกระเป๋า
            if ($maxGrandTotal !== null && $grandTotal > round($maxGrandTotal, 2)) {
                throw FreshMarketException::make(
                    'PRICE_CHANGED',
                    'ยอดสั่งซื้อเปลี่ยนเป็น ฿'.number_format($grandTotal, 2).' (เดิม ฿'.number_format($maxGrandTotal, 2).') ระหว่างรอชำระ',
                    409
                );
            }

            // คอลัมน์เดิม listing_id/quantity/unit_price = รายการแรก (หน้าเก่ายังแสดงได้) · total_amount = ยอดสินค้ารวมทุกรายการ
            $order = new FreshMarketOrder([
                'buyer_id' => $buyer->id,
                'seller_id' => $seller->id,
                'listing_id' => $first['listing_id'],
                'quantity' => $first['quantity'],
                'unit_price' => $first['unit_price'],
                'total_amount' => $totalAmount,
                'platform_fee' => $platformFee,
                'gp_rate' => $gpRate,
                'seller_earning' => $sellerEarning,
                'refunded_amount' => 0,
                'delivery_type' => $deliveryType,
                'delivery_fee' => $deliveryFee,
                'delivery_distance_km' => $distance,
                'rider_bonus_amount' => $riderPricing['rider_bonus_amount'],
                'delivery_subsidy_amount' => $riderPricing['delivery_subsidy_amount'],
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'order_status' => FreshMarketOrder::STATUS_PENDING,
                'escrow_status' => null,
                'buyer_latitude' => $buyerLat,
                'buyer_longitude' => $buyerLng,
                'delivery_address' => $address !== '' ? mb_substr($address, 0, 500) : null,
                'delivery_notes' => isset($data['delivery_notes']) ? mb_substr((string) $data['delivery_notes'], 0, 500) : null,
                'cashback_amount' => $cashback,
                // ไรเดอร์รอบ 2 (เลน money): ส่งด้วยไรเดอร์ = เงินพักจนส่งมอบสำเร็จ (ระบบปิดออเดอร์ให้ทันทีหลังสแกนครบ/ปลดเงิน)
                'settlement_deferred' => $deliveryType === 'rider',
            ]);
            $order->appendHistory([
                'action' => 'create',
                'to' => FreshMarketOrder::STATUS_PENDING,
                'by' => 'buyer',
                'user_id' => $buyer->id,
                'meta' => [
                    'payment_method' => $paymentMethod,
                    'channel' => $data['channel'] ?? null,
                    'lines' => count($resolved),
                ],
            ]);
            $order->preferred_rider_id = $data['preferred_rider_id']; // ไรเดอร์รอบ 2: ล็อกเรียกไรเดอร์ (ตรวจสิทธิ์แล้ว)
            app(\App\Services\Rider\CustomerRiderLockService::class)->stampCheckoutLock($order, (int) $buyer->id); // 💛 ใครล็อก + เมื่อไร
            $order->client_app_build = \App\Support\Rider\ClientAppBuild::normalize($data['client_app_build'] ?? null); // ไรเดอร์รอบ 2: build แอปที่สั่ง (ตัดสินการสแกนส่งมอบ)
            $order->save();

            // รายการสินค้า (snapshot ชื่อ/ตัวเลือก/ราคา ณ ตอนสั่ง)
            $itemModels = [];
            foreach ($resolved as $row) {
                /** @var FreshMarketListing $rowListing */
                $rowListing = $row['listing'];

                $itemModels[] = $order->items()->create([
                    'listing_id' => $rowListing->id,
                    'title' => mb_substr((string) $rowListing->title, 0, 255),
                    'unit' => $rowListing->unit ? mb_substr((string) $rowListing->unit, 0, 30) : null,
                    'image_url' => $row['image_url'] ?? $rowListing->primary_image,
                    'quantity' => $row['quantity'],
                    'base_price' => $row['base_price'],
                    'options_price' => $row['options_price'],
                    'unit_price' => $row['unit_price'],
                    'line_total' => $row['line_total'],
                    'selected_options' => $row['selected_options'],
                    'note' => $row['note'],
                    'track_stock' => $rowListing->tracksStock(),
                    'stock_deducted' => $rowListing->tracksStock(),
                    'gp_rate' => $row['gp_rate'],
                    'platform_fee' => $row['platform_fee'],
                    'cashback_amount' => $row['cashback_amount'],
                ]);
            }
            $order->setRelation('items', new \Illuminate\Database\Eloquent\Collection($itemModels));

            // ตัดสต็อกแบบมีเงื่อนไข (เฉพาะสินค้าที่ตัดสต็อก) — สองคนแย่งชิ้นสุดท้าย สำเร็จคนเดียว
            foreach ($qtyByListing as $listingId => $qty) {
                $locked = $lockedListings->get($listingId);

                if ($locked->tracksStock()) {
                    if (! FreshMarketListing::reserveStock((int) $listingId, (int) $qty)) {
                        throw FreshMarketException::make('OUT_OF_STOCK', 'สินค้า "'.$locked->title.'" ไม่เพียงพอ', 409);
                    }
                } else {
                    // ทำตามสั่ง: ไม่แตะสต็อก แค่นับยอดสั่ง (ใช้เรียงสินค้ายอดนิยม)
                    FreshMarketListing::whereKey($listingId)->increment('order_count');
                }
            }

            // ชำระผ่าน wallet: หักเงินจริงก่อน แล้วค่อยถือว่า escrow
            if ($paymentMethod === 'wallet') {
                $this->captureWalletPayment($order, $buyer);
            }

            // สั่งสำเร็จ → ล้างรายการตะกร้าที่ใช้สั่ง (ธุรกรรมเดียวกัน: สั่งไม่สำเร็จ ตะกร้ายังอยู่)
            if (! empty($cartItemIds)) {
                FreshMarketCartItem::whereIn('id', $cartItemIds)->where('user_id', $buyer->id)->delete();
            }

            return $order;
        });

        if ($preview) {
            return $order; // ยอดที่คำนวณได้ (array)
        }

        Log::info('FreshMarket: สร้าง order สำเร็จ', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'lines' => count($lines),
            'payment_method' => $order->payment_method,
        ]);

        $this->notifier->sellerNewOrder($order);

        return $order->fresh(['listing', 'seller', 'items']) ?? $order;
    }

    /**
     * ไรเดอร์รอบ 2 (social): ไรเดอร์ที่ผู้ซื้อล็อกเรียก (null = ไม่ได้ขอ)
     * ต้องส่งด้วยไรเดอร์ + ให้หัวใจไรเดอร์คนนั้นครบ rider.lock_min_hearts → ไม่ผ่าน 422 RIDER_LOCK_NOT_ALLOWED
     *
     * @throws FreshMarketException
     */
    protected function preferredRiderFor(User $buyer, array $data, string $deliveryType, ?FreshMarketSeller $seller = null): ?int
    {
        try {
            return app(\App\Services\Rider\RiderSocialService::class)
                ->resolveCheckoutLock($buyer, $data['preferred_rider_id'] ?? null, $deliveryType === 'rider', $seller);
        } catch (\App\Exceptions\RiderSocialException $e) {
            throw FreshMarketException::make($e->errorCode, $e->getMessage(), $e->httpStatus);
        }
    }

    /**
     * ตรวจ/จัดรูปรายการสั่งซื้อจาก client (ยังไม่ดูราคา — ราคาคำนวณใน transaction)
     *
     * @return array<int, array{listing_id: int, quantity: int, option_ids: array<int,int>, note: ?string}>
     *
     * @throws FreshMarketException CART_EMPTY | TOO_MANY_ITEMS | INVALID_ITEM | INVALID_QUANTITY
     */
    protected function normalizeOrderLines(array $items): array
    {
        $items = array_values(array_filter($items, 'is_array'));

        if (empty($items)) {
            throw FreshMarketException::make('CART_EMPTY', 'ยังไม่มีสินค้าในรายการสั่งซื้อ', 422);
        }

        if (count($items) > self::MAX_ORDER_LINES) {
            throw FreshMarketException::make('TOO_MANY_ITEMS', 'สั่งได้สูงสุด '.self::MAX_ORDER_LINES.' รายการต่อออเดอร์', 422);
        }

        $lines = [];

        foreach ($items as $item) {
            $listingId = (int) ($item['listing_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);

            if ($listingId < 1) {
                throw FreshMarketException::make('INVALID_ITEM', 'รายการสินค้าไม่ถูกต้อง', 422);
            }

            if ($quantity < 1 || $quantity > 999) {
                throw FreshMarketException::make('INVALID_QUANTITY', 'จำนวนสินค้าไม่ถูกต้อง (1-999)', 422);
            }

            $note = isset($item['note']) && is_scalar($item['note']) ? trim((string) $item['note']) : '';

            $lines[] = [
                'listing_id' => $listingId,
                'quantity' => $quantity,
                'option_ids' => FreshMarketCartItem::normalizeOptionIds($item['option_ids'] ?? []),
                'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
            ];
        }

        return $lines;
    }

    /**
     * หักเงินผู้ซื้อจาก wallet (ต้องอยู่ใน transaction ของการสร้างออเดอร์)
     *
     * @throws FreshMarketException WALLET_INACTIVE | INSUFFICIENT_BALANCE
     */
    protected function captureWalletPayment(FreshMarketOrder $order, User $buyer): void
    {
        $amount = $order->grand_total;

        if ($amount <= 0) {
            return;
        }

        $wallet = $this->lockActiveWallet($buyer);

        if ((float) $wallet->balance < $amount) {
            throw FreshMarketException::make(
                'INSUFFICIENT_BALANCE',
                'ยอดเงินใน Wallet ไม่เพียงพอ (ต้องชำระ ฿'.number_format($amount, 2)
                    .' คงเหลือ ฿'.number_format((float) $wallet->balance, 2).')',
                422
            );
        }

        $this->wallets->deductForService(
            $wallet,
            $amount,
            'ชำระค่าสินค้าตลาดไทยพร้อม #'.$order->order_number,
            self::REF_PAYMENT,
            $order->id,
            ['order_number' => $order->order_number, 'items' => $order->riderItemsSummary()]
        );

        $order->payment_status = 'paid';
        $order->escrow_status = 'held';
        $order->paid_at = now();
        $order->save();
    }

    /**
     * คำนวณแคชแบ็ค (จ่ายจาก GP จึงไม่เกิน GP)
     */
    protected function computeCashback(FreshMarketListing $listing, int $quantity, float $total, float $platformFee): float
    {
        if (! $this->settings()->cashback_enabled || $platformFee <= 0) {
            return 0.0;
        }

        $cashback = 0.0;

        if ((float) $listing->cashback_amount > 0) {
            $cashback = (float) $listing->cashback_amount * $quantity;
        } elseif ((float) $listing->cashback_percentage > 0) {
            $cashback = $total * ((float) $listing->cashback_percentage / 100);
        }

        return round(min(max(0, $cashback), $platformFee), 2);
    }

    // ╔══════════════════════════════════════════╗
    // ║  เปลี่ยนสถานะออเดอร์                     ║
    // ╚══════════════════════════════════════════╝

    /**
     * ทำ action กับออเดอร์ (จุดเดียวที่ เว็บ / API / LINE / แอดมิน เรียก)
     *
     * @param  string  $action  accept|prepare|ready|handover|confirm|complete|cancel (deliver = handover)
     * @param  string  $role  buyer|seller|admin|system
     * @param  array  $payload  reason, reason_code (ยกเลิก) · channel = web | app | line (ผู้เรียกใส่เอง ไม่รับจากผู้ใช้)
     *
     * @throws FreshMarketException
     */
    public function applyAction(FreshMarketOrder $order, string $action, string $role, ?User $actor = null, array $payload = []): FreshMarketOrder
    {
        $action = $action === 'deliver' ? 'handover' : $action;

        if (! in_array($role, ['buyer', 'seller', 'admin', 'system'], true)) {
            throw FreshMarketException::make('FORBIDDEN', 'ไม่มีสิทธิ์ทำรายการนี้', 403);
        }

        // 🛵 (2026-12-20) ร้านตลาดไทยพร้อมเลือกวิธีเรียกไรเดอร์เองได้เหมือนร้านค้า (rider_pick = nearby | rider + pick_rider_id)
        //   ลูกค้าล็อกไรเดอร์ที่ว่างอยู่ไว้แล้ว → ร้านเลือกไรเดอร์คนอื่นไม่ได้ (CUSTOMER_RIDER_LOCKED) — ตรวจก่อนบันทึกโบนัส/น้ำหนัก และก่อนเปลี่ยนสถานะ (ถูกปฏิเสธ = ออเดอร์ไม่เปลี่ยน)
        $riderOptions = [];
        if ($role === 'seller' && in_array($action, ['ready', 'call_rider'], true) && $order->delivery_type === 'rider') {
            $riderOptions = \App\Services\Shop\SellerOrderService::riderPickOptions($payload, (int) ($actor?->id ?? 0));
            if ($riderOptions !== []) {
                $this->wrapRiderError(fn () => app(\App\Services\Rider\CustomerRiderLockService::class)->assertShopPickAllowed($order, $riderOptions));
            }
        }

        // ขนาดของ + โบนัสร้าน (2026-12-16): ร้านเลือกตอนกด "พร้อมส่ง" (ก่อนสร้างงานไรเดอร์) — กดซ้ำหลังพร้อมแล้วไม่แก้ค่า
        //   เฉพาะเมื่อกดพร้อมส่งได้จริงจากสถานะนี้ (ไม่ให้โบนัสค้างบนออเดอร์ที่เปลี่ยนสถานะไม่ได้)
        //   (2026-12-25) เรียกไรเดอร์ก่อนของเสร็จ (call_rider ระหว่างทำ) = สร้างงานครั้งแรกเหมือนกัน จึงใช้กติกาเดียวกัน
        if ($role === 'seller' && $order->delivery_type === 'rider'
            && (($action === 'ready' && ! $order->rider_job_id) || ($action === 'call_rider' && $order->sellerCanCallRiderEarly()))
            && in_array($order->order_status, FreshMarketOrder::ACTIONS['ready']['from']['seller'], true)) {
            [$size, $bonus] = RiderSenderBoostService::inputFrom($payload);
            // ⚖️ (2026-12-20) ของหนัก → โบนัสต้องไม่ต่ำกว่าค่าของหนัก (น้ำหนักจากหน่วยขาย/ที่ร้านกรอก package_weight_kg)
            $weight = RiderSenderBoostService::weightFrom($payload);
            $this->wrapRiderError(fn () => app(RiderSenderBoostService::class)->prepareSource($order, $size, $bonus, $weight));
        }

        // ⏱️ (2026-12-25) ร้านกดรับพร้อมบอกเวลา (prep_minutes) = เริ่มทำเลยในการกดครั้งเดียว
        if ($action === 'accept' && $role === 'seller' && ($prepMinutes = $this->prepMinutesFrom($payload)) !== null) {
            return $this->acceptWithPrepTime($order, $prepMinutes, $actor);
        }

        return match ($action) {
            'extend_prep' => $role === 'seller'
                ? $this->extendPrepTime($order, $this->prepMinutesFrom($payload) ?? self::PREP_EXTEND_DEFAULT, $actor)
                : throw FreshMarketException::make('FORBIDDEN', 'เฉพาะร้านที่เพิ่มเวลาทำได้', 403),
            'ready' => $this->stepTransition($order, $action, $role, $actor, $riderOptions),
            'accept', 'prepare', 'handover' => $this->stepTransition($order, $action, $role, $actor),
            'boost_rider' => $role === 'seller'
                ? $this->boostRider($order, $actor, $payload)
                : throw FreshMarketException::make('FORBIDDEN', 'เฉพาะร้านผู้ส่งที่เพิ่มโบนัสได้', 403),
            // ร้านเรียกไรเดอร์ใหม่เอง (2026-12-18): ออเดอร์พร้อมส่งที่เรียกไรเดอร์ไม่สำเร็จ / งานถูกยกเลิกก่อนรับของ
            'call_rider' => $role === 'seller'
                ? $this->redispatchRider($order, $actor, 'seller', $riderOptions)
                : throw FreshMarketException::make('FORBIDDEN', 'เฉพาะร้านผู้ส่งที่เรียกไรเดอร์ใหม่จากเมนูนี้ได้', 403),
            'cancel' => $this->cancelOrder($order, (string) ($payload['reason'] ?? ''), $role, $actor, [
                'reason_code' => $payload['reason_code'] ?? null,
                'channel' => $payload['channel'] ?? null,
            ]),
            // ยืนยันรับของ = ผู้ซื้อเท่านั้น / ปิดออเดอร์แทน = แอดมินหรือระบบเท่านั้น
            'confirm' => $role === 'buyer'
                ? $this->completeOrder($order, 'buyer', $actor)
                : throw FreshMarketException::make('FORBIDDEN', 'เฉพาะผู้ซื้อที่ยืนยันรับสินค้าได้', 403),
            'complete' => in_array($role, ['admin', 'system'], true)
                ? $this->completeOrder($order, $role, $actor)
                : throw FreshMarketException::make('FORBIDDEN', 'ไม่มีสิทธิ์ปิดออเดอร์', 403),
            default => throw FreshMarketException::make('INVALID_ACTION', 'ไม่รู้จักคำสั่งนี้', 422),
        };
    }

    /**
     * เวลาทำที่ร้านส่งมา (นาที) — ไม่ส่ง/ไม่ใช่ตัวเลข = null (กดรับแบบเดิม)
     *
     * ไม่เกินเวลาที่ผู้ซื้อเริ่มยกเลิกเองได้ (กติกาตัดเวลา 2026-10-13) — ร้านบอกเวลาเกินนั้นไม่มีความหมายกับผู้ซื้อ
     */
    private function prepMinutesFrom(array $payload): ?int
    {
        $minutes = $payload['prep_minutes'] ?? null;

        return is_numeric($minutes)
            ? min(app(MarketTimeouts::class)->prepBuyerCancelMinutes(), max(1, (int) $minutes))
            : null;
    }

    /**
     * ⏱️ ร้านรับออเดอร์พร้อมบอกเวลาทำ (2026-12-25): กดครั้งเดียว = รับ + เริ่มทำ + ตั้งเวลาเรียกไรเดอร์ล่วงหน้า
     *
     * - ไรเดอร์ถูกเรียกก่อนของเสร็จ fresh_market.rider_call_lead_minutes (10) นาที ให้มาถึงพอดี (dispatchDueRiders)
     *   เวลาทำสั้นกว่านั้น = เรียกทันที · ร้านกด "พร้อม" ก่อนถึงเวลา = เรียกตอนนั้นเหมือนเดิม
     * - กดซ้ำ (แตะรัว / ปุ่มบนแจ้งเตือน / แอปส่งซ้ำหลังเน็ตกลับมา / อีกเครื่องกดไปแล้ว) = ไม่ทำซ้ำ เวลาเดิมอยู่ครบ
     * - ออเดอร์ที่รับไปแล้วแบบไม่บอกเวลา (เว็บ/LINE) = บอกเวลาเพิ่มทีหลังได้
     *
     * @throws FreshMarketException
     */
    public function acceptWithPrepTime(FreshMarketOrder $order, int $minutes, ?User $actor = null): FreshMarketOrder
    {
        $this->assertSellerCanOperate($order);

        $dispatchOnAccept = (bool) Setting::get('fresh_market.rider_dispatch_on_accept', false);

        [$locked, $wasPending, $callNow] = DB::transaction(function () use ($order, $minutes, $actor, $dispatchOnAccept) {
            $locked = $this->lockOrder($order);
            $from = $locked->order_status;
            $inKitchen = in_array($from, [FreshMarketOrder::STATUS_ACCEPTED, FreshMarketOrder::STATUS_PREPARING], true);

            if ($inKitchen && $locked->prep_due_at !== null) {
                return [$locked, false, false];
            }

            if (! $inKitchen) {
                $this->assertCanTransition($locked, 'accept', 'seller');
            }

            $now = now();
            $locked->order_status = FreshMarketOrder::STATUS_PREPARING;
            $locked->accepted_at ??= $now;
            $locked->preparing_at ??= $now;
            $locked->prep_due_at = $now->copy()->addMinutes($minutes)->min($this->prepDueLimit($locked))->max($now);
            $locked->prep_minutes = $this->prepMinutesTotal($locked);
            $callNow = $this->scheduleRiderCall($locked, $dispatchOnAccept && ! $inKitchen);

            $locked->appendHistory([
                'action' => 'accept',
                'from' => $from,
                'to' => $locked->order_status,
                'by' => 'seller',
                'user_id' => $actor?->id,
                'meta' => ['prep_minutes' => $locked->prep_minutes],
            ]);
            $locked->save();

            return [$locked, ! $inKitchen, $callNow];
        });

        if ($wasPending) {
            $this->notifier->statusChanged($locked, 'accept', 'seller');
        }

        if ($callNow) {
            // ตั้งค่า "เรียกทันทีที่รับ" ไว้ = ทางเดิม (เรียกไม่ได้ต้องแจ้งร้าน) · ไม่งั้น = เรียกล่วงหน้าแบบเงียบ
            $dispatchOnAccept && $wasPending ? $this->dispatchRider($locked) : $this->callRiderAhead($locked);
        }

        return $locked->fresh() ?? $locked;
    }

    /**
     * ⏱️ ร้านขอเวลาทำเพิ่ม (2026-12-25) → เลื่อนเวลาเสร็จ + เวลาเรียกไรเดอร์ แล้วบอกผู้ซื้อกับไรเดอร์ที่รับงานไปแล้ว
     *
     * @throws FreshMarketException PREP_TIME_NOT_SET | PREP_TIME_LIMIT
     */
    public function extendPrepTime(FreshMarketOrder $order, int $minutes, ?User $actor = null): FreshMarketOrder
    {
        $this->assertSellerCanOperate($order);

        $locked = DB::transaction(function () use ($order, $minutes, $actor) {
            $locked = $this->lockOrder($order);

            if (! $locked->isTimedPreparation()) {
                throw FreshMarketException::make('PREP_TIME_NOT_SET', 'เพิ่มเวลาได้เฉพาะออเดอร์ที่กำลังทำและบอกเวลาไว้แล้ว', 409);
            }

            $now = now();
            // เลยเวลาแล้ว = นับเพิ่มจากตอนนี้ (ไม่ใช่จากเวลาที่ผ่านไปแล้ว)
            // (max() คืนตัวเดิมที่ส่งเข้าไป จึงต้อง copy หลัง max ไม่งั้น addMinutes ไปขยับ $now)
            $due = $locked->prep_due_at->max($now)->copy()->addMinutes($minutes)->min($this->prepDueLimit($locked));

            if ($due->lte($locked->prep_due_at) || $due->lte($now)) {
                throw FreshMarketException::make(
                    'PREP_TIME_LIMIT',
                    'เพิ่มเวลาไม่ได้แล้ว ทำได้นานสุด '.app(MarketTimeouts::class)->prepBuyerCancelMinutes().' นาทีนับจากรับออเดอร์ หลังจากนั้นลูกค้ายกเลิกได้',
                    409
                );
            }

            $locked->prep_due_at = $due;
            $locked->prep_minutes = $this->prepMinutesTotal($locked);

            // เรียกไปแล้ว (null) = ไม่ตั้งใหม่ · ยังไม่ถึงเวลา = เลื่อนตาม (ถึงเวลาแล้วพอดี ตัวกวาดเรียกในรอบถัดไป)
            if ($locked->rider_call_at !== null) {
                $locked->rider_call_at = $due->copy()->subMinutes(app(MarketTimeouts::class)->riderCallLeadMinutes())->max($now);
            }

            $locked->appendHistory([
                'action' => 'extend_prep',
                'from' => $locked->order_status,
                'to' => $locked->order_status,
                'by' => 'seller',
                'user_id' => $actor?->id,
                'meta' => ['prep_minutes' => $locked->prep_minutes],
            ]);
            $locked->save();

            return $locked;
        });

        $this->notifier->prepExtended($locked);

        return $locked->fresh() ?? $locked;
    }

    /**
     * เวลาเสร็จช้าสุดที่ร้านบอกได้ = ตอนที่ผู้ซื้อเริ่มยกเลิกเองได้
     */
    private function prepDueLimit(FreshMarketOrder $order): \Illuminate\Support\Carbon
    {
        return \Illuminate\Support\Carbon::instance($order->accepted_at ?? now())
            ->addMinutes(app(MarketTimeouts::class)->prepBuyerCancelMinutes());
    }

    private function prepMinutesTotal(FreshMarketOrder $order): int
    {
        return max(1, (int) round($order->accepted_at->diffInSeconds($order->prep_due_at, true) / 60));
    }

    /**
     * ตั้งเวลาเรียกไรเดอร์ล่วงหน้าจากเวลาเสร็จ (ยังไม่ save)
     *
     * @return bool true = ต้องเรียกตอนนี้เลย (เวลาทำสั้นกว่าเวลาเผื่อ หรือตั้งให้เรียกทันทีที่รับ)
     */
    private function scheduleRiderCall(FreshMarketOrder $order, bool $immediately): bool
    {
        $order->rider_call_at = null;

        if ($order->delivery_type !== 'rider' || $order->rider_job_id) {
            return false;
        }

        if ($immediately) {
            return true;
        }

        $lead = app(MarketTimeouts::class)->riderCallLeadMinutes();
        if ($lead <= 0) {
            return false;
        }

        $callAt = $order->prep_due_at->copy()->subMinutes($lead);
        if ($callAt->lte(now())) {
            return true;
        }

        $order->rider_call_at = $callAt;

        return false;
    }

    /**
     * เรียกไรเดอร์ก่อนของเสร็จ — เรียกไม่ได้ = เงียบไว้ (ตอนร้านกด "พร้อม" ระบบเรียกอีกครั้งและแจ้งร้านตามปกติ)
     */
    private function callRiderAhead(FreshMarketOrder $order): ?RiderJob
    {
        try {
            if (app(RiderSenderBoostService::class)->needsShopDecision($order)) {
                Log::info('FreshMarket: ของหนัก รอร้านตั้งค่าของหนักก่อนเรียกไรเดอร์', ['order_id' => $order->id]);

                return null;
            }

            return $this->dispatchRider($order, [], true);
        } catch (\Throwable $e) {
            Log::warning('FreshMarket: เรียกไรเดอร์ล่วงหน้าไม่สำเร็จ', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * 🛵 (2026-12-25) ถึงเวลาเรียกไรเดอร์ล่วงหน้าของออเดอร์ที่ร้านกำลังทำ (รันทุกนาที — fresh-market:sweep-orders --only=riders)
     *
     * จองแถวด้วยการล้าง rider_call_at ก่อนเรียก → รันซ้อน/รันซ้ำไม่เรียกสองครั้ง และเรียกไม่ได้ก็ไม่วนเรียกทุกนาที
     *
     * @return int จำนวนออเดอร์ที่ได้งานไรเดอร์
     */
    public function dispatchDueRiders(int $limit = 100): int
    {
        $ids = FreshMarketOrder::whereNotNull('rider_call_at')
            ->where('rider_call_at', '<=', now())
            ->whereIn('order_status', [FreshMarketOrder::STATUS_ACCEPTED, FreshMarketOrder::STATUS_PREPARING])
            ->orderBy('rider_call_at')
            ->limit($limit)
            ->pluck('id');

        $count = 0;
        foreach ($ids as $id) {
            $claimed = FreshMarketOrder::whereKey($id)
                ->whereNotNull('rider_call_at')
                ->where('rider_call_at', '<=', now()) // ร้านเพิ่งขอเวลาเพิ่ม = ยังไม่ถึงเวลา
                ->whereIn('order_status', [FreshMarketOrder::STATUS_ACCEPTED, FreshMarketOrder::STATUS_PREPARING])
                ->update(['rider_call_at' => null]);

            $order = $claimed > 0 ? FreshMarketOrder::find($id) : null;
            if ($order && $order->delivery_type === 'rider' && $this->callRiderAhead($order)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * ร้านเพิ่มโบนัสไรเดอร์/เปลี่ยนขนาดของ ระหว่างที่งานยังรอไรเดอร์ (2026-12-16)
     *
     * @param  array<string, mixed>  $payload  package_size?, rider_bonus? (โบนัสรวมที่ต้องการ)
     *
     * @throws FreshMarketException
     */
    public function boostRider(FreshMarketOrder $order, ?User $actor, array $payload): FreshMarketOrder
    {
        if (! $actor) {
            throw FreshMarketException::make('FORBIDDEN', 'ไม่มีสิทธิ์ทำรายการนี้', 403);
        }

        $job = $order->rider_job_id ? RiderJob::find($order->rider_job_id) : null;
        if (! $job || ! $job->isOpen()) {
            throw FreshMarketException::make('BOOST_NOT_ALLOWED', 'ออเดอร์นี้ยังไม่มีงานไรเดอร์ที่รอคนรับ', 409);
        }

        [$size, $bonus] = RiderSenderBoostService::inputFrom($payload);
        $this->wrapRiderError(fn () => app(RiderSenderBoostService::class)->boost($job, $actor, $size, $bonus));

        return $order->fresh() ?? $order;
    }

    /**
     * แปลงข้อผิดพลาดของระบบไรเดอร์ → FreshMarketException (ข้อความไทยเดิม)
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     *
     * @throws FreshMarketException
     */
    private function wrapRiderError(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\App\Exceptions\RiderJobException $e) {
            throw FreshMarketException::make($e->errorCode, $e->getMessage(), $e->httpStatus);
        }
    }

    /**
     * ผู้ขายรับออเดอร์ (คงไว้เพื่อความเข้ากันได้)
     */
    public function acceptOrder(FreshMarketOrder $order, ?User $actor = null): FreshMarketOrder
    {
        return $this->stepTransition($order, 'accept', 'seller', $actor);
    }

    /**
     * ขั้นตอนฝั่งร้าน: รับ → เตรียม → พร้อม → (นัดรับ) ส่งมอบ
     */
    protected function stepTransition(FreshMarketOrder $order, string $action, string $role, ?User $actor, array $riderOptions = []): FreshMarketOrder
    {
        if ($role === 'seller') {
            $this->assertSellerCanOperate($order);
        }

        $target = FreshMarketOrder::ACTIONS[$action]['to'];

        [$locked, $changed] = DB::transaction(function () use ($order, $action, $role, $actor, $target) {
            $locked = $this->lockOrder($order);

            // กดซ้ำ → ไม่ทำซ้ำ
            if ($locked->order_status === $target) {
                return [$locked, false];
            }

            $this->assertCanTransition($locked, $action, $role);

            $from = $locked->order_status;
            $locked->order_status = $target;
            $now = now();

            if ($action === 'accept') {
                $locked->accepted_at = $now;
            } elseif ($action === 'prepare') {
                $locked->preparing_at = $now;
            } elseif ($action === 'ready') {
                $locked->ready_at = $now;
                $locked->rider_call_at = null; // เสร็จก่อนเวลา → เรียกไรเดอร์ตรงนี้เลย ตัวกวาดไม่ต้องเรียกอีก
            } elseif ($action === 'handover') {
                $locked->delivered_at = $now;
            }

            $locked->appendHistory([
                'action' => $action,
                'from' => $from,
                'to' => $target,
                'by' => $role,
                'user_id' => $actor?->id,
            ]);
            $locked->save();

            return [$locked, true];
        });

        if ($changed) {
            $this->notifier->statusChanged($locked, $action, $role);

            $shouldDispatch = $locked->delivery_type === 'rider' && (
                $action === 'ready'
                || ($action === 'accept' && (bool) Setting::get('fresh_market.rider_dispatch_on_accept', false))
            );

            if ($shouldDispatch) {
                $this->dispatchRider($locked, $riderOptions);
            }
        }

        return $locked->fresh() ?? $locked;
    }

    /**
     * ยกเลิกออเดอร์ + คืนสต็อก (ถ้ายังไม่ส่งมอบ) + คืนเงินเฉพาะที่เก็บมาแล้วจริง
     *
     * ร้านยกเลิกต้องมีเหตุผลเสมอ (ทุกช่องทาง) · ออเดอร์ที่จ่ายเงินแล้วเปิดเรื่องให้แอดมินพิจารณาในธุรกรรมเดียวกัน
     *
     * @param  string  $cancelledBy  buyer|seller|admin|system
     * @param  array{reason_code?: ?string, channel?: ?string, not_accepted?: bool}  $context  not_accepted = ระบบยกเลิกเพราะร้านไม่กดรับ
     *
     * @throws FreshMarketException
     */
    public function cancelOrder(FreshMarketOrder $order, string $reason, string $cancelledBy = 'system', ?User $actor = null, array $context = []): FreshMarketOrder
    {
        if (! in_array($cancelledBy, ['buyer', 'seller', 'admin', 'system'], true)) {
            throw FreshMarketException::make('FORBIDDEN', 'ไม่มีสิทธิ์ยกเลิกออเดอร์นี้', 403);
        }

        if ($cancelledBy === 'seller') {
            $this->assertSellerCanOperate($order);
        }

        $role = $cancelledBy;
        $declineReason = null;
        if ($role === 'seller') {
            $declineReason = ShopDeclineReasons::resolve(isset($context['reason_code']) ? (string) $context['reason_code'] : null, $reason);
            if ($declineReason['error'] !== null) {
                throw FreshMarketException::make('VALIDATION_ERROR', $declineReason['error'], 422);
            }
            $reason = $declineReason['display'];
        }

        $reason = mb_substr(trim($reason), 0, 500);
        $reasonGiven = $reason !== '';

        if ($reason === '') {
            $reason = match ($role) {
                'buyer' => 'ผู้ซื้อยกเลิก',
                'admin' => 'แอดมินยกเลิก',
                default => 'ระบบยกเลิกอัตโนมัติ',
            };
        }

        // กติกาตัดเวลา (2026-10-13): ผู้ซื้อยกเลิกเพราะร้านเตรียมช้า/หาไรเดอร์ไม่ได้ → เก็บไว้ยิง event หลัง commit
        $timeoutCancel = null;

        [$locked, $changed, $refunded] = DB::transaction(function () use ($order, &$reason, $reasonGiven, $role, $actor, $declineReason, $context, &$timeoutCancel) {
            $timeoutCancel = null; // ลองใหม่หลังชนล็อก → ตัดสินใหม่จากสถานะล่าสุด
            $locked = $this->lockOrder($order);

            if ($locked->order_status === FreshMarketOrder::STATUS_CANCELLED) {
                return [$locked, false, 0.0];
            }

            // ไรเดอร์รอบ 2 รอบแก้ 2 (B4): เงินพักรอตัดสินการส่งมอบ (วางของแล้ว/ร้องเรียน/ผู้ซื้อยืนยันรับของแล้ว)
            // → ยกเลิกทางปกติไม่ได้ ให้แอดมินตัดสินที่หน้างานไรเดอร์ · ล็อกแถวงานไว้ (กันร้องเรียน/วางของแทรกกลางการยกเลิก)
            if ($locked->delivery_type === 'rider' && ($hold = app(HandoverService::class)->cancelHoldMessage($locked, true)
                ?? app(\App\Services\Rider\FailureReviewService::class)->refundHoldMessage($locked))) {
                throw FreshMarketException::make('HANDOVER_PENDING', $hold, 409);
            }

            // ยกเลิกนอกตารางปกติของ role นี้ = ได้สิทธิ์จากกติกาตัดเวลา (ตรวจหลังล็อกแถวออเดอร์ + งานไรเดอร์แล้ว)
            if ($role === 'buyer' && ! in_array($locked->order_status, FreshMarketOrder::ACTIONS['cancel']['from']['buyer'], true)) {
                $kind = $locked->timeoutCancelKind('buyer');

                if ($kind !== null) {
                    $job = $kind === MarketTimeouts::KIND_NO_RIDER ? $locked->openRiderJob() : null;
                    $timeoutCancel = [
                        'kind' => $kind,
                        'job_id' => $job?->id,
                        'minutes' => MarketTimeouts::minutesSince($job
                            ? $job->searchStartedAt()
                            : (MarketTimeouts::prepStartedAt($locked) ?? MarketTimeouts::readyWithoutRiderSince($locked))),
                    ];

                    if (! $reasonGiven) {
                        $reason = app(MarketTimeouts::class)->buyerCancelReason($kind);
                    }
                }
            }

            $this->assertCanTransition($locked, 'cancel', $role);

            $from = $locked->order_status;
            $wasPaid = $locked->payment_status === 'paid'; // จดก่อนคืนเงิน (คืนแล้วสถานะเปลี่ยนเป็น refunded)
            $locked->order_status = FreshMarketOrder::STATUS_CANCELLED;
            $locked->cancelled_at = now();
            $locked->rider_call_at = null; // ยกเลิกแล้วไม่ต้องเรียกไรเดอร์ล่วงหน้า
            $locked->cancel_reason = $reason;
            $locked->cancelled_by = $role;

            $refunded = $this->refundCollectedFunds($locked, $reason, $role, $actor);

            // ไรเดอร์รอบ 2 (money-review L1): ไรเดอร์ส่งสำเร็จและได้ค่าส่ง + โบนัสไปแล้ว → ต้นทุนที่ร้านเลือกจ่ายเรียกคืนจากร้าน
            $riderCostClawback = $this->clawbackRiderCosts($locked, $reason, $actor);

            // คืนเงินบางส่วน (2026-10-10): ไรเดอร์ยังไม่ส่งสำเร็จ → คืนเงินที่เคยหักร้านไว้เป็นค่าไรเดอร์ตอนคืนบางรายการ
            app(\App\Services\Refunds\FreshMarketRefundService::class)->returnRiderCostShortfallOnCancel($locked);
            // เงินชดเชยที่แพลตฟอร์มเคยออก รวมอยู่ในยอดคืนเต็มแล้ว → กลับเข้ากระเป๋า fee
            app(\App\Services\Refunds\FreshMarketRefundService::class)->returnPlatformGoodwillOnCancel($locked);

            $locked->appendHistory([
                'action' => 'cancel',
                'from' => $from,
                'to' => FreshMarketOrder::STATUS_CANCELLED,
                'by' => $role,
                'user_id' => $actor?->id,
                'reason' => $reason,
                'meta' => array_filter([
                    'refunded' => $refunded > 0 ? $refunded : null,
                    'rider_cost_clawback' => $riderCostClawback['amount'] > 0 ? $riderCostClawback : null,
                ]),
            ]);
            $locked->save();

            // คืนสต็อกเฉพาะที่ของยังอยู่กับร้าน
            $stillAtShop = in_array($from, [
                FreshMarketOrder::STATUS_PENDING, FreshMarketOrder::STATUS_ACCEPTED,
                FreshMarketOrder::STATUS_PREPARING, FreshMarketOrder::STATUS_READY,
            ], true);

            if ($stillAtShop) {
                $this->restoreOrderStock($locked);
            }

            // รอบแก้ 2 (B5): ปิดงานไรเดอร์ในธุรกรรมเดียวกับการคืนเงิน (เดิมทำหลัง commit → ช่วงระหว่างนั้นงานยังปลด/ปิดเป็นส่งสำเร็จได้
            // ทั้งที่คืนเงินผู้ซื้อไปแล้ว) · แถวงานถูกล็อกไว้ตั้งแต่ตรวจเงินพักด้านบน (ลำดับ ออเดอร์ → งาน แบบเดียวกับ Order::cancel)
            if ($locked->delivery_type === 'rider') {
                $this->cancelRiderJobs($locked, $role, $reason);
            }

            // เปิดเรื่องให้แอดมินพิจารณา (อยู่ท้ายสุด: บันทึกเรื่องไม่ได้ก็ไม่กระทบการคืนเงินด้านบน)
            if ($wasPaid && $declineReason !== null) {
                app(ShopOrderCaseService::class)->recordFreshDecline(
                    $locked,
                    $from !== FreshMarketOrder::STATUS_PENDING,
                    $declineReason,
                    (string) ($context['channel'] ?? '')
                );
            } elseif ($wasPaid && $role === 'system' && ! empty($context['not_accepted']) && $from === FreshMarketOrder::STATUS_PENDING) {
                app(ShopOrderCaseService::class)->openFreshNotAccepted($locked);
            }

            return [$locked, true, $refunded];
        }, TransactionGuard::ATTEMPTS);

        if ($changed) {
            $this->notifier->statusChanged($locked, 'cancel', $role, ['refunded' => $refunded]);

            Log::info('FreshMarket: ยกเลิก order', [
                'order_id' => $locked->id,
                'by' => $role,
                'actor_id' => $actor?->id,
                'refunded' => $refunded,
                'timeout' => $timeoutCancel['kind'] ?? null,
            ]);

            if ($timeoutCancel !== null) {
                $this->dispatchTimeoutEvent(fn () => $timeoutCancel['kind'] === MarketTimeouts::KIND_PREP
                    ? ShopMissedPrepDeadline::dispatch((int) $locked->id, (int) $locked->seller_id, (int) $timeoutCancel['minutes'], ShopMissedPrepDeadline::BY_BUYER)
                    : NoRiderOrderCancelled::dispatch(
                        (int) ($timeoutCancel['job_id'] ?? 0),
                        $locked->getMorphClass(),
                        (int) $locked->id,
                        (int) $timeoutCancel['minutes'],
                        NoRiderOrderCancelled::BY_BUYER
                    ));
            }
        }

        return $locked;
    }

    /**
     * ยิง event ของกติกาตัดเวลา (listener พังต้องไม่ทำให้การยกเลิก/คืนเงินที่ commit แล้วดูเหมือนล้ม)
     */
    protected function dispatchTimeoutEvent(callable $dispatch): void
    {
        try {
            $dispatch();
        } catch (\Throwable $e) {
            Log::warning('FreshMarket: timeout event listener failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * คืนเงินที่ระบบถือไว้ให้ผู้ซื้อ (เรียกภายใน transaction ที่ lock ออเดอร์แล้ว)
     *
     * - wallet: คืนยอดที่หักไปจริง (หักค่าส่งออกถ้าไรเดอร์ส่งสำเร็จและได้ค่าส่งไปแล้ว)
     * - cod ที่ไรเดอร์เก็บเงินแล้ว (escrow held): คืนค่าสินค้า
     * - cod ที่ยังไม่เก็บเงิน: ไม่คืนอะไร (ไม่มีเงินในระบบ)
     *
     * @return float ยอดที่คืนจริง
     */
    protected function refundCollectedFunds(FreshMarketOrder $locked, string $reason, string $role, ?User $actor): float
    {
        // COD ส่งด้วยไรเดอร์ที่ส่งถึงแล้ว: ผู้ซื้อจ่ายเงินสดให้ไรเดอร์ไปแล้ว แต่ไรเดอร์ยังนำส่งเข้าระบบไม่ได้
        // → ยังคืนเงินไม่ได้ (ระบบไม่มีเงินก้อนนี้) และห้ามยกเลิกเงียบๆ ทั้งที่ผู้ซื้อจ่ายไปแล้ว
        if ($locked->payment_method === 'cod' && $locked->delivery_type === 'rider'
            && $this->riderJobCompleted($locked) && ! $this->riderCodSettled($locked)) {
            throw FreshMarketException::make(
                'PAYMENT_NOT_COLLECTED',
                'ไรเดอร์ยังไม่ได้นำส่งเงินเก็บปลายทางเข้าระบบ จึงยกเลิกและคืนเงินไม่ได้ในตอนนี้ กรุณารอให้ระบบรับยอดจากไรเดอร์ก่อน',
                409
            );
        }

        if ($locked->payment_status !== 'paid' || $locked->escrow_status !== 'held') {
            return 0.0;
        }

        $alreadyRefunded = $this->walletTxSum(self::REF_REFUND, (int) $locked->id, (int) $locked->buyer_id);

        if ($locked->payment_method === 'cod') {
            $collected = round((float) $locked->total_amount, 2);
        } else {
            $collected = $locked->walletPaidAmount();

            // ไรเดอร์ส่งสำเร็จแล้ว → ค่าส่งถูกจ่ายให้ไรเดอร์ไปแล้ว ไม่คืน
            if ($this->riderJobCompleted($locked)) {
                $collected = round($collected - (float) $locked->delivery_fee, 2);
            }
        }

        // 🛵 (เจ้าของตัดสิน 2026-12-19 ข้อ 9) งานไรเดอร์ล้มหลังรับของเพราะฝั่งลูกค้า → ค่าวิ่งครึ่งหนึ่งหักจากเงินคืน
        $collected = round($collected - app(RiderEarningService::class)->withheldFromRefund($locked, $collected), 2);

        $refund = round(max(0, $collected - $alreadyRefunded), 2);

        if ($refund > 0) {
            $buyer = $locked->buyer;

            if (! $buyer) {
                throw FreshMarketException::make('BUYER_NOT_FOUND', 'ไม่พบบัญชีผู้ซื้อสำหรับคืนเงิน', 409);
            }

            $wallet = $this->wallets->getOrCreateWallet($buyer);

            if (! $wallet->canReceiveRefund()) {
                throw FreshMarketException::make(
                    'WALLET_INACTIVE',
                    'กระเป๋าเงินผู้ซื้อถูกระงับ ระบบคืนเงินอัตโนมัติไม่ได้ กรุณาติดต่อแอดมิน',
                    409
                );
            }

            $this->wallets->deposit(
                $wallet,
                $refund,
                'คืนเงินตลาดไทยพร้อม #'.$locked->order_number,
                self::REF_REFUND,
                $locked->id,
                ['reason' => $reason, 'by' => $role, 'actor_id' => $actor?->id],
                'deposit',
                true // ล็อก PIN ชั่วคราวรับเงินคืนได้ (ตรวจ canReceiveRefund แล้ว)
            );
        }

        $locked->payment_status = 'refunded';
        $locked->escrow_status = 'refunded';
        // คืนเงินบางส่วน (2026-10-10): ค่าส่งที่แพลตฟอร์มคืนไปก่อนหน้า (อ้างอิงแยก) ต้องยังนับอยู่ในยอดคืนรวม
        $deliveryRefunded = $this->walletTxSum(\App\Services\Refunds\FreshMarketRefundService::REF_REFUND_DELIVERY, (int) $locked->id, (int) $locked->buyer_id);
        $locked->refunded_amount = round($alreadyRefunded + $refund + $deliveryRefunded, 2);

        return $refund;
    }

    /**
     * ปิดออเดอร์ (ผู้ซื้อยืนยันรับ / แอดมิน / ระบบ) + ปล่อยเงินครั้งเดียว
     *
     * @param  string  $by  buyer|admin|system
     *
     * @throws FreshMarketException
     */
    public function completeOrder(FreshMarketOrder $order, string $by = 'buyer', ?User $actor = null): FreshMarketOrder
    {
        if (! in_array($by, ['buyer', 'admin', 'system'], true)) {
            throw FreshMarketException::make('FORBIDDEN', 'ไม่มีสิทธิ์ปิดออเดอร์', 403);
        }

        $role = $by;
        $action = $role === 'buyer' ? 'confirm' : 'complete';

        // 🛑 ร้านถูกระงับ/ปิดใช้งาน → ห้ามปล่อยเงินให้ร้านอัตโนมัติ (ผู้ซื้อยืนยัน / ระบบปิดเอง / ปิดหลังส่งมอบไรเดอร์)
        //    เงินยังพักอยู่ในระบบ (escrow held) แอดมินตัดสินที่หน้าออเดอร์: ปิดออเดอร์ (= จ่ายร้าน) หรือยกเลิก (= คืนเงินผู้ซื้อ)
        //    ⚠️ ไม่ใช้คอลัมน์ settlement_deferred — คอลัมน์นั้นคือ "ออเดอร์ไรเดอร์ เงินพักจนส่งมอบ" (ไรเดอร์รอบ 2) และมีผลกับยอดที่ร้านได้
        if ($role !== 'admin') {
            $this->holdSettlementIfSellerSuspended($order, $role, $action, $actor);
        }

        [$locked, $changed, $summary] = DB::transaction(function () use ($order, $role, $action, $actor) {
            $locked = $this->lockOrder($order);

            if ($locked->order_status === FreshMarketOrder::STATUS_COMPLETED) {
                return [$locked, false, []];
            }

            $this->assertCanTransition($locked, $action, $role);

            // กันชนกับแอดมินกดระงับร้านระหว่างทาง (อ่านสถานะร้านล่าสุดในธุรกรรมเดียวกับการปล่อยเงิน)
            if ($role !== 'admin' && ! $this->sellerCanOperate((int) $locked->seller_id)) {
                throw $this->settlementHoldException();
            }

            // COD ส่งไรเดอร์: ต้องหักเงินที่ไรเดอร์เก็บเข้าระบบเรียบร้อยก่อน จึงจะโอนให้ร้าน (ไม่จ่ายเงินที่ยังไม่มีจริง)
            if ($locked->payment_method === 'cod' && $locked->delivery_type === 'rider' && ! $this->riderCodSettled($locked)) {
                throw FreshMarketException::make(
                    'PAYMENT_NOT_COLLECTED',
                    'ระบบกำลังรับยอดเงินเก็บปลายทางจากไรเดอร์ กรุณาลองใหม่อีกครั้งในอีกสักครู่',
                    409
                );
            }

            // ต้องมีเงินจริงก่อนปิด: wallet ต้องถูกหักแล้ว / COD ส่งไรเดอร์ต้องเก็บเงินได้แล้ว
            // (COD นัดรับ: ร้านกดส่งมอบ = ยืนยันรับเงินสดแล้ว — ACTIONS บังคับให้ผ่าน handover ก่อน)
            $platformHolds = $locked->payment_status === 'paid' && $locked->escrow_status === 'held';
            $codPickup = $locked->payment_method === 'cod' && $locked->delivery_type === 'pickup';

            if (! $platformHolds && ! $codPickup) {
                throw FreshMarketException::make(
                    'PAYMENT_NOT_COLLECTED',
                    'ออเดอร์นี้ยังไม่ได้รับชำระเงินเข้าระบบ จึงปิดออเดอร์ไม่ได้ กรุณาติดต่อแอดมิน',
                    409
                );
            }

            $from = $locked->order_status;
            $now = now();
            $locked->order_status = FreshMarketOrder::STATUS_COMPLETED;
            $locked->completed_at = $now;
            $locked->delivered_at = $locked->delivered_at ?? $now;

            if ($role === 'buyer') {
                $locked->buyer_confirmed_at = $now;
            }

            $summary = $this->settleCompletedOrder($locked);

            $locked->appendHistory([
                'action' => $action,
                'from' => $from,
                'to' => FreshMarketOrder::STATUS_COMPLETED,
                'by' => $role,
                'user_id' => $actor?->id,
                'meta' => array_filter($summary, fn ($v) => (float) $v > 0),
            ]);
            $locked->save();

            return [$locked, true, $summary];
        }, TransactionGuard::ATTEMPTS);

        if ($changed) {
            try {
                $locked->seller?->refreshStats();
            } catch (\Throwable $e) {
                Log::warning('FreshMarket: อัปเดตสถิติร้านล้มเหลว', ['order_id' => $locked->id, 'error' => $e->getMessage()]);
            }

            $this->notifier->statusChanged($locked, $action, $role, $summary);

            // 🥬 (เจ้าของตัดสิน 2026-12-19 ข้อ 3) แบ่ง GP ที่เหลือหลังแคชแบ็ค/ค่าแนะนำ — ล้ม = cron gp:split-fresh-market ตามเก็บ
            try {
                app(GpSplitService::class)->splitFreshMarketOrder($locked);
            } catch (\Throwable $e) {
                Log::warning('FreshMarket: แบ่ง GP ล้มเหลว รอ cron ตามเก็บ', ['order_id' => $locked->id, 'error' => $e->getMessage()]);
            }

            Log::info('FreshMarket: order เสร็จสิ้น', ['order_id' => $locked->id, 'by' => $role] + $summary);
        }

        return $locked;
    }

    /**
     * จ่ายเงินตอนปิดออเดอร์ (ภายใน transaction ที่ lock ออเดอร์แล้ว — idempotent ทุกขา)
     *
     * @return array{payout: float, gp_collected: float, gp_debt: float, debt_collected: float, cashback_paid: float, referral_paid: float}
     */
    protected function settleCompletedOrder(FreshMarketOrder $locked): array
    {
        $summary = [
            'payout' => 0.0,
            'gp_collected' => 0.0,
            'gp_debt' => 0.0,
            'debt_collected' => 0.0,
            'cashback_paid' => 0.0,
            'referral_paid' => 0.0,
        ];

        $gp = round((float) $locked->platform_fee, 2);
        $net = $this->sellerNetAfterRiderCosts($locked);
        $sellerUser = $locked->seller?->user;

        if (! $sellerUser) {
            throw FreshMarketException::make('SELLER_NOT_FOUND', 'ไม่พบบัญชีผู้ขาย ปิดออเดอร์ไม่ได้ กรุณาติดต่อแอดมิน', 409);
        }

        $gpReceived = false;

        if ($locked->payment_status === 'paid' && $locked->escrow_status === 'held') {
            // 1) ระบบถือเงินไว้ → หักหนี้ GP ค้างของร้าน (ถ้ามี) → โอนส่วนที่เหลือให้ร้าน
            $debtCollected = $net > 0 ? $this->collectSellerGpDebt($sellerUser, $net, $locked) : 0.0;
            // หนี้จากการคืนเงินลูกค้า → หักจากยอดขายครั้งถัดไปอัตโนมัติ (เจ้าของตัดสิน 2026-12-26)
            $debtCollected = round($debtCollected + $this->collectSellerRefundDebt($sellerUser, round($net - $debtCollected, 2), $locked), 2);
            $payout = round($net - $debtCollected, 2);

            if ($payout > 0 && ! $this->walletTxExists(self::REF_PAYOUT, (int) $locked->id, (int) $sellerUser->id)) {
                $this->wallets->deposit(
                    $this->wallets->getOrCreateMarketWallet($sellerUser),
                    $payout,
                    'รายได้ขายสินค้าตลาดไทยพร้อม #'.$locked->order_number.' (ค่าสินค้าส่วนของร้าน)',
                    self::REF_PAYOUT,
                    $locked->id,
                    ['gross' => (float) $locked->total_amount, 'gp' => $gp, 'debt_collected' => $debtCollected]
                );
            }

            // 2) GP เข้ากระเป๋าค่าธรรมเนียมแพลตฟอร์ม
            if ($gp > 0) {
                $this->creditPlatform($gp, self::PLATFORM_GP, $locked, ['gp_rate' => (float) $locked->gp_rate]);
            }

            $locked->escrow_status = 'released';
            $summary['payout'] = $payout;
            $summary['debt_collected'] = $debtCollected;
            $summary['gp_collected'] = $gp;
            $gpReceived = true;
        } else {
            // COD นัดรับ: ร้านรับเงินสดเต็มจากผู้ซื้อ → เก็บ GP จาก wallet ร้าน (ไม่พอ = บันทึกหนี้)
            $locked->payment_status = 'paid';
            $locked->paid_at = $locked->paid_at ?? now();

            if ($gp > 0) {
                if ($this->chargeSellerGpForCod($sellerUser, $gp, $locked)) {
                    $summary['gp_collected'] = $gp;
                    $gpReceived = true;
                } else {
                    $summary['gp_debt'] = $gp;
                }
            } else {
                $gpReceived = true;
            }
        }

        // 3) แคชแบ็ค + ค่าแนะนำ จ่ายจาก GP ที่ได้รับจริงเท่านั้น
        if ($gpReceived) {
            $summary['cashback_paid'] = $this->payCashback($locked, $gp);
            $summary['referral_paid'] = $this->payReferralFee($locked, round($gp - $summary['cashback_paid'], 2));
        }

        return $summary;
    }

    /**
     * ไรเดอร์รอบ 2 (เลน money): รายได้สุทธิของร้านหลังหักต้นทุนไรเดอร์ที่ร้านรับภาระ (อ่านจากค่าที่ล็อกบนออเดอร์)
     *
     * ออเดอร์เงินพัก (settlement_deferred): seller_earning − rider_bonus_amount − delivery_subsidy_amount (ไม่ติดลบ)
     * แล้วเขียน seller_earning ใหม่ = ยอดที่ร้านได้จริง (รายงานรายได้ร้าน SUM(seller_earning) ตรงกับเงินที่โอน)
     * ค่าส่งที่ผู้ซื้อจ่าย (delivery_fee) ไม่เคยเข้ารายได้ร้าน — เป็นของไรเดอร์/แพลตฟอร์ม (RiderEarningService)
     * เรียกภายใน transaction ที่ lock ออเดอร์แล้ว (settleCompletedOrder) — ออเดอร์ที่ปิดแล้วไม่ถูกเรียกซ้ำ
     */
    protected function sellerNetAfterRiderCosts(FreshMarketOrder $locked): float
    {
        $net = round((float) $locked->seller_earning, 2);

        if (! $locked->settlement_deferred) {
            return $net;
        }

        $riderCosts = round(max(0.0, (float) $locked->rider_bonus_amount) + max(0.0, (float) $locked->delivery_subsidy_amount), 2);
        if ($riderCosts <= 0) {
            return $net;
        }

        if ($riderCosts > $net) {
            Log::warning('FreshMarket: ต้นทุนไรเดอร์เกินรายได้ร้าน แพลตฟอร์มรับส่วนเกิน', [
                'order_id' => $locked->id,
                'seller_earning' => $net,
                'rider_costs' => $riderCosts,
            ]);
        }

        $net = round(max(0.0, $net - $riderCosts), 2);
        $locked->seller_earning = $net;

        return $net;
    }

    /**
     * ไรเดอร์รอบ 2 (money-review L1): ยกเลิก/คืนเงินออเดอร์เงินพักที่ไรเดอร์ส่งสำเร็จแล้ว
     * → ไรเดอร์ได้ค่าส่งเต็ม + โบนัสไปแล้ว (ไม่เรียกคืนจากไรเดอร์) แต่ผู้ซื้อจ่ายค่าส่งแค่ส่วนของตัวเอง
     * → ต้นทุนที่ร้านเลือกจ่าย (โบนัส + ค่าส่งที่ออกให้) หักคืนจาก wallet ร้าน ไม่พอ = บันทึกหนี้ (แพลตฟอร์มไม่รับภาระ)
     *
     * เรียกภายใน transaction ที่ lock ออเดอร์แล้ว · ทำซ้ำไม่หักซ้ำ (เช็ครายการ wallet/หนี้ของออเดอร์ก่อน)
     *
     * @return array{amount: float, deducted: float, debt_id: ?int}
     */
    protected function clawbackRiderCosts(FreshMarketOrder $locked, string $reason, ?User $actor): array
    {
        $result = ['amount' => 0.0, 'deducted' => 0.0, 'debt_id' => null];

        if (! $locked->settlement_deferred || $locked->delivery_type !== 'rider' || ! $this->riderJobCompleted($locked)) {
            return $result;
        }

        $amount = round(max(0.0, (float) $locked->rider_bonus_amount) + max(0.0, (float) $locked->delivery_subsidy_amount), 2);
        if ($amount <= 0) {
            return $result;
        }

        $sellerUser = $locked->seller?->user;
        if (! $sellerUser) {
            Log::error('FreshMarket: ไม่พบบัญชีร้าน เรียกคืนต้นทุนไรเดอร์ไม่ได้', ['order_id' => $locked->id, 'amount' => $amount]);

            return $result;
        }

        // คืนเงินบางส่วน (2026-10-10): ส่วนที่หักร้านไปแล้วตอนคืนบางรายการ (เงินพักไม่พอค่าไรเดอร์) ไม่หักซ้ำ
        $amount = round(max(0.0, $amount - \App\Services\Refunds\FreshMarketRefundService::riderCostAlreadyCollected($locked, (int) $sellerUser->id)), 2);
        if ($amount <= 0) {
            return $result;
        }

        $result['amount'] = $amount;

        $already = $this->walletTxExists(self::REF_RIDER_COST_CLAWBACK, (int) $locked->id, (int) $sellerUser->id)
            || WalletDebt::where('source_type', self::DEBT_SOURCE_RIDER_COST)->where('source_id', $locked->id)->exists();
        if ($already) {
            return $result;
        }

        $meta = [
            'order_number' => $locked->order_number,
            'rider_bonus_amount' => round((float) $locked->rider_bonus_amount, 2),
            'delivery_subsidy_amount' => round((float) $locked->delivery_subsidy_amount, 2),
            'reason' => mb_substr($reason, 0, 255),
        ];

        $wallet = $this->wallets->getOrCreateMarketWallet($sellerUser);
        $lockedWallet = Wallet::whereKey($wallet->id)->lockForUpdate()->first();
        $take = ($lockedWallet && $lockedWallet->isActive())
            ? round(min(max(0.0, (float) $lockedWallet->balance), $amount), 2)
            : 0.0;

        if ($take > 0) {
            $this->wallets->deductForService(
                $lockedWallet,
                $take,
                'หักคืนค่าไรเดอร์ที่ร้านออก (โบนัส/ส่งฟรี) — ยกเลิกออเดอร์ตลาดไทยพร้อม #'.$locked->order_number,
                self::REF_RIDER_COST_CLAWBACK,
                $locked->id,
                $meta
            );
            $result['deducted'] = $take;
        }

        $remaining = round($amount - $take, 2);
        if ($remaining > 0) {
            $debt = WalletDebt::createDebt(
                (int) $sellerUser->id,
                $remaining,
                self::DEBT_SOURCE_RIDER_COST,
                (int) $locked->id,
                'ค่าไรเดอร์ที่ร้านออก (โบนัส/ส่งฟรี) ของออเดอร์ตลาดไทยพร้อมที่ถูกยกเลิก #'.$locked->order_number,
                $actor?->id,
                1,
                $meta + ['partial_deducted' => $take]
            );
            $result['debt_id'] = (int) $debt->id;
        }

        Log::info('FreshMarket: เรียกคืนต้นทุนไรเดอร์จากร้าน', ['order_id' => $locked->id] + $result);

        return $result;
    }

    /**
     * หักค่า GP จาก wallet ร้าน (COD นัดรับ) — ไม่พอให้บันทึกเป็นหนี้
     *
     * @return bool true = เก็บ GP เข้าแพลตฟอร์มได้แล้ว, false = บันทึกเป็นหนี้
     */
    protected function chargeSellerGpForCod(User $sellerUser, float $gp, FreshMarketOrder $locked): bool
    {
        if ($this->walletTxExists(self::REF_COD_GP, (int) $locked->id, (int) $sellerUser->id)) {
            return true;
        }

        $debtExists = WalletDebt::where('source_type', self::DEBT_SOURCE_GP)
            ->where('source_id', $locked->id)
            ->exists();

        if ($debtExists) {
            return false;
        }

        $wallet = $this->wallets->getOrCreateMarketWallet($sellerUser);
        $lockedWallet = Wallet::whereKey($wallet->id)->lockForUpdate()->first();

        if ($lockedWallet && $lockedWallet->isActive() && (float) $lockedWallet->balance >= $gp) {
            $this->wallets->deductForService(
                $lockedWallet,
                $gp,
                'ค่า GP ตลาดไทยพร้อม (เก็บเงินปลายทาง) #'.$locked->order_number,
                self::REF_COD_GP,
                $locked->id,
                ['gp_rate' => (float) $locked->gp_rate]
            );

            $this->creditPlatform($gp, self::PLATFORM_GP, $locked, ['source' => 'cod_seller_wallet']);

            return true;
        }

        WalletDebt::createDebt(
            (int) $sellerUser->id,
            $gp,
            self::DEBT_SOURCE_GP,
            (int) $locked->id,
            'ค่า GP ตลาดไทยพร้อม (เก็บเงินปลายทาง) #'.$locked->order_number,
            null,
            1,
            ['order_number' => $locked->order_number, 'gp_rate' => (float) $locked->gp_rate]
        );

        return false;
    }

    /**
     * หักหนี้ค่า GP ค้างของร้านจากเงินที่กำลังจะโอนให้ร้าน
     *
     * @return float ยอดหนี้ที่หักได้ (เข้ากระเป๋า fee แพลตฟอร์ม)
     */
    protected function collectSellerGpDebt(User $sellerUser, float $available, FreshMarketOrder $locked): float
    {
        $debts = WalletDebt::active()
            ->forUser((int) $sellerUser->id)
            ->where('source_type', self::DEBT_SOURCE_GP)
            ->orderBy('created_at')
            ->lockForUpdate()
            ->get();

        $collected = 0.0;
        $debtIds = [];

        foreach ($debts as $debt) {
            $room = round($available - $collected, 2);

            if ($room <= 0) {
                break;
            }

            $take = min((float) $debt->remaining_amount, $room);

            if ($take <= 0) {
                continue;
            }

            $collected += (float) $debt->deduct($take);
            $debtIds[] = (int) $debt->id;
        }

        $collected = round($collected, 2);

        if ($collected > 0) {
            $this->creditPlatform($collected, self::PLATFORM_GP_DEBT, $locked, ['debt_ids' => $debtIds]);
        }

        return $collected;
    }

    /**
     * หักหนี้ที่เกิดจากการคืนเงินลูกค้า (เงินในกระเป๋าร้านไม่พอตอนนั้น) จากเงินที่กำลังจะโอนให้ร้าน → กองทุนคืนเงิน
     */
    protected function collectSellerRefundDebt(User $sellerUser, float $available, FreshMarketOrder $locked): float
    {
        if ($available <= 0) {
            return 0.0;
        }

        $debts = WalletDebt::active()
            ->forUser((int) $sellerUser->id)
            ->whereIn('source_type', \App\Services\Refunds\FreshMarketRefundService::SELLER_DEBT_SOURCES)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $collected = 0.0;
        $debtIds = [];
        foreach ($debts as $debt) {
            $take = round(min((float) $debt->remaining_amount, $available - $collected), 2);
            if ($take <= 0) {
                continue;
            }
            $collected = round($collected + (float) $debt->deduct($take), 2);
            $debtIds[] = (int) $debt->id;
        }

        if ($collected > 0) {
            PlatformWallet::getRefundPoolWallet()->addFunds($collected, 'debt_collected_from_income', FreshMarketOrder::class, (int) $locked->id, [
                'user_id' => (int) $sellerUser->id,
                'debt_ids' => $debtIds,
            ])->update([
                'related_user_id' => (int) $sellerUser->id,
                'description' => 'หักหนี้คืนเงินลูกค้าจากยอดขายตลาดไทยพร้อม #'.$locked->order_number,
            ]);
        }

        return $collected;
    }

    /**
     * จ่ายแคชแบ็คให้ผู้ซื้อ (เงินมาจาก GP ในกระเป๋า fee) — ล้มได้โดยไม่กระทบการปิดออเดอร์
     */
    protected function payCashback(FreshMarketOrder $locked, float $gp): float
    {
        $amount = round(min((float) $locked->cashback_amount, $gp), 2);

        if (! $this->settings()->cashback_enabled || $amount <= 0 || $locked->cashback_processed) {
            return 0.0;
        }

        $buyer = $locked->buyer;

        if (! $buyer || $this->walletTxExists(self::REF_CASHBACK, (int) $locked->id, (int) $buyer->id)) {
            $locked->cashback_processed = true;

            return 0.0;
        }

        try {
            DB::transaction(function () use ($locked, $buyer, $amount) {
                $this->debitPlatform($amount, self::PLATFORM_CASHBACK, $locked, ['buyer_id' => $buyer->id]);
                $this->wallets->deposit(
                    $this->wallets->getOrCreateWallet($buyer),
                    $amount,
                    'แคชแบ็คตลาดไทยพร้อม #'.$locked->order_number,
                    self::REF_CASHBACK,
                    $locked->id
                );
            });

            $locked->cashback_processed = true;

            return $amount;
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::error('FreshMarket: จ่ายแคชแบ็คล้มเหลว (ข้ามไป)', ['order_id' => $locked->id, 'error' => $e->getMessage()]);

            return 0.0;
        }
    }

    /**
     * ค่าแนะนำเพื่อน: ผู้ซื้อที่มาจากลิงก์แนะนำ สั่งซื้อสำเร็จครั้งแรก → ผู้แนะนำได้ค่าแนะนำคงที่
     * (Setting fresh_market.referral_fee_amount, 0 = ปิด) ไม่เกินงบ GP ที่เหลือของออเดอร์นี้
     */
    protected function payReferralFee(FreshMarketOrder $locked, float $budget): float
    {
        $configured = (float) Setting::get('fresh_market.referral_fee_amount', 0);

        if ($configured <= 0 || $budget <= 0) {
            return 0.0;
        }

        $referral = FreshMarketReferral::where('referred_user_id', $locked->buyer_id)
            ->where('status', 'followed')
            ->where('commission_earned', '<=', 0)
            ->lockForUpdate()
            ->first();

        if (! $referral || (int) $referral->referrer_user_id === (int) $locked->buyer_id) {
            return 0.0;
        }

        $referrer = User::find($referral->referrer_user_id);

        if (! $referrer || $this->walletTxExists(self::REF_REFERRAL, (int) $referral->id, (int) $referrer->id)) {
            return 0.0;
        }

        $fee = round(min($configured, $budget), 2);

        try {
            DB::transaction(function () use ($locked, $referral, $referrer, $fee) {
                $this->debitPlatform($fee, self::PLATFORM_REFERRAL, $locked, ['referral_id' => $referral->id]);
                $this->wallets->deposit(
                    $this->wallets->getOrCreateWallet($referrer),
                    $fee,
                    'ค่าแนะนำเพื่อนตลาดไทยพร้อม (ออเดอร์ #'.$locked->order_number.')',
                    self::REF_REFERRAL,
                    $referral->id,
                    ['order_id' => $locked->id]
                );
                $referral->update(['commission_earned' => $fee, 'status' => 'converted']);
            });

            return $fee;
        } catch (\Throwable $e) {
            // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
            TransactionGuard::rethrowIfAborted($e);

            Log::error('FreshMarket: จ่ายค่าแนะนำล้มเหลว (ข้ามไป)', ['order_id' => $locked->id, 'error' => $e->getMessage()]);

            return 0.0;
        }
    }

    // ╔══════════════════════════════════════════╗
    // ║  คะแนนรีวิว                               ║
    // ╚══════════════════════════════════════════╝

    /**
     * ผู้ซื้อให้คะแนนร้าน (+ ไรเดอร์ ถ้าส่งด้วยไรเดอร์)
     *
     * @throws FreshMarketException
     */
    public function rateOrder(
        FreshMarketOrder $order,
        User $buyer,
        int $rating,
        ?string $review = null,
        ?int $riderRating = null,
        ?string $riderReview = null
    ): FreshMarketOrder {
        if ((int) $order->buyer_id !== (int) $buyer->id) {
            throw FreshMarketException::make('FORBIDDEN', 'คุณไม่มีสิทธิ์ให้คะแนนออเดอร์นี้', 403);
        }

        if ($rating < 1 || $rating > 5 || ($riderRating !== null && ($riderRating < 1 || $riderRating > 5))) {
            throw FreshMarketException::make('INVALID_RATING', 'คะแนนต้องอยู่ระหว่าง 1-5', 422);
        }

        $fresh = $order->fresh();

        if (! $fresh || ! in_array($fresh->order_status, [FreshMarketOrder::STATUS_DELIVERED, FreshMarketOrder::STATUS_COMPLETED], true)) {
            throw FreshMarketException::make('NOT_RATEABLE', 'ให้คะแนนได้หลังได้รับสินค้าแล้วเท่านั้น', 409);
        }

        $updated = FreshMarketOrder::whereKey($fresh->id)
            ->whereNull('buyer_rating')
            ->update([
                'buyer_rating' => $rating,
                'buyer_review' => $review !== null && trim($review) !== '' ? mb_substr(trim($review), 0, 1000) : null,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw FreshMarketException::make('ALREADY_RATED', 'คุณให้คะแนนออเดอร์นี้ไปแล้ว', 409);
        }

        $fresh->seller?->updateRating();

        if ($riderRating !== null && $fresh->rider_job_id) {
            $this->rateRider($fresh, $riderRating, $riderReview);
        }

        $rated = $fresh->fresh();

        // 🔔 แจ้งร้าน (push เข้าแอป) — ผ่านเงื่อนไข whereNull('buyer_rating') มาแล้ว = ครั้งเดียวต่อออเดอร์
        app(SellerReviewNotifier::class)->freshMarketOrder($rated);

        return $rated;
    }

    /**
     * บันทึกคะแนนไรเดอร์ลงงาน + คำนวณคะแนนเฉลี่ยไรเดอร์ใหม่ (atomic)
     */
    protected function rateRider(FreshMarketOrder $order, int $rating, ?string $review): void
    {
        DB::transaction(function () use ($order, $rating, $review) {
            $job = RiderJob::whereKey($order->rider_job_id)->lockForUpdate()->first();

            if (! $job || ! $job->rider_id || $job->customer_rating !== null
                || ! in_array($job->status, ['delivered', 'completed'], true)) {
                return;
            }

            RiderJob::whereKey($job->id)->update([
                'customer_rating' => $rating,
                'customer_review' => $review !== null && trim($review) !== '' ? mb_substr(trim($review), 0, 1000) : null,
                'updated_at' => now(),
            ]);

            $rider = Rider::whereKey($job->rider_id)->lockForUpdate()->first();

            if (! $rider) {
                return;
            }

            $stats = RiderJob::where('rider_id', $rider->id)
                ->whereNotNull('customer_rating')
                ->selectRaw('AVG(customer_rating) as avg_rating, COUNT(*) as total')
                ->first();

            Rider::whereKey($rider->id)->update([
                'rating' => round((float) ($stats->avg_rating ?? 0), 2),
                'rating_count' => (int) ($stats->total ?? 0),
            ]);
        });
    }

    // ╔══════════════════════════════════════════╗
    // ║  ไรเดอร์                                  ║
    // ╚══════════════════════════════════════════╝

    /**
     * สร้างงานไรเดอร์ให้ออเดอร์ (ไม่ throw — ล้มเหลวจะแจ้งร้าน + แอดมิน ไม่ให้ค้างเงียบ)
     */
    public function dispatchRider(FreshMarketOrder $order, array $riderOptions = [], bool $quiet = false): ?RiderJob
    {
        $order->loadMissing(['seller', 'listing']);
        $failReason = null;

        if (! $this->settings()->rider_enabled) {
            $failReason = 'ระบบไรเดอร์ปิดอยู่';
        } else {
            $pickup = $order->riderPickupPoint();

            if (empty($pickup['latitude']) || empty($pickup['longitude'])) {
                $failReason = 'ร้านยังไม่ได้ปักหมุดตำแหน่งร้าน กรุณาตั้งค่าตำแหน่งร้าน';
            } elseif (! $order->buyer_latitude || ! $order->buyer_longitude) {
                $failReason = 'ออเดอร์ไม่มีพิกัดจัดส่งของผู้ซื้อ';
            }
        }

        if ($failReason === null) {
            try {
                // $riderOptions = วิธีเรียกที่ร้านเลือก (2026-12-20) — ว่าง = กระจายตามโหมดของระบบ
                $job = app(RiderDispatchService::class)->createJobForSource($order, 'fresh_market', $riderOptions);

                FreshMarketOrder::whereKey($order->id)->update(['rider_job_id' => $job->id]);
                $order->rider_job_id = $job->id;

                Log::info('FreshMarket: สร้างงานไรเดอร์สำเร็จ', ['order_id' => $order->id, 'job_id' => $job->id]);

                return $job;
            } catch (\App\Exceptions\RiderJobException $e) {
                // เหตุผลทางธุรกิจ (นอกพื้นที่, เกินวงเงิน COD, ออเดอร์ถูกยกเลิกแล้ว) → ข้อความไทยของระบบไรเดอร์
                Log::warning('FreshMarket: สร้างงานไรเดอร์ไม่ได้', ['order_id' => $order->id, 'code' => $e->errorCode]);
                $failReason = $e->getMessage();
            } catch (\Throwable $e) {
                Log::error('FreshMarket: สร้างงานไรเดอร์ล้มเหลว', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                $failReason = 'ระบบเรียกไรเดอร์ขัดข้องชั่วคราว';
            }
        }

        Log::warning('FreshMarket: เรียกไรเดอร์ไม่สำเร็จ', ['order_id' => $order->id, 'reason' => $failReason]);

        // เรียกล่วงหน้า (ของยังไม่เสร็จ): ไม่แจ้งร้าน/แอดมิน — ตอนกด "พร้อม" จะเรียกอีกครั้งและแจ้งถ้ายังไม่ได้
        if (! $quiet) {
            $this->notifier->riderDispatchFailed($order, $failReason);
        }

        return null;
    }

    /**
     * เรียกไรเดอร์ใหม่ให้ออเดอร์ที่ยังไม่มีงานไรเดอร์ที่ดำเนินอยู่
     *
     * - แอดมิน ($by = 'admin'): ออเดอร์พร้อมส่ง หรือส่งไม่สำเร็จ
     * - ร้าน ($by = 'seller', 2026-12-18): เฉพาะออเดอร์พร้อมส่ง (ของยังอยู่ที่ร้าน — เรียกไรเดอร์ไม่สำเร็จ / งานถูกยกเลิกก่อนรับของ)
     *   หรือกำลังทำและบอกเวลาไว้แล้ว (2026-12-25 — เรียกมารอก่อนของเสร็จ · ออเดอร์ยังอยู่ขั้นกำลังทำ)
     *   ออเดอร์ส่งไม่สำเร็จ (ของออกจากร้านแล้ว) ยังเป็นของแอดมินตัดสินเหมือนเดิม
     *
     * @param  string  $by  admin|seller
     *
     * @throws FreshMarketException
     */
    public function redispatchRider(FreshMarketOrder $order, ?User $actor = null, string $by = 'admin', array $riderOptions = []): FreshMarketOrder
    {
        $by = $by === 'seller' ? 'seller' : 'admin';

        if ($order->delivery_type !== 'rider') {
            throw FreshMarketException::make('NOT_RIDER_ORDER', 'ออเดอร์นี้ไม่ได้ส่งด้วยไรเดอร์', 422);
        }

        if ($by === 'seller') {
            $this->assertSellerCanOperate($order);
        }

        $allowedStatuses = $by === 'seller'
            ? [FreshMarketOrder::STATUS_READY]
            : [FreshMarketOrder::STATUS_READY, FreshMarketOrder::STATUS_DELIVERY_FAILED];

        $locked = DB::transaction(function () use ($order, $actor, $by, $allowedStatuses) {
            $locked = $this->lockOrder($order);
            $whileCooking = $by === 'seller' && $locked->isTimedPreparation();

            if (! $whileCooking && ! in_array($locked->order_status, $allowedStatuses, true)) {
                throw FreshMarketException::make(
                    'INVALID_TRANSITION',
                    $by === 'seller'
                        ? 'เรียกไรเดอร์ใหม่ได้เฉพาะออเดอร์ที่พร้อมส่งและยังไม่มีไรเดอร์มารับของ'
                        : 'เรียกไรเดอร์ใหม่ได้เฉพาะออเดอร์ที่พร้อมส่งหรือส่งไม่สำเร็จ',
                    409
                );
            }

            $activeJob = $locked->rider_job_id
                ? RiderJob::whereKey($locked->rider_job_id)
                    ->whereNotIn('status', ['completed', 'cancelled', 'failed'])
                    ->exists()
                : false;

            if ($activeJob) {
                throw FreshMarketException::make('RIDER_JOB_ACTIVE', 'ออเดอร์นี้มีงานไรเดอร์ที่ยังดำเนินอยู่แล้ว', 409);
            }

            // รอบแก้ 2 (B3/B4): งานเดิมเงินพักรอตัดสิน (ผู้ซื้อยืนยันรับของ/ร้องเรียนแล้ว) → ห้ามเรียกไรเดอร์ใหม่ (ตัดสินงานเดิมก่อน)
            if ($hold = app(HandoverService::class)->cancelHoldMessage($locked)) {
                throw FreshMarketException::make('HANDOVER_PENDING', $hold, 409);
            }

            $from = $locked->order_status;
            $locked->order_status = $whileCooking ? $from : FreshMarketOrder::STATUS_READY;
            $locked->rider_job_id = null;
            $locked->rider_id = null;
            $locked->rider_call_at = null;
            $locked->appendHistory([
                'action' => 'redispatch',
                'from' => $from,
                'to' => $locked->order_status,
                'by' => $by,
                'user_id' => $actor?->id,
            ]);
            $locked->save();

            return $locked;
        });

        if (! $this->dispatchRider($locked, $riderOptions)) {
            throw FreshMarketException::make('DISPATCH_FAILED', 'เรียกไรเดอร์ไม่สำเร็จ ดูรายละเอียดในแจ้งเตือน', 422);
        }

        return $locked->fresh();
    }

    /**
     * ยกเลิกงานไรเดอร์ของออเดอร์ (เรียกภายใน transaction ที่ล็อกออเดอร์แล้ว — รอบแก้ 2 B5)
     */
    protected function cancelRiderJobs(FreshMarketOrder $order, string $role, string $reason): void
    {
        try {
            app(RiderDispatchService::class)->cancelJobsForSource($order, $role, $reason);
        } catch (\Throwable $e) {
            // deadlock ใน transaction ของผู้เรียก = ถูกย้อนทั้งก้อนแล้ว → ห้ามยกเลิกต่อแบบไม่มีล็อก
            RiderDispatchService::rethrowIfTransactionAborted($e);

            Log::error('FreshMarket: ยกเลิกงานไรเดอร์ล้มเหลว', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    // ╔══════════════════════════════════════════╗
    // ║  งานอัตโนมัติ (scheduler)                ║
    // ╚══════════════════════════════════════════╝

    /**
     * ยกเลิกออเดอร์ pending ที่ร้านไม่รับเกินเวลา (คืนสต็อก + คืนเงิน)
     *
     * @return int จำนวนออเดอร์ที่ยกเลิก
     */
    public function expirePendingOrders(int $limit = 100): int
    {
        $minutes = max(5, (int) Setting::get('fresh_market.pending_expiry_minutes', 30));

        $ids = FreshMarketOrder::where('order_status', FreshMarketOrder::STATUS_PENDING)
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $count = 0;

        foreach ($ids as $id) {
            $order = FreshMarketOrder::find($id);

            if (! $order) {
                continue;
            }

            try {
                $result = $this->cancelOrder($order, "ร้านไม่ได้ยืนยันออเดอร์ภายใน {$minutes} นาที ระบบยกเลิกให้อัตโนมัติ", 'system', null, ['not_accepted' => true]);

                if ($result->order_status === FreshMarketOrder::STATUS_CANCELLED) {
                    $count++;
                }
            } catch (FreshMarketException $e) {
                // สถานะเปลี่ยนไปแล้ว (ร้านเพิ่งกดรับ) → ข้าม
                Log::info('FreshMarket: ข้ามการยกเลิกอัตโนมัติ', ['order_id' => $id, 'code' => $e->errorCode()]);
            } catch (\Throwable $e) {
                Log::error('FreshMarket: ยกเลิกออเดอร์หมดเวลาล้มเหลว', ['order_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /**
     * กติกาตัดเวลา (2026-10-13): ร้านรับออเดอร์แล้วไม่กด "พร้อม" ครบ fresh_market.prep_auto_cancel_minutes (90 นาที)
     * → ระบบยกเลิก + คืนเงินผู้ซื้อเต็มจำนวน (รวมค่าส่ง) + คืนสต็อก + ยกเลิกงานไรเดอร์ที่ยังไม่รับของ
     *   + แจ้งผู้ซื้อ/ร้าน (statusChanged) + แจ้งแอดมิน + ยิง ShopMissedPrepDeadline (auto)
     *
     * idempotent: ออเดอร์ที่ยกเลิกแล้วไม่ถูกเลือกซ้ำ · ร้านกด "พร้อม" พอดี → cancelOrder ตอบ INVALID_TRANSITION แล้วข้าม
     *
     * @return int จำนวนออเดอร์ที่ยกเลิก
     */
    public function expireOverduePreparation(int $limit = 100): int
    {
        $minutes = app(MarketTimeouts::class)->prepAutoCancelMinutes();
        $cutoff = now()->subMinutes($minutes);

        $ids = FreshMarketOrder::whereIn('order_status', [FreshMarketOrder::STATUS_ACCEPTED, FreshMarketOrder::STATUS_PREPARING])
            ->where(function ($q) use ($cutoff) {
                $q->where('accepted_at', '<=', $cutoff)
                    ->orWhere(fn ($q2) => $q2->whereNull('accepted_at')->where('created_at', '<=', $cutoff));
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $count = 0;
        $reason = "ร้านรับออเดอร์แล้วแต่เตรียมสินค้าไม่เสร็จภายใน {$minutes} นาที ระบบยกเลิกและคืนเงินเต็มจำนวนอัตโนมัติ";

        foreach ($ids as $id) {
            $order = FreshMarketOrder::find($id);

            if (! $order) {
                continue;
            }

            $elapsed = MarketTimeouts::minutesSince(MarketTimeouts::prepStartedAt($order));

            try {
                $result = $this->cancelOrder($order, $reason, 'system');

                // ยกเลิกในรอบนี้จริง (ไม่ใช่ถูกยกเลิกไปก่อนแล้วด้วยเหตุอื่น)
                if ($result->order_status !== FreshMarketOrder::STATUS_CANCELLED
                    || $result->cancelled_by !== 'system' || $result->cancel_reason !== $reason) {
                    continue;
                }

                $count++;
                $this->notifier->prepTimeoutCancelled($result, $elapsed);
                $this->dispatchTimeoutEvent(fn () => ShopMissedPrepDeadline::dispatch(
                    (int) $result->id,
                    (int) $result->seller_id,
                    $elapsed,
                    ShopMissedPrepDeadline::BY_AUTO
                ));
            } catch (FreshMarketException $e) {
                // สถานะเปลี่ยนไปแล้ว (ร้านเพิ่งกดพร้อม) / เงินพักรอตัดสิน → ข้าม
                Log::info('FreshMarket: ข้ามการยกเลิกออเดอร์ที่ร้านเตรียมช้า', ['order_id' => $id, 'code' => $e->errorCode()]);
            } catch (\Throwable $e) {
                Log::error('FreshMarket: ยกเลิกออเดอร์ที่ร้านเตรียมช้าล้มเหลว', ['order_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /**
     * 🛵 (2026-12-22) อาหารพร้อมส่งแล้วแต่ไม่มีงานไรเดอร์ (เรียกไม่สำเร็จ / แอดมินยกเลิกงาน) เกินเวลาหาไรเดอร์
     *    → ยกเลิกโดยระบบ + คืนเงินเต็มจำนวน + แจ้งแอดมิน
     *
     * ตัวกวาดของระบบไรเดอร์ (autoCancelNoRider) ไล่จากงานที่ยังเปิดอยู่ จึงไม่เคยเห็นออเดอร์กลุ่มนี้ — เงินผู้ซื้อค้างไม่มีกำหนด
     *
     * @return int จำนวนออเดอร์ที่ยกเลิก
     */
    public function expireReadyWithoutRider(int $limit = 100): int
    {
        $minutes = app(MarketTimeouts::class)->noRiderAutoCancelMinutes();
        $cutoff = now()->subMinutes($minutes);

        $ids = FreshMarketOrder::where('order_status', FreshMarketOrder::STATUS_READY)
            ->where('delivery_type', 'rider')
            ->where(function ($q) use ($cutoff) {
                $q->where('ready_at', '<=', $cutoff)
                    ->orWhere(fn ($q2) => $q2->whereNull('ready_at')->where('updated_at', '<=', $cutoff));
            })
            ->whereDoesntHave('riderJob', fn ($q) => $q->whereNotIn('status', RiderJob::TERMINAL_STATUSES))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $count = 0;
        $reason = MarketTimeouts::REASON_NO_RIDER.'ภายใน '.$minutes.' นาที ระบบยกเลิกและคืนเงินเต็มจำนวนอัตโนมัติ';

        foreach ($ids as $id) {
            $order = FreshMarketOrder::with('riderJob')->find($id);

            if (! $order) {
                continue;
            }

            $elapsed = MarketTimeouts::minutesSince(MarketTimeouts::readyWithoutRiderSince($order));

            try {
                $result = $this->cancelOrder($order, $reason, 'system');

                if ($result->order_status !== FreshMarketOrder::STATUS_CANCELLED
                    || $result->cancelled_by !== 'system' || $result->cancel_reason !== $reason) {
                    continue;
                }

                $count++;
                $this->notifier->noRiderCancelled($result, $elapsed);
                $this->dispatchTimeoutEvent(fn () => NoRiderOrderCancelled::dispatch(
                    (int) ($result->rider_job_id ?? 0),
                    $result->getMorphClass(),
                    (int) $result->id,
                    $elapsed,
                    NoRiderOrderCancelled::BY_AUTO
                ));
            } catch (FreshMarketException $e) {
                // ยังไม่ครบเวลานับจากงานล่าสุดจบ / ร้านเพิ่งเรียกไรเดอร์ใหม่ / เงินพักรอตัดสิน → ข้าม
                Log::info('FreshMarket: ข้ามการยกเลิกออเดอร์ที่ไม่มีไรเดอร์', ['order_id' => $id, 'code' => $e->errorCode()]);
            } catch (\Throwable $e) {
                Log::error('FreshMarket: ยกเลิกออเดอร์ที่ไม่มีไรเดอร์ล้มเหลว', ['order_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /**
     * ปิดออเดอร์ที่ส่งถึงแล้วแต่ผู้ซื้อไม่กดยืนยันเกินเวลา (ปล่อยเงินให้ร้าน)
     *
     * @return int จำนวนออเดอร์ที่ปิด
     */
    public function autoCompleteDeliveredOrders(int $limit = 100): int
    {
        $hours = max(1, (int) Setting::get('fresh_market.auto_complete_hours', 24));
        $cutoff = now()->subHours($hours);

        $ids = FreshMarketOrder::where('order_status', FreshMarketOrder::STATUS_DELIVERED)
            ->where(function ($q) use ($cutoff) {
                $q->where('delivered_at', '<=', $cutoff)
                    ->orWhere(fn ($q2) => $q2->whereNull('delivered_at')->where('updated_at', '<=', $cutoff));
            })
            // ร้านถูกระงับ/ปิดใช้งาน → ไม่ปล่อยเงินอัตโนมัติ (รอแอดมินตัดสิน — ไม่กวาดซ้ำทุกรอบให้ log ท่วม)
            ->whereHas('seller', fn ($q) => $q->where('is_active', true)->where('is_suspended', false))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $count = 0;

        foreach ($ids as $id) {
            $order = FreshMarketOrder::find($id);

            if (! $order) {
                continue;
            }

            try {
                $result = $this->completeOrder($order, 'system');

                if ($result->order_status === FreshMarketOrder::STATUS_COMPLETED) {
                    $count++;
                }
            } catch (FreshMarketException $e) {
                Log::warning('FreshMarket: ปิดออเดอร์อัตโนมัติไม่ได้', ['order_id' => $id, 'code' => $e->errorCode(), 'message' => $e->getMessage()]);
            } catch (\Throwable $e) {
                Log::error('FreshMarket: ปิดออเดอร์อัตโนมัติล้มเหลว', ['order_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    // ╔══════════════════════════════════════════╗
    // ║  Helpers                                 ║
    // ╚══════════════════════════════════════════╝

    /**
     * ดึงหมวดหมู่ทั้งหมด
     */
    public function getCategories(): Collection
    {
        return FreshMarketCategory::active()
            ->root()
            ->with('children')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * คืนสต็อกของออเดอร์ที่ถูกยกเลิก (เรียกภายใน transaction ที่ lock ออเดอร์แล้ว — สถานะ cancelled กันเรียกซ้ำ)
     *
     * - ออเดอร์หลายรายการ: คืนเฉพาะรายการที่ตัดสต็อกไปจริง (stock_deducted) รวมต่อสินค้า
     * - สินค้าทำตามสั่ง (ไม่ตัดสต็อก): ลดยอดสั่งกลับอย่างเดียว
     * - ออเดอร์เก่าก่อนมีตาราง items: คืนตามคอลัมน์ listing_id/quantity เดิม
     */
    protected function restoreOrderStock(FreshMarketOrder $locked): void
    {
        $items = $locked->items()->get();

        if ($items->isEmpty()) {
            if ($locked->listing_id) {
                FreshMarketListing::releaseStock((int) $locked->listing_id, (int) $locked->quantity);
            }

            return;
        }

        $restore = [];
        $untracked = [];

        foreach ($items as $item) {
            if (! $item->listing_id) {
                continue;
            }

            if ($item->stock_deducted) {
                $restore[$item->listing_id] = ($restore[$item->listing_id] ?? 0)
                    // ชิ้นที่คืนเงินไปก่อนหน้า ผู้กดเลือกเรื่องสต็อกไปแล้ว → ไม่คืนซ้ำ
                    + max(0, (int) $item->quantity - (int) $item->refunded_quantity);
            } else {
                $untracked[$item->listing_id] = true;
            }
        }

        foreach ($restore as $listingId => $qty) {
            FreshMarketListing::releaseStock((int) $listingId, (int) $qty);
        }

        foreach (array_keys($untracked) as $listingId) {
            if (isset($restore[$listingId])) {
                continue;
            }

            FreshMarketListing::withTrashed()
                ->whereKey($listingId)
                ->where('order_count', '>', 0)
                ->decrement('order_count');
        }

        // ตัดสต็อกคืนแล้ว → ไม่คืนซ้ำ
        FreshMarketOrderItem::where('order_id', $locked->id)->where('stock_deducted', true)->update(['stock_deducted' => false]);
    }

    /**
     * lock แถวออเดอร์ (ต้องอยู่ใน transaction)
     */
    protected function lockOrder(FreshMarketOrder $order): FreshMarketOrder
    {
        $locked = FreshMarketOrder::whereKey($order->id)->lockForUpdate()->first();

        if (! $locked) {
            throw FreshMarketException::make('ORDER_NOT_FOUND', 'ไม่พบออเดอร์', 404);
        }

        return $locked;
    }

    /**
     * ตรวจว่า role นี้ทำ action นี้ได้ในสถานะปัจจุบัน
     *
     * @throws FreshMarketException INVALID_TRANSITION
     */
    protected function assertCanTransition(FreshMarketOrder $locked, string $action, string $role): void
    {
        if ($locked->canTransition($action, $role)) {
            return;
        }

        $label = FreshMarketOrder::actionLabel($action);

        throw FreshMarketException::make(
            'INVALID_TRANSITION',
            "ไม่สามารถ{$label}ได้ เพราะออเดอร์อยู่ในสถานะ \"{$locked->status_label}\"",
            409
        );
    }

    /**
     * ร้านของออเดอร์ต้องยังทำรายการได้ (ไม่ถูกระงับ/ปิดใช้งาน) — ใช้กับการกระทำฝั่งร้านทุกช่องทาง (เว็บ / API / LINE)
     *
     * @throws FreshMarketException SELLER_SUSPENDED
     */
    protected function assertSellerCanOperate(FreshMarketOrder $order): void
    {
        $seller = FreshMarketSeller::find($order->seller_id);

        if (! $seller || ! $seller->canOperate()) {
            throw FreshMarketException::make('SELLER_SUSPENDED', FreshMarketSeller::SUSPENDED_ACTION_MESSAGE, 403);
        }
    }

    /**
     * ร้านมีอยู่จริงแต่ถูกระงับ/ปิดใช้งาน (ร้านที่ถูกลบไปแล้วปล่อยให้ settleCompletedOrder ตอบ SELLER_NOT_FOUND ตามเดิม)
     */
    protected function sellerIsSuspended(int $sellerId): bool
    {
        $seller = FreshMarketSeller::find($sellerId);

        return $seller !== null && ! $seller->canOperate();
    }

    /**
     * ร้านทำรายการได้ไหม (ใช้ตรวจซ้ำภายในธุรกรรมปล่อยเงิน)
     */
    protected function sellerCanOperate(int $sellerId): bool
    {
        return ! $this->sellerIsSuspended($sellerId);
    }

    /**
     * ข้อผิดพลาดตอนพักการโอนเงินให้ร้านที่ถูกระงับ (ผู้ซื้อเห็นข้อความนี้ตอนกดยืนยันรับของ)
     */
    protected function settlementHoldException(): FreshMarketException
    {
        return FreshMarketException::make(
            'SETTLEMENT_ON_HOLD',
            'ร้านนี้อยู่ระหว่างการตรวจสอบของทีมงาน ระบบบันทึกว่าคุณได้รับสินค้าแล้ว เงินยังพักไว้กับระบบอย่างปลอดภัย ทีมงานจะเป็นผู้ปิดออเดอร์นี้ให้',
            409
        );
    }

    /**
     * ร้านถูกระงับ → ไม่ปิดออเดอร์/ไม่โอนเงินให้ร้าน (เงินพักไว้ รอแอดมินตัดสิน) แล้วโยน SETTLEMENT_ON_HOLD
     *
     * ผู้ซื้อกดยืนยันรับของ → บันทึก buyer_confirmed_at + ประวัติ "settlement_held" ไว้ให้แอดมินใช้ประกอบการตัดสิน
     * ระบบ (ปิดอัตโนมัติ/ปิดหลังส่งมอบไรเดอร์) → log อย่างเดียว · ร้านไม่ถูกระงับ / ออเดอร์ปิดไปแล้ว → ไม่ทำอะไร
     *
     * @throws FreshMarketException SETTLEMENT_ON_HOLD | INVALID_TRANSITION (สถานะยังยืนยันไม่ได้)
     */
    protected function holdSettlementIfSellerSuspended(FreshMarketOrder $order, string $role, string $action, ?User $actor): void
    {
        if ($order->order_status === FreshMarketOrder::STATUS_COMPLETED || ! $this->sellerIsSuspended((int) $order->seller_id)) {
            return;
        }

        if ($role === 'buyer') {
            $alreadyCompleted = DB::transaction(function () use ($order, $role, $action, $actor) {
                $locked = $this->lockOrder($order);

                if ($locked->order_status === FreshMarketOrder::STATUS_COMPLETED) {
                    return true;
                }

                // สถานะยังยืนยันรับของไม่ได้ → ตอบข้อความปกติ (ไม่ใช่ข้อความพักเงิน)
                $this->assertCanTransition($locked, $action, $role);

                if ($locked->buyer_confirmed_at === null) {
                    $locked->buyer_confirmed_at = now();
                    $locked->appendHistory([
                        'action' => 'settlement_held',
                        'from' => $locked->order_status,
                        'to' => $locked->order_status,
                        'by' => $role,
                        'user_id' => $actor?->id,
                        'reason' => 'ผู้ซื้อยืนยันรับสินค้าแล้ว แต่ร้านถูกระงับ — พักการโอนเงิน รอแอดมินตัดสิน',
                    ]);
                    $locked->save();
                }

                return false;
            });

            if ($alreadyCompleted) {
                return;
            }
        }

        Log::warning('FreshMarket: ร้านถูกระงับ พักการโอนเงินของออเดอร์ รอแอดมินตัดสิน', [
            'order_id' => $order->id,
            'seller_id' => $order->seller_id,
            'by' => $role,
        ]);

        throw $this->settlementHoldException();
    }

    /**
     * lock wallet ของผู้ใช้ และตรวจว่าใช้งานได้
     *
     * @throws FreshMarketException WALLET_INACTIVE
     */
    protected function lockActiveWallet(User $user): Wallet
    {
        $wallet = $this->wallets->getOrCreateWallet($user);
        $locked = Wallet::whereKey($wallet->id)->lockForUpdate()->first();

        if (! $locked || ! $locked->isActive()) {
            throw FreshMarketException::make('WALLET_INACTIVE', 'กระเป๋าเงินถูกระงับหรือยังไม่พร้อมใช้งาน', 422);
        }

        return $locked;
    }

    /**
     * มีรายการ wallet อ้างอิงนี้แล้วหรือยัง (กันจ่ายซ้ำ)
     */
    protected function walletTxExists(string $referenceType, int $referenceId, int $userId): bool
    {
        return WalletTransaction::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->exists();
    }

    /**
     * ยอดรวมรายการ wallet อ้างอิงนี้
     */
    protected function walletTxSum(string $referenceType, int $referenceId, int $userId): float
    {
        return round((float) WalletTransaction::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->sum('amount'), 2);
    }

    /**
     * เงินเข้ากระเป๋า fee แพลตฟอร์ม (ครั้งเดียวต่อออเดอร์ต่อประเภท)
     */
    protected function creditPlatform(float $amount, string $subType, FreshMarketOrder $order, array $meta = []): void
    {
        if ($amount <= 0) {
            return;
        }

        $exists = PlatformTransaction::where('source_type', FreshMarketOrder::class)
            ->where('source_id', $order->id)
            ->where('sub_type', $subType)
            ->where('type', 'income')
            ->exists();

        if ($exists) {
            return;
        }

        PlatformWallet::getFeeWallet()->addFunds($amount, $subType, FreshMarketOrder::class, (int) $order->id, array_merge([
            'order_number' => $order->order_number,
        ], $meta));
    }

    /**
     * เงินออกจากกระเป๋า fee แพลตฟอร์ม (ครั้งเดียวต่อออเดอร์ต่อประเภท)
     */
    protected function debitPlatform(float $amount, string $subType, FreshMarketOrder $order, array $meta = []): void
    {
        if ($amount <= 0) {
            return;
        }

        $exists = PlatformTransaction::where('source_type', FreshMarketOrder::class)
            ->where('source_id', $order->id)
            ->where('sub_type', $subType)
            ->where('type', 'expense')
            ->exists();

        if ($exists) {
            return;
        }

        PlatformWallet::getFeeWallet()->deductFunds($amount, $subType, FreshMarketOrder::class, (int) $order->id, array_merge([
            'order_number' => $order->order_number,
        ], $meta));
    }

    /**
     * เงินเก็บปลายทางที่ไรเดอร์ถือไว้ ถูกหักเข้าระบบแล้วหรือยัง (rider_jobs.cod_settled_at)
     */
    protected function riderCodSettled(FreshMarketOrder $order): bool
    {
        if (! $order->rider_job_id) {
            return false;
        }

        return RiderJob::whereKey($order->rider_job_id)->whereNotNull('cod_settled_at')->exists();
    }

    /**
     * งานไรเดอร์ของออเดอร์ส่งสำเร็จแล้วหรือยัง (ไรเดอร์ได้ค่าส่งไปแล้ว)
     */
    protected function riderJobCompleted(FreshMarketOrder $order): bool
    {
        if (! $order->rider_job_id) {
            return false;
        }

        return RiderJob::whereKey($order->rider_job_id)->where('status', 'completed')->exists();
    }
}
