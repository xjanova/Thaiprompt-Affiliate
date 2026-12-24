<?php

namespace Tests\Feature\Pricing;

use App\Models\Product;
use App\Models\User;
use App\Services\Pricing\PricingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Depends;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ร้านทางการไม่มีค่า GP — การจำ id ผู้ขายของร้านทางการต้องไม่ทำให้ร้านคนอื่นได้ GP 0%
 */
class OfficialSellerLookupTest extends TestCase
{
    use BuildsShopFixtures;
    use RefreshDatabase;

    private function officialEmail(): string
    {
        return (string) config('shop.official_shop.seller_email', 'official-shop@thaiprompt.com');
    }

    public function test_the_official_seller_is_remembered_within_one_run(): int
    {
        $official = User::factory()->create(['email' => $this->officialEmail()]);
        $this->assertSame($official->id, Product::getOfficialSellerId());

        return $official->id;
    }

    /**
     * เทสต์ก่อนหน้าถูก rollback แล้วในโปรเซสเดียวกัน → id นั้นเป็นของสมาชิกคนอื่นได้ และต้องคิด GP ตามปกติ
     */
    #[Depends('test_the_official_seller_is_remembered_within_one_run')]
    public function test_a_remembered_id_does_not_outlive_the_application(int $oldOfficialId): void
    {
        $this->setGpRate(12);
        $member = User::factory()->create(['id' => $oldOfficialId]);

        $this->assertNull(Product::findOfficialSellerId());
        $this->assertSame(12.0, (new PricingEngine)->gpRateForProduct($this->makeProduct($member, null)->fresh()));
    }

    public function test_asking_who_is_official_never_creates_an_account(): void
    {
        $this->setGpRate(12);
        $product = $this->makeProduct(User::factory()->create(), null);
        $noSeller = (new Product)->forceFill(['seller_id' => null]);

        $this->assertSame(12.0, (new PricingEngine)->gpRateForProduct($product->fresh()));
        $this->assertFalse($product->isOfficialShopProduct());
        $this->assertFalse($noSeller->isOfficialShopProduct());
        $this->assertFalse(Product::officialShop()->whereKey($product->id)->exists());
        $this->assertTrue(Product::notOfficialShop()->whereKey($product->id)->exists());
        $this->assertDatabaseMissing('users', ['email' => $this->officialEmail()]);
    }

    public function test_official_products_have_no_gp_and_the_account_is_created_once(): void
    {
        $this->setGpRate(12);
        $id = Product::getOfficialSellerId();
        $this->assertSame($id, Product::getOfficialSellerId());
        $this->assertSame($id, Product::findOfficialSellerId());
        $this->assertSame(1, User::where('email', $this->officialEmail())->count());

        $product = $this->makeProduct(User::findOrFail($id), null);
        $this->assertSame(0.0, (new PricingEngine)->gpRateForProduct($product->fresh()));
        $this->assertTrue($product->fresh()->isOfficialShopProduct());
        $this->assertTrue(Product::officialShop()->whereKey($product->id)->exists());
        $this->assertFalse(Product::notOfficialShop()->whereKey($product->id)->exists());
    }
}
