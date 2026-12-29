<?php

namespace Tests\Feature\Wallet;

use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletSetting;
use App\Models\WalletTransaction;
use App\Services\DeliveryFeeCalculator;
use App\Services\Rider\RiderDepositService;
use App\Services\Wallet\WalletIncomeSource;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 🧾 ภาษีตอนถอนคิดจากที่มาของเงิน (2026-12-23) — ต้องใช้ MySQL
 *
 * ทุกยอด 3% ไม่มีขั้นต่ำ · ไรเดอร์ 1.5% แพลตฟอร์มออกอีก 1.5% · ยอดขายร้าน e-commerce 0%
 */
class WithdrawalTaxServiceTest extends WithdrawalTaxTestCase
{
    // ───────────── ที่มาแบบเดียว ─────────────

    public static function singleSources(): array
    {
        // [ประเภท, reference_type, metadata, ที่มา, ภาษีของ 1,000 บาท, ส่วนที่แพลตฟอร์มออกให้]
        return [
            'ยอดขายร้าน e-commerce' => ['deposit', 'EarningsLedger', [], 'shop', 0.0, 0.0],
            'ยอดขายตลาดไทยพร้อม' => ['deposit', 'fresh_market_payout', [], 'fresh', 30.0, 0.0],
            'ค่าส่งไรเดอร์' => ['deposit', 'rider_job', [], 'rider', 15.0, 15.0],
            'ค่าส่งครึ่งเดียว' => ['deposit', 'rider_job_failed_half', [], 'rider', 15.0, 15.0],
            'ค่าของที่ไรเดอร์สำรองจ่าย' => ['deposit', 'brand_errand_item', [], 'rider', 15.0, 15.0],
            'ค่าหิ้วของไรเดอร์' => ['deposit', 'brand_errand_service_fee', [], 'rider', 15.0, 15.0],
            'ทิปไรเดอร์ (ของขวัญ)' => ['deposit', 'rider_gift', [], 'general', 30.0, 0.0],
            'ค่าแนะนำ' => ['commission', 'MlmCommission', [], 'general', 30.0, 0.0],
            'ค่าคอม affiliate' => ['deposit', 'commission', ['type' => 'affiliate_commission'], 'general', 30.0, 0.0],
            'โบนัส' => ['bonus', 'quest', [], 'general', 30.0, 0.0],
            'โอนมาจากคนอื่น' => ['transfer_in', null, [], 'general', 30.0, 0.0],
            'แอดมินเติมให้' => ['deposit', 'admin_adjustment', [], 'general', 30.0, 0.0],
            'เติมเงินเอง' => ['deposit', null, ['payment_transaction_id' => 5], 'own', 30.0, 0.0],
            // ตลาดไทยพร้อมและฝากซื้อคืนเงินด้วยประเภท deposit (ไม่ใช่ refund)
            'เงินคืนตลาดไทยพร้อมที่หาคู่ไม่เจอ' => ['deposit', 'fresh_market_refund', [], 'own', 30.0, 0.0],
            'เงินคืนฝากซื้อที่หาคู่ไม่เจอ' => ['deposit', 'brand_errand_refund', [], 'own', 30.0, 0.0],
            'เงินคืนอื่นที่หาคู่ไม่เจอ' => ['refund', 'service_booking_refund', [], 'own', 30.0, 0.0],
            'ที่มาที่ไม่รู้จัก' => ['deposit', 'something_new', [], 'general', 30.0, 0.0],
            // ตัวพิมพ์ไม่ตรง = ไม่ใช่ยอดขายร้านค้า ต้องไม่หลุดเป็น 0%
            'ชื่อคล้ายแต่ไม่ตรง' => ['deposit', 'earnings_ledger', [], 'general', 30.0, 0.0],
        ];
    }

    #[DataProvider('singleSources')]
    public function test_each_source_alone(string $type, ?string $ref, array $meta, string $source, float $tax, float $platform): void
    {
        $user = $this->member();
        $this->credit($user, 1000, $ref, 1, $type, $meta);

        $this->assertSame([$source => 1000.0], $this->mix($user));

        $quote = $this->quote($user, 1000);
        $this->assertSame($tax, $quote->tax);
        $this->assertSame($platform, $quote->platformShare);
        $this->assertCount(1, $quote->lines);
        $this->assertSame($source, $quote->lines[0]['source']);
        $this->assertSame($quote->lines[0]['reason'], $quote->note);
    }

