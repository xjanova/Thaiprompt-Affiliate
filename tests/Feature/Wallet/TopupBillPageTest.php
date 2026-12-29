<?php

namespace Tests\Feature\Wallet;

use App\Models\FortuneTellingSetting;
use App\Models\PaymentBankAccount;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletSlipAutoApprover;
use App\Support\Wallet\TopupSlips;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 💸 หน้าบิลเติมเงินแบบโอนธนาคาร (2026-12-26)
 *
 * เดิมตัวเลขใหญ่สุดคือยอดเข้ากระเป๋า ลูกค้าจึงโอนไม่มีเศษสตางค์ แล้วโอนซ้ำอีกรอบ
 * และแนบสลิปใบที่สองไม่ได้ ต้องสร้างบิลใหม่
 *
 * - ยอดที่ต้องโอนใหญ่สุด + ปุ่มคัดลอก · สลิปเพิ่มได้ในบิลเดิม สูงสุด 5 ใบ · ไฟล์ซ้ำ/บิลปิด/บิลคนอื่นแนบไม่ได้
 * - ผลตรวจลงใบที่ตรวจจริง · เติมเงินครั้งเดียว · ใบที่เหลือโผล่ในแท็บโอนเกินยอดของแอดมิน
 * - แอดมินเห็นครบทุกใบ และอนุมัติ/ปฏิเสธไม่ได้ถ้าลูกค้าเพิ่งแนบใบใหม่ที่ยังไม่ได้ดู
 * - หน้าฝากเงินเตือนบิลที่ค้าง ไม่ให้สร้างใหม่แล้วโอนซ้ำ
 *
 * @group wallet
 */
class TopupBillPageTest extends TestCase
{
    use RefreshDatabase;

    private const REF = '015355123456BTF09876';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Cache::flush();
        FortuneTellingSetting::clearSettingsCache();
        // รูปทดสอบไม่มี QR จริง — ปิดด่านถอด QR เอง ให้ผลมาจาก SlipOK (ปลอม) อย่างเดียว
        config(['smschecker.local_qr_precheck' => false]);
        // ห้ามยิงออกเน็ตจริง — ไม่ fake ตรงนี้ เพราะ Http::fake ตัวแรกที่ match ชนะเสมอ
        // (ถ้า fake 500 ไว้ที่นี่ slipOk() ในแต่ละเทสต์จะไม่มีผล) · เทสต์ที่ไม่ได้เรียก slipOk() = SlipOK ล้ม → รอแอดมิน
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        FortuneTellingSetting::clearSettingsCache();

