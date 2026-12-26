<?php

namespace App\Services;

use App\Models\PlatformWallet;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Models\VendorSubscription;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * แพ็กเกจร้านค้า — เปิดใช้แพ็กเกจเสียเงิน "หลังชำระเงินจริงเท่านั้น" (audit SELLER-06 / SELLER-08)
 *
 * กติกา:
 *  - แพ็กเกจราคาพิเศษ (is_custom_pricing หรือ Enterprise ราคา 0) → สมัครเองไม่ได้ ให้ติดต่อทีมงาน/แอดมินกำหนด
 *  - แพ็กเกจฟรี (ราคา 0 และไม่ใช่ราคาพิเศษ) → เปิดใช้ทันที
 *  - แพ็กเกจเสียเงิน → สร้าง subscription สถานะ pending (ร้านยังใช้แพ็กเกจเดิม/แพ็กเกจฟรี)
 *    → ชำระด้วยกระเป๋าเงิน (payWithWallet) → หักเงินจริง + รายได้เข้ากระเป๋า fee ของแพลตฟอร์ม
 *    → ค่อยเปลี่ยนแพ็กเกจร้าน + อัตรา GP ตามแพ็กเกจ
 *  - ชำระซ้ำ/กดซ้ำ ไม่หักเงินซ้ำ (lock แถว subscription + ตรวจรายการ wallet เดิม)
 */
class VendorSubscriptionService
{
    public const WALLET_REFERENCE_TYPE = 'vendor_subscription';

    public function __construct(protected ?WalletService $wallets = null)
    {
        $this->wallets = $wallets ?? app(WalletService::class);
    }

