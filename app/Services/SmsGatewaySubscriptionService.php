<?php

namespace App\Services;

use App\Http\Middleware\VerifySmsGatewayAccess;
use App\Models\PlatformWallet;
use App\Models\PremiumStore;
use App\Models\SmsCheckerDevice;
use App\Models\SmsGatewayPricing;
use App\Models\SmsGatewaySubscription;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SMS Gateway Subscription Service
 *
 * จัดการการสมัครสมาชิก SMS Payment Gateway สำหรับร้านค้า
 * - สมัคร/ต่ออายุ (หักเงินจากกระเป๋าร้านก่อนเปิดใช้เสมอ) / ทดลองใช้ฟรี / ยกเลิก
 * - เช็คสิทธิ์ (Premium/Official ใช้ฟรี)
 * - เช็คจำนวนอุปกรณ์ที่เพิ่มได้
 */
class SmsGatewaySubscriptionService
{
    /** reference_type ของรายการหักเงินในกระเป๋าร้าน (reference_id = id ของ subscription) */
    public const WALLET_REFERENCE_TYPE = 'sms_gateway_subscription';

    /** ต่ออายุแพ็กเกจเดิมล่วงหน้าได้เมื่อเหลือไม่เกินกี่วัน — ก่อนหน้านั้นถือว่ากดซ้ำ ไม่หักเงิน */
    public const RENEW_WINDOW_DAYS = 7;

    public function __construct(protected ?WalletService $wallets = null)
    {
        $this->wallets = $wallets ?? app(WalletService::class);
    }