    public function test_wallet_with_a_balance_but_no_rows_pays_the_base_rate(): void
    {
        $user = $this->member(500);

        $this->assertSame(['general' => 500.0], $this->mix($user));
        // ไม่มียอดขั้นต่ำแล้ว — ถอนนิดเดียวก็หัก
        $this->assertSame(3.0, $this->quote($user, 100)->tax);
        $this->assertSame(0.03, $this->quote($user, 1)->tax);
    }

    public function test_old_balance_is_carried_in_before_the_recorded_rows(): void
    {
        // ยอดเก่า 500 ไม่มีรายการ แล้วใช้จ่ายไปครึ่งกระเป๋า → ยอดเก่าต้องถูกใช้ตามสัดส่วนด้วย
        $user = $this->member(500);
        $this->credit($user, 500, 'EarningsLedger');
        $this->debit($user, 500, 'order', 9);

        $this->assertSame(['general' => 250.0, 'shop' => 250.0], $this->mix($user));
    }

    // ───────────── หลายที่มา ─────────────

    public function test_mixed_wallet_is_split_by_source(): void
    {
        $user = $this->member();
        $this->credit($user, 500, 'EarningsLedger');
        $this->credit($user, 300, 'rider_job');
        $this->credit($user, 200, 'commission');

        $quote = $this->quote($user, 100);

        $this->assertSame(['general' => 20.0, 'rider' => 30.0, 'shop' => 50.0], array_column($quote->lines, 'amount', 'source'));
        $this->assertSame(['general' => 0.6, 'rider' => 0.45, 'shop' => 0.0], array_column($quote->lines, 'tax', 'source'));
        $this->assertSame(1.05, $quote->tax);
        $this->assertSame(0.45, $quote->platformShare);
        $this->assertSame(1.05, $quote->effectiveRate);
        $this->assertStringContainsString('หลายทาง', $quote->note);
    }

    public function test_lines_always_add_up_to_the_amount_and_the_tax(): void
    {
        $user = $this->member(33.33);
        $this->credit($user, 77.77, 'EarningsLedger');
        $this->credit($user, 41.19, 'rider_job');
        $this->credit($user, 13.07, 'fresh_market_payout');
        $this->credit($user, 9.99, null, null, 'deposit', ['payment_transaction_id' => 3]);

        foreach ([0.01, 0.07, 1.11, 33.33, 99.99, 175.35] as $amount) {
            $quote = $this->quote($user, $amount);
            $this->assertEqualsWithDelta($amount, array_sum(array_column($quote->lines, 'amount')), 0.0001, "ยอด {$amount}");
            $this->assertEqualsWithDelta($quote->tax, array_sum(array_column($quote->lines, 'tax')), 0.0001, "ภาษีของ {$amount}");
            $this->assertEqualsWithDelta($quote->platformShare, array_sum(array_column($quote->lines, 'platform_share')), 0.0001);
        }
    }

    public function test_splitting_a_withdrawal_gives_the_same_tax_as_one_withdrawal(): void
    {
        $build = function (): User {
            $user = $this->member(150);
            $this->credit($user, 420.55, 'EarningsLedger');
            $this->credit($user, 333.33, 'rider_job');
            $this->credit($user, 96.12, 'fresh_market_payout');

            return $user;
        };

        $once = $this->quote($build(), 1000)->tax;

        $user = $build();
        $split = 0.0;
        foreach (range(1, 10) as $i) {
            $split += (float) $this->withdrawRequest($user, 100)->tax;
        }

        $this->assertEqualsWithDelta(0.0, $this->walletBalance($user), 0.001);
        $this->assertEqualsWithDelta($once, $split, 0.10, 'ซอย 10 ครั้งต่างกันได้ไม่เกินเศษปัด 1 สตางค์ต่อครั้ง');
        $this->assertGreaterThan(0, $split);
    }

