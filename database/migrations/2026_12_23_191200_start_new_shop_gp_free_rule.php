<?php

use App\Models\FreshMarketSetting;
use App\Models\Setting;
use App\Models\User;
use App\Services\Pricing\NewShopGpFree;
use App\Services\Seller\SellerPanelGate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เปลี่ยนจาก "ฟรีค่า GP ทุกร้านช่วงเปิดตัว" → "ร้านเปิดใหม่ฟรีเดือนแรก" (เจ้าของสั่ง 2026-12-23) — ข้อมูลอย่างเดียว
 *
 * ⚠️ ลำดับสำคัญ: ใส่วันสิ้นสุดเดือนฟรีให้ร้านที่ขายอยู่แล้วก่อน แล้วค่อยปิดสวิตช์ฟรีทั้งระบบ
 *    ร้านเดิมจึงฟรีต่ออีก 1 เดือนนับจากวันอัปเดต ราคาที่ลูกค้าเห็นไม่ขยับในวันอัปเดต
 * ⚠️ ต้องอยู่หลัง 2026_12_23_191000 (เปิดขายร้านตลาดสดที่ค้างรอ eKYC ด้วย DB::table — ไม่ผ่าน event ของ model)
 *    ร้านที่เพิ่งเปิดตรงนั้นจึงได้เดือนฟรีพร้อมกัน
 *
 * รันซ้ำได้: ใส่เฉพาะร้านที่ยังไม่มีค่า · ตั้งค่าเป็นค่าเดิมซ้ำ · แบนเนอร์แก้เฉพาะที่ข้อความยังเป็นของเดิม (แอดมินแก้แล้วไม่ทับ)
 */