    /**
     * สมัคร/ต่ออายุแพ็กเกจ SMS Payment Gateway — หักเงินจากกระเป๋าร้านก่อน แล้วค่อยเปิดแพ็กเกจ
     *
     * ทางเดียวกับแพ็กเกจร้าน (VendorSubscriptionService::payWithWallet): หักเงิน ลงรายได้แพลตฟอร์ม
     * เปิดแพ็กเกจใหม่ และปิดแพ็กเกจเดิม อยู่ใน transaction เดียวกัน — จ่ายไม่ผ่าน = ไม่มีอะไรเปลี่ยน
     *
     * กดซ้ำไม่หักซ้ำ: ล็อกแถวร้านแล้วเช็คว่าใช้แพ็กเกจเดียวกันอยู่หรือไม่ ถ้ายังไม่ถึงช่วงต่ออายุ
     * จะคืนแถวเดิมกลับไป (wasRecentlyCreated = false)
     *
     * @throws \DomainException ข้อความไทยที่แสดงผู้ใช้ได้ (ยอดไม่พอ / PIN ผิด / แพ็กเกจปิดขาย)
     */
    public function subscribe(int $storeId, int $userId, int $pricingId, ?string $pin = null): SmsGatewaySubscription
    {
        $user = User::findOrFail($userId);
        $wallet = $this->wallets->getOrCreateShopWallet($user);

        // 🔒 กระเป๋าถูกล็อก → ปฏิเสธก่อนตรวจ PIN (ตรวจ PIN ก่อน = ใช้หน้านี้เดา PIN ต่อได้ทั้งที่ล็อกแล้ว)
        if (! $wallet->isActive()) {
            throw new \DomainException('กระเป๋าเงินของคุณถูกระงับชั่วคราว');
        }

        // ตรวจ PIN นอก transaction เพื่อให้ตัวนับการกรอกผิดถูกบันทึกจริง
        if ($wallet->hasPIN()) {
            if (! $wallet->verifyPIN((string) $pin)) {
                $wallet->incrementFailedAttempts();
                throw new \DomainException('PIN กระเป๋าเงินไม่ถูกต้อง');
            }

            $wallet->resetFailedAttempts();
        }

        $subscription = DB::transaction(function () use ($storeId, $user, $pricingId, $wallet) {
            $store = $this->lockOwnedStore($storeId, $user->id);
            $pricing = $this->sellablePlan($pricingId);

            $price = round((float) $pricing->price, 2);
            if ($price <= 0) {
                throw new \DomainException('ยอดชำระไม่ถูกต้อง');
            }

            /** @var SmsGatewaySubscription|null $current แพ็กเกจที่จ่ายเงินแล้วและยังไม่หมดอายุ */
            $current = SmsGatewaySubscription::forStore($store->id)->active()->latest('id')->first();
            $samePlan = $current !== null && (int) $current->pricing_id === (int) $pricing->id;

            if ($samePlan && ! $current->isExpiringSoon(self::RENEW_WINDOW_DAYS)) {
                return $current;
            }

            if ((float) $wallet->fresh()->balance < $price) {
                throw new \DomainException('ยอดเงินในกระเป๋าร้านไม่พอ ต้องชำระ '.number_format($price, 2).' บาท กรุณาเติมเงินก่อน');
            }

            // ต่ออายุแพ็กเกจเดิม → นับต่อจากวันหมดอายุเดิม · เปลี่ยนแพ็กเกจ/สมัครใหม่ → เริ่มวันนี้
            $start = $samePlan ? $current->expires_at->copy() : now();
            $end = $pricing->plan_type === 'yearly' ? $start->copy()->addYear() : $start->copy()->addMonth();

            // สร้างแถวรอชำระก่อนเพื่อให้รายการหักเงินอ้างอิง id ได้
            $subscription = SmsGatewaySubscription::create([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'pricing_id' => $pricing->id,
                'status' => 'pending_payment',
                'plan_type' => $pricing->plan_type,
                'price' => $price,
                'currency' => $pricing->currency ?: 'THB',
                'started_at' => $start,
                'expires_at' => $end,
                // ไม่มีการหักเงินต่ออายุอัตโนมัติ (เหมือนแพ็กเกจร้าน) — ครบกำหนดแล้วร้านต้องกดจ่ายเอง
                'auto_renew' => false,
                'payment_status' => 'pending',
                'next_billing_date' => $end->toDateString(),
            ]);

            $walletTransaction = $this->wallets->deductForService(
                $wallet,
                $price,
                "ค่าแพ็กเกจ SMS Gateway {$pricing->name}",
                self::WALLET_REFERENCE_TYPE,
                (int) $subscription->id,
                ['pricing_id' => $pricing->id, 'store_id' => $store->id]
            );

            // รายได้ค่าแพ็กเกจเป็นของแพลตฟอร์ม
            $income = PlatformWallet::getFeeWallet()->addFunds($price, self::WALLET_REFERENCE_TYPE, 'SmsGatewaySubscription', (int) $subscription->id, [
                'store_id' => $store->id,
                'pricing_id' => $pricing->id,
                'wallet_transaction_id' => $walletTransaction->id,
            ]);
            $income->update([
                'related_user_id' => $user->id,
                'description' => "ค่าแพ็กเกจ SMS Gateway {$pricing->name} ร้าน #{$store->id}",
            ]);

            // จ่ายแล้วเท่านั้นถึงปิดแพ็กเกจ/ช่วงทดลองเดิม
            SmsGatewaySubscription::forStore($store->id)
                ->where('id', '!=', $subscription->id)
                ->whereIn('status', ['active', 'trial'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false]);

            $subscription->update(['status' => 'active', 'payment_status' => 'paid']);

            Log::info('SMS gateway subscription paid with wallet', [
                'subscription_id' => $subscription->id,
                'store_id' => $store->id,
                'pricing_id' => $pricing->id,
                'amount' => $price,
            ]);

            return $subscription;
        });

        VerifySmsGatewayAccess::forgetStore($storeId);

        return $subscription;
    }

