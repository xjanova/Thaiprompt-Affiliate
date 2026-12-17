<?php

namespace Tests\Feature\AuditFixes;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\TarotCommission;
use App\Models\TarotReading;
use App\Models\User;
use App\Services\TarotCommissionService;
use App\Services\WalletService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * audit: คอมไพ่ทาโร่ต์ — เรียก processPayment ซ้ำต้องไม่หักเงิน/จ่ายคอมซ้ำ + unique index เป็น backstop
 *        และ fortune_commissions มี fc_reading_user_level_unique จริง
 */
class TarotCommissionIdempotencyAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_backstops_exist_on_both_commission_tables(): void
    {
        $this->assertTrue(Schema::hasIndex('tarot_commissions', 'tc_reading_user_level_unique'));
        $this->assertTrue(Schema::hasIndex('fortune_commissions', 'fc_reading_user_level_unique'));
    }

    public function test_processing_the_same_paid_reading_twice_charges_and_pays_once(): void
    {
        $plan = MlmPlan::create(['name' => 'U', 'name_th' => 'ยู', 'slug' => 'u-'.Str::random(5), 'type' => 'unilevel', 'is_active' => true, 'is_default' => true]);
        $sponsorUser = User::factory()->create();
        $sponsor = MlmMember::create([
            'user_id' => $sponsorUser->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'SP'.Str::random(5),
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(),
        ]);
        $buyer = User::factory()->create();
        MlmMember::create([
            'user_id' => $buyer->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'BY'.Str::random(5),
            'status' => 'active', 'is_qualified' => true, 'joined_at' => now()->subMonth(), 'unilevel_sponsor_id' => $sponsor->id,
        ]);

        $wallets = app(WalletService::class);
        $wallets->deposit($wallets->getOrCreateWallet($buyer), 500, 'topup');

        $spreadId = DB::table('tarot_spread_types')->insertGetId([
            'name_en' => 'One', 'name_th' => 'ใบเดียว', 'card_count' => 1, 'positions' => json_encode(['x']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $categoryId = DB::table('tarot_reading_categories')->insertGetId([
            'name_en' => 'Love', 'name_th' => 'ความรัก', 'slug' => 'love-'.Str::random(5),
            'commission_enabled' => true, 'pv_percentage' => 10, 'platform_fee_percentage' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $readingId = DB::table('tarot_readings')->insertGetId([
            'user_id' => $buyer->id, 'category_id' => $categoryId, 'spread_type_id' => $spreadId,
            'amount_paid' => 100, 'is_free' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reading = TarotReading::findOrFail($readingId);

        $service = app(TarotCommissionService::class);
        $first = $service->processPayment($reading, 'wallet');
        $second = $service->processPayment(TarotReading::findOrFail($readingId), 'wallet');

        $this->assertTrue($first['success'], $first['message']);
        $this->assertTrue($second['success']);
        $this->assertTrue($second['already_processed'] ?? false);
        $this->assertEqualsWithDelta(400.0, (float) $wallets->getOrCreateWallet($buyer)->fresh()->balance, 0.001, 'หักเงินครั้งเดียว');
        $this->assertSame('processed', TarotReading::findOrFail($readingId)->commission_status);
        $this->assertSame(1, \App\Models\WalletTransaction::where('reference_type', 'tarot_reading')->where('reference_id', $readingId)->count());
        $this->assertSame(1, TarotCommission::where('tarot_reading_id', $readingId)->where('user_id', $sponsorUser->id)->count(), 'จ่ายคอมครั้งเดียว');

        // DB backstop: แถวซ้ำ (บิล + ผู้รับ + ชั้นเดียวกัน) ใส่ไม่ได้
        $row = [
            'tarot_reading_id' => $readingId, 'user_id' => $sponsorUser->id, 'mlm_member_id' => $sponsor->id,
            'level' => 1, 'commission_rate' => 5, 'commission_amount' => 0.5, 'pv_amount' => 0.5, 'status' => 'approved',
        ];
        $this->expectException(UniqueConstraintViolationException::class);
        TarotCommission::create($row);
    }
}