return new class extends Migration
{
    private const OLD_BANNER_TITLE = 'เปิดร้านฟรี ไม่มีค่า GP ช่วงเปิดตัว';

    public function up(): void
    {
        $until = NewShopGpFree::endFrom()->toDateTimeString();

        $this->stampStores($until);
        $this->stampFreshSellers($until);
        $this->switchRules();
        $this->clearUnpaidSubscriptions();
        $this->updateBanner();
    }

    /**
     * ข้อมูลเดิมกู้คืนไม่ได้ครบ (ไม่รู้ว่าร้านไหนได้วันจากไฟล์นี้หรือจากการเปิดร้านจริง) → ไม่ย้อนข้อมูล
     */
    public function down(): void {}

    /**
     * ร้านออนไลน์ที่เปิดขายอยู่ทุกร้าน
     *
     * ปกติเดือนฟรีเริ่มเมื่อเจ้าของยืนยันตัวตนแล้ว แต่ร้านเดิมบางร้านขายมาก่อนกฎนั้น
     * ถ้ามีสินค้าอยู่แล้วต้องได้ด้วย ไม่งั้นราคาที่ลูกค้าเห็นจะขึ้นทันทีที่ปิดสวิตช์ · ร้านที่ยังไม่มีสินค้ารอเริ่มนับตอนยืนยันตัวตนผ่าน
     */
    private function stampStores(string $until): void
    {
        if (! Schema::hasTable('vendor_stores') || ! Schema::hasColumn('vendor_stores', 'gp_free_until')) {
            return;
        }

        $stores = DB::table('vendor_stores')
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->where('is_active', true)
            ->whereNull('gp_free_until')
            ->orderBy('id')
            ->get(['id', 'user_id']);

        foreach ($stores as $store) {
            $owner = User::find($store->user_id);
            if (! $owner) {
                continue;
            }

            // สินค้าผูกกับร้านได้สองทาง (เจ้าของร้าน หรือร้านโดยตรง) — ทางใดทางหนึ่งก็นับว่าร้านขายอยู่
            $hasProducts = DB::table('products')
                ->where(fn ($q) => $q->where('seller_id', $store->user_id)->orWhere('store_id', $store->id))
                ->whereNull('deleted_at')
                ->exists();
            if (! $hasProducts && ! app(SellerPanelGate::class)->ownerMaySell($owner)) {
                continue;
            }

            DB::table('vendor_stores')->where('id', $store->id)->whereNull('gp_free_until')->update(['gp_free_until' => $until]);
        }
    }

    /**
     * ร้านตลาดสดที่ยืนยันแล้ว (รวมที่ถูกระงับ/ปิดชั่วคราว — เคยขายมาแล้ว ไม่ใช่ร้านใหม่) · ร้านที่รอแอดมินยืนยันได้เดือนฟรีตอนแอดมินยืนยัน
     */
    private function stampFreshSellers(string $until): void
    {
        if (! Schema::hasTable('fresh_market_sellers') || ! Schema::hasColumn('fresh_market_sellers', 'gp_free_until')) {
            return;
        }

        DB::table('fresh_market_sellers')
            ->whereNull('deleted_at')
            ->where('is_verified', true)
            ->whereNull('gp_free_until')
            ->update(['gp_free_until' => $until]);
    }

    private function switchRules(): void
    {
        if (Schema::hasTable('settings')) {
            Setting::set('pricing.gp_free', '0', 'boolean', 'pricing');
            Setting::set('pricing.gp_free_until', '', 'string', 'pricing');
            // ไม่มีโค้ดอ่านแล้ว (ตลาดสด 10% คงที่ในโค้ด) — ตั้งให้ตรงความจริงไว้ เผื่อคนเปิดดูตารางตั้งค่า
            Setting::set('pricing.fresh_market_gp_rate', '10', 'float', 'pricing');
        }

        if (Schema::hasTable('fresh_market_settings')) {
            DB::table('fresh_market_settings')->update([
                'fee_mode' => 'percentage',
                'platform_fee_percentage' => 10,
            ]);
            FreshMarketSetting::clearCache();
        }
    }

    /**
     * ร้านตลาดสดที่ได้แพ็กเกจทดลอง/สมาชิกโดยไม่เคยจ่ายเงิน → แบบฟรีไม่มีวันหมดอายุ (คนที่เคยจ่ายจริงคงประวัติไว้)
     */
    private function clearUnpaidSubscriptions(): void
    {
        if (! Schema::hasTable('fresh_market_sellers') || ! Schema::hasTable('wallet_transactions')) {
            return;
        }

        DB::table('fresh_market_sellers')
            ->where(fn ($q) => $q->where('subscription_type', '!=', 'free')->orWhereNotNull('subscription_expires_at'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('wallet_transactions')
                ->whereColumn('wallet_transactions.user_id', 'fresh_market_sellers.user_id')
                ->where('wallet_transactions.reference_type', 'fresh_market_subscription'))
            ->update(['subscription_type' => 'free', 'subscription_expires_at' => null]);
    }

    private function updateBanner(): void
    {
        if (! Schema::hasTable('mobile_banners') || ! Schema::hasColumn('mobile_banners', 'campaign_key')) {
            return;
        }

        $changed = DB::table('mobile_banners')
            ->where('campaign_key', 'launch-2026-merchant-free-gp')
            ->where('title', self::OLD_BANNER_TITLE)
            ->update([
                'title' => 'เปิดร้านใหม่ ฟรีค่า GP เดือนแรก',
                'subtitle' => 'รถเข็น ตลาดนัด ร้านเล็กก็ขายได้ จากนั้น 10%',
                'updated_at' => now(),
            ]);

        if ($changed === 0) {
            return;
        }

        // ให้ API แบนเนอร์อ่านข้อมูลใหม่ทันที (เปลี่ยนเวอร์ชัน cache — ไม่ต้องรอ 5 นาที)
        try {
            Cache::forever('app_banners:version', (string) now()->getTimestampMs());
        } catch (\Throwable) {
            // cache ใช้ไม่ได้ตอน migrate ไม่เป็นไร — หมดอายุเองใน 5 นาที
        }
    }
};
