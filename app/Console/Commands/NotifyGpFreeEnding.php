<?php

namespace App\Console\Commands;

use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\NotificationService;
use App\Services\Pricing\NewShopGpFree;
use App\Services\Pricing\PricingEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * เตือนร้านใหม่ก่อนหมดเดือนฟรีค่า GP — 7 วัน และ 1 วันก่อนหมด (แจ้งในแอป/เว็บ + push แอป ไม่ใช้ LINE push)
 *
 * บอก 4 เรื่อง: ฟรีถึงวันไหน · หลังจากนั้นกี่ % (ตามแพ็กเกจ / ตลาดสด 10%) · ราคาร้านเท่าเดิมได้เต็มราคา · ราคาที่ลูกค้าเห็นระบบปรับให้เอง
 *
 * ส่งครั้งเดียวต่อร้านต่อรอบ: จองแถวใน gp_free_notices (unique) ก่อนส่ง → รันซ้ำ/รันชนกันก็ไม่ส่งซ้ำ
 * ส่งไม่สำเร็จ → คืนแถวที่จอง รอบถัดไปลองใหม่ · แอดมินเลื่อนวันสิ้นสุด → นับเป็นรอบใหม่
 *
 * @example php artisan pricing:notify-gp-free-ending
 */
class NotifyGpFreeEnding extends Command
{
    /** เตือนก่อนหมดกี่วัน (มากไปน้อย) */
    public const STAGES = [7, 1];

    protected $signature = 'pricing:notify-gp-free-ending';

    protected $description = 'ร้านค้า/ตลาดสด: เตือนร้านใหม่ก่อนหมดเดือนฟรีค่า GP (7 วัน และ 1 วัน)';

    public function handle(PricingEngine $engine, NotificationService $notifications): int
    {
        $from = Carbon::now();
        $to = $from->copy()->addDays(max(self::STAGES))->endOfDay();
        $sent = 0;

        $stores = VendorStore::query()
            ->with('package')
            ->where('status', 'active')
            ->where('is_active', true)
            ->whereBetween(NewShopGpFree::COLUMN, [$from, $to]);

        foreach ($stores->lazyById(200) as $store) {
            if ($store->isPlatformStore() || $store->isAffiliateStore()) {
                continue;
            }

            $sent += $this->notifyShop('store', $store, $engine->gpStateForStore($store), $notifications) ? 1 : 0;
        }

        $sellers = FreshMarketSeller::query()
            ->where('is_active', true)
            ->where('is_suspended', false)
            ->whereBetween(NewShopGpFree::COLUMN, [$from, $to]);

        foreach ($sellers->lazyById(200) as $seller) {
            $sent += $this->notifyShop('fresh', $seller, $engine->gpStateForFreshSeller($seller), $notifications) ? 1 : 0;
        }

        $this->info("เตือนร้านที่ใกล้หมดเดือนฟรีค่า GP: {$sent} ร้าน");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $state  จาก PricingEngine::gpStateForStore / gpStateForFreshSeller
     */
    private function notifyShop(string $shopType, VendorStore|FreshMarketSeller $shop, array $state, NotificationService $notifications): bool
    {
        // แคมเปญฟรีทั้งระบบยังคุมอยู่หลังหมดเดือน หรือหลังหมดเดือนก็ไม่มีค่า GP → ไม่มีอะไรเปลี่ยน ไม่ต้องเตือน
        if ($state['reason'] !== 'new_shop' || $state['free_until'] === null || $state['rate_after'] <= 0) {
            return false;
        }

        $owner = User::find($shop->user_id);
        if (! $owner || $owner->isSuspended()) {
            return false;
        }

        /** @var Carbon $until */
        $until = $state['free_until'];
        $daysLeft = (int) $state['days_left'];
        // ร้านที่เหลือน้อยกว่ารอบถัดไปแล้ว (ระบบหยุดไปหลายวัน / แอดมินย่นวัน) → ส่งเฉพาะรอบที่ใกล้ที่สุด
        $stage = $daysLeft <= 1 ? 1 : 7;

        $claim = [
            'shop_type' => $shopType,
            'shop_id' => $shop->getKey(),
            'free_until' => $until->toDateString(),
            'stage' => $stage,
        ];

        if (DB::table('gp_free_notices')->insertOrIgnore($claim + ['created_at' => now()]) === 0) {
            return false;
        }

        $isStore = $shopType === 'store';
        $rate = NewShopGpFree::rateText((float) $state['rate_after']).'%';
        $name = (string) ($isStore ? $shop->store_name : $shop->shop_name);

        try {
            $notifications->create(
                $owner,
                'seller_gp_free_ending',
                match (true) {
                    $daysLeft <= 0 => 'วันนี้วันสุดท้ายที่ร้านฟรีค่า GP',
                    $daysLeft === 1 => 'พรุ่งนี้วันสุดท้ายที่ร้านฟรีค่า GP',
                    default => 'อีก '.$daysLeft.' วันหมดช่วงฟรีค่า GP',
                },
                'ร้าน "'.$name.'" ฟรีค่า GP ถึงวันที่ '.$until->format('d/m/Y').' จากนั้น '.$rate.' ('.$state['rate_after_label'].')'
                    .' ราคาร้านของคุณเท่าเดิมและได้รับเต็มราคา ระบบคิดราคาที่ลูกค้าเห็นออนไลน์ใหม่ให้เอง',
                [
                    'event' => 'gp_free_ending',
                    'shop_type' => $shopType,
                    $isStore ? 'store_id' : 'seller_id' => (int) $shop->getKey(),
                    'gp_free_until' => $until->toIso8601String(),
                    'gp_rate_after' => (float) $state['rate_after'],
                    'days_left' => $daysLeft,
                ],
                $this->safeRoute($isStore ? 'seller.packages' : 'taladsod.seller.earnings'),
                $isStore ? 'ดูแพ็กเกจ' : 'ดูรายได้ร้าน'
            );
        } catch (\Throwable $e) {
            // ยังไม่ได้ส่ง → คืนสิทธิ์ให้รอบถัดไปลองใหม่
            DB::table('gp_free_notices')->where($claim)->delete();
            Log::error('NotifyGpFreeEnding: send failed', [
                'shop_type' => $shopType,
                'shop_id' => $shop->getKey(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        return true;
    }

    private function safeRoute(string $name): ?string
    {
        try {
            return route($name);
        } catch (\Throwable) {
            return null;
        }
    }
}