    public function test_spending_first_does_not_move_income_to_a_lower_rate(): void
    {
        $user = $this->member();
        $this->credit($user, 600, 'commission');
        $this->credit($user, 400, 'EarningsLedger');
        // ซื้อของครึ่งกระเป๋าก่อนถอน → หักทุกที่มาตามสัดส่วน ไม่ใช่หักจากก้อนที่เสียภาษีก่อน
        $this->debit($user, 500, 'order', 7);

        $this->assertSame(['general' => 300.0, 'shop' => 200.0], $this->mix($user));
        $this->assertSame(9.0, $this->quote($user, 500)->tax);
    }

    public function test_transfer_received_by_a_shop_owner_is_still_taxed(): void
    {
        $sender = $this->member();
        $this->credit($sender, 1000, 'EarningsLedger');
        $this->wallet($sender)->forceFill(['pin_hash' => password_hash(self::PIN, PASSWORD_DEFAULT)])->save();
        $owner = $this->readyToWithdraw($this->makeSeller());

        app(WalletService::class)->transfer($this->wallet($sender), $this->wallet($owner), 400, self::PIN);

        $this->assertSame(['general' => 400.0], $this->mix($owner));
        $this->assertSame(12.0, $this->quote($owner, 400)->tax);
        $this->assertSame(['shop' => 600.0], $this->mix($sender));
    }

    // ───────────── เงินคืน ─────────────

    public function test_refund_of_a_purchase_restores_its_source(): void
    {
        $user = $this->member();
        $this->credit($user, 300, 'EarningsLedger');
        $this->credit($user, 100, 'rider_job');
        $this->debit($user, 200, 'order', 7);
        $this->credit($user, 50, 'commission');
        $this->assertSame(['general' => 50.0, 'rider' => 50.0, 'shop' => 150.0], $this->mix($user));

        // คืนครึ่งหนึ่งก่อน แล้วคืนที่เหลือ
        $this->credit($user, 100, 'Order', 7, 'refund');
        $this->assertSame(['general' => 50.0, 'rider' => 75.0, 'shop' => 225.0], $this->mix($user));
        $this->credit($user, 100, 'Order', 7, 'refund');
        $this->assertSame(['general' => 50.0, 'rider' => 100.0, 'shop' => 300.0], $this->mix($user));

        // คืนเกินกว่าที่จ่ายจากกระเป๋า = เงินของลูกค้าเอง
        $this->credit($user, 30, 'Order', 7, 'refund');
        $this->assertSame(30.0, $this->mix($user)['own']);
    }

    public function test_refund_of_an_order_not_paid_from_the_wallet_counts_as_own_money(): void
    {
        $user = $this->member();
        $this->credit($user, 300, 'EarningsLedger');
        $this->debit($user, 100, 'order', 7);
        $this->credit($user, 80, 'Order', 8, 'refund');

        $this->assertSame(['own' => 80.0, 'shop' => 200.0], $this->mix($user));
    }

    public function test_admin_refund_and_rollback_follow_the_original_row(): void
    {
        $user = $this->member();
        $admin = $this->admin();
        $wallets = app(WalletService::class);
        $this->credit($user, 400, 'EarningsLedger');
        $fee = $this->debit($user, 100, 'service_fee', 3);
        $this->credit($user, 100, 'commission');

        $wallets->refund($this->wallet($user), $fee->id, 100, 'คิดผิดรายการ', $admin);
        $this->assertSame(['general' => 100.0, 'shop' => 400.0], $this->mix($user));

        // แอดมินเติมผิดแล้วย้อน → หายจากก้อนที่เติม ไม่ไปกินยอดขายร้าน
        $wrong = $wallets->adminAdjust($this->wallet($user), 'credit', 200, 'เติมผิดคน', $admin);
        $wallets->rollbackTransaction($wrong, 'เติมผิดคน ย้อนคืน', $admin);
        $this->assertSame(['general' => 100.0, 'shop' => 400.0], $this->mix($user));
    }

