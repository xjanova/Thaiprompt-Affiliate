<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\BotRental;
use App\Models\OwnerEarning;
use App\Models\RentalTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\RentalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBotPackageSellers;
use Tests\TestCase;

/**
 * 💸 กติกาการเงินของการเช่าบอท: สิทธิ์เช่าและรายได้เกิดได้หลังรับเงินจริงเท่านั้น
 *
 * ตอนนี้เจ้าของสั่งปิดการเช่าไว้ก่อน (2026-12-25) ทุกทางเข้าจึงต้องตอบว่ายังไม่เปิดให้เช่า
 */
class BotRentalPaymentTest extends TestCase
{
    use MakesBotPackageSellers, RefreshDatabase;

    private function bot(User $owner, array $attributes = []): AiBotProfile
    {
        $provider = AiProvider::firstOrCreate(['name' => 'openai'], [
            'display_name' => 'OpenAI', 'api_endpoint' => 'https://api.openai.com/v1', 'is_active' => true,
        ]);
        $model = AiModel::firstOrCreate(['model_identifier' => 'gpt-4o-mini'], [
            'provider_id' => $provider->id, 'display_name' => 'GPT-4o mini', 'is_active' => true,
        ]);

        return AiBotProfile::create($attributes + [
            'owner_id' => $owner->id, 'provider_id' => $provider->id, 'model_id' => $model->id,
            'name' => 'บอทร้านกาแฟ', 'description' => 'ตอบเมนูและเวลาเปิดร้าน',
            'is_active' => true, 'is_public' => true, 'is_rentable' => true,
            'rental_price_per_month' => 5000, 'rental_price_per_message' => 2,
        ]);
    }

    /** การเช่าที่มีอยู่แล้วในฐานข้อมูล */
    private function oldRental(AiBotProfile $bot, User $renter, string $type = 'monthly', array $attributes = []): BotRental
    {
        return BotRental::create($attributes + [
            'bot_profile_id' => $bot->id, 'renter_id' => $renter->id, 'rental_type' => $type,
            'price' => $type === 'monthly' ? 5000 : 2, 'commission_rate' => 20,
            'start_date' => now()->subDays(5), 'end_date' => $type === 'monthly' ? now()->addDays(25) : null,
            'status' => 'active', 'auto_renew' => false,
        ]);
    }

    /** ผู้เช่าที่ไม่มีเงิน และผู้เช่าที่มีเงินพอ ต้องได้คำตอบเดียวกัน */
    private function renters(): array
    {
        $rich = $this->sellerOn($this->botPackage());
        Wallet::updateOrCreate(['user_id' => $rich->id], ['currency' => 'THB', 'balance' => 100000, 'status' => 'active']);

        return [$this->sellerOn($this->botPackage()), $rich];
    }

