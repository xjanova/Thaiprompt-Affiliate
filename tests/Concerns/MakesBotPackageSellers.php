<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;

/**
 * สร้างผู้ขายที่มีหรือไม่มีแพ็กเกจแชทบอท สำหรับเทสต์ด่าน bot.package
 */
trait MakesBotPackageSellers
{
    private function botPackage(bool $withBot = true): VendorPackage
    {
        $slug = 'p-'.uniqid();

        return VendorPackage::create([
            'package_name' => $slug, 'package_slug' => $slug, 'display_name' => $withBot ? 'พรีเมียมมีบอท' : 'พื้นฐาน',
            'price' => 990, 'commission_rate' => 5, 'allow_ai_bot' => $withBot, 'is_active' => true,
        ]);
    }

    private function sellerOn(?VendorPackage $package, array $store = []): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'seller', 'kyc_status' => 'approved'])->save();
        $this->openStore($user, $package, $store);

        return $user->fresh();
    }

    private function openStore(User $user, ?VendorPackage $package, array $store = []): VendorStore
    {
        $model = VendorStore::create(['user_id' => $user->id, 'store_name' => 'ร้านทดสอบ', 'store_slug' => 's-'.uniqid(), 'status' => 'active', 'is_active' => true]);
        $model->forceFill($store + ['package_id' => $package?->id, 'subscription_status' => 'active', 'subscription_expires_at' => now()->addMonth()])->save();

        return $model;
    }
}