    public function test_rider_deposit_refund_restores_the_sources_it_was_paid_from(): void
    {
        $user = $this->member();
        $this->credit($user, 100, 'rider_job');
        $this->credit($user, 300, 'commission');
        $this->debit($user, 60, 'rider_deposit', 1);
        $this->debit($user, 60, 'rider_deposit_topup', 2);
        // หักจากรายได้ไรเดอร์ก่อน (100) แล้วจากที่เหลือ (20)
        $this->assertSame(['general' => 280.0], $this->mix($user));

        $this->credit($user, 120, 'rider_deposit_refund', 1, 'refund');
        $this->assertSame(['general' => 300.0, 'rider' => 100.0], $this->mix($user));
    }

    public function test_cash_deposit_refunded_to_the_wallet_is_not_rider_income_from_an_older_round(): void
    {
        [$rider, $user] = $this->riderWithDepositTarget(500);
        $deposits = app(RiderDepositService::class);
        $this->credit($user, 600, 'rider_job');

        // รอบแรก: เติมจากกระเป๋า 500 แล้วแอดมินคืนด้วยการโอนนอกระบบ (ไม่มีรายการในกระเป๋า)
        $deposits->topUp($rider->fresh(), 500);
        $deposits->refund($rider->fresh(), 500, 'transfer');
        $this->assertSame(['rider' => 100.0], $this->mix($user));

        // รอบใหม่: วางเงินสดทั้งก้อน แล้วคืนเข้ากระเป๋า = เงินของไรเดอร์เอง ไม่ใช่ค่าวิ่ง
        $this->travel(1)->hours();
        $deposits->recordLumpSum($rider->fresh(), 500, 'cash');
        $deposits->refund($rider->fresh(), 500, 'wallet');

        $this->assertSame(['own' => 500.0, 'rider' => 100.0], $this->mix($user));
        $quote = $this->quote($user, 600);
        $this->assertSame([16.5, 1.5], [$quote->tax, $quote->platformShare]);
    }

    public function test_deposit_refund_restores_only_what_this_round_took_from_the_wallet(): void
    {
        [$rider, $user] = $this->riderWithDepositTarget(500);
        $deposits = app(RiderDepositService::class);
        $this->credit($user, 500, 'rider_job');
        $deposits->topUp($rider->fresh(), 500);
        $deposits->refund($rider->fresh(), 500, 'cash');

        // รอบใหม่: เงินสด 300 + จากกระเป๋า 200 (ค่าแนะนำ)
        $this->travel(1)->hours();
        $this->credit($user, 400, 'commission');
        $deposits->recordLumpSum($rider->fresh(), 300, 'cash');
        $deposits->topUp($rider->fresh(), 200);
        $deposits->refund($rider->fresh(), 500, 'wallet');

        // ค่าวิ่งของรอบแรกจ่ายคืนเป็นเงินสดไปแล้ว ต้องไม่กลับเข้ามาอีก
        $this->assertSame(['general' => 400.0, 'own' => 300.0], $this->mix($user));
    }

    /** @return array{0: Rider, 1: User} */
    private function riderWithDepositTarget(float $target): array
    {
        Setting::set('rider.deposit_installment_enabled', '1', 'boolean', 'rider');
        Setting::set('rider.deposit_target_amount', (string) $target, 'float', 'rider');
        $user = $this->member();
        $rider = new Rider;
        $rider->forceFill([
            'user_id' => $user->id, 'full_name' => 'ไรเดอร์ทดสอบ', 'phone' => '0812345678', 'status' => 'approved', 'availability' => 'offline',
            'rider_type' => 'delivery', 'vehicle_type' => 'motorcycle', 'approved_at' => now(), 'deposit_status' => 'pending',
        ])->save();
        // เงินประกันของไรเดอร์เดินในกระเป๋าไรเดอร์ (แยกจากส่วนตัว 2026-12-25)
        app(WalletService::class)->getOrCreateRiderWallet($user);
        $this->walletType = \App\Models\Wallet::TYPE_RIDER;

        return [$rider, $user];
    }

    // ───────────── เงินออกที่ผูกกับรายได้ ─────────────