    /**
     * แพ็กเกจราคาพิเศษ (ต้องให้แอดมินกำหนด) หรือไม่
     */
    public function isCustomPricing(VendorPackage $package): bool
    {
        if (filter_var($package->getAttribute('is_custom_pricing'), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        // กันกรณีคอลัมน์ยังไม่ถูก migrate: Enterprise ราคา 0 = ราคาตามตกลง ไม่ใช่ฟรี
        return $package->package_slug === 'enterprise' && (float) $package->price <= 0;
    }

    /**
     * แพ็กเกจฟรีจริง (สมัครเองได้ ไม่ต้องจ่าย)
     */
    public function isFree(VendorPackage $package): bool
    {
        return (float) $package->price <= 0 && ! $this->isCustomPricing($package);
    }

    /**
     * ยอดที่ต้องจ่ายต่อรอบ (null = รอบนี้ไม่มีราคาให้เลือก เช่น รายปีที่ไม่ได้ตั้งราคา)
     */
    public function priceFor(VendorPackage $package, string $subscriptionType): ?float
    {
        if ($subscriptionType === 'yearly') {
            $yearly = $package->yearly_price;

            return ($yearly !== null && (float) $yearly > 0) ? round((float) $yearly, 2) : null;
        }

        return (float) $package->price > 0 ? round((float) $package->price, 2) : null;
    }

    /**
     * เปิดใช้แพ็กเกจฟรีให้ร้านทันที
     */
    public function activateFree(VendorStore $store, VendorPackage $package): VendorStore
    {
        if (! $this->isFree($package)) {
            throw new \DomainException('แพ็กเกจนี้ไม่ใช่แพ็กเกจฟรี');
        }

        $store->update([
            'package_id' => $package->id,
            'subscription_status' => 'active',
            'subscription_started_at' => now(),
            'subscription_expires_at' => null,
            'trial_ends_at' => null,
            'commission_rate' => $package->commission_rate,
        ]);

        return $store->refresh();
    }

    /**
     * สร้าง subscription รอชำระเงิน (ไม่เปลี่ยนแพ็กเกจของร้านจนกว่าจะจ่าย)
     */
    public function createPendingSubscription(VendorStore $store, VendorPackage $package, string $subscriptionType): VendorSubscription
    {
        if ($this->isCustomPricing($package)) {
            throw new \DomainException('แพ็กเกจนี้เป็นแพ็กเกจราคาพิเศษ กรุณาติดต่อทีมงานเพื่อสมัคร');
        }

        $subscriptionType = $subscriptionType === 'yearly' ? 'yearly' : 'monthly';
        $amount = $this->priceFor($package, $subscriptionType);
        if ($amount === null) {
            throw new \DomainException($subscriptionType === 'yearly'
                ? 'แพ็กเกจนี้ยังไม่เปิดให้ชำระแบบรายปี กรุณาเลือกรายเดือน'
                : 'แพ็กเกจนี้ไม่มีค่าบริการรายเดือน');
        }

        return DB::transaction(function () use ($store, $package, $subscriptionType, $amount) {
            // subscription รอชำระของแพ็กเกจ/รอบเดียวกันที่ค้างอยู่ → ใช้ตัวเดิม (กดซ้ำไม่สร้างซ้ำ)
            $existing = VendorSubscription::where('store_id', $store->id)
                ->where('package_id', $package->id)
                ->where('subscription_type', $subscriptionType)
                ->where('status', 'pending')
                ->where('payment_status', 'pending')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            [$start, $end] = $this->periodFrom(now(), $subscriptionType);

            if ($existing) {
                $existing->update([
                    'amount' => $amount,
                    'currency' => $package->currency ?: 'THB',
                    'started_at' => $start,
                    'expires_at' => $end,
                ]);

                return $existing->refresh();
            }

            return VendorSubscription::create([
                'store_id' => $store->id,
                'package_id' => $package->id,
                'subscription_type' => $subscriptionType,
                'amount' => $amount,
                'currency' => $package->currency ?: 'THB',
                // วันที่คาดการณ์ (หน้าแสดงผลใช้) — ตั้งใหม่อีกครั้งตอนชำระเงินจริง
                'started_at' => $start,
                'expires_at' => $end,
                'payment_status' => 'pending',
                'status' => 'pending',
                'auto_renew' => false,
            ]);
        });
    }

    /**
     * ยอดรวมที่ต้องจ่ายของ subscription (ค่าแพ็กเกจ + ค่าแรกเข้าถ้ามีและยังไม่เคยจ่าย)
     */
    public function totalDue(VendorSubscription $subscription): float
    {
        $setupFee = (float) ($subscription->package?->setup_fee ?? 0);
        $paidBefore = $setupFee > 0 && VendorSubscription::where('store_id', $subscription->store_id)
            ->where('package_id', $subscription->package_id)
            ->where('payment_status', 'paid')
            ->where('subscription_type', '!=', 'trial') // แถวทดลองใช้ (ยอด 0) ไม่นับว่าจ่ายค่าแรกเข้าแล้ว
            ->where('id', '!=', $subscription->id)
            ->exists();

        return round((float) $subscription->amount + ($paidBefore ? 0.0 : $setupFee), 2);
    }

    /**
     * ชำระค่าแพ็กเกจด้วยกระเป๋าเงิน แล้วเปิดใช้แพ็กเกจ (ครั้งเดียว)
     *
     * @throws \DomainException ข้อความไทยที่แสดงผู้ใช้ได้ (ยอดไม่พอ / PIN ผิด / สถานะไม่ถูกต้อง)
     */
    public function payWithWallet(VendorSubscription $subscription, User $user, ?string $pin = null): VendorSubscription
    {
        $wallet = $this->wallets->getOrCreateShopWallet($user);

        // 🔒 กระเป๋าถูกล็อก (กรอก PIN ผิดครบ 5 ครั้ง / ถูกระงับ) → ปฏิเสธก่อนตรวจ PIN
        //    เดิมตรวจ PIN ก่อน: ตอนล็อกอยู่ PIN ผิดตอบ "PIN ไม่ถูกต้อง" แต่ PIN ถูกตอบ "กระเป๋าถูกระงับ"
        //    → ยังเดา PIN ต่อได้เรื่อยๆ ทั้งที่กระเป๋าล็อกแล้ว (ทางจ่ายอื่นใน WalletService ตรวจล็อกก่อนเสมอ)
        if (! $wallet->isActive()) {
            throw new \DomainException('กระเป๋าเงินของคุณถูกระงับชั่วคราว');
        }

        // ตรวจ PIN นอก transaction เพื่อให้ตัวนับการกรอกผิดถูกบันทึกจริง
        if ($wallet->hasPIN()) {
            if (! $wallet->verifyPIN((string) $pin)) {
                $wallet->incrementFailedAttempts();
                throw new \DomainException('PIN กระเป๋าเงินไม่ถูกต้อง');
            }

            // PIN ถูก → ล้างตัวนับการกรอกผิด เหมือนทางจ่ายอื่นของกระเป๋า
            $wallet->resetFailedAttempts();
        }

        return DB::transaction(function () use ($subscription, $user, $wallet) {
            /** @var VendorSubscription|null $locked */
            $locked = VendorSubscription::whereKey($subscription->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new \DomainException('ไม่พบรายการสมัครแพ็กเกจ');
            }

            $store = VendorStore::whereKey($locked->store_id)->lockForUpdate()->first();
            if (! $store || (int) $store->user_id !== (int) $user->id) {
                throw new \DomainException('ไม่พบร้านค้าของคุณ');
            }

            // จ่ายแล้ว → ไม่หักซ้ำ
            if ($locked->payment_status === 'paid') {
                return $locked;
            }

            if ($locked->status !== 'pending') {
                throw new \DomainException('รายการสมัครแพ็กเกจนี้ไม่อยู่ในสถานะรอชำระเงิน');
            }

            $package = $locked->package;
            if (! $package || ! $package->is_active || $this->isCustomPricing($package)) {
                throw new \DomainException('แพ็กเกจนี้ไม่เปิดให้ชำระเงินเองแล้ว กรุณาติดต่อทีมงาน');
            }

            $total = $this->totalDue($locked);
            if ($total <= 0) {
                throw new \DomainException('ยอดชำระไม่ถูกต้อง');
            }

            $existingTx = WalletTransaction::where('reference_type', self::WALLET_REFERENCE_TYPE)
                ->where('reference_id', $locked->id)
                ->where('user_id', $user->id)
                ->first();

            if (! $existingTx) {
                if (! $wallet->isActive()) {
                    throw new \DomainException('กระเป๋าเงินของคุณถูกระงับชั่วคราว');
                }
                if ((float) $wallet->fresh()->balance < $total) {
                    throw new \DomainException('ยอดเงินในกระเป๋าไม่พอ ต้องชำระ '.number_format($total, 2).' บาท กรุณาเติมเงินก่อน');
                }

                $existingTx = $this->wallets->deductForService(
                    $wallet,
                    $total,
                    "ค่าแพ็กเกจร้านค้า {$package->display_name} ({$locked->subscription_type})",
                    self::WALLET_REFERENCE_TYPE,
                    (int) $locked->id,
                    ['package_id' => $package->id, 'store_id' => $store->id]
                );

                // รายได้ค่าแพ็กเกจเป็นของแพลตฟอร์ม
                $income = PlatformWallet::getFeeWallet()->addFunds($total, 'vendor_subscription', 'VendorSubscription', (int) $locked->id, [
                    'store_id' => $store->id,
                    'package_id' => $package->id,
                    'wallet_transaction_id' => $existingTx->id,
                ]);
                $income->update([
                    'related_user_id' => $user->id,
                    'description' => "ค่าแพ็กเกจร้าน {$package->display_name} ร้าน #{$store->id}",
                ]);
            }

            // ต่ออายุจากวันหมดอายุเดิมถ้ายังเป็นแพ็กเกจเดียวกันและยังไม่หมด ไม่งั้นเริ่มนับวันนี้
            $base = ($store->package_id === $package->id
                && $store->subscription_status === 'active'
                && $store->subscription_expires_at
                && Carbon::parse($store->subscription_expires_at)->isFuture())
                ? Carbon::parse($store->subscription_expires_at)
                : now();
            [$start, $end] = $this->periodFrom($base, $locked->subscription_type);

            $locked->update([
                // บันทึกยอดที่หักจริง (ค่าแพ็กเกจ + ค่าแรกเข้า) ให้ตรงกับกระเป๋า/รายได้แพลตฟอร์ม
                'amount' => $total,
                'payment_status' => 'paid',
                'paid_at' => now(),
                'payment_method' => 'wallet',
                'payment_transaction_id' => $existingTx->transaction_id,
                'status' => 'active',
                'started_at' => $start,
                'expires_at' => $end,
                'next_billing_date' => $end->toDateString(),
            ]);

            // ปิด subscription ที่ใช้งานอยู่ตัวอื่นของร้าน (เปลี่ยนแพ็กเกจ)
            VendorSubscription::where('store_id', $store->id)
                ->where('id', '!=', $locked->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'เปลี่ยนเป็นแพ็กเกจ '.$package->display_name,
                    'auto_renew' => false,
                ]);

            $store->update([
                'package_id' => $package->id,
                'subscription_status' => 'active',
                'subscription_started_at' => $store->subscription_started_at ?? now(),
                'subscription_expires_at' => $end,
                'trial_ends_at' => null,
                'commission_rate' => $package->commission_rate,
            ]);

            Log::info('Vendor subscription paid with wallet', [
                'subscription_id' => $locked->id,
                'store_id' => $store->id,
                'package_id' => $package->id,
                'amount' => $total,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * แพ็กเกจฟรีที่ร้านจะกลับไปใช้เมื่อแพ็กเกจเสียเงินหมดอายุ (ตัวเดียวกับที่หน้าเปิดร้านเลือกให้)
     */
    public function freeFallbackPackage(): ?VendorPackage
    {
        return VendorPackage::where('is_active', true)
            ->where('price', '<=', 0)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->get()
            ->first(fn (VendorPackage $p) => $this->isFree($p));
    }

    /**
     * subscription แบบชำระเงินที่ร้านใช้อยู่ตอนนี้ (ไม่มี = ร้านใช้แพ็กเกจฟรี/ทดลองใช้)
     */
    public function currentPaidSubscription(VendorStore $store): ?VendorSubscription
    {
        return VendorSubscription::where('store_id', $store->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();
    }

    /**
     * ร้านกดยกเลิกแพ็กเกจ = "หยุดต่ออายุ" — ร้านจ่ายเงินรอบนี้ไปแล้ว จึงใช้แพ็กเกจต่อได้ถึงวันหมดอายุ
     * แล้วระบบ (expireDueStores) ค่อยปรับกลับเป็นแพ็กเกจฟรี · เดิมร้านถูกล็อกทันทีโดยไม่คืนเงิน
     *
     * @return array{ok: bool, message: string, expires_at: ?Carbon}
     */
    public function cancelAtPeriodEnd(VendorStore $store, ?string $reason = null): array
    {
        return DB::transaction(function () use ($store, $reason) {
            /** @var VendorStore|null $lockedStore */
            $lockedStore = VendorStore::whereKey($store->id)->lockForUpdate()->first();
            $subscription = $lockedStore ? VendorSubscription::where('store_id', $lockedStore->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->latest('id')
                ->first() : null;

            // ร้านที่ใช้แพ็กเกจฟรี (activateFree) ไม่มีแถว subscription
            if (! $lockedStore || ! $subscription) {
                return [
                    'ok' => false,
                    'message' => 'ร้านของคุณไม่มีแพ็กเกจแบบชำระเงินที่ใช้งานอยู่ จึงไม่มีแพ็กเกจให้ยกเลิก',
                    'expires_at' => null,
                ];
            }

            $expiresAt = $lockedStore->subscription_expires_at
                ? Carbon::parse($lockedStore->subscription_expires_at)
                : null;

            if ($subscription->cancelled_at !== null) {
                return [
                    'ok' => true,
                    'message' => 'ยกเลิกการต่ออายุไว้แล้ว'.($expiresAt ? ' ร้านยังใช้แพ็กเกจนี้ได้ถึง '.$expiresAt->format('d/m/Y') : ''),
                    'expires_at' => $expiresAt,
                ];
            }

            $subscription->update([
                'cancelled_at' => now(),
                'cancellation_reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
                'auto_renew' => false,
            ]);

            // หมดอายุไปแล้ว (หรือไม่มีวันหมดอายุให้รอ) → ปรับกลับแพ็กเกจฟรีเลย ไม่ต้องรอรอบตรวจ
            if (! $expiresAt || $expiresAt->isPast()) {
                $this->downgradeLockedStore($lockedStore);

                return ['ok' => true, 'message' => 'ยกเลิกแพ็กเกจเรียบร้อยแล้ว', 'expires_at' => null];
            }

            return [
                'ok' => true,
                'message' => 'ยกเลิกการต่ออายุแล้ว ร้านยังใช้แพ็กเกจนี้ได้ถึง '.$expiresAt->format('d/m/Y').' จากนั้นจะกลับเป็นแพ็กเกจฟรี',
                'expires_at' => $expiresAt,
            ];
        });
    }

    /**
     * ปรับร้านที่แพ็กเกจเสียเงินหมดอายุแล้วกลับเป็นแพ็กเกจฟรี (รันจาก schedule · รันซ้ำได้)
     *
     * เดิมไม่มีอะไรตัดตอนหมดอายุ: ร้านยังได้อัตรา GP ของแพ็กเกจเสียเงินต่อไปเรื่อย ๆ
     * ขณะที่แผงผู้ขายถูกล็อก
     *
     * 🎁 (2026-12-23) ร้านทดลองใช้ (trial) ที่เปิดขายแล้วและเลย trial_ends_at โดยไม่จ่ายเงิน → กลับเป็นแพ็กเกจฟรีเหมือนกัน
     *    (หลังเดือนฟรีค่า GP ร้านต้องใช้อัตราของแพ็กเกจที่มีสิทธิ์จริง) · ร้านที่ยังรออนุมัติ/ปิดแล้วไม่แตะ
     *
     * @return int จำนวนร้านที่ถูกปรับ
     */
    public function expireDueStores(int $limit = 200): int
    {
        $limit = max(1, $limit);
        $ids = VendorStore::where('subscription_status', 'active')
            ->whereNotNull('subscription_expires_at')
            ->where('subscription_expires_at', '<=', now())
            ->orderBy('subscription_expires_at')
            ->limit($limit)
            ->pluck('id')
            ->merge(
                VendorStore::where('subscription_status', 'trial')
                    ->where('status', 'active')
                    ->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '<=', now())
                    ->orderBy('trial_ends_at')
                    ->limit($limit)
                    ->pluck('id')
            )
            ->unique();

        $changed = 0;
        foreach ($ids as $id) {
            try {
                $done = DB::transaction(function () use ($id) {
                    /** @var VendorStore|null $store */
                    $store = VendorStore::whereKey($id)->lockForUpdate()->first();

                    // เช็คซ้ำหลังล็อก: ร้านอาจเพิ่งต่ออายุ/จ่ายเงินระหว่างรอ
                    if (! $store || (! $this->paidPackageExpired($store) && ! $this->trialExpired($store))) {
                        return false;
                    }

                    $this->downgradeLockedStore($store);

                    return true;
                });
                $changed += $done ? 1 : 0;
            } catch (\Throwable $e) {
                Log::error('Vendor package expiry failed', ['store_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $changed;
    }

    /**
     * ถ้าร้านไม่จ่ายเงินเพิ่ม แพ็กเกจที่ใช้อยู่จะจบเมื่อไร (ครบทดลองใช้ / หมดรอบที่จ่ายไว้) — null = ไม่มีวันจบ
     *
     * ใช้บอกร้านล่วงหน้าว่าหลังจากนั้นจะเป็นแพ็กเกจฟรี จึงต้องอ่านช่องเดียวกับ expireDueStores ที่ปรับแพ็กเกจจริง
     */
    public function packageEndsAt(VendorStore $store): ?Carbon
    {
        $endsAt = match ($store->subscription_status) {
            'trial' => $store->trial_ends_at,
            'active' => $store->subscription_expires_at,
            default => null,
        };

        return $endsAt !== null ? Carbon::parse($endsAt) : null;
    }

    /**
     * แพ็กเกจเสียเงินของร้านหมดอายุแล้ว
     */
    private function paidPackageExpired(VendorStore $store): bool
    {
        return $store->subscription_status === 'active'
            && $store->subscription_expires_at !== null
            && ! Carbon::parse($store->subscription_expires_at)->isFuture();
    }

    /**
     * ร้านที่เปิดขายแล้วทดลองใช้แพ็กเกจครบกำหนดโดยยังไม่ได้จ่ายเงิน
     */
    private function trialExpired(VendorStore $store): bool
    {
        return $store->subscription_status === 'trial'
            && $store->status === 'active'
            && $store->trial_ends_at !== null
            && ! Carbon::parse($store->trial_ends_at)->isFuture();
    }

    /**
     * ปิดรอบแพ็กเกจเสียเงินของร้าน (ต้องล็อกแถวร้านมาก่อน): มีแพ็กเกจฟรี → กลับไปใช้แพ็กเกจฟรี
     * และอัตรา GP ของแพ็กเกจฟรี · ไม่มีแพ็กเกจฟรีให้ใช้ → ตั้งสถานะหมดอายุ (ร้านต้องเลือกแพ็กเกจใหม่)
     */
    private function downgradeLockedStore(VendorStore $store): void
    {
        $previousPackageId = $store->package_id;

        VendorSubscription::where('store_id', $store->id)
            ->where('status', 'active')
            ->update(['status' => 'expired', 'auto_renew' => false]);

        $free = $this->freeFallbackPackage();
        if ($free) {
            $store->update([
                'package_id' => $free->id,
                'subscription_status' => 'active',
                'subscription_started_at' => now(),
                'subscription_expires_at' => null,
                'trial_ends_at' => null,
                'commission_rate' => $free->commission_rate,
            ]);
        } else {
            $store->update(['subscription_status' => 'expired']);
        }

        Log::info('Vendor package expired, store moved off paid package', [
            'store_id' => $store->id,
            'from_package_id' => $previousPackageId,
            'to_package_id' => $free?->id,
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodFrom(Carbon $start, string $subscriptionType): array
    {
        $start = $start->copy();
        $end = $subscriptionType === 'yearly' ? $start->copy()->addYear() : $start->copy()->addMonth();

        return [$start, $end];
    }
}
