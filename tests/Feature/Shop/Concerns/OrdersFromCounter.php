<?php

namespace Tests\Feature\Shop\Concerns;

use App\Models\User;
use App\Services\Shop\ShopCartService;
use App\Services\Shop\ShopCheckoutService;

/**
 * เทสต์ระบบไรเดอร์ของร้าน e-commerce: ตั้งแต่ 2026-12-30 สั่งส่งด้วยไรเดอร์ได้จากเครื่อง POS เท่านั้น
 * (เว็บและแอปใช้ "ส่งของด่วน") — เรียก orderFromCounter() แล้วตะกร้า/ชำระเงินทำงานแบบเดียวกับที่ PosDeliveryRequestService เรียก
 */
trait OrdersFromCounter
{
    protected function orderFromCounter(): void
    {
        $this->app->bind(ShopCartService::class, fn ($app) => $app->build(CounterCart::class));
        $this->app->bind(ShopCheckoutService::class, fn ($app) => $app->build(CounterCheckout::class));
    }
}

class CounterCart extends ShopCartService
{
    public function quote(User $user, array $opts = []): array
    {
        return parent::quote($user, ['pos' => true] + $opts);
    }
}

class CounterCheckout extends ShopCheckoutService
{
    public function checkout(User $user, array $input, ?string $idempotencyKey = null, ?callable $lineSource = null): array
    {
        return parent::checkout($user, ['source' => 'pos'] + $input, $idempotencyKey, $lineSource);
    }
}