        parent::tearDown();
    }

    // ───────────────────────────── helpers ─────────────────────────────

    private function setting(string $key, bool $on): void
    {
        WalletSetting::updateOrCreate(
            ['key' => $key],
            ['group' => 'payment_methods', 'value' => $on ? '1' : '0', 'type' => 'boolean', 'label' => $key, 'is_active' => true]
        );
        Cache::forget('wallet_settings');
    }

    private function companyAccount(): PaymentBankAccount
    {
        return PaymentBankAccount::create([
            'bank_code' => 'KBANK',
            'bank_name' => 'ธนาคารกสิกรไทย',
            'account_number' => '123-4-55514-6',
            'account_name' => 'บริษัท เอ็กแมน เอนเตอร์ไพรส์ จำกัด',
            'promptpay_id' => '0812345678',
            'promptpay_type' => 'phone',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    private function enableSlipOk(): void
    {
        $settings = FortuneTellingSetting::getSettings();
        $settings->enable_slipok_verify = true;
        $settings->slipok_branch_id = 'test-branch';
        $settings->slipok_api_key = 'test-key';
        $settings->slipok_use_log = true;
        $settings->save();
        FortuneTellingSetting::clearSettingsCache();
    }

    /** เปิดทุกอย่างที่ต้องใช้: โอนธนาคาร + บัญชีบริษัท + SlipOK + อนุมัติอัตโนมัติ */
    private function ready(): void
    {
        $this->setting('bank_transfer_enabled', true);
        $this->setting('topup_auto_approve_slip', true);
        $this->companyAccount();
        $this->enableSlipOk();
    }

    private function slipOk(array $data = [], bool $success = true, ?int $code = null): void
    {
        $body = [
            'success' => $success,
            'message' => $success ? '✅' : 'error',
            'data' => array_merge([
                'success' => $success,
                'transRef' => self::REF,
                'amount' => 500.00,
                'sendingBank' => '014',
                'receivingBank' => '004',
                'transTimestamp' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
                'sender' => ['displayName' => 'นาย ทดสอบ ผู้โอน'],
                'receiver' => ['displayName' => 'บจก. เอ็กแมน เอนเตอร์', 'account' => ['value' => 'xxx-x-x5514-x']],
            ], $data),
        ];
        if ($code !== null) {
            $body['code'] = $code;
        }

        Http::fake(['api.slipok.com/*' => Http::response($body, 200)]);
    }

    /** แอดมินที่มีสิทธิ์ approve_withdrawals (super admin มีทุกสิทธิ์) */
    private function superAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin->fresh();
    }

    private function member(float $balance = 0): array
    {
        $user = User::factory()->create(['role' => 'user']);
        $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => $balance, 'status' => 'active']);

        return [$user, $wallet];
    }

    private function slipFile(): UploadedFile
    {
        $file = UploadedFile::fake()->image('slip.jpg', 400, 600);
        file_put_contents($file->getRealPath(), file_get_contents($file->getRealPath()).Str::random(16));

        return $file;
    }

    /** เปิดบิลโอนธนาคารผ่านหน้าฝากเงินจริง (ยอดมีเศษสตางค์) */
    private function bankBill(User $user, float $amount = 100): PaymentTransaction
    {
        $this->actingAs($user)->post(route('user.wallet.deposit.bank-bill'), ['amount' => $amount])->assertRedirect();

        return PaymentTransaction::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    private function attach(User $user, PaymentTransaction $bill, ?UploadedFile $slip = null)
    {
        return $this->actingAs($user)->post(route('user.wallet.topup.slip', $bill->transaction_id), ['slip' => $slip ?? $this->slipFile()]);
    }

    private function statusPage(User $user, PaymentTransaction $bill)
    {
        return $this->withoutVite()->actingAs($user)->get(route('user.wallet.topup.status', $bill->transaction_id))->assertOk();
    }

    // ───────────────────────────── หน้าบิล ─────────────────────────────

    public function test_the_amount_to_transfer_is_the_headline_with_a_copy_button(): void
    {
        $this->ready();
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        $pay = number_format((float) $bill->amount, 2);
        $this->assertNotSame('100.00', $pay);

        $this->statusPage($user, $bill)
            ->assertSeeInOrder(['ยอดที่ต้องโอน', '฿'.$pay, 'คัดลอกยอด', '฿100.00', 'ไม่เข้ากระเป๋า', '123-4-55514-6', 'รายละเอียดรายการ'])
            ->assertSee('<b class="nvm-foil nvm-num">฿'.$pay.'</b>', false)
            ->assertSee('ไม่ต้องโอนใหม่')
            ->assertDontSee('ยอดเข้ากระเป๋า');
    }

    /** 🐛 (2026-12-29) รูป QR ที่แอดมินอัปโหลดเป็นโปสเตอร์แนวตั้ง แต่ถูกล็อก 232x232 จนแบน และไม่บอกยอดตรงที่สแกน */
    public function test_an_uploaded_qr_poster_keeps_its_shape_and_says_the_amount_to_type(): void
    {
        $this->ready();
        PaymentBankAccount::query()->update(['promptpay_id' => null, 'promptpay_type' => null, 'qr_image' => 'payment-qr/poster.jpg']);
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        $pay = number_format((float) $bill->amount, 2, '.', '');

        $html = $this->statusPage($user, $bill)
            ->assertSee('QR นี้ไม่ได้ใส่ยอดไว้')
            ->assertSee('<b class="nvm-num">'.$pay.'</b> บาท ให้ตรงทุกสตางค์', false)
            ->assertSee('บันทึกรูป QR')
            ->assertSee('member/pay-qr.js', false)
            ->getContent();

        $this->assertSame(1, preg_match('/<img src="[^"]*payment-qr\/poster\.jpg"[^>]*>/', $html, $img));
        $this->assertDoesNotMatchRegularExpression('/\s(width|height)=/', $img[0], 'ห้ามล็อกขนาด รูปต้องสูงตามสัดส่วนจริง');
        $this->assertStringContainsString('nvm-qr__box--photo', $html);
    }

    public function test_a_promptpay_qr_says_the_amount_is_already_inside(): void
    {
        $this->ready();
        [$user] = $this->member();
        $bill = $this->bankBill($user);

        $this->statusPage($user, $bill)
            ->assertSee('อยู่ใน QR แล้ว')
            ->assertSee('บันทึกรูป QR')
            ->assertDontSee('QR นี้ไม่ได้ใส่ยอดไว้')
            ->assertDontSee('nvm-qr__box--photo', false);
    }

    public function test_an_account_without_any_qr_shows_no_qr_block(): void
    {
        $this->ready();
        PaymentBankAccount::query()->update(['promptpay_id' => null, 'promptpay_type' => null, 'qr_image' => null]);
        [$user] = $this->member();

        $this->statusPage($user, $this->bankBill($user))
            ->assertSee('123-4-55514-6')
            ->assertDontSee('บันทึกรูป QR')
            ->assertDontSee('member/pay-qr.js', false);
    }

    public function test_an_expired_bill_asks_for_the_slip_instead_of_another_transfer(): void
    {
        $this->ready();
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        $bill->update(['expired_at' => now()->subMinute()]);

        $this->statusPage($user, $bill)
            ->assertSee('รายการหมดอายุ')
            ->assertSee('ไม่ต้องโอนซ้ำ')
            ->assertSee(route('user.wallet.topup.slip', $bill->transaction_id), false)
            ->assertDontSee('123-4-55514-6')
            ->assertDontSee('คัดลอกยอด')
            ->assertDontSee('กลับมาเปิดต่อจากหน้าฝากเงิน');
    }

    public function test_more_slips_can_be_added_to_the_same_bill(): void
    {
        $this->ready();
        $this->slipOk([], false, 1007); // อ่าน QR ไม่ได้ → รอแอดมิน
        [$user, $wallet] = $this->member();
        $bill = $this->bankBill($user);

        $this->attach($user, $bill)->assertSessionHas('success', 'ได้รับสลิปแล้ว ระบบกำลังตรวจสอบ');
        $this->statusPage($user, $bill)->assertSee('รอแอดมินตรวจสลิป')->assertSee('ไม่ต้องโอนซ้ำ')->assertSee('สลิปที่แนบแล้ว 1 ใบ')->assertSee('แนบสลิปเพิ่ม');

        $this->attach($user, $bill)->assertSessionHas('success', 'ได้รับสลิปใบที่ 2 แล้ว ระบบกำลังตรวจสอบ');
        $bill->refresh();
        $slips = TopupSlips::all($bill->metadata);
        $this->assertCount(2, $slips);
        $this->assertSame(['review', 'review'], array_map(fn ($s) => $s['check']['decision'], $slips));
        foreach ($slips as $slip) {
            Storage::disk('local')->assertExists($slip['path']);
        }
        $this->statusPage($user, $bill)->assertSee('สลิปที่แนบแล้ว 2 ใบ');
        $this->assertSame(1, PaymentTransaction::count());
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
    }

    public function test_the_same_file_is_refused_on_any_bill_even_when_it_is_an_earlier_slip(): void
    {
        $this->ready();
        $this->slipOk([], false, 1007);
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        $first = $this->slipFile();
        $bytes = file_get_contents($first->getRealPath());
        $again = fn () => tap(UploadedFile::fake()->image('again.jpg'), fn ($f) => file_put_contents($f->getRealPath(), $bytes));

        $this->attach($user, $bill, $first)->assertSessionHas('success');
        $this->attach($user, $bill)->assertSessionHas('success');
        $files = count(Storage::disk('local')->allFiles('bank-transfer-slips'));

        $this->attach($user, $bill, $again())->assertSessionHas('error', fn ($m) => str_contains($m, 'แนบสลิปใบนี้ในรายการนี้ไปแล้ว'));
        [$other] = $this->member();
        $otherBill = $this->bankBill($other, 200);
        $this->attach($other, $otherBill, $again())->assertSessionHas('error', fn ($m) => str_contains($m, 'สลิปนี้ถูกส่งไปแล้ว'));

        $this->assertCount(2, TopupSlips::all($bill->fresh()->metadata));
        $this->assertSame('bank_transfer', $otherBill->fresh()->payment_method);
        $this->assertCount($files, Storage::disk('local')->allFiles('bank-transfer-slips'), 'ไฟล์ที่ถูกปฏิเสธต้องไม่ค้าง');
    }

    public function test_a_bill_takes_five_slips_at_most(): void
    {
        $this->ready();
        Bus::fake();
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        foreach (range(1, TopupSlips::MAX) as $i) {
            $this->attach($user, $bill)->assertSessionHas('success');
        }

        $this->attach($user, $bill)->assertSessionHas('error', fn ($m) => str_contains($m, 'ครบ 5 ใบ'));
        $this->assertCount(TopupSlips::MAX, TopupSlips::all($bill->fresh()->metadata));
        $this->statusPage($user, $bill)->assertSee('แนบครบ 5 ใบแล้ว')->assertDontSee('id="ts-slip"', false);
    }

    public function test_closed_bills_and_other_members_cannot_attach(): void
    {
        $this->ready();
        Bus::fake();
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        [$other] = $this->member();
        $this->attach($other, $bill)->assertNotFound();

        $bill->update(['status' => 'failed']);
        $this->attach($user, $bill)->assertSessionHas('error', fn ($m) => str_contains($m, 'ปิดไปแล้ว'));
        $bill->update(['status' => 'completed']);
        $this->attach($user, $bill)->assertSessionHas('error', fn ($m) => str_contains($m, 'เงินเข้ากระเป๋าแล้ว'));
        $this->assertSame([], TopupSlips::all($bill->fresh()->metadata));
        $this->assertSame([], Storage::disk('local')->allFiles('bank-transfer-slips'));
    }

    // ───────────────────────────── ตรวจและเติมเงิน ─────────────────────────────

    public function test_a_second_slip_that_passes_credits_once_and_flags_the_first(): void
    {
        $this->ready();
        [$user, $wallet] = $this->member();
        $bill = $this->bankBill($user);
        $pay = (float) $bill->amount;
        Bus::fake();
        $this->attach($user, $bill);
        $this->attach($user, $bill);
        $this->slipOk(['amount' => $pay]);

        $result = app(WalletSlipAutoApprover::class)->check($bill->fresh());
        $this->assertSame(WalletSlipAutoApprover::APPROVED, $result['decision']);
        // ใบแรกตรวจไล่หลัง: บิลจบแล้ว ห้ามเติมซ้ำ
        app(WalletSlipAutoApprover::class)->check($bill->fresh(), 'admin', $this->superAdmin(), 1);

        $this->assertEquals(100.0, (float) $wallet->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('wallet_id', $wallet->id)->where('type', 'deposit')->count());
        $this->assertSame(1, data_get($bill->fresh()->metadata, 'overpay.other_slips'));

        $this->statusPage($user, $bill)->assertDontSee('ยอดยังไม่เข้า?')->assertSee('ยังมีสลิปอีก 1 ใบ')->assertSee('฿100<span>.00</span>', false);
        $this->withoutVite()->actingAs($this->superAdmin())->get(route('admin.wallet-topup-slips.index', ['tab' => 'overpaid']))
            ->assertOk()->assertSee($bill->transaction_id)->assertSee('สลิปอีก 1 ใบยังไม่ได้จัดการ');
    }

    // ───────────────────────────── แอดมิน ─────────────────────────────

    public function test_the_admin_sees_every_slip_and_can_recheck_one(): void
    {
        $this->ready();
        $this->slipOk([], false, 1007);
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        $this->attach($user, $bill);
        $this->attach($user, $bill);
        $admin = $this->superAdmin();

        $this->withoutVite()->actingAs($admin)->get(route('admin.wallet-topup-slips.index'))->assertOk()
            ->assertSee('แนบสลิป 2 ใบ')->assertSee('สลิปใบที่ 1 จาก 2')->assertSee('สลิปใบที่ 2 จาก 2')
            ->assertSee(route('admin.wallet-topup-slips.slip', [$bill->id, 1]), false)
            ->assertSee('name="slips_seen" value="2"', false);
        foreach ([1, 2] as $no) {
            $this->get(route('admin.wallet-topup-slips.slip', [$bill->id, $no]))->assertOk();
        }
        $this->get(route('admin.wallet-topup-slips.slip', $bill->id))->assertOk();
        $this->get(route('admin.wallet-topup-slips.slip', [$bill->id, 3]))->assertNotFound();
        $this->get(route('admin.wallet-topup-slips.slip', [$bill->id, 0]))->assertNotFound();
        $this->post(route('admin.wallet-topup-slips.recheck', $bill->id), ['slip' => 9])->assertNotFound();
        $this->post(route('admin.wallet-topup-slips.recheck', $bill->id), ['slip' => 1])->assertRedirect();
        $this->assertNotSame(200, $this->actingAs($user)->get(route('admin.wallet-topup-slips.slip', [$bill->id, 1]))->status(), 'สมาชิกเปิดรูปสลิปในหน้าแอดมินไม่ได้');
    }

    public function test_the_admin_must_look_at_a_new_slip_before_closing_the_bill(): void
    {
        $this->ready();
        Bus::fake();
        [$user, $wallet] = $this->member();
        $bill = $this->bankBill($user);
        $this->attach($user, $bill);
        $this->attach($user, $bill);
        $this->actingAs($this->superAdmin());

        $seen = fn ($m) => str_contains($m, 'เพิ่งแนบสลิปเพิ่ม');
        $this->post(route('admin.wallet-topup-slips.approve', $bill->id), ['slips_seen' => 1])->assertSessionHas('error', $seen);
        $this->post(route('admin.wallet-topup-slips.reject', $bill->id), ['slips_seen' => 1, 'reason' => 'ไม่พบยอดเข้า'])->assertSessionHas('error', $seen);
        $this->assertSame('pending', $bill->fresh()->status);

        // สลิปสองใบอ่านยอดไม่ได้ = เพดาน 200 · เกินกว่านั้นไม่ได้
        $this->post(route('admin.wallet-topup-slips.approve', $bill->id), ['slips_seen' => 2, 'credit_amount' => 201])->assertSessionHasErrors('credit_amount');
        $this->post(route('admin.wallet-topup-slips.approve', $bill->id), ['slips_seen' => 2, 'credit_amount' => 200])->assertSessionHas('success');
        $this->post(route('admin.wallet-topup-slips.approve', $bill->id), ['slips_seen' => 2, 'credit_amount' => 200])->assertSessionHas('info');
        $this->assertEquals(200.0, (float) $wallet->fresh()->balance);
        $this->assertNull(data_get($bill->fresh()->metadata, 'overpay'), 'แอดมินเห็นครบทุกใบแล้ว ไม่มีของค้าง');
    }

    // ───────────────────────────── หน้าฝากเงิน / เติมเงิน ─────────────────────────────

    public function test_deposit_pages_point_to_the_open_bill(): void
    {
        $this->ready();
        Bus::fake();
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        $pay = '฿'.number_format((float) $bill->amount, 2);
        $url = route('user.wallet.topup.status', $bill->transaction_id);

        foreach (['user.wallet.deposit', 'user.wallet.topup'] as $page) {
            $this->withoutVite()->actingAs($user)->get(route($page))->assertOk()
                ->assertSee('มีบิลที่ยังรอยอดโอน')->assertSee($pay)->assertSee($url, false);
        }

        $this->attach($user, $bill);
        $this->withoutVite()->get(route('user.wallet.deposit'))->assertOk()->assertSee('ได้รับสลิปแล้ว รอตรวจ')->assertDontSee('มีบิลที่ยังรอยอดโอน');

        // ของคนอื่น / บิลที่จบแล้ว ไม่ขึ้น
        [$other] = $this->member();
        $this->actingAs($other)->get(route('user.wallet.deposit'))->assertOk()->assertDontSee($url, false);
        $bill->update(['status' => 'completed']);
        $this->actingAs($user)->get(route('user.wallet.deposit'))->assertOk()->assertDontSee($url, false);
    }

    public function test_promptpay_is_not_suggested_while_it_is_off(): void
    {
        $this->ready();
        $this->setting('promptpay_enabled', false);
        [$user] = $this->member();

        $this->withoutVite()->actingAs($user)->get(route('user.wallet.deposit'))->assertOk()
            ->assertSee('ยังไม่ต้องโอนตอนนี้')
            ->assertDontSee('ยอดน้อยกว่านี้ใช้พร้อมเพย์')
            ->assertDontSee('พร้อมเพย์: สแกน QR');
    }

    public function test_the_app_still_lists_open_bills(): void
    {
        $this->ready();
        [$user] = $this->member();
        $bill = $this->bankBill($user);
        Sanctum::actingAs($user);

        $route = collect(app('router')->getRoutes())->first(fn ($r) => str_ends_with($r->getActionName(), 'PaymentApiController@pendingBankTopups'));
        $this->getJson('/'.$route->uri())->assertOk()->assertSee($bill->transaction_id);
    }
}