    /**
     * เริ่มทดลองใช้ฟรี (Trial) — ร้านละครั้งเดียว
     *
     * @throws \DomainException ข้อความไทยที่แสดงผู้ใช้ได้
     */
    public function startTrial(int $storeId, int $userId, int $pricingId): SmsGatewaySubscription
    {
        $subscription = DB::transaction(function () use ($storeId, $userId, $pricingId) {
            $store = $this->lockOwnedStore($storeId, $userId);
            $pricing = $this->sellablePlan($pricingId);

            // ดู payment_status ด้วย: ช่วงทดลองที่ถูกปิดเพราะซื้อแพ็กเกจแล้ว status ไม่ใช่ trial อีกต่อไป
            $hadTrial = SmsGatewaySubscription::forStore($store->id)
                ->where(fn ($q) => $q->where('status', 'trial')->orWhere('payment_status', 'free_trial'))
                ->exists();

            if ($hadTrial) {
                throw new \DomainException('ร้านค้านี้เคยทดลองใช้ฟรีแล้ว');
            }

            if (SmsGatewaySubscription::forStore($store->id)->active()->exists()) {
                throw new \DomainException('ร้านค้านี้ใช้แพ็กเกจ SMS Gateway อยู่แล้ว');
            }

            $trialDays = $pricing->trial_days ?: 7;

            return SmsGatewaySubscription::create([
                'store_id' => $store->id,
                'user_id' => $userId,
                'pricing_id' => $pricing->id,
                'status' => 'trial',
                'plan_type' => $pricing->plan_type,
                'price' => 0,
                'currency' => 'THB',
                'started_at' => now(),
                'expires_at' => now()->addDays($trialDays),
                'auto_renew' => false,
                'payment_status' => 'free_trial',
                'notes' => "ทดลองใช้ฟรี {$trialDays} วัน",
            ]);
        });

        VerifySmsGatewayAccess::forgetStore($storeId);

        return $subscription;
    }

    /**
     * ล็อกแถวร้าน (คำขอที่กดซ้ำต้องรอคิวตรงนี้) และตรวจว่าเป็นร้านของผู้ใช้จริง
     */
    private function lockOwnedStore(int $storeId, int $userId): VendorStore
    {
        $store = VendorStore::whereKey($storeId)->lockForUpdate()->first();
        if (! $store || (int) $store->user_id !== $userId) {
            throw new \DomainException('ไม่พบร้านค้าของคุณ');
        }

        return $store;
    }

    /**
     * แพ็กเกจที่ยังเปิดขายอยู่
     */
    private function sellablePlan(int $pricingId): SmsGatewayPricing
    {
        return SmsGatewayPricing::active()->find($pricingId)
            ?? throw new \DomainException('แพ็กเกจนี้ปิดรับสมัครแล้ว กรุณาเลือกแพ็กเกจอื่น');
    }

    /**
     * ยกเลิก subscription
     */
    public function cancel(int $subscriptionId, ?string $reason = null): bool
    {
        $subscription = SmsGatewaySubscription::findOrFail($subscriptionId);

        return $subscription->cancel($reason);
    }

    /**
     * เช็คว่าร้านค้าได้รับยกเว้นไม่ต้องจ่ายค่าเช่า
     * (Premium Store หรือ Official Shop)
     */
    public function isExemptFromPayment(int $storeId): bool
    {
        $store = VendorStore::find($storeId);
        if (! $store) {
            return false;
        }

        // เช็ค Official Shop
        $officialEmail = config('shop.official_shop.seller_email', 'official-shop@thaiprompt.com');
        $officialUser = User::where('email', $officialEmail)->first();
        if ($officialUser && $store->user_id === $officialUser->id) {
            return true;
        }

        // เช็ค Premium Store
        $isPremium = PremiumStore::where('store_id', $storeId)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();

        if ($isPremium) {
            return true;
        }

        // เช็ค VendorPackage allow_direct_payment (Enterprise)
        return $store->allowsDirectPayment();
    }

