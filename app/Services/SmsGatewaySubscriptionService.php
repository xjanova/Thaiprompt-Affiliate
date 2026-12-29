<?php

namespace App\Services;

use App\Models\PremiumStore;
use App\Models\SmsCheckerDevice;
use App\Models\SmsGatewaySubscription;
use App\Models\User;
use App\Models\VendorStore;

/**
 * SMS Gateway Subscription Service
 *
 * เช็คสิทธิ์ใช้ SMS Payment Gateway (รับชำระเงินตรง) ของร้านค้าและจำนวนอุปกรณ์
 *
 * แพ็กเกจ SMS Gateway แยกขายถูกเลิกขายแล้ว (เจ้าของสั่ง 2026-12-29) จึงไม่มีทางสมัคร ทดลองใช้
 * หรือยกเลิกในระบบอีก สิทธิ์มาจากแพ็กเกจร้าน Enterprise, Premium Store หรือ Official Shop
 * ตาราง sms_gateway_subscriptions / sms_gateway_pricing ยังเก็บไว้
 */
class SmsGatewaySubscriptionService
{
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
            return false; // ไม่มีสิทธิ์ใช้
        }

        if ($maxDevices === -1) {
            return true; // ไม่จำกัดอุปกรณ์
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
