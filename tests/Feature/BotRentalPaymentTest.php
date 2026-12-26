<?php

namespace Tests\Feature;

use App\Models\AiBotProfile;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\BotRental;
use App\Models\OwnerEarning;
use App\Models\OwnerPayout;
use App\Models\RentalTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\RentalService;
use App\Support\ThaiBankCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    public function test_the_page_after_cancelling_says_it_worked(): void
    {
        $bot = $this->bot($this->sellerOn($this->botPackage()));
        $renter = $this->sellerOn($this->botPackage());
        $rental = $this->oldRental($bot, $renter);

        $this->actingAs($renter)->followingRedirects()
            ->post(route('my-rentals.cancel', $rental->id), ['reason' => 'เลิกใช้'])
            ->assertOk()->assertViewIs('my-rentals.index')->assertSee('ยกเลิกการเช่าสำเร็จ');
        $this->get(route('my-rentals.index'))->assertDontSee('ยกเลิกการเช่าสำเร็จ');
    }

    public function test_owner_has_nothing_to_withdraw_after_a_refused_rental(): void
    {
        $owner = $this->sellerOn($this->botPackage());
        $bot = $this->bot($owner);

        $this->actingAs($this->sellerOn($this->botPackage()))->post(route('marketplace.rent', $bot->id), [
            'rental_type' => 'monthly', 'payment_method' => 'credit_card', 'accept_terms' => '1',
        ]);

        $this->actingAs($owner)->from(route('owner-dashboard.payouts'))->post(route('owner-dashboard.request-payout'), [
            'request_key' => (string) Str::uuid(), 'amount' => 4000,
            'payout_method' => 'promptpay', 'account_number' => '0800000000', 'account_name' => 'ทดสอบ',
        ])->assertSessionHas('error');

        $this->assertNothingWasEarned();
        $this->assertSame(0, OwnerPayout::count());
    }

    /** รายได้ที่มีอยู่แล้วในฐานข้อมูล */
    private function earning(AiBotProfile $bot, float $net, array $attributes = []): OwnerEarning
    {
        return OwnerEarning::create($attributes + [
            'owner_id' => $bot->owner_id, 'bot_profile_id' => $bot->id,
            'gross_amount' => $net / 0.8, 'commission' => $net / 4, 'net_amount' => $net,
            'earning_date' => now(), 'earning_month' => now()->format('Y-m'), 'payout_status' => 'pending',
        ]);
    }

    private function askPayout(User $owner, array $input = [])
    {
        return $this->actingAs($owner)->from(route('owner-dashboard.earnings'))->post(route('owner-dashboard.request-payout'), $input + [
            'request_key' => (string) Str::uuid(), 'amount' => 1000,
            'payout_method' => 'bank_transfer', 'bank_name' => ThaiBankCodes::PAYOUT_BANKS['KBANK'],
            'account_number' => '012-3 45678-9', 'account_name' => 'สมหญิง ใจดี',
        ])->assertRedirect(route('owner-dashboard.earnings'));
    }

    private function balance(User $owner): array
    {
        return array_values(app(RentalService::class)->getOwnerBalance($owner));
    }

    public function test_payout_records_the_typed_amount_and_the_account(): void
    {
        $bot = $this->bot($owner = $this->sellerOn($this->botPackage()));
        $this->earning($this->bot($this->sellerOn($this->botPackage())), 9000);
        $this->earning($bot, 4000);
        $this->earning($bot, 250.55);

        // ยอดน้อยกว่ารายได้ก้อนเดียว และยอดที่คาบเกี่ยวหลายก้อน ได้เท่าที่พิมพ์พอดี
        $this->askPayout($owner, ['amount' => '100.25'])->assertSessionHas('success', 'ส่งคำขอถอนเงินสำเร็จ จำนวน 100.25 บาท');
        $this->assertEquals([4150.30, 100.25, 0], $this->balance($owner));
        $this->askPayout($owner, ['amount' => '4150.30', 'payout_method' => 'promptpay', 'account_number' => '081-234-5678'])
            ->assertSessionHas('success', 'ส่งคำขอถอนเงินสำเร็จ จำนวน 4,150.30 บาท');
        $this->assertEquals([0, 4250.55, 0], $this->balance($owner));

        $fields = ['owner_id', 'amount', 'status', 'payout_method', 'bank_name', 'account_number', 'account_name'];
        $this->assertSame([
            [$owner->id, '100.25', 'processing', 'bank_transfer', 'ธนาคารกสิกรไทย', '0123456789', 'สมหญิง ใจดี'],
            // พร้อมเพย์ไม่เก็บชื่อธนาคารแม้ฟอร์มส่งมา
            [$owner->id, '4150.30', 'processing', 'promptpay', null, '0812345678', 'สมหญิง ใจดี'],
        ], OwnerPayout::orderBy('id')->get()->map(fn ($payout) => array_values($payout->only($fields)))->all());

        $this->get(route('owner-dashboard.payouts'))->assertOk()->assertSee('฿4,150.30')
            ->assertSee('ธนาคารกสิกรไทย •••• 6789')->assertSee('พร้อมเพย์ •••• 5678')->assertDontSee('0123456789');
        $this->get(route('owner-dashboard.payouts', ['status' => 'paid']))->assertOk()->assertSee('ยังไม่มีคำขอถอนเงิน');
        $this->get(route('owner-dashboard.earnings'))->assertOk()->assertDontSee('ส่งคำขอ');
    }

    public function test_payout_above_the_balance_or_below_the_minimum_is_refused(): void
    {
        $bot = $this->bot($owner = $this->sellerOn($this->botPackage()));
        $this->earning($bot, 150.3399); // เศษที่ไม่ถึงสตางค์ถอนไม่ได้
        $this->earning($bot, 5000, ['payout_status' => 'cancelled']);
        $this->assertEquals([150.33, 0, 0], $this->balance($owner));

        foreach (['150.34', '5000'] as $amount) {
            $this->askPayout($owner, ['amount' => $amount])->assertSessionHas('error', 'จำนวนเงินที่ขอถอนมากกว่ายอดที่ถอนได้')->assertSessionMissing('success');
        }
        foreach (['99.99' => 'ยอดถอนขั้นต่ำ 100 บาท', '-500' => 'ยอดถอนขั้นต่ำ 100 บาท', '100.005' => null, '1e3' => null, '' => null, 'ร้อย' => null] as $amount => $message) {
            $this->askPayout($owner, ['amount' => $amount])
                ->assertSessionHasErrors(['amount' => $message ?? 'กรุณากรอกจำนวนเงินเป็นตัวเลข ทศนิยมไม่เกิน 2 ตำแหน่ง']);
        }
        $this->assertSame(0, OwnerPayout::count());

        $this->askPayout($owner, ['amount' => '150.33'])->assertSessionHas('success');
        $this->assertEquals([0, 150.33, 0], $this->balance($owner));
    }

    public function test_payout_needs_a_complete_account(): void
    {
        $this->earning($this->bot($owner = $this->sellerOn($this->botPackage())), 4000);

        foreach ([
            ['bank_name', ['bank_name' => ''], 'กรุณาเลือกธนาคาร'],
            ['bank_name', ['bank_name' => 'ธนาคารสมมติ'], 'กรุณาเลือกธนาคาร'],
            ['account_number', ['account_number' => ''], 'กรุณากรอกเลขที่บัญชีหรือพร้อมเพย์'],
            ['account_number', ['account_number' => 'บัญชีแม่'], 'เลขที่บัญชีหรือพร้อมเพย์ต้องเป็นตัวเลข (ใส่ขีดหรือเว้นวรรคได้)'],
            ['account_name', ['account_name' => ' '], 'กรุณากรอกชื่อบัญชี'],
            ['payout_method', ['payout_method' => 'cash'], 'กรุณาเลือกวิธีการจ่าย'],
            ['request_key', ['request_key' => ''], 'กรุณาโหลดหน้านี้ใหม่แล้วส่งคำขออีกครั้ง'],
        ] as [$field, $input, $message]) {
            $this->askPayout($owner, $input)->assertSessionHasErrors([$field => $message]);
        }
        $this->assertSame(0, OwnerPayout::count());
    }

    public function test_sending_the_same_form_twice_makes_one_request(): void
    {
        $this->earning($this->bot($owner = $this->sellerOn($this->botPackage())), 4000);
        $other = $this->sellerOn($this->botPackage());
        $this->earning($this->bot($other), 4000);
        $key = (string) Str::uuid();
        $locked = [];
        $outside = DB::transactionLevel();
        DB::listen(function ($query) use (&$locked) {
            if (str_contains($query->sql, 'for update')) {
                $locked[] = [str_contains($query->sql, 'from `users`'), DB::transactionLevel()];
            }
        });

        $this->askPayout($owner, ['request_key' => $key])->assertSessionHas('success', 'ส่งคำขอถอนเงินสำเร็จ จำนวน 1,000.00 บาท');
        $this->askPayout($owner, ['request_key' => $key, 'amount' => 2000])->assertSessionHas('success', 'คำขอนี้ส่งไปแล้ว จำนวน 1,000.00 บาท');
        $this->assertEquals([3000, 1000, 0], $this->balance($owner));
        // ทุกคำขอล็อกแถวเจ้าของใน transaction ของตัวเองก่อนอ่านยอด
        $this->assertSame([[true, $outside + 1], [true, $outside + 1]], $locked);

        // รหัสของคนหนึ่งไม่กระทบอีกคน และฟอร์มใหม่ขอเพิ่มได้จนครบยอด
        $this->askPayout($other, ['request_key' => $key])->assertSessionHas('success', 'ส่งคำขอถอนเงินสำเร็จ จำนวน 1,000.00 บาท');
        $this->askPayout($owner, ['amount' => 3000])->assertSessionHas('success', 'ส่งคำขอถอนเงินสำเร็จ จำนวน 3,000.00 บาท');
        $this->askPayout($owner, ['amount' => 100])->assertSessionHas('error');
        $this->assertSame(3, OwnerPayout::count());
    }

    public function test_owner_dashboard_totals_and_links(): void
    {
        $bot = $this->bot($owner = $this->sellerOn($this->botPackage()));
        $this->earning($bot, 5000);
        $this->earning($bot, 500, ['earning_month' => now()->startOfMonth()->subMonth()->format('Y-m')]);
        foreach (['processing' => 800, 'paid' => 3000, 'cancelled' => 700] as $status => $amount) {
            OwnerPayout::create([
                'owner_id' => $owner->id, 'request_key' => (string) Str::uuid(), 'amount' => $amount, 'status' => $status,
                'payout_method' => 'promptpay', 'account_number' => '0812345678', 'account_name' => 'สมหญิง ใจดี',
            ]);
        }

        // คำขอที่ยกเลิกคืนยอดให้
        $this->assertEquals([1700, 800, 3000], $this->balance($owner));
        $service = app(RentalService::class);
        $this->assertEquals(5500, $service->getOwnerEarningsSummary($owner)['total_net']);
        $this->assertEquals([6250, 1250, 5000, 20], array_values($service->getOwnerEarningsSummary($owner, now()->format('Y-m'))));

        $page = $this->actingAs($owner)->get(route('owner-dashboard.index'))->assertOk()
            ->assertSee('฿1,700.00')->assertSee('฿3,000.00')->assertDontSee('/admin/ai-bots', false);
        $this->get(route('owner-dashboard.payouts'))->assertOk()->assertSeeInOrder(['#', 'ยกเลิก', '#', 'จ่ายแล้ว', '#', 'กำลังดำเนินการ']);
        $this->get(route('owner-dashboard.earnings'))->assertOk()->assertSee('฿1,700.00');
        foreach (['chatbot.index', 'chatbot.create'] as $route) {
            $page->assertSee('href="'.route($route).'"', false);
            $this->get(route($route))->assertOk();
        }
    }
}