    /**
     * เช็คว่าร้านค้ามีสิทธิ์ใช้ SMS Gateway หรือไม่
     */
    public function hasAccess(?int $storeId): bool
    {
        return SmsGatewaySubscription::storeHasAccess($storeId);
    }

    /**
     * เช็คว่าร้านค้ามีสิทธิ์ Direct Payment ผ่าน VendorPackage หรือไม่
     * เฉพาะแพคเกจ Enterprise ที่มี allow_direct_payment = true
     */
    public function hasDirectPaymentAccess(int $storeId): bool
    {
        $store = VendorStore::with('package')->find($storeId);

        return $store && $store->allowsDirectPayment();
    }

    /**
     * เช็คว่าร้านค้าเพิ่มอุปกรณ์ได้อีกหรือไม่ (ตามจำนวนใน plan)
     */
    public function canAddDevice(int $storeId): bool
    {
        $maxDevices = $this->getMaxDevices($storeId);
        if ($maxDevices === null) {
            return false; // ไม่มี subscription
        }

        $currentDevices = SmsCheckerDevice::where('store_id', $storeId)
            ->where('status', 'active')
            ->count();

        return $currentDevices < $maxDevices;
    }

    /**
     * ดึงจำนวนอุปกรณ์สูงสุดที่ร้านค้าเพิ่มได้
     * null = ไม่มี subscription, -1 = unlimited (admin/exempt)
     */
    public function getMaxDevices(int $storeId): ?int
    {
        // ร้านที่ได้รับยกเว้น → ไม่จำกัดอุปกรณ์
        if ($this->isExemptFromPayment($storeId)) {
            return -1; // unlimited
        }

        // หา active subscription
        $subscription = SmsGatewaySubscription::forStore($storeId)
            ->where(function ($q) {
                $q->where('status', 'active')->orWhere('status', 'trial');
            })
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (! $subscription || ! $subscription->pricing) {
            return null;
        }

        return $subscription->pricing->max_devices;
    }

    /**
     * ดึงจำนวนอุปกรณ์ที่ใช้อยู่
     */
    public function getDeviceCount(int $storeId): int
    {
        return SmsCheckerDevice::where('store_id', $storeId)
            ->where('status', 'active')
            ->count();
    }

    /**
     * ดึง active subscription ของร้านค้า
     */
    public function getActiveSubscription(int $storeId): ?SmsGatewaySubscription
    {
        return SmsGatewaySubscription::forStore($storeId)
            ->where(function ($q) {
                $q->where('status', 'active')->orWhere('status', 'trial');
            })
            ->where('expires_at', '>', now())
            ->latest()
            ->first();
    }

    /**
     * ดึงแพ็กเกจราคาทั้งหมดที่ active
     */
    public function getAvailablePlans(): \Illuminate\Database\Eloquent\Collection
    {
        return SmsGatewayPricing::active()->ordered()->get();
    }

    /**
     * ดึงสถานะรวมของร้านค้าสำหรับหน้า dashboard
     */
    public function getStoreDashboardStatus(int $storeId): array
    {
        $isExempt = $this->isExemptFromPayment($storeId);
        $subscription = $this->getActiveSubscription($storeId);
        $hasAccess = $isExempt || ($subscription !== null);
        $maxDevices = $this->getMaxDevices($storeId);
        $currentDevices = $this->getDeviceCount($storeId);

        return [
            'has_access' => $hasAccess,
            'is_exempt' => $isExempt,
            'has_direct_payment' => $this->hasDirectPaymentAccess($storeId),
            'subscription' => $subscription,
            'max_devices' => $maxDevices === -1 ? 'ไม่จำกัด' : $maxDevices,
            'current_devices' => $currentDevices,
            'can_add_device' => $maxDevices === -1 || ($maxDevices !== null && $currentDevices < $maxDevices),
            'days_until_expiry' => $subscription?->days_until_expiry ?? 0,
            'is_expiring_soon' => $subscription?->isExpiringSoon() ?? false,
        ];
    }
}