    private function assertNothingWasEarned(): void
    {
        $this->assertSame(0, OwnerEarning::count(), 'รายได้ต้องเกิดหลังรับเงินเท่านั้น');
        $this->assertSame(0, RentalTransaction::where('status', 'completed')->count(), 'รายการสำเร็จต้องเกิดหลังรับเงินเท่านั้น');
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_web_rent_is_closed_and_says_so(): void
    {
        $bot = $this->bot($this->sellerOn($this->botPackage()));
        $page = route('marketplace.show', $bot->id);

        foreach ($this->renters() as $renter) {
            foreach (['monthly', 'per_message'] as $type) {
                foreach (['wallet', 'credit_card'] as $method) {
                    // ส่งซ้ำสองครั้ง = กดเบิ้ล
                    foreach ([1, 2] as $click) {
                        $this->actingAs($renter)->from($page)
                            ->post(route('marketplace.rent', $bot->id), ['rental_type' => $type, 'payment_method' => $method, 'accept_terms' => '1'])
                            ->assertRedirect($page)
                            ->assertSessionHas('error', RentalService::CLOSED_MESSAGE);
                    }
                }
            }
            $this->get($page)->assertOk()->assertSee(RentalService::CLOSED_MESSAGE);
        }

        $this->assertSame(0, BotRental::count(), 'สิทธิ์เช่าต้องเกิดหลังรับเงินเท่านั้น');
        $this->assertNothingWasEarned();
        $this->assertEquals(100000, Wallet::max('balance'));
    }

    public function test_bot_page_shows_the_price_without_a_rent_button(): void
    {
        $bot = $this->bot($this->sellerOn($this->botPackage()));
        $renter = $this->sellerOn($this->botPackage());

        $this->actingAs($renter)->get(route('marketplace.show', $bot->id))->assertOk()
            ->assertSee('฿5,000.00')->assertSee('ยังไม่เปิดให้เช่า')
            ->assertDontSee(route('marketplace.rent', $bot->id), false);
        $this->get(route('chatbot.marketplace.index'))->assertOk()->assertSee('ยังไม่เปิดให้เช่า');
        $this->get(route('my-rentals.index'))->assertOk()->assertSee('ตอนนี้ยังไม่เปิดให้เช่าบอท');
    }

    public function test_api_rent_is_closed_and_says_so(): void
    {
        $bot = $this->bot($this->sellerOn($this->botPackage()));

        foreach ($this->renters() as $renter) {
            Sanctum::actingAs($renter);
            foreach ([['rental_type' => 'monthly', 'months' => 12], ['rental_type' => 'per_message'], []] as $body) {
                foreach ([1, 2] as $click) {
                    $this->postJson(route('api.chatbot.marketplace.rent', $bot->id), $body)
                        ->assertForbidden()
                        ->assertExactJson(['success' => false, 'code' => 'BOT_RENTAL_CLOSED', 'message' => RentalService::CLOSED_MESSAGE]);
                }
            }
        }

        $this->assertSame(0, BotRental::count(), 'สิทธิ์เช่าต้องเกิดหลังรับเงินเท่านั้น');
        $this->assertNothingWasEarned();
        $this->assertEquals(100000, Wallet::max('balance'));
    }

    public function test_renewing_is_closed_and_the_end_date_stays(): void
    {
        $bot = $this->bot($this->sellerOn($this->botPackage()));
        $renter = $this->sellerOn($this->botPackage());
        $rental = $this->oldRental($bot, $renter);
        $expired = $this->oldRental($bot, $renter, 'monthly', ['status' => 'expired', 'end_date' => now()->subDay()]);
        $before = [$rental->fresh()->toArray(), $expired->fresh()->toArray()];
        Sanctum::actingAs($renter);

        foreach ([$rental, $expired] as $row) {
            $this->postJson(route('api.chatbot.marketplace.renew-rental', $row->id), ['months' => 12])
                ->assertForbidden()->assertJson(['code' => 'BOT_RENTAL_CLOSED', 'message' => RentalService::CLOSED_MESSAGE]);
        }

        $this->assertSame($before, [$rental->fresh()->toArray(), $expired->fresh()->toArray()]);
        $this->assertNothingWasEarned();
    }

    public function test_auto_renew_can_only_be_switched_off(): void
    {
        $bot = $this->bot($this->sellerOn($this->botPackage()));
        $renter = $this->sellerOn($this->botPackage());
        $rental = $this->oldRental($bot, $renter, 'monthly', ['auto_renew' => true]);
        $toggle = route('my-rentals.toggle-auto-renew', $rental->id);

        foreach (['my-rentals.index' => [], 'my-rentals.show' => $rental->id] as $page => $id) {
            $this->actingAs($renter)->get(route($page, $id))->assertOk()->assertSee($toggle, false);
        }
        $this->post($toggle)->assertSessionHas('success', 'ปิดการต่ออายุอัตโนมัติแล้ว');
        $this->assertFalse($rental->fresh()->auto_renew);

        $this->post($toggle)->assertSessionHas('error', RentalService::CLOSED_MESSAGE);
        $this->assertFalse($rental->fresh()->auto_renew);
        foreach (['my-rentals.index' => [], 'my-rentals.show' => $rental->id] as $page => $id) {
            $this->get(route($page, $id))->assertOk()->assertDontSee($toggle, false);
        }
    }

    public function test_cancelling_still_works_and_moves_no_money(): void
    {
        $bot = $this->bot($this->sellerOn($this->botPackage()));
        $renter = $this->sellerOn($this->botPackage());
        $web = $this->oldRental($bot, $renter);
        $api = $this->oldRental($bot, $renter, 'per_message');

        $this->actingAs($renter)->post(route('my-rentals.cancel', $web->id), ['reason' => 'เลิกใช้'])
            ->assertRedirect(route('my-rentals.index'))->assertSessionHas('success');
        $this->post(route('my-rentals.cancel', $web->id))->assertSessionHas('error');
        $this->get(route('my-rentals.show', $web->id))->assertOk()->assertDontSee('เช่าอีกครั้ง');

        Sanctum::actingAs($renter);
        $this->postJson(route('api.chatbot.marketplace.cancel-rental', $api->id))->assertOk()->assertJson(['success' => true]);

        $this->assertSame(['cancelled', 'cancelled'], [$web->fresh()->status, $api->fresh()->status]);
        $this->assertNothingWasEarned();
    }

    public function test_owner_has_nothing_to_withdraw_after_a_refused_rental(): void
    {
        $owner = $this->sellerOn($this->botPackage());
        $bot = $this->bot($owner);

        $this->actingAs($this->sellerOn($this->botPackage()))->post(route('marketplace.rent', $bot->id), [
            'rental_type' => 'monthly', 'payment_method' => 'credit_card', 'accept_terms' => '1',
        ]);

        $this->actingAs($owner)->from(route('owner-dashboard.payouts'))->post(route('owner-dashboard.request-payout'), [
            'payout_method' => 'promptpay', 'account_number' => '0800000000', 'account_name' => 'ทดสอบ', 'amount' => 4000,
        ])->assertSessionHas('error');

        $this->assertNothingWasEarned();
    }
}