    public function test_linked_debits_come_from_their_own_source_first(): void
    {
        $user = $this->member();
        $this->credit($user, 200, 'EarningsLedger');
        $this->credit($user, 200, 'rider_job');
        $this->credit($user, 200, 'commission');
        $this->credit($user, 200, 'fresh_market_payout');

        $this->debit($user, 150, 'rider_job_cod', 1);           // เงินสด COD ที่เก็บจากลูกค้า
        $this->debit($user, 50, 'EarningsLedgerClawback', 1);   // ดึงยอดขายคืน
        $this->debit($user, 20, 'fresh_market_cod_gp', 1);      // GP ของออเดอร์ตลาดไทยพร้อมที่ร้านเก็บเงินสด
        $this->debit($user, 80, 'MlmCommissionClawback', 1);    // ดึงค่าแนะนำคืน

        $this->assertSame(['general' => 120.0, 'fresh' => 180.0, 'rider' => 50.0, 'shop' => 150.0], $this->mix($user));

        // ดึงคืนมากกว่าที่มี → ส่วนเกินหักจากทุกที่มาตามสัดส่วน ไม่มีถังไหนติดลบ
        $this->debit($user, 95, 'rider_job_cod', 2);
        $mix = $this->mix($user);
        $this->assertArrayNotHasKey('rider', $mix);
        $this->assertSame(405.0, array_sum($mix));
        $this->assertSame(['general' => 108.0, 'fresh' => 162.0, 'shop' => 135.0], $mix);
    }

    public function test_debt_collected_from_new_income_is_taken_from_that_income(): void
    {
        $user = $this->member();
        $this->credit($user, 300, 'commission');
        $this->credit($user, 200, 'EarningsLedger');
        $this->debit($user, 120, 'WalletDebtCollection', 4, 'fee', ['income_reference_type' => 'EarningsLedger']);

        $this->assertSame(['general' => 300.0, 'shop' => 80.0], $this->mix($user));
    }

    // ───────────── ข้อมูลเก่า / แถวที่ไม่นับ ─────────────

    public function test_only_completed_rows_count_and_hidden_rows_still_do(): void
    {
        $user = $this->member();
        $shop = $this->credit($user, 400, 'EarningsLedger');
        $this->credit($user, 100, 'commission');
        $wallet = $this->wallet($user);
        WalletTransaction::create([
            'wallet_id' => $wallet->id, 'user_id' => $user->id, 'type' => 'deposit', 'amount' => 900, 'balance_before' => 500, 'balance_after' => 1400,
            'currency' => 'THB', 'reference_type' => 'rider_job', 'reference_id' => 1, 'status' => 'pending', 'description' => 'ยังไม่สำเร็จ',
        ]);
        $shop->delete(); // ซ่อนจากประวัติ แต่เงินเข้ากระเป๋าไปแล้ว

        $this->assertSame(['general' => 100.0, 'shop' => 400.0], $this->mix($user));
    }

    public function test_balance_lower_than_the_rows_is_scaled_down(): void
    {
        $user = $this->member();
        $this->credit($user, 300, 'EarningsLedger');
        $this->credit($user, 100, 'commission');
        $this->wallet($user)->forceFill(['balance' => 200])->save();

        $this->assertSame(['general' => 50.0, 'shop' => 150.0], $this->mix($user));
    }

    // ───────────── ค่าตั้ง ─────────────

    public function test_tax_off_means_no_tax_and_no_texts(): void
    {
        $user = $this->member(1000);
        $taxes = app(WithdrawalTaxService::class);

        foreach ([['tax_enabled' => '0'], ['tax_enabled' => '1', 'tax_percentage' => '0']] as $off) {
            $this->settings($off);
            $quote = $this->quote($user, 1000);
            $this->assertSame([0.0, 0.0, []], [$quote->tax, $quote->platformShare, $quote->lines]);
            $this->assertSame([], $taxes->policy($user));
            $this->assertNull($taxes->summary());
            $this->assertNull($taxes->reasonFor(WalletIncomeSource::RIDER));
        }
    }

    public function test_source_rates_never_exceed_the_base_rate(): void
    {
        $user = $this->member();
        $this->credit($user, 1000, 'rider_job');
        // แอดมินลดอัตราหลักลงต่ำกว่าอัตราไรเดอร์ทีหลัง
        $this->settings(['tax_percentage' => '1', 'tax_rate_shop' => '50']);

        $quote = $this->quote($user, 1000);
        $this->assertSame(10.0, $quote->tax);
        $this->assertSame(0.0, $quote->platformShare);
        $this->assertSame(1.0, app(WithdrawalTaxService::class)->rates()['shop']);
    }

    public function test_the_old_floor_setting_is_ignored(): void
    {
        $this->settings(['tax_threshold' => '1000']);

        $this->assertSame(3.0, $this->quote($this->member(500), 100)->tax);
    }

    public function test_policy_puts_the_members_own_sources_first_and_reads_live_numbers(): void
    {
        $user = $this->member();
        $this->credit($user, 100, 'rider_job');
        $share = rtrim(rtrim(number_format(100 - app(DeliveryFeeCalculator::class)->floatSetting('rider.rider_share_percent'), 2), '0'), '.');

        $policy = app(WithdrawalTaxService::class)->policy($user);
        $this->assertCount(6, $policy);
        $this->assertSame(['rider', true], [$policy[0]['source'], $policy[0]['is_yours']]);
        $this->assertFalse($policy[1]['is_yours']);
        $this->assertSame("ไรเดอร์จ่ายภาษีเพียง 1.5% อีก 1.5% แพลตฟอร์มออกให้ เพราะแพลตฟอร์มหักส่วนแบ่งค่าส่ง {$share}% ไปแล้ว", $policy[0]['reason']);

        $bySource = array_column($policy, 'reason', 'source');
        $this->assertSame('หักภาษี ณ ที่จ่าย 3% ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ', $bySource['general']);
        $this->assertStringContainsString('ไม่ถูกหักภาษีตอนถอน', $bySource['shop']);
        $this->assertStringContainsString('หักภาษี ณ ที่จ่าย 3%', $bySource['shop_no_vat']);

        // แก้ค่าตั้งแล้วข้อความเปลี่ยนตาม
        $this->settings(['tax_percentage' => '5', 'tax_rate_rider' => '2', 'tax_rate_shop' => '1']);
        $bySource = array_column(app(WithdrawalTaxService::class)->policy(), 'reason', 'source');
        $this->assertStringContainsString('ไรเดอร์จ่ายภาษีเพียง 2% อีก 3%', $bySource['rider']);
        $this->assertSame('หักภาษี ณ ที่จ่าย 1% ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ', $bySource['shop']);
        $this->assertSame('หักภาษี ณ ที่จ่าย 5% ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ', $bySource['general']);
    }

    public function test_rider_at_the_base_rate_pays_like_everyone_else_with_no_platform_share(): void
    {
        $this->settings(['tax_rate_rider' => '3']);
        $user = $this->member();
        $this->credit($user, 1000, 'rider_job');

        $quote = $this->quote($user, 1000);
        $this->assertSame([30.0, 0.0], [$quote->tax, $quote->platformShare]);
        $this->assertSame('หักภาษี ณ ที่จ่าย 3% ทุกครั้งที่ถอน ไม่มียอดขั้นต่ำ', $quote->lines[0]['reason']);

        // ไม่มีค่าตั้งของไรเดอร์ในระบบ → ใช้อัตราหลัก ไม่ใช่ครึ่งหนึ่งแบบเดิม
        WalletSetting::where('key', 'tax_rate_rider')->delete();
        Cache::flush();
        $this->assertSame(3.0, app(WithdrawalTaxService::class)->rates()['rider']);
    }

    public function test_seeder_gives_a_fresh_install_the_same_rates_as_the_migration(): void
    {
        WalletSetting::query()->delete();
        Cache::flush();
        $this->seed(\Database\Seeders\WalletSettingSeeder::class);
        Cache::flush();

        $this->assertSame(
            ['general' => 3.0, 'fresh' => 3.0, 'own' => 0.0, 'rider' => 3.0, 'shop' => 0.0, 'shop_no_vat' => 3.0],
            app(WithdrawalTaxService::class)->rates()
        );
        $this->assertFalse(WalletSetting::where('key', 'tax_threshold')->exists());
    }
}
